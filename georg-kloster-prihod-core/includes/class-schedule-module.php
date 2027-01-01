<?php
namespace GeorgKlosterPrihodCore;

defined( 'ABSPATH' ) || exit;

/** Keep the public Schedule identifiers while moving its implementation into Parish. */
final class Schedule_Module {
    private const LEGACY = 'georg-kloster-prihod-schedule/georg-kloster-prihod-schedule.php';

    public static function activate( bool $network_wide = false ): void {
        if ( is_plugin_active_for_network( self::LEGACY ) && ! $network_wide ) {
            wp_die( esc_html__( 'Activate Parish network-wide to replace a network-active Parish Schedule.', 'georg-kloster-prihod-core' ) );
        }
        if ( $network_wide && is_multisite() ) {
            $offset = 0;
            do {
                $sites = get_sites( array( 'network_id' => get_current_network_id(), 'fields' => 'ids', 'number' => 100, 'offset' => $offset, 'orderby' => 'id', 'order' => 'ASC' ) );
                foreach ( $sites as $site_id ) { self::install_site( (int) $site_id ); }
                $offset += count( $sites );
            } while ( count( $sites ) === 100 );
        } else {
            self::install_capabilities();
        }
        deactivate_plugins( self::LEGACY, true, $network_wide );
    }

    public static function initialize_site( \WP_Site $site ): void {
        $active = get_network_option( (int) $site->network_id, 'active_sitewide_plugins', array() );
        if ( isset( $active[ plugin_basename( GKPC_FILE ) ] ) ) { self::install_site( (int) $site->blog_id ); }
    }

    public static function upgrade_network_site(): void {
        if ( ! is_multisite() || get_option( 'gkpc_network_capabilities' ) ) { return; }
        $active = get_site_option( 'active_sitewide_plugins', array() );
        if ( isset( $active[ plugin_basename( GKPC_FILE ) ] ) ) { self::install_capabilities(); }
    }

    private static function install_site( int $site_id ): void {
        switch_to_blog( $site_id );
        try {
            self::install_capabilities();
        } finally {
            restore_current_blog();
        }
    }

    private static function install_capabilities(): void {
        Admin::activate();
        if ( ! class_exists( '\GeorgKlosterPrihodSchedule\Capabilities', false ) ) { require_once dirname( GKPC_FILE ) . '/schedule/includes/class-capabilities.php'; }
        \GeorgKlosterPrihodSchedule\Capabilities::install();
        if ( is_multisite() ) { update_option( 'gkpc_network_capabilities', 1, false ); }
    }

    public static function load(): void {
        // During a ZIP upgrade the old plugin may already be loaded in this request.
        // Let it finish once, then load the bundled implementation on the next request.
        if ( class_exists( '\GeorgKlosterPrihodSchedule\Plugin', false ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
            if ( ! is_plugin_active_for_network( self::LEGACY ) || is_plugin_active_for_network( plugin_basename( GKPC_FILE ) ) ) {
                deactivate_plugins( self::LEGACY, true, is_plugin_active_for_network( self::LEGACY ) );
            } else {
                add_action( 'admin_notices', static function () {
                    if ( 'plugins' !== ( get_current_screen()->id ?? '' ) || ! current_user_can( 'activate_plugins' ) ) { return; }
                    echo '<div class="notice notice-error"><p>' . esc_html__( 'Activate Parish network-wide to replace a network-active Parish Schedule.', 'georg-kloster-prihod-core' ) . '</p></div>';
                } );
            }
            return;
        }
        require_once dirname( GKPC_FILE ) . '/schedule/bootstrap.php';
    }
}
