<?php
require_once dirname( __DIR__ ) . '/src/Domain/Registry.php';
require_once dirname( __DIR__ ) . '/src/Domain/GraphValidator.php';

// Minimal WordPress hook stubs so pure-PHP tests can load code that applies filters.
// Tests register callbacks in $GLOBALS['viswiz_test_filters'][ $hook ].
if ( ! function_exists( 'apply_filters' ) ) {
    function apply_filters( string $hook, $value, ...$args ) {
        foreach ( $GLOBALS['viswiz_test_filters'][ $hook ] ?? array() as $callback ) {
            $value = $callback( $value, ...$args );
        }
        return $value;
    }
}
if ( ! function_exists( 'sanitize_key' ) ) {
    function sanitize_key( $key ): string {
        return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
    }
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
    function sanitize_text_field( $text ): string {
        return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $text ) ) );
    }
}
