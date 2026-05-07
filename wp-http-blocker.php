<?php
/**
 * Plugin Name:       WP HTTP Blocker
 * Description:       Blocks outbound HTTP requests from WordPress core and plugins (updates, telemetry, license pings). Manage update checks, blocked domains, allow-list rules, and logging from the dashboard.
 * Version:           1.4.0
 * Requires at least: 5.5
 * Requires PHP:      7.2
 * Tested up to:      6.7
 * Author:            kian babaabady
 * Author URI:        https://kianbabaabady.ir
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-http-blocker
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WPHB_VERSION',                    '1.4.0' );
define( 'WPHB_OPT_BLOCKED_HOSTS',          'wphb_blocked_hosts' );
define( 'WPHB_OPT_LEGACY_CUSTOM_HOSTS',    'wphb_custom_blocked_hosts' );
define( 'WPHB_OPT_ALLOW',                  'wphb_custom_allowed_patterns' );
define( 'WPHB_OPT_DEBUG',                  'wphb_debug_logging' );
define( 'WPHB_OPT_DISABLE_AUTO_UPDATER',   'wphb_disable_auto_updater' );
define( 'WPHB_OPT_DISABLE_PLUGIN_UPDATES', 'wphb_disable_plugin_updates' );
define( 'WPHB_OPT_DISABLE_THEME_UPDATES',  'wphb_disable_theme_updates' );
define( 'WPHB_OPT_DISABLE_CORE_UPDATES',   'wphb_disable_core_updates' );


// -------------------------------------------------------------------------
// 0. Translations
// -------------------------------------------------------------------------
add_action( 'plugins_loaded', 'wphb_load_textdomain' );

function wphb_load_textdomain() {
    load_plugin_textdomain( 'wp-http-blocker', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}


// -------------------------------------------------------------------------
// 1. Disable WordPress update channels (each toggleable from the dashboard)
//    Defaults: all enabled, to preserve the plugin's original behavior.
// -------------------------------------------------------------------------
if ( get_option( WPHB_OPT_DISABLE_AUTO_UPDATER, true ) ) {
    add_filter( 'automatic_updater_disabled', '__return_true' );
}
if ( get_option( WPHB_OPT_DISABLE_PLUGIN_UPDATES, true ) ) {
    add_filter( 'pre_site_transient_update_plugins', '__return_null' );
}
if ( get_option( WPHB_OPT_DISABLE_THEME_UPDATES, true ) ) {
    add_filter( 'pre_site_transient_update_themes', '__return_null' );
}
if ( get_option( WPHB_OPT_DISABLE_CORE_UPDATES, true ) ) {
    add_filter( 'pre_site_transient_update_core', '__return_null' );
}


// -------------------------------------------------------------------------
// 2. Built-in blocklist (defaults)
//    A partial match is enough: 'yoast.com' blocks 'my.yoast.com' too.
// -------------------------------------------------------------------------

/**
 * Returns the built-in default list of blocked hosts.
 *
 * @return string[]
 */
function wphb_default_blocked_hosts() {
    return [
        // WordPress.org
        'api.wordpress.org',
        'downloads.wordpress.org',

        // Yoast SEO
        'my.yoast.com',
        'yoast.com',

        // Advanced Custom Fields
        'connect.advancedcustomfields.com',

        // Misc plugins
        'rankmath.com',
        'relevanssi.com',
        'wp-rocket.me',
        'wpdeveloper.net',

        // Elementor
        'my.elementor.com',

        // TranslationsPress
        'packages.translationspress.com',
        'translationspress.com',

        // Delicious Brains
        'api.deliciousbrains.com',

        // CDN / media
        'cloudfront.net',
        'wistia.com',
    ];
}

/**
 * Returns the effective blocklist.
 *
 * On first load, this uses the default list and any legacy custom entries from
 * previous versions. After saving settings, the user controls the full list.
 *
 * @return string[]
 */
function wphb_get_blocked_hosts() {
    $saved = get_option( WPHB_OPT_BLOCKED_HOSTS, null );
    if ( is_array( $saved ) ) {
        return array_values( array_unique( $saved ) );
    }

    $legacy_custom = get_option( WPHB_OPT_LEGACY_CUSTOM_HOSTS, [] );
    if ( ! is_array( $legacy_custom ) ) {
        $legacy_custom = [];
    }

    return array_values( array_unique( array_merge( wphb_default_blocked_hosts(), $legacy_custom ) ) );
}


