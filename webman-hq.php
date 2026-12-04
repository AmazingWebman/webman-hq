<?php
/**
 * Plugin Name:       Webman HQ
 * Plugin URI:        https://theamazingwebman.com
 * Description:       Client portal for The Amazing Webman: client logins, work requests, messages and project tracking.
 * Version:           0.8.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            The Amazing Webman
 * Author URI:        https://theamazingwebman.com
 * License:           GPL-2.0-or-later
 * Text Domain:       webman-hq
 */

defined( 'ABSPATH' ) || exit;

define( 'WHQ_VERSION', '0.8.0' );
define( 'WHQ_DB_VERSION', '6' );
define( 'WHQ_FILE', __FILE__ );
define( 'WHQ_DIR', plugin_dir_path( __FILE__ ) );
define( 'WHQ_URL', plugin_dir_url( __FILE__ ) );

require_once WHQ_DIR . 'includes/helpers.php';
require_once WHQ_DIR . 'includes/class-settings.php';
require_once WHQ_DIR . 'includes/class-install.php';
require_once WHQ_DIR . 'includes/class-db.php';
require_once WHQ_DIR . 'includes/class-auth.php';
require_once WHQ_DIR . 'includes/class-files.php';
require_once WHQ_DIR . 'includes/class-mailer.php';
require_once WHQ_DIR . 'includes/class-imap.php';
require_once WHQ_DIR . 'includes/class-mime.php';
require_once WHQ_DIR . 'includes/class-inbound.php';
require_once WHQ_DIR . 'includes/class-transcribe.php';
require_once WHQ_DIR . 'includes/class-requests.php';
require_once WHQ_DIR . 'includes/class-checks.php';
require_once WHQ_DIR . 'includes/class-portal.php';
require_once WHQ_DIR . 'includes/class-admin.php';

register_activation_hook( __FILE__, array( 'WHQ_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WHQ_Install', 'deactivate' ) );

add_action( 'plugins_loaded', function () {
	WHQ_Install::maybe_upgrade();
	WHQ_Auth::init();
	WHQ_Files::init();
	WHQ_Inbound::init();
	WHQ_Transcribe::init();
	WHQ_Portal::init();
	if ( is_admin() ) {
		WHQ_Admin::init();
	}
} );
