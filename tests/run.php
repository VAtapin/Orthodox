<?php
require __DIR__ . '/bootstrap.php';

use Prihod\Capabilities;
use Prihod\Profile;
use Prihod\Directory;
use Prihod\Integration;
use Prihod\Integration_Registry;
use Prihod\Admin;

$count = 0;
function check( bool $condition, string $message ): void {
    global $count;
    ++$count;
    if ( ! $condition ) {
        throw new RuntimeException( $message );
    }
}

$GLOBALS['options'][ Profile::OPTION ] = array( 'name' => 'Existing', 'email' => 'valid@example.org', 'timezone' => 'Europe/Berlin' );
$profile = Profile::sanitize( array(
    'name' => '<b>Parish</b>', 'email' => 'broken', 'timezone' => '+02:00',
    'type' => 'unknown', 'language' => array( 'ru' ), 'website' => 'javascript:alert(1)',
    'injected' => 'ignored',
) );
check( 'Parish' === $profile['name'], 'Profile removes markup.' );
check( 'valid@example.org' === $profile['email'], 'Invalid email preserves saved value.' );
check( 'Europe/Berlin' === $profile['timezone'], 'Fixed offsets cannot replace DST-aware timezone.' );
check( 'parish' === $profile['type'] && 'ru_RU' === $profile['language'], 'Invalid enums and nested input are rejected.' );
check( '' === $profile['website'] && ! isset( $profile['injected'] ), 'Unsafe URLs and unknown input cannot persist.' );
check( count( $GLOBALS['errors'] ) === 5, 'Invalid fields report errors.' );
check( 'Existing' === Profile::sanitize( 'invalid' )['name'], 'Malformed payload preserves the profile.' );
$valid = Profile::sanitize( array( 'timezone' => 'America/New_York', 'language' => 'de_DE', 'type' => 'monastery', 'email' => '' ) );
check( 'America/New_York' === $valid['timezone'] && 'de_DE' === $valid['language'] && '' === $valid['email'], 'Valid updates and explicit clearing succeed.' );
$GLOBALS['timezone'] = '+02:00';
check( 'UTC' === Profile::defaults()['timezone'], 'Site offset does not silently become a timezone identifier.' );

$GLOBALS['roles']['administrator'] = new class {
    public array $caps = array();
    public function add_cap( $cap ) { $this->caps[ $cap ] = true; }
};
$GLOBALS['roles']['editor'] = clone $GLOBALS['roles']['administrator'];
Capabilities::install();
check( count( $GLOBALS['roles']['administrator']->caps ) === count( Capabilities::all() ), 'Administrator receives initial grants.' );
check( array() === $GLOBALS['roles']['editor']->caps, 'Editor does not receive parish or request access.' );
$GLOBALS['roles']['administrator']->caps = array();
Capabilities::maybe_upgrade();
check( array() === $GLOBALS['roles']['administrator']->caps, 'Ordinary boot does not restore revoked capabilities.' );
Directory::register();
foreach ( $GLOBALS['types'] as $args ) {
    check( ! $args['public'] && ! $args['show_in_rest'] && ! $args['publicly_queryable'], 'Directory has no accidental public or REST endpoint.' );
    check( array( 'manage_prihod' ) === array_values( array_unique( $args['capabilities'] ) ), 'Every directory operation requires its capability.' );
}

$GLOBALS['posts'][1] = (object) array( 'post_type' => 'prihod_location', 'post_status' => 'publish' );
$GLOBALS['posts'][2] = (object) array( 'post_type' => 'post', 'post_status' => 'publish' );
$GLOBALS['posts'][3] = (object) array( 'post_type' => 'prihod_location', 'post_status' => 'trash' );
$GLOBALS['posts'][4] = (object) array( 'post_type' => 'prihod_location', 'post_status' => 'draft' );
$details = Directory::sanitize( 'prihod_clergy', array( 'rank' => '<b>Priest</b>', 'location_ids' => array( '1', '4', '1' ) ), array() );
check( 'Priest' === $details['rank'] && array( 1, 4 ) === $details['location_ids'], 'Clergy can belong to multiple real locations without duplicates.' );
foreach ( array( array( '2' ), array( '3' ), array( '-1' ), array( array() ), 'invalid' ) as $ids ) {
    $result = Directory::sanitize( 'prihod_clergy', array( 'location_ids' => $ids ), $details );
    check( $details['location_ids'] === $result['location_ids'], 'Invalid relation never overwrites existing locations.' );
}
check( array() === Directory::sanitize( 'prihod_clergy', array(), $details )['location_ids'], 'Empty multi-select clears relationships.' );

