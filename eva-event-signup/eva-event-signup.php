<?php
/**
 * Plugin Name: Eva Event Signup
 * Plugin URI: https://example.com/
 * Description: Elegant landing page and signup flow for the Eva Caffe roastery event.
 * Version: 1.3.1
 * Author: Thomas Introini
 * Text Domain: eva-event-signup
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EVA_EVENT_SIGNUP_VERSION', '1.3.1' );
define( 'EVA_EVENT_SIGNUP_FILE', __FILE__ );
define( 'EVA_EVENT_SIGNUP_PATH', plugin_dir_path( __FILE__ ) );
define( 'EVA_EVENT_SIGNUP_URL', plugin_dir_url( __FILE__ ) );

require_once EVA_EVENT_SIGNUP_PATH . 'includes/helpers.php';
require_once EVA_EVENT_SIGNUP_PATH . 'includes/class-db.php';
require_once EVA_EVENT_SIGNUP_PATH . 'includes/class-brevo.php';
require_once EVA_EVENT_SIGNUP_PATH . 'includes/class-shortcode.php';
require_once EVA_EVENT_SIGNUP_PATH . 'includes/class-ajax.php';
require_once EVA_EVENT_SIGNUP_PATH . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'EVA_Event_Plugin', 'activate' ) );

add_action(
	'plugins_loaded',
	static function () {
		EVA_Event_Plugin::instance();
	}
);
