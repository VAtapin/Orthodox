<?php
namespace GeorgKlosterPrihodSchedule;

defined( 'ABSPATH' ) || exit;

final class Admin {
    public static function menu(): void {
        add_submenu_page( 'gkpc', __( 'Schedule settings', 'georg-kloster-parish' ), __( 'Schedule settings', 'georg-kloster-parish' ), 'manage_gkpsch_settings', 'gkpsch-settings', array( self::class, 'settings_page' ) );
        add_submenu_page( null, __( 'Services', 'georg-kloster-parish' ), __( 'Services', 'georg-kloster-parish' ), 'manage_gkpsch_schedule', 'gkpsch', array( self::class, 'render' ) );
    }
    public static function settings(): void {
        // Calendar settings register their own Settings API groups.
    }
    public static function render(): void {
        if ( ! current_user_can( 'manage_gkpsch_schedule' ) ) { wp_die( esc_html__( 'Access denied.', 'georg-kloster-parish' ) ); }
        echo '<div class="wrap"><h1>' . esc_html__( 'Service schedule', 'georg-kloster-parish' ) . '</h1><p><a class="button button-primary" href="' . esc_url( admin_url( 'edit.php?post_type=gkpsch_service' ) ) . '">' . esc_html__( 'Manage services', 'georg-kloster-parish' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=gkpc_location' ) ) . '">' . esc_html__( 'Manage places', 'georg-kloster-parish' ) . '</a></p></div>';
    }
    public static function settings_page(): void {
        if ( ! current_user_can( 'manage_gkpsch_settings' ) ) { wp_die( esc_html__( 'Access denied.', 'georg-kloster-parish' ) ); }
        echo '<div class="wrap"><h1>' . esc_html__( 'Schedule settings', 'georg-kloster-parish' ) . '</h1>';
        Calendar_Provider::render();
        Calendar_Icons::render();
        Calendar_Reminders::render();
        \GeorgKlosterPrihodCore\Blocks::help();
        echo '</div>';
    }
}