$GLOBALS['meta'][1]['_prihod_details'] = array( 'address' => 'Original' );
$_POST = array( 'prihod_directory_nonce' => 'valid-prihod_directory_1', 'prihod_details' => array( 'address' => 'Updated' ) );
Directory::save( 1 );
check( 'Original' === Directory::details( 1 )['address'], 'Unauthorized save is rejected even with nonce.' );
$GLOBALS['caps'] = array( 'manage_prihod' => true, 'edit_post' => true );
$_POST['prihod_directory_nonce'] = 'invalid';
Directory::save( 1 );
check( 'Original' === Directory::details( 1 )['address'], 'Invalid nonce prevents writes.' );
$_POST['prihod_directory_nonce'] = 'valid-prihod_directory_1';
$GLOBALS['autosave'] = true;
Directory::save( 1 );
check( 'Original' === Directory::details( 1 )['address'], 'Autosaves cannot overwrite directory metadata.' );
$GLOBALS['autosave'] = false;
Directory::save( 1 );
check( 'Updated' === Directory::details( 1 )['address'], 'Authorized save with valid nonce succeeds.' );

$registry = new Integration_Registry();
$integration = new class implements Integration {
    public function id(): string { return 'calendar'; }
    public function describe(): array { return array( 'name' => 'Calendar' ); }
    public function health(): array { return array( 'status' => 'ready', 'message' => 'Local status' ); }
};
$registry->register( $integration );
check( $integration === $registry->get( 'calendar' ) && null === $registry->get( 'unknown' ), 'Registered adapters can be discovered.' );
try {
    $registry->register( $integration );
    check( false, 'Duplicate integration should throw.' );
} catch ( LogicException $error ) {
    check( true, 'Duplicate integration rejected.' );
}
$broken = new class implements Integration {
    public function id(): string { return 'broken'; }
    public function describe(): array { throw new RuntimeException( 'secret-api-key' ); }
    public function health(): array { return array(); }
};
check( 'ready' === $registry->report( $integration )['status'], 'Healthy adapter reports its state.' );
$report = $registry->report( $broken );
check( 'unavailable' === $report['status'] && ! str_contains( $report['message'], 'secret-api-key' ), 'Adapter failure is contained without leaking exception text.' );
$invalid = new class implements Integration {
    public function id(): string { return '../invalid'; }
    public function describe(): array { return array(); }
    public function health(): array { return array(); }
};
try {
    $registry->register( $invalid );
    check( false, 'Invalid ID should throw.' );
} catch ( InvalidArgumentException $error ) {
    check( true, 'Invalid ID rejected.' );
}

$admin = new Admin( $registry );
$admin->hooks();
check( 'manage_prihod' === $GLOBALS['hooks']['option_page_capability_prihod_profile'][0](), 'Profile Settings API uses its own capability.' );
$GLOBALS['caps'] = array();
foreach ( array( 'profile', 'configuration', 'integrations', 'overview' ) as $page ) {
    try {
        $admin->$page();
        check( false, 'Direct admin page access should be denied.' );
    } catch ( RuntimeException $error ) {
        check( 403 === $error->getCode(), 'Direct admin page access requires authorization.' );
    }
}
require __DIR__ . '/schedule-unit.php';
$request_input = array( 'name' => 'Visitor', 'email' => 'visitor@example.org', 'subject' => 'Question', 'body' => '<b>Text</b>' );
check( 'Text' === Prihod\Requests::validate( $request_input )['body'], 'Request payload strips markup.' );
foreach ( array( array( 'email' => 'invalid' ), array( 'name' => array() ), array( 'body' => str_repeat( 'a', 10001 ) ), array( 'subject' => '<b></b>' ) ) as $change ) {
    try { Prihod\Requests::validate( array_merge( $request_input, $change ) ); check( false, 'Invalid request should throw.' ); }
    catch ( InvalidArgumentException $error ) { check( true, 'Invalid request rejected.' ); }
}


check( 9 === count( Prihod\Calendar_Colors::labels() ), 'Automatic choice, seven vestment colors plus neutral choice.' );
check( 'blue' === Prihod\Calendar_Colors::recommendation( array( 'Покров Пресвятой Богородицы' ) )['color'], 'Pokrov recommends blue.' );
check( 'green' === Prihod\Calendar_Colors::recommendation( array( 'Pfingsten' ) )['color'], 'Pentecost recommendation supports German.' );
check( null === Prihod\Calendar_Colors::recommendation( array( 'Unknown feast' ) ) && null === Prihod\Calendar_Colors::recommendation( array( 'Покров', 'Троица' ) ), 'Unknown and conflicting feasts never invent a color.' );
try { Prihod\Calendar_Colors::validate( 'javascript:red' ); check( false, 'Invalid color rejected.' ); } catch ( InvalidArgumentException $e ) { check( true, 'Invalid color rejected.' ); }

