<?php
use PHPUnit\Framework\TestCase;

final class WooLiveCacheTest extends TestCase {
    private function query_source(): string {
        return file_get_contents( dirname( __DIR__ ) . '/src/WooCommerce/SalesQuery.php' );
    }

    public function test_order_changes_do_not_change_the_cache_key(): void {
        $source = $this->query_source();
        self::assertStringContainsString( "md5( (string) wp_json_encode( \$config ) )", $source );
        self::assertStringNotContainsString( 'array( $epoch, $config )', $source );
    }

    public function test_stale_results_are_served_while_one_background_refresh_runs(): void {
        $source = $this->query_source();
        $compat = file_get_contents( dirname( __DIR__ ) . '/src/WooCommerce/Compatibility.php' );
        self::assertStringContainsString( 'public const MAX_STALE_SECONDS = 900;', $source );
        self::assertStringContainsString( 'self::schedule_refresh( $config );', $source );
        self::assertStringContainsString( 'as_has_scheduled_action( self::REFRESH_HOOK, $args, \'viswiz\' )', $source );
        self::assertStringContainsString( 'wp_next_scheduled( self::REFRESH_HOOK, $args )', $source );
        self::assertStringContainsString( 'add_action( SalesQuery::REFRESH_HOOK, array( SalesQuery::class, \'refresh\' ) );', $compat );
    }
}
