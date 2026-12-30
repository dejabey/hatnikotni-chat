<?php
/**
 * Contact storage, validation and CRUD.
 *
 * @package Hatnikotni_Chat
 */

defined( 'ABSPATH' ) || exit;

final class HATNCH_Contacts {

	public static function table_name(): string {
		global $wpdb;

		return $wpdb->prefix . 'hatnch_contacts';
	}

	public static function install_schema(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(100) NOT NULL,
			phone varchar(20) NOT NULL,
			role varchar(100) NOT NULL DEFAULT '',
			description varchar(255) NOT NULL DEFAULT '',
			status tinyint(1) unsigned NOT NULL DEFAULT 1,
			weight smallint(5) unsigned NOT NULL DEFAULT 1,
			sort_order int(10) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY sort_order (sort_order)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	public static function normalize_phone( string $phone ): string {
		return preg_replace( '/\D+/', '', $phone ) ?? '';
	}

	/**
	 * Convert a typed phone number to the digits WhatsApp expects.
	 *
	 * Accepts common formatting: +, spaces, hyphens, dots, parentheses, a 00
	 * prefix and the optional trunk zero in numbers such as +44 (0)20.
	 *
	 * @param string $phone Number as typed.
	 * @return string|WP_Error Digits with country code, or the reason it was rejected.
	 */
	public static function parse_phone( string $phone ): string|WP_Error {
		// Numbers copied from phones and web pages often carry invisible characters.
		$phone = trim( preg_replace( '/[\p{Z}\p{Cf}]+/u', ' ', $phone ) ?? '' );

		if ( preg_match( '/^\+?[0-9 ().\-]+$/', $phone ) ) {
			$digits = self::normalize_phone( str_replace( '(0)', '', $phone ) );
			$digits = str_starts_with( $digits, '00' ) ? substr( $digits, 2 ) : $digits;

			if ( str_starts_with( $digits, '0' ) ) {
				return new WP_Error( 'phone_country_code', __( 'Start the number with its country code. For example, a Malaysian number 012-345 6789 becomes 60123456789.', 'hatnikotni-chat' ) );
			}

			if ( preg_match( '/^[0-9]{8,15}$/', $digits ) ) {
				return $digits;
			}
		}

		return new WP_Error( 'invalid_phone', __( 'Enter a valid WhatsApp number with its country code: 8 to 15 digits. Spaces, hyphens and + are allowed.', 'hatnikotni-chat' ) );
	}

	public static function get( int $id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional operation on plugin-owned custom tables; queries are prepared or use wpdb CRUD APIs.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d LIMIT 1',
				self::table_name(),
				$id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	public static function get_active(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional operation on plugin-owned custom tables; queries are prepared or use wpdb CRUD APIs.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE status = 1 ORDER BY sort_order ASC, id ASC',
				self::table_name()
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	public static function get_all(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional operation on plugin-owned custom tables; queries are prepared or use wpdb CRUD APIs.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i ORDER BY sort_order ASC, id ASC',
				self::table_name()
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	public static function save( array $data, int $id = 0 ): int|WP_Error {
		global $wpdb;

		$name        = sanitize_text_field( $data['name'] ?? '' );
		$phone       = self::parse_phone( (string) ( $data['phone'] ?? '' ) );
		$role        = sanitize_text_field( $data['role'] ?? '' );
		$description = sanitize_text_field( $data['description'] ?? '' );
		$status      = ! empty( $data['status'] ) ? 1 : 0;
		$weight      = min( 65535, max( 1, absint( $data['weight'] ?? 1 ) ) );
		$sort_order  = min( 4294967295, absint( $data['sort_order'] ?? 0 ) );

		if ( '' === $name ) {
			return new WP_Error( 'missing_name', __( 'Contact name is required.', 'hatnikotni-chat' ) );
		}

		if ( ! is_string( $phone ) ) {
			return $phone;
		}

		if ( self::text_length( $name ) > 100 ) {
			return new WP_Error( 'name_too_long', __( 'Contact name must be 100 characters or fewer.', 'hatnikotni-chat' ) );
		}

		if ( self::text_length( $role ) > 100 ) {
			return new WP_Error( 'role_too_long', __( 'Contact role must be 100 characters or fewer.', 'hatnikotni-chat' ) );
		}

		if ( self::text_length( $description ) > 255 ) {
			return new WP_Error( 'description_too_long', __( 'Contact description must be 255 characters or fewer.', 'hatnikotni-chat' ) );
		}

		$now   = current_time( 'mysql' );
		$table = self::table_name();

		if ( $id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional operation on plugin-owned custom tables; queries are prepared or use wpdb CRUD APIs.
			$updated = $wpdb->update(
				$table,
				array(
					'name'        => $name,
					'phone'       => $phone,
					'role'        => $role,
					'description' => $description,
					'status'      => $status,
					'weight'      => $weight,
					'sort_order'  => $sort_order,
					'updated_at'  => $now,
				),
				array( 'id' => $id ),
				array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s' ),
				array( '%d' )
			);

			if ( false === $updated ) {
				return new WP_Error( 'db_update_failed', __( 'The contact could not be updated.', 'hatnikotni-chat' ) );
			}

			// A zero-row update is valid for an unchanged record, but not when the
			// contact was deleted between the form check and this write.
			if ( 0 === $updated && null === self::get( $id ) ) {
				return new WP_Error( 'contact_not_found', __( 'The contact no longer exists.', 'hatnikotni-chat' ) );
			}

			return $id;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional operation on plugin-owned custom tables; queries are prepared or use wpdb CRUD APIs.
		$inserted = $wpdb->insert(
			$table,
			array(
				'name'        => $name,
				'phone'       => $phone,
				'role'        => $role,
				'description' => $description,
				'status'      => $status,
				'weight'      => $weight,
				'sort_order'  => $sort_order,
				'created_at'  => $now,
				'updated_at'  => $now,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'db_insert_failed', __( 'The contact could not be created.', 'hatnikotni-chat' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Count Unicode characters without requiring the mbstring extension.
	 *
	 * @param string $value Sanitized text.
	 * @return int Character count, or byte length if the value is not valid UTF-8.
	 */
	private static function text_length( string $value ): int {
		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $value, 'UTF-8' );
		}

		$count = preg_match_all( '/./us', $value, $matches );

		return false === $count ? strlen( $value ) : $count;
	}

	/**
	 * Delete a contact while retaining analytics events without contact attribution.
	 *
	 * Both plugin tables must support transactions. If that cannot be established,
	 * deletion is refused rather than risking partial analytics changes.
	 *
	 * @param int $id Contact ID.
	 * @return bool True on successful deletion; false otherwise.
	 */
	public static function delete_preserving_analytics( int $id ): bool {
		global $wpdb;

		if ( $id < 1 ) {
			return false;
		}

		$contacts_table  = self::table_name();
		$analytics_table = HATNCH_Analytics::table_name();

		// Confirm both plugin-owned tables support rollback before changing data.
		foreach ( array( $contacts_table, $analytics_table ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect storage engine for plugin-owned table.
			$status = $wpdb->get_row(
				$wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $table ),
				ARRAY_A
			);

			if ( ! is_array( $status ) || empty( $status['Engine'] ) || 'innodb' !== strtolower( (string) $status['Engine'] ) ) {
				return false;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control has no cacheable result.
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return false;
		}

		// Lock the selected contact row to prevent concurrent modifications.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared plugin-table locking read.
		$contact_id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE id = %d FOR UPDATE',
				$contacts_table,
				$id
			)
		);

		if ( null === $contact_id || (int) $contact_id !== $id || '' !== (string) $wpdb->last_error ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control has no cacheable result.
			$wpdb->query( 'ROLLBACK' );
			return false;
		}

		// Keep historical events while removing their association to this contact.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared plugin-table update.
		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET contact_reference = COALESCE(contact_reference, contact_id), contact_id = NULL WHERE contact_id = %d',
				$analytics_table,
				$id
			)
		);

		if ( false === $updated ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control has no cacheable result.
			$wpdb->query( 'ROLLBACK' );
			return false;
		}

		// Delete exactly the locked contact record.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared plugin-table delete.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE id = %d',
				$contacts_table,
				$id
			)
		);

		if ( 1 !== (int) $deleted ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control has no cacheable result.
			$wpdb->query( 'ROLLBACK' );
			return false;
		}

		// A failed COMMIT is treated as an unknown outcome; attempt rollback and
		// return failure so the caller does not claim the deletion succeeded.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control has no cacheable result.
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Best-effort transaction cleanup.
			$wpdb->query( 'ROLLBACK' );
			return false;
		}

		return true;
	}

	public static function set_status( int $id, bool $active ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional operation on plugin-owned custom tables; queries are prepared or use wpdb CRUD APIs.
		$result = $wpdb->update(
			self::table_name(),
			array(
				'status'     => $active ? 1 : 0,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);

		if ( false === $result ) {
			return false;
		}

		// A zero-row update can mean an unchanged value or a missing contact.
		// Verify existence so callers never report a missing contact as updated.
		return 0 !== $result || null !== self::get( $id );
	}
}
