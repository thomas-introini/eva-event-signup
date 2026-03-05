<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EVA_Event_DB {
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'eva_event_signups';
	}

	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			email varchar(190) NOT NULL,
			participants int(11) unsigned NOT NULL,
			newsletter_optin tinyint(1) NOT NULL DEFAULT 0,
			brevo_status varchar(50) NULL,
			brevo_message text NULL,
			user_ip varchar(45) NULL,
			user_agent text NULL,
			PRIMARY KEY  (id),
			KEY idx_created_at (created_at),
			KEY idx_email (email)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	public function insert_signup( array $data ) {
		global $wpdb;

		$defaults = array(
			'email'            => '',
			'participants'     => 1,
			'newsletter_optin' => 0,
			'brevo_status'     => 'skipped',
			'brevo_message'    => '',
			'user_ip'          => '',
			'user_agent'       => '',
		);

		$payload = wp_parse_args( $data, $defaults );

		$inserted = $wpdb->insert(
			self::table_name(),
			array(
				'email'            => $payload['email'],
				'participants'     => absint( $payload['participants'] ),
				'newsletter_optin' => ! empty( $payload['newsletter_optin'] ) ? 1 : 0,
				'brevo_status'     => sanitize_text_field( $payload['brevo_status'] ),
				'brevo_message'    => sanitize_textarea_field( $payload['brevo_message'] ),
				'user_ip'          => sanitize_text_field( $payload['user_ip'] ),
				'user_agent'       => sanitize_textarea_field( $payload['user_agent'] ),
			),
			array( '%s', '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'db_insert_failed', __( 'Impossibile salvare l\'iscrizione in questo momento. Riprova.', 'eva-event-signup' ) );
		}

		return (int) $wpdb->insert_id;
	}

	public function update_brevo_status( $id, $status, $message = '' ) {
		global $wpdb;

		$wpdb->update(
			self::table_name(),
			array(
				'brevo_status'  => sanitize_text_field( $status ),
				'brevo_message' => sanitize_textarea_field( $message ),
			),
			array( 'id' => absint( $id ) ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	public function get_totals() {
		global $wpdb;

		$sql = 'SELECT COUNT(*) AS signup_count, COALESCE(SUM(participants), 0) AS participants_sum FROM ' . self::table_name();
		$row = $wpdb->get_row( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'signup_count'     => isset( $row['signup_count'] ) ? (int) $row['signup_count'] : 0,
			'participants_sum' => isset( $row['participants_sum'] ) ? (int) $row['participants_sum'] : 0,
		);
	}

	public function count_signups( array $filters = array() ) {
		global $wpdb;

		$where = $this->build_where( $filters );
		$sql   = 'SELECT COUNT(*) FROM ' . self::table_name() . ' ' . $where['sql'];

		if ( empty( $where['params'] ) ) {
			return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $where['params'] ) );
	}

	public function get_signups( array $args = array() ) {
		global $wpdb;

		$defaults = array(
			'page'     => 1,
			'per_page' => 20,
			'orderby'  => 'created_at',
			'order'    => 'DESC',
			'filters'  => array(),
		);

		$args = wp_parse_args( $args, $defaults );

		$allowed_orderby = array( 'id', 'created_at', 'email', 'participants', 'newsletter_optin', 'brevo_status' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'created_at';
		$order           = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$page     = max( 1, absint( $args['page'] ) );
		$per_page = max( 1, min( 200, absint( $args['per_page'] ) ) );
		$offset   = ( $page - 1 ) * $per_page;

		$where = $this->build_where( $args['filters'] );

		$sql = 'SELECT * FROM ' . self::table_name() . ' ' . $where['sql'] . " ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";

		$params   = $where['params'];
		$params[] = $per_page;
		$params[] = $offset;

		return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
	}

	public function get_all_signups( array $filters = array() ) {
		global $wpdb;

		$where = $this->build_where( $filters );
		$sql   = 'SELECT * FROM ' . self::table_name() . ' ' . $where['sql'] . ' ORDER BY created_at DESC';

		if ( empty( $where['params'] ) ) {
			return $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return $wpdb->get_results( $wpdb->prepare( $sql, $where['params'] ), ARRAY_A );
	}

	public function get_signups_by_ids( array $ids ) {
		global $wpdb;

		$ids = array_map( 'absint', $ids );
		$ids = array_values( array_filter( array_unique( $ids ) ) );

		if ( empty( $ids ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$sql          = 'SELECT * FROM ' . self::table_name() . " WHERE id IN ({$placeholders}) ORDER BY created_at DESC";

		return $wpdb->get_results( $wpdb->prepare( $sql, $ids ), ARRAY_A );
	}

	public function delete_all() {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . self::table_name() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function delete_signup( $id ) {
		global $wpdb;

		$id = absint( $id );
		if ( $id < 1 ) {
			return false;
		}

		$deleted = $wpdb->delete(
			self::table_name(),
			array( 'id' => $id ),
			array( '%d' )
		);

		return false !== $deleted;
	}

	private function build_where( array $filters ) {
		global $wpdb;

		$clauses = array();
		$params  = array();

		if ( ! empty( $filters['email'] ) ) {
			$clauses[] = 'email LIKE %s';
			$params[]  = '%' . $wpdb->esc_like( eva_event_normalize_email( $filters['email'] ) ) . '%';
		}

		if ( isset( $filters['newsletter_optin'] ) && '' !== (string) $filters['newsletter_optin'] ) {
			$clauses[] = 'newsletter_optin = %d';
			$params[]  = absint( $filters['newsletter_optin'] ) ? 1 : 0;
		}

		if ( ! empty( $filters['date_from'] ) ) {
			$clauses[] = 'DATE(created_at) >= %s';
			$params[]  = sanitize_text_field( $filters['date_from'] );
		}

		if ( ! empty( $filters['date_to'] ) ) {
			$clauses[] = 'DATE(created_at) <= %s';
			$params[]  = sanitize_text_field( $filters['date_to'] );
		}

		$sql = '';
		if ( ! empty( $clauses ) ) {
			$sql = 'WHERE ' . implode( ' AND ', $clauses );
		}

		return array(
			'sql'    => $sql,
			'params' => $params,
		);
	}
}
