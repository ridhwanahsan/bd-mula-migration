<?php
/**
 * Plugin Name: BD Mula Migration
 * Description: Lightweight migration tools for WordPress.
 * Version: 0.1.0
 * Author: BD Mula
 * Text Domain: bd-mula-migration
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'BMM_VERSION', '0.1.0' );
define( 'BMM_PATH', plugin_dir_path( __FILE__ ) );
define( 'BMM_URL', plugin_dir_url( __FILE__ ) );
define( 'BMM_BASENAME', plugin_basename( __FILE__ ) );
define( 'BMM_UPLOAD_LIMIT_BYTES', 10737418240 ); // 10 GB

require_once BMM_PATH . 'includes/helpers.php';
require_once BMM_PATH . 'includes/class-bmm-plugin.php';

function bmm() {
    return BMM_Plugin::instance();
}

bmm();
