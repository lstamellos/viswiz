<?php
use PHPUnit\Framework\TestCase;

final class ObjectPermissionsIntegrationTest extends TestCase {
    private function source( string $path ): string {
        return file_get_contents( dirname( __DIR__ ) . '/' . $path );
    }

    public function test_dataset_ownership_and_explicit_editors_are_checked_centrally(): void {
        $source = $this->source( 'src/Access/Permissions.php' );
        self::assertStringContainsString( "dataset['created_by']", $source );
        self::assertStringContainsString( 'dataset_editors( $id )', $source );
        self::assertStringContainsString( "user_can( \$user_id, 'edit_posts' )", $source );
        self::assertStringContainsString( "user_can( \$user_id, 'edit_viswiz_datasets' )", $source );
    }

    public function test_visualization_ownership_and_wordpress_meta_cap_mapping(): void {
        $source = $this->source( 'src/Access/Permissions.php' );
        self::assertStringContainsString( "'map_meta_cap'", $source );
        self::assertStringContainsString( "post_author", $source );
        self::assertStringContainsString( 'visualization_editors( $post_id )', $source );
        self::assertStringContainsString( "array( 'do_not_allow' )", $source );
    }

    public function test_dataset_mutation_endpoints_use_object_access(): void {
        foreach ( array( 'src/Rest/Api.php', 'src/Rest/DatasetEditorApi.php', 'src/Rest/SpreadsheetEditorApi.php', 'src/Rest/ImportApi.php' ) as $path ) {
            self::assertStringContainsString( 'Permissions::can_edit_dataset', $this->source( $path ), $path );
        }
    }

    public function test_permission_edits_require_nonce_and_cannot_grant_manager_role(): void {
        $ui = $this->source( 'src/Access/EditorUi.php' );
        $permissions = $this->source( 'src/Access/Permissions.php' );
        self::assertStringContainsString( 'check_admin_referer', $ui );
        self::assertStringContainsString( 'wp_verify_nonce', $ui );
        self::assertStringContainsString( 'Permissions::save_dataset', $ui );
        self::assertStringContainsString( 'Permissions::save_visualization', $ui );
        self::assertStringContainsString( '! self::manager( get_current_user_id() )', $permissions );
    }
    public function test_access_picker_uses_scoped_name_and_username_autocomplete(): void {
        $ui = $this->source( 'src/Access/EditorUi.php' );
        $api = $this->source( 'src/Access/UserSearchApi.php' );
        $js = $this->source( 'assets/viswiz-access-control.js' );
        self::assertStringContainsString( 'UserSearchApi::register()', $this->source( 'src/Plugin.php' ) );
        self::assertStringContainsString( "'/access/users'", $api );
        self::assertStringContainsString( 'Permissions::can_manage_dataset', $api );
        self::assertStringContainsString( 'Permissions::can_manage_visualization', $api );
        self::assertStringContainsString( "'user_login', 'display_name'", $api );
        self::assertStringContainsString( "'capability'     => 'edit_posts'", $api );
        self::assertStringNotContainsString( "'user_email'", $api );
        self::assertStringContainsString( "data-viswiz-user-picker", $ui );
        self::assertStringContainsString( 'viswiz_access[', $ui );
        self::assertStringContainsString( 'data-viswiz-user-search', $ui );
        self::assertStringContainsString( 'AbortController', $js );
        self::assertStringContainsString( 'setTimeout', $js );
        self::assertStringContainsString( 'aria-activedescendant', $js );
        self::assertStringContainsString( "hidden.name = mode", $js );
    }

    public function test_inline_rest_permission_callbacks_receive_the_request_they_read(): void {
        foreach ( glob( dirname( __DIR__ ) . '/src/{Rest,Access}/*.php', GLOB_BRACE ) as $path ) {
            foreach ( file( $path ) as $number => $line ) {
                if ( ! str_contains( $line, "'permission_callback'" ) || ! str_contains( $line, '$request' ) || ! str_contains( $line, 'fn(' ) ) {
                    continue;
                }
                self::assertMatchesRegularExpression( '/fn\(\s*\\\\?(WP_REST_Request\s+)?\$request\s*\)/', $line, basename( $path ) . ':' . ( $number + 1 ) . ' reads $request without declaring it.' );
            }
        }
    }

    public function test_dataset_binding_and_woocommerce_live_data_are_authorized(): void {
        $permissions = $this->source( 'src/Access/Permissions.php' );
        $admin = $this->source( 'src/Admin/Admin.php' );
        $preview_api = $this->source( 'src/Rest/VisualizationPreviewApi.php' );
        $preview = $this->source( 'src/Admin/VisualizationPreview.php' );
        $api = $this->source( 'src/Rest/Api.php' );

        self::assertStringContainsString( "user_can( \$user_id, 'view_woocommerce_reports' )", $permissions );
        self::assertStringContainsString( '! Permissions::can_edit_dataset( $dataset_id )', $admin );
        self::assertStringContainsString( 'if ( $woo_config_owned ) {', $admin );
        self::assertStringContainsString( 'Permissions::can_use_woo_live()', $preview_api );
        self::assertStringNotContainsString( "!== 'dataset'", $preview_api );
        self::assertStringNotContainsString( "\$_POST['viswiz_source_type']", $preview );
        self::assertStringContainsString( 'Permissions::can_read_unpublished_visualization( $id )', $api );
    }
}
