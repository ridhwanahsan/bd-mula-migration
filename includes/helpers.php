<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function bmm_array_get( array $array, $key, $default = null ) {
    return array_key_exists( $key, $array ) ? $array[ $key ] : $default;
}

function bmm_sanitize_text( $value ) {
    return is_string( $value ) ? sanitize_text_field( $value ) : '';
}

function bmm_get_upload_base() {
    $uploads = wp_upload_dir();

    return array(
        'dir' => $uploads['basedir'],
        'url' => $uploads['baseurl'],
    );
}

function bmm_mkdir_p( $dir ) {
    if ( ! is_dir( $dir ) ) {
        wp_mkdir_p( $dir );
    }

    return $dir;
}

function bmm_write_protection_files( $dir ) {
    $index_file = trailingslashit( $dir ) . 'index.html';
    if ( ! file_exists( $index_file ) ) {
        file_put_contents( $index_file, '' );
    }

    $htaccess = trailingslashit( $dir ) . '.htaccess';
    if ( ! file_exists( $htaccess ) ) {
        file_put_contents( $htaccess, "Deny from all\n" );
    }
}

function bmm_get_storage_dir() {
    $base = bmm_get_upload_base();
    $dir  = trailingslashit( $base['dir'] ) . 'bmm-migration';

    bmm_mkdir_p( $dir );
    bmm_write_protection_files( $dir );

    return $dir;
}

function bmm_get_storage_url() {
    $base = bmm_get_upload_base();

    return trailingslashit( $base['url'] ) . 'bmm-migration';
}

function bmm_get_temp_dir( $prefix = 'bmm' ) {
    $root = trailingslashit( bmm_get_storage_dir() ) . 'tmp';
    bmm_mkdir_p( $root );

    $name = $prefix . '-' . wp_generate_password( 12, false, false );
    $path = trailingslashit( $root ) . $name;
    bmm_mkdir_p( $path );

    return $path;
}

function bmm_get_upload_limit_label() {
    $limit = wp_max_upload_size();
    if ( defined( 'BMM_UPLOAD_LIMIT_BYTES' ) && BMM_UPLOAD_LIMIT_BYTES > 0 ) {
        return __( 'Unlimited', 'bd-mula-migration' );
    }

    return size_format( $limit );
}

function bmm_get_default_exclude_rules() {
    return array(
        '*.log',
        '*.tmp',
        '*.zip',
        '*.tar',
        '*.gz',
        '*.sql',
        '.git',
        '.svn',
        'node_modules',
        'vendor',
        'cache',
        'caches',
        'logs',
        'wp-content/cache',
        'wp-content/uploads/cache',
        'wp-content/uploads/bmm-migration',
        'wp-content/upgrade',
        'backup',
        'backups',
    );
}

function bmm_normalize_rule( $rule ) {
    $rule = trim( (string) $rule );
    if ( '' === $rule ) {
        return '';
    }

    $rule = str_replace( '\\', '/', $rule );
    $rule = trim( $rule );

    return trim( $rule, '/' );
}

function bmm_get_exclude_rules() {
    $stored = get_option( 'bmm_exclude_rules', array() );
    if ( ! is_array( $stored ) || empty( $stored ) ) {
        $stored = bmm_get_default_exclude_rules();
    }

    $rules = array();
    foreach ( $stored as $rule ) {
        $rule = bmm_normalize_rule( $rule );
        if ( '' !== $rule ) {
            $rules[] = $rule;
        }
    }

    return array_values( array_unique( $rules ) );
}

function bmm_rules_to_text( array $rules ) {
    return implode( "\n", $rules );
}

function bmm_save_exclude_rules( $raw ) {
    $lines = preg_split( '/\r\n|\r|\n/', (string) $raw );
    $rules = array();

    foreach ( $lines as $line ) {
        $rule = bmm_normalize_rule( $line );
        if ( '' !== $rule ) {
            $rules[] = $rule;
        }
    }

    if ( empty( $rules ) ) {
        $rules = bmm_get_default_exclude_rules();
    }

    update_option( 'bmm_exclude_rules', $rules, false );

    return $rules;
}

function bmm_parse_exclude_rules( $raw ) {
    $lines = preg_split( '/\r\n|\r|\n/', (string) $raw );
    $rules = array();

    foreach ( $lines as $line ) {
        $rule = bmm_normalize_rule( $line );
        if ( '' !== $rule ) {
            $rules[] = $rule;
        }
    }

    return array_values( array_unique( $rules ) );
}

