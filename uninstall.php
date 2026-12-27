<?php
/**
 * Remove Site Announcements data and capabilities when the plugin is uninstalled.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'site_announcements_settings' );

foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
    $role = get_role( $role_name );
    if ( $role ) {
        $role->remove_cap( 'manage_site_announcements' );
    }
}
