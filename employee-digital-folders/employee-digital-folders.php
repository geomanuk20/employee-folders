<?php
/**
 * Plugin Name: Employee Digital Folders
 * Description: Store and manage digital employee folders and documents in WordPress using custom MySQL/MariaDB tables and protected server storage.
 * Version: 1.0.0
 * Author: Office Employee Folder
 * License: GPL-2.0-or-later
 * Text Domain: employee-digital-folders
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EDF_VERSION', '1.0.0' );
define( 'EDF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EDF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once EDF_PLUGIN_DIR . 'includes/class-edf-db.php';
require_once EDF_PLUGIN_DIR . 'includes/class-edf-storage.php';
require_once EDF_PLUGIN_DIR . 'includes/class-edf-admin.php';
require_once EDF_PLUGIN_DIR . 'includes/class-edf-shortcode.php';

/**
 * Initialize plugin tables and protected upload directory on activation.
 */
function edf_activate_plugin() {
	EDF_DB::create_tables();
	EDF_Storage::ensure_protected_directory();
}
register_activation_hook( __FILE__, 'edf_activate_plugin' );

/**
 * Boot plugin components.
 */
function edf_init_plugin() {
	EDF_Storage::register_hooks();
	EDF_Admin::register_hooks();
	EDF_Shortcode::register_hooks();
}
add_action( 'plugins_loaded', 'edf_init_plugin' );
