<?php
namespace VisWiz\Frontend;

/**
 * Server-rendered text alternative for a visualization.
 *
 * Emitted inside <noscript> so visitors without JavaScript, feed readers and
 * non-rendering crawlers still get the visualization's title, a short summary
 * and its first rows (or graph nodes). The JavaScript renderer replaces the
 * container's children, so this never shows alongside the chart.
 *
 * Building it needs the full public payload, so the HTML is cached per payload
 * validator (the same ETag the REST endpoint uses): any change to the
 * visualization, its dataset revision, the locale or the plugin version yields
 * a new key. WooCommerce live visualizations have no validator and get only a
 * short notice, so page views never run a sales query.
 */
final class StaticFallback {
    public const ITEM_LIMIT = 100;

    private const CACHE_PREFIX = 'viswiz_fallback_';

    public static function render( int $post_id ): string {
        $etag = Frontend::payload_etag( $post_id );
        if ( null === $etag ) {
            return self::wrap( self::notice() );
        }

        $key    = self::CACHE_PREFIX . md5( $etag );
        $cached = get_transient( $key );
        if ( is_string( $cached ) ) {
            return $cached;
        }

        $payload = Frontend::get_payload( $post_id );
        $html    = is_wp_error( $payload ) ? self::wrap( self::notice() ) : self::wrap( self::body( $payload ) );
        set_transient( $key, $html, DAY_IN_SECONDS );
        return $html;
    }

    /**
     * @param array<string, mixed> $payload Public payload from Frontend::get_payload().
     */
    public static function body( array $payload ): string {
        $title = (string) ( $payload['settings']['title'] ?? '' );
        if ( '' === $title ) {
            $title = (string) ( $payload['title'] ?? '' );
        }

        $html = '<figure class="viswiz-fallback">';
        if ( '' !== $title ) {
            $html .= '<figcaption>' . esc_html( $title ) . '</figcaption>';
        }
        if ( 'graph' === ( $payload['schema'] ?? '' ) ) {
            $html .= self::graph( (array) ( $payload['data']['nodes'] ?? array() ), (array) ( $payload['data']['relations'] ?? array() ) );
        } else {
            $html .= self::table( (array) ( $payload['data']['rows'] ?? array() ), $title, (array) ( $payload['settings'] ?? array() ), (string) ( $payload['renderer'] ?? '' ) );
        }
        return $html . '</figure>';
    }

    private static function wrap( string $inner ): string {
        // Without JavaScript the loading message would never go away, so hide it here.
        return '<noscript><style>.viswiz-visualization>.viswiz-loading{display:none}</style>' . $inner . '</noscript>';
    }

