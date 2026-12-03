<?php
use VisWiz\Database\DatasetRepository;
use VisWiz\Domain\Registry;
use VisWiz\Frontend\Frontend;
use VisWiz\Database\Migrator;
use VisWiz\Support;
use VisWiz\WooCommerce\SalesQuery;

function viswiz_smoke_assert( bool $condition, string $message ): void {
    if ( ! $condition ) {
        throw new RuntimeException( $message );
    }
}

viswiz_smoke_assert( (int) get_option( 'viswiz_db_schema_version' ) === VISWIZ_DB_VERSION, 'DB migration did not complete.' );

$repo = new DatasetRepository();
$id = $repo->create( array( 'name' => 'CI graph', 'schema_type' => 'graph' ) );
viswiz_smoke_assert( ! is_wp_error( $id ), 'Could not create graph dataset.' );
$id = (int) $id;
$dataset = $repo->get( $id );
viswiz_smoke_assert( 1 === (int) $dataset['revision'], 'Initial revision is not 1.' );

$a = array( 'uuid' => '11111111-1111-4111-8111-111111111111', 'slug' => 'person-a', 'title' => 'Person A', 'node_type' => 'person' );
$b = array( 'uuid' => '22222222-2222-4222-8222-222222222222', 'slug' => 'org-b', 'title' => 'Org B', 'node_type' => 'organization' );
$r = $repo->save_node( $id, $a, 1 ); viswiz_smoke_assert( ! is_wp_error( $r ) && 2 === $r['revision'], 'Node A targeted save failed.' );
$r = $repo->save_node( $id, $b, 2 ); viswiz_smoke_assert( ! is_wp_error( $r ) && 3 === $r['revision'], 'Node B targeted save failed.' );
$r = $repo->save_edge( $id, array( 'uuid' => '33333333-3333-4333-8333-333333333333', 'from_node_uuid' => $a['uuid'], 'to_node_uuid' => $b['uuid'], 'relation_type' => 'member_of', 'label' => 'Member of' ), 3 );
viswiz_smoke_assert( ! is_wp_error( $r ) && 4 === $r['revision'], 'Relation targeted save failed.' );

// Revision history keeps the most recent snapshots only, and editor writes skip the full payload.
$retention_id = (int) $repo->create( array( 'name' => 'CI revision retention', 'schema_type' => 'categorical' ) );
$compact_repo = ( new DatasetRepository() )->compact();
$latest = 1;
for ( $i = 1; $i <= DatasetRepository::REVISIONS_TO_KEEP + 5; $i++ ) {
    $r = $compact_repo->save_row( $retention_id, array( 'label' => 'Row ' . $i, 'value' => $i ), $latest );
    viswiz_smoke_assert( ! is_wp_error( $r ) && $latest + 1 === $r['revision'], 'Retention fixture save failed.' );
    viswiz_smoke_assert( ! array_key_exists( 'payload', $r ), 'Compact editor write returned the full payload.' );
    $latest = $r['revision'];
}
$kept = array_map( 'intval', array_column( $repo->revisions( $retention_id, 100 ), 'revision' ) );
viswiz_smoke_assert( DatasetRepository::REVISIONS_TO_KEEP === count( $kept ), 'Revision history was not pruned to the retention limit.' );
viswiz_smoke_assert( $latest === max( $kept ) && $latest - DatasetRepository::REVISIONS_TO_KEEP + 1 === min( $kept ), 'Revision pruning removed recent revisions.' );
$restored = $repo->restore_revision( $retention_id, min( $kept ), $latest );
viswiz_smoke_assert( ! is_wp_error( $restored ) && count( $restored['payload']['rows'] ) === min( $kept ) - 1, 'Oldest kept revision could not be restored.' );
viswiz_smoke_assert( is_wp_error( $repo->restore_revision( $retention_id, 1, $restored['revision'] ) ), 'Pruned revision is still restorable.' );
$repo->delete_with_usage_cleanup( $retention_id );

$bad_uuid = $repo->save_node( $id, array( 'uuid' => 'not-a-uuid', 'slug' => 'bad', 'title' => 'Bad', 'node_type' => 'person' ), 4 );
viswiz_smoke_assert( is_wp_error( $bad_uuid ) && 'viswiz_invalid_uuid' === $bad_uuid->get_error_code(), 'Malformed node UUID was not rejected.' );
$missing_endpoint = $repo->save_edge( $id, array( 'uuid' => '44444444-4444-4444-8444-444444444444', 'from_node_uuid' => $a['uuid'], 'to_node_uuid' => '55555555-5555-4555-8555-555555555555', 'relation_type' => 'member_of' ), 4 );
viswiz_smoke_assert( is_wp_error( $missing_endpoint ) && 'viswiz_relation_endpoint_missing' === $missing_endpoint->get_error_code(), 'Missing relation endpoint was not rejected.' );

$a['slug'] = 'person-a-renamed';
$r = $repo->save_node( $id, $a, 4 );
viswiz_smoke_assert( ! is_wp_error( $r ) && 5 === $r['revision'], 'Node slug rename failed.' );
$relations = $repo->get_edges( $id );
viswiz_smoke_assert( $relations[0]['from_node_uuid'] === $a['uuid'], 'Changing an editable slug changed relation identity.' );