function bmm_should_exclude( $path, $root, array $rules ) {
    $normalized = str_replace( '\\', '/', $path );
    $normalized = ltrim( $normalized, '/' );

    if ( $root ) {
        $root = rtrim( str_replace( '\\', '/', $root ), '/' );
        if ( 0 === strpos( $normalized, $root ) ) {
            $normalized = ltrim( substr( $normalized, strlen( $root ) ), '/' );
        }
    }

    $normalized_lower = strtolower( $normalized );

    foreach ( $rules as $rule ) {
        $rule = strtolower( bmm_normalize_rule( $rule ) );
        if ( '' === $rule ) {
            continue;
        }

        if ( false !== strpos( $rule, '*' ) || false !== strpos( $rule, '?' ) ) {
            if ( fnmatch( $rule, $normalized_lower, FNM_CASEFOLD ) ) {
                return true;
            }
        }

        if ( $normalized_lower === $rule ) {
            return true;
        }

        if ( false !== strpos( $normalized_lower, $rule ) ) {
            return true;
        }
    }

    return false;
}

function bmm_format_bytes( $bytes ) {
    $bytes = (float) $bytes;
    $units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
    $i = 0;

    while ( $bytes >= 1024 && $i < count( $units ) - 1 ) {
        $bytes /= 1024;
        $i++;
    }

    return number_format_i18n( $bytes, 2 ) . ' ' . $units[ $i ];
}

function bmm_db_escape( $value ) {
    global $wpdb;

    if ( is_null( $value ) ) {
        return 'NULL';
    }

    if ( is_bool( $value ) ) {
        return $value ? '1' : '0';
    }

    $string = (string) $value;

    if ( isset( $wpdb->dbh ) && $wpdb->dbh ) {
        return "'" . mysqli_real_escape_string( $wpdb->dbh, $string ) . "'";
    }

    return "'" . addslashes( $string ) . "'";
}

function bmm_db_dump( $filepath, $tables = null, array $options = array() ) {
    global $wpdb;

    $handle = fopen( $filepath, 'w' );
    if ( ! $handle ) {
        return new WP_Error( 'bmm_export_file', 'Unable to create database export file.' );
    }

    $tables = $tables ? $tables : $wpdb->get_col( 'SHOW TABLES' );
    $table_count = 0;
    $row_count   = 0;

    fwrite( $handle, "-- BD Mula Migration SQL Dump\n" );
    fwrite( $handle, "SET foreign_key_checks = 0;\n" );
    fwrite( $handle, "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n" );
    fwrite( $handle, "START TRANSACTION;\n\n" );

    foreach ( $tables as $table ) {
        $create = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
        if ( empty( $create ) ) {
            continue;
        }

        $table_count++;
        fwrite( $handle, "DROP TABLE IF EXISTS `{$table}`;\n" );
        fwrite( $handle, $create[1] . ";\n\n" );

        $offset = 0;
        $limit  = 500;
        $where  = '';

        if ( ! empty( $options['exclude_spam_comments'] ) && $table === $wpdb->comments ) {
            $where = "WHERE comment_approved != 'spam'";
        }

        if ( ! empty( $options['exclude_post_revisions'] ) && $table === $wpdb->posts ) {
            $where = "WHERE post_type != 'revision'";
        }

        do {
            $rows = $wpdb->get_results( "SELECT * FROM `{$table}` {$where} LIMIT {$limit} OFFSET {$offset}", ARRAY_A );
            if ( empty( $rows ) ) {
                break;
            }

            $columns  = array_keys( $rows[0] );
            $col_sql  = '`' . implode( '`,`', $columns ) . '`';
            $values   = array();

            foreach ( $rows as $row ) {
                $row_count++;
                $data = array();
                foreach ( $columns as $column ) {
                    $data[] = bmm_db_escape( $row[ $column ] );
                }
                $values[] = '(' . implode( ',', $data ) . ')';

                if ( count( $values ) >= 50 ) {
                    fwrite( $handle, "INSERT INTO `{$table}` ({$col_sql}) VALUES\n" . implode( ",\n", $values ) . ";\n" );
                    $values = array();
                }
            }

            if ( ! empty( $values ) ) {
                fwrite( $handle, "INSERT INTO `{$table}` ({$col_sql}) VALUES\n" . implode( ",\n", $values ) . ";\n" );
            }

            fwrite( $handle, "\n" );
            $offset += $limit;
        } while ( true );
    }

    fwrite( $handle, "COMMIT;\n" );
    fwrite( $handle, "SET foreign_key_checks = 1;\n" );
    fclose( $handle );

    return array(
        'tables' => $table_count,
        'rows'   => $row_count,
    );
}