    private static function notice(): string {
        return '<p class="viswiz-fallback">' . esc_html__( 'This visualization needs JavaScript to display.', 'viswiz' ) . '</p>';
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, mixed>             $settings
     */
    private static function table( array $rows, string $title, array $settings, string $renderer ): string {
        $total = count( $rows );
        if ( ! $total ) {
            return '<p>' . esc_html__( 'No data available.', 'viswiz' ) . '</p>';
        }

        $columns = self::columns( $rows, $settings, $renderer );
        $html    = '<p>' . esc_html(
            sprintf(
                /* translators: %d: number of data items */
                _n( '%d item.', '%d items.', $total, 'viswiz' ),
                $total
            )
        ) . '</p><table>';
        if ( '' !== $title ) {
            $html .= '<caption>' . esc_html( $title ) . '</caption>';
        }
        $html .= '<thead><tr>';
        foreach ( $columns as $column ) {
            $html .= '<th scope="col">' . esc_html( $column['label'] ) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ( array_slice( $rows, 0, self::ITEM_LIMIT ) as $row ) {
            $html .= '<tr>';
            foreach ( $columns as $index => $column ) {
                $tag   = 0 === $index ? 'th scope="row"' : 'td';
                $html .= '<' . $tag . '>' . esc_html( self::cell( $column['key'], $column['read']( $row ) ) ) . '</' . ( 0 === $index ? 'th' : 'td' ) . '>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        return $html . self::more( $total );
    }

    /**
     * Mirrors the JavaScript data table's columns so both alternatives agree.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, mixed>             $settings
     * @return array<int, array{key: string, label: string, read: callable}>
     */
    private static function columns( array $rows, array $settings, string $renderer ): array {
        $labels  = array(
            'label'     => __( 'Label', 'viswiz' ),
            'x_value'   => __( 'Date', 'viswiz' ),
            'x_numeric' => __( 'X', 'viswiz' ),
            'y_value'   => __( 'Y', 'viswiz' ),
            'value'     => __( 'Value', 'viswiz' ),
            'latitude'  => __( 'Latitude', 'viswiz' ),
            'longitude' => __( 'Longitude', 'viswiz' ),
        );
        $present = static fn( $value ): bool => null !== $value && '' !== $value;
        $columns = array();
        foreach ( $labels as $key => $label ) {
            foreach ( $rows as $row ) {
                if ( $present( $row[ $key ] ?? null ) ) {
                    $columns[] = array( 'key' => $key, 'label' => $label, 'read' => static fn( array $r ) => $r[ $key ] ?? null );
                    break;
                }
            }
        }
        foreach ( $rows as $row ) {
            if ( $present( $row['meta']['text'] ?? null ) ) {
                $columns[] = array( 'key' => 'text', 'label' => __( 'Text', 'viswiz' ), 'read' => static fn( array $r ) => $r['meta']['text'] ?? null );
                break;
            }
        }
        if ( 'progress' === $renderer ) {
            $default = (float) ( $settings['target'] ?? 0 );
            $columns[] = array(
                'key'   => 'target',
                'label' => __( 'Target', 'viswiz' ),
                'read'  => static function ( array $r ) use ( $default ) {
                    $target = (float) ( $r['meta']['target'] ?? 0 );
                    $target = $target ? $target : $default;
                    return $target ? $target : null;
                },
            );
        }
        if ( ! $columns ) {
            $columns[] = array( 'key' => 'label', 'label' => $labels['label'], 'read' => static fn( array $r ) => $r['label'] ?? null );
        }
        return $columns;
    }

    private static function cell( string $key, $value ): string {
        if ( null === $value || '' === $value ) {
            return '';
        }
        if ( in_array( $key, array( 'value', 'y_value', 'x_numeric', 'target' ), true ) && is_numeric( $value ) ) {
            $number = (float) $value;
            return number_format_i18n( $number, floor( $number ) === $number ? 0 : 2 );
        }
        return (string) $value;
    }

    /**
     * @param array<int, array<string, mixed>> $nodes
     * @param array<int, array<string, mixed>> $relations
     */
    private static function graph( array $nodes, array $relations ): string {
        $total = count( $nodes );
        if ( ! $total ) {
            return '<p>' . esc_html__( 'No data available.', 'viswiz' ) . '</p>';
        }
        $html = '<p>' . esc_html(
            sprintf(
                /* translators: 1: number of nodes, 2: number of relations */
                __( 'Network of %1$s nodes and %2$s relations.', 'viswiz' ),
                number_format_i18n( $total ),
                number_format_i18n( count( $relations ) )
            )
        ) . '</p><ul>';
        foreach ( array_slice( $nodes, 0, self::ITEM_LIMIT ) as $node ) {
            $name = (string) ( $node['title'] ?? '' );
            if ( '' === $name ) {
                $name = (string) ( $node['label'] ?? $node['slug'] ?? '' );
            }
            $html .= '<li>' . esc_html( $name ) . '</li>';
        }
        return $html . '</ul>' . self::more( $total );
    }

    private static function more( int $total ): string {
        if ( $total <= self::ITEM_LIMIT ) {
            return '';
        }
        return '<p>' . esc_html(
            sprintf(
                /* translators: 1: number of items shown, 2: total number of items */
                __( 'Showing the first %1$d of %2$d.', 'viswiz' ),
                self::ITEM_LIMIT,
                $total
            )
        ) . '</p>';
    }
}