$conflict = $repo->save_node( $id, $a, 4 );
viswiz_smoke_assert( is_wp_error( $conflict ) && 'viswiz_revision_conflict' === $conflict->get_error_code(), 'Optimistic concurrency conflict was not enforced.' );

$restored = $repo->restore_revision( $id, 4, 5 );
viswiz_smoke_assert( ! is_wp_error( $restored ) && 6 === $restored['revision'], 'Dataset revision restore failed.' );
$restored_nodes = $repo->get_nodes( $id );
$restored_a = array_values( array_filter( $restored_nodes, static fn( array $node ): bool => $node['uuid'] === $a['uuid'] ) );
viswiz_smoke_assert( $restored_a && 'person-a' === $restored_a[0]['slug'], 'Revision restore did not recover the previous node state.' );

$post_id = wp_insert_post( array( 'post_type' => 'viswiz_visualization', 'post_title' => 'CI visualization', 'post_status' => 'publish' ) );
update_post_meta( $post_id, '_viswiz_renderer', 'graph' );
update_post_meta( $post_id, '_viswiz_source_type', 'dataset' );
update_post_meta( $post_id, '_viswiz_dataset_id', $id );
update_post_meta( $post_id, '_viswiz_settings', array() );
$public = Frontend::get_payload( $post_id );
viswiz_smoke_assert( ! is_wp_error( $public ) && 2 === count( $public['data']['nodes'] ), 'Published graph payload failed.' );

// Public payloads carry a validator; unchanged visualizations answer conditional requests with 304.
$public_path = '/viswiz/v2/visualizations/' . $post_id;
$first = rest_do_request( new WP_REST_Request( 'GET', $public_path ) );
$etag  = (string) ( $first->get_headers()['ETag'] ?? '' );
viswiz_smoke_assert( 200 === $first->get_status() && '' !== $etag, 'Public payload has no ETag.' );
$conditional = new WP_REST_Request( 'GET', $public_path );
$conditional->set_header( 'If-None-Match', $etag );
viswiz_smoke_assert( 304 === rest_do_request( $conditional )->get_status(), 'Unchanged public payload was not revalidated with 304.' );
$cached_hit = rest_do_request( new WP_REST_Request( 'GET', $public_path ) );
viswiz_smoke_assert( $etag === ( $cached_hit->get_headers()['ETag'] ?? '' ) && $first->get_data() === $cached_hit->get_data(), 'Repeated public payload changed without a data change.' );
$c = array( 'uuid' => '66666666-6666-4666-8666-666666666666', 'slug' => 'person-c', 'title' => 'Person C', 'node_type' => 'person' );
$r = $repo->save_node( $id, $c, (int) $repo->get( $id )['revision'] );
viswiz_smoke_assert( ! is_wp_error( $r ), 'Could not change the published dataset.' );
$after_edit = rest_do_request( $conditional );
viswiz_smoke_assert( 200 === $after_edit->get_status() && $etag !== ( $after_edit->get_headers()['ETag'] ?? '' ), 'Dataset edit did not invalidate the public payload.' );
viswiz_smoke_assert( 3 === count( $after_edit->get_data()['data']['nodes'] ), 'Public payload served stale dataset content.' );
$r = $repo->delete_node( $id, $c['uuid'], (int) $repo->get( $id )['revision'] );
viswiz_smoke_assert( ! is_wp_error( $r ), 'Could not restore the published dataset.' );
$before_media = (string) ( rest_do_request( new WP_REST_Request( 'GET', $public_path ) )->get_headers()['ETag'] ?? '' );
$attachment_id = wp_insert_attachment( array( 'post_title' => 'CI image', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ) );
update_post_meta( $attachment_id, '_wp_attachment_image_alt', 'Changed alt text' );
$after_media = (string) ( rest_do_request( new WP_REST_Request( 'GET', $public_path ) )->get_headers()['ETag'] ?? '' );
viswiz_smoke_assert( '' !== $after_media && $before_media !== $after_media, 'Attachment change did not invalidate the graph payload ETag.' );
wp_delete_attachment( $attachment_id, true );

// Without JavaScript the container still carries a cached, escaped text alternative.
$markup = Frontend::render_visualization( $post_id );
viswiz_smoke_assert( str_contains( $markup, '<noscript>' ) && str_contains( $markup, '<li>Person A</li>' ) && str_contains( $markup, 'Network of 2 nodes' ), 'Graph visualization has no server-rendered fallback.' );
viswiz_smoke_assert( $markup === Frontend::render_visualization( $post_id ), 'Server-rendered fallback is not stable between page views.' );
$rows_fallback = \VisWiz\Frontend\StaticFallback::body(
    array(
        'title'    => 'Rows',
        'renderer' => 'progress',
        'schema'   => 'categorical',
        'settings' => array( 'target' => 200 ),
        'data'     => array( 'rows' => array( array( 'label' => '<b>Sales</b>', 'value' => 62.0, 'meta' => array( 'target' => 100.0 ) ), array( 'label' => 'Costs', 'value' => 18.0, 'meta' => array() ) ) ),
    )
);
viswiz_smoke_assert( str_contains( $rows_fallback, '<caption>Rows</caption>' ) && str_contains( $rows_fallback, '&lt;b&gt;Sales&lt;/b&gt;' ), 'Row fallback is missing its caption or does not escape labels.' );
viswiz_smoke_assert( str_contains( $rows_fallback, '<td>100</td>' ) && str_contains( $rows_fallback, '<td>200</td>' ), 'Progress fallback does not show per-row and default targets.' );

