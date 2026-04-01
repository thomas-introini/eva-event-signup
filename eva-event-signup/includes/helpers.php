<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function eva_event_settings_option_key() {
	return 'eva_event_settings';
}

function eva_event_api_key_option_key() {
	return 'eva_event_brevo_api_key';
}

function eva_event_default_settings() {
	$admin_email = get_option( 'admin_email', '' );
	if ( ! is_email( $admin_email ) ) {
		$admin_email = '';
	}

	return array(
		'submissions_enabled'             => 1,
		'capacity_total'                  => 120,
		'max_participants_per_submission' => 6,
		'event_title'                     => 'Open Day Torrefazione Eva Caffe',
		'event_description'               => 'Partecipa a una degustazione guidata gratuita, incontra il team della torrefazione e scopri il nostro nuovo profilo stagionale.',
		'admin_notification_email'        => $admin_email,
		'label_eyebrow'                   => 'Evento gratuito in torrefazione',
		'label_location'                  => 'Luogo: Torrefazione Eva Caffe, Milano',
		'label_duration'                  => 'Durata: 45 minuti di degustazione + Q&A',
		'label_price'                     => 'Prezzo: Gratuito',
		'label_email'                     => 'Email',
		'label_participants'              => 'Numero di partecipanti',
		'label_newsletter'                => 'Si, desidero ricevere aggiornamenti sul caffe e inviti ai prossimi eventi.',
		'label_event_full_notice'         => 'L\'evento attuale e al completo. Lascia la tua email e seleziona il consenso newsletter per ricevere aggiornamenti sui prossimi eventi.',
		'label_website'                   => 'Sito web',
		'label_submit'                    => 'Prenota il mio posto',
		'label_submit_full'               => 'Avvisami del prossimo evento',
		'brevo_list_id'                   => 0,
		'brevo_reminder_template_id'      => 0,
		'brevo_double_optin'              => 0,
	);
}

function eva_event_get_settings() {
	$settings = get_option( eva_event_settings_option_key(), array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}

	return wp_parse_args( $settings, eva_event_default_settings() );
}

function eva_event_get_setting( $key, $default = null ) {
	$settings = eva_event_get_settings();

	if ( array_key_exists( $key, $settings ) ) {
		return $settings[ $key ];
	}

	return $default;
}

function eva_event_label( $key, $default ) {
	$value = eva_event_get_setting( $key, '' );
	if ( is_string( $value ) && '' !== trim( $value ) ) {
		return $value;
	}

	return $default;
}

function eva_event_update_settings( array $settings ) {
	$merged = wp_parse_args( $settings, eva_event_default_settings() );

	if ( false === get_option( eva_event_settings_option_key(), false ) ) {
		add_option( eva_event_settings_option_key(), $merged, '', 'no' );
		return;
	}

	update_option( eva_event_settings_option_key(), $merged, false );
}

function eva_event_get_brevo_api_key() {
	$value = get_option( eva_event_api_key_option_key(), '' );

	if ( ! is_string( $value ) ) {
		return '';
	}

	return trim( $value );
}

function eva_event_update_brevo_api_key( $api_key ) {
	$api_key = is_string( $api_key ) ? trim( $api_key ) : '';

	if ( false === get_option( eva_event_api_key_option_key(), false ) ) {
		add_option( eva_event_api_key_option_key(), $api_key, '', 'no' );
		return;
	}

	update_option( eva_event_api_key_option_key(), $api_key, false );
}

function eva_event_normalize_email( $email ) {
	$email = sanitize_email( $email );
	return strtolower( trim( $email ) );
}

function eva_event_get_user_ip() {
	$candidates = array(
		'HTTP_CF_CONNECTING_IP',
		'HTTP_X_REAL_IP',
		'HTTP_X_FORWARDED_FOR',
		'REMOTE_ADDR',
	);

	foreach ( $candidates as $header ) {
		if ( empty( $_SERVER[ $header ] ) ) {
			continue;
		}

		$raw = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
		$ip  = trim( explode( ',', $raw )[0] );

		if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return $ip;
		}
	}

	return '';
}

function eva_event_debug_log( $message ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( '[eva-event-signup] ' . wp_json_encode( $message ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

function eva_event_remaining_capacity( $capacity_total, $participants_sum ) {
	$capacity_total   = absint( $capacity_total );
	$participants_sum = absint( $participants_sum );

	if ( 0 === $capacity_total ) {
		return -1;
	}

	$remaining = $capacity_total - $participants_sum;
	return $remaining > 0 ? $remaining : 0;
}
