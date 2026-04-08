<?php
/**
 * Plugin Name: Alt Wizard For WordPress
 * Plugin URI:  https://github.com/sahava/alt-wizard-wp
 * Description: Manage alt text for every image in your media library from one place.
 * Version:     1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author:      Simo Ahava
 * License:     GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: alt-wizard-wp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ALT_WIZARD_VERSION',    '1.0.0' );
define( 'ALT_WIZARD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ALT_WIZARD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once ALT_WIZARD_PLUGIN_DIR . 'includes/class-alt-wizard-admin.php';
require_once ALT_WIZARD_PLUGIN_DIR . 'includes/class-alt-wizard-ajax.php';

add_action( 'plugins_loaded', static function () {
	new Alt_Wizard_Admin();
	new Alt_Wizard_Ajax();
} );
