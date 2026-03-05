<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EVA_Event_Plugin {
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public static function activate() {
		EVA_Event_DB::activate();

		if ( false === get_option( eva_event_settings_option_key(), false ) ) {
			add_option( eva_event_settings_option_key(), eva_event_default_settings(), '', 'no' );
		}

		if ( false === get_option( eva_event_api_key_option_key(), false ) ) {
			add_option( eva_event_api_key_option_key(), '', '', 'no' );
		}
	}

	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		$db    = new EVA_Event_DB();
		$brevo = new EVA_Event_Brevo();

		new EVA_Event_Shortcode( $db );
		new EVA_Event_Ajax( $db, $brevo );

		if ( is_admin() ) {
			require_once EVA_EVENT_SIGNUP_PATH . 'includes/class-admin.php';
			new EVA_Event_Admin( $db, $brevo );
		}
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'eva-event-signup', false, dirname( plugin_basename( EVA_EVENT_SIGNUP_FILE ) ) . '/languages' );
	}
}
