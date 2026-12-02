<?php
namespace VisWiz\Admin;

/**
 * Translatable labels for the WooCommerce query fields.
 *
 * Option values are stable identifiers stored in visualization meta; only the labels are translated.
 */
final class WooFieldChoices {
    public static function metrics(): array {
        return array(
            'revenue'  => __( 'Revenue', 'viswiz' ),
            'orders'   => __( 'Orders', 'viswiz' ),
            'quantity' => __( 'Items sold', 'viswiz' ),
        );
    }

    public static function group_by(): array {
        return array(
            'total'   => __( 'Total', 'viswiz' ),
            'month'   => __( 'Month', 'viswiz' ),
            'product' => __( 'Product', 'viswiz' ),
            'status'  => __( 'Status', 'viswiz' ),
        );
    }

    public static function period_modes(): array {
        return array(
            'relative' => __( 'Relative', 'viswiz' ),
            'fixed'    => __( 'Fixed dates', 'viswiz' ),
        );
    }

    public static function period_units(): array {
        return array(
            'days'   => __( 'Days', 'viswiz' ),
            'weeks'  => __( 'Weeks', 'viswiz' ),
            'months' => __( 'Months', 'viswiz' ),
            'years'  => __( 'Years', 'viswiz' ),
        );
    }

    public static function date_bases(): array {
        return array(
            'created'   => __( 'Order created', 'viswiz' ),
            'paid'      => __( 'Order paid', 'viswiz' ),
            'completed' => __( 'Order completed', 'viswiz' ),
        );
    }

    public static function revenue_bases(): array {
        return array(
            'gross'       => __( 'Order gross', 'viswiz' ),
            'net_items'   => __( 'Items net', 'viswiz' ),
            'gross_items' => __( 'Items + tax', 'viswiz' ),
        );
    }

    /**
     * Print <option> elements with stable values and translated labels.
     */
    public static function options( array $choices, string $selected ): void {
        foreach ( $choices as $value => $label ) {
            printf(
                '<option value="%1$s"%2$s>%3$s</option>',
                esc_attr( (string) $value ),
                selected( $selected, (string) $value, false ),
                esc_html( $label )
            );
        }
    }
}