require dirname( __DIR__ ) . '/georg-kloster-prihod-core/schedule/includes/class-occurrences.php';
require dirname( __DIR__ ) . '/georg-kloster-prihod-core/schedule/includes/class-calendar-colors.php';
require dirname( __DIR__ ) . '/georg-kloster-prihod-core/schedule/includes/class-calendar-provider.php';
require dirname( __DIR__ ) . '/georg-kloster-prihod-core/schedule/includes/class-calendar-adapter.php';
$GLOBALS['options']['gkpsch_calendar_provider'] = array( 'enabled' => true );
require dirname( __DIR__ ) . '/georg-kloster-prihod-core/schedule/includes/class-public-view.php';
$location_filter = new ReflectionMethod( GeorgKlosterPrihodSchedule\Public_View::class, 'location_filter_visible' );
check( ! $location_filter->invoke( null, 0, 0 ) && ! $location_filter->invoke( null, 1, 0 ), 'Schedule hides the place filter with zero or one published service place.' );
check( $location_filter->invoke( null, 2, 0 ) && ! $location_filter->invoke( null, 2, 617 ), 'Schedule shows the place filter only for multiple places and an unfixed block.' );
$weekend_rule = array( 'id' => 617, 'title' => 'Божественная литургия', 'description' => '', 'kind' => 'regular', 'date' => '2026-10-17', 'until' => '', 'weekdays' => array( 6, 7 ), 'time' => '10:00', 'end' => '', 'timezone' => 'Europe/Berlin', 'location_id' => 616, 'day_icon' => true, 'vestment_color' => 'auto', 'exceptions' => array() );
$weekend = GeorgKlosterPrihodSchedule\Occurrences::expand( $weekend_rule, new DateTimeImmutable( '2026-10-12 Europe/Berlin' ), new DateTimeImmutable( '2026-10-26 Europe/Berlin' ) );
$skip_rule = $weekend_rule; $skip_rule['exceptions'] = array( '2026-10-17' => array( 'action' => 'skip' ), '2026-10-18' => array( 'action' => 'cancel' ) );
$skip_events = GeorgKlosterPrihodSchedule\Occurrences::expand( $skip_rule, new DateTimeImmutable( '2026-10-12 Europe/Berlin' ), new DateTimeImmutable( '2026-10-26 Europe/Berlin' ) );
check( 3 === count( $skip_events ) && '2026-10-18' === $skip_events[0]['original_date'] && $skip_events[0]['cancelled'] && ! $skip_events[1]['cancelled'], 'Skipped dates disappear while cancellations and other occurrences remain.' );
check( array( '2026-10-17 10:00', '2026-10-18 10:00', '2026-10-24 10:00', '2026-10-25 10:00' ) === array_map( static fn( $event ) => $event['start']->format( 'Y-m-d H:i' ), $weekend ), 'Standalone Schedule expands only Saturday and Sunday liturgies at 10:00.' );
check( array( 'auto' ) === array_values( array_unique( array_column( $weekend, 'vestment_color' ) ) ), 'Calendar vestment color mode survives recurrence expansion.' );
$vestment_colors = array( 'gold' => 'gold', 'white' => 'white', 'blue' => 'blue', 'red' => 'red', 'green' => 'green', 'violet' => 'purple', 'black' => 'black' );
foreach ( $vestment_colors as $api_color => $plugin_color ) {
    $recommendation = GeorgKlosterPrihodSchedule\Calendar_Colors::day( array( 'events' => array( array( 'category' => 'commemoration', 'typeCode' => 1, 'title' => 'Conflicting local title' ) ), 'vestment' => array( 'color' => $api_color, 'label' => 'API label', 'status' => 'clear', 'rule' => 'API rule', 'event' => array( 'title' => 'API event' ) ) ) );
    check( $plugin_color === ( $recommendation['color'] ?? null ) && 'api' === $recommendation['source'], 'Calendar vestment API color maps to the schedule palette: ' . $api_color );
}
$ambiguous_vestment = GeorgKlosterPrihodSchedule\Calendar_Colors::day( array( 'vestment' => array( 'color' => 'gold', 'label' => 'API label', 'status' => 'ambiguous', 'rule' => 'API rule', 'event' => array( 'title' => 'API event' ), 'candidateColors' => array( 'blue', 'violet' ) ) ) );
check( 'gold' === $ambiguous_vestment['color'] && 'ambiguous' === $ambiguous_vestment['status'] && array( 'blue', 'purple' ) === $ambiguous_vestment['candidateColors'] && 'API event' === $ambiguous_vestment['reason'], 'Ambiguous API recommendation keeps its primary color and reports API candidates and event.' );
check( null === GeorgKlosterPrihodSchedule\Calendar_Colors::day( array( 'date' => '2026-10-14', 'events' => array( array( 'category' => 'commemoration', 'typeCode' => 1, 'title' => 'Покров Пресвятой Богородицы' ) ) ) ) && null === GeorgKlosterPrihodSchedule\Calendar_Colors::day( array( 'vestment' => array( 'color' => 'unknown' ) ) ), 'Missing or unknown API color never triggers local title inference.' );
check( array( 'title' => 'Вмч. Артемия (362)', 'short' => 'Вмч. Артемия', 'description' => '' ) === GeorgKlosterPrihodSchedule\Calendar_Adapter::primary_commemoration( array( 'events' => array( array( 'category' => 'commemoration', 'typeCode' => -20, 'title' => 'Generated weekday' ), array( 'category' => 'commemoration', 'typeCode' => 6, 'title' => 'Вмч. Артемия (362)', 'veryShortTitle' => 'Вмч. Артемия' ), array( 'category' => 'scripture-reading', 'typeCode' => 204, 'title' => 'Reading' ) ) ) ), 'Month calendar includes the provider\'s leading ordinary commemoration and skips generated labels and readings.' );
check( array( 'Вмч. Артемия (362)', 'Прав. отрока Артемия' ) === GeorgKlosterPrihodSchedule\Calendar_Adapter::commemorations( array( 'events' => array( array( 'category' => 'commemoration', 'typeCode' => -20, 'title' => 'Generated weekday' ), array( 'category' => 'commemoration', 'typeCode' => 6, 'title' => 'Вмч. Артемия (362)' ), array( 'category' => 'commemoration', 'typeCode' => 18, 'title' => 'Прав. отрока Артемия' ), array( 'category' => 'scripture-reading', 'typeCode' => 204, 'title' => 'Reading' ) ) ) ), 'Month day details include genuine commemorations, not liturgical texts.' );
check( array( 'Краткое имя', 'Второе' ) === GeorgKlosterPrihodSchedule\Calendar_Adapter::commemorations( array( 'events' => array( array( 'category' => 'commemoration', 'typeCode' => 6, 'title' => 'Очень длинное название памятования', 'veryShortTitle' => 'Краткое имя' ), array( 'category' => 'commemoration', 'typeCode' => 7, 'title' => 'Второе' ) ) ) ), 'Month details prefer concise calendar titles.' );
$all_memories = GeorgKlosterPrihodSchedule\Calendar_Adapter::liturgical( array( 'events' => array( array( 'category' => 'commemoration', 'typeCode' => 2, 'title' => 'Праздник', 'typikonMark' => array( 'label' => 'Типикон', 'svgSource' => '/assets/typikon/great.svg' ) ), array( 'category' => 'commemoration', 'typeCode' => 7, 'title' => 'Память 1' ), array( 'category' => 'commemoration', 'typeCode' => 18, 'title' => 'Память 2' ), array( 'category' => 'commemoration', 'typeCode' => -20, 'title' => 'Служебная метка' ), array( 'category' => 'scripture-reading', 'typeCode' => 204, 'title' => 'Чтение' ) ) ) );
check( array( 'Праздник', 'Память 1', 'Память 2' ) === $all_memories['memories'] && 'Типикон' === $all_memories['typikon']['label'], 'Schedule keeps every real commemoration alongside the provider typikon mark, skipping generated labels and readings.' );

