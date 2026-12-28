<?php
/**
 * Transaction persistence.
 *
 * @package Ifthenpay\Amelia\Repository
 */

declare(strict_types=1);

namespace Ifthenpay\Amelia\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * One row per ifthenpay payment attempt, pending ones included. The webhook
 * only knows our token, so this is how it finds its way back to the Amelia
 * booking, and it is also what the entries screen lists.
 */
class TransactionRepository {

	public const STATUS_PENDING   = 'PENDING';
	public const STATUS_PAID      = 'PAID';
	public const STATUS_CANCELLED = 'CANCELLED';
	public const STATUS_FAILED    = 'FAILED';

	public const KIND_REALTIME = 'realtime';
	public const KIND_DEFERRED = 'deferred';

	public const METHOD_MB      = 'MB';
	public const METHOD_MBWAY   = 'MBWAY';
	public const METHOD_PBL     = 'PBL';
	public const METHOD_PAYSHOP = 'PAYSHOP';

	/**
	 * Bumped whenever `install_table()`'s SQL changes shape, so `maybe_upgrade()`
	 * re-runs `dbDelta()` on installs that are already active.
	 */
	private const DB_VERSION = '1';

	/**
	 * Columns `update()` is allowed to touch.
	 */
	private const UPDATABLE = array(
		'amelia_booking_id',
		'amelia_appointment_id',
		'amelia_payment_id',
		'method',
		'status',
		'reason',
		'amount',
		'request_id',
		'transaction_id',
		'reference',
		'entity',
		'expires_at',
		'pin_code',
		'pay_url',
		'checkout_snapshot',
		'method_data',
		'resolved_at',
		'settled_at',
		'settled_by',
	);

