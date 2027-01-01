<?php
use GeorgKlosterPrihodSchedule\Calendar_Adapter;
use GeorgKlosterPrihodSchedule\Calendar_Provider;

$http_before = count( $http );
ob_start(); \GeorgKlosterPrihodCore\Admin::page(); $parish_page = ob_get_clean();
$check( str_contains( $parish_page, 'id="gkpsch-calendar-setup"' ) && str_contains( $parish_page, 'page=gkpsch-settings#gkpsch-calendar-service' ), 'Parish page does not point to calendar setup.' );
$day = Calendar_Adapter::day( '2026-10-19' );
$check( ! Calendar_Provider::enabled() && array() === $day['feasts'] && array() === Calendar_Adapter::month( '2026-10-01' )['days'], 'Legacy options must not imply consent.' );
$check( '' === Calendar_Provider::mark_url( '/assets/typikon/great.svg' ) && '' === Calendar_Provider::icon_url( 'https://bible-desktop.com/storage/calendar-icons/' . str_repeat( 'a', 64 ) . '.png' ), 'Disabled integration exposed a remote image.' );
$check( $http_before === count( $http ), 'Disabled calendar contacted Bible Desktop.' );
update_option( Calendar_Provider::OPTION, Calendar_Provider::sanitize( array( 'profile' => 'parish', 'enabled' => '1' ) ) );
ob_start(); \GeorgKlosterPrihodCore\Admin::page(); $parish_page = ob_get_clean();
$check( ! str_contains( $parish_page, 'id="gkpsch-calendar-setup"' ), 'Connected installations still show the setup notice.' );
$fixture_reply = static function ( $pre, $args, $url ) {
    if ( ! str_contains( $url, '/api/v1/calendar/day' ) ) { return $pre; }
    return array(
        'headers' => array( 'x-calendar-application-cache-ttl' => '300' ),
        'response' => array( 'code' => 200 ),
        'body' => wp_json_encode( array( 'unused' => 'discard', 'day' => array(
            'date' => '2026-10-19',
            'events' => array(
                array( 'category' => 'commemoration', 'typeCode' => '2', 'title' => '<b>Feast</b>', 'private' => 'discard', 'typikonMark' => array( 'label' => 'Unsafe', 'svgSource' => 'https://unrelated.example/mark.svg' ) ),
                array( 'category' => 'scripture-reading', 'typeCode' => 204, 'title' => 'Reading' ),
                array( 'category' => 'commemoration', 'typeCode' => '2.5', 'title' => 'Invalid rank' ),
            ),
            'icons' => array( array( 'imageUrl' => 'https://unrelated.example/image.png' ) ),
            'vestment' => array( 'color' => 'violet', 'event' => array( 'title' => '<em>Reason</em>', 'other' => 'discard' ) ),
        ) ) ),
    );
};
add_filter( 'pre_http_request', $fixture_reply, 20, 3 );
$query = array( 'date' => '2026-10-19', 'lang' => 'de', 'profile' => 'bad', 'email' => 'private@example.test' );
$reply = Calendar_Provider::request( 'day', $query );
$url = end( $http );
$cache = get_transient( 'gkpsch_cal_v2_' . md5( $url ) );
$check( $http_before + 1 === count( $http ) && str_starts_with( $url, 'https://bible-desktop.com/api/v1/calendar/day?' ) && str_contains( $url, 'lang=de' ) && str_contains( $url, 'profile=parish' ) && ! str_contains( $url, 'email=' ), 'Calendar request sent data outside the allowlist.' );
$check( $cache === $reply && array( 'day' ) === array_keys( $cache ) && array( 'category' => 'commemoration', 'typeCode' => 2, 'title' => 'Feast' ) === $cache['day']['events'][0] && 2 === count( $cache['day']['events'] ) && array() === $cache['day']['icons'] && array( 'title' => 'Reason' ) === $cache['day']['vestment']['event'], 'Raw or malformed API data reached cache.' );
$check( $reply === Calendar_Provider::request( 'day', $query ) && $http_before + 1 === count( $http ), 'Sanitized cache did not prevent a repeat request.' );
remove_filter( 'pre_http_request', $fixture_reply, 20 );
update_option( Calendar_Provider::OPTION, Calendar_Provider::sanitize( array( 'profile' => 'invalid' ) ) );
$check( ! Calendar_Provider::enabled() && is_wp_error( Calendar_Provider::request( 'day', $query ) ) && $http_before + 1 === count( $http ), 'Disabling the integration did not take effect immediately.' );
$request = new WP_REST_Request( 'GET', '/gkpsch/v1/calendar-day' );
$request->set_query_params( array( 'date' => '2026-10-19' ) );
$administrator = get_current_user_id();
wp_set_current_user( 0 );
$check( 401 === rest_do_request( $request )->get_status(), 'Anonymous request accessed the administrator calendar endpoint.' );
wp_set_current_user( $administrator );
$check( 200 === rest_do_request( $request )->get_status() && $http_before + 1 === count( $http ), 'Administrator calendar lookup should work locally while disabled.' );
