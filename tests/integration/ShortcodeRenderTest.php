<?php

require_once __DIR__ . '/TestCase.php';

class ShortcodeRenderTest extends EVA_Event_Integration_TestCase {
	public function test_renders_full_event_notice_and_newsletter_requirement() {
		$settings                           = eva_event_get_settings();
		$settings['capacity_total']         = 1;
		$settings['label_event_full_notice'] = 'Evento completo: iscriviti alla newsletter per i prossimi appuntamenti.';
		eva_event_update_settings( $settings );

		$this->submit_signup(
			array(
				'email'            => 'full-render@example.com',
				'participants'     => 1,
				'newsletter_optin' => false,
				'website'          => '',
			)
		);

		$markup = do_shortcode( '[eva_event_signup]' );

		$this->assertStringContainsString( 'eva-event__full-notice', $markup );
		$this->assertStringContainsString( esc_html( $settings['label_event_full_notice'] ), $markup );
		$this->assertStringContainsString( 'name="participants" type="hidden" value="0"', $markup );
		$this->assertStringContainsString( 'name="newsletter_optin" type="checkbox" value="1"', $markup );
		$this->assertStringContainsString( 'checked=', $markup );
		$this->assertStringContainsString( 'required', $markup );
	}
}
