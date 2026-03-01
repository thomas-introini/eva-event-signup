<?php

require_once __DIR__ . '/TestCase.php';

class HelpersTest extends EVA_Event_Integration_TestCase {
	public function test_remaining_capacity_returns_unlimited_when_total_is_zero() {
		$this->assertSame( -1, eva_event_remaining_capacity( 0, 25 ) );
	}

	public function test_remaining_capacity_returns_zero_when_full() {
		$this->assertSame( 0, eva_event_remaining_capacity( 10, 10 ) );
		$this->assertSame( 0, eva_event_remaining_capacity( 10, 14 ) );
	}

	public function test_normalize_email_sanitizes_and_lowercases() {
		$this->assertSame(
			'user@example.com',
			eva_event_normalize_email( '  User@Example.com  ' )
		);
	}
}
