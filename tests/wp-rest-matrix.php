<?php
/**
 * Behavioural permission matrix: every viswiz/v2 REST route × role → allowed or denied.
 *
 * "Denied" means the permission callback refused the request (401 for visitors, 403 for
 * signed-in users). "Allowed" means it passed the permission check; the handler may still
 * answer 4xx for the deliberately minimal request bodies used here. Every registered
 * viswiz/v2 route and method must appear in the matrix, so a new route cannot ship
 * without a decision about who may call it.
 */
use VisWiz\Access\Permissions;
use VisWiz\Database\DatasetRepository;

require_once ABSPATH . 'wp-admin/includes/user.php';

function viswiz_matrix_assert( bool $condition, string $message ): void {
    if ( ! $condition ) {
        throw new RuntimeException( $message );
    }
}

$suffix = wp_generate_password( 6, false, false );
$users  = array( 'anonymous' => 0 );
foreach ( array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' ) as $role ) {
    $users[ $role ] = (int) wp_insert_user( array( 'user_login' => "matrix_{$role}_{$suffix}", 'user_pass' => wp_generate_password(), 'role' => $role ) );
}
$users['other_contributor'] = (int) wp_insert_user( array( 'user_login' => "matrix_other_{$suffix}", 'user_pass' => wp_generate_password(), 'role' => 'contributor' ) );

$repo = new DatasetRepository();
wp_set_current_user( $users['administrator'] );
$admin_dataset = (int) $repo->create( array( 'name' => 'Matrix admin dataset', 'schema_type' => 'categorical' ) );
$graph_dataset = (int) $repo->create( array( 'name' => 'Matrix graph dataset', 'schema_type' => 'graph' ) );
$published     = (int) wp_insert_post( array( 'post_type' => 'viswiz_visualization', 'post_status' => 'publish', 'post_title' => 'Matrix published', 'post_author' => $users['administrator'] ) );
$draft         = (int) wp_insert_post( array( 'post_type' => 'viswiz_visualization', 'post_status' => 'draft', 'post_title' => 'Matrix draft', 'post_author' => $users['administrator'] ) );
foreach ( array( $published, $draft ) as $post_id ) {
    update_post_meta( $post_id, '_viswiz_dataset_id', $admin_dataset );
    update_post_meta( $post_id, '_viswiz_renderer', 'bar' );
    update_post_meta( $post_id, '_viswiz_source_type', 'dataset' );
}
wp_set_current_user( $users['contributor'] );
$own_dataset = (int) $repo->create( array( 'name' => 'Matrix contributor dataset', 'schema_type' => 'categorical' ) );
wp_set_current_user( 0 );

$uuid = '99999999-9999-4999-8999-999999999999';

// Who may edit each dataset (owner, managers). Authors, other contributors and subscribers may not.
$edit_admin_dataset = array( 'administrator', 'editor' );
$edit_own_dataset   = array( 'administrator', 'editor', 'contributor' );
$creators           = array( 'administrator', 'editor', 'author', 'contributor', 'other_contributor' );
$everyone           = array_keys( $users );

