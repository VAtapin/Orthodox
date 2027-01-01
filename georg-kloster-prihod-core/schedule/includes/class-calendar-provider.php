<?php
namespace GeorgKlosterPrihodSchedule;
defined( 'ABSPATH' ) || exit;

/** Public calendar connection and local cache owned by Schedule. */
final class Calendar_Provider {
    public const OPTION = 'gkpsch_calendar_provider';
    private const DEFAULT_ORIGIN = 'https://bible-desktop.com';

    public static function options(): array {
        $saved = get_option( self::OPTION, array() );
        $profile = is_array( $saved ) && in_array( $saved['profile'] ?? '', array( 'typikon-strict', 'parish' ), true ) ? $saved['profile'] : 'typikon-strict';
        return array( 'origin' => self::DEFAULT_ORIGIN, 'profile' => $profile, 'enabled' => is_array( $saved ) && true === ( $saved['enabled'] ?? false ) );
    }

    public static function enabled(): bool { return self::options()['enabled']; }

    public static function setup_notice(): void {
        if ( self::enabled() || ! current_user_can( 'manage_gkpsch_settings' ) ) { return; }
        echo '<div class="notice notice-info" id="gkpsch-calendar-setup"><p><strong>' . esc_html__( 'Bible Desktop calendar is not connected', 'georg-kloster-prihod-core' ) . '</strong></p>';
        echo '<p>' . esc_html__( 'You can create and publish worship schedules without Bible Desktop. Connect it to add feast names, commemorations, liturgical marks, automatic vestment colors, day icons and weekly feast reminders.', 'georg-kloster-prihod-core' ) . '</p>';
        echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=gkpsch-settings#gkpsch-calendar-service' ) ) . '">' . esc_html__( 'Go to Bible Desktop settings', 'georg-kloster-prihod-core' ) . '</a></p></div>';
    }

    public static function sanitize( $input ): array {
        $previous = self::options();
        if ( ! is_array( $input ) ) { return $previous; }
        $profile = isset( $input['profile'] ) && is_string( $input['profile'] ) ? sanitize_key( $input['profile'] ) : '';
        if ( ! in_array( $profile, array( 'typikon-strict', 'parish' ), true ) ) {
            add_settings_error( self::OPTION, 'profile', __( 'Invalid calendar profile.', 'georg-kloster-prihod-core' ) );
            $profile = $previous['profile'];
        }
        return array( 'origin' => self::DEFAULT_ORIGIN, 'profile' => $profile, 'enabled' => in_array( $input['enabled'] ?? false, array( true, '1' ), true ) );
    }

    public static function render(): void {
        $options = self::options();
        echo '<h2 id="gkpsch-calendar-service">' . esc_html__( 'Calendar service', 'georg-kloster-prihod-core' ) . '</h2>';
        echo '<p>' . esc_html__( 'You can create and publish worship schedules without Bible Desktop. Connect it to add feast names, commemorations, liturgical marks, automatic vestment colors, day icons and weekly feast reminders.', 'georg-kloster-prihod-core' ) . '</p>';
        settings_errors( self::OPTION );
        echo '<form action="' . esc_url( admin_url( 'options.php' ) ) . '" method="post">';
        settings_fields( self::OPTION );
        echo '<p><label><input type="checkbox" name="' . esc_attr( self::OPTION ) . '[enabled]" value="1"' . checked( $options['enabled'], true, false ) . '> ' . esc_html__( 'Enable the Bible Desktop calendar', 'georg-kloster-prihod-core' ) . '</label></p>';
        echo '<p>' . esc_html__( 'When enabled, this site contacts bible-desktop.com with calendar dates, a language and the selected profile, and loads calendar images and liturgical marks. Visitor contact details are not sent.', 'georg-kloster-prihod-core' ) . '</p>';
        echo '<p><a href="' . esc_url( self::DEFAULT_ORIGIN ) . '">Bible Desktop</a></p>';
        echo '<p><label>' . esc_html__( 'Calendar profile', 'georg-kloster-prihod-core' ) . ' <input type="text" required name="' . esc_attr( self::OPTION ) . '[profile]" value="' . esc_attr( $options['profile'] ) . '"></label></p>';
        submit_button( __( 'Save calendar service', 'georg-kloster-prihod-core' ) );
        echo '</form>';
    }