function bmm_sql_import( $filepath ) {
    global $wpdb;

    $handle = fopen( $filepath, 'r' );
    if ( ! $handle ) {
        return new WP_Error( 'bmm_import_sql', 'Unable to open SQL file.' );
    }

    $statement   = '';
    $in_string   = false;
    $string_char = '';
    $in_comment  = false;

    while ( ( $line = fgets( $handle ) ) !== false ) {
        $trimmed = trim( $line );

        if ( $in_comment ) {
            if ( false !== strpos( $trimmed, '*/' ) ) {
                $in_comment = false;
            }
            continue;
        }

        if ( '' === $trimmed ) {
            continue;
        }

        if ( 0 === strpos( $trimmed, '--' ) || 0 === strpos( $trimmed, '#' ) ) {
            continue;
        }

        if ( 0 === strpos( $trimmed, '/*' ) ) {
            if ( false === strpos( $trimmed, '*/' ) ) {
                $in_comment = true;
            }
            continue;
        }

        $length = strlen( $line );
        for ( $i = 0; $i < $length; $i++ ) {
            $char = $line[ $i ];
            $statement .= $char;

            if ( '\\' === $char && $in_string ) {
                $i++;
                if ( $i < $length ) {
                    $statement .= $line[ $i ];
                }
                continue;
            }

            if ( ( '\'' === $char || '"' === $char ) ) {
                if ( ! $in_string ) {
                    $in_string   = true;
                    $string_char = $char;
                } elseif ( $string_char === $char ) {
                    $in_string   = false;
                    $string_char = '';
                }
            }

            if ( ';' === $char && ! $in_string ) {
                $wpdb->query( $statement );
                $statement = '';
            }
        }
    }

    if ( '' !== trim( $statement ) ) {
        $wpdb->query( $statement );
    }

    fclose( $handle );

    return true;
}

function bmm_recursive_replace( $search, $replace, $data, &$count = 0 ) {
    if ( is_string( $data ) ) {
        if ( is_serialized( $data ) ) {
            $unserialized = @unserialize( $data );
            if ( false !== $unserialized || 'b:0;' === $data ) {
                $replaced = bmm_recursive_replace( $search, $replace, $unserialized, $count );
                return serialize( $replaced );
            }
        }

        $new = str_replace( $search, $replace, $data, $local_count );
        $count += $local_count;

        return $new;
    }

    if ( is_array( $data ) ) {
        foreach ( $data as $key => $value ) {
            $data[ $key ] = bmm_recursive_replace( $search, $replace, $value, $count );
        }
    } elseif ( is_object( $data ) ) {
        $object_vars = get_object_vars( $data );
        foreach ( $object_vars as $key => $value ) {
            $data->$key = bmm_recursive_replace( $search, $replace, $value, $count );
        }
    }

    return $data;
}

function bmm_copy_dir( $source, $destination ) {
    if ( ! is_dir( $source ) ) {
        return false;
    }

    bmm_mkdir_p( $destination );

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator( $source, FilesystemIterator::SKIP_DOTS ),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ( $iterator as $item ) {
        $target = $destination . DIRECTORY_SEPARATOR . $iterator->getSubPathName();
        if ( $item->isDir() ) {
            bmm_mkdir_p( $target );
        } else {
            bmm_mkdir_p( dirname( $target ) );
            copy( $item->getPathname(), $target );
        }
    }

    return true;
}

function bmm_safe_zip_extract( $zip_path, $destination, &$errors = array() ) {
    if ( ! class_exists( 'ZipArchive' ) ) {
        $errors[] = 'ZipArchive not available.';
        return false;
    }

    $zip = new ZipArchive();
    if ( true !== $zip->open( $zip_path ) ) {
        $errors[] = 'Unable to open zip file.';
        return false;
    }

    for ( $i = 0; $i < $zip->numFiles; $i++ ) {
        $entry = $zip->getNameIndex( $i );
        $normalized = str_replace( '\\', '/', $entry );

        if ( false !== strpos( $normalized, '../' ) || 0 === strpos( $normalized, '/' ) ) {
            $errors[] = 'Blocked unsafe path: ' . $entry;
            continue;
        }

        $target = trailingslashit( $destination ) . $normalized;

        if ( '/' === substr( $normalized, -1 ) ) {
            bmm_mkdir_p( $target );
            continue;
        }

        bmm_mkdir_p( dirname( $target ) );
        $stream = $zip->getStream( $entry );
        if ( ! $stream ) {
            $errors[] = 'Failed to read: ' . $entry;
            continue;
        }

        $out = fopen( $target, 'w' );
        if ( ! $out ) {
            fclose( $stream );
            $errors[] = 'Failed to write: ' . $entry;
            continue;
        }

        stream_copy_to_stream( $stream, $out );
        fclose( $stream );
        fclose( $out );
    }

    $zip->close();

    return empty( $errors );
}

