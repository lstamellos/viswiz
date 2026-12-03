<?php
namespace VisWiz\Admin;

use VisWiz\Diagnostics;

final class DiagnosticsPage {
    public const UNINSTALL_OPTION = 'viswiz_delete_data_on_uninstall';

    public static function register(): void {
        add_action( 'admin_menu', array( self::class, 'menu' ), 6 );
        add_action( 'admin_post_viswiz_save_uninstall_setting', array( self::class, 'save_uninstall_setting' ) );
    }

    public static function save_uninstall_setting(): void {
        if ( ! current_user_can( 'manage_viswiz_settings' ) || ! current_user_can( 'delete_plugins' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'viswiz' ) );
        }
        check_admin_referer( 'viswiz_save_uninstall_setting' );
        $enabled = ! empty( $_POST['viswiz_delete_data_on_uninstall'] );
        update_option( self::UNINSTALL_OPTION, $enabled ? '1' : '0', false );
        wp_safe_redirect( add_query_arg( array( 'page' => 'viswiz-diagnostics', 'viswiz_saved' => 1 ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function menu(): void {
        add_submenu_page(
            'viswiz',
            __( 'Diagnostics', 'viswiz' ),
            __( 'Diagnostics', 'viswiz' ),
            'manage_viswiz_settings',
            'viswiz-diagnostics',
            array( self::class, 'render' )
        );
    }

    public static function render(): void {
        if ( ! current_user_can( 'manage_viswiz_settings' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'viswiz' ) );
        }
        $installed = (int) get_option( 'viswiz_db_schema_version', 0 );
        $migrated = (string) get_option( 'viswiz_v2_legacy_migrated', '' );
        $events = Diagnostics::events();
        ?>
        <div class="wrap viswiz-admin-wrap">
            <h1><?php esc_html_e( 'VisWiz diagnostics', 'viswiz' ); ?></h1>
            <p><?php esc_html_e( 'Recent error categories and database maintenance status. No dataset contents, identifiers, query values or import records are stored in this log.', 'viswiz' ); ?></p>
            <h2><?php esc_html_e( 'Database / legacy migration', 'viswiz' ); ?></h2>
            <p><?php echo esc_html( sprintf( /* translators: 1: installed database schema version, 2: expected schema version */ __( 'Installed schema: %1$d; expected: %2$d', 'viswiz' ), $installed, VISWIZ_DB_VERSION ) ); ?></p>
            <p><?php echo esc_html( $migrated ? __( 'Legacy migration completed.', 'viswiz' ) : __( 'Legacy migration has not been marked complete.', 'viswiz' ) ); ?></p>
            <?php if ( current_user_can( 'delete_plugins' ) ) : ?>
                <h2><?php esc_html_e( 'Data on plugin deletion', 'viswiz' ); ?></h2>
                <?php if ( ! empty( $_GET['viswiz_saved'] ) ) : ?>
                    <div class="notice notice-success inline"><p><?php esc_html_e( 'Setting saved.', 'viswiz' ); ?></p></div>
                <?php endif; ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="viswiz_save_uninstall_setting">
                    <?php wp_nonce_field( 'viswiz_save_uninstall_setting' ); ?>
                    <p><label><input type="checkbox" name="viswiz_delete_data_on_uninstall" value="1" <?php checked( '1', (string) get_option( self::UNINSTALL_OPTION, '0' ) ); ?>> <?php esc_html_e( 'Delete all VisWiz data when the plugin is deleted', 'viswiz' ); ?></label></p>
                    <p class="description"><?php esc_html_e( 'Off by default. When enabled, deleting VisWiz from the Plugins screen permanently removes all datasets, revisions, visualizations, VisWiz settings and VisWiz capabilities. Deactivating the plugin never deletes data.', 'viswiz' ); ?></p>
                    <?php submit_button( __( 'Save', 'viswiz' ), 'secondary' ); ?>
                </form>
            <?php endif; ?>
            <h2><?php esc_html_e( 'Recent failures', 'viswiz' ); ?></h2>
            <?php if ( ! $events ) : ?>
                <p><?php esc_html_e( 'No recorded failures.', 'viswiz' ); ?></p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead><tr>
                        <th><?php esc_html_e( 'UTC time', 'viswiz' ); ?></th>
                        <th><?php esc_html_e( 'Component', 'viswiz' ); ?></th>
                        <th><?php esc_html_e( 'Error code', 'viswiz' ); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ( $events as $event ) : ?>
                        <tr>
                            <td><?php echo esc_html( (string) ( $event['time'] ?? '' ) ); ?></td>
                            <td><code><?php echo esc_html( (string) ( $event['area'] ?? '' ) ); ?></code></td>
                            <td><code><?php echo esc_html( (string) ( $event['code'] ?? '' ) ); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }
}
