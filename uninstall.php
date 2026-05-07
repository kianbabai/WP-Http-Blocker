<?php
/**
 * Remove WP HTTP Blocker data on uninstall.
 *
 * @package WP_HTTP_Blocker
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

$wphb_options = [
    'wphb_blocked_hosts',
    'wphb_custom_blocked_hosts',
    'wphb_custom_allowed_patterns',
    'wphb_debug_logging',
    'wphb_disable_auto_updater',
    'wphb_disable_plugin_updates',
    'wphb_disable_theme_updates',
    'wphb_disable_core_updates',
];

foreach ( $wphb_options as $option ) {
    delete_option( $option );
}
