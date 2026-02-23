<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class BMM_Admin {
    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'register_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'admin_post_bmm_save_settings', array( $this, 'handle_save_settings' ) );
        add_action( 'wp_ajax_bmm_save_excludes', array( $this, 'handle_save_excludes' ) );
    }

    public function register_menu() {
        add_menu_page(
            __( 'BD Mula Migration', 'bd-mula-migration' ),
            __( 'BD Mula Migration', 'bd-mula-migration' ),
            'manage_options',
            'bmm-migration',
            array( $this, 'render_page' ),
            'dashicons-migrate',
            80
        );
    }

    public function enqueue_assets( $hook ) {
        if ( 'toplevel_page_bmm-migration' !== $hook ) {
            return;
        }

        wp_enqueue_style( 'bmm-admin', BMM_URL . 'assets/css/admin.css', array(), BMM_VERSION );
        wp_enqueue_script( 'bmm-admin', BMM_URL . 'assets/js/admin.js', array( 'jquery' ), BMM_VERSION, true );

        wp_localize_script(
            'bmm-admin',
            'bmmAdmin',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => array(
                    'export'         => wp_create_nonce( 'bmm_export' ),
                    'import'         => wp_create_nonce( 'bmm_import' ),
                    'search_replace' => wp_create_nonce( 'bmm_search_replace' ),
                    'backup'         => wp_create_nonce( 'bmm_backup' ),
                    'save_excludes'  => wp_create_nonce( 'bmm_save_excludes' ),
                ),
            )
        );
    }

    public function render_page() {
        $active_tab = isset( $_GET['tab'] ) ? bmm_sanitize_text( $_GET['tab'] ) : 'export';
        $tabs = array(
            'export' => __( 'Export', 'bd-mula-migration' ),
            'import' => __( 'Import', 'bd-mula-migration' ),
            'backups'=> __( 'Backups', 'bd-mula-migration' ),
        );
        ?>
        <div class="wrap bmm-wrap">
            <div class="bmm-header">
                <h1><?php echo esc_html__( 'BD Mula Migration', 'bd-mula-migration' ); ?></h1>
            </div>

            <?php if ( isset( $_GET['bmm_saved'] ) ) : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php echo esc_html__( 'Settings saved.', 'bd-mula-migration' ); ?></p>
                </div>
            <?php endif; ?>
            <?php if ( isset( $_GET['bmm_deleted'] ) ) : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php echo esc_html__( 'Export deleted.', 'bd-mula-migration' ); ?></p>
                </div>
            <?php endif; ?>

            <div class="bmm-layout">
                <aside class="bmm-sidebar">
                    <?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
                        <?php
                        $classes = 'bmm-tab';
                        if ( $active_tab === $tab_key ) {
                            $classes .= ' is-active';
                        }
                        ?>
                        <a class="<?php echo esc_attr( $classes ); ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=bmm-migration&tab=' . $tab_key ) ); ?>">
                            <?php echo esc_html( $tab_label ); ?>
                        </a>
                    <?php endforeach; ?>
                </aside>

                <div class="bmm-panel">
                    <?php if ( 'import' === $active_tab ) : ?>
                        <?php $this->render_import_panel(); ?>
                    <?php elseif ( 'backups' === $active_tab ) : ?>
                        <?php $this->render_backups_panel(); ?>
                    <?php else : ?>
                        <?php $this->render_export_panel(); ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_export_panel() {
        $exports = bmm_list_exports();
        $exclude_rules = bmm_get_exclude_rules();
        ?>
        <div class="bmm-card">
            <div class="bmm-card-header">
                <h2><?php echo esc_html__( 'Export Site', 'bd-mula-migration' ); ?></h2>
            </div>
            <p><?php echo esc_html__( 'Create an export package with database and wp-content files.', 'bd-mula-migration' ); ?></p>
            <div class="bmm-search-replace-inline">
                <div class="bmm-inline-field">
                    <label for="bmm-export-search"><?php echo esc_html__( 'Find text', 'bd-mula-migration' ); ?></label>
                    <input type="text" id="bmm-export-search" placeholder="https://old-site.com" />
                </div>
                <div class="bmm-inline-field">
                    <label for="bmm-export-replace"><?php echo esc_html__( 'Replace with', 'bd-mula-migration' ); ?></label>
                    <input type="text" id="bmm-export-replace" placeholder="https://new-site.com" />
                </div>
                <button type="button" class="button" id="bmm-export-search-replace">
                    <?php echo esc_html__( 'Run in Database', 'bd-mula-migration' ); ?>
                </button>
                <div class="bmm-status" id="bmm-export-search-replace-status"></div>
            </div>
        </div>

        <div class="bmm-card">
            <div class="bmm-card-header">
                <h2><?php echo esc_html__( 'Advanced Options', 'bd-mula-migration' ); ?></h2>
            </div>
            <form method="post" onsubmit="return false;" id="bmm-export-form">
            <?php wp_nonce_field( 'bmm_export', 'bmm_export_nonce' ); ?>
                <div class="bmm-options">
                    <label><input type="checkbox" id="bmm-opt-exclude-spam" /> <?php echo esc_html__( 'Skip spam comments (db)', 'bd-mula-migration' ); ?></label>
                    <label><input type="checkbox" id="bmm-opt-exclude-revisions" /> <?php echo esc_html__( 'Skip post revisions (db)', 'bd-mula-migration' ); ?></label>
                    <label><input type="checkbox" id="bmm-opt-exclude-media" /> <?php echo esc_html__( 'Skip media library (files)', 'bd-mula-migration' ); ?></label>
                    <label><input type="checkbox" id="bmm-opt-exclude-themes" /> <?php echo esc_html__( 'Skip themes (files)', 'bd-mula-migration' ); ?></label>
                    <label><input type="checkbox" id="bmm-opt-exclude-inactive-themes" /> <?php echo esc_html__( 'Skip inactive themes (files)', 'bd-mula-migration' ); ?></label>
                    <label><input type="checkbox" id="bmm-opt-exclude-mu-plugins" /> <?php echo esc_html__( 'Skip mu-plugins (files)', 'bd-mula-migration' ); ?></label>
                    <label><input type="checkbox" id="bmm-opt-exclude-plugins" /> <?php echo esc_html__( 'Skip plugins (files)', 'bd-mula-migration' ); ?></label>
                    <label><input type="checkbox" id="bmm-opt-exclude-inactive-plugins" /> <?php echo esc_html__( 'Skip inactive plugins (files)', 'bd-mula-migration' ); ?></label>
                    <label><input type="checkbox" id="bmm-opt-exclude-cache" /> <?php echo esc_html__( 'Skip cache (files)', 'bd-mula-migration' ); ?></label>
                    <label><input type="checkbox" id="bmm-opt-exclude-database" /> <?php echo esc_html__( 'Skip database (sql)', 'bd-mula-migration' ); ?></label>
                </div>

                <div class="bmm-field">
                    <label for="bmm-export-exclude-rules"><?php echo esc_html__( 'Custom exclude rules', 'bd-mula-migration' ); ?></label>
                    <textarea id="bmm-export-exclude-rules" rows="6" class="large-text code"><?php echo esc_textarea( bmm_rules_to_text( $exclude_rules ) ); ?></textarea>
                    <button type="button" class="button" id="bmm-save-excludes">
                        <?php echo esc_html__( 'Save Exclude Rules', 'bd-mula-migration' ); ?>
                    </button>
                    <span class="bmm-inline-note" id="bmm-save-excludes-note"></span>
                </div>

                <button type="button" class="button button-primary" id="bmm-export-start">
                    <?php echo esc_html__( 'Export To Zip', 'bd-mula-migration' ); ?>
                </button>
                <div class="bmm-status" id="bmm-export-status"></div>
                <div class="bmm-download" id="bmm-export-download"></div>
            </form>
        </div>

        <div class="bmm-card">
            <div class="bmm-card-header">
                <h2><?php echo esc_html__( 'Available Exports', 'bd-mula-migration' ); ?></h2>
            </div>
            <?php if ( empty( $exports ) ) : ?>
                <p><?php echo esc_html__( 'No exports found yet.', 'bd-mula-migration' ); ?></p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php echo esc_html__( 'File', 'bd-mula-migration' ); ?></th>
                            <th><?php echo esc_html__( 'Type', 'bd-mula-migration' ); ?></th>
                            <th><?php echo esc_html__( 'Size', 'bd-mula-migration' ); ?></th>
                            <th><?php echo esc_html__( 'Created', 'bd-mula-migration' ); ?></th>
                            <th><?php echo esc_html__( 'Actions', 'bd-mula-migration' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $exports as $export ) : ?>
                            <?php if ( 'export' !== $export['type'] ) : ?>
                                <?php continue; ?>
                            <?php endif; ?>
                            <tr>
                                <td><?php echo esc_html( $export['name'] ); ?></td>
                                <td><?php echo esc_html( ucfirst( $export['type'] ) ); ?></td>
                                <td><?php echo esc_html( bmm_format_bytes( $export['size'] ) ); ?></td>
                                <td><?php echo esc_html( date_i18n( 'Y-m-d H:i', $export['mtime'] ) ); ?></td>
                                <td>
                                    <a class="button button-secondary" href="<?php echo esc_url( bmm_get_export_download_url( $export['name'] ) ); ?>">
                                        <?php echo esc_html__( 'Download', 'bd-mula-migration' ); ?>
                                    </a>
                                    <a class="button button-link-delete" href="<?php echo esc_url( bmm_get_export_delete_url( $export['name'] ) ); ?>" onclick="return confirm('Delete this export?');">
                                        <?php echo esc_html__( 'Delete', 'bd-mula-migration' ); ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    private function render_import_panel() {
        $max_upload = bmm_get_upload_limit_label();
        ?>
        <div class="bmm-card">
            <div class="bmm-card-header">
                <h2><?php echo esc_html__( 'Import Site', 'bd-mula-migration' ); ?></h2>
            </div>
            <p><?php echo esc_html__( 'Upload an export package to restore database and wp-content files.', 'bd-mula-migration' ); ?></p>
            <form method="post" enctype="multipart/form-data" onsubmit="return false;">
                <?php wp_nonce_field( 'bmm_import', 'bmm_import_nonce' ); ?>
                <div class="bmm-dropzone" id="bmm-dropzone">
                    <div class="bmm-dropzone-inner">
                        <span class="dashicons dashicons-upload bmm-dropzone-icon"></span>
                        <div class="bmm-dropzone-text"><?php echo esc_html__( 'Drag & drop to upload', 'bd-mula-migration' ); ?></div>
                        <button type="button" class="button button-primary" id="bmm-import-pick">
                            <?php echo esc_html__( 'Import From Zip', 'bd-mula-migration' ); ?>
                        </button>
                        <input type="file" id="bmm-import-file" name="bmm_archive" accept=".zip" />
                    </div>
                </div>
                <p class="description"><?php echo esc_html__( 'Maximum upload size:', 'bd-mula-migration' ); ?> <?php echo esc_html( $max_upload ); ?></p>

                <div class="bmm-field">
                    <label>
                        <input type="checkbox" id="bmm-import-backup" checked="checked" />
                        <?php echo esc_html__( 'Create backup before import (recommended)', 'bd-mula-migration' ); ?>
                    </label>
                </div>

                <div class="bmm-field">
                    <label>
                        <input type="checkbox" id="bmm-import-apply-replace" />
                        <?php echo esc_html__( 'Run search/replace after import', 'bd-mula-migration' ); ?>
                    </label>
                </div>

                <div class="bmm-field bmm-inline">
                    <label for="bmm-import-search"><?php echo esc_html__( 'Old URL', 'bd-mula-migration' ); ?></label>
                    <input type="text" id="bmm-import-search" placeholder="https://old-site.com" />
                </div>
                <div class="bmm-field bmm-inline">
                    <label for="bmm-import-replace"><?php echo esc_html__( 'New URL', 'bd-mula-migration' ); ?></label>
                    <input type="text" id="bmm-import-replace" placeholder="https://new-site.com" />
                </div>

                <button type="button" class="button button-primary" id="bmm-import-start">
                    <?php echo esc_html__( 'Start Import', 'bd-mula-migration' ); ?>
                </button>
                <div class="bmm-status" id="bmm-import-status"></div>
                <div class="bmm-download" id="bmm-import-backup-link"></div>
            </form>
        </div>
        <?php
    }

    private function render_backups_panel() {
        $exports = bmm_list_exports();
        $backups = array();
        foreach ( $exports as $export ) {
            if ( 'backup' === $export['type'] ) {
                $backups[] = $export;
            }
        }
        ?>
        <div class="bmm-card">
            <div class="bmm-card-header bmm-card-actions">
                <h2><?php echo esc_html__( 'Backups', 'bd-mula-migration' ); ?></h2>
                <button type="button" class="button button-primary" id="bmm-backup-start">
                    <?php echo esc_html__( 'Create Backup', 'bd-mula-migration' ); ?>
                </button>
            </div>
            <div class="bmm-status" id="bmm-backup-status"></div>
            <div class="bmm-download" id="bmm-backup-download"></div>

            <?php if ( empty( $backups ) ) : ?>
                <p><?php echo esc_html__( 'No backups found yet.', 'bd-mula-migration' ); ?></p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php echo esc_html__( 'File', 'bd-mula-migration' ); ?></th>
                            <th><?php echo esc_html__( 'Size', 'bd-mula-migration' ); ?></th>
                            <th><?php echo esc_html__( 'Created', 'bd-mula-migration' ); ?></th>
                            <th><?php echo esc_html__( 'Actions', 'bd-mula-migration' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $backups as $backup ) : ?>
                            <tr>
                                <td><?php echo esc_html( $backup['name'] ); ?></td>
                                <td><?php echo esc_html( bmm_format_bytes( $backup['size'] ) ); ?></td>
                                <td><?php echo esc_html( date_i18n( 'Y-m-d H:i', $backup['mtime'] ) ); ?></td>
                                <td>
                                    <a class="button button-secondary" href="<?php echo esc_url( bmm_get_export_download_url( $backup['name'] ) ); ?>">
                                        <?php echo esc_html__( 'Download', 'bd-mula-migration' ); ?>
                                    </a>
                                    <a class="button button-link-delete" href="<?php echo esc_url( bmm_get_export_delete_url( $backup['name'] ) ); ?>" onclick="return confirm('Delete this backup?');">
                                        <?php echo esc_html__( 'Delete', 'bd-mula-migration' ); ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    public function handle_save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Permission denied.' );
        }

        check_admin_referer( 'bmm_save_settings', 'bmm_save_settings_nonce' );

        $raw_rules = isset( $_POST['bmm_exclude_rules'] ) ? wp_unslash( $_POST['bmm_exclude_rules'] ) : '';
        bmm_save_exclude_rules( $raw_rules );

        wp_safe_redirect( admin_url( 'admin.php?page=bmm-migration&tab=export&bmm_saved=1' ) );
        exit;
    }

    public function handle_save_excludes() {
        check_ajax_referer( 'bmm_save_excludes', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
        }

        $raw_rules = isset( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : '';
        bmm_save_exclude_rules( $raw_rules );

        wp_send_json_success( array( 'message' => 'Saved.' ) );
    }
}
