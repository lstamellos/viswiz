<?php
use PHPUnit\Framework\TestCase;
use VisWiz\Domain\Registry;

final class ExtensionApiTest extends TestCase {
    protected function tearDown(): void {
        unset( $GLOBALS['viswiz_test_filters'] );
    }

    public function test_extensions_can_add_but_not_replace_renderers(): void {
        $GLOBALS['viswiz_test_filters']['viswiz_renderers'][] = static fn( array $renderers ): array => $renderers + array(
            'Heat Map' => array( 'label' => '<b>Heat</b> map', 'schemas' => array( 'categorical', 'nope' ), 'woo_live' => true, 'settings' => array( 'show_legend', 'Cell Size' ) ),
            'pie'      => array( 'label' => 'Hijacked', 'schemas' => array( 'graph' ) ),
            'empty'    => array( 'label' => 'No schema', 'schemas' => array( 'unknown' ) ),
        );
        $renderers = Registry::renderers();

        self::assertArrayHasKey( 'heatmap', $renderers );
        self::assertSame( 'Heat map', $renderers['heatmap']['label'] );
        self::assertSame( array( 'categorical' ), $renderers['heatmap']['schemas'] );
        self::assertTrue( $renderers['heatmap']['woo_live'] );
        self::assertContains( 'title', $renderers['heatmap']['settings'] );
        self::assertContains( 'cellsize', $renderers['heatmap']['settings'] );
        self::assertSame( 'Pie', $renderers['pie']['label'], 'Built-in renderers cannot be redefined.' );
        self::assertArrayNotHasKey( 'empty', $renderers, 'A renderer must support at least one known schema.' );
        self::assertTrue( Registry::renderer_supports_schema( 'heatmap', 'categorical' ) );
    }

    public function test_hooks_are_documented_and_applied(): void {
        $root     = dirname( __DIR__ );
        $frontend = file_get_contents( $root . '/src/Frontend/Frontend.php' );
        $docs     = file_get_contents( $root . '/docs/EXTENDING.md' );
        foreach ( array( 'viswiz_renderers', 'viswiz_public_payload', 'viswiz_payload_etag_parts', 'viswiz_sanitize_settings', 'viswiz_visualization_html' ) as $hook ) {
            self::assertStringContainsString( "`{$hook}`", $docs, "{$hook} is not documented." );
        }
        foreach ( array( 'viswiz_public_payload', 'viswiz_payload_etag_parts', 'viswiz_sanitize_settings', 'viswiz_visualization_html' ) as $hook ) {
            self::assertStringContainsString( "'{$hook}'", $frontend );
        }
        self::assertStringContainsString( 'array_merge( $filtered, $clean )', $frontend, 'Core settings must keep their sanitized values.' );

        $js = file_get_contents( $root . '/assets/viswiz.js' );
        self::assertStringContainsString( 'registerRenderer', $js );
        self::assertStringContainsString( "'viswiz:rendered'", $js );
    }
}