$duplicate = $repo->duplicate( $id );
viswiz_smoke_assert( ! is_wp_error( $duplicate ) && 2 === count( $repo->get_nodes( (int) $duplicate ) ), 'Dataset duplication failed.' );

// Extension hooks: payload, validator and container markup can be extended without patching.
$note_filter = static function ( array $payload ): array { $payload['meta']['smoke_note'] = 'extended'; return $payload; };
$etag_filter = static function ( array $parts ): array { $parts[] = 'smoke-extension'; return $parts; };
$html_filter = static fn( string $html, int $id ): string => '<div class="smoke-frame" data-id="' . $id . '">' . $html . '</div>';
$plain_etag  = Frontend::payload_etag( $post_id );
add_filter( 'viswiz_public_payload', $note_filter );
add_filter( 'viswiz_payload_etag_parts', $etag_filter );
add_filter( 'viswiz_visualization_html', $html_filter, 10, 2 );
viswiz_smoke_assert( 'extended' === ( Frontend::get_payload( $post_id )['meta']['smoke_note'] ?? '' ), 'viswiz_public_payload filter was not applied.' );
viswiz_smoke_assert( $plain_etag !== Frontend::payload_etag( $post_id ), 'viswiz_payload_etag_parts filter did not change the validator.' );
viswiz_smoke_assert( str_starts_with( Frontend::render_visualization( $post_id ), '<div class="smoke-frame" data-id="' . $post_id . '">' ), 'viswiz_visualization_html filter was not applied.' );
remove_filter( 'viswiz_public_payload', $note_filter );
remove_filter( 'viswiz_payload_etag_parts', $etag_filter );
remove_filter( 'viswiz_visualization_html', $html_filter, 10 );
viswiz_smoke_assert( $plain_etag === Frontend::payload_etag( $post_id ), 'Removing the ETag filter did not restore the validator.' );

$editor = wp_create_user( 'viswiz-ci-editor', wp_generate_password(), 'viswiz-ci-editor@example.invalid' );
$user = get_user_by( 'id', $editor ); $user->set_role( 'editor' ); wp_set_current_user( $editor );
$schemaAttempt = Registry::update_node_types( Registry::default_node_types() );
viswiz_smoke_assert( is_wp_error( $schemaAttempt ) && 'viswiz_forbidden_schema' === $schemaAttempt->get_error_code(), 'Editor could mutate global schema.' );

$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
if ( $admin ) { wp_set_current_user( $admin[0]->ID ); }

if ( class_exists( 'WooCommerce' ) && function_exists( 'wc_create_order' ) ) {
    $order = wc_create_order();
    $order->set_total( 123.45 );
    $order->set_status( 'completed' );
    $order->save();
    $woo = ( new SalesQuery() )->query( array( 'metric' => 'revenue', 'group_by' => 'total', 'period_value' => 1, 'period_unit' => 'days' ), false );
    viswiz_smoke_assert( ! is_wp_error( $woo ) && ! empty( $woo['rows'] ), 'WooCommerce query failed.' );
    viswiz_smoke_assert( (float) $woo['rows'][0]['value'] >= 123.45, 'WooCommerce revenue total omitted the CI order.' );

    // Live results are served stale-while-revalidate: visitors never wait for a recomputation.
    $live_config = array( 'metric' => 'orders', 'group_by' => 'total', 'period_value' => 1, 'period_unit' => 'days' );
    $live_key    = SalesQuery::cache_key( ( new SalesQuery() )->sanitize_config( $live_config ) );
    delete_transient( $live_key );
    $cold = ( new SalesQuery() )->query( $live_config );
    viswiz_smoke_assert( ! is_wp_error( $cold ) && empty( $cold['meta']['cached'] ), 'Cold live query did not compute.' );
    $orders_before = (float) $cold['rows'][0]['value'];
    $warm = ( new SalesQuery() )->query( $live_config );
    viswiz_smoke_assert( ! empty( $warm['meta']['cached'] ) && empty( $warm['meta']['refreshing'] ), 'Warm live query was not served from cache.' );

    $second_order = wc_create_order();
    $second_order->set_total( 10 );
    $second_order->set_status( 'completed' );
    $second_order->save();
    \VisWiz\WooCommerce\Compatibility::invalidate_cache();
    $fresh_after_change = ( new SalesQuery() )->query( $live_config );
    viswiz_smoke_assert( ! empty( $fresh_after_change['meta']['cached'] ) && empty( $fresh_after_change['meta']['refreshing'] ), 'Order change forced a refresh before the refresh floor.' );

    $entry = get_transient( $live_key );
    $entry['computed_at'] = time() - 3600;
    set_transient( $live_key, $entry, DAY_IN_SECONDS );
    $stale = ( new SalesQuery() )->query( $live_config );
    viswiz_smoke_assert( ! empty( $stale['meta']['cached'] ) && ! empty( $stale['meta']['refreshing'] ), 'Stale live result was not served while refreshing.' );
    viswiz_smoke_assert( $orders_before === (float) $stale['rows'][0]['value'], 'Stale live result was recomputed inside the request.' );
    $refresh_args = array( ( new SalesQuery() )->sanitize_config( $live_config ) );
    $refresh_scheduled = function_exists( 'as_has_scheduled_action' )
        ? as_has_scheduled_action( SalesQuery::REFRESH_HOOK, $refresh_args, 'viswiz' )
        : (bool) wp_next_scheduled( SalesQuery::REFRESH_HOOK, $refresh_args );
    viswiz_smoke_assert( $refresh_scheduled, 'Stale live result did not schedule a background refresh.' );

    // Run the hook the way WP-Cron does, with the stored argument array.
    do_action_ref_array( SalesQuery::REFRESH_HOOK, $refresh_args );
    $refreshed = ( new SalesQuery() )->query( $live_config );
    viswiz_smoke_assert( empty( $refreshed['meta']['refreshing'] ) && (float) $refreshed['rows'][0]['value'] === $orders_before + 1, 'Background refresh did not update the live result.' );
}

