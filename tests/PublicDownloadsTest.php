<?php
use PHPUnit\Framework\TestCase;

final class PublicDownloadsTest extends TestCase {
    public function test_downloads_are_opt_in_and_wired_through_settings(): void {
        $root     = dirname( __DIR__ );
        $registry = file_get_contents( $root . '/src/Domain/Registry.php' );
        self::assertStringContainsString( "'show_download'         => false,", $registry, 'Downloads must default to off.' );
        self::assertStringContainsString( "'show_download'", file_get_contents( $root . '/src/Frontend/Frontend.php' ) );
        self::assertStringContainsString( "'show_download'", file_get_contents( $root . '/src/Admin/VisualizationPreview.php' ) );
        self::assertStringContainsString( 'viswiz_settings[show_download]', file_get_contents( $root . '/src/Admin/Admin.php' ) );
        self::assertStringContainsString( "'show_download'", file_get_contents( $root . '/assets/viswiz-renderer-settings.js' ) );
    }

    public function test_csv_export_neutralizes_spreadsheet_formulas(): void {
        $js = file_get_contents( dirname( __DIR__ ) . '/assets/viswiz.js' );
        self::assertStringContainsString( "spec.settings?.show_download !== true", $js );
        self::assertStringContainsString( 'function csvCell(value)', $js );
        self::assertStringContainsString( "text = `'\${text}`", $js );
    }
}
