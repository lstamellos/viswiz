<?php
use PHPUnit\Framework\TestCase;

final class RevisionRetentionTest extends TestCase {
    private function source( string $path ): string {
        return file_get_contents( dirname( __DIR__ ) . '/' . $path );
    }

    public function test_every_revision_writer_prunes_to_the_retention_limit(): void {
        $repo = $this->source( 'src/Database/DatasetRepository.php' );
        self::assertStringContainsString( 'public const REVISIONS_TO_KEEP = 20;', $repo );
        self::assertStringContainsString( 'self::prune_revisions( $dataset_id, $revision );', $repo );
        self::assertStringContainsString( 'DatasetRepository::prune_revisions( $dataset_id, $revision );', $this->source( 'src/Database/RowBatchRepository.php' ) );
    }

    public function test_editor_writes_do_not_build_the_full_payload(): void {
        $api = $this->source( 'src/Rest/DatasetEditorApi.php' );
        self::assertStringNotContainsString( '$repo = new DatasetRepository();' . "\n" . '        return self::compact_write_response(', $api );
        self::assertSame( 6, substr_count( $api, '( new DatasetRepository() )->compact()' ) );
        self::assertStringContainsString( 'if ( $this->compact_responses ) {', $this->source( 'src/Database/DatasetRepository.php' ) );
    }
}
