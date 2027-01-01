<?php
/** Disposable Multisite fixture. */
require_once '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

if ( ! is_multisite() ) { throw new RuntimeException( 'Expected Multisite.' ); }
wp_set_current_user( 1 );
$main = get_current_blog_id();
$domain = get_network()->domain;
$path = trailingslashit( get_network()->path );
$second = wpmu_create_blog( $domain, $path . 'parish-before/', 'Before activation', 1 );
if ( is_wp_error( $second ) ) { throw new RuntimeException( $second->get_error_message() ); }
$plugin = 'georg-kloster-prihod-core/georg-kloster-prihod-core.php';
$result = activate_plugin( $plugin, '', true );
if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
$third = wpmu_create_blog( $domain, $path . 'parish-after/', 'After activation', 1 );
if ( is_wp_error( $third ) ) { throw new RuntimeException( $third->get_error_message() ); }
foreach ( array( $main, $second, $third ) as $id ) {
    switch_to_blog( $id );
    try {
        $role = get_role( 'administrator' );
        foreach ( array( 'manage_gkpc_profile', 'manage_gkpsch_schedule', 'manage_gkpsch_settings' ) as $cap ) {
            if ( ! $role || ! $role->has_cap( $cap ) ) { throw new RuntimeException( 'Missing ' . $cap . ' on site ' . $id ); }
        }
        if ( get_option( 'gkpsch_calendar_provider' ) ) { throw new RuntimeException( 'Network activation must not opt sites in.' ); }
    } finally { restore_current_blog(); }
}
if ( $main !== get_current_blog_id() ) { throw new RuntimeException( 'Site context leaked.' ); }
file_put_contents( '/results/parish-network-result.txt', 'PARISH_MULTISITE_OK' );
