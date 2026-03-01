<?php

require_once __DIR__ . '/TestCase.php';

class AdminNotificationAndDeletionTest extends EVA_Event_Integration_TestCase {
	/**
	 * @var array
	 */
	private $captured_mail = array();

	public function test_admin_notification_email_contains_form_details_and_totals() {
		$settings                             = eva_event_get_settings();
		$settings['admin_notification_email'] = 'admin-notify@example.com';
		eva_event_update_settings( $settings );

		add_filter( 'pre_wp_mail', array( $this, 'capture_wp_mail' ), 10, 2 );

		$response = $this->submit_signup(
			array(
				'email'            => 'notify@example.com',
				'participants'     => 3,
				'newsletter_optin' => false,
				'website'          => '',
			)
		);

		remove_filter( 'pre_wp_mail', array( $this, 'capture_wp_mail' ), 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNotEmpty( $this->captured_mail );
		$this->assertStringContainsString( 'admin-notify@example.com', implode( ',', (array) $this->captured_mail['to'] ) );
		$this->assertStringContainsString( 'Nuova iscrizione ricevuta', $this->captured_mail['message'] );
		$this->assertStringContainsString( 'Totali evento', $this->captured_mail['message'] );
		$this->assertStringContainsString( 'notify@example.com', $this->captured_mail['message'] );
	}

	public function test_delete_signup_removes_only_target_row() {
		$db = new EVA_Event_DB();

		$first_id = $db->insert_signup(
			array(
				'email'            => 'delete-first@example.com',
				'participants'     => 1,
				'newsletter_optin' => 0,
			)
		);

		$second_id = $db->insert_signup(
			array(
				'email'            => 'delete-second@example.com',
				'participants'     => 2,
				'newsletter_optin' => 1,
			)
		);

		$this->assertNotEmpty( $first_id );
		$this->assertNotEmpty( $second_id );

		$deleted = $db->delete_signup( $first_id );
		$this->assertTrue( $deleted );

		$rows   = $db->get_all_signups();
		$emails = wp_list_pluck( $rows, 'email' );

		$this->assertCount( 1, $rows );
		$this->assertSame( array( 'delete-second@example.com' ), array_values( $emails ) );
	}

	public function capture_wp_mail( $null, $atts ) {
		$this->captured_mail = $atts;
		return true;
	}
}