function bmm_delete_dir( $dir ) {
    if ( ! file_exists( $dir ) ) {
        return;
    }

    if ( is_file( $dir ) || is_link( $dir ) ) {
        @unlink( $dir );
        return;
    }

    $items = scandir( $dir );
    if ( ! $items ) {
        return;
    }

    foreach ( $items as $item ) {
        if ( '.' === $item || '..' === $item ) {
            continue;
        }

        bmm_delete_dir( $dir . DIRECTORY_SEPARATOR . $item );
    }

    @rmdir( $dir );
}

function bmm_is_valid_export_filename( $filename ) {
    return (bool) preg_match( '/^bmm-(export|backup)-[A-Za-z0-9-]+\.zip$/', $filename );
}

function bmm_get_export_file_path( $filename ) {
    $filename = sanitize_file_name( $filename );
    if ( '' === $filename || ! bmm_is_valid_export_filename( $filename ) ) {
        return '';
    }

    return trailingslashit( bmm_get_storage_dir() ) . $filename;
}

function bmm_get_export_download_url( $filename ) {
    $filename = sanitize_file_name( $filename );
    if ( '' === $filename ) {
        return '';
    }

    return wp_nonce_url(
        admin_url( 'admin-post.php?action=bmm_download&file=' . rawurlencode( $filename ) ),
        'bmm_download',
        'nonce'
    );
}

function bmm_get_export_delete_url( $filename ) {
    $filename = sanitize_file_name( $filename );
    if ( '' === $filename ) {
        return '';
    }

    return wp_nonce_url(
        admin_url( 'admin-post.php?action=bmm_delete_export&file=' . rawurlencode( $filename ) ),
        'bmm_delete_export',
        'nonce'
    );
}

function bmm_list_exports( $limit = 20 ) {
    $dir = bmm_get_storage_dir();
    if ( ! is_dir( $dir ) ) {
        return array();
    }

    $items = array();
    $iterator = new DirectoryIterator( $dir );
    foreach ( $iterator as $fileinfo ) {
        if ( ! $fileinfo->isFile() ) {
            continue;
        }

        $name = $fileinfo->getFilename();
        if ( ! preg_match( '/^bmm-(export|backup)-.+\.zip$/', $name ) ) {
            continue;
        }

        $type = ( 0 === strpos( $name, 'bmm-backup-' ) ) ? 'backup' : 'export';
        $items[] = array(
            'name'  => $name,
            'size'  => $fileinfo->getSize(),
            'mtime' => $fileinfo->getMTime(),
            'type'  => $type,
        );
    }

    usort(
        $items,
        function ( $a, $b ) {
            return $b['mtime'] <=> $a['mtime'];
        }
    );

    if ( $limit > 0 ) {
        $items = array_slice( $items, 0, $limit );
    }

    return $items;
}