	/**
	 * Builds the fully-qualified table name.
	 *
	 * @return string
	 */
	public function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'ifthenpay_am_transactions';
	}

	/**
	 * Creates the table. Safe to call repeatedly, `dbDelta()` only adds what is missing.
	 *
	 * @return void
	 */
	public function install_table(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$table           = $this->table();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			token VARCHAR(64) NOT NULL,
			amelia_booking_id BIGINT UNSIGNED NULL DEFAULT NULL,
			amelia_appointment_id BIGINT UNSIGNED NULL DEFAULT NULL,
			amelia_payment_id BIGINT UNSIGNED NULL DEFAULT NULL,
			customer_name VARCHAR(190) NOT NULL DEFAULT '',
			customer_email VARCHAR(190) NOT NULL DEFAULT '',
			customer_phone VARCHAR(40) NOT NULL DEFAULT '',
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			ip VARCHAR(45) NOT NULL DEFAULT '',
			slot_start DATETIME NULL DEFAULT NULL,
			kind VARCHAR(10) NOT NULL DEFAULT 'realtime',
			method VARCHAR(12) NOT NULL DEFAULT '',
			status VARCHAR(12) NOT NULL DEFAULT 'PENDING',
			reason VARCHAR(32) NOT NULL DEFAULT '',
			amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			gateway_key VARCHAR(64) NOT NULL DEFAULT '',
			request_id VARCHAR(64) NULL DEFAULT NULL,
			transaction_id VARCHAR(64) NULL DEFAULT NULL,
			reference VARCHAR(64) NOT NULL DEFAULT '',
			entity VARCHAR(16) NOT NULL DEFAULT '',
			expires_at DATETIME NULL DEFAULT NULL,
			pin_code VARCHAR(40) NOT NULL DEFAULT '',
			pay_url VARCHAR(500) NOT NULL DEFAULT '',
			checkout_snapshot LONGTEXT NULL,
			method_data LONGTEXT NULL,
			resolved_at DATETIME NULL DEFAULT NULL,
			settled_at DATETIME NULL DEFAULT NULL,
			settled_by VARCHAR(16) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:01',
			updated_at DATETIME NOT NULL DEFAULT '1970-01-01 00:00:01',
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			UNIQUE KEY request_id (request_id),
			KEY status_expires (status,expires_at),
			KEY amelia_booking_id (amelia_booking_id),
			KEY customer_email (customer_email),
			KEY ip (ip)
		) {$charset_collate};";

		dbDelta( $sql );

		update_option( 'iftp_am_db_version', self::DB_VERSION, false );
	}

	/**
	 * Re-runs `install_table()` when the stored schema version is behind.
	 *
	 * @return void
	 */
	public function maybe_upgrade(): void {
		if ( self::DB_VERSION === get_option( 'iftp_am_db_version', '' ) ) {
			return;
		}

		$this->install_table();
	}

	/**
	 * Inserts a new row.
	 *
	 * @param array<string, mixed> $data Column values; `token` is required.
	 *
	 * @return int The new row id, or 0 when the insert failed (e.g. a duplicate token).
	 */
	public function insert( array $data ): int {
		global $wpdb;

		if ( empty( $data['token'] ) ) {
			return 0;
		}

		$now = current_time( 'mysql', true );
		$row = array_merge(
			array(
				'status'     => self::STATUS_PENDING,
				'kind'       => self::KIND_REALTIME,
				'created_at' => $now,
				'updated_at' => $now,
			),
			$data
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- no caching layer applies to this plugin-owned table.
		$result = $wpdb->insert( $this->table(), $row );

		return false === $result ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Updates the allowed columns of one row.
	 *
	 * @param int                  $id   Row id.
	 * @param array<string, mixed> $data Column values.
	 *
	 * @return bool
	 */
	public function update( int $id, array $data ): bool {
		global $wpdb;

		$data = array_intersect_key( $data, array_flip( self::UPDATABLE ) );
		if ( array() === $data ) {
			return false;
		}

		$data['updated_at'] = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin-owned table, rows change under the webhook so caching would be wrong.
		return false !== $wpdb->update( $this->table(), $data, array( 'id' => $id ) );
	}

	/**
	 * Finds one row by id.
	 *
	 * @param int $id Row id.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		return $this->find_by( 'id', $id, '%d' );
	}

	/**
	 * Finds one row by our token, the id the webhook gets back.
	 *
	 * @param string $token Token.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find_by_token( string $token ): ?array {
		return $this->find_by( 'token', $token, '%s' );
	}

	/**
	 * Finds one row by ifthenpay's request id.
	 *
	 * @param string $request_id Request id.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find_by_request_id( string $request_id ): ?array {
		return $this->find_by( 'request_id', $request_id, '%s' );
	}

	/**
	 * Finds the newest row for an Amelia booking.
	 *
	 * @param int $booking_id Amelia customer booking id.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find_by_booking( int $booking_id ): ?array {
		return $this->find_by( 'amelia_booking_id', $booking_id, '%d', 'id DESC' );
	}

	/**
	 * Pending rows whose hold has run out, oldest first. The sweep re-reads each
	 * one under a lock before it releases anything.
	 *
	 * @param int $limit Max rows per run.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function find_expired_pending( int $limit = 50 ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- plugin-owned table, never cached; the table name is ours.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . $this->table() . ' WHERE status = %s AND expires_at IS NOT NULL AND expires_at < %s ORDER BY expires_at ASC LIMIT %d',
				self::STATUS_PENDING,
				current_time( 'mysql', true ),
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Every row still waiting for money, oldest first.
	 *
	 * @param int $limit Max rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function find_pending( int $limit = 200 ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- plugin-owned table, never cached; the table name is ours.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . $this->table() . ' WHERE status = %s ORDER BY id ASC LIMIT %d',
				self::STATUS_PENDING,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Counts unpaid holds opened since a point in time, for the per-customer cap.
	 * A row counts when it matches the email, the IP or the logged-in user.
	 *
	 * @param string $email   Customer email, empty to skip.
	 * @param string $ip      Client IP, empty to skip.
	 * @param int    $user_id WP user id, 0 to skip.
	 * @param string $since   UTC `Y-m-d H:i:s` lower bound for `created_at`.
	 *
	 * @return int
	 */
	public function count_open_holds( string $email, string $ip, int $user_id, string $since ): int {
		global $wpdb;

		$match = array();
		$args  = array( self::STATUS_PENDING, $since, current_time( 'mysql', true ) );

		if ( '' !== $email ) {
			$match[] = 'customer_email = %s';
			$args[]  = $email;
		}
		if ( '' !== $ip ) {
			$match[] = 'ip = %s';
			$args[]  = $ip;
		}
		if ( $user_id > 0 ) {
			$match[] = 'user_id = %d';
			$args[]  = $user_id;
		}
		if ( array() === $match ) {
			return 0;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- plugin-owned table, never cached; the WHERE pieces are fixed strings built above and the args match their placeholders.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . $this->table() . ' WHERE status = %s AND created_at >= %s AND (expires_at IS NULL OR expires_at > %s) AND (' . implode( ' OR ', $match ) . ')',
				$args
			)
		);
		// phpcs:enable

		return (int) $count;
	}

	/**
	 * Loads one row by a single column.
	 *
	 * @param string     $column   Column name, one of ours.
	 * @param int|string $value    Value to match.
	 * @param string     $format   `%d` or `%s`.
	 * @param string     $order_by Optional ORDER BY, one of ours.
	 *
	 * @return array<string, mixed>|null
	 */
	private function find_by( string $column, $value, string $format, string $order_by = '' ): ?array {
		global $wpdb;

		$sql = 'SELECT * FROM ' . $this->table() . ' WHERE ' . $column . ' = ' . $format;
		if ( '' !== $order_by ) {
			$sql .= ' ORDER BY ' . $order_by;
		}
		$sql .= ' LIMIT 1';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- plugin-owned table, never cached; column and ORDER BY are fixed strings from our own callers.
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $value ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}
}
