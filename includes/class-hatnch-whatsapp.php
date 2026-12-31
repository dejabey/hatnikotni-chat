<?php
/**
 * WhatsApp action and URL generation.
 *
 * @package Hatnikotni_Chat
 */

defined( 'ABSPATH' ) || exit;

final class HATNCH_WhatsApp {

	public static function init(): void {
		add_action( 'admin_post_nopriv_hatnch_whatsapp_click', array( __CLASS__, 'handle_click' ) );
		add_action( 'admin_post_hatnch_whatsapp_click', array( __CLASS__, 'handle_click' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_floating_button' ) );
	}

	public static function action_url( string $message = '', int $page_id = 0, string $page_type = '' ): string {
		$args = array( 'action' => 'hatnch_whatsapp_click' );

		if ( $page_id > 0 ) {
			$args['hatnch_page_id'] = $page_id;
		}

		if ( '' !== $page_type ) {
			$args['hatnch_page_type'] = sanitize_key( $page_type );
		}

		if ( '' !== $message ) {
			// add_query_arg() does not encode values; an unencoded & or # would cut the message short.
			$args['hatnch_message'] = rawurlencode( $message );
		}

		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	public static function handle_click(): void {
		nocache_headers();

		// Only a fixed allow-list is accepted; the request never supplies a destination or role.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public click-through route selector; allow-listed below.
		$purpose         = isset( $_GET['hatnch_purpose'] ) && is_scalar( $_GET['hatnch_purpose'] ) ? sanitize_key( wp_unslash( $_GET['hatnch_purpose'] ) ) : '';
		$purpose_ids     = array_keys( self::visible_purposes() );
		$purpose_enabled = self::offers_topics();
		$routing         = new HATNCH_Routing();
		$contact         = $purpose_enabled && in_array( $purpose, $purpose_ids, true ) ? $routing->resolve_purpose( $purpose ) : $routing->resolve();

		if ( ! is_array( $contact ) || empty( $contact['phone'] ) ) {
			// No active contact could be chosen (for example none is active, or Direct has no default).
			HATNCH_Routing::report_failure( 'no_contact', $purpose_enabled && in_array( $purpose, $purpose_ids, true ) ? $purpose : 'global', 0 );
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public click endpoint; this value only labels a consent-gated analytics event.
		$page_id = isset( $_GET['hatnch_page_id'] ) ? absint( $_GET['hatnch_page_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public action endpoint intentionally accepts anonymous GET parameters.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public click endpoint; this value only labels a consent-gated analytics event.
		$page_type = isset( $_GET['hatnch_page_type'] ) ? sanitize_key( wp_unslash( $_GET['hatnch_page_type'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public action endpoint intentionally accepts anonymous GET parameters.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public click endpoint accepts an optional prefilled message, sanitized below.
		$message = isset( $_GET['hatnch_message'] ) && is_scalar( $_GET['hatnch_message'] )
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public click endpoint; sanitize before building the WhatsApp URL.
			? sanitize_text_field( wp_unslash( $_GET['hatnch_message'] ) )
			: ( $purpose_enabled && in_array( $purpose, $purpose_ids, true ) ? sprintf(
				/* translators: %s: visitor-selected enquiry purpose. */
				__( 'Hello, I would like to contact your team regarding %s. Can you assist me?', 'hatnikotni-chat' ),
				self::purpose_label( $purpose )
			) : (string) HATNCH_Settings::get( 'default_message', '' ) );

		HATNCH_Analytics::record_click(
			array(
				'contact_id' => (int) $contact['id'],
				'page_id'    => $page_id,
				'page_type'  => $page_type,
			)
		);

		$url = self::build_url( (string) $contact['phone'], $message );

		if ( '' === $url ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}

		if ( false !== strpos( $url, '%0A' ) ) {
			// wp_redirect() strips encoded line breaks, which would join the lines of the message.
			// The URL is safe to send as is: a fixed host, digits only, and a fully encoded message.
			status_header( 302 );
			header( 'X-Redirect-By: Hatnikotni Chat' );
			header( 'Location: ' . $url, true, 302 );
			exit;
		}

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Destination is a locally constructed wa.me URL from a normalized phone number.
		wp_redirect( $url, 302, 'Hatnikotni Chat' );
		exit;
	}

	public static function build_url( string $phone, string $message = '' ): string {
		$phone = HATNCH_Contacts::normalize_phone( $phone );

		if ( '' === $phone ) {
			return '';
		}

		$url = 'https://wa.me/' . $phone;

		if ( '' !== $message ) {
			$url .= '?text=' . rawurlencode( str_replace( array( "\r\n", "\r" ), "\n", $message ) );
		}

		return $url;
	}

	public static function enqueue_assets(): void {
		if ( ! self::frontend_enabled() ) {
			return;
		}

		wp_enqueue_style(
			'hatnch-frontend',
			HATNCH_PLUGIN_URL . 'assets/css/hatnikotni-chat.css',
			array(),
			HATNCH_VERSION
		);

		if ( self::offers_topics() ) {
			wp_enqueue_script(
				'hatnch-purpose',
				HATNCH_PLUGIN_URL . 'assets/js/hatnikotni-chat-purpose.js',
				array(),
				HATNCH_VERSION,
				true
			);
		}

		if ( (bool) HATNCH_Settings::get( 'greeting_enabled', false ) ) {
			wp_enqueue_script(
				'hatnch-greeting',
				HATNCH_PLUGIN_URL . 'assets/js/hatnikotni-chat-greeting.js',
				array(),
				HATNCH_VERSION,
				true
			);
		}

		wp_enqueue_script(
			'hatnch-privacy',
			HATNCH_PLUGIN_URL . 'assets/js/hatnikotni-chat-privacy.js',
			array(),
			HATNCH_VERSION,
			true
		);

		wp_localize_script(
			'hatnch-privacy',
			'hatnchPrivacyConfig',
			array(
				'cookiePath'         => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
				'cookieDomain'       => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
				'revokeCampaignUrl'  => admin_url( 'admin-post.php' ),
				'captureCampaignUrl' => admin_url( 'admin-post.php' ),
				'consentAccepted'    => __( 'Analytics accepted.', 'hatnikotni-chat' ),
				'consentRejected'    => __( 'Analytics rejected. WhatsApp remains available.', 'hatnikotni-chat' ),
			)
		);
	}

	public static function render_floating_button(): void {
		if ( ! self::frontend_enabled() ) {
			return;
		}

		$label = (string) HATNCH_Settings::get( 'button_label', 'Contact Us' );
		if ( 'Contact Us' === $label || '' === trim( $label ) ) {
			$label = __( 'Contact Us', 'hatnikotni-chat' );
		}
		$position     = 'left' === HATNCH_Settings::get( 'button_position', 'right' ) ? 'left' : 'right';
		$show_desktop = (bool) HATNCH_Settings::get( 'show_desktop', true );
		$show_mobile  = (bool) HATNCH_Settings::get( 'show_mobile', true );
		$page_id      = get_queried_object_id();
		$page_type    = $page_id ? (string) get_post_type( $page_id ) : '';

		if ( ! $page_id && is_front_page() ) {
			$page_type = 'page';
		}

		if ( ! $show_desktop && ! $show_mobile ) {
			return;
		}

		// A button that reaches nobody would only send visitors to the home page.
		if ( ! self::has_recipient() ) {
			return;
		}

		$classes = array( 'hatnch-widget', 'hatnch-widget--' . $position );

		if ( ! $show_desktop ) {
			$classes[] = 'hatnch-hide-desktop';
		}

		if ( ! $show_mobile ) {
			$classes[] = 'hatnch-hide-mobile';
		}

		$offsets            = self::offset_style();
		$url                = self::action_url( '', (int) $page_id, $page_type );
		$privacy_policy_url = get_privacy_policy_url();
		$show_label         = (bool) HATNCH_Settings::get( 'button_show_label', true );
		$purpose_enabled    = self::offers_topics();
		$greeting_enabled   = (bool) HATNCH_Settings::get( 'greeting_enabled', false );
		$greeting_title     = trim( (string) HATNCH_Settings::get( 'greeting_title', '' ) );
		$greeting_text      = trim( (string) HATNCH_Settings::get( 'greeting_text', '' ) );
		$greeting_delay     = min( 60, absint( HATNCH_Settings::get( 'greeting_delay', 5 ) ) );
		if ( '' === $greeting_title ) {
			$greeting_title = __( 'Got a question?', 'hatnikotni-chat' );
		}
		if ( '' === $greeting_text ) {
			$greeting_text = __( 'Chat with our team on WhatsApp.', 'hatnikotni-chat' );
		}
		?>
		<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"<?php echo '' !== $offsets ? ' style="' . esc_attr( $offsets ) . '"' : ''; ?>>
			<section class="hatnch-privacy-panel" id="hatnch-privacy-panel" hidden aria-labelledby="hatnch-privacy-title">
				<div class="hatnch-privacy-panel__header">
					<h2 class="hatnch-privacy-title" id="hatnch-privacy-title"><?php echo esc_html__( 'Optional analytics', 'hatnikotni-chat' ); ?></h2>
					<button class="hatnch-privacy-close" type="button" aria-label="<?php echo esc_attr__( 'Close', 'hatnikotni-chat' ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18"/></svg>
					</button>
				</div>
				<p class="hatnch-privacy-summary"><?php echo esc_html__( 'Clicks are counted only if you accept. WhatsApp works either way.', 'hatnikotni-chat' ); ?></p>
				<div class="hatnch-privacy-consent">
					<div class="hatnch-privacy-segmented" role="group" aria-label="<?php echo esc_attr__( 'Allow analytics', 'hatnikotni-chat' ); ?>">
						<button class="hatnch-privacy-choice hatnch-privacy-consent-input" type="button" data-hatnch-consent="no" aria-pressed="false"><?php echo esc_html__( 'Reject', 'hatnikotni-chat' ); ?></button>
						<button class="hatnch-privacy-choice hatnch-privacy-consent-input" type="button" data-hatnch-consent="yes" aria-pressed="false"><?php echo esc_html__( 'Accept', 'hatnikotni-chat' ); ?></button>
					</div>
					<div class="hatnch-privacy-links">
						<?php if ( $privacy_policy_url ) : ?>
							<a class="hatnch-privacy-policy-link" href="<?php echo esc_url( $privacy_policy_url ); ?>"><?php echo esc_html__( 'Privacy Policy', 'hatnikotni-chat' ); ?></a>
						<?php endif; ?>
						<button class="hatnch-privacy-read-more" type="button" aria-expanded="false" aria-controls="hatnch-privacy-explanation"><?php echo esc_html__( 'Details', 'hatnikotni-chat' ); ?></button>
					</div>
				</div>
				<p class="hatnch-privacy-explanation" id="hatnch-privacy-explanation" hidden><?php echo esc_html__( 'Analytics records clicks only if you accept. It does not record message content or IP addresses. WhatsApp works either way.', 'hatnikotni-chat' ); ?></p>
				<p class="hatnch-privacy-status" role="status" aria-live="polite"></p>
			</section>
			<?php if ( $greeting_enabled ) : ?>
			<section class="hatnch-greeting" id="hatnch-greeting" hidden aria-labelledby="hatnch-greeting-title" data-hatnch-greeting-delay="<?php echo esc_attr( (string) $greeting_delay ); ?>">
				<div class="hatnch-greeting__header">
					<span class="hatnch-greeting__mark" aria-hidden="true"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 5h16v11H9l-5 4V5Z"/></svg></span>
					<button class="hatnch-greeting__close" type="button" aria-label="<?php echo esc_attr__( 'Close greeting', 'hatnikotni-chat' ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18"/></svg>
					</button>
				</div>
				<h2 class="hatnch-greeting__title" id="hatnch-greeting-title"><?php echo esc_html( $greeting_title ); ?></h2>
				<p class="hatnch-greeting__text"><?php echo esc_html( $greeting_text ); ?></p>
				<?php if ( $purpose_enabled ) : ?>
					<button class="hatnch-greeting__cta" type="button" data-hatnch-greeting-cta><?php echo esc_html__( 'Start a WhatsApp chat', 'hatnikotni-chat' ); ?></button>
				<?php else : ?>
					<a class="hatnch-greeting__cta" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer" data-hatnch-greeting-cta><?php echo esc_html__( 'Start a WhatsApp chat', 'hatnikotni-chat' ); ?></a>
				<?php endif; ?>
			</section>
			<?php endif; ?>
			<div class="hatnch-widget__actions">
				<button class="hatnch-privacy-toggle" type="button" aria-label="<?php echo esc_attr__( 'Privacy and analytics choices', 'hatnikotni-chat' ); ?>" title="<?php echo esc_attr__( 'Privacy', 'hatnikotni-chat' ); ?>" aria-expanded="false" aria-controls="hatnch-privacy-panel">
					<span class="hatnch-privacy-toggle__disc" aria-hidden="true"><svg class="hatnch-privacy-toggle__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3 20 6v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3Z"/></svg></span>
				</button>
				<?php if ( $purpose_enabled ) : ?>
					<button class="hatnch-button hatnch-floating hatnch-floating--<?php echo esc_attr( $position ); ?>" type="button" aria-haspopup="dialog" aria-controls="hatnch-purpose-panel" aria-expanded="false" aria-label="<?php echo esc_attr( $label ); ?>" data-hatnch-purpose-open>
				<?php else : ?>
					<a class="hatnch-button hatnch-floating hatnch-floating--<?php echo esc_attr( $position ); ?>" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $label ); ?>">
				<?php endif; ?>
						<?php if ( $show_label ) : ?>
							<span class="hatnch-button__label hatnch-floating__label" aria-hidden="true"><?php echo esc_html( $label ); ?></span>
						<?php endif; ?>
						<span class="hatnch-floating__bubble" aria-hidden="true">
							<svg class="hatnch-button__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
								<path fill-rule="evenodd" d="M5.5 3h13A3.5 3.5 0 0 1 22 6.5v8a3.5 3.5 0 0 1-3.5 3.5H11l-4.27 3.56A.75.75 0 0 1 5.5 21v-3A3.5 3.5 0 0 1 2 14.5v-8A3.5 3.5 0 0 1 5.5 3ZM7 7.5a1 1 0 0 0 0 2h10a1 1 0 0 0 0-2H7Zm0 4a1 1 0 0 0 0 2h6a1 1 0 0 0 0-2H7Z"/>
							</svg>
						</span>
				<?php if ( $purpose_enabled ) : ?>
					</button>
				<?php else : ?>
					</a>
				<?php endif; ?>
			</div>
			<?php if ( $purpose_enabled ) : ?>
				<?php
				$purposes = self::visible_purposes();
				$purposes = array_intersect_key( $purposes, array_flip( HATNCH_Routing::purposes_with_recipient( array_keys( $purposes ) ) ) );
				?>
				<div class="hatnch-purpose-panel" id="hatnch-purpose-panel" role="dialog" aria-modal="false" aria-labelledby="hatnch-purpose-title" hidden>
					<div class="hatnch-purpose-panel__header"><h2 id="hatnch-purpose-title"><?php echo esc_html__( 'How can we help?', 'hatnikotni-chat' ); ?></h2><button type="button" data-hatnch-purpose-close aria-label="<?php echo esc_attr__( 'Close', 'hatnikotni-chat' ); ?>">×</button></div>
					<p><?php echo esc_html__( 'Choose a topic to continue to WhatsApp.', 'hatnikotni-chat' ); ?></p>
					<?php foreach ( $purposes as $purpose_id => $purpose_definition ) : ?>
						<a class="hatnch-purpose-option" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( add_query_arg( 'hatnch_purpose', $purpose_id, $url ) ); ?>"><?php echo esc_html( $purpose_definition['label'] ); ?></a>
					<?php endforeach; ?>
					<p class="hatnch-purpose-note"><?php echo esc_html__( 'For complex matters, use the support channel provided by this website.', 'hatnikotni-chat' ); ?></p>
					<?php
					$support_url   = esc_url( (string) HATNCH_Settings::get( 'support_url', '' ), array( 'http', 'https' ) );
					$support_email = sanitize_email( (string) HATNCH_Settings::get( 'support_email', '' ) );
					?>
					<?php if ( $support_url ) : ?>
						<p class="hatnch-purpose-support">
							<a href="<?php echo esc_url( $support_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Open Support Page', 'hatnikotni-chat' ); ?></a>
						</p>
					<?php elseif ( $support_email ) : ?>
						<p class="hatnch-purpose-support">
							<a href="<?php echo esc_url( 'mailto:' . $support_email ); ?>"><?php echo esc_html( $support_email ); ?></a>
						</p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * CSS custom properties for the offsets that differ from the stylesheet's defaults.
	 */
	private static function offset_style(): string {
		$style = '';
		foreach ( HATNCH_Settings::OFFSETS as $key => $limits ) {
			$value = HATNCH_Settings::sanitize_offset( $key, HATNCH_Settings::get( $key ) );
			if ( $limits[0] !== $value ) {
				$style .= '--hatnch-' . str_replace( '_', '-', $key ) . ':' . $value . 'px;';
			}
		}

		return $style;
	}

	/**
	 * Public purpose registry. Extensions may add or replace definitions via filter.
	 * Each item requires a safe purpose key and a visitor-facing label.
	 *
	 * @return array<string,array{label:string}>
	 */
	public static function purpose_definitions(): array {
		$definitions = array(
			'general_enquiries'     => array( 'label' => __( 'General Enquiries', 'hatnikotni-chat' ) ),
			'listing_assistance'    => array( 'label' => __( 'Customer Support', 'hatnikotni-chat' ) ),
			'business_partnerships' => array( 'label' => __( 'Sales & Partnerships', 'hatnikotni-chat' ) ),
			'technical_question'    => array( 'label' => __( 'Technical Support', 'hatnikotni-chat' ) ),
		);
		$definitions = apply_filters( 'hatnch_purpose_definitions', $definitions );
		if ( ! is_array( $definitions ) ) {
			return array();
		}
		$safe = array();
		foreach ( $definitions as $key => $definition ) {
			$key = is_string( $key ) ? sanitize_key( $key ) : '';
			if ( '' === $key || ! is_array( $definition ) || empty( $definition['label'] ) || ! is_scalar( $definition['label'] ) ) {
				continue;
			}
			$safe[ $key ] = array( 'label' => sanitize_text_field( (string) $definition['label'] ) );
		}
		return $safe;
	}

	/**
	 * Topics offered to visitors: the registry without those the administrator hid.
	 *
	 * @return array<string,array{label:string}>
	 */
	private static function visible_purposes(): array {
		$map = HATNCH_Settings::get( 'purpose_roles', array() );

		return array_diff_key( self::purpose_definitions(), is_array( $map ) ? array_intersect( $map, array( HATNCH_Routing::PURPOSE_HIDDEN ) ) : array() );
	}

	/**
	 * Whether the button opens the topic list. With every topic hidden it links to WhatsApp.
	 */
	private static function offers_topics(): bool {
		return (bool) HATNCH_Settings::get( 'purpose_routing_enabled', false ) && ( array() !== self::visible_purposes() || array() === self::purpose_definitions() );
	}

	private static function purpose_label( string $purpose ): string {
		$definitions = self::purpose_definitions();
		return isset( $definitions[ $purpose ]['label'] ) ? $definitions[ $purpose ]['label'] : __( 'an enquiry', 'hatnikotni-chat' );
	}

	/**
	 * Whether the floating button can currently reach at least one contact.
	 */
	public static function has_recipient(): bool {
		if ( self::offers_topics() ) {
			return array() !== HATNCH_Routing::purposes_with_recipient( array_keys( self::visible_purposes() ) );
		}

		return HATNCH_Routing::has_recipient();
	}

	private static function frontend_enabled(): bool {
		return (bool) HATNCH_Settings::get( 'enabled', true );
	}
}
