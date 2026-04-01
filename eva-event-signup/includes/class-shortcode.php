<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EVA_Event_Shortcode {
	private $db;
	private $assets_enqueued = false;

	public function __construct( EVA_Event_DB $db ) {
		$this->db = $db;
		add_shortcode( 'eva_event_signup', array( $this, 'render' ) );
	}

	public function render() {
		$settings = eva_event_get_settings();
		$totals   = $this->db->get_totals();
		$remaining_capacity = eva_event_remaining_capacity( $settings['capacity_total'], $totals['participants_sum'] );
		$is_event_full      = absint( $settings['capacity_total'] ) > 0 && 0 === $remaining_capacity;
		$this->enqueue_assets();

		$title       = ! empty( $settings['event_title'] ) ? $settings['event_title'] : __( 'Open Day Torrefazione Eva Caffe', 'eva-event-signup' );
		$description = ! empty( $settings['event_description'] ) ? $settings['event_description'] : '';

		$label_eyebrow             = eva_event_label( 'label_eyebrow', __( 'Evento gratuito in torrefazione', 'eva-event-signup' ) );
		$label_location            = eva_event_label( 'label_location', __( 'Luogo: Torrefazione Eva Caffe, Milano', 'eva-event-signup' ) );
		$label_duration            = eva_event_label( 'label_duration', __( 'Durata: 45 minuti di degustazione + Q&A', 'eva-event-signup' ) );
		$label_price               = eva_event_label( 'label_price', __( 'Prezzo: Gratuito', 'eva-event-signup' ) );
		$label_email               = eva_event_label( 'label_email', __( 'Email', 'eva-event-signup' ) );
		$label_participants        = eva_event_label( 'label_participants', __( 'Numero di partecipanti', 'eva-event-signup' ) );
		$label_newsletter          = eva_event_label( 'label_newsletter', __( 'Si, desidero ricevere aggiornamenti sul caffe e inviti ai prossimi eventi.', 'eva-event-signup' ) );
		$label_event_full_notice   = eva_event_label( 'label_event_full_notice', __( 'L\'evento attuale e al completo. Lascia la tua email e seleziona il consenso newsletter per ricevere aggiornamenti sui prossimi eventi.', 'eva-event-signup' ) );
		$label_website             = eva_event_label( 'label_website', __( 'Sito web', 'eva-event-signup' ) );
		$label_submit              = eva_event_label( 'label_submit', __( 'Prenota il mio posto', 'eva-event-signup' ) );
		$label_submit_full         = eva_event_label( 'label_submit_full', __( 'Avvisami del prossimo evento', 'eva-event-signup' ) );

		ob_start();
		?>
		<section class="eva-event" aria-labelledby="eva-event-title">
			<div class="eva-event__intro">
				<p class="eva-event__eyebrow"><?php echo esc_html( $label_eyebrow ); ?></p>
				<h2 id="eva-event-title"><?php echo esc_html( $title ); ?></h2>
				<p class="eva-event__description"><?php echo esc_html( $description ); ?></p>
				<ul class="eva-event__meta">
					<li><?php echo esc_html( $label_location ); ?></li>
					<li><?php echo esc_html( $label_duration ); ?></li>
					<li><?php echo esc_html( $label_price ); ?></li>
				</ul>
			</div>

			<div class="eva-event__card">
				<form class="eva-event__form" id="eva-event-signup-form" novalidate>
					<?php if ( $is_event_full ) : ?>
						<p class="eva-event__full-notice"><?php echo esc_html( $label_event_full_notice ); ?></p>
					<?php endif; ?>

					<div class="eva-field">
						<label for="eva-email"><?php echo esc_html( $label_email ); ?></label>
						<input id="eva-email" name="email" type="email" required autocomplete="email" />
					</div>

					<?php if ( ! $is_event_full ) : ?>
						<div class="eva-field">
							<label for="eva-participants"><?php echo esc_html( $label_participants ); ?></label>
							<input id="eva-participants" name="participants" type="number" required min="1" max="<?php echo esc_attr( absint( $settings['max_participants_per_submission'] ) ); ?>" value="1" />
						</div>
					<?php else : ?>
						<input name="participants" type="hidden" value="0" />
					<?php endif; ?>

					<div class="eva-field eva-field--checkbox">
						<input id="eva-newsletter" name="newsletter_optin" type="checkbox" value="1" <?php checked( $is_event_full ); ?> <?php if ( $is_event_full ) : ?>required<?php endif; ?> />
						<label for="eva-newsletter"><?php echo esc_html( $label_newsletter ); ?></label>
					</div>

					<div class="eva-field eva-field--hidden" aria-hidden="true">
						<label for="eva-website"><?php echo esc_html( $label_website ); ?></label>
						<input id="eva-website" name="website" type="text" tabindex="-1" autocomplete="off" />
					</div>

					<button type="submit" class="eva-event__submit"><?php echo esc_html( $is_event_full ? $label_submit_full : $label_submit ); ?></button>
					<p class="eva-event__feedback" id="eva-event-feedback" role="status" aria-live="polite"></p>
				</form>

			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	private function enqueue_assets() {
		if ( $this->assets_enqueued ) {
			return;
		}

		$css_path = EVA_EVENT_SIGNUP_PATH . 'assets/dist/frontend.css';
		$js_path  = EVA_EVENT_SIGNUP_PATH . 'assets/dist/frontend.js';

		$css_ver = file_exists( $css_path ) ? (string) filemtime( $css_path ) : EVA_EVENT_SIGNUP_VERSION;
		$js_ver  = file_exists( $js_path ) ? (string) filemtime( $js_path ) : EVA_EVENT_SIGNUP_VERSION;

		wp_enqueue_style(
			'eva-event-signup-frontend',
			EVA_EVENT_SIGNUP_URL . 'assets/dist/frontend.css',
			array(),
			$css_ver
		);

		wp_enqueue_script(
			'eva-event-signup-frontend',
			EVA_EVENT_SIGNUP_URL . 'assets/dist/frontend.js',
			array(),
			$js_ver,
			true
		);

		wp_localize_script(
			'eva-event-signup-frontend',
			'EVAEventSignup',
			array(
				'restUrl' => esc_url_raw( rest_url( 'eva-event/v1/signup' ) ),
			)
		);

		$this->assets_enqueued = true;
	}
}