$repo->delete_with_usage_cleanup( $id );
viswiz_smoke_assert( 0 === (int) get_post_meta( $post_id, '_viswiz_dataset_id', true ), 'Dataset deletion did not detach visualization.' );

// Exercise the 1.x -> 2.x migration against real legacy table names and prove
// that the migration copies data instead of mutating the legacy tables in place.
global $wpdb;
$legacy_datasets  = Support::legacy_table( 'datasets' );
$legacy_points    = Support::legacy_table( 'data_points' );
$legacy_relations = Support::legacy_table( 'relations' );
$charset          = $wpdb->get_charset_collate();
$wpdb->query( "DROP TABLE IF EXISTS {$legacy_relations}" );
$wpdb->query( "DROP TABLE IF EXISTS {$legacy_points}" );
$wpdb->query( "DROP TABLE IF EXISTS {$legacy_datasets}" );
$wpdb->query( "CREATE TABLE {$legacy_datasets} (id bigint unsigned NOT NULL AUTO_INCREMENT,name varchar(190) NOT NULL,description text NULL,data_type varchar(40) NOT NULL DEFAULT 'generic',created_at datetime NOT NULL,updated_at datetime NOT NULL,PRIMARY KEY(id)) {$charset}" );
$wpdb->query( "CREATE TABLE {$legacy_points} (id bigint unsigned NOT NULL AUTO_INCREMENT,visualization_id bigint unsigned NOT NULL DEFAULT 0,dataset_id bigint unsigned NOT NULL DEFAULT 0,point_key varchar(190) NOT NULL DEFAULT '',label varchar(190) NOT NULL DEFAULT '',value double NOT NULL DEFAULT 0,color varchar(20) NOT NULL DEFAULT '',meta longtext NULL,sort_order int NOT NULL DEFAULT 0,created_at datetime NOT NULL,updated_at datetime NOT NULL,PRIMARY KEY(id)) {$charset}" );
$wpdb->query( "CREATE TABLE {$legacy_relations} (id bigint unsigned NOT NULL AUTO_INCREMENT,visualization_id bigint unsigned NOT NULL DEFAULT 0,dataset_id bigint unsigned NOT NULL DEFAULT 0,from_key varchar(190) NOT NULL DEFAULT '',to_key varchar(190) NOT NULL DEFAULT '',label varchar(190) NOT NULL DEFAULT '',direction varchar(20) NOT NULL DEFAULT 'directed',intensity double NOT NULL DEFAULT 1,relation_type varchar(80) NOT NULL DEFAULT '',meta longtext NULL,sort_order int NOT NULL DEFAULT 0,created_at datetime NOT NULL,updated_at datetime NOT NULL,PRIMARY KEY(id)) {$charset}" );
$now = current_time( 'mysql' );
$wpdb->insert( $legacy_datasets, array( 'id' => 77, 'name' => 'Legacy categorical', 'description' => 'Must remain untouched', 'data_type' => 'bar', 'created_at' => $now, 'updated_at' => $now ) );
$wpdb->insert( $legacy_datasets, array( 'id' => 78, 'name' => 'Legacy empty', 'description' => 'Retry-safe empty dataset', 'data_type' => 'bar', 'created_at' => $now, 'updated_at' => $now ) );
$wpdb->insert( $legacy_points, array( 'dataset_id' => 77, 'point_key' => 'legacy-a', 'label' => 'Legacy A', 'value' => 42, 'color' => '#123456', 'meta' => '{}', 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now ) );
delete_option( 'viswiz_v2_legacy_migrated' );
delete_option( 'viswiz_v2_legacy_dataset_map' );
Migrator::install();
$map = get_option( 'viswiz_v2_legacy_dataset_map', array() );
viswiz_smoke_assert( ! empty( $map[77] ), 'Legacy dataset ID was not mapped to a v2 dataset.' );
$migrated_id = (int) $map[77];
viswiz_smoke_assert( Support::table( 'datasets' ) !== $legacy_datasets, 'V2 and legacy dataset tables unexpectedly share the same physical table.' );
viswiz_smoke_assert( 'bar' === (string) $wpdb->get_var( "SELECT data_type FROM {$legacy_datasets} WHERE id=77" ), 'Legacy dataset table was mutated by the v2 migration.' );
viswiz_smoke_assert( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$legacy_points} WHERE dataset_id=77" ), 'Legacy data points were removed during migration.' );
$migrated = $repo->get( $migrated_id );
viswiz_smoke_assert( $migrated && 'categorical' === $migrated['schema_type'], 'Legacy renderer type was not converted to a v2 schema.' );
viswiz_smoke_assert( 42.0 === (float) $repo->get_rows( $migrated_id )[0]['value'], 'Legacy row payload was not copied correctly.' );
viswiz_smoke_assert( ! empty( $map[78] ), 'Empty legacy dataset ID was not mapped to a v2 dataset.' );
$empty_migrated_id = (int) $map[78];
$empty_dataset = $repo->get( $empty_migrated_id );
viswiz_smoke_assert( $empty_dataset && 2 === (int) $empty_dataset['revision'], 'Empty legacy dataset was not marked as payload-migrated.' );
delete_option( 'viswiz_v2_legacy_migrated' );
Migrator::install();
$retry_map = get_option( 'viswiz_v2_legacy_dataset_map', array() );
viswiz_smoke_assert( (int) ( $retry_map[78] ?? 0 ) === $empty_migrated_id, 'Legacy migration retry changed the mapped empty dataset ID.' );
$empty_after_retry = $repo->get( $empty_migrated_id );
viswiz_smoke_assert( $empty_after_retry && 2 === (int) $empty_after_retry['revision'], 'Legacy migration retry rewrote an already migrated empty dataset.' );
$repo->delete_with_usage_cleanup( $migrated_id );
$repo->delete_with_usage_cleanup( $empty_migrated_id );