    public static function request( string $path, array $query ) {
        if ( ! in_array( $path, array( 'day', 'month' ), true ) ) { return new \WP_Error( 'calendar_path', __( 'Unknown calendar request.', 'georg-kloster-prihod-core' ) ); }
        $options = self::options();
        if ( ! $options['enabled'] ) { return new \WP_Error( 'calendar_disabled', __( 'The Bible Desktop calendar is disabled.', 'georg-kloster-prihod-core' ) ); }
        $language = in_array( $query['lang'] ?? null, array( 'ru', 'de', 'pl', 'uk' ), true ) ? $query['lang'] : Calendar_Adapter::language();
        $query = self::date_query( $path, $query );
        if ( ! $query ) { return new \WP_Error( 'date', __( 'Invalid date.', 'georg-kloster-prihod-core' ), array( 'status' => 400 ) ); }
        $url = add_query_arg( $query + array( 'lang' => $language, 'profile' => $options['profile'] ), $options['origin'] . '/api/v1/calendar/' . $path );
        $key = 'gkpsch_cal_v2_' . md5( $url );
        $cached = get_transient( $key );
        if ( is_array( $cached ) ) { return $cached; }
        if ( get_transient( 'gkpsch_calendar_cooldown' ) ) { return new \WP_Error( 'calendar_busy', __( 'The calendar service is temporarily unavailable.', 'georg-kloster-prihod-core' ) ); }
        // The provider asks clients to leave at least 2.1 seconds between calls.
        $last = (float) get_option( 'gkpsch_calendar_last_request', 0 );
        $wait = 2.1 - ( microtime( true ) - $last );
        if ( $wait > 0 && $wait <= 2.1 ) { usleep( (int) ( $wait * 1000000 ) ); }
        update_option( 'gkpsch_calendar_last_request', microtime( true ), false );
        $response = wp_safe_remote_get( $url, array( 'timeout' => 25, 'redirection' => 0, 'limit_response_size' => 12 * 1024 * 1024, 'headers' => array( 'Accept' => 'application/json', 'X-Calendar-Client' => 'georg-kloster-prihod-schedule' ) ) );
        if ( is_wp_error( $response ) ) { return new \WP_Error( 'calendar_connection', __( 'Could not connect to the calendar service.', 'georg-kloster-prihod-core' ) ); }
        $status = wp_remote_retrieve_response_code( $response );
        if ( 200 !== $status ) {
            if ( in_array( $status, array( 429, 503 ), true ) ) { set_transient( 'gkpsch_calendar_cooldown', 1, min( 3600, max( 2, (int) wp_remote_retrieve_header( $response, 'retry-after' ) ) ) ); }
            return new \WP_Error( 'calendar_upstream', __( 'The calendar service did not return a successful response.', 'georg-kloster-prihod-core' ), array( 'status' => 503 ) );
        }
        $data = Calendar_Response::sanitize( $path, $query, json_decode( wp_remote_retrieve_body( $response ), true ) );
        if ( null === $data ) { return new \WP_Error( 'calendar_schema', __( 'The calendar returned invalid data.', 'georg-kloster-prihod-core' ), array( 'status' => 502 ) ); }
        $ttl = min( 300, max( 0, (int) wp_remote_retrieve_header( $response, 'x-calendar-application-cache-ttl' ) ) );
        if ( $ttl ) { set_transient( $key, $data, $ttl ); }
        return $data;
    }

    private static function date_query( string $path, array $query ): array {
        if ( 'day' === $path ) {
            $date = $query['date'] ?? '';
            return is_string( $date ) && Occurrences::date( $date ) ? array( 'date' => $date ) : array();
        }
        $year = $query['year'] ?? null;
        $month = $query['month'] ?? null;
        if ( ! is_int( $year ) || ! is_int( $month ) || $year > 9999 || ! checkdate( $month, 1, $year ) ) { return array(); }
        return array( 'year' => $year, 'month' => $month );
    }

    private static function icon_filename( $source ): array {
        return is_string( $source ) && preg_match( '~^' . preg_quote( self::DEFAULT_ORIGIN, '~' ) . '/storage/calendar-icons/([a-f0-9]{64})\.(png|webp|jpe?g|gif)$~D', $source, $match ) ? $match : array();
    }

    public static function valid_icon_source( $source ): bool { return (bool) self::icon_filename( $source ); }

    /** Only an image named by the configured calendar origin may be downloaded. */
    public static function icon_url( $source ): string {
        if ( ! self::enabled() || ! ( $match = self::icon_filename( $source ) ) ) { return ''; }
        $upload = wp_get_upload_dir();
        if ( ! empty( $upload['error'] ) ) { return ''; }
        $directory = trailingslashit( $upload['basedir'] ) . 'gkpsch-calendar';
        if ( is_link( $directory ) || ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) ) { return ''; }
        $filename = $match[1] . '.' . $match[2];
        $file = $directory . '/' . $filename;
        $url = trailingslashit( $upload['baseurl'] ) . 'gkpsch-calendar/' . $filename;
        if ( is_file( $file ) && ! is_link( $file ) ) { return $url; }
        $response = wp_safe_remote_get( $source, array( 'timeout' => 20, 'redirection' => 0, 'limit_response_size' => 5 * 1024 * 1024 ) );
        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) { return ''; }
        $body = wp_remote_retrieve_body( $response );
        $info = $body && strlen( $body ) <= 5 * 1024 * 1024 ? @getimagesizefromstring( $body ) : false;
        $mime = array( 'png' => 'image/png', 'webp' => 'image/webp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif' );
        if ( ! $info || $info['mime'] !== $mime[$match[2]] || $info[0] * $info[1] > 24000000 || ! hash_equals( $match[1], hash( 'sha256', $body ) ) ) { return ''; }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_tempnam -- Stage the validated bytes beside the final path for an atomic rename.
        $temporary = tempnam( $directory, 'icon-' );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomically promote the validated temporary image within the local filesystem.
        if ( ! $temporary || false === file_put_contents( $temporary, $body ) || ! rename( $temporary, $file ) ) { if ( $temporary ) { wp_delete_file( $temporary ); } return ''; }
        return $url;
    }

    public static function mark_url( $source ): string {
        return self::enabled() && self::valid_mark_source( $source ) ? self::DEFAULT_ORIGIN . $source : '';
    }
    public static function valid_mark_source( $source ): bool {
        return is_string( $source ) && (bool) preg_match( '~^/assets/typikon/(great|vigil|polyeleos|doxology|six-stichera)\.svg$~D', $source );
    }
}
