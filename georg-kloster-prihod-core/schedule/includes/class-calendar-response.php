<?php
namespace GeorgKlosterPrihodSchedule;
defined( 'ABSPATH' ) || exit;

/** Project a remote response onto the fields used by Parish and Connect Hub. */
final class Calendar_Response {
    public static function sanitize( string $path, array $query, $data ): ?array {
        if ( 'day' === $path ) {
            $day = self::day( $data['day'] ?? null, $query['date'], true );
            return $day ? array( 'day' => $day ) : null;
        }
        if ( ! is_array( $data['days'] ?? null ) ) { return null; }
        $month = sprintf( '%04d-%02d', $query['year'], $query['month'] );
        $days = array();
        foreach ( $data['days'] as $row ) {
            $day = self::day( $row, $month, false );
            if ( $day ) { $days[ $day['date'] ] = $day; }
        }
        return array( 'days' => array_values( $days ) );
    }

    private static function day( $row, string $period, bool $with_icons ): ?array {
        if ( ! is_array( $row ) || ! is_string( $row['date'] ?? null ) || ! Occurrences::date( $row['date'] ) || ! str_starts_with( $row['date'], $period ) || ! is_array( $row['events'] ?? null ) ) { return null; }
        $day = array( 'date' => $row['date'], 'events' => array() );
        foreach ( $row['events'] as $event ) {
            if ( ! is_array( $event ) || ! in_array( $event['category'] ?? null, array( 'commemoration', 'scripture-reading' ), true ) || ! is_numeric( $event['typeCode'] ?? null ) ) { continue; }
            $code = (int) $event['typeCode'];
            if ( $code < 0 || (float) $event['typeCode'] !== (float) $code ) { continue; }
            $title = self::text( $event['title'] ?? null );
            if ( '' === $title ) { continue; }
            $item = array( 'category' => $event['category'], 'typeCode' => $code, 'title' => $title );
            foreach ( array( 'veryShortTitle', 'description' ) as $key ) {
                if ( is_string( $event[ $key ] ?? null ) ) { $item[ $key ] = self::text( $event[ $key ] ); }
            }
            $mark = $event['typikonMark'] ?? null;
            if ( is_array( $mark ) && Calendar_Provider::valid_mark_source( $mark['svgSource'] ?? null ) ) {
                $item['typikonMark'] = array( 'label' => self::text( $mark['label'] ?? null ), 'svgSource' => $mark['svgSource'] );
            }
            $day['events'][] = $item;
        }
        if ( is_string( $row['oldStyleDate'] ?? null ) && preg_match( '/^\d{4}-\d{2}-(0[1-9]|[12]\d|3[01])$/D', $row['oldStyleDate'] ) ) { $day['oldStyleDate'] = $row['oldStyleDate']; }
        $day['foodLabel'] = self::text( $row['foodLabel'] ?? null );
        $vestment = $row['vestment'] ?? null;
        if ( is_array( $vestment ) ) {
            $colors = array( 'gold', 'white', 'blue', 'red', 'green', 'violet', 'black' );
            if ( in_array( $vestment['color'] ?? null, $colors, true ) ) {
                $day['vestment'] = array(
                    'color' => $vestment['color'],
                    'status' => sanitize_key( self::text( $vestment['status'] ?? null ) ),
                    'rule' => self::text( $vestment['rule'] ?? null ),
                    'candidateColors' => array_values( array_filter(
                        is_array( $vestment['candidateColors'] ?? null ) ? $vestment['candidateColors'] : array(),
                        static fn( $color ) => in_array( $color, $colors, true )
                    ) ),
                );
                if ( is_string( $vestment['label'] ?? null ) ) { $day['vestment']['label'] = self::text( $vestment['label'] ); }
                if ( is_array( $vestment['event'] ?? null ) && is_string( $vestment['event']['title'] ?? null ) ) {
                    $day['vestment']['event'] = array( 'title' => self::text( $vestment['event']['title'] ) );
                }
            }
        }
        if ( $with_icons ) {
            $day['icons'] = array();
            foreach ( is_array( $row['icons'] ?? null ) ? $row['icons'] : array() as $icon ) {
                if ( ! is_array( $icon ) ) { continue; }
                $images = array();
                foreach ( is_array( $icon['images'] ?? null ) ? $icon['images'] : array() as $image ) {
                    if ( Calendar_Provider::valid_icon_source( $image['url'] ?? null ) ) { $images[] = array( 'url' => $image['url'] ); }
                }
                $source = $icon['imageUrl'] ?? null;
                if ( Calendar_Provider::valid_icon_source( $source ) && ! in_array( $source, array_column( $images, 'url' ), true ) ) { $images[] = array( 'url' => $source ); }
                if ( $images ) { $day['icons'][] = array( 'title' => self::text( $icon['title'] ?? null ), 'attribution' => self::text( $icon['attribution'] ?? null ), 'images' => $images ); }
            }
        }
        return $day;
    }

    private static function text( $value ): string {
        return is_string( $value ) ? sanitize_text_field( $value ) : '';
    }
}
