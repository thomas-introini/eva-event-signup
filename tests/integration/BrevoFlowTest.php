<?php

require_once __DIR__ . '/TestCase.php';

class BrevoFlowTest extends EVA_Event_Integration_TestCase {
	public function test_newsletter_optin_marks_subscribed_on_successful_brevo_call() {
		$this->configure_brevo_settings();

		add_filter( 'pre_http_request', array( $this, 'mock_success_brevo_response' ), 10, 3 );

		$response = $this->submit_signup(
			array(
				'email'            => 'newsletter-success@example.com',
				'participants'     => 1,
				'newsletter_optin' => true,
				'website'          => '',
			)
		);

		remove_filter( 'pre_http_request', array( $this, 'mock_success_brevo_response' ), 10 );

		$this->assertSame( 200, $response->get_status() );

		$db   = new EVA_Event_DB();
		$rows = $db->get_all_signups();
		$this->assertSame( 'subscribed', $rows[0]['brevo_status'] );
	}

	public function test_newsletter_optin_marks_already_exists_on_brevo_conflict() {
		$this->configure_brevo_settings();

		add_filter( 'pre_http_request', array( $this, 'mock_conflict_brevo_response' ), 10, 3 );

		$response = $this->submit_signup(
			array(
				'email'            => 'newsletter-existing@example.com',
				'participants'     => 1,
				'newsletter_optin' => true,
				'website'          => '',
			)
		);

		remove_filter( 'pre_http_request', array( $this, 'mock_conflict_brevo_response' ), 10 );

		$this->assertSame( 200, $response->get_status() );

		$db   = new EVA_Event_DB();
		$rows = $db->get_all_signups();
		$this->assertSame( 'already_exists', $rows[0]['brevo_status'] );
	}

	public function test_newsletter_optin_marks_error_on_wp_http_error() {
		$this->configure_brevo_settings();

		add_filter( 'pre_http_request', array( $this, 'mock_wp_error_response' ), 10, 3 );

		$response = $this->submit_signup(
			array(
				'email'            => 'newsletter-error@example.com',
				'participants'     => 1,
				'newsletter_optin' => true,
				'website'          => '',
			)
		);

		remove_filter( 'pre_http_request', array( $this, 'mock_wp_error_response' ), 10 );

		$this->assertSame( 200, $response->get_status() );

		$db   = new EVA_Event_DB();
		$rows = $db->get_all_signups();
		$this->assertSame( 'error', $rows[0]['brevo_status'] );
	}

	public function test_send_template_email_returns_success_for_transactional_endpoint() {
		eva_event_update_brevo_api_key( 'test-api-key' );

		$brevo = new EVA_Event_Brevo();

		add_filter( 'pre_http_request', array( $this, 'mock_success_transactional_response' ), 10, 3 );

		$result = $brevo->send_template_email(
			'reminder@example.com',
			44,
			array(
				'event_title' => 'Open Day',
			)
		);

		remove_filter( 'pre_http_request', array( $this, 'mock_success_transactional_response' ), 10 );

		$this->assertTrue( $result['ok'] );
	}

	public function mock_success_brevo_response( $preempt, $args, $url ) {
		if ( false === strpos( $url, 'api.brevo.com/v3/contacts' ) ) {
			return $preempt;
		}

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( array( 'id' => 1001 ) ),
			'response' => array(
				'code'    => 201,
				'message' => 'Created',
			),
		);
	}

	public function mock_conflict_brevo_response( $preempt, $args, $url ) {
		if ( false === strpos( $url, 'api.brevo.com/v3/contacts' ) ) {
			return $preempt;
		}

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( array( 'message' => 'Contact already exists' ) ),
			'response' => array(
				'code'    => 400,
				'message' => 'Bad Request',
			),
		);
	}

	public function mock_wp_error_response( $preempt, $args, $url ) {
		if ( false === strpos( $url, 'api.brevo.com/v3/contacts' ) ) {
			return $preempt;
		}

		return new WP_Error( 'http_request_failed', 'Connection timed out' );
	}

	public function mock_success_transactional_response( $preempt, $args, $url ) {
		if ( false === strpos( $url, 'api.brevo.com/v3/smtp/email' ) ) {
			return $preempt;
		}

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( array( 'messageId' => '<1@test>' ) ),
			'response' => array(
				'code'    => 201,
				'message' => 'Created',
			),
		);
	}

	private function configure_brevo_settings() {
		$settings                  = eva_event_get_settings();
		$settings['brevo_list_id'] = 12;
		eva_event_update_settings( $settings );
		eva_event_update_brevo_api_key( 'test-api-key' );
	}
}
