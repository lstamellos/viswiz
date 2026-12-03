<?php
use PHPUnit\Framework\TestCase;

final class RepositoryTransactionTest extends TestCase {
    private function source( string $path ): string {
        return file_get_contents( dirname( __DIR__ ) . '/' . $path );
    }

    public function test_dataset_repository_uses_one_transaction_helper(): void {
        $source = $this->source( 'src/Database/DatasetRepository.php' );
        self::assertSame( 1, substr_count( $source, "'START TRANSACTION'" ), 'Transactions must go through DatasetRepository::transaction().' );
        self::assertMatchesRegularExpression( "/if \\( is_wp_error\\( \\\$result \\) \\) \\{\\s+\\\$wpdb->query\\( 'ROLLBACK' \\);\\s+\\} else \\{\\s+\\\$wpdb->query\\( 'COMMIT' \\);/", $source );
        self::assertStringContainsString( 'catch ( \\Throwable $error )', $source );
        foreach ( array( 'save_row', 'delete_row', 'save_node', 'delete_node', 'save_edge', 'delete_edge' ) as $method ) {
            preg_match( '/public function ' . $method . '\(.*?\n    }\n/s', $source, $match );
            self::assertNotEmpty( $match, $method );
            self::assertStringContainsString( '$this->targeted_write(', $match[0], "{$method} must use the shared targeted-write path." );
        }
    }

    public function test_legacy_write_routes_announce_their_successor(): void {
        $api = $this->source( 'src/Rest/Api.php' );
        self::assertSame( 6, substr_count( $api, 'return self::deprecated( self::respond(' ) );
        self::assertStringContainsString( "\$response->header( 'Deprecation', 'true' );", $api );
        self::assertStringContainsString( 'rel="successor-version"', $api );
    }
}
