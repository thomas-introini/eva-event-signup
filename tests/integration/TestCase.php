<?php

/**
 * Base test case for plugin integration tests.
 */
abstract class EVA_Event_Integration_TestCase extends WP_UnitTestCase {
	/**
	 * @var int
	 */
	protected $admin_user_id = 0;

	public function setUp(): void {
		parent::setUp();

		if ( class_exists( 'EVA_Event_DB' ) ) {
			EVA_Event_DB::activate();
		}

		$this->admin_user_id = self::factory()->user->create(
			array(
				'role' => 'administrator',
			)
		);

		wp_set_current_user( $this->admin_user_id );
		do_action( 'rest_api_init' );

		$settings                             = eva_event_default_settings();
		$settings['admin_notification_email'] = '';
		eva_event_update_settings( $settings );
		eva_event_update_brevo_api_key( '' );

		$this->truncate_signups_table();
	}

	public function tearDown(): void {
		$this->truncate_signups_table();
		wp_set_current_user( 0 );

		parent::tearDown();
	}

	protected function truncate_signups_table() {
		global $wpdb;

		if ( class_exists( 'EVA_Event_DB' ) ) {
			$wpdb->query( 'DELETE FROM ' . EVA_Event_DB::table_name() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
	}

	/**
	 * Submit payload to REST endpoint.
	 *
	 * @param array $payload Submission payload.
	 * @return WP_REST_Response
	 */
	protected function submit_signup( array $payload ) {
		$request = new WP_REST_Request( 'POST', '/eva-event/v1/signup' );
		$request->set_header( 'x-wp-nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_body_params( $payload );

		return rest_do_request( $request );
	}
}