// -------------------------------------------------------------------------
// 3. Main HTTP blocking logic
// -------------------------------------------------------------------------
add_filter( 'pre_http_request', 'wphb_block_http_requests', 10, 3 );

/**
 * Intercepts outbound HTTP requests and blocks those whose host matches
 * any entry in the effective blocklist, unless the request is explicitly allowed.
 *
 * @param  false|array|WP_Error $preempt  Current pre-empt value.
 * @param  array                $args     Request arguments.
 * @param  string               $url      Request URL.
 * @return false|WP_Error
 */
function wphb_block_http_requests( $preempt, $args, $url ) {

    $host = parse_url( $url, PHP_URL_HOST );

    if ( ! $host ) {
        return $preempt;
    }

    if ( wphb_is_allowed_request( $url ) ) {
        return false;
    }

    foreach ( wphb_get_blocked_hosts() as $blocked ) {
        if ( $blocked !== '' && strpos( $host, $blocked ) !== false ) {

            if ( get_option( WPHB_OPT_DEBUG ) ) {
                error_log( '[WP HTTP Blocker] Blocked: ' . $url );
            }

            return new WP_Error(
                'http_blocked',
                __( 'External HTTP request blocked by HTTP Blocker.', 'wp-http-blocker' )
            );
        }
    }

    return false;
}


// -------------------------------------------------------------------------
// 4. Allow specific requests conditionally
// -------------------------------------------------------------------------

/**
 * Returns true for requests that should always be allowed, even if their
 * host appears in the blocklist.
 *
 * @param  string $url  Request URL.
 * @return bool
 */
function wphb_is_allowed_request( $url ) {

    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';

    // Built-in: allow ACF license-activation requests from the ACF admin pages.
    if (
        strpos( $request_uri, 'acf-' ) !== false &&
        strpos( $url, 'connect.advancedcustomfields.com' ) !== false
    ) {
        return true;
    }

    // User-defined allow patterns (URL substring match).
    $patterns = get_option( WPHB_OPT_ALLOW, [] );
    if ( is_array( $patterns ) ) {
        foreach ( $patterns as $pattern ) {
            if ( $pattern !== '' && strpos( $url, $pattern ) !== false ) {
                return true;
            }
        }
    }

    return false;
}


// -------------------------------------------------------------------------
// 5. Admin settings page (Settings → HTTP Blocker)
// -------------------------------------------------------------------------
add_action( 'admin_menu', 'wphb_register_settings_page' );
add_action( 'admin_init', 'wphb_register_settings' );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'wphb_plugin_action_links' );

function wphb_plugin_action_links( $links ) {
    $settings_link = sprintf(
        '<a href="%s">%s</a>',
        esc_url( admin_url( 'options-general.php?page=wphb-settings' ) ),
        esc_html__( 'Settings', 'wp-http-blocker' )
    );

    array_unshift( $links, $settings_link );

    return $links;
}

function wphb_register_settings_page() {
    $hook = add_options_page(
        __( 'HTTP Blocker', 'wp-http-blocker' ),
        __( 'HTTP Blocker', 'wp-http-blocker' ),
        'manage_options',
        'wphb-settings',
        'wphb_render_settings_page'
    );

    add_action( 'admin_enqueue_scripts', function ( $current_hook ) use ( $hook ) {
        if ( $current_hook !== $hook ) {
            return;
        }
        wp_enqueue_style(
            'wphb-admin',
            plugin_dir_url( __FILE__ ) . 'assets/admin.css',
            [],
            WPHB_VERSION
        );
    } );
}

