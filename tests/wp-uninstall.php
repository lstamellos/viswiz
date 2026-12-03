<?php
/**
 * Runs last in the WordPress smoke job: it deletes VisWiz data when the opt-in is enabled.
 */
use VisWiz\Database\DatasetRepository;
use VisWiz\Support;

function viswiz_uninstall_assert( bool $condition, string $message ): void {
    if ( ! $condition ) {
        throw new RuntimeException( $message );
    }
}

global $wpdb;
$repo = new DatasetRepository();
$dataset_id = (int) $repo->create( array( 'name' => 'Uninstall fixture', 'schema_type' => 'categorical' ) );
viswiz_uninstall_assert( $dataset_id > 0, 'Could not create the uninstall fixture dataset.' );
$post_id = wp_insert_post( array( 'post_type' => 'viswiz_visualization', 'post_status' => 'publish', 'post_title' => 'Uninstall fixture' ) );
update_post_meta( $post_id, '_viswiz_dataset_id', $dataset_id );
$admin = get_user_by( 'login', 'admin' );
update_user_meta( $admin->ID, 'viswiz_visualization_presets_v1', array( 'fixture' => array() ) );
set_transient( 'viswiz_uninstall_fixture', 1, HOUR_IN_SECONDS );

$table_exists = static fn( string $suffix ): bool => Support::table( $suffix ) === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Support::table( $suffix ) ) );

define( 'WP_UNINSTALL_PLUGIN', 'viswiz/viswiz.php' );

// Default: deleting the plugin keeps every dataset and visualization.
delete_option( 'viswiz_delete_data_on_uninstall' );
include dirname( __DIR__ ) . '/uninstall.php';
viswiz_uninstall_assert( $table_exists( 'datasets' ), 'Uninstall without opt-in dropped the datasets table.' );
viswiz_uninstall_assert( null !== $repo->get( $dataset_id ), 'Uninstall without opt-in deleted a dataset.' );
viswiz_uninstall_assert( null !== get_post( $post_id ), 'Uninstall without opt-in deleted a visualization.' );
viswiz_uninstall_assert( false !== get_option( 'viswiz_db_schema_version', false ), 'Uninstall without opt-in deleted options.' );
viswiz_uninstall_assert( get_role( 'administrator' )->has_cap( 'manage_viswiz_settings' ), 'Uninstall without opt-in removed capabilities.' );

// Opted in: everything VisWiz owns is removed.
update_option( 'viswiz_delete_data_on_uninstall', '1', false );
include dirname( __DIR__ ) . '/uninstall.php';
wp_cache_flush();
foreach ( array( 'datasets', 'rows', 'nodes', 'edges', 'dataset_revisions' ) as $suffix ) {
    viswiz_uninstall_assert( ! $table_exists( $suffix ), "Opt-in uninstall kept the {$suffix} table." );
}
viswiz_uninstall_assert( null === get_post( $post_id ), 'Opt-in uninstall kept a visualization.' );
viswiz_uninstall_assert( '' === (string) get_post_meta( $post_id, '_viswiz_dataset_id', true ), 'Opt-in uninstall kept visualization meta.' );
$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'viswiz_' ) . '%', $wpdb->esc_like( '_transient_viswiz_' ) . '%' ) );
viswiz_uninstall_assert( 0 === $left, 'Opt-in uninstall kept VisWiz options or transients.' );
viswiz_uninstall_assert( '' === get_user_meta( $admin->ID, 'viswiz_visualization_presets_v1', true ), 'Opt-in uninstall kept user presets.' );
viswiz_uninstall_assert( ! get_role( 'administrator' )->has_cap( 'manage_viswiz_settings' ), 'Opt-in uninstall kept the settings capability.' );
viswiz_uninstall_assert( ! get_role( 'contributor' )->has_cap( 'edit_viswiz_datasets' ), 'Opt-in uninstall kept the contributor dataset capability.' );

echo "VisWiz uninstall checks passed.\n";