$wpdb->query( "DROP TABLE IF EXISTS {$legacy_relations}" );
$wpdb->query( "DROP TABLE IF EXISTS {$legacy_points}" );
$wpdb->query( "DROP TABLE IF EXISTS {$legacy_datasets}" );


/* End-to-end authorization checks with actual WordPress roles and REST registration. */
$access_admin_id = get_current_user_id();
$access_owner_id = wp_create_user( 'viswiz-acl-owner', wp_generate_password(), 'viswiz-acl-owner@example.invalid' );
$access_peer_id = wp_create_user( 'viswiz-acl-peer', wp_generate_password(), 'viswiz-acl-peer@example.invalid' );
$access_subscriber_id = wp_create_user( 'viswiz-acl-subscriber', wp_generate_password(), 'viswiz-acl-subscriber@example.invalid' );
add_role( 'viswiz-ci-writer', 'VisWiz CI writer', array( 'read' => true, 'edit_posts' => true ) );
$access_custom_id = wp_create_user( 'viswiz-acl-custom', wp_generate_password(), 'viswiz-acl-custom@example.invalid' );
get_userdata( $access_custom_id )->set_role( 'viswiz-ci-writer' );
wp_set_current_user( $access_custom_id );
viswiz_smoke_assert( \VisWiz\Access\Permissions::can_create_dataset(), 'Custom WordPress author-like role cannot create dataset.' );
viswiz_smoke_assert( \VisWiz\Access\Permissions::can_create_visualization(), 'Custom WordPress author-like role cannot create visualization.' );
get_userdata( $access_owner_id )->set_role( 'author' );
get_userdata( $access_peer_id )->set_role( 'author' );
get_userdata( $access_subscriber_id )->set_role( 'subscriber' );

wp_set_current_user( $access_owner_id );
viswiz_smoke_assert( \VisWiz\Access\Permissions::can_create_dataset(), 'Author cannot create datasets.' );
viswiz_smoke_assert( \VisWiz\Access\Permissions::can_create_visualization(), 'Author cannot create visualizations.' );
$access_dataset_id = $repo->create( array( 'name' => 'ACL fixture', 'schema_type' => 'categorical' ) );
viswiz_smoke_assert( ! is_wp_error( $access_dataset_id ), 'Author dataset creation failed.' );
$access_dataset_id = (int) $access_dataset_id;
$access_post_id = wp_insert_post( array(
    'post_type' => 'viswiz_visualization',
    'post_title' => 'ACL fixture visualization',
    'post_author' => $access_owner_id,
    'post_status' => 'draft',
) );
viswiz_smoke_assert( \VisWiz\Access\Permissions::can_edit_dataset( $access_dataset_id ), 'Dataset owner cannot edit.' );
viswiz_smoke_assert( current_user_can( 'edit_post', $access_post_id ), 'Visualization owner cannot edit.' );

