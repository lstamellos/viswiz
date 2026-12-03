<?php
use PHPUnit\Framework\TestCase;

final class PublicChartAccessibilityTest extends TestCase {
    public function test_non_graph_charts_offer_summary_and_data_table(): void {
        $root = dirname( __DIR__ );
        $js   = file_get_contents( $root . '/assets/viswiz.js' );
        self::assertStringContainsString( 'addAccessibleData(container, spec);', $js );
        self::assertStringContainsString( "image.setAttribute('aria-describedby', id);", $js );
        self::assertStringContainsString( "el('th', { scope: 'col' }", $js );
        self::assertStringContainsString( "details.addEventListener('toggle'", $js, 'The table must be built lazily for large datasets.' );
        self::assertStringContainsString( 'TABLE_ROW_LIMIT = 1000', $js );

        $registry = file_get_contents( $root . '/src/Domain/Registry.php' );
        self::assertStringContainsString( "\$chart = array_merge( \$common, array( 'show_data_table', 'show_download' ) );", $registry );
        self::assertStringContainsString( "'show_data_table'       => \$enabled( 'show_data_table' ),", $registry );
        self::assertStringContainsString( "'show_data_table'", file_get_contents( $root . '/src/Frontend/Frontend.php' ) );
        self::assertStringContainsString( "'show_data_table'", file_get_contents( $root . '/src/Admin/VisualizationPreview.php' ) );

        $greek = json_decode( file_get_contents( $root . '/languages/viswiz-el-viswiz-frontend.json' ), true );
        self::assertArrayHasKey( 'Show data as table', $greek['locale_data']['messages'] );
    }
}