function wphb_register_settings() {
    $bool_opts = [
        WPHB_OPT_DISABLE_AUTO_UPDATER   => true,
        WPHB_OPT_DISABLE_PLUGIN_UPDATES => true,
        WPHB_OPT_DISABLE_THEME_UPDATES  => true,
        WPHB_OPT_DISABLE_CORE_UPDATES   => true,
        WPHB_OPT_DEBUG                  => false,
    ];

    foreach ( $bool_opts as $key => $default ) {
        register_setting( 'wphb_settings', $key, [
            'type'              => 'boolean',
            'sanitize_callback' => 'wphb_sanitize_bool',
            'default'           => $default,
        ] );
    }

    register_setting( 'wphb_settings', WPHB_OPT_BLOCKED_HOSTS, [
        'type'              => 'array',
        'sanitize_callback' => 'wphb_sanitize_hosts',
        'default'           => wphb_default_blocked_hosts(),
    ] );

    register_setting( 'wphb_settings', WPHB_OPT_ALLOW, [
        'type'              => 'array',
        'sanitize_callback' => 'wphb_sanitize_patterns',
        'default'           => [],
    ] );
}

/**
 * Sanitize a textarea of host entries: trim, lowercase, strip scheme/path,
 * drop empties and duplicates.
 *
 * @param  mixed $input
 * @return string[]
 */
function wphb_sanitize_hosts( $input ) {
    if ( is_array( $input ) ) {
        $lines = $input;
    } else {
        $lines = preg_split( '/\r\n|\r|\n/', (string) $input );
    }

    $clean = [];
    foreach ( $lines as $line ) {
        $line = strtolower( trim( (string) $line ) );
        if ( $line === '' ) {
            continue;
        }
        $line = preg_replace( '~^https?://~', '', $line );
        $line = preg_replace( '~[/?#].*$~', '', $line );
        if ( is_string( $line ) && $line !== '' ) {
            $clean[] = $line;
        }
    }
    return array_values( array_unique( $clean ) );
}

/**
 * Sanitize a textarea of URL-substring patterns: trim, drop empties/dupes.
 * Keeps case and slashes since these are matched as substrings against full URLs.
 *
 * @param  mixed $input
 * @return string[]
 */
function wphb_sanitize_patterns( $input ) {
    if ( is_array( $input ) ) {
        $lines = $input;
    } else {
        $lines = preg_split( '/\r\n|\r|\n/', (string) $input );
    }

    $clean = [];
    foreach ( $lines as $line ) {
        $line = trim( (string) $line );
        if ( $line !== '' ) {
            $clean[] = $line;
        }
    }
    return array_values( array_unique( $clean ) );
}

function wphb_sanitize_bool( $input ) {
    return ! empty( $input ) ? 1 : 0;
}

/**
 * Renders one compact switch row.
 */
function wphb_render_toggle_row( $option_key, $title, $description, $default = true ) {
    $checked = (bool) get_option( $option_key, $default );
    ?>
    <div class="wphb-toggle-row">
        <div class="wphb-toggle-row__copy">
            <strong><?php echo esc_html( $title ); ?></strong>
            <span><?php echo wp_kses( $description, [ 'code' => [] ] ); ?></span>
        </div>
        <label class="wphb-switch">
            <input type="checkbox" name="<?php echo esc_attr( $option_key ); ?>" value="1" <?php checked( $checked, true ); ?> />
            <span class="wphb-switch__track"><span class="wphb-switch__thumb"></span></span>
        </label>
    </div>
    <?php
}

