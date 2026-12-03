<?php
namespace VisWiz\Update {
    // Namespaced stubs: unqualified WordPress calls inside GitHubUpdater resolve here first.
    function get_site_transient( $key ) { return \UpdaterResilienceTest::$transients[ $key ] ?? false; }
    function set_site_transient( $key, $value, $ttl = 0 ) { \UpdaterResilienceTest::$transients[ $key ] = $value; \UpdaterResilienceTest::$ttls[ $key ] = $ttl; return true; }
    function delete_site_transient( $key ) { unset( \UpdaterResilienceTest::$transients[ $key ] ); return true; }
    function wp_remote_get( $url, $args = array() ) { \UpdaterResilienceTest::$requests[] = $url; return ( \UpdaterResilienceTest::$responder )( $url ); }
    function is_wp_error( $value ) { return $value instanceof \WP_Error; }
    function wp_remote_retrieve_response_code( $response ) { return $response['code'] ?? 0; }
    function wp_remote_retrieve_body( $response ) { return $response['body'] ?? ''; }
    function esc_url_raw( $url ) { return (string) $url; }
    function sanitize_text_field( $value ) { return (string) $value; }
    function __( $text, $domain = 'default' ) { return $text; }
    function download_url( $url, $timeout = 300 ) { $file = tempnam( sys_get_temp_dir(), 'viswiz' ); file_put_contents( $file, \UpdaterResilienceTest::$zip ); return $file; }
    function wp_delete_file( $file ) { @unlink( $file ); }
}

namespace {
    use PHPUnit\Framework\TestCase;
    use VisWiz\Update\GitHubUpdater;

