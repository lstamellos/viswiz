<?php
use PHPUnit\Framework\TestCase;

final class ReleaseHygieneTest extends TestCase {
    private string $root;

    protected function setUp(): void {
        $this->root = dirname( __DIR__ );
    }

    private function plugin_version(): string {
        preg_match( "/define\\( 'VISWIZ_VERSION', '([^']+)' \\);/", file_get_contents( $this->root . '/viswiz.php' ), $match );
        return $match[1] ?? '';
    }

    public function test_block_version_matches_plugin_version(): void {
        $block = json_decode( file_get_contents( $this->root . '/blocks/visualization/block.json' ), true );
        self::assertSame( $this->plugin_version(), $block['version'] );
    }

    public function test_plugin_header_declares_license(): void {
        $header = file_get_contents( $this->root . '/viswiz.php' );
        self::assertStringContainsString( ' * License: GPL-2.0-or-later', $header );
        $composer = json_decode( file_get_contents( $this->root . '/composer.json' ), true );
        self::assertSame( 'GPL-2.0-or-later', $composer['license'] );
    }

    public function test_test_output_is_not_committed_or_shipped(): void {
        self::assertFileDoesNotExist( $this->root . '/phpunit-output.txt' );
        $distignore = array_map( 'trim', file( $this->root . '/.distignore' ) );
        foreach ( array( 'tests', 'vendor', 'phpunit-output.txt', '.phpunit.cache', 'composer.lock', '.github' ) as $path ) {
            self::assertContains( $path, $distignore, "{$path} must be excluded from the release ZIP." );
        }
        $release = file_get_contents( $this->root . '/.github/workflows/release.yml' );
        self::assertStringContainsString( '--exclude-from=.distignore', $release );
        self::assertStringContainsString( '.zip.sha256', $release );
        self::assertStringContainsString( 'wp i18n make-pot', $release );
    }

    public function test_uninstall_is_opt_in_and_guarded(): void {
        $uninstall = file_get_contents( $this->root . '/uninstall.php' );
        self::assertStringContainsString( "defined( 'WP_UNINSTALL_PLUGIN' )", $uninstall );
        self::assertStringContainsString( "'1' !== (string) get_option( 'viswiz_delete_data_on_uninstall', '0' )", $uninstall );
        $page = file_get_contents( $this->root . '/src/Admin/DiagnosticsPage.php' );
        self::assertStringContainsString( "check_admin_referer( 'viswiz_save_uninstall_setting' )", $page );
        self::assertStringContainsString( "current_user_can( 'delete_plugins' )", $page );
    }

    public function test_woo_field_labels_are_translatable_with_stable_values(): void {
        $choices = file_get_contents( $this->root . '/src/Admin/WooFieldChoices.php' );
        foreach ( array( 'Revenue', 'Items sold', 'Relative', 'Fixed dates', 'Order gross', 'Items net', 'Items + tax' ) as $label ) {
            self::assertStringContainsString( "__( '{$label}', 'viswiz' )", $choices );
        }
        foreach ( array( 'Admin.php', 'DatasetEditorPage.php' ) as $file ) {
            $source = file_get_contents( $this->root . '/src/Admin/' . $file );
            self::assertStringNotContainsString( '>Relative<', $source );
            self::assertStringNotContainsString( "'Order gross'", $source );
            self::assertStringNotContainsString( '<option>days</option>', $source );
            self::assertStringContainsString( 'WooFieldChoices::options', $source );
        }
    }
}