function bmm_build_export_zip( $filename_prefix = 'bmm-export', array $manifest_extra = array(), array $options = array(), $rules_override = null ) {
    if ( ! class_exists( 'ZipArchive' ) ) {
        return new WP_Error( 'bmm_export_zip', 'ZipArchive extension not available.' );
    }

    @set_time_limit( 0 );
    wp_raise_memory_limit( 'admin' );

    $rules = is_array( $rules_override ) ? $rules_override : bmm_get_exclude_rules();
    $rules = bmm_apply_export_options_to_rules( $rules, $options );
    $tmp_dir = bmm_get_temp_dir( 'bmm-export' );

    $sql_file = trailingslashit( $tmp_dir ) . 'database.sql';
    $manifest_file = trailingslashit( $tmp_dir ) . 'manifest.json';

    $db_result = null;
    if ( empty( $options['exclude_database'] ) ) {
        $db_result = bmm_db_dump( $sql_file, null, $options );
        if ( is_wp_error( $db_result ) ) {
            bmm_delete_dir( $tmp_dir );
            return $db_result;
        }
    }

    $manifest = array_merge(
        array(
            'created_at'     => current_time( 'mysql' ),
            'site_url'       => site_url(),
            'home_url'       => home_url(),
            'wp_version'     => get_bloginfo( 'version' ),
            'php_version'    => PHP_VERSION,
            'plugin_version' => BMM_VERSION,
            'tables'         => bmm_array_get( $db_result ? $db_result : array(), 'tables', 0 ),
            'rows'           => bmm_array_get( $db_result ? $db_result : array(), 'rows', 0 ),
            'exclude_rules'  => $rules,
            'type'           => $filename_prefix,
            'options'        => $options,
        ),
        $manifest_extra
    );

    file_put_contents( $manifest_file, wp_json_encode( $manifest, JSON_PRETTY_PRINT ) );

    $token = wp_generate_password( 6, false, false );
    $filename = $filename_prefix . '-' . current_time( 'Ymd-His' ) . '-' . $token . '.zip';
    $storage_dir = bmm_get_storage_dir();
    $zip_path = trailingslashit( $storage_dir ) . $filename;

    $zip = new ZipArchive();
    if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
        bmm_delete_dir( $tmp_dir );
        return new WP_Error( 'bmm_export_zip', 'Unable to create zip file.' );
    }

    if ( empty( $options['exclude_database'] ) && file_exists( $sql_file ) ) {
        $zip->addFile( $sql_file, 'database.sql' );
    }
    $zip->addFile( $manifest_file, 'manifest.json' );

    $root = rtrim( WP_CONTENT_DIR, '\\/' );
    $root_length = strlen( $root );
    $base = 'files/wp-content';

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ( $iterator as $item ) {
        $path = $item->getPathname();
        if ( bmm_should_exclude( $path, $root, $rules ) ) {
            continue;
        }

        $relative = ltrim( str_replace( '\\', '/', substr( $path, $root_length ) ), '/' );
        $zip_entry = $base . '/' . $relative;

        if ( $item->isDir() ) {
            $zip->addEmptyDir( $zip_entry );
        } else {
            $zip->addFile( $path, $zip_entry );
        }
    }

    $zip->close();
    bmm_delete_dir( $tmp_dir );

    return array(
        'file'  => $filename,
        'path'  => $zip_path,
        'size'  => filesize( $zip_path ),
        'tables'=> bmm_array_get( $db_result ? $db_result : array(), 'tables', 0 ),
        'rows'  => bmm_array_get( $db_result ? $db_result : array(), 'rows', 0 ),
    );
}

function bmm_apply_export_options_to_rules( array $rules, array $options ) {
    if ( ! empty( $options['exclude_media'] ) ) {
        $rules[] = 'wp-content/uploads';
    }

    if ( ! empty( $options['exclude_themes'] ) ) {
        $rules[] = 'wp-content/themes';
    }

    if ( ! empty( $options['exclude_mu_plugins'] ) ) {
        $rules[] = 'wp-content/mu-plugins';
    }

    if ( ! empty( $options['exclude_plugins'] ) ) {
        $rules[] = 'wp-content/plugins';
    }

    if ( ! empty( $options['exclude_cache'] ) ) {
        $rules[] = 'wp-content/cache';
        $rules[] = 'wp-content/uploads/cache';
        $rules[] = 'wp-content/w3tc-cache';
    }

    if ( ! empty( $options['exclude_inactive_themes'] ) ) {
        $rules = array_merge( $rules, bmm_get_inactive_theme_rules() );
    }

    if ( ! empty( $options['exclude_inactive_plugins'] ) ) {
        $rules = array_merge( $rules, bmm_get_inactive_plugin_rules() );
    }

    $normalized = array();
    foreach ( $rules as $rule ) {
        $rule = bmm_normalize_rule( $rule );
        if ( '' !== $rule ) {
            $normalized[] = $rule;
        }
    }

    return array_values( array_unique( $normalized ) );
}

function bmm_get_inactive_theme_rules() {
    $rules = array();
    $active = array();

    $theme = wp_get_theme();
    if ( $theme->exists() ) {
        $active[] = $theme->get_stylesheet();
        $active[] = $theme->get_template();
    }

    $active = array_filter( array_unique( $active ) );
    $themes = wp_get_themes();

    foreach ( $themes as $slug => $data ) {
        if ( in_array( $slug, $active, true ) ) {
            continue;
        }

        $rules[] = 'wp-content/themes/' . $slug;
    }

    return $rules;
}

function bmm_get_inactive_plugin_rules() {
    if ( ! function_exists( 'get_plugins' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $all_plugins = get_plugins();
    $active = (array) get_option( 'active_plugins', array() );

    if ( is_multisite() ) {
        $network_active = array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) );
        $active = array_unique( array_merge( $active, $network_active ) );
    }

    $rules = array();
    foreach ( $all_plugins as $plugin_file => $data ) {
        if ( in_array( $plugin_file, $active, true ) ) {
            continue;
        }

        if ( false !== strpos( $plugin_file, '/' ) ) {
            $rules[] = 'wp-content/plugins/' . dirname( $plugin_file );
        } else {
            $rules[] = 'wp-content/plugins/' . $plugin_file;
        }
    }

    return $rules;
}
