<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class BMM_Import {
    public function __construct() {
        add_action( 'wp_ajax_bmm_import', array( $this, 'handle_import' ) );
        add_action( 'wp_ajax_bmm_search_replace', array( $this, 'handle_search_replace' ) );
    }

    public function handle_import() {
        check_ajax_referer( 'bmm_import', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
        }

        if ( empty( $_FILES['archive'] ) ) {
            wp_send_json_error( array( 'message' => 'No archive provided.' ), 400 );
        }

        $upload = wp_handle_upload(
            $_FILES['archive'],
            array(
                'test_form' => false,
                'mimes'     => array( 'zip' => 'application/zip' ),
            )
        );

        if ( isset( $upload['error'] ) ) {
            wp_send_json_error( array( 'message' => $upload['error'] ), 500 );
        }

        $zip_path = $upload['file'];
        $tmp_dir  = bmm_get_temp_dir( 'bmm-import' );
        $errors   = array();

        if ( ! bmm_safe_zip_extract( $zip_path, $tmp_dir, $errors ) ) {
            bmm_delete_dir( $tmp_dir );
            @unlink( $zip_path );
            wp_send_json_error( array( 'message' => implode( '\n', $errors ) ), 500 );
        }

        $sql_file = trailingslashit( $tmp_dir ) . 'database.sql';
        if ( ! file_exists( $sql_file ) ) {
            bmm_delete_dir( $tmp_dir );
            @unlink( $zip_path );
            wp_send_json_error( array( 'message' => 'Missing database.sql in archive.' ), 500 );
        }

        @set_time_limit( 0 );
        wp_raise_memory_limit( 'admin' );

        $create_backup = ! isset( $_POST['create_backup'] ) || '1' === $_POST['create_backup'];
        $backup_info = null;

        if ( $create_backup ) {
            $backup_result = bmm_build_export_zip( 'bmm-backup', array( 'note' => 'pre-import' ) );
            if ( is_wp_error( $backup_result ) ) {
                bmm_delete_dir( $tmp_dir );
                @unlink( $zip_path );
                wp_send_json_error( array( 'message' => $backup_result->get_error_message() ), 500 );
            }

            $backup_info = array(
                'file'         => $backup_result['file'],
                'download_url' => bmm_get_export_download_url( $backup_result['file'] ),
                'size'         => bmm_format_bytes( $backup_result['size'] ),
            );
        }

        $import_result = bmm_sql_import( $sql_file );
        if ( is_wp_error( $import_result ) ) {
            bmm_delete_dir( $tmp_dir );
            @unlink( $zip_path );
            wp_send_json_error( array( 'message' => $import_result->get_error_message() ), 500 );
        }

        $files_dir = trailingslashit( $tmp_dir ) . 'files/wp-content';
        if ( is_dir( $files_dir ) ) {
            bmm_copy_dir( $files_dir, WP_CONTENT_DIR );
        }

        $search = isset( $_POST['search'] ) ? esc_url_raw( wp_unslash( $_POST['search'] ) ) : '';
        $replace = isset( $_POST['replace'] ) ? esc_url_raw( wp_unslash( $_POST['replace'] ) ) : '';
        $apply_replace = isset( $_POST['apply_replace'] ) && '1' === $_POST['apply_replace'];
        $replace_result = null;

        if ( $apply_replace && $search && $replace ) {
            $replace_result = $this->run_search_replace( $search, $replace );
        }

        bmm_delete_dir( $tmp_dir );
        @unlink( $zip_path );
        wp_cache_flush();

        wp_send_json_success( array(
            'message' => 'Import completed.',
            'replace' => $replace_result,
            'backup'  => $backup_info,
        ) );
    }

    public function handle_search_replace() {
        check_ajax_referer( 'bmm_search_replace', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
        }

        $search  = isset( $_POST['search'] ) ? esc_url_raw( wp_unslash( $_POST['search'] ) ) : '';
        $replace = isset( $_POST['replace'] ) ? esc_url_raw( wp_unslash( $_POST['replace'] ) ) : '';

        if ( '' === $search || '' === $replace ) {
            wp_send_json_error( array( 'message' => 'Search and replace values are required.' ), 400 );
        }

        @set_time_limit( 0 );
        wp_raise_memory_limit( 'admin' );

        $result = $this->run_search_replace( $search, $replace );
        wp_cache_flush();

        wp_send_json_success( array(
            'message' => 'Search/replace completed.',
            'result'  => $result,
        ) );
    }

    private function run_search_replace( $search, $replace ) {
        global $wpdb;

        $tables = $wpdb->get_col( 'SHOW TABLES' );
        $tables_processed = 0;
        $rows_scanned = 0;
        $changes = 0;

        foreach ( $tables as $table ) {
            $columns = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A );
            if ( empty( $columns ) ) {
                continue;
            }

            $primary_keys = array();
            $text_columns = array();

            foreach ( $columns as $column ) {
                if ( 'PRI' === $column['Key'] ) {
                    $primary_keys[] = $column['Field'];
                }

                $type = strtolower( $column['Type'] );
                if ( false !== strpos( $type, 'char' ) || false !== strpos( $type, 'text' ) ) {
                    $text_columns[] = $column['Field'];
                }
            }

            if ( empty( $primary_keys ) || empty( $text_columns ) ) {
                continue;
            }

            $offset = 0;
            $limit  = 200;

            do {
                $rows = $wpdb->get_results( "SELECT * FROM `{$table}` LIMIT {$limit} OFFSET {$offset}", ARRAY_A );
                if ( empty( $rows ) ) {
                    break;
                }

                foreach ( $rows as $row ) {
                    $rows_scanned++;
                    $update = array();

                    foreach ( $text_columns as $column ) {
                        $value = $row[ $column ];
                        if ( null === $value || '' === $value ) {
                            continue;
                        }

                        $local_count = 0;
                        $new_value = bmm_recursive_replace( $search, $replace, $value, $local_count );
                        if ( $new_value !== $value ) {
                            $update[ $column ] = $new_value;
                            $changes += $local_count;
                        }
                    }

                    if ( ! empty( $update ) ) {
                        $where = array();
                        foreach ( $primary_keys as $key ) {
                            $where[ $key ] = $row[ $key ];
                        }
                        $wpdb->update( $table, $update, $where );
                    }
                }

                $offset += $limit;
            } while ( count( $rows ) === $limit );

            $tables_processed++;
        }

        return array(
            'tables' => $tables_processed,
            'rows'   => $rows_scanned,
            'changes'=> $changes,
        );
    }
}
