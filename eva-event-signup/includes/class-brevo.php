<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EVA_Event_Brevo {
	public function subscribe( $email, $list_id, $double_optin = false ) {
		$api_key = eva_event_get_brevo_api_key();
		$email   = eva_event_normalize_email( $email );
		$list_id = absint( $list_id );

		if ( empty( $api_key ) || $list_id < 1 ) {
			return array(
				'status'  => 'skipped',
				'message' => __( 'Brevo non configurato.', 'eva-event-signup' ),
			);
		}

		$endpoint = apply_filters( 'eva_event_brevo_endpoint', 'https://api.brevo.com/v3/contacts' );

		$payload = array(
			'email'         => $email,
			'listIds'       => array( $list_id ),
			'updateEnabled' => false,
		);

		if ( $double_optin ) {
			eva_event_debug_log( 'Doppio opt-in attivo nelle impostazioni, ma l\'endpoint predefinito non include il contesto del template di conferma. Fallback su creazione contatto standard.' );
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 12,
				'headers' => array(
					'accept'       => 'application/json',
					'content-type' => 'application/json',
					'api-key'      => $api_key,
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			eva_event_debug_log( array( 'brevo_error' => $response->get_error_message() ) );
			return array(
				'status'  => 'error',
				'message' => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( in_array( $code, array( 200, 201, 204 ), true ) ) {
			return array(
				'status'  => 'subscribed',
				'message' => __( 'Contatto iscritto alla newsletter.', 'eva-event-signup' ),
			);
		}

		if ( 400 === $code ) {
			$message = isset( $data['message'] ) ? (string) $data['message'] : '';
			if ( false !== stripos( $message, 'already' ) || false !== stripos( $message, 'exists' ) ) {
				return array(
					'status'  => 'already_exists',
					'message' => __( 'Il contatto esiste gia in Brevo.', 'eva-event-signup' ),
				);
			}
		}

		$generic_message = isset( $data['message'] ) ? (string) $data['message'] : __( 'Errore Brevo sconosciuto.', 'eva-event-signup' );
		eva_event_debug_log(
			array(
				'brevo_http_code' => $code,
				'brevo_body'      => $data,
			)
		);

		return array(
			'status'  => 'error',
			'message' => $generic_message,
		);
	}
}
