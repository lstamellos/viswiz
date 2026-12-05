<?php
use PHPUnit\Framework\TestCase;

final class ColorSchemeTest extends TestCase {
    private string $root;

    protected function setUp(): void {
        $this->root = dirname( __DIR__ );
    }

    public function test_frontend_detects_and_follows_the_page_color_scheme(): void {
        $js = file_get_contents( $this->root . '/assets/viswiz.js' );
        self::assertStringContainsString( 'data-viswiz-color-scheme', $js );
        self::assertStringContainsString( 'prefers-color-scheme: dark', $js );
        self::assertStringContainsString( 'new MutationObserver(queueSchemeCheck)', $js );
        self::assertStringContainsString( "container.setAttribute('data-viswiz-scheme', scheme)", $js );
        self::assertStringContainsString( 'GRID_COLORS[activeScheme]', $js );
        self::assertStringContainsString( 'themeOverlay', $js );
    }

    public function test_dark_scheme_css_exists_and_runtime_themes_portaled_dialogs(): void {
        $css     = file_get_contents( $this->root . '/assets/viswiz.css' );
        $runtime = file_get_contents( $this->root . '/assets/viswiz-graph-runtime.js' );
        self::assertStringContainsString( '.viswiz-visualization[data-viswiz-scheme="dark"]', $css );
        self::assertStringContainsString( 'var(--viswiz-surface,#fff)', $css );
        self::assertStringContainsString( 'window.VisWiz?.themeOverlay?.(overlay, owner)', $runtime );
    }
}
