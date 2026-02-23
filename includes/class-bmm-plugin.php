<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class BMM_Plugin {
    private static $instance = null;
    private $export;
    private $import;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {
        $this->load_dependencies();
        $this->register_hooks();
    }

    private function load_dependencies() {
        require_once BMM_PATH . 'includes/class-bmm-admin.php';
        require_once BMM_PATH . 'includes/class-bmm-export.php';
        require_once BMM_PATH . 'includes/class-bmm-import.php';
    }

    private function register_hooks() {
        register_activation_hook( BMM_BASENAME, array( $this, 'on_activate' ) );
        register_deactivation_hook( BMM_BASENAME, array( $this, 'on_deactivate' ) );

        add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
        add_action( 'init', array( $this, 'configure_unlimited_upload' ) );
        add_filter( 'upload_size_limit', array( $this, 'override_upload_limit' ), 99 );

        if ( is_admin() ) {
            BMM_Admin::instance();
        }

        $this->export = new BMM_Export();
        $this->import = new BMM_Import();
    }

    public function load_textdomain() {
        load_plugin_textdomain( 'bd-mula-migration', false, dirname( BMM_BASENAME ) . '/languages' );
    }

    public function on_activate() {
        // Placeholder for future setup tasks.
    }

    public function on_deactivate() {
        // Placeholder for future cleanup tasks.
    }

    public function configure_unlimited_upload() {
        @ini_set( 'upload_max_filesize', '10G' );
        @ini_set( 'post_max_size', '10G' );
        @ini_set( 'max_execution_time', '0' );
        @ini_set( 'max_input_time', '0' );
        @ini_set( 'memory_limit', '-1' );
    }

    public function override_upload_limit( $size ) {
        $limit = defined( 'BMM_UPLOAD_LIMIT_BYTES' ) ? (int) BMM_UPLOAD_LIMIT_BYTES : 0;
        if ( $limit > 0 ) {
            return max( (int) $size, $limit );
        }

        return $size;
    }
}
