<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EVA_Event_Ajax {
	private $db;
	private $brevo;

	public function __construct( EVA_Event_DB $db, EVA_Event_Brevo $brevo ) {
		$this->db    = $db;
		$this->brevo = $brevo;
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route(
			'eva-event/v1',
			'/signup',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_signup' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function handle_signup( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'x-wp-nonce' );
		if ( empty( $nonce ) ) {
			$nonce = $request->get_param( '_wpnonce' );
		}

		if ( empty( $nonce ) || ! wp_verify_nonce( (string) $nonce, 'wp_rest' ) ) {
			return $this->error_response( __( 'Controllo di sicurezza non riuscito. Aggiorna la pagina e riprova.', 'eva-event-signup' ), 403 );
		}

		$honeypot = sanitize_text_field( (string) $request->get_param( 'website' ) );
		if ( ! empty( $honeypot ) ) {
			return $this->error_response( __( 'Invio bloccato.', 'eva-event-signup' ), 400 );
		}

		$email_raw        = (string) $request->get_param( 'email' );
		$participants_raw = $request->get_param( 'participants' );
		$optin_raw        = $request->get_param( 'newsletter_optin' );

		$email        = eva_event_normalize_email( $email_raw );
		$participants = absint( $participants_raw );
		$newsletter   = ! empty( $optin_raw ) ? 1 : 0;

		if ( empty( $email ) || ! is_email( $email ) ) {
			return $this->error_response( __( 'Inserisci un indirizzo email valido.', 'eva-event-signup' ), 422 );
		}

		if ( $participants < 1 ) {
			return $this->error_response( __( 'I partecipanti devono essere almeno 1.', 'eva-event-signup' ), 422 );
		}

		$settings = eva_event_get_settings();
		$max      = max( 1, absint( $settings['max_participants_per_submission'] ) );

		if ( $participants > $max ) {
			/* translators: %d is max participants allowed per submission. */
			return $this->error_response( sprintf( __( 'Puoi prenotare fino a %d partecipanti per iscrizione.', 'eva-event-signup' ), $max ), 422 );
		}

		if ( empty( $settings['submissions_enabled'] ) ) {
			return $this->error_response( __( 'Le iscrizioni sono temporaneamente sospese. Riprova piu tardi.', 'eva-event-signup' ), 403 );
		}

		$rate_limit_message = $this->check_rate_limit( $email );
		if ( $rate_limit_message ) {
			return $this->error_response( $rate_limit_message, 429 );
		}

		$totals         = $this->db->get_totals();
		$current_people = absint( $totals['participants_sum'] );
		$capacity_total = absint( $settings['capacity_total'] );

		if ( $capacity_total > 0 && ( $current_people + $participants ) > $capacity_total ) {
			$remaining = eva_event_remaining_capacity( $capacity_total, $current_people );
			if ( 0 === $remaining ) {
				return $this->error_response( __( 'La capienza dell\'evento e stata raggiunta. Grazie per l\'interesse.', 'eva-event-signup' ), 409 );
			}

			/* translators: %d is the amount of spots left. */
			return $this->error_response( sprintf( __( 'Sono disponibili solo %d posti.', 'eva-event-signup' ), $remaining ), 409 );
		}

		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_textarea_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		$signup_id = $this->db->insert_signup(
			array(
				'email'            => $email,
				'participants'     => $participants,
				'newsletter_optin' => $newsletter,
				'brevo_status'     => $newsletter ? 'error' : 'skipped',
				'brevo_message'    => $newsletter ? '' : __( 'Consenso newsletter non selezionato.', 'eva-event-signup' ),
				'user_ip'          => eva_event_get_user_ip(),
				'user_agent'       => $user_agent,
			)
		);

		if ( is_wp_error( $signup_id ) ) {
			return $this->error_response( $signup_id->get_error_message(), 500 );
		}

		if ( $newsletter ) {
			$brevo_result = $this->brevo->subscribe(
				$email,
				$settings['brevo_list_id'],
				! empty( $settings['brevo_double_optin'] )
			);

			$this->db->update_brevo_status( $signup_id, $brevo_result['status'], $brevo_result['message'] );
		}

		$totals    = $this->db->get_totals();
		$remaining = eva_event_remaining_capacity( $settings['capacity_total'], $totals['participants_sum'] );

		return rest_ensure_response(
			array(
				'ok'      => true,
				'message' => __( 'Grazie! Il tuo posto e confermato.', 'eva-event-signup' ),
				'totals'  => array(
					'signups'            => (int) $totals['signup_count'],
					'participants'       => (int) $totals['participants_sum'],
					'remaining_capacity' => $remaining,
				),
			)
		);
	}

	private function check_rate_limit( $email ) {
		$ip = eva_event_get_user_ip();

		$ip_key = $ip ? 'eva_event_rl_ip_' . md5( $ip ) : '';
		if ( $ip_key && get_transient( $ip_key ) ) {
			return __( 'Troppi tentativi. Attendi un minuto prima di riprovare.', 'eva-event-signup' );
		}

		$email_key = 'eva_event_rl_email_' . md5( $email );
		if ( get_transient( $email_key ) ) {
			return __( 'Attendi qualche secondo prima di inviare di nuovo.', 'eva-event-signup' );
		}

		if ( $ip_key ) {
			set_transient( $ip_key, 1, 30 );
		}

		set_transient( $email_key, 1, 60 );

		return null;
	}

	private function error_response( $message, $status = 400 ) {
		return new WP_REST_Response(
			array(
				'ok'      => false,
				'message' => (string) $message,
			),
			$status
		);
	}
}
