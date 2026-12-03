<?php
/**
 * VisWiz uninstall.
 *
 * Data is kept by default, so deleting and reinstalling the plugin is safe. Only when an
 * administrator has enabled "Delete all VisWiz data when the plugin is deleted" on the
 * VisWiz Diagnostics page are the plugin's tables, visualizations, options, transients,
 * capabilities and scheduled jobs removed. User meta is shared by all sites of a multisite
 * network, so it is removed only when every site has opted in.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

if ( ! function_exists( 'viswiz_uninstall_site' ) ) {
    /**
     * Remove one site's VisWiz data if that site opted in. Returns whether it did.
     */
    function viswiz_uninstall_site(): bool {
        global $wpdb;

        if ( '1' !== (string) get_option( 'viswiz_delete_data_on_uninstall', '0' ) ) {
            return false;
        }

        $post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'viswiz_visualization' ) );
        foreach ( $post_ids as $post_id ) {
            wp_delete_post( (int) $post_id, true );
        }

        foreach ( array( 'datasets', 'rows', 'nodes', 'edges', 'dataset_revisions' ) as $suffix ) {
            $table = $wpdb->prefix . 'viswiz_v2_' . $suffix;
            $wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table names.
        }

        $like = static fn( string $prefix ): string => $wpdb->esc_like( $prefix ) . '%';
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
                $like( 'viswiz_' ),
                $like( '_transient_viswiz_' ),
                $like( '_transient_timeout_viswiz_' ),
                $like( '_site_transient_viswiz_' ),
                $like( '_site_transient_timeout_viswiz_' )
            )
        );

        $caps = array(
            'edit_viswiz_visualization',
            'read_viswiz_visualization',
            'delete_viswiz_visualization',
            'edit_viswiz_visualizations',
            'edit_others_viswiz_visualizations',
            'publish_viswiz_visualizations',
            'read_private_viswiz_visualizations',
            'delete_viswiz_visualizations',
            'delete_private_viswiz_visualizations',
            'delete_published_viswiz_visualizations',
            'delete_others_viswiz_visualizations',
            'edit_private_viswiz_visualizations',
            'edit_published_viswiz_visualizations',
            'edit_viswiz_datasets',
            'manage_viswiz_schema',
            'manage_viswiz_settings',
            'manage_viswiz_updates',
        );
        foreach ( wp_roles()->role_objects as $role ) {
            foreach ( $caps as $cap ) {
                if ( $role->has_cap( $cap ) ) {
                    $role->remove_cap( $cap );
                }
            }
        }

        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( 'viswiz_refresh_woo_query' );
        }
        wp_unschedule_hook( 'viswiz_refresh_woo_query' );
        if ( function_exists( 'wp_cache_flush_group' ) ) {
            wp_cache_flush_group( 'viswiz_payloads' );
        }
        return true;
    }
}

if ( ! function_exists( 'viswiz_uninstall_shared' ) ) {
    /**
     * Remove network-wide VisWiz data (user meta is shared by every site of a network).
     * Called only when every site opted in, so a site that keeps its data keeps its users'
     * presets and access indexes.
     */
    function viswiz_uninstall_shared(): void {
        global $wpdb;
        $like = static fn( string $prefix ): string => $wpdb->esc_like( $prefix ) . '%';
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s OR meta_key = %s",
                $like( '_viswiz_' ),
                'viswiz_visualization_presets_v1'
            )
        );
        if ( is_multisite() ) {
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
                    $like( '_site_transient_viswiz_' ),
                    $like( '_site_transient_timeout_viswiz_' )
                )
            );
        }
        wp_cache_flush();
    }
}

$viswiz_all_sites_removed = true;
if ( is_multisite() ) {
    foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
        switch_to_blog( (int) $site_id );
        $viswiz_all_sites_removed = viswiz_uninstall_site() && $viswiz_all_sites_removed;
        restore_current_blog();
    }
} else {
    $viswiz_all_sites_removed = viswiz_uninstall_site();
}
if ( $viswiz_all_sites_removed ) {
    viswiz_uninstall_shared();
}
