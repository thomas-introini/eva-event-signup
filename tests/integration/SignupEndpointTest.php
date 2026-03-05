<?php

require_once __DIR__ . '/TestCase.php';

class SignupEndpointTest extends EVA_Event_Integration_TestCase {
	public function test_successful_signup_persists_row() {
		$payload = array(
			'email'            => 'guest@example.com',
			'participants'     => 2,
			'newsletter_optin' => false,
			'website'          => '',
		);

		$response = $this->submit_signup( $payload );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $data['ok'] );

		$db   = new EVA_Event_DB();
		$rows = $db->get_all_signups();

		$this->assertCount( 1, $rows );
		$this->assertSame( 'guest@example.com', $rows[0]['email'] );
		$this->assertSame( 2, (int) $rows[0]['participants'] );
		$this->assertSame( 'skipped', $rows[0]['brevo_status'] );
	}

	public function test_rejects_invalid_email() {
		$response = $this->submit_signup(
			array(
				'email'            => 'invalid-email',
				'participants'     => 1,
				'newsletter_optin' => false,
				'website'          => '',
			)
		);

		$data = $response->get_data();

		$this->assertSame( 422, $response->get_status() );
		$this->assertFalse( $data['ok'] );
	}

	public function test_blocks_when_submissions_are_disabled() {
		$settings                         = eva_event_get_settings();
		$settings['submissions_enabled']  = 0;
		$settings['admin_notification_email'] = '';
		eva_event_update_settings( $settings );

		$response = $this->submit_signup(
			array(
				'email'            => 'disabled@example.com',
				'participants'     => 1,
				'newsletter_optin' => false,
				'website'          => '',
			)
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( $response->get_data()['ok'] );
	}

	public function test_enforces_capacity_based_on_sum_of_participants() {
		$settings = eva_event_get_settings();
		$settings['capacity_total'] = 2;
		eva_event_update_settings( $settings );

		$first = $this->submit_signup(
			array(
				'email'            => 'cap1@example.com',
				'participants'     => 2,
				'newsletter_optin' => false,
				'website'          => '',
			)
		);

		$this->assertSame( 200, $first->get_status() );

		$ip = eva_event_get_user_ip();
		if ( ! empty( $ip ) ) {
			delete_transient( 'eva_event_rl_ip_' . md5( $ip ) );
		}

		$second = $this->submit_signup(
			array(
				'email'            => 'cap2@example.com',
				'participants'     => 1,
				'newsletter_optin' => false,
				'website'          => '',
			)
		);

		$this->assertSame( 409, $second->get_status() );
		$this->assertFalse( $second->get_data()['ok'] );
	}

	public function test_allows_newsletter_only_signup_when_event_is_full() {
		$settings                   = eva_event_get_settings();
		$settings['capacity_total'] = 1;
		eva_event_update_settings( $settings );

		$first = $this->submit_signup(
			array(
				'email'            => 'full1@example.com',
				'participants'     => 1,
				'newsletter_optin' => false,
				'website'          => '',
			)
		);

		$this->assertSame( 200, $first->get_status() );

		$ip = eva_event_get_user_ip();
		if ( ! empty( $ip ) ) {
			delete_transient( 'eva_event_rl_ip_' . md5( $ip ) );
		}

		$second = $this->submit_signup(
			array(
				'email'            => 'waitlist@example.com',
				'participants'     => 0,
				'newsletter_optin' => true,
				'website'          => '',
			)
		);

		$this->assertSame( 200, $second->get_status() );
		$this->assertTrue( $second->get_data()['ok'] );
		$this->assertSame( 'Grazie! Ti avviseremo del prossimo evento.', $second->get_data()['message'] );

		$db            = new EVA_Event_DB();
		$all_rows      = $db->get_all_signups();
		$waitlist_rows = $db->get_all_signups( array( 'email' => 'waitlist@example.com' ) );

		$this->assertCount( 2, $all_rows );
		$this->assertCount( 1, $waitlist_rows );
		$this->assertSame( 0, (int) $waitlist_rows[0]['participants'] );
	}

	public function test_requires_newsletter_optin_for_newsletter_only_signup_when_full() {
		$settings                   = eva_event_get_settings();
		$settings['capacity_total'] = 1;
		eva_event_update_settings( $settings );

		$first = $this->submit_signup(
			array(
				'email'            => 'full2@example.com',
				'participants'     => 1,
				'newsletter_optin' => false,
				'website'          => '',
			)
		);

		$this->assertSame( 200, $first->get_status() );

		$ip = eva_event_get_user_ip();
		if ( ! empty( $ip ) ) {
			delete_transient( 'eva_event_rl_ip_' . md5( $ip ) );
		}

		$second = $this->submit_signup(
			array(
				'email'            => 'no-news@example.com',
				'participants'     => 0,
				'newsletter_optin' => false,
				'website'          => '',
			)
		);

		$this->assertSame( 422, $second->get_status() );
		$this->assertFalse( $second->get_data()['ok'] );
	}

	public function test_honeypot_blocks_submission() {
		$response = $this->submit_signup(
			array(
				'email'            => 'honeypot@example.com',
				'participants'     => 1,
				'newsletter_optin' => false,
				'website'          => 'spam',
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertFalse( $response->get_data()['ok'] );
	}

	public function test_rate_limit_blocks_repeated_submit_for_same_email() {
		$payload = array(
			'email'            => 'limit@example.com',
			'participants'     => 1,
			'newsletter_optin' => false,
			'website'          => '',
		);

		$first = $this->submit_signup( $payload );
		$this->assertSame( 200, $first->get_status() );

		$second = $this->submit_signup( $payload );
		$this->assertSame( 429, $second->get_status() );
	}
}