// Search access is limited to the owner and scoped to the selected object.
wp_update_user( array( 'ID' => $access_peer_id, 'display_name' => 'Αλεξάνδρα Ελέγχου' ) );
$lookup_path = '/viswiz/v2/access/users';
$search_request = static function ( string $kind, int $id, string $term ) use ( $lookup_path ): WP_REST_Response {
    $request = new WP_REST_Request( 'GET', $lookup_path );
    $request->set_param( 'kind', $kind );
    $request->set_param( 'object_id', $id );
    $request->set_param( 'search', $term );
    return rest_do_request( $request );
};
$by_name = $search_request( 'dataset', $access_dataset_id, 'Αλεξ' );
viswiz_smoke_assert( 200 === $by_name->get_status(), 'Owner cannot search eligible users by display name.' );
viswiz_smoke_assert( in_array( $access_peer_id, array_column( $by_name->get_data(), 'id' ), true ), 'Display-name search did not find collaborator.' );
$by_login = $search_request( 'visualization', $access_post_id, 'viswiz-acl-peer' );
viswiz_smoke_assert( 200 === $by_login->get_status(), 'Owner cannot search visualization users.' );
viswiz_smoke_assert( in_array( $access_peer_id, array_column( $by_login->get_data(), 'id' ), true ), 'Username search did not find collaborator.' );
$by_subscriber = $search_request( 'dataset', $access_dataset_id, 'viswiz-acl-subscriber' );
viswiz_smoke_assert( 200 === $by_subscriber->get_status() && ! $by_subscriber->get_data(), 'Lookup offered users without edit capability.' );
viswiz_smoke_assert( ! isset( $by_name->get_data()[0]['email'] ), 'Lookup exposed user email.' );
viswiz_smoke_assert( array() === $search_request( 'dataset', $access_dataset_id, 'a' )->get_data(), 'Lookup should require 2 characters.' );

wp_set_current_user( $access_peer_id );
viswiz_smoke_assert( ! \VisWiz\Access\Permissions::can_edit_dataset( $access_dataset_id ), 'Other author can edit private dataset.' );
viswiz_smoke_assert( ! current_user_can( 'edit_post', $access_post_id ), 'Other author can edit visualization.' );

viswiz_smoke_assert( 403 === $search_request( 'dataset', $access_dataset_id, 'Αλεξ' )->get_status(), 'Unassigned author can search users.' );
viswiz_smoke_assert( 403 === $search_request( 'visualization', $access_post_id, 'viswiz' )->get_status(), 'Unassigned author can search visualization users.' );

$acl_rest = rest_do_request( new WP_REST_Request( 'GET', '/viswiz/v2/datasets/' . $access_dataset_id ) );
viswiz_smoke_assert( 403 === $acl_rest->get_status(), 'REST leaked unauthorized dataset.' );
wp_set_current_user( $access_owner_id );
viswiz_smoke_assert( \VisWiz\Access\Permissions::save_dataset( $access_dataset_id, array( $access_peer_id ) ), 'Owner could not grant dataset access.' );
viswiz_smoke_assert( \VisWiz\Access\Permissions::save_visualization( $access_post_id, array( $access_peer_id ) ), 'Owner could not grant visualization access.' );
wp_set_current_user( $access_peer_id );
viswiz_smoke_assert( \VisWiz\Access\Permissions::can_edit_dataset( $access_dataset_id ), 'Dataset editor grant failed.' );
viswiz_smoke_assert( current_user_can( 'edit_post', $access_post_id ), 'Visualization editor grant failed.' );
$acl_rest = rest_do_request( new WP_REST_Request( 'GET', '/viswiz/v2/datasets/' . $access_dataset_id ) );
viswiz_smoke_assert( 200 === $acl_rest->get_status(), 'REST rejected assigned editor.' );
viswiz_smoke_assert( ! \VisWiz\Access\Permissions::save_dataset( $access_dataset_id, array( $access_peer_id, $access_subscriber_id ) ), 'Non-owner changed dataset ACL.' );
viswiz_smoke_assert( 403 === $search_request( 'dataset', $access_dataset_id, 'viswiz' )->get_status(), 'Collaborator can search users without permission to assign them.' );
wp_set_current_user( $access_subscriber_id );
viswiz_smoke_assert( 403 === $search_request( 'dataset', $access_dataset_id, 'viswiz' )->get_status(), 'Subscriber can search users.' );
viswiz_smoke_assert( ! \VisWiz\Access\Permissions::can_create_dataset(), 'Subscriber can create datasets.' );
viswiz_smoke_assert( ! \VisWiz\Access\Permissions::can_edit_dataset( $access_dataset_id ), 'Subscriber can edit dataset.' );

wp_set_current_user( $access_admin_id );
viswiz_smoke_assert( \VisWiz\Access\Permissions::save_dataset( $access_dataset_id, array(), $access_peer_id ), 'Administrator could not transfer dataset.' );
viswiz_smoke_assert( \VisWiz\Access\Permissions::save_visualization( $access_post_id, array(), $access_peer_id ), 'Administrator could not transfer visualization.' );
wp_set_current_user( $access_owner_id );
viswiz_smoke_assert( ! \VisWiz\Access\Permissions::can_edit_dataset( $access_dataset_id ), 'Old owner retained dataset access after transfer.' );
viswiz_smoke_assert( ! current_user_can( 'edit_post', $access_post_id ), 'Old owner retained visualization access after transfer.' );
wp_set_current_user( $access_peer_id );
viswiz_smoke_assert( \VisWiz\Access\Permissions::can_manage_dataset( $access_dataset_id ), 'New dataset owner cannot manage ACL.' );
viswiz_smoke_assert( \VisWiz\Access\Permissions::can_manage_visualization( $access_post_id ), 'New visualization owner cannot manage ACL.' );
/* Dataset binding, WooCommerce live access and WooCommerce snapshot authorization. */
$viswiz_save_visualization = static function ( int $post_id, array $fields ): void {
    $_POST = array_merge(
        array(
            'viswiz_nonce'       => wp_create_nonce( 'viswiz_save_visualization' ),
            'viswiz_renderer'    => 'pie',
            'viswiz_source_type' => 'dataset',
            'viswiz_dataset_id'  => 0,
            'viswiz_settings'    => array(),
        ),
        $fields
    );
    do_action( 'save_post_viswiz_visualization', $post_id, get_post( $post_id ), true );
    $_POST = array();
};
$viswiz_rest = static function ( string $method, string $path, array $params = array() ): WP_REST_Response {
    $request = new WP_REST_Request( $method, $path );
    foreach ( $params as $key => $value ) {
        $request->set_param( $key, $value );
    }
    return rest_do_request( $request );
};

