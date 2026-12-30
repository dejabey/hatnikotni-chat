<?php
/**
 * Analytics admin interface.
 *
 * @package Hatnikotni_Chat
 */

defined( 'ABSPATH' ) || exit;

final class HATNCH_Analytics_Admin {

	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
			add_action( 'admin_post_hatnch_export_analytics', array( __CLASS__, 'export_csv' ) );
			add_action( 'admin_post_hatnch_delete_analytics_range', array( __CLASS__, 'delete_range' ) );
			add_action( 'admin_post_hatnch_delete_analytics_all', array( __CLASS__, 'delete_all' ) );
		}
	}

	public static function register_menu(): void {
		add_submenu_page(
			'hatnch',
			__( 'Analytics', 'hatnikotni-chat' ),
			__( 'Analytics', 'hatnikotni-chat' ),
			'manage_options',
			'hatnch-analytics',
			array( __CLASS__, 'render' )
		);
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'hatnikotni-chat' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only analytics filter, bounded to 1–180 days.
		$days    = isset( $_GET['days'] ) ? min( 180, max( 1, absint( $_GET['days'] ) ) ) : 30;
		$summary = HATNCH_Analytics::get_summary( $days );
		$periods = array( 7, 30, 90, 180 );
		$tagged  = array_sum( array_map( 'absint', array_column( $summary['by_campaign'], 'total' ) ) );

		HATNCH_Admin::open_workspace( 'analytics' );
		self::render_action_notice();
		?>
		<div class="hatnch-heading-row">
			<?php HATNCH_Admin::render_heading( __( 'Analytics', 'hatnikotni-chat' ), __( 'Clicks on the WhatsApp button from visitors who accepted analytics. A click does not prove that a message was sent.', 'hatnikotni-chat' ) ); ?>
			<?php if ( in_array( $days, $periods, true ) && $summary['total'] > 0 ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="hatnch_export_analytics">
					<input type="hidden" name="days" value="<?php echo esc_attr( (string) $days ); ?>">
					<?php wp_nonce_field( 'hatnch_export_analytics' ); ?>
					<?php submit_button( __( 'Export CSV', 'hatnikotni-chat' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<nav class="hatnch-segmented hatnch-periods" aria-label="<?php echo esc_attr__( 'Reporting period', 'hatnikotni-chat' ); ?>">
			<?php foreach ( $periods as $period ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=hatnch-analytics&days=' . $period ) ); ?>"<?php echo $days === $period ? ' aria-current="true"' : ''; ?>>
					<?php
					// Translators: %d is the number of days in the selected analytics period.
					echo esc_html( sprintf( _n( '%d day', '%d days', $period, 'hatnikotni-chat' ), $period ) );
					?>
				</a>
			<?php endforeach; ?>
		</nav>
		<div class="hatnch-stats">
			<div class="hatnch-panel hatnch-stat">
				<span><?php echo esc_html__( 'WhatsApp clicks', 'hatnikotni-chat' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $summary['total'] ) ); ?></strong>
				<?php // Translators: %d is the number of days in the selected analytics period. ?>
				<small><?php echo esc_html( sprintf( _n( 'Last %d day', 'Last %d days', $days, 'hatnikotni-chat' ), $days ) ); ?></small>
			</div>
			<div class="hatnch-panel hatnch-stat">
				<span><?php echo esc_html__( 'Clicks from campaigns', 'hatnikotni-chat' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $tagged ) ); ?></strong>
				<small><?php echo esc_html__( 'Visitors who arrived through a link with a UTM campaign.', 'hatnikotni-chat' ); ?></small>
			</div>
		</div>
		<div class="hatnch-breakdowns">
			<?php
			self::render_breakdown( __( 'By Contact', 'hatnikotni-chat' ), __( 'Contact', 'hatnikotni-chat' ), self::contact_rows( $summary['by_contact'] ), $summary['total'] );
			self::render_breakdown( __( 'By Device', 'hatnikotni-chat' ), __( 'Device', 'hatnikotni-chat' ), self::device_rows( $summary['by_device'] ), $summary['total'] );
			self::render_breakdown( __( 'By Campaign', 'hatnikotni-chat' ), __( 'Campaign', 'hatnikotni-chat' ), self::campaign_rows( $summary['by_campaign'] ), $summary['total'] );
			?>
		</div>
		<p class="hatnch-note"><?php echo esc_html__( 'Records stay in your WordPress database and are removed after 180 days.', 'hatnikotni-chat' ); ?></p>
		<details class="hatnch-panel hatnch-disclosure hatnch-disclosure--danger">
			<summary><?php echo esc_html__( 'Delete analytics data', 'hatnikotni-chat' ); ?></summary>
			<p class="description"><?php echo esc_html__( 'Deleted records cannot be restored. Contacts and settings are not affected.', 'hatnikotni-chat' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<h3><?php echo esc_html__( 'Delete a date range', 'hatnikotni-chat' ); ?></h3>
				<input type="hidden" name="action" value="hatnch_delete_analytics_range">
				<?php wp_nonce_field( 'hatnch_delete_analytics_range' ); ?>
				<div class="hatnch-field-row">
					<div class="hatnch-setting"><label for="hatnch-delete-start"><?php echo esc_html__( 'Start date', 'hatnikotni-chat' ); ?></label><input type="date" id="hatnch-delete-start" name="start_date" required></div>
					<div class="hatnch-setting"><label for="hatnch-delete-end"><?php echo esc_html__( 'End date', 'hatnikotni-chat' ); ?></label><input type="date" id="hatnch-delete-end" name="end_date" required></div>
				</div>
				<p><label><input type="checkbox" name="confirm_range" value="1" required> <?php echo esc_html__( 'I understand these analytics records will be permanently deleted.', 'hatnikotni-chat' ); ?></label></p>
				<?php submit_button( __( 'Delete records in date range', 'hatnikotni-chat' ), 'delete', 'submit', false, array( 'id' => 'hatnch-delete-range' ) ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<h3><?php echo esc_html__( 'Delete All Analytics', 'hatnikotni-chat' ); ?></h3>
				<input type="hidden" name="action" value="hatnch_delete_analytics_all">
				<?php wp_nonce_field( 'hatnch_delete_analytics_all' ); ?>
				<div class="hatnch-setting"><label for="hatnch-delete-all-confirm"><?php echo esc_html__( 'Type DELETE to confirm', 'hatnikotni-chat' ); ?></label><input type="text" id="hatnch-delete-all-confirm" name="confirm_text" autocomplete="off" required></div>
				<?php submit_button( __( 'Delete all analytics records', 'hatnikotni-chat' ), 'delete', 'submit', false, array( 'id' => 'hatnch-delete-all' ) ); ?>
			</form>
		</details>
		<?php
		HATNCH_Admin::close_workspace();
	}

	private static function render_action_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only an opaque outcome code after a POST/redirect/GET action.
		$notice  = isset( $_GET['hatnch_notice'] ) ? sanitize_key( wp_unslash( $_GET['hatnch_notice'] ) ) : '';
		$allowed = array(
			'exported'      => __( 'Analytics report exported.', 'hatnikotni-chat' ),
			'deleted_range' => __( 'Analytics records in the selected date range were deleted.', 'hatnikotni-chat' ),
			'deleted_all'   => __( 'All analytics records were deleted.', 'hatnikotni-chat' ),
			'error'         => __( 'The requested analytics action could not be completed. No success was reported.', 'hatnikotni-chat' ),
		);
		if ( isset( $allowed[ $notice ] ) ) {
			$class = 'error' === $notice ? 'notice-error' : 'notice-success';
			printf( '<div class="notice %1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $allowed[ $notice ] ) );
		}
	}

	private static function authorize_action(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'hatnikotni-chat' ), '', array( 'response' => 403 ) );
		}
	}

	public static function export_csv(): void {
		self::authorize_action();
		check_admin_referer( 'hatnch_export_analytics' );
		$days = isset( $_POST['days'] ) ? absint( $_POST['days'] ) : 30;
		if ( ! in_array( $days, array( 7, 30, 90, 180 ), true ) ) {
			wp_die( esc_html__( 'Invalid reporting period.', 'hatnikotni-chat' ), '', array( 'response' => 400 ) );
		}
		$rows = HATNCH_Analytics::get_export_rows( $days );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="hatnikotni-chat-analytics-' . gmdate( 'Y-m-d' ) . '.csv"' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- CSV is streamed directly to the HTTP response; WP_Filesystem is not applicable to php://output.
		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) {
			wp_die( esc_html__( 'Could not create the report export.', 'hatnikotni-chat' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write the UTF-8 BOM to the response stream, not a filesystem path.
		fwrite( $output, "\xEF\xBB\xBF" );
		fputcsv( $output, array( 'Section', 'Value', 'Clicks' ) );
		foreach ( $rows as $row ) {
			$value = (string) $row['value'];
			if ( preg_match( '/^[\s\x00-\x1F]*[=+@\-]/u', $value ) ) {
				$value = "'" . $value;
			}
			fputcsv( $output, array( $row['section'], $value, is_numeric( $row['clicks'] ) ? (int) $row['clicks'] : '' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the HTTP response stream opened above.
		fclose( $output );
		exit;
	}

	public static function delete_range(): void {
		self::authorize_action();
		check_admin_referer( 'hatnch_delete_analytics_range' );
		$confirmed = isset( $_POST['confirm_range'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['confirm_range'] ) );
		$start     = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$end       = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
		$range     = HATNCH_Analytics::validate_date_range( $start, $end );
		if ( ! $confirmed || is_wp_error( $range ) || is_wp_error( HATNCH_Analytics::count_events( $range ) ) ) {
			self::redirect_notice( 'error' );
		}
		$result = HATNCH_Analytics::delete_events( $range );
		self::redirect_notice( is_wp_error( $result ) ? 'error' : 'deleted_range' );
	}

	public static function delete_all(): void {
		self::authorize_action();
		check_admin_referer( 'hatnch_delete_analytics_all' );
		$confirmation = isset( $_POST['confirm_text'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm_text'] ) ) : '';
		if ( 'DELETE' !== $confirmation || is_wp_error( HATNCH_Analytics::count_events() ) ) {
			self::redirect_notice( 'error' );
		}
		$result = HATNCH_Analytics::delete_events();
		self::redirect_notice( is_wp_error( $result ) ? 'error' : 'deleted_all' );
	}

	private static function redirect_notice( string $notice ): void {
		$url = add_query_arg(
			array(
				'page'          => 'hatnch-analytics',
				'hatnch_notice' => $notice,
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Clicks per contact, with a readable name for contacts that were removed.
	 *
	 * @param array $rows Rows from HATNCH_Analytics::get_summary().
	 * @return array<int,array{label:string,total:int}>
	 */
	private static function contact_rows( array $rows ): array {
		$list = array();
		foreach ( $rows as $row ) {
			$reference = absint( $row['contact_reference'] ?? 0 );
			$contact   = $reference ? HATNCH_Contacts::get( $reference ) : null;
			$label     = $contact['name'] ?? ( $reference ? sprintf(
				/* translators: %d: ID of a contact that no longer exists. */
				__( 'Removed contact #%d', 'hatnikotni-chat' ),
				$reference
			) : __( 'Unknown / removed', 'hatnikotni-chat' ) );
			$list[] = array(
				'label' => (string) $label,
				'total' => (int) $row['total'],
			);
		}
		return $list;
	}

	/**
	 * Clicks per device category.
	 *
	 * @param array $rows Rows from HATNCH_Analytics::get_summary().
	 * @return array<int,array{label:string,total:int}>
	 */
	private static function device_rows( array $rows ): array {
		$names = array(
			'mobile'  => __( 'Mobile', 'hatnikotni-chat' ),
			'desktop' => __( 'Desktop', 'hatnikotni-chat' ),
			'tablet'  => __( 'Tablet', 'hatnikotni-chat' ),
		);
		$list  = array();
		foreach ( $rows as $row ) {
			$device = (string) ( $row['device'] ?? '' );
			$list[] = array(
				'label' => $names[ $device ] ?? ( '' !== $device ? $device : __( 'Unknown', 'hatnikotni-chat' ) ),
				'total' => (int) $row['total'],
			);
		}
		return $list;
	}

	/**
	 * Clicks per UTM campaign.
	 *
	 * @param array $rows Rows from HATNCH_Analytics::get_summary().
	 * @return array<int,array{label:string,total:int}>
	 */
	private static function campaign_rows( array $rows ): array {
		$list = array();
		foreach ( $rows as $row ) {
			$list[] = array(
				'label' => (string) $row['utm_campaign'],
				'total' => (int) $row['total'],
			);
		}
		return $list;
	}

	/**
	 * Print one breakdown as a table with a bar for each share of all clicks.
	 *
	 * @param string $title  Panel title.
	 * @param string $column Heading of the first column.
	 * @param array  $rows   Labels and totals.
	 * @param int    $total  All clicks in the period.
	 */
	private static function render_breakdown( string $title, string $column, array $rows, int $total ): void {
		?>
		<section class="hatnch-panel">
			<h3><?php echo esc_html( $title ); ?></h3>
			<?php if ( empty( $rows ) || $total < 1 ) : ?>
				<p class="hatnch-muted"><?php echo esc_html__( 'No data for this period.', 'hatnikotni-chat' ); ?></p>
			<?php else : ?>
				<table class="hatnch-breakdown">
					<thead class="screen-reader-text"><tr><th scope="col"><?php echo esc_html( $column ); ?></th><th scope="col"><?php echo esc_html__( 'Clicks', 'hatnikotni-chat' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<?php $share = min( 100, (int) round( 100 * $row['total'] / $total ) ); ?>
							<tr>
								<th scope="row"><?php echo esc_html( $row['label'] ); ?><span class="hatnch-bar" aria-hidden="true"><i style="width:<?php echo esc_attr( (string) $share ); ?>%"></i></span></th>
								<td><strong><?php echo esc_html( number_format_i18n( $row['total'] ) ); ?></strong> <small><?php echo esc_html( number_format_i18n( $share ) . '%' ); ?></small></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>
		<?php
	}
}