require dirname( __DIR__ ) . '/georg-kloster-prihod/includes/article-image-layout.php';
$GLOBALS['caps']['edit_post'] = true;
$save_image_layout = $GLOBALS['hooks']['save_post_post'][0];
check( ! prihod_theme_wrap_featured_image( 99 ), 'Featured image wrapping is off by default.' );
$_POST = array( 'prihod_featured_image_layout_nonce' => 'valid-prihod_featured_image_layout_99', 'prihod_wrap_featured_image' => '1' );
$save_image_layout( 99 );
check( prihod_theme_wrap_featured_image( 99 ), 'Authorized post save enables featured image text wrapping.' );
$_POST['prihod_featured_image_layout_nonce'] = 'invalid';
$save_image_layout( 99 );
check( prihod_theme_wrap_featured_image( 99 ), 'Invalid nonce cannot change featured image layout.' );
$_POST = array( 'prihod_featured_image_layout_nonce' => 'valid-prihod_featured_image_layout_99' );
$save_image_layout( 99 );
check( ! prihod_theme_wrap_featured_image( 99 ), 'Unchecking the option restores the standalone image layout.' );

require dirname( __DIR__ ) . '/georg-kloster-prihod/includes/category-card-image.php';
check( 'center' === prihod_theme_category_image_position_value( 'invalid' ), 'Unknown category image positions safely fall back to centered cropping.' );
check( 'top' === prihod_theme_category_image_position_value( 'top' ) && 'bottom' === prihod_theme_category_image_position_value( 'bottom' ), 'Category image crop supports top and bottom alignment.' );

echo "Passed {$count} assertions (isolated unit tests).\n";
