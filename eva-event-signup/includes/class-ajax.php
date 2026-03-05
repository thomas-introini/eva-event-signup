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

		$settings = eva_event_get_settings();
		$totals   = $this->db->get_totals();
		$current_people = absint( $totals['participants_sum'] );
		$capacity_total = absint( $settings['capacity_total'] );
		$is_event_full  = $capacity_total > 0 && $current_people >= $capacity_total;
		$is_newsletter_only = 0 === $participants;

		if ( $is_event_full && $is_newsletter_only && ! $newsletter ) {
			return $this->error_response( __( 'L\'evento e al completo. Seleziona il consenso newsletter per ricevere il prossimo invito.', 'eva-event-signup' ), 422 );
		}

		if ( $participants < 1 && ! ( $is_event_full && $is_newsletter_only && $newsletter ) ) {
			return $this->error_response( __( 'I partecipanti devono essere almeno 1.', 'eva-event-signup' ), 422 );
		}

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

		if ( $capacity_total > 0 && ! $is_newsletter_only && ( $current_people + $participants ) > $capacity_total ) {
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

		$brevo_status  = $newsletter ? 'error' : 'skipped';
		$brevo_message = $newsletter ? '' : __( 'Consenso newsletter non selezionato.', 'eva-event-signup' );

		if ( $newsletter ) {
			$brevo_result = $this->brevo->subscribe(
				$email,
				$settings['brevo_list_id'],
				! empty( $settings['brevo_double_optin'] )
			);

			$brevo_status  = $brevo_result['status'];
			$brevo_message = $brevo_result['message'];

			$this->db->update_brevo_status( $signup_id, $brevo_result['status'], $brevo_result['message'] );
		}

		$totals    = $this->db->get_totals();
		$remaining = eva_event_remaining_capacity( $settings['capacity_total'], $totals['participants_sum'] );

		$this->send_admin_notification(
			array(
				'signup_id'       => $signup_id,
				'email'           => $email,
				'participants'    => $participants,
				'newsletter'      => $newsletter,
				'brevo_status'    => $brevo_status,
				'brevo_message'   => $brevo_message,
				'user_ip'         => eva_event_get_user_ip(),
				'user_agent'      => $user_agent,
				'totals'          => $totals,
				'remaining'       => $remaining,
				'capacity_total'  => absint( $settings['capacity_total'] ),
				'event_title'     => (string) $settings['event_title'],
				'notify_to_email' => isset( $settings['admin_notification_email'] ) ? (string) $settings['admin_notification_email'] : '',
			)
		);

		$success_message = $is_event_full && $is_newsletter_only
			? __( 'Grazie! Ti avviseremo del prossimo evento.', 'eva-event-signup' )
			: __( 'Grazie! Il tuo posto e confermato.', 'eva-event-signup' );

		return rest_ensure_response(
			array(
				'ok'      => true,
				'message' => $success_message,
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

	private function send_admin_notification( array $context ) {
		$to = isset( $context['notify_to_email'] ) ? sanitize_email( $context['notify_to_email'] ) : '';
		if ( empty( $to ) || ! is_email( $to ) ) {
			return;
		}

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject   = sprintf( __( '[%s] Nuova iscrizione evento', 'eva-event-signup' ), $site_name );

		$remaining_text = __( 'Illimitata', 'eva-event-signup' );
		if ( isset( $context['remaining'] ) && (int) $context['remaining'] >= 0 ) {
			$remaining_text = (string) absint( $context['remaining'] );
		}

		$capacity_text = isset( $context['capacity_total'] ) && absint( $context['capacity_total'] ) > 0 ? (string) absint( $context['capacity_total'] ) : __( 'Illimitata', 'eva-event-signup' );

		$newsletter_text = ! empty( $context['newsletter'] ) ? __( 'Si', 'eva-event-signup' ) : __( 'No', 'eva-event-signup' );

		ob_start();
		?>
		<h2><?php echo esc_html__( 'Nuova iscrizione ricevuta', 'eva-event-signup' ); ?></h2>
		<p><?php echo esc_html__( 'Dettagli inviati dal form', 'eva-event-signup' ); ?></p>
		<table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse;border-color:#dddddd;">
			<tr><th align="left"><?php echo esc_html__( 'ID iscrizione', 'eva-event-signup' ); ?></th><td><?php echo esc_html( (string) absint( $context['signup_id'] ) ); ?></td></tr>
			<tr><th align="left"><?php echo esc_html__( 'Evento', 'eva-event-signup' ); ?></th><td><?php echo esc_html( (string) $context['event_title'] ); ?></td></tr>
			<tr><th align="left"><?php echo esc_html__( 'Email', 'eva-event-signup' ); ?></th><td><?php echo esc_html( (string) $context['email'] ); ?></td></tr>
			<tr><th align="left"><?php echo esc_html__( 'Partecipanti', 'eva-event-signup' ); ?></th><td><?php echo esc_html( (string) absint( $context['participants'] ) ); ?></td></tr>
			<tr><th align="left"><?php echo esc_html__( 'Consenso newsletter', 'eva-event-signup' ); ?></th><td><?php echo esc_html( $newsletter_text ); ?></td></tr>
			<tr><th align="left"><?php echo esc_html__( 'Stato Brevo', 'eva-event-signup' ); ?></th><td><?php echo esc_html( (string) $context['brevo_status'] ); ?></td></tr>
			<tr><th align="left"><?php echo esc_html__( 'Messaggio Brevo', 'eva-event-signup' ); ?></th><td><?php echo esc_html( (string) $context['brevo_message'] ); ?></td></tr>
			<tr><th align="left"><?php echo esc_html__( 'IP utente', 'eva-event-signup' ); ?></th><td><?php echo esc_html( (string) $context['user_ip'] ); ?></td></tr>
			<tr><th align="left"><?php echo esc_html__( 'User Agent', 'eva-event-signup' ); ?></th><td><?php echo esc_html( (string) $context['user_agent'] ); ?></td></tr>
		</table>

		<h3><?php echo esc_html__( 'Totali evento', 'eva-event-signup' ); ?></h3>
		<table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse;border-color:#dddddd;">
			<tr><th align="left"><?php echo esc_html__( 'Iscrizioni totali', 'eva-event-signup' ); ?></th><td><?php echo esc_html( (string) absint( $context['totals']['signup_count'] ) ); ?></td></tr>
			<tr><th align="left"><?php echo esc_html__( 'Partecipanti totali', 'eva-event-signup' ); ?></th><td><?php echo esc_html( (string) absint( $context['totals']['participants_sum'] ) ); ?></td></tr>
			<tr><th align="left"><?php echo esc_html__( 'Capienza configurata', 'eva-event-signup' ); ?></th><td><?php echo esc_html( $capacity_text ); ?></td></tr>
			<tr><th align="left"><?php echo esc_html__( 'Capienza residua', 'eva-event-signup' ); ?></th><td><?php echo esc_html( $remaining_text ); ?></td></tr>
		</table>
		<?php
		$body = (string) ob_get_clean();

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$sent    = wp_mail( $to, $subject, $body, $headers );

		if ( ! $sent ) {
			eva_event_debug_log( array( 'admin_mail_error' => 'wp_mail returned false', 'to' => $to ) );
		}
	}
}
