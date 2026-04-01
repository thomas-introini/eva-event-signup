<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class EVA_Event_Admin {
	private $db;
	private $brevo;

	public function __construct( EVA_Event_DB $db, EVA_Event_Brevo $brevo ) {
		$this->db    = $db;
		$this->brevo = $brevo;

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_settings_save' ) );
		add_action( 'admin_post_eva_event_export_csv', array( $this, 'handle_export_csv' ) );
		add_action( 'admin_post_eva_event_delete_all', array( $this, 'handle_delete_all' ) );
		add_action( 'admin_post_eva_event_delete_single', array( $this, 'handle_delete_single' ) );
		add_action( 'admin_post_eva_event_send_reminder', array( $this, 'handle_send_reminder' ) );
	}

	public function register_menu() {
		add_submenu_page(
			'tools.php',
			__( 'Iscrizioni Evento Eva', 'eva-event-signup' ),
			__( 'Evento Eva', 'eva-event-signup' ),
			'manage_options',
			'eva-event-signup',
			array( $this, 'render_page' )
		);
	}

	public function handle_settings_save() {
		if ( ! is_admin() || ! isset( $_POST['eva_event_settings_nonce'], $_POST['eva_event_settings_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['eva_event_settings_nonce'] ) ), 'eva_event_save_settings' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			add_settings_error( 'eva_event', 'nonce_error', __( 'Controllo di sicurezza non riuscito. Impostazioni non salvate.', 'eva-event-signup' ), 'error' );
			return;
		}

		$submitted = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$setting_tab = isset( $submitted['setting_tab'] ) ? sanitize_key( $submitted['setting_tab'] ) : 'general';

		$settings = eva_event_get_settings();

		if ( 'labels' === $setting_tab ) {
			$label_keys = array(
				'label_eyebrow',
				'label_location',
				'label_duration',
				'label_price',
				'label_email',
				'label_participants',
				'label_newsletter',
				'label_event_full_notice',
				'label_website',
				'label_submit',
				'label_submit_full',
			);

			foreach ( $label_keys as $label_key ) {
				$settings[ $label_key ] = isset( $submitted[ $label_key ] ) ? sanitize_text_field( $submitted[ $label_key ] ) : '';
			}
		} else {
			$admin_notification_email_raw = isset( $submitted['admin_notification_email'] ) ? trim( (string) $submitted['admin_notification_email'] ) : '';
			$admin_notification_email     = sanitize_email( $admin_notification_email_raw );
			if ( '' !== $admin_notification_email_raw && ! is_email( $admin_notification_email ) ) {
				add_settings_error( 'eva_event', 'invalid_email', __( 'Email notifiche admin non valida.', 'eva-event-signup' ), 'error' );
				return;
			}

			$settings['submissions_enabled']             = isset( $submitted['submissions_enabled'] ) ? 1 : 0;
			$settings['capacity_total']                  = max( 0, absint( $submitted['capacity_total'] ?? 0 ) );
			$settings['max_participants_per_submission'] = max( 1, absint( $submitted['max_participants_per_submission'] ?? 1 ) );
			$settings['event_title']                     = sanitize_text_field( $submitted['event_title'] ?? '' );
			$settings['event_description']               = sanitize_textarea_field( $submitted['event_description'] ?? '' );
			$settings['admin_notification_email']        = $admin_notification_email;
			$settings['brevo_list_id']                   = absint( $submitted['brevo_list_id'] ?? 0 );
			$settings['brevo_reminder_template_id']      = absint( $submitted['brevo_reminder_template_id'] ?? 0 );
			$settings['brevo_double_optin']              = isset( $submitted['brevo_double_optin'] ) ? 1 : 0;

			$api_key = isset( $submitted['brevo_api_key'] ) ? sanitize_text_field( $submitted['brevo_api_key'] ) : '';
			eva_event_update_brevo_api_key( $api_key );
		}

		eva_event_update_settings( $settings );

		add_settings_error( 'eva_event', 'saved', __( 'Impostazioni salvate.', 'eva-event-signup' ), 'updated' );
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Non hai i permessi per accedere a questa pagina.', 'eva-event-signup' ) );
		}

		$settings  = eva_event_get_settings();
		$totals    = $this->db->get_totals();
		$remaining = eva_event_remaining_capacity( $settings['capacity_total'], $totals['participants_sum'] );
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $active_tab, array( 'general', 'labels' ), true ) ) {
			$active_tab = 'general';
		}

		$list_table = new EVA_Event_Signups_List_Table( $this->db );
		$list_table->prepare_items();

		$export_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=eva_event_export_csv' ),
			'eva_event_export_csv'
		);

		if ( isset( $_GET['deleted_single'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			add_settings_error( 'eva_event', 'deleted_single', __( 'Iscrizione eliminata.', 'eva-event-signup' ), 'updated' );
		}

		if ( isset( $_GET['deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			add_settings_error( 'eva_event', 'deleted_all', __( 'Tutte le iscrizioni sono state eliminate.', 'eva-event-signup' ), 'updated' );
		}

		if ( isset( $_GET['reminder_sent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$sent_count    = isset( $_GET['reminder_sent'] ) ? absint( wp_unslash( $_GET['reminder_sent'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$failed_count  = isset( $_GET['reminder_failed'] ) ? absint( wp_unslash( $_GET['reminder_failed'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$skipped_count = isset( $_GET['reminder_skipped'] ) ? absint( wp_unslash( $_GET['reminder_skipped'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			$message = sprintf(
				/* translators: 1: sent count, 2: failed count, 3: skipped count. */
				__( 'Promemoria inviati: %1$d. Falliti: %2$d. Saltati: %3$d.', 'eva-event-signup' ),
				$sent_count,
				$failed_count,
				$skipped_count
			);

			add_settings_error( 'eva_event', 'reminder_result', $message, $failed_count > 0 ? 'error' : 'updated' );
		}

		if ( isset( $_GET['reminder_template_missing'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			add_settings_error( 'eva_event', 'reminder_template_missing', __( 'Configura prima il Template ID promemoria Brevo nelle impostazioni.', 'eva-event-signup' ), 'error' );
		}

		settings_errors( 'eva_event' );
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Iscrizioni Evento Eva', 'eva-event-signup' ); ?></h1>

			<h2><?php echo esc_html__( 'Panoramica', 'eva-event-signup' ); ?></h2>
			<div style="display:flex;gap:16px;flex-wrap:wrap;margin:12px 0 20px;">
				<div style="background:#fff;border:1px solid #dcdcde;padding:14px 18px;min-width:210px;">
					<strong><?php echo esc_html__( 'Iscrizioni totali', 'eva-event-signup' ); ?></strong>
					<div style="font-size:24px;"><?php echo esc_html( (string) $totals['signup_count'] ); ?></div>
				</div>
				<div style="background:#fff;border:1px solid #dcdcde;padding:14px 18px;min-width:210px;">
					<strong><?php echo esc_html__( 'Partecipanti totali', 'eva-event-signup' ); ?></strong>
					<div style="font-size:24px;"><?php echo esc_html( (string) $totals['participants_sum'] ); ?></div>
				</div>
				<div style="background:#fff;border:1px solid #dcdcde;padding:14px 18px;min-width:210px;">
					<strong><?php echo esc_html__( 'Capacita residua', 'eva-event-signup' ); ?></strong>
					<div style="font-size:24px;"><?php echo $remaining < 0 ? esc_html__( 'Illimitata', 'eva-event-signup' ) : esc_html( (string) $remaining ); ?></div>
				</div>
			</div>

			<h2 class="nav-tab-wrapper">
				<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'eva-event-signup', 'tab' => 'general' ), admin_url( 'tools.php' ) ) ); ?>" class="nav-tab <?php echo 'general' === $active_tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__( 'Impostazioni', 'eva-event-signup' ); ?></a>
				<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'eva-event-signup', 'tab' => 'labels' ), admin_url( 'tools.php' ) ) ); ?>" class="nav-tab <?php echo 'labels' === $active_tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__( 'Etichette frontend', 'eva-event-signup' ); ?></a>
			</h2>

			<?php if ( 'labels' === $active_tab ) : ?>
				<form method="post" action="">
					<?php wp_nonce_field( 'eva_event_save_settings', 'eva_event_settings_nonce' ); ?>
					<input type="hidden" name="setting_tab" value="labels" />
					<table class="form-table" role="presentation">
						<tr><th scope="row"><label for="label_eyebrow"><?php echo esc_html__( 'Eyebrow evento', 'eva-event-signup' ); ?></label></th><td><input id="label_eyebrow" name="label_eyebrow" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['label_eyebrow'] ); ?>" /></td></tr>
						<tr><th scope="row"><label for="label_location"><?php echo esc_html__( 'Riga luogo', 'eva-event-signup' ); ?></label></th><td><input id="label_location" name="label_location" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['label_location'] ); ?>" /></td></tr>
						<tr><th scope="row"><label for="label_duration"><?php echo esc_html__( 'Riga durata', 'eva-event-signup' ); ?></label></th><td><input id="label_duration" name="label_duration" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['label_duration'] ); ?>" /></td></tr>
						<tr><th scope="row"><label for="label_price"><?php echo esc_html__( 'Riga prezzo', 'eva-event-signup' ); ?></label></th><td><input id="label_price" name="label_price" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['label_price'] ); ?>" /></td></tr>
						<tr><th scope="row"><label for="label_email"><?php echo esc_html__( 'Label email', 'eva-event-signup' ); ?></label></th><td><input id="label_email" name="label_email" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['label_email'] ); ?>" /></td></tr>
						<tr><th scope="row"><label for="label_participants"><?php echo esc_html__( 'Label partecipanti', 'eva-event-signup' ); ?></label></th><td><input id="label_participants" name="label_participants" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['label_participants'] ); ?>" /></td></tr>
						<tr><th scope="row"><label for="label_newsletter"><?php echo esc_html__( 'Label newsletter', 'eva-event-signup' ); ?></label></th><td><textarea id="label_newsletter" name="label_newsletter" rows="2" class="large-text"><?php echo esc_textarea( (string) $settings['label_newsletter'] ); ?></textarea></td></tr>
						<tr><th scope="row"><label for="label_event_full_notice"><?php echo esc_html__( 'Messaggio evento completo', 'eva-event-signup' ); ?></label></th><td><textarea id="label_event_full_notice" name="label_event_full_notice" rows="2" class="large-text"><?php echo esc_textarea( (string) $settings['label_event_full_notice'] ); ?></textarea></td></tr>
						<tr><th scope="row"><label for="label_website"><?php echo esc_html__( 'Label honeypot', 'eva-event-signup' ); ?></label></th><td><input id="label_website" name="label_website" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['label_website'] ); ?>" /></td></tr>
						<tr><th scope="row"><label for="label_submit"><?php echo esc_html__( 'Label pulsante invio', 'eva-event-signup' ); ?></label></th><td><input id="label_submit" name="label_submit" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['label_submit'] ); ?>" /></td></tr>
						<tr><th scope="row"><label for="label_submit_full"><?php echo esc_html__( 'Label pulsante quando completo', 'eva-event-signup' ); ?></label></th><td><input id="label_submit_full" name="label_submit_full" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['label_submit_full'] ); ?>" /></td></tr>
					</table>
					<p>
						<button class="button button-primary" type="submit" name="eva_event_settings_submit" value="1"><?php echo esc_html__( 'Salva etichette', 'eva-event-signup' ); ?></button>
					</p>
				</form>
			<?php else : ?>
				<form method="post" action="">
					<?php wp_nonce_field( 'eva_event_save_settings', 'eva_event_settings_nonce' ); ?>
					<input type="hidden" name="setting_tab" value="general" />
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php echo esc_html__( 'Iscrizioni abilitate', 'eva-event-signup' ); ?></th>
							<td><label><input type="checkbox" name="submissions_enabled" value="1" <?php checked( ! empty( $settings['submissions_enabled'] ) ); ?> /> <?php echo esc_html__( 'Consenti nuove iscrizioni', 'eva-event-signup' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="capacity_total"><?php echo esc_html__( 'Capienza (partecipanti totali)', 'eva-event-signup' ); ?></label></th>
							<td><input id="capacity_total" name="capacity_total" type="number" min="0" value="<?php echo esc_attr( (string) absint( $settings['capacity_total'] ) ); ?>" class="small-text" /> <p class="description"><?php echo esc_html__( 'Imposta 0 per capienza illimitata.', 'eva-event-signup' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="max_participants_per_submission"><?php echo esc_html__( 'Massimo partecipanti per iscrizione', 'eva-event-signup' ); ?></label></th>
							<td><input id="max_participants_per_submission" name="max_participants_per_submission" type="number" min="1" value="<?php echo esc_attr( (string) absint( $settings['max_participants_per_submission'] ) ); ?>" class="small-text" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="event_title"><?php echo esc_html__( 'Titolo evento', 'eva-event-signup' ); ?></label></th>
							<td><input id="event_title" name="event_title" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['event_title'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="event_description"><?php echo esc_html__( 'Descrizione breve evento', 'eva-event-signup' ); ?></label></th>
							<td><textarea id="event_description" name="event_description" rows="3" class="large-text"><?php echo esc_textarea( (string) $settings['event_description'] ); ?></textarea></td>
						</tr>
						<tr>
							<th scope="row"><label for="admin_notification_email"><?php echo esc_html__( 'Email notifiche admin', 'eva-event-signup' ); ?></label></th>
							<td>
								<input id="admin_notification_email" name="admin_notification_email" type="email" class="regular-text" value="<?php echo esc_attr( (string) $settings['admin_notification_email'] ); ?>" />
								<p class="description"><?php echo esc_html__( 'Riceve una email ad ogni nuova iscrizione con dettaglio form e totali evento.', 'eva-event-signup' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="brevo_api_key"><?php echo esc_html__( 'Chiave API Brevo', 'eva-event-signup' ); ?></label></th>
							<td><input id="brevo_api_key" name="brevo_api_key" type="password" class="regular-text" value="<?php echo esc_attr( eva_event_get_brevo_api_key() ); ?>" autocomplete="off" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="brevo_list_id"><?php echo esc_html__( 'ID lista Brevo', 'eva-event-signup' ); ?></label></th>
							<td><input id="brevo_list_id" name="brevo_list_id" type="number" min="0" class="small-text" value="<?php echo esc_attr( (string) absint( $settings['brevo_list_id'] ) ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="brevo_reminder_template_id"><?php echo esc_html__( 'Template ID promemoria Brevo', 'eva-event-signup' ); ?></label></th>
							<td>
								<input id="brevo_reminder_template_id" name="brevo_reminder_template_id" type="number" min="0" class="small-text" value="<?php echo esc_attr( (string) absint( $settings['brevo_reminder_template_id'] ) ); ?>" />
								<p class="description"><?php echo esc_html__( 'Usato per l\'invio massivo dei promemoria dalla tabella iscrizioni.', 'eva-event-signup' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php echo esc_html__( 'Doppio opt-in Brevo', 'eva-event-signup' ); ?></th>
							<td><label><input type="checkbox" name="brevo_double_optin" value="1" <?php checked( ! empty( $settings['brevo_double_optin'] ) ); ?> /> <?php echo esc_html__( 'Abilita modalita doppio opt-in (limitata dal supporto endpoint).', 'eva-event-signup' ); ?></label></td>
						</tr>
					</table>
					<p>
						<button class="button button-primary" type="submit" name="eva_event_settings_submit" value="1"><?php echo esc_html__( 'Salva impostazioni', 'eva-event-signup' ); ?></button>
					</p>
				</form>
			<?php endif; ?>

			<hr />

			<h2><?php echo esc_html__( 'Iscrizioni', 'eva-event-signup' ); ?></h2>
			<p>
				<a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary"><?php echo esc_html__( 'Esporta CSV', 'eva-event-signup' ); ?></a>
			</p>

			<form method="get">
				<input type="hidden" name="page" value="eva-event-signup" />
				<?php $list_table->search_box( __( 'Cerca email', 'eva-event-signup' ), 'eva-event-signup' ); ?>
				<?php $list_table->display(); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="eva-event-reminder-form" style="margin-top:12px;">
				<input type="hidden" name="action" value="eva_event_send_reminder" />
				<?php wp_nonce_field( 'eva_event_send_reminder', 'eva_event_send_reminder_nonce' ); ?>
				<div id="eva-event-reminder-selected"></div>
				<button type="button" class="button" id="eva-event-select-all"><?php echo esc_html__( 'Seleziona tutti', 'eva-event-signup' ); ?></button>
				<button type="button" class="button" id="eva-event-unselect-all"><?php echo esc_html__( 'Deseleziona tutti', 'eva-event-signup' ); ?></button>
				<button class="button button-primary" type="submit"><?php echo esc_html__( 'Invia promemoria', 'eva-event-signup' ); ?></button>
			</form>

			<script>
			(function () {
				var reminderForm = document.getElementById('eva-event-reminder-form');
				if (!reminderForm) {
					return;
				}

				var selectedContainer = document.getElementById('eva-event-reminder-selected');
				var selectAllButton = document.getElementById('eva-event-select-all');
				var unselectAllButton = document.getElementById('eva-event-unselect-all');
				var getRowCheckboxes = function () {
					return Array.prototype.slice.call(document.querySelectorAll('input[name="signup_ids[]"]'));
				};

				if (selectAllButton) {
					selectAllButton.addEventListener('click', function () {
						getRowCheckboxes().forEach(function (node) {
							node.checked = true;
						});
					});
				}

				if (unselectAllButton) {
					unselectAllButton.addEventListener('click', function () {
						getRowCheckboxes().forEach(function (node) {
							node.checked = false;
						});
					});
				}

				reminderForm.addEventListener('submit', function (event) {
					var selected = getRowCheckboxes().filter(function (node) {
						return node.checked;
					});

					if (!selected.length) {
						event.preventDefault();
						window.alert('<?php echo esc_js( __( 'Seleziona almeno un\'iscrizione per inviare il promemoria.', 'eva-event-signup' ) ); ?>');
						return;
					}

					if (!window.confirm('<?php echo esc_js( __( 'Inviare il promemoria Brevo alle iscrizioni selezionate?', 'eva-event-signup' ) ); ?>')) {
						event.preventDefault();
						return;
					}

					selectedContainer.innerHTML = '';
					selected.forEach(function (node) {
						var input = document.createElement('input');
						input.type = 'hidden';
						input.name = 'signup_ids[]';
						input.value = node.value;
						selectedContainer.appendChild(input);
					});
				});
			})();
			</script>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Eliminare tutte le iscrizioni? Questa azione non puo essere annullata.', 'eva-event-signup' ) ); ?>');" style="margin-top:16px;">
				<input type="hidden" name="action" value="eva_event_delete_all" />
				<?php wp_nonce_field( 'eva_event_delete_all', 'eva_event_delete_all_nonce' ); ?>
				<button class="button button-link-delete" type="submit"><?php echo esc_html__( 'Elimina tutte le iscrizioni', 'eva-event-signup' ); ?></button>
			</form>
		</div>
		<?php
	}

	public function handle_export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Non autorizzato.', 'eva-event-signup' ) );
		}

		check_admin_referer( 'eva_event_export_csv' );

		$rows = $this->db->get_all_signups();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=eva-event-signups-' . gmdate( 'Ymd-His' ) . '.csv' );

		$output = fopen( 'php://output', 'w' );

		fputcsv( $output, array( 'id', 'created_at', 'email', 'participants', 'newsletter_optin', 'brevo_status', 'brevo_message', 'user_ip', 'user_agent' ) );

		foreach ( $rows as $row ) {
			fputcsv(
				$output,
				array(
					$row['id'],
					$row['created_at'],
					$row['email'],
					$row['participants'],
					$row['newsletter_optin'],
					$row['brevo_status'],
					$row['brevo_message'],
					$row['user_ip'],
					$row['user_agent'],
				)
			);
		}

		fclose( $output );
		exit;
	}

	public function handle_delete_all() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Non autorizzato.', 'eva-event-signup' ) );
		}

		check_admin_referer( 'eva_event_delete_all', 'eva_event_delete_all_nonce' );
		$this->db->delete_all();

		$redirect = add_query_arg(
			array(
				'page'    => 'eva-event-signup',
				'deleted' => 1,
			),
			admin_url( 'tools.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	public function handle_delete_single() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Non autorizzato.', 'eva-event-signup' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $id < 1 ) {
			wp_die( esc_html__( 'ID iscrizione non valido.', 'eva-event-signup' ) );
		}

		check_admin_referer( 'eva_event_delete_single_' . $id );
		$this->db->delete_signup( $id );

		$redirect = add_query_arg(
			array(
				'page'           => 'eva-event-signup',
				'deleted_single' => 1,
			),
			admin_url( 'tools.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	public function handle_send_reminder() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Non autorizzato.', 'eva-event-signup' ) );
		}

		check_admin_referer( 'eva_event_send_reminder', 'eva_event_send_reminder_nonce' );

		$settings    = eva_event_get_settings();
		$template_id = absint( $settings['brevo_reminder_template_id'] );

		$signup_ids = isset( $_POST['signup_ids'] ) ? (array) wp_unslash( $_POST['signup_ids'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$signup_ids = array_map( 'absint', $signup_ids );
		$signup_ids = array_values( array_filter( array_unique( $signup_ids ) ) );

		if ( $template_id < 1 ) {
			$redirect = add_query_arg(
				array(
					'page'                     => 'eva-event-signup',
					'reminder_template_missing' => 1,
				),
				admin_url( 'tools.php' )
			);

			wp_safe_redirect( $redirect );
			exit;
		}

		$sent_count    = 0;
		$failed_count  = 0;
		$skipped_count = 0;

		if ( $template_id > 0 && ! empty( $signup_ids ) ) {
			$rows = $this->db->get_signups_by_ids( $signup_ids );

			$emails = array();
			foreach ( $rows as $row ) {
				$email = eva_event_normalize_email( (string) $row['email'] );
				if ( empty( $email ) || ! is_email( $email ) ) {
					++$skipped_count;
					continue;
				}

				$emails[ $email ] = true;
			}

			foreach ( array_keys( $emails ) as $email ) {
				$result = $this->brevo->send_template_email(
					$email,
					$template_id,
					array(
						'email'       => $email,
						'event_title' => (string) $settings['event_title'],
					)
				);

				if ( ! empty( $result['ok'] ) ) {
					++$sent_count;
				} else {
					++$failed_count;
				}
			}
		}

		$redirect = add_query_arg(
			array(
				'page'             => 'eva-event-signup',
				'reminder_sent'    => $sent_count,
				'reminder_failed'  => $failed_count,
				'reminder_skipped' => $skipped_count,
			),
			admin_url( 'tools.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}
}

class EVA_Event_Signups_List_Table extends WP_List_Table {
	private $db;

	public function __construct( EVA_Event_DB $db ) {
		$this->db = $db;

		parent::__construct(
			array(
				'singular' => 'eva_event_signup',
				'plural'   => 'eva_event_signups',
				'ajax'     => false,
			)
		);
	}

	public function get_columns() {
		return array(
			'cb'               => '<input type="checkbox" />',
			'id'               => __( 'ID', 'eva-event-signup' ),
			'created_at'       => __( 'Data', 'eva-event-signup' ),
			'email'            => __( 'Email', 'eva-event-signup' ),
			'participants'     => __( 'Partecipanti', 'eva-event-signup' ),
			'newsletter_optin' => __( 'Newsletter', 'eva-event-signup' ),
			'brevo_status'     => __( 'Stato Brevo', 'eva-event-signup' ),
			'user_ip'          => __( 'IP', 'eva-event-signup' ),
		);
	}

	protected function get_sortable_columns() {
		return array(
			'id'           => array( 'id', true ),
			'created_at'   => array( 'created_at', true ),
			'email'        => array( 'email', false ),
			'participants' => array( 'participants', false ),
		);
	}

	public function no_items() {
		echo esc_html__( 'Nessuna iscrizione trovata.', 'eva-event-signup' );
	}

	public function prepare_items() {
		$per_page = 20;
		$page     = $this->get_pagenum();

		$orderby = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : 'created_at'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order   = isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'DESC'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$filters = array(
			'email'            => isset( $_GET['s'] ) ? sanitize_email( wp_unslash( $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'newsletter_optin' => isset( $_GET['newsletter_optin'] ) ? sanitize_text_field( wp_unslash( $_GET['newsletter_optin'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'date_from'        => isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'date_to'          => isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);

		$this->items = $this->db->get_signups(
			array(
				'page'     => $page,
				'per_page' => $per_page,
				'orderby'  => $orderby,
				'order'    => $order,
				'filters'  => $filters,
			)
		);

		$total_items = $this->db->count_signups( $filters );

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total_items / $per_page ),
			)
		);
	}

	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		$newsletter = isset( $_GET['newsletter_optin'] ) ? sanitize_text_field( wp_unslash( $_GET['newsletter_optin'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$date_from  = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$date_to    = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="alignleft actions">
			<select name="newsletter_optin">
				<option value=""><?php echo esc_html__( 'Tutti gli stati newsletter', 'eva-event-signup' ); ?></option>
				<option value="1" <?php selected( '1', $newsletter ); ?>><?php echo esc_html__( 'Consenso dato', 'eva-event-signup' ); ?></option>
				<option value="0" <?php selected( '0', $newsletter ); ?>><?php echo esc_html__( 'Consenso non dato', 'eva-event-signup' ); ?></option>
			</select>
			<input type="date" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" />
			<input type="date" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" />
			<?php submit_button( __( 'Filtra', 'eva-event-signup' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'id':
			case 'participants':
				return (string) absint( $item[ $column_name ] );
			case 'created_at':
			case 'email':
			case 'brevo_status':
			case 'user_ip':
				return esc_html( (string) $item[ $column_name ] );
			case 'newsletter_optin':
				return ! empty( $item['newsletter_optin'] ) ? esc_html__( 'Si', 'eva-event-signup' ) : esc_html__( 'No', 'eva-event-signup' );
			default:
				return '';
		}
	}

	public function column_email( $item ) {
		$id         = absint( $item['id'] );
		$delete_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=eva_event_delete_single&id=' . $id ),
			'eva_event_delete_single_' . $id
		);

		$actions = array(
			'delete' => sprintf(
				'<a href="%1$s" onclick="return confirm(\'%2$s\');">%3$s</a>',
				esc_url( $delete_url ),
				esc_js( __( 'Eliminare questa iscrizione?', 'eva-event-signup' ) ),
				esc_html__( 'Elimina', 'eva-event-signup' )
			),
		);

		return esc_html( (string) $item['email'] ) . $this->row_actions( $actions );
	}

	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="signup_ids[]" value="%d" />',
			absint( $item['id'] )
		);
	}
}
