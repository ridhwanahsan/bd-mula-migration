<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class BMM_Export {
    public function __construct() {
        add_action( 'wp_ajax_bmm_export', array( $this, 'handle_export' ) );
        add_action( 'admin_post_bmm_download', array( $this, 'handle_download' ) );
        add_action( 'admin_post_bmm_delete_export', array( $this, 'handle_delete' ) );
        add_action( 'wp_ajax_bmm_create_backup', array( $this, 'handle_backup' ) );
    }

    public function handle_export() {
        check_ajax_referer( 'bmm_export', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
        }

        $raw_rules = isset( $_POST['exclude_rules'] ) ? wp_unslash( $_POST['exclude_rules'] ) : '';
        $rules = $raw_rules ? bmm_parse_exclude_rules( $raw_rules ) : bmm_get_exclude_rules();

        $options = array(
            'exclude_spam_comments'  => ! empty( $_POST['exclude_spam_comments'] ),
            'exclude_post_revisions' => ! empty( $_POST['exclude_post_revisions'] ),
            'exclude_media'          => ! empty( $_POST['exclude_media'] ),
            'exclude_themes'         => ! empty( $_POST['exclude_themes'] ),
            'exclude_inactive_themes'=> ! empty( $_POST['exclude_inactive_themes'] ),
            'exclude_mu_plugins'     => ! empty( $_POST['exclude_mu_plugins'] ),
            'exclude_plugins'        => ! empty( $_POST['exclude_plugins'] ),
            'exclude_inactive_plugins'=> ! empty( $_POST['exclude_inactive_plugins'] ),
            'exclude_cache'          => ! empty( $_POST['exclude_cache'] ),
            'exclude_database'       => ! empty( $_POST['exclude_database'] ),
        );

        $result = bmm_build_export_zip( 'bmm-export', array(), $options, $rules );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ), 500 );
        }

        $download_url = bmm_get_export_download_url( $result['file'] );

        wp_send_json_success( array(
            'file'         => $result['file'],
            'download_url' => $download_url,
            'size'         => bmm_format_bytes( $result['size'] ),
            'tables'       => bmm_array_get( $result, 'tables', 0 ),
            'rows'         => bmm_array_get( $result, 'rows', 0 ),
        ) );
    }

    public function handle_download() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Permission denied.' );
        }

        check_admin_referer( 'bmm_download', 'nonce' );

        $file = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
        if ( '' === $file || ! bmm_is_valid_export_filename( $file ) ) {
            wp_die( 'Missing file.' );
        }

        $path = bmm_get_export_file_path( $file );
        if ( ! $path || ! file_exists( $path ) ) {
            wp_die( 'File not found.' );
        }

        @set_time_limit( 0 );
        nocache_headers();
        header( 'Content-Type: application/zip' );
        header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
        header( 'Content-Length: ' . filesize( $path ) );

        readfile( $path );
        exit;
    }

    public function handle_delete() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Permission denied.' );
        }

        check_admin_referer( 'bmm_delete_export', 'nonce' );

        $file = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
        if ( '' === $file || ! bmm_is_valid_export_filename( $file ) ) {
            wp_die( 'Missing file.' );
        }

        $path = bmm_get_export_file_path( $file );
        if ( $path && file_exists( $path ) ) {
            @unlink( $path );
        }

        wp_safe_redirect( admin_url( 'admin.php?page=bmm-migration&tab=export&bmm_deleted=1' ) );
        exit;
    }

    public function handle_backup() {
        check_ajax_referer( 'bmm_backup', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
        }

        $result = bmm_build_export_zip( 'bmm-backup', array( 'note' => 'manual' ) );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ), 500 );
        }

        wp_send_json_success( array(
            'file'         => $result['file'],
            'download_url' => bmm_get_export_download_url( $result['file'] ),
            'size'         => bmm_format_bytes( $result['size'] ),
        ) );
    }
}