function wphb_render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $debug = (bool) get_option( WPHB_OPT_DEBUG, false );

    $blocked_value = wphb_get_blocked_hosts();
    $blocked_text  = esc_textarea( implode( "\n", $blocked_value ) );
    $blocked_count = count( $blocked_value );

    $allow_value = get_option( WPHB_OPT_ALLOW, [] );
    if ( ! is_array( $allow_value ) ) {
        $allow_value = [];
    }
    $allow_text = esc_textarea( implode( "\n", $allow_value ) );
    ?>
    <div class="wrap wphb-app">
        <header class="wphb-page-header">
            <h1><?php esc_html_e( 'WP HTTP Blocker', 'wp-http-blocker' ); ?></h1>
            <p><?php esc_html_e( 'Control WordPress update checks and outbound HTTP blocking.', 'wp-http-blocker' ); ?></p>
        </header>

        <form action="options.php" method="post" class="wphb-form">
            <?php settings_fields( 'wphb_settings' ); ?>

            <section class="wphb-section">
                <div class="wphb-section__header">
                    <h2><?php esc_html_e( 'Update checks', 'wp-http-blocker' ); ?></h2>
                    <p><?php esc_html_e( 'Disable only the update channels you want to block.', 'wp-http-blocker' ); ?></p>
                </div>
                <div class="wphb-toggle-list">
                    <?php
                    wphb_render_toggle_row(
                        WPHB_OPT_DISABLE_AUTO_UPDATER,
                        __( 'Automatic updater', 'wp-http-blocker' ),
                        __( 'Stops background auto-updates through <code>automatic_updater_disabled</code>.', 'wp-http-blocker' )
                    );
                    wphb_render_toggle_row(
                        WPHB_OPT_DISABLE_PLUGIN_UPDATES,
                        __( 'Plugin update checks', 'wp-http-blocker' ),
                        __( 'Suppresses plugin update checks through <code>pre_site_transient_update_plugins</code>.', 'wp-http-blocker' )
                    );
                    wphb_render_toggle_row(
                        WPHB_OPT_DISABLE_THEME_UPDATES,
                        __( 'Theme update checks', 'wp-http-blocker' ),
                        __( 'Suppresses theme update checks through <code>pre_site_transient_update_themes</code>.', 'wp-http-blocker' )
                    );
                    wphb_render_toggle_row(
                        WPHB_OPT_DISABLE_CORE_UPDATES,
                        __( 'Core update checks', 'wp-http-blocker' ),
                        __( 'Suppresses WordPress core update checks through <code>pre_site_transient_update_core</code>.', 'wp-http-blocker' )
                    );
                    ?>
                </div>
            </section>

            <section class="wphb-section">
                <div class="wphb-section__header">
                    <h2><?php esc_html_e( 'Blocked domains', 'wp-http-blocker' ); ?></h2>
                    <p><?php esc_html_e( 'This is the active blocklist. Defaults are loaded here on first use; delete any line to stop blocking that domain.', 'wp-http-blocker' ); ?></p>
                </div>
                <textarea
                    name="<?php echo esc_attr( WPHB_OPT_BLOCKED_HOSTS ); ?>"
                    class="wphb-textarea"
                    rows="12"
                    spellcheck="false"
                    placeholder="<?php echo esc_attr__( "api.wordpress.org\ndownloads.wordpress.org\nexample.com", 'wp-http-blocker' ); ?>"><?php echo $blocked_text; ?></textarea>
                <p class="wphb-help">
                    <?php
                    printf(
                        /* translators: %d is the number of hosts in the active blocklist. */
                        esc_html( _n( 'Currently blocking %d host.', 'Currently blocking %d hosts.', $blocked_count, 'wp-http-blocker' ) ),
                        (int) $blocked_count
                    );
                    ?>
                </p>
            </section>

            <section class="wphb-section">
                <div class="wphb-section__header">
                    <h2><?php esc_html_e( 'Allow-list', 'wp-http-blocker' ); ?></h2>
                    <p><?php esc_html_e( 'Requests containing these URL fragments are allowed even when their host is blocked.', 'wp-http-blocker' ); ?></p>
                </div>
                <textarea
                    name="<?php echo esc_attr( WPHB_OPT_ALLOW ); ?>"
                    class="wphb-textarea"
                    rows="5"
                    spellcheck="false"
                    placeholder="<?php echo esc_attr__( "api.example.com/health\nconnect.advancedcustomfields.com/v2/license", 'wp-http-blocker' ); ?>"><?php echo $allow_text; ?></textarea>
            </section>

            <section class="wphb-section wphb-section--compact">
                <div class="wphb-toggle-row">
                    <div class="wphb-toggle-row__copy">
                        <strong><?php esc_html_e( 'Debug logging', 'wp-http-blocker' ); ?></strong>
                        <span>
                            <?php
                            echo wp_kses(
                                __( 'Log blocked URLs via <code>error_log()</code>. Requires <code>WP_DEBUG_LOG</code>.', 'wp-http-blocker' ),
                                [ 'code' => [] ]
                            );
                            ?>
                        </span>
                    </div>
                    <label class="wphb-switch">
                        <input type="checkbox" name="<?php echo esc_attr( WPHB_OPT_DEBUG ); ?>" value="1" <?php checked( $debug, true ); ?> />
                        <span class="wphb-switch__track"><span class="wphb-switch__thumb"></span></span>
                    </label>
                </div>
            </section>

            <div class="wphb-actions">
                <button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'wp-http-blocker' ); ?></button>
            </div>
        </form>
    </div>
    <?php
}