$dataset_routes = static function ( int $dataset_id, array $allowed, string $label ) use ( $uuid ): array {
    return array(
        array( 'GET', "/viswiz/v2/datasets/{$dataset_id}", array(), $allowed, "{$label}: read" ),
        array( 'POST', "/viswiz/v2/datasets/{$dataset_id}", array(), $allowed, "{$label}: replace" ),
        array( 'POST', "/viswiz/v2/datasets/{$dataset_id}/rows", array(), $allowed, "{$label}: legacy row save" ),
        array( 'DELETE', "/viswiz/v2/datasets/{$dataset_id}/rows/{$uuid}", array(), $allowed, "{$label}: legacy row delete" ),
        array( 'GET', "/viswiz/v2/datasets/{$dataset_id}/rows", array(), $allowed, "{$label}: rows page" ),
        array( 'GET', "/viswiz/v2/datasets/{$dataset_id}/revisions", array(), $allowed, "{$label}: revisions" ),
        array( 'POST', "/viswiz/v2/datasets/{$dataset_id}/revisions/999999/restore", array(), $allowed, "{$label}: restore" ),
        array( 'POST', "/viswiz/v2/datasets/{$dataset_id}/editor/rows", array(), $allowed, "{$label}: editor row save" ),
        array( 'DELETE', "/viswiz/v2/datasets/{$dataset_id}/editor/rows/{$uuid}", array(), $allowed, "{$label}: editor row delete" ),
        array( 'POST', "/viswiz/v2/datasets/{$dataset_id}/editor/rows/batch", array(), $allowed, "{$label}: row batch" ),
        array( 'POST', "/viswiz/v2/datasets/{$dataset_id}/import/preview", array(), $allowed, "{$label}: import preview" ),
        array( 'POST', "/viswiz/v2/datasets/{$dataset_id}/import", array(), $allowed, "{$label}: import" ),
        array( 'POST', '/viswiz/v2/visualizations/preview', array( 'config' => array( 'source_type' => 'dataset', 'dataset_id' => $dataset_id, 'renderer' => 'bar' ) ), $allowed, "{$label}: preview" ),
    );
};

$cases = array_merge(
    $dataset_routes( $admin_dataset, $edit_admin_dataset, 'admin dataset' ),
    $dataset_routes( $own_dataset, $edit_own_dataset, 'contributor dataset' ),
    array(
        array( 'GET', "/viswiz/v2/datasets/{$graph_dataset}/nodes", array(), $edit_admin_dataset, 'graph: nodes page' ),
        array( 'GET', "/viswiz/v2/datasets/{$graph_dataset}/relations", array(), $edit_admin_dataset, 'graph: relations page' ),
        array( 'GET', "/viswiz/v2/datasets/{$graph_dataset}/nodes/options", array(), $edit_admin_dataset, 'graph: node options' ),
        array( 'POST', "/viswiz/v2/datasets/{$graph_dataset}/nodes", array(), $edit_admin_dataset, 'graph: legacy node save' ),
        array( 'DELETE', "/viswiz/v2/datasets/{$graph_dataset}/nodes/{$uuid}", array(), $edit_admin_dataset, 'graph: legacy node delete' ),
        array( 'POST', "/viswiz/v2/datasets/{$graph_dataset}/relations", array(), $edit_admin_dataset, 'graph: legacy relation save' ),
        array( 'DELETE', "/viswiz/v2/datasets/{$graph_dataset}/relations/{$uuid}", array(), $edit_admin_dataset, 'graph: legacy relation delete' ),
        array( 'POST', "/viswiz/v2/datasets/{$graph_dataset}/editor/nodes", array(), $edit_admin_dataset, 'graph: editor node save' ),
        array( 'DELETE', "/viswiz/v2/datasets/{$graph_dataset}/editor/nodes/{$uuid}", array(), $edit_admin_dataset, 'graph: editor node delete' ),
        array( 'POST', "/viswiz/v2/datasets/{$graph_dataset}/editor/relations", array(), $edit_admin_dataset, 'graph: editor relation save' ),
        array( 'DELETE', "/viswiz/v2/datasets/{$graph_dataset}/editor/relations/{$uuid}", array(), $edit_admin_dataset, 'graph: editor relation delete' ),
        // WooCommerce snapshots also need manage_woocommerce, which only administrators have here.
        array( 'POST', "/viswiz/v2/datasets/{$admin_dataset}/commerce-snapshot", array( 'expected_revision' => 999999 ), array( 'administrator' ), 'admin dataset: commerce snapshot' ),
        array( 'POST', "/viswiz/v2/datasets/{$own_dataset}/commerce-snapshot", array( 'expected_revision' => 999999 ), array( 'administrator' ), 'contributor dataset: commerce snapshot' ),
        // WooCommerce live previews need view_woocommerce_reports.
        array( 'POST', '/viswiz/v2/visualizations/preview', array( 'config' => array( 'source_type' => 'woo_live', 'renderer' => 'bar' ) ), array( 'administrator' ), 'woo live preview' ),
        array( 'GET', '/viswiz/v2/visualizations', array(), $creators, 'visualization list' ),
        array( 'GET', "/viswiz/v2/visualizations/{$published}", array(), $everyone, 'published visualization' ),
        array( 'GET', "/viswiz/v2/visualizations/{$draft}", array(), array( 'administrator', 'editor' ), 'draft visualization' ),
        array( 'GET', '/viswiz/v2/access/users', array( 'kind' => 'dataset', 'object_id' => $own_dataset, 'search' => 'matrix' ), $edit_own_dataset, 'user search: contributor dataset' ),
        array( 'GET', '/viswiz/v2/access/users', array( 'kind' => 'dataset', 'object_id' => $admin_dataset, 'search' => 'matrix' ), $edit_admin_dataset, 'user search: admin dataset' ),
        array( 'GET', '/viswiz/v2/access/users', array( 'kind' => 'visualization', 'object_id' => $draft, 'search' => 'matrix' ), array( 'administrator', 'editor' ), 'user search: visualization' ),
    )
);