wp_set_current_user( $access_admin_id );
$foreign_dataset_id = (int) $repo->create( array( 'name' => 'Foreign ACL fixture', 'schema_type' => 'categorical' ) );
$contributor_id = wp_create_user( 'viswiz-acl-contributor', wp_generate_password(), 'viswiz-acl-contributor@example.invalid' );
get_userdata( $contributor_id )->set_role( 'contributor' );

wp_set_current_user( $contributor_id );
viswiz_smoke_assert( ! \VisWiz\Access\Permissions::can_use_woo_live(), 'Contributor has WooCommerce live access.' );
$own_dataset_id = (int) $repo->create( array( 'name' => 'Contributor fixture', 'schema_type' => 'categorical' ) );
viswiz_smoke_assert( $own_dataset_id > 0, 'Contributor could not create a dataset.' );
$own_post_id = wp_insert_post( array( 'post_type' => 'viswiz_visualization', 'post_title' => 'Contributor visualization', 'post_author' => $contributor_id, 'post_status' => 'draft' ) );

$viswiz_save_visualization( $own_post_id, array( 'viswiz_dataset_id' => $own_dataset_id ) );
viswiz_smoke_assert( $own_dataset_id === absint( get_post_meta( $own_post_id, '_viswiz_dataset_id', true ) ), 'Contributor could not connect own dataset.' );
viswiz_smoke_assert( 200 === $viswiz_rest( 'GET', '/viswiz/v2/visualizations/' . $own_post_id )->get_status(), 'Contributor cannot read own draft visualization.' );

$viswiz_save_visualization( $own_post_id, array( 'viswiz_dataset_id' => $foreign_dataset_id ) );
viswiz_smoke_assert( $own_dataset_id === absint( get_post_meta( $own_post_id, '_viswiz_dataset_id', true ) ), 'Contributor connected a dataset without access.' );
$draft_payload = $viswiz_rest( 'GET', '/viswiz/v2/visualizations/' . $own_post_id )->get_data();
viswiz_smoke_assert( $own_dataset_id === (int) ( $draft_payload['meta']['dataset_id'] ?? 0 ), 'Draft payload exposed a dataset without access.' );

$viswiz_save_visualization( $own_post_id, array( 'viswiz_source_type' => 'woo_live', 'viswiz_woo' => array( 'metric' => 'revenue', 'group_by' => 'month' ) ) );
viswiz_smoke_assert( 'dataset' === get_post_meta( $own_post_id, '_viswiz_source_type', true ), 'Contributor switched a visualization to WooCommerce live data.' );
viswiz_smoke_assert( $own_dataset_id === absint( get_post_meta( $own_post_id, '_viswiz_dataset_id', true ) ), 'Rejected WooCommerce switch disconnected the dataset.' );

$preview_path = '/viswiz/v2/visualizations/preview';
viswiz_smoke_assert( 200 === $viswiz_rest( 'POST', $preview_path, array( 'config' => array( 'renderer' => 'pie', 'source_type' => 'dataset', 'dataset_id' => $own_dataset_id ) ) )->get_status(), 'Contributor cannot preview own dataset.' );
viswiz_smoke_assert( 403 === $viswiz_rest( 'POST', $preview_path, array( 'config' => array( 'renderer' => 'pie', 'source_type' => 'dataset', 'dataset_id' => $foreign_dataset_id ) ) )->get_status(), 'Preview exposed a dataset without access.' );
viswiz_smoke_assert( 403 === $viswiz_rest( 'POST', $preview_path, array( 'config' => array( 'renderer' => 'pie', 'source_type' => 'unknown', 'dataset_id' => $foreign_dataset_id ) ) )->get_status(), 'Unknown preview source bypassed dataset access.' );
viswiz_smoke_assert( 403 === $viswiz_rest( 'POST', $preview_path, array( 'config' => array( 'renderer' => 'pie', 'source_type' => 'woo_live' ) ) )->get_status(), 'Contributor previewed WooCommerce live data.' );
viswiz_smoke_assert( 403 === $viswiz_rest( 'POST', '/viswiz/v2/datasets/' . $own_dataset_id . '/commerce-snapshot', array( 'config' => array( 'metric' => 'revenue' ) ) )->get_status(), 'Contributor replaced a dataset with a WooCommerce snapshot.' );

