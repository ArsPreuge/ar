<?php
/**
 * Plugin Name:       AR Galéria
 * Description:       Rozšírená realita bez aplikácie: jedna adresa, kamera rozpozná dielo a prehrá k nemu video. Správa diel a štatistiky priamo vo WordPresse.
 * Version:           0.29.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Ars Preuge
 * License:           GPL-2.0-or-later
 * Text Domain:       ars-ar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ARS_AR_VERSION', '0.29.2' );
define( 'ARS_AR_DB_VERSION', '1' );
define( 'ARS_AR_FILE', __FILE__ );
define( 'ARS_AR_DIR', plugin_dir_path( __FILE__ ) );
define( 'ARS_AR_URL', plugin_dir_url( __FILE__ ) );
define( 'ARS_AR_CPT', 'ars_ar_work' );

require_once ARS_AR_DIR . 'includes/helpers.php';
require_once ARS_AR_DIR . 'includes/works.php';
require_once ARS_AR_DIR . 'includes/layers.php';
require_once ARS_AR_DIR . 'includes/folders.php';
require_once ARS_AR_DIR . 'includes/apriltag.php';
require_once ARS_AR_DIR . 'includes/targets.php';
require_once ARS_AR_DIR . 'includes/stats.php';
require_once ARS_AR_DIR . 'includes/settings.php';
require_once ARS_AR_DIR . 'includes/frontend.php';
require_once ARS_AR_DIR . 'includes/studio.php';
require_once ARS_AR_DIR . 'includes/roles.php';

register_activation_hook( __FILE__, 'ars_ar_activate' );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

function ars_ar_activate() {
	ars_ar_register_cpt();
	ars_ar_add_rewrite();
	ars_ar_install_db();
	flush_rewrite_rules();
}

add_action( 'plugins_loaded', function () {
	if ( get_option( 'ars_ar_db_version' ) !== ARS_AR_DB_VERSION ) {
		ars_ar_install_db();
	}
} );