// Every registered viswiz/v2 route and method must be covered.
$covered = array();
$server  = rest_get_server();
foreach ( $cases as $case ) {
    list( $method, $path ) = $case;
    foreach ( $server->get_routes( 'viswiz/v2' ) as $pattern => $handlers ) {
        if ( preg_match( '@^' . $pattern . '$@i', $path ) ) {
            $covered[ $pattern ][ $method ] = true;
        }
    }
}
$missing = array();
foreach ( $server->get_routes( 'viswiz/v2' ) as $pattern => $handlers ) {
    if ( '/viswiz/v2' === $pattern ) {
        continue;
    }
    foreach ( $handlers as $handler ) {
        foreach ( array_keys( array_filter( (array) $handler['methods'] ) ) as $method ) {
            if ( in_array( $method, array( 'PUT', 'PATCH' ), true ) && ! empty( $covered[ $pattern ]['POST'] ) ) {
                continue; // EDITABLE routes share one handler for POST, PUT and PATCH.
            }
            if ( empty( $covered[ $pattern ][ $method ] ) ) {
                $missing[] = "{$method} {$pattern}";
            }
        }
    }
}
viswiz_matrix_assert( ! $missing, "REST routes without a permission-matrix entry:\n  " . implode( "\n  ", $missing ) );

$failures = array();
foreach ( $cases as $case ) {
    list( $method, $path, $params, $allowed, $label ) = $case;
    foreach ( $users as $role => $user_id ) {
        wp_set_current_user( $user_id );
        $request = new WP_REST_Request( $method, $path );
        if ( 'GET' === $method ) {
            $request->set_query_params( $params );
        } else {
            $request->set_body_params( $params );
        }
        $status    = rest_do_request( $request )->get_status();
        $denied    = in_array( $status, array( 401, 403 ), true );
        $should    = in_array( $role, $allowed, true );
        $expected  = $should ? 'allowed' : ( 0 === $user_id ? '401' : '403' );
        $actual_ok = $should ? ! $denied : ( 0 === $user_id ? 401 === $status : 403 === $status );
        if ( ! $actual_ok ) {
            $failures[] = sprintf( '%-40s %-18s expected %-7s got %d', $label, $role, $expected, $status );
        }
    }
}
wp_set_current_user( 0 );
viswiz_matrix_assert( ! $failures, "Permission matrix mismatches:\n  " . implode( "\n  ", $failures ) );

viswiz_matrix_assert( Permissions::can_edit_dataset( $own_dataset, $users['contributor'] ), 'Fixture sanity: contributor lost access to their own dataset.' );

wp_set_current_user( $users['administrator'] );
foreach ( array( $published, $draft ) as $post_id ) {
    wp_delete_post( $post_id, true );
}
foreach ( array( $admin_dataset, $graph_dataset, $own_dataset ) as $dataset_id ) {
    $repo->delete_with_usage_cleanup( $dataset_id );
}
foreach ( $users as $user_id ) {
    if ( $user_id ) {
        wp_delete_user( $user_id );
    }
}

printf( "VisWiz REST permission matrix passed (%d cases × %d roles).\n", count( $cases ), count( $users ) );