if ( class_exists( 'WooCommerce' ) && function_exists( 'wc_get_orders' ) ) {
    wp_set_current_user( $access_admin_id );
    viswiz_smoke_assert( \VisWiz\Access\Permissions::can_use_woo_live(), 'Administrator lacks WooCommerce live access.' );
    viswiz_smoke_assert( 200 === $viswiz_rest( 'POST', $preview_path, array( 'config' => array( 'renderer' => 'pie', 'source_type' => 'woo_live' ) ) )->get_status(), 'Administrator cannot preview WooCommerce live data.' );

    $snapshot = $viswiz_rest( 'POST', '/viswiz/v2/datasets/' . $foreign_dataset_id . '/commerce-snapshot', array( 'config' => array( 'metric' => 'revenue', 'group_by' => 'total', 'period_value' => 1, 'period_unit' => 'days' ) ) );
    viswiz_smoke_assert( 200 === $snapshot->get_status(), 'WooCommerce snapshot failed with status ' . $snapshot->get_status() . ': ' . wp_json_encode( $snapshot->get_data() ) );

    $woo_post_id = wp_insert_post( array( 'post_type' => 'viswiz_visualization', 'post_title' => 'Shared WooCommerce visualization', 'post_author' => $access_admin_id, 'post_status' => 'draft' ) );
    $viswiz_save_visualization( $woo_post_id, array( 'viswiz_source_type' => 'woo_live', 'viswiz_woo' => array( 'metric' => 'orders', 'group_by' => 'total' ) ) );
    viswiz_smoke_assert( 'woo_live' === get_post_meta( $woo_post_id, '_viswiz_source_type', true ), 'Administrator could not save a WooCommerce live visualization.' );
    viswiz_smoke_assert( \VisWiz\Access\Permissions::save_visualization( $woo_post_id, array( $contributor_id ) ), 'Administrator could not share the WooCommerce visualization.' );
    $saved_woo_config = get_post_meta( $woo_post_id, '_viswiz_woo_config', true );

    wp_set_current_user( $contributor_id );
    viswiz_smoke_assert( current_user_can( 'edit_post', $woo_post_id ), 'Shared WooCommerce visualization is not editable by collaborator.' );
    viswiz_smoke_assert( 403 === $viswiz_rest( 'GET', '/viswiz/v2/visualizations/' . $woo_post_id )->get_status(), 'Unpublished WooCommerce live payload exposed to contributor.' );
    $viswiz_save_visualization( $woo_post_id, array( 'viswiz_source_type' => 'woo_live', 'viswiz_woo' => array( 'metric' => 'revenue', 'group_by' => 'product' ) ) );
    viswiz_smoke_assert( 'woo_live' === get_post_meta( $woo_post_id, '_viswiz_source_type', true ), 'Collaborator save dropped an existing WooCommerce live source.' );
    viswiz_smoke_assert( $saved_woo_config === get_post_meta( $woo_post_id, '_viswiz_woo_config', true ), 'Contributor changed a WooCommerce live query.' );

    wp_set_current_user( $access_admin_id );
    wp_delete_post( $woo_post_id, true );
}

wp_set_current_user( $access_admin_id );
wp_delete_post( $own_post_id, true );
$repo->delete_with_usage_cleanup( $own_dataset_id );
$repo->delete_with_usage_cleanup( $foreign_dataset_id );

wp_set_current_user( $access_admin_id );
wp_delete_post( $access_post_id, true );
$repo->delete_with_usage_cleanup( $access_dataset_id );

// Legacy targeted-write routes keep working but announce the editor routes as their successor.
wp_set_current_user( $access_admin_id );
$legacy_dataset_id = (int) $repo->create( array( 'name' => 'Legacy route fixture', 'schema_type' => 'categorical' ) );
$legacy_request = new WP_REST_Request( 'POST', '/viswiz/v2/datasets/' . $legacy_dataset_id . '/rows' );
$legacy_request->set_body_params( array( 'row' => array( 'label' => 'Legacy', 'value' => 1 ), 'expected_revision' => 1 ) );
$legacy_response = rest_do_request( $legacy_request );
viswiz_smoke_assert( 200 === $legacy_response->get_status(), 'Legacy row route stopped working.' );
$legacy_headers = $legacy_response->get_headers();
viswiz_smoke_assert( 'true' === ( $legacy_headers['Deprecation'] ?? '' ), 'Legacy row route did not send a Deprecation header.' );
viswiz_smoke_assert( str_contains( (string) ( $legacy_headers['Link'] ?? '' ), '/viswiz/v2/datasets/' . $legacy_dataset_id . '/editor/rows>; rel="successor-version"' ), 'Legacy row route did not link its successor.' );
$stale = new WP_REST_Request( 'POST', '/viswiz/v2/datasets/' . $legacy_dataset_id . '/rows' );
$stale->set_body_params( array( 'row' => array( 'label' => 'Stale', 'value' => 2 ), 'expected_revision' => 1 ) );
viswiz_smoke_assert( 409 === rest_do_request( $stale )->get_status(), 'Stale legacy write was not rejected after the transaction refactor.' );
viswiz_smoke_assert( 2 === (int) $repo->get( $legacy_dataset_id )['revision'], 'Rejected write changed the dataset revision.' );
viswiz_smoke_assert( 1 === count( $repo->get_rows( $legacy_dataset_id ) ), 'Rejected write changed the dataset rows.' );
$repo->delete_with_usage_cleanup( $legacy_dataset_id );
viswiz_smoke_assert( null === $repo->get( $legacy_dataset_id ), 'Dataset deletion did not commit.' );

echo "VisWiz WordPress smoke tests passed.\n";
