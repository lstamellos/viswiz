<?php
use PHPUnit\Framework\TestCase;

final class PublicPayloadCacheTest extends TestCase {
    public function test_public_payload_is_revalidated_from_metadata_before_loading_data(): void {
        $api = file_get_contents( dirname( __DIR__ ) . '/src/Rest/Api.php' );
        $frontend = file_get_contents( dirname( __DIR__ ) . '/src/Frontend/Frontend.php' );
        self::assertStringContainsString( 'Frontend::payload_etag( $id )', $api );
        self::assertStringContainsString( "new WP_REST_Response( null, 304, \$headers )", $api );
        self::assertStringContainsString( "wp_cache_get( \$etag, 'viswiz_payloads' )", $api );
        self::assertLessThan( strpos( $api, 'Frontend::get_payload( $id )' ), strpos( $api, '304' ) );
        self::assertStringContainsString( "(int) \$dataset['revision']", $frontend );
        self::assertStringContainsString( "'woo_live' === get_post_meta( \$post_id, '_viswiz_source_type', true )", $frontend );
    }
}