    if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
        define( 'HOUR_IN_SECONDS', 3600 );
    }
    if ( ! defined( 'VISWIZ_VERSION' ) ) {
        define( 'VISWIZ_VERSION', '0.0.0-test' );
    }
    if ( ! function_exists( 'download_url' ) ) {
        // Satisfies the updater's function_exists() check; calls resolve to the namespaced stub.
        function download_url( $url, $timeout = 300 ) { return \VisWiz\Update\download_url( $url, $timeout ); }
    }
    if ( ! class_exists( 'WP_Error' ) ) {
        class WP_Error {
            public function __construct( public string $code = '', public string $message = '' ) {}
            public function get_error_code(): string { return $this->code; }
        }
    }
    require_once dirname( __DIR__ ) . '/src/Update/GitHubUpdater.php';

    final class UpdaterResilienceTest extends TestCase {
        public static array $transients = array();
        public static array $ttls = array();
        public static array $requests = array();
        public static $responder;
        public static string $zip = 'zip-bytes';

        protected function setUp(): void {
            self::$transients = array();
            self::$ttls       = array();
            self::$requests   = array();
            self::$zip        = 'zip-bytes';
        }

        private static function release( bool $with_checksum ): array {
            $assets = array( array( 'name' => 'viswiz-9.9.9.zip', 'browser_download_url' => 'https://example.test/viswiz-9.9.9.zip' ) );
            if ( $with_checksum ) {
                $assets[] = array( 'name' => 'viswiz-9.9.9.zip.sha256', 'browser_download_url' => 'https://example.test/viswiz-9.9.9.zip.sha256' );
            }
            return array( 'code' => 200, 'body' => json_encode( array( 'tag_name' => 'v9.9.9', 'assets' => $assets ) ) );
        }

        public function test_failed_lookup_is_cached_for_an_hour(): void {
            self::$responder = static fn() => array( 'code' => 403, 'body' => '{"message":"rate limit"}' );
            self::assertFalse( GitHubUpdater::latest() );
            self::assertFalse( GitHubUpdater::latest() );
            self::assertFalse( GitHubUpdater::latest() );
            self::assertCount( 1, self::$requests, 'A failed release lookup must not be retried on every update check.' );
            self::assertSame( HOUR_IN_SECONDS, self::$ttls['viswiz_github_latest_release_v2'] );
        }

        public function test_network_error_and_missing_asset_are_cached_failures(): void {
            self::$responder = static fn() => new \WP_Error( 'http_request_failed' );
            self::assertFalse( GitHubUpdater::latest() );
            self::assertFalse( GitHubUpdater::latest() );
            self::assertCount( 1, self::$requests );

            self::$transients = array();
            self::$requests   = array();
            self::$responder  = static fn() => array( 'code' => 200, 'body' => json_encode( array( 'tag_name' => 'v9.9.9', 'assets' => array() ) ) );
            self::assertFalse( GitHubUpdater::latest() );
            self::assertFalse( GitHubUpdater::latest() );
            self::assertCount( 1, self::$requests );
        }

        public function test_forced_lookup_bypasses_cached_failure(): void {
            self::$responder = static fn() => array( 'code' => 500 );
            GitHubUpdater::latest();
            self::$responder = static fn() => self::release( true );
            $release = GitHubUpdater::latest( true );
            self::assertSame( '9.9.9', $release['version'] );
        }

        public function test_checksum_parsing_accepts_sha256sum_format_only(): void {
            $hash = hash( 'sha256', 'x' );
            self::assertSame( $hash, GitHubUpdater::parse_checksum( $hash . "  viswiz-9.9.9.zip\n" ) );
            self::assertSame( $hash, GitHubUpdater::parse_checksum( strtoupper( $hash ) ) );
            self::assertSame( '', GitHubUpdater::parse_checksum( 'not a checksum' ) );
            self::assertSame( '', GitHubUpdater::parse_checksum( substr( $hash, 1 ) ) );
        }

        private const PACKAGE = 'https://github.com/lstamellos/viswiz/releases/download/v9.9.9/viswiz-9.9.9.zip';

        public function test_download_is_installed_only_when_checksum_matches(): void {
            $checksum = hash( 'sha256', 'zip-bytes' );
            self::$responder = static fn( $url ) => $url === self::PACKAGE . '.sha256'
                ? array( 'code' => 200, 'body' => $checksum . "  viswiz-9.9.9.zip\n" )
                : array( 'code' => 500 );

            $file = GitHubUpdater::verified_download( false, self::PACKAGE );
            self::assertIsString( $file );
            self::assertSame( 'zip-bytes', file_get_contents( $file ) );
            @unlink( $file );

            self::$zip = 'tampered-bytes';
            $error = GitHubUpdater::verified_download( false, self::PACKAGE );
            self::assertInstanceOf( \WP_Error::class, $error );
            self::assertSame( 'viswiz_update_checksum_mismatch', $error->get_error_code() );
        }

        public function test_verification_does_not_depend_on_the_release_lookup(): void {
            // The release API is rate limited and its failure is cached; the checksum is still enforced.
            self::$responder = static fn() => array( 'code' => 403 );
            GitHubUpdater::latest();
            $checksum = hash( 'sha256', 'zip-bytes' );
            self::$responder = static fn( $url ) => str_ends_with( $url, '.sha256' ) ? array( 'code' => 200, 'body' => $checksum ) : array( 'code' => 403 );
            self::$zip = 'tampered-bytes';
            $error = GitHubUpdater::verified_download( false, self::PACKAGE );
            self::assertInstanceOf( \WP_Error::class, $error );
            self::assertSame( 'viswiz_update_checksum_mismatch', $error->get_error_code() );
        }

        public function test_missing_checksum_blocks_releases_that_must_have_one(): void {
            self::$responder = static fn() => array( 'code' => 404 );
            $error = GitHubUpdater::verified_download( false, self::PACKAGE );
            self::assertInstanceOf( \WP_Error::class, $error );
            self::assertSame( 'viswiz_update_checksum_unavailable', $error->get_error_code() );

            $error = GitHubUpdater::verified_download( false, 'https://github.com/lstamellos/viswiz/releases/download/v2.0.46/viswiz-2.0.46.zip' );
            self::assertInstanceOf( \WP_Error::class, $error );
        }

        public function test_pre_checksum_releases_and_other_packages_are_left_to_wordpress(): void {
            self::$responder = static fn() => array( 'code' => 404 );
            self::assertFalse( GitHubUpdater::verified_download( false, 'https://github.com/lstamellos/viswiz/releases/download/v2.0.45/viswiz-2.0.45.zip' ) );
            self::assertFalse( GitHubUpdater::verified_download( false, 'https://downloads.wordpress.org/plugin/other-plugin.zip' ) );
            self::assertFalse( GitHubUpdater::verified_download( false, 'https://github.com/someone/else/releases/download/v9.9.9/viswiz-9.9.9.zip' ) );
            self::assertSame( 'already-handled', GitHubUpdater::verified_download( 'already-handled', self::PACKAGE ) );
            self::assertCount( 0, array_filter( self::$requests, static fn( $url ) => ! str_starts_with( $url, 'https://github.com/lstamellos/viswiz/' ) ) );
        }
    }
}
