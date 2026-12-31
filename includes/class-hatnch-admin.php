<?php
/**
 * WordPress admin interface.
 *
 * @package Hatnikotni_Chat
 */

defined( 'ABSPATH' ) || exit;

final class HATNCH_Admin {

	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_notices', array( __CLASS__, 'recipient_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_hatnch_save_contact', array( __CLASS__, 'save_contact' ) );
		add_action( 'admin_post_hatnch_toggle_contact', array( __CLASS__, 'toggle_contact' ) );
		add_action( 'admin_post_hatnch_set_default_contact', array( __CLASS__, 'set_default_contact' ) );
		add_action( 'admin_post_hatnch_delete_contact', array( __CLASS__, 'delete_contact' ) );
		add_action( 'admin_post_hatnch_save_settings', array( __CLASS__, 'save_settings' ) );
	}

	public static function enqueue_assets( string $hook_suffix ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page selector; no state-changing action.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( 'toplevel_page_hatnch' !== $hook_suffix && ! in_array( $page, array( 'hatnch', 'hatnch-contacts', 'hatnch-analytics' ), true ) ) {
			return;
		}

		wp_enqueue_style(
			'hatnch-admin',
			HATNCH_PLUGIN_URL . 'assets/css/hatnikotni-chat-admin.css',
			array(),
			HATNCH_VERSION
		);

		wp_enqueue_script( 'hatnch-admin', HATNCH_PLUGIN_URL . 'assets/js/hatnikotni-chat-admin.js', array(), HATNCH_VERSION, true );
	}

	public static function register_menu(): void {
		add_menu_page(
			__( 'Hatnikotni Chat', 'hatnikotni-chat' ),
			__( 'Hatnikotni Chat', 'hatnikotni-chat' ),
			'manage_options',
			'hatnch',
			array( __CLASS__, 'render_general' ),
			'dashicons-format-chat',
			58
		);

		add_submenu_page( 'hatnch', __( 'Settings', 'hatnikotni-chat' ), __( 'Settings', 'hatnikotni-chat' ), 'manage_options', 'hatnch', array( __CLASS__, 'render_general' ) );
		add_submenu_page( 'hatnch', __( 'Contacts', 'hatnikotni-chat' ), __( 'Contacts', 'hatnikotni-chat' ), 'manage_options', 'hatnch-contacts', array( __CLASS__, 'render_contacts' ) );
	}

	/** Tell administrators why the enabled button is hidden from visitors. */
	public static function recipient_notice(): void {
		$screen    = get_current_screen();
		$screen_id = $screen ? $screen->id : '';

		if ( 'plugins' !== $screen_id && ! str_contains( $screen_id, 'hatnch' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only form selector; the notice only repeats what the open form is for.
		$is_new = isset( $_GET['action'] ) && 'new' === sanitize_key( wp_unslash( $_GET['action'] ) );
		if ( $is_new || ! current_user_can( 'manage_options' ) || empty( HATNCH_Settings::get( 'enabled', true ) ) || HATNCH_WhatsApp::has_recipient() ) {
			return;
		}

		if ( array() === HATNCH_Contacts::get_active() ) {
			$message = __( 'The WhatsApp button is hidden from visitors because there is no active contact to receive them.', 'hatnikotni-chat' );
			$url     = admin_url( 'admin.php?page=hatnch-contacts&action=new' );
			$action  = __( 'Add Contact', 'hatnikotni-chat' );
		} else {
			$message = __( 'The WhatsApp button is hidden from visitors because no active Default Contact is chosen.', 'hatnikotni-chat' );
			$url     = admin_url( 'admin.php?page=hatnch&tab=routing' );
			$action  = __( 'Choose a Default Contact', 'hatnikotni-chat' );
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'Hatnikotni Chat:', 'hatnikotni-chat' ),
			esc_html( $message ),
			esc_url( $url ),
			esc_html( $action )
		);
	}

	/**
	 * Panels registered by extensions, limited to those that can be rendered.
	 *
	 * @return array<int,array{title:string,callback:callable}>
	 */
	private static function extension_panels(): array {
		$panels = apply_filters( 'hatnch_admin_extension_panels', array() );
		$valid  = array();
		foreach ( is_array( $panels ) ? $panels : array() as $panel ) {
			if ( is_array( $panel ) && ! empty( $panel['callback'] ) && is_callable( $panel['callback'] ) ) {
				$valid[] = array(
					'title'    => (string) ( $panel['title'] ?? __( 'Extension', 'hatnikotni-chat' ) ),
					'callback' => $panel['callback'],
				);
			}
		}
		return $valid;
	}

	/**
	 * Every destination in the workspace, in one flat list grouped by task.
	 *
	 * Settings sections share one page and one form, so the script switches
	 * between them without a reload and without losing unsaved changes.
	 *
	 * @return array<string,array<string,array{label:string,icon:string,url:string}>>
	 */
	private static function navigation(): array {
		$settings_url = admin_url( 'admin.php?page=hatnch' );
		$groups       = array(
			__( 'Settings', 'hatnikotni-chat' ) => array(
				'setup'   => array(
					'label' => __( 'Button', 'hatnikotni-chat' ),
					'icon'  => 'dashicons-format-chat',
					'url'   => $settings_url,
				),
				'message' => array(
					'label' => __( 'Messages', 'hatnikotni-chat' ),
					'icon'  => 'dashicons-edit',
					'url'   => $settings_url . '&tab=message',
				),
				'routing' => array(
					'label' => __( 'Routing', 'hatnikotni-chat' ),
					'icon'  => 'dashicons-randomize',
					'url'   => $settings_url . '&tab=routing',
				),
			),
			__( 'Manage', 'hatnikotni-chat' )   => array(
				'contacts'  => array(
					'label' => __( 'Contacts', 'hatnikotni-chat' ),
					'icon'  => 'dashicons-groups',
					'url'   => admin_url( 'admin.php?page=hatnch-contacts' ),
				),
				'analytics' => array(
					'label' => __( 'Analytics', 'hatnikotni-chat' ),
					'icon'  => 'dashicons-chart-bar',
					'url'   => admin_url( 'admin.php?page=hatnch-analytics' ),
				),
			),
		);

		if ( array() !== self::extension_panels() ) {
			$groups[ __( 'Settings', 'hatnikotni-chat' ) ]['integrations'] = array(
				'label' => __( 'Extensions', 'hatnikotni-chat' ),
				'icon'  => 'dashicons-admin-plugins',
				'url'   => $settings_url . '&tab=integrations',
			);
		}

		return $groups;
	}

	/**
	 * Open the shared workspace: plugin bar, side navigation and content column.
	 *
	 * @param string $active Key of the current destination.
	 */
	public static function open_workspace( string $active ): void {
		$is_enabled   = ! empty( HATNCH_Settings::get( 'enabled', true ) );
		$is_reachable = HATNCH_WhatsApp::has_recipient();
		$status       = __( 'Visible to visitors', 'hatnikotni-chat' );
		if ( ! $is_enabled ) {
			$status = __( 'Disabled', 'hatnikotni-chat' );
		} elseif ( ! $is_reachable ) {
			$status = __( 'Hidden: no contact', 'hatnikotni-chat' );
		}
		?>
		<div class="wrap hatnch-admin">
			<header class="hatnch-topbar">
				<span class="hatnch-topbar__mark dashicons dashicons-format-chat" aria-hidden="true"></span>
				<h1><?php echo esc_html__( 'Hatnikotni Chat', 'hatnikotni-chat' ); ?></h1>
				<span class="hatnch-status-badge <?php echo $is_enabled && $is_reachable ? 'is-active' : 'is-inactive'; ?>"><span class="screen-reader-text"><?php echo esc_html__( 'WhatsApp button:', 'hatnikotni-chat' ); ?></span> <?php echo esc_html( $status ); ?></span>
				<a class="hatnch-topbar__link" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'View site', 'hatnikotni-chat' ); ?> <span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text"><?php echo esc_html__( '(opens in a new tab)', 'hatnikotni-chat' ); ?></span></a>
			</header>
			<div class="hatnch-shell">
				<nav class="hatnch-nav" aria-label="<?php echo esc_attr__( 'Hatnikotni Chat workspace', 'hatnikotni-chat' ); ?>">
					<?php foreach ( self::navigation() as $group => $items ) : ?>
						<div class="hatnch-nav__group">
							<p class="hatnch-nav__title"><?php echo esc_html( $group ); ?></p>
							<ul>
								<?php foreach ( $items as $key => $item ) : ?>
									<li><a class="hatnch-nav__link<?php echo $active === $key ? ' is-active' : ''; ?>" href="<?php echo esc_url( $item['url'] ); ?>" data-hatnch-nav="<?php echo esc_attr( $key ); ?>"<?php echo $active === $key ? ' aria-current="page"' : ''; ?>><span class="dashicons <?php echo esc_attr( $item['icon'] ); ?>" aria-hidden="true"></span><?php echo esc_html( $item['label'] ); ?></a></li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endforeach; ?>
				</nav>
				<div class="hatnch-main">
					<hr class="wp-header-end">
		<?php
	}

	/** Close the elements opened by open_workspace(). */
	public static function close_workspace(): void {
		echo '</div></div></div>';
	}

	/**
	 * Labels of the contact roles that routing knows.
	 *
	 * @return array<string,string>
	 */
	private static function role_labels(): array {
		return array(
			'general_enquiries' => __( 'General Enquiries', 'hatnikotni-chat' ),
			'business_support'  => __( 'Business Support', 'hatnikotni-chat' ),
			'partnerships'      => __( 'Sales & Partnerships', 'hatnikotni-chat' ),
		);
	}

	/**
	 * Print one on/off setting as a switch with its label and help text.
	 *
	 * @param string $name       Field name.
	 * @param bool   $is_on      Current value.
	 * @param string $label      Visible label.
	 * @param string $help       Optional help text.
	 * @param string $controls   Optional ID of the block shown only while the setting is on.
	 */
	private static function render_switch( string $name, bool $is_on, string $label, string $help = '', string $controls = '' ): void {
		$id = 'hatnch-' . str_replace( '_', '-', $name );
		?>
		<div class="hatnch-setting hatnch-setting--switch">
			<div class="hatnch-setting__text">
				<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
				<?php if ( '' !== $help ) : ?>
					<p class="description" id="<?php echo esc_attr( $id ); ?>-help"><?php echo esc_html( $help ); ?></p>
				<?php endif; ?>
			</div>
			<input class="hatnch-switch" type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $is_on ); ?><?php echo '' !== $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : ''; ?><?php echo '' !== $controls ? ' data-hatnch-controls="' . esc_attr( $controls ) . '"' : ''; ?>>
		</div>
		<?php
	}

	/** Print a page or section heading. */
	public static function render_heading( string $title, string $intro ): void {
		printf( '<div class="hatnch-heading"><h2>%1$s</h2><p>%2$s</p></div>', esc_html( $title ), esc_html( $intro ) );
	}

	public static function render_general(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'hatnikotni-chat' ) );
		}

		$contacts         = HATNCH_Contacts::get_all();
		$settings         = HATNCH_Settings::all();
		$extension_panels = self::extension_panels();
		$sections         = array( 'setup', 'message', 'routing' );
		if ( array() !== $extension_panels ) {
			$sections[] = 'integrations';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only section selector, allow-listed below.
		$active = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'setup';
		$active = in_array( $active, $sections, true ) ? $active : 'setup';

		self::open_workspace( $active );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice flag.
		if ( isset( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'hatnikotni-chat' ) . '</p></div>';
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hatnch-settings-form" data-hatnch-settings data-hatnch-section="<?php echo esc_attr( $active ); ?>">
			<input type="hidden" name="action" value="hatnch_save_settings">
			<input type="hidden" name="active_tab" value="<?php echo esc_attr( $active ); ?>" data-hatnch-active-tab>
			<?php wp_nonce_field( 'hatnch_save_settings', 'hatnch_nonce' ); ?>
			<div class="hatnch-settings-form__columns">
				<div class="hatnch-settings-form__fields">
					<div id="hatnch-pane-setup" data-hatnch-pane="setup"<?php echo 'setup' === $active ? '' : ' hidden'; ?>>
						<?php self::render_button_section( $settings ); ?>
					</div>
					<div id="hatnch-pane-message" data-hatnch-pane="message"<?php echo 'message' === $active ? '' : ' hidden'; ?>>
						<?php self::render_message_section( $settings ); ?>
					</div>
					<div id="hatnch-pane-routing" data-hatnch-pane="routing"<?php echo 'routing' === $active ? '' : ' hidden'; ?>>
						<?php self::render_routing_section( $settings, $contacts ); ?>
					</div>
					<?php if ( array() !== $extension_panels ) : ?>
						<div id="hatnch-pane-integrations" data-hatnch-pane="integrations"<?php echo 'integrations' === $active ? '' : ' hidden'; ?>>
							<?php self::render_heading( __( 'Extensions', 'hatnikotni-chat' ), __( 'Optional modules can add site-specific features without changing the core plugin.', 'hatnikotni-chat' ) ); ?>
							<?php foreach ( $extension_panels as $extension_panel ) : ?>
								<section class="hatnch-panel hatnch-extension-panel">
									<h3><?php echo esc_html( $extension_panel['title'] ); ?></h3>
									<?php call_user_func( $extension_panel['callback'] ); ?>
								</section>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
				<?php self::render_preview( $settings ); ?>
			</div>
			<div class="hatnch-savebar">
				<?php submit_button( __( 'Save Settings', 'hatnikotni-chat' ), 'primary', '', false ); ?>
				<span class="hatnch-savebar__status" role="status" data-hatnch-unsaved="<?php echo esc_attr__( 'You have unsaved changes.', 'hatnikotni-chat' ); ?>"></span>
			</div>
		</form>
		<?php
		self::close_workspace();
	}

	/** Settings for the floating button itself. */
	private static function render_button_section( array $settings ): void {
		$position = 'left' === ( $settings['button_position'] ?? 'right' ) ? 'left' : 'right';
		self::render_heading( __( 'Button', 'hatnikotni-chat' ), __( 'Choose where the WhatsApp button appears and what it says.', 'hatnikotni-chat' ) );
		?>
		<section class="hatnch-panel">
			<?php
			self::render_switch( 'enabled', ! empty( $settings['enabled'] ), __( 'Show the WhatsApp button', 'hatnikotni-chat' ), __( 'Turns the floating button on or off across the whole site.', 'hatnikotni-chat' ) );
			self::render_switch( 'show_desktop', ! empty( $settings['show_desktop'] ), __( 'Show on desktop', 'hatnikotni-chat' ) );
			self::render_switch( 'show_mobile', ! empty( $settings['show_mobile'] ), __( 'Show on phones', 'hatnikotni-chat' ) );
			?>
		</section>
		<section class="hatnch-panel">
			<h3><?php echo esc_html__( 'Appearance', 'hatnikotni-chat' ); ?></h3>
			<div class="hatnch-setting">
				<label for="hatnch-button-label"><?php echo esc_html__( 'Button Label', 'hatnikotni-chat' ); ?></label>
				<input id="hatnch-button-label" name="button_label" type="text" maxlength="80" placeholder="<?php echo esc_attr__( 'Contact Us', 'hatnikotni-chat' ); ?>" value="<?php echo esc_attr( $settings['button_label'] ?? 'Contact Us' ); ?>">
			</div>
			<?php self::render_switch( 'button_show_label', ! array_key_exists( 'button_show_label', $settings ) || ! empty( $settings['button_show_label'] ), __( 'Show the label beside the button', 'hatnikotni-chat' ), __( 'Small phones always show the icon only.', 'hatnikotni-chat' ) ); ?>
			<div class="hatnch-setting">
				<p class="hatnch-setting__label" id="hatnch-button-position-label"><?php echo esc_html__( 'Button Position', 'hatnikotni-chat' ); ?></p>
				<div class="hatnch-segmented" role="radiogroup" aria-labelledby="hatnch-button-position-label">
					<label><input type="radio" name="button_position" value="left" <?php checked( $position, 'left' ); ?>><span><?php echo esc_html__( 'Bottom left', 'hatnikotni-chat' ); ?></span></label>
					<label><input type="radio" name="button_position" value="right" <?php checked( $position, 'right' ); ?>><span><?php echo esc_html__( 'Bottom right', 'hatnikotni-chat' ); ?></span></label>
				</div>
			</div>
			<?php self::render_offsets( $settings ); ?>
		</section>
		<?php
	}

	/** Distance of the floating button from the screen edges. */
	private static function render_offsets( array $settings ): void {
		$groups = array(
			__( 'Desktop', 'hatnikotni-chat' ) => array( 'offset_desktop_side', 'offset_desktop_bottom' ),
			__( 'Phones', 'hatnikotni-chat' )  => array( 'offset_phone_side', 'offset_phone_bottom' ),
		);
		$labels = array( __( 'From the side', 'hatnikotni-chat' ), __( 'From the bottom', 'hatnikotni-chat' ) );
		?>
		<div class="hatnch-setting">
			<p class="hatnch-setting__label"><?php echo esc_html__( 'Distance from the screen edge', 'hatnikotni-chat' ); ?></p>
			<p class="description" id="hatnch-offset-help"><?php echo esc_html__( 'In pixels. Increase it if the button covers something else, such as a back-to-top button. Leave a field empty to use the default.', 'hatnikotni-chat' ); ?></p>
			<div class="hatnch-offsets">
				<?php foreach ( $groups as $group => $keys ) : ?>
					<fieldset class="hatnch-offsets__group" aria-describedby="hatnch-offset-help">
						<legend><?php echo esc_html( $group ); ?></legend>
						<?php foreach ( $keys as $index => $key ) : ?>
							<?php list( $fallback, $maximum ) = HATNCH_Settings::OFFSETS[ $key ]; ?>
							<label for="hatnch-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $labels[ $index ] ); ?></label>
							<input id="hatnch-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" type="number" min="0" max="<?php echo esc_attr( (string) $maximum ); ?>" step="1" placeholder="<?php echo esc_attr( (string) $fallback ); ?>" value="<?php echo esc_attr( (string) HATNCH_Settings::sanitize_offset( $key, $settings[ $key ] ?? null ) ); ?>">
						<?php endforeach; ?>
					</fieldset>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/** Settings for the pre-filled message and the greeting card. */
	private static function render_message_section( array $settings ): void {
		self::render_heading( __( 'Messages', 'hatnikotni-chat' ), __( 'Prepare the first message, and optionally greet visitors before they click.', 'hatnikotni-chat' ) );
		?>
		<section class="hatnch-panel">
			<div class="hatnch-setting">
				<label for="hatnch-default-message"><?php echo esc_html__( 'Default Message', 'hatnikotni-chat' ); ?></label>
				<textarea id="hatnch-default-message" name="default_message" rows="4" maxlength="1000" aria-describedby="hatnch-default-message-help" placeholder="<?php echo esc_attr__( 'Example: Hello, I would like to ask about your services.', 'hatnikotni-chat' ); ?>"><?php echo esc_textarea( $settings['default_message'] ?? '' ); ?></textarea>
				<p class="description" id="hatnch-default-message-help"><?php echo esc_html__( 'Appears in the visitor’s WhatsApp, ready to send. They can edit it first.', 'hatnikotni-chat' ); ?></p>
			</div>
		</section>
		<section class="hatnch-panel">
			<?php self::render_switch( 'greeting_enabled', ! empty( $settings['greeting_enabled'] ), __( 'Greeting card', 'hatnikotni-chat' ), __( 'A small card above the button. It appears once per browser session, and visitors can close it.', 'hatnikotni-chat' ), 'hatnch-greeting-fields' ); ?>
			<div id="hatnch-greeting-fields" class="hatnch-dependent">
				<div class="hatnch-setting">
					<label for="hatnch-greeting-title"><?php echo esc_html__( 'Greeting title', 'hatnikotni-chat' ); ?></label>
					<input id="hatnch-greeting-title" name="greeting_title" type="text" maxlength="60" placeholder="<?php echo esc_attr__( 'Got a question?', 'hatnikotni-chat' ); ?>" value="<?php echo esc_attr( $settings['greeting_title'] ?? '' ); ?>">
				</div>
				<div class="hatnch-setting">
					<label for="hatnch-greeting-text"><?php echo esc_html__( 'Greeting text', 'hatnikotni-chat' ); ?></label>
					<input id="hatnch-greeting-text" name="greeting_text" type="text" maxlength="160" aria-describedby="hatnch-greeting-text-help" placeholder="<?php echo esc_attr__( 'Chat with our team on WhatsApp.', 'hatnikotni-chat' ); ?>" value="<?php echo esc_attr( $settings['greeting_text'] ?? '' ); ?>">
					<p class="description" id="hatnch-greeting-text-help"><?php echo esc_html__( 'Leave empty to use the translated default. Only state reply times you can keep.', 'hatnikotni-chat' ); ?></p>
				</div>
				<div class="hatnch-setting">
					<label for="hatnch-greeting-delay"><?php echo esc_html__( 'Greeting delay (seconds)', 'hatnikotni-chat' ); ?></label>
					<input id="hatnch-greeting-delay" name="greeting_delay" type="number" min="0" max="60" step="1" value="<?php echo esc_attr( (string) ( $settings['greeting_delay'] ?? 5 ) ); ?>">
				</div>
			</div>
		</section>
		<?php
	}

	/** Settings that decide which contact receives a visitor. */
	private static function render_routing_section( array $settings, array $contacts ): void {
		$method     = (string) ( $settings['routing_method'] ?? 'direct' );
		$default_id = (int) ( $settings['default_contact'] ?? 0 );
		$methods    = array(
			'direct'      => array( __( 'Direct', 'hatnikotni-chat' ), __( 'Every visitor goes to the Default Contact.', 'hatnikotni-chat' ) ),
			'round_robin' => array( __( 'Round robin', 'hatnikotni-chat' ), __( 'Active contacts take turns, in list order.', 'hatnikotni-chat' ) ),
			'random'      => array( __( 'Random', 'hatnikotni-chat' ), __( 'Each click goes to a randomly chosen active contact.', 'hatnikotni-chat' ) ),
		);
		$topics     = array(
			'general_enquiries'     => __( 'General Enquiries', 'hatnikotni-chat' ),
			'listing_assistance'    => __( 'Customer Support', 'hatnikotni-chat' ),
			'business_partnerships' => __( 'Sales & Partnerships', 'hatnikotni-chat' ),
			'technical_question'    => __( 'Technical Support', 'hatnikotni-chat' ),
		);
		$topic_map  = self::purpose_role_map( $settings );
		$roles      = array();
		foreach ( self::role_labels() as $role => $role_name ) {
			$roles[ $role ] = self::role_with_contacts( $role_name, $role, $contacts );
		}
		self::render_heading( __( 'Routing', 'hatnikotni-chat' ), __( 'Decide who receives each visitor.', 'hatnikotni-chat' ) );
		?>
		<section class="hatnch-panel">
			<div class="hatnch-setting">
				<p class="hatnch-setting__label" id="hatnch-routing-method-label"><?php echo esc_html__( 'Routing Method', 'hatnikotni-chat' ); ?></p>
				<div class="hatnch-choices" role="radiogroup" aria-labelledby="hatnch-routing-method-label">
					<?php foreach ( $methods as $value => $text ) : ?>
						<label class="hatnch-choice"><input type="radio" name="routing_method" value="<?php echo esc_attr( $value ); ?>" <?php checked( $method, $value ); ?>><span><strong><?php echo esc_html( $text[0] ); ?></strong><small><?php echo esc_html( $text[1] ); ?></small></span></label>
					<?php endforeach; ?>
				</div>
			</div>
			<div class="hatnch-setting">
				<label for="hatnch-default-contact"><?php echo esc_html__( 'Default Contact', 'hatnikotni-chat' ); ?></label>
				<select id="hatnch-default-contact" name="default_contact" aria-describedby="hatnch-default-contact-help">
					<option value="0"><?php echo esc_html__( '— Select —', 'hatnikotni-chat' ); ?></option>
					<?php foreach ( $contacts as $contact ) : ?>
						<?php if ( 1 === (int) $contact['status'] ) : ?>
							<option value="<?php echo esc_attr( $contact['id'] ); ?>" <?php selected( $default_id, (int) $contact['id'] ); ?>><?php echo esc_html( $contact['name'] ); ?></option>
						<?php endif; ?>
					<?php endforeach; ?>
				</select>
				<p class="description" id="hatnch-default-contact-help"><?php echo esc_html__( 'Receives every visitor with Direct routing, and steps in if Round robin cannot rotate.', 'hatnikotni-chat' ); ?></p>
			</div>
		</section>
		<section class="hatnch-panel">
			<?php self::render_switch( 'purpose_routing_enabled', ! empty( $settings['purpose_routing_enabled'] ), __( 'Let visitors choose a topic', 'hatnikotni-chat' ), __( 'The button opens a short list of topics, and each topic goes to the contacts with the matching role.', 'hatnikotni-chat' ), 'hatnch-topic-fields' ); ?>
			<div id="hatnch-topic-fields" class="hatnch-dependent">
				<h3><?php echo esc_html__( 'Who receives each topic', 'hatnikotni-chat' ); ?></h3>
				<p class="description"><?php echo esc_html__( 'The active contacts with each role are shown in brackets. To give a contact a role, edit the contact under Contacts. If no active contact has the role, the routing method above chooses the contact. If every topic is hidden, the button opens WhatsApp directly.', 'hatnikotni-chat' ); ?></p>
				<?php foreach ( $topics as $topic => $topic_name ) : ?>
					<div class="hatnch-setting hatnch-setting--inline">
						<label for="hatnch-purpose-<?php echo esc_attr( $topic ); ?>"><?php echo esc_html( $topic_name ); ?></label>
						<select id="hatnch-purpose-<?php echo esc_attr( $topic ); ?>" name="purpose_roles[<?php echo esc_attr( $topic ); ?>]">
							<?php foreach ( $roles as $role => $role_name ) : ?>
								<option value="<?php echo esc_attr( $role ); ?>" <?php selected( $topic_map[ $topic ] ?? '', $role ); ?>><?php echo esc_html( $role_name ); ?></option>
							<?php endforeach; ?>
							<option value="<?php echo esc_attr( HATNCH_Routing::PURPOSE_HIDDEN ); ?>" <?php selected( $topic_map[ $topic ] ?? '', HATNCH_Routing::PURPOSE_HIDDEN ); ?>><?php echo esc_html__( 'Do not show this topic', 'hatnikotni-chat' ); ?></option>
						</select>
					</div>
				<?php endforeach; ?>
				<div class="hatnch-setting">
					<label for="hatnch-support-email"><?php echo esc_html__( 'Support Email', 'hatnikotni-chat' ); ?></label>
					<input id="hatnch-support-email" name="support_email" type="email" maxlength="254" aria-describedby="hatnch-support-help" value="<?php echo esc_attr( $settings['support_email'] ?? '' ); ?>">
				</div>
				<div class="hatnch-setting">
					<label for="hatnch-support-url"><?php echo esc_html__( 'Support Page URL', 'hatnikotni-chat' ); ?></label>
					<input id="hatnch-support-url" name="support_url" type="url" maxlength="2048" aria-describedby="hatnch-support-help" value="<?php echo esc_attr( $settings['support_url'] ?? '' ); ?>" placeholder="https://example.com/contact/">
					<p class="description" id="hatnch-support-help"><?php echo esc_html__( 'Optional. Shown below the topics for complex matters. If both are filled in, only the page is shown.', 'hatnikotni-chat' ); ?></p>
				</div>
			</div>
		</section>
		<?php
		self::render_routing_failures();
	}

	/** Show the failure counter, open only when there is something to read. */
	private static function render_routing_failures(): void {
		$failures = HATNCH_Routing::failure_summary();
		$format   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<details class="hatnch-panel hatnch-disclosure"<?php echo 0 === $failures['total'] ? '' : ' open'; ?>>
			<summary><?php echo esc_html__( 'Routing failures', 'hatnikotni-chat' ); ?> <span class="hatnch-count-badge"><?php echo esc_html( number_format_i18n( $failures['total'] ) ); ?></span></summary>
			<?php if ( 0 === $failures['total'] ) : ?>
				<p><?php echo esc_html__( 'None recorded.', 'hatnikotni-chat' ); ?></p>
			<?php else : ?>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of failures, 2: date and time of the first failure, 3: date and time of the latest failure. */
							__( '%1$d recorded since %2$s. Latest: %3$s.', 'hatnikotni-chat' ),
							$failures['total'],
							wp_date( $format, $failures['first_at'] ),
							wp_date( $format, $failures['last_at'] )
						)
					);
					?>
				</p>
				<ul class="hatnch-failure-list">
					<?php foreach ( $failures['reasons'] as $reason => $count ) : ?>
						<li><?php echo esc_html( self::failure_reason_label( $reason ) . ': ' . number_format_i18n( $count ) ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p class="description"><?php echo esc_html__( 'Counts only, with no visitor data. When Round Robin cannot update its rotation, visitors still reach a contact: the default contact if it is active, otherwise the first active contact.', 'hatnikotni-chat' ); ?></p>
		</details>
		<?php
	}

	/** Picture of what visitors see; the script keeps it in step with the form. */
	private static function render_preview( array $settings ): void {
		$title = trim( (string) ( $settings['greeting_title'] ?? '' ) );
		$text  = trim( (string) ( $settings['greeting_text'] ?? '' ) );
		?>
		<aside class="hatnch-preview" data-hatnch-preview aria-hidden="true">
			<p class="hatnch-preview__title"><?php echo esc_html__( 'Preview', 'hatnikotni-chat' ); ?></p>
			<div class="hatnch-preview__site<?php echo empty( $settings['enabled'] ) ? ' is-off' : ''; ?><?php echo 'left' === ( $settings['button_position'] ?? 'right' ) ? ' is-left' : ''; ?>">
				<div class="hatnch-preview__lines"><i></i><i></i><i></i><i></i></div>
				<p class="hatnch-preview__off"><?php echo esc_html__( 'Button is off', 'hatnikotni-chat' ); ?></p>
				<div class="hatnch-preview__card"<?php echo empty( $settings['greeting_enabled'] ) ? ' hidden' : ''; ?>>
					<strong data-hatnch-text="greeting_title" data-hatnch-fallback="<?php echo esc_attr__( 'Got a question?', 'hatnikotni-chat' ); ?>"><?php echo esc_html( '' !== $title ? $title : __( 'Got a question?', 'hatnikotni-chat' ) ); ?></strong>
					<span data-hatnch-text="greeting_text" data-hatnch-fallback="<?php echo esc_attr__( 'Chat with our team on WhatsApp.', 'hatnikotni-chat' ); ?>"><?php echo esc_html( '' !== $text ? $text : __( 'Chat with our team on WhatsApp.', 'hatnikotni-chat' ) ); ?></span>
					<span class="hatnch-preview__cta"><?php echo esc_html__( 'Start a WhatsApp chat', 'hatnikotni-chat' ); ?></span>
				</div>
				<div class="hatnch-preview__button">
					<span class="hatnch-preview__label" data-hatnch-text="button_label" data-hatnch-fallback="<?php echo esc_attr__( 'Contact Us', 'hatnikotni-chat' ); ?>"<?php echo array_key_exists( 'button_show_label', $settings ) && empty( $settings['button_show_label'] ) ? ' hidden' : ''; ?>><?php echo esc_html( '' !== (string) ( $settings['button_label'] ?? '' ) ? $settings['button_label'] : __( 'Contact Us', 'hatnikotni-chat' ) ); ?></span>
					<span class="hatnch-preview__bubble"><svg viewBox="0 0 24 24" focusable="false"><path fill-rule="evenodd" d="M5.5 3h13A3.5 3.5 0 0 1 22 6.5v8a3.5 3.5 0 0 1-3.5 3.5H11l-4.27 3.56A.75.75 0 0 1 5.5 21v-3A3.5 3.5 0 0 1 2 14.5v-8A3.5 3.5 0 0 1 5.5 3ZM7 7.5a1 1 0 0 0 0 2h10a1 1 0 0 0 0-2H7Zm0 4a1 1 0 0 0 0 2h6a1 1 0 0 0 0-2H7Z"/></svg></span>
				</div>
			</div>
			<p class="hatnch-preview__title"><?php echo esc_html__( 'In WhatsApp', 'hatnikotni-chat' ); ?></p>
			<div class="hatnch-preview__chat"><span data-hatnch-text="default_message" data-hatnch-fallback="<?php echo esc_attr__( 'No message. The chat opens empty.', 'hatnikotni-chat' ); ?>"><?php echo esc_html( '' !== (string) ( $settings['default_message'] ?? '' ) ? $settings['default_message'] : __( 'No message. The chat opens empty.', 'hatnikotni-chat' ) ); ?></span></div>
		</aside>
		<?php
	}

	public static function save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'hatnikotni-chat' ) );
		}

		check_admin_referer( 'hatnch_save_settings', 'hatnch_nonce' );

		$contact_id = isset( $_POST['default_contact'] ) ? absint( $_POST['default_contact'] ) : 0;
		$contact    = $contact_id > 0 ? HATNCH_Contacts::get( $contact_id ) : null;
		$method     = isset( $_POST['routing_method'] ) ? sanitize_key( wp_unslash( $_POST['routing_method'] ) ) : 'direct';

		if ( ! in_array( $method, array( 'direct', 'random', 'round_robin' ), true ) ) {
			$method = 'direct';
		}

		$settings = array(
			'enabled'                 => isset( $_POST['enabled'] ),
			'default_contact'         => $contact && 1 === (int) $contact['status'] ? $contact_id : 0,
			'default_message'         => isset( $_POST['default_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['default_message'] ) ) : '',
			'button_label'            => isset( $_POST['button_label'] ) ? sanitize_text_field( wp_unslash( $_POST['button_label'] ) ) : 'Contact Us',
			'button_show_label'       => isset( $_POST['button_show_label'] ),
			'button_position'         => isset( $_POST['button_position'] ) && 'left' === sanitize_key( wp_unslash( $_POST['button_position'] ) ) ? 'left' : 'right',
			'show_desktop'            => isset( $_POST['show_desktop'] ),
			'show_mobile'             => isset( $_POST['show_mobile'] ),
			'greeting_enabled'        => isset( $_POST['greeting_enabled'] ),
			'greeting_title'          => isset( $_POST['greeting_title'] ) ? self::limit_text( sanitize_text_field( wp_unslash( $_POST['greeting_title'] ) ), 60 ) : '',
			'greeting_text'           => isset( $_POST['greeting_text'] ) ? self::limit_text( sanitize_text_field( wp_unslash( $_POST['greeting_text'] ) ), 160 ) : '',
			'greeting_delay'          => isset( $_POST['greeting_delay'] ) ? min( 60, absint( $_POST['greeting_delay'] ) ) : 5,
			'routing_method'          => $method,
			'purpose_routing_enabled' => isset( $_POST['purpose_routing_enabled'] ),
			'purpose_roles'           => array(),
			'purpose_roles_reviewed'  => true,
			'support_email'           => isset( $_POST['support_email'] ) ? sanitize_email( wp_unslash( $_POST['support_email'] ) ) : '',
			'support_url'             => isset( $_POST['support_url'] ) ? esc_url_raw( wp_unslash( $_POST['support_url'] ), array( 'http', 'https' ) ) : '',
		);

		foreach ( array_keys( HATNCH_Settings::OFFSETS ) as $offset ) {
			$settings[ $offset ] = HATNCH_Settings::sanitize_offset( $offset, isset( $_POST[ $offset ] ) ? sanitize_text_field( wp_unslash( $_POST[ $offset ] ) ) : null );
		}

		$allowed_roles = array( 'general_enquiries', 'business_support', 'partnerships', HATNCH_Routing::PURPOSE_HIDDEN );
		$posted_routes = isset( $_POST['purpose_roles'] ) && is_array( $_POST['purpose_roles'] )
			? map_deep( wp_unslash( $_POST['purpose_roles'] ), 'sanitize_key' )
			: array();
		foreach ( self::purpose_role_map( HATNCH_Settings::all() ) as $purpose_id => $current_role ) {
			$settings['purpose_roles'][ $purpose_id ] = self::sanitize_purpose_role(
				$posted_routes[ $purpose_id ] ?? '',
				$allowed_roles,
				$current_role
			);
		}
		update_option( 'hatnch_settings', $settings, false );

		$active_tab = isset( $_POST['active_tab'] ) ? sanitize_key( wp_unslash( $_POST['active_tab'] ) ) : 'setup';
		if ( ! in_array( $active_tab, array( 'setup', 'message', 'routing', 'integrations' ), true ) ) {
			$active_tab = 'setup';
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'hatnch',
					'updated' => '1',
					'tab'     => $active_tab,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Purpose-to-role map shown in the form: saved choices over the routing defaults.
	 *
	 * Before 0.1.32, the first save stored General Enquiries for every purpose
	 * without the administrator choosing it. While purpose routing is off, that
	 * untouched map is treated as unset, so the real defaults are offered.
	 *
	 * @param array $settings Plugin settings.
	 * @return array<string,string>
	 */
	private static function purpose_role_map( array $settings ): array {
		$saved = is_array( $settings['purpose_roles'] ?? null ) ? $settings['purpose_roles'] : array();

		if ( empty( $settings['purpose_roles_reviewed'] ) && empty( $settings['purpose_routing_enabled'] ) && array( 'general_enquiries' ) === array_values( array_unique( $saved ) ) ) {
			$saved = array();
		}

		$routes = HATNCH_Routing::default_purpose_roles();
		$map    = array();
		foreach ( HATNCH_Routing::PURPOSE_ROLES as $purpose => $built_in ) {
			$map[ $purpose ] = $built_in;
			if ( HATNCH_Routing::PURPOSE_HIDDEN === ( $saved[ $purpose ] ?? '' ) ) {
				$map[ $purpose ] = HATNCH_Routing::PURPOSE_HIDDEN;
				continue;
			}
			foreach ( array( $saved[ $purpose ] ?? '', $routes[ $purpose ] ?? '' ) as $role ) {
				if ( in_array( $role, HATNCH_Routing::PURPOSE_ROLES, true ) ) {
					$map[ $purpose ] = $role;
					break;
				}
			}
		}

		return $map;
	}

	/**
	 * Role name followed by the active contacts who hold it.
	 *
	 * @param string $role_name Translated role name.
	 * @param string $role      Role identifier.
	 * @param array  $contacts  All contacts.
	 */
	private static function role_with_contacts( string $role_name, string $role, array $contacts ): string {
		$names = array();
		foreach ( $contacts as $contact ) {
			if ( 1 === (int) $contact['status'] && $role === $contact['role'] ) {
				$names[] = $contact['name'];
			}
		}

		return sprintf(
			/* translators: 1: contact role, 2: names of the active contacts with that role. */
			__( '%1$s (%2$s)', 'hatnikotni-chat' ),
			$role_name,
			$names ? implode( ', ', $names ) : __( 'no contact yet, follows the routing method', 'hatnikotni-chat' )
		);
	}

	/**
	 * Human-readable label for a routing failure reason.
	 */
	private static function failure_reason_label( string $reason ): string {
		$labels = array(
			'lock_unavailable'    => __( 'Rotation lock unavailable', 'hatnikotni-chat' ),
			'state_read_failed'   => __( 'Rotation state could not be read', 'hatnikotni-chat' ),
			'state_write_failed'  => __( 'Rotation state could not be saved', 'hatnikotni-chat' ),
			'state_verify_failed' => __( 'Saved rotation state did not verify', 'hatnikotni-chat' ),
			'no_contact'          => __( 'No active contact available', 'hatnikotni-chat' ),
		);

		return $labels[ $reason ] ?? $reason;
	}

	/**
	 * Truncates sanitized text to a character limit, multibyte-safe where available.
	 */
	private static function limit_text( string $value, int $limit ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $limit, 'UTF-8' );
		}

		return substr( $value, 0, $limit );
	}

	/**
	 * Return an allowed purpose role, or the current role when the value is missing or invalid.
	 *
	 * @param mixed    $candidate     Submitted role value.
	 * @param string[] $allowed_roles Allowed role identifiers.
	 * @param string   $current_role  Role to keep otherwise.
	 */
	private static function sanitize_purpose_role( $candidate, array $allowed_roles, string $current_role ): string {
		if ( ! is_scalar( $candidate ) ) {
			return $current_role;
		}

		$role = sanitize_key( (string) $candidate );
		return in_array( $role, $allowed_roles, true ) ? $role : $current_role;
	}

	public static function render_contacts(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'hatnikotni-chat' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only edit-form selector; mutations require a separate nonce-protected POST.
		$edit_id            = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$editing            = $edit_id ? HATNCH_Contacts::get( $edit_id ) : null;
		$contacts           = HATNCH_Contacts::get_all();
		$default_contact_id = absint( HATNCH_Settings::get( 'default_contact', 0 ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only form selector; mutations require a separate nonce-protected POST.
		$is_new = isset( $_GET['action'] ) && 'new' === sanitize_key( wp_unslash( $_GET['action'] ) );
		?>
		<?php self::open_workspace( 'contacts' ); ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice flag. ?>
			<?php if ( isset( $_GET['updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible">
					<p>
						<?php echo esc_html__( 'Contact saved.', 'hatnikotni-chat' ); ?>
						<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice flag. ?>
						<?php if ( isset( $_GET['default_set'] ) ) : ?>
							<?php echo esc_html__( 'It is now the Default Contact, because it is the only active contact.', 'hatnikotni-chat' ); ?>
						<?php endif; ?>
					</p>
				</div>
			<?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice flag. ?>
			<?php if ( isset( $_GET['default_changed'] ) ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php echo esc_html__( 'Default Contact updated. Direct routing will use this active contact. Analytics history was not changed.', 'hatnikotni-chat' ); ?></p>
				</div>
			<?php endif; ?>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only error status, allow-listed below. ?>
			<?php $contact_error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : ''; ?>
			<?php $form_errors = self::contact_form_errors(); ?>
			<?php if ( isset( $form_errors[ $contact_error ] ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $form_errors[ $contact_error ]['message'] ); ?></p></div>
			<?php endif; ?>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result flag. ?>
			<?php if ( isset( $_GET['deleted'] ) ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php echo esc_html__( 'Contact deleted. Historical analytics events were retained without contact identification.', 'hatnikotni-chat' ); ?></p>
				</div>
			<?php endif; ?>
			<?php if ( 'delete_failed' === $contact_error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html__( 'The contact could not be deleted. Analytics data was left intact.', 'hatnikotni-chat' ); ?></p></div>
			<?php elseif ( 'contact_not_found' === $contact_error ) : ?>
				<div class="notice notice-warning"><p><?php echo esc_html__( 'The contact no longer exists.', 'hatnikotni-chat' ); ?></p></div>
			<?php elseif ( 'default_contact_cannot_deactivate' === $contact_error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html__( 'The Default Contact cannot be deactivated. Select another active Default Contact first.', 'hatnikotni-chat' ); ?></p></div>
			<?php elseif ( 'contact_status_failed' === $contact_error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html__( 'The contact status could not be updated.', 'hatnikotni-chat' ); ?></p></div>
			<?php elseif ( 'default_contact_required' === $contact_error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html__( 'Choose another active Default Contact before deleting or deactivating this contact.', 'hatnikotni-chat' ); ?></p></div>
			<?php elseif ( 'default_contact_failed' === $contact_error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html__( 'The Default Contact could not be changed.', 'hatnikotni-chat' ); ?></p></div>
			<?php endif; ?>

			<?php if ( $editing || $is_new ) : ?>
				<?php self::render_contact_form( $editing, $contact_error, $default_contact_id ); ?>
			<?php else : ?>
				<?php self::render_contact_list( $contacts, $default_contact_id ); ?>
			<?php endif; ?>
		<?php
		self::close_workspace();
	}

	/**
	 * Contact list, or a first step when there is none.
	 *
	 * @param array $contacts   All contacts.
	 * @param int   $default_id ID of the Default Contact.
	 */
	private static function render_contact_list( array $contacts, int $default_id ): void {
		$new_url = admin_url( 'admin.php?page=hatnch-contacts&action=new' );
		$roles   = self::role_labels();
		?>
		<div class="hatnch-heading-row">
			<?php self::render_heading( __( 'Contacts', 'hatnikotni-chat' ), __( 'The people or teams who receive WhatsApp enquiries.', 'hatnikotni-chat' ) ); ?>
			<?php if ( ! empty( $contacts ) ) : ?>
				<a href="<?php echo esc_url( $new_url ); ?>" class="button button-primary"><?php echo esc_html__( 'Add Contact', 'hatnikotni-chat' ); ?></a>
			<?php endif; ?>
		</div>
		<?php if ( empty( $contacts ) ) : ?>
			<section class="hatnch-panel hatnch-empty">
				<span class="dashicons dashicons-groups" aria-hidden="true"></span>
				<h3><?php echo esc_html__( 'No contacts yet.', 'hatnikotni-chat' ); ?></h3>
				<p><?php echo esc_html__( 'Add the first WhatsApp number. The button appears on your site once somebody can receive visitors.', 'hatnikotni-chat' ); ?></p>
				<a href="<?php echo esc_url( $new_url ); ?>" class="button button-primary"><?php echo esc_html__( 'Add Contact', 'hatnikotni-chat' ); ?></a>
			</section>
			<?php
			return;
		endif;
		?>
		<section class="hatnch-panel hatnch-panel--flush">
			<table class="hatnch-contacts">
				<caption class="screen-reader-text"><?php echo esc_html__( 'Contact list', 'hatnikotni-chat' ); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php echo esc_html__( 'Name', 'hatnikotni-chat' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Phone', 'hatnikotni-chat' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Role', 'hatnikotni-chat' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Status', 'hatnikotni-chat' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php echo esc_html__( 'Actions', 'hatnikotni-chat' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $contacts as $contact ) : ?>
						<?php
						$is_active   = 1 === (int) $contact['status'];
						$phone_check = HATNCH_Contacts::parse_phone( (string) $contact['phone'] );
						?>
						<tr<?php echo $is_active ? '' : ' class="is-inactive"'; ?>>
							<th scope="row">
								<span class="hatnch-avatar" aria-hidden="true"><?php echo esc_html( self::initial( (string) $contact['name'] ) ); ?></span>
								<span class="hatnch-contacts__name">
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=hatnch-contacts&edit=' . absint( $contact['id'] ) ) ); ?>"><?php echo esc_html( $contact['name'] ); ?></a>
									<?php if ( absint( $contact['id'] ) === $default_id ) : ?>
										<span class="hatnch-default-badge"><?php echo esc_html__( 'Default', 'hatnikotni-chat' ); ?></span>
									<?php endif; ?>
									<?php if ( ! empty( $contact['description'] ) ) : ?>
										<small><?php echo esc_html( $contact['description'] ); ?></small>
									<?php endif; ?>
								</span>
							</th>
							<td data-label="<?php echo esc_attr__( 'Phone', 'hatnikotni-chat' ); ?>">
								<span class="hatnch-phone"><?php echo esc_html( $contact['phone'] ); ?></span>
								<?php if ( is_wp_error( $phone_check ) ) : ?>
									<span class="hatnch-field-error"><?php echo esc_html( $phone_check->get_error_message() ); ?></span>
								<?php else : ?>
									<a class="hatnch-test-number" href="<?php echo esc_url( HATNCH_WhatsApp::build_url( $phone_check ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Test this number', 'hatnikotni-chat' ); ?><span class="screen-reader-text"> <?php echo esc_html( $contact['name'] ); ?></span></a>
								<?php endif; ?>
							</td>
							<td data-label="<?php echo esc_attr__( 'Role', 'hatnikotni-chat' ); ?>">
								<?php if ( '' === (string) $contact['role'] ) : ?>
									<span class="hatnch-muted"><?php echo esc_html__( 'Unassigned', 'hatnikotni-chat' ); ?></span>
								<?php else : ?>
									<?php echo esc_html( $roles[ $contact['role'] ] ?? $contact['role'] ); ?>
								<?php endif; ?>
							</td>
							<td data-label="<?php echo esc_attr__( 'Status', 'hatnikotni-chat' ); ?>"><span class="hatnch-status-badge <?php echo $is_active ? 'is-active' : 'is-inactive'; ?>"><?php echo $is_active ? esc_html__( 'Active', 'hatnikotni-chat' ) : esc_html__( 'Inactive', 'hatnikotni-chat' ); ?></span></td>
							<td class="hatnch-contacts__actions"><?php self::render_contact_actions( $contact, $default_id ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
		<p class="hatnch-note"><?php echo esc_html__( 'Inactive contacts keep their analytics history and can be activated again. To deactivate or delete the Default Contact, choose another default first.', 'hatnikotni-chat' ); ?></p>
		<?php
	}

	/** First letter of a name, for the avatar. */
	private static function initial( string $name ): string {
		$name = trim( $name );
		return function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $name, 0, 1, 'UTF-8' ), 'UTF-8' ) : strtoupper( substr( $name, 0, 1 ) );
	}

	/** Edit link and the less frequent actions of one contact. */
	private static function render_contact_actions( array $contact, int $default_id ): void {
		$id        = absint( $contact['id'] );
		$is_active = 1 === (int) $contact['status'];
		?>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=hatnch-contacts&edit=' . $id ) ); ?>"><?php echo esc_html__( 'Edit', 'hatnikotni-chat' ); ?><span class="screen-reader-text"> <?php echo esc_html( $contact['name'] ); ?></span></a>
		<?php
		if ( $id === $default_id ) {
			return;
		}
		$set_default_confirmation = sprintf(
			/* translators: %1$s: contact name. */
			__( 'Set %1$s as the Default Contact? New Direct-routing interactions will go to %1$s. The previous Default Contact will remain active.', 'hatnikotni-chat' ),
			$contact['name']
		);
		$delete_confirmation = __( 'Permanently delete this contact? This cannot be undone. Historical analytics events will be retained but anonymized for this contact.', 'hatnikotni-chat' );
		?>
		<details class="hatnch-menu">
			<summary class="button"><svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true" focusable="false"><path d="M4 8.2a1.8 1.8 0 1 1 0 3.6 1.8 1.8 0 0 1 0-3.6Zm6 0a1.8 1.8 0 1 1 0 3.6 1.8 1.8 0 0 1 0-3.6Zm6 0a1.8 1.8 0 1 1 0 3.6 1.8 1.8 0 0 1 0-3.6Z"/></svg><span class="screen-reader-text">
				<?php
				/* translators: %s: contact name. */
				echo esc_html( sprintf( __( 'More actions for %s', 'hatnikotni-chat' ), $contact['name'] ) );
				?>
			</span></summary>
			<div class="hatnch-menu__items">
				<?php if ( $is_active ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(<?php echo esc_attr( wp_json_encode( $set_default_confirmation ) ); ?>);">
						<input type="hidden" name="action" value="hatnch_set_default_contact">
						<input type="hidden" name="contact_id" value="<?php echo esc_attr( (string) $id ); ?>">
						<?php wp_nonce_field( 'hatnch_set_default_contact_' . $id, 'hatnch_default_nonce' ); ?>
						<button type="submit"><?php echo esc_html__( 'Set as Default', 'hatnikotni-chat' ); ?></button>
					</form>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="hatnch_toggle_contact">
					<input type="hidden" name="contact_id" value="<?php echo esc_attr( (string) $id ); ?>">
					<?php wp_nonce_field( 'hatnch_toggle_contact_' . $id, 'hatnch_toggle_nonce' ); ?>
					<button type="submit"><?php echo $is_active ? esc_html__( 'Deactivate', 'hatnikotni-chat' ) : esc_html__( 'Activate', 'hatnikotni-chat' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(<?php echo esc_attr( wp_json_encode( $delete_confirmation ) ); ?>);">
					<input type="hidden" name="action" value="hatnch_delete_contact">
					<input type="hidden" name="contact_id" value="<?php echo esc_attr( (string) $id ); ?>">
					<?php wp_nonce_field( 'hatnch_delete_contact_' . $id, 'hatnch_delete_nonce' ); ?>
					<button type="submit" class="is-destructive"><?php echo esc_html__( 'Delete', 'hatnikotni-chat' ); ?></button>
				</form>
			</div>
		</details>
		<?php
	}

	/**
	 * Errors that belong to the contact form, with the field each one is about.
	 *
	 * @return array<string,array{field:string,message:string}>
	 */
	private static function contact_form_errors(): array {
		return array(
			'missing_name'         => array(
				'field'   => 'name',
				'message' => __( 'Contact name is required.', 'hatnikotni-chat' ),
			),
			'name_too_long'        => array(
				'field'   => 'name',
				'message' => __( 'Contact name must be 100 characters or fewer.', 'hatnikotni-chat' ),
			),
			'phone_country_code'   => array(
				'field'   => 'phone',
				'message' => __( 'Start the number with its country code. For example, a Malaysian number 012-345 6789 becomes 60123456789.', 'hatnikotni-chat' ),
			),
			'invalid_phone'        => array(
				'field'   => 'phone',
				'message' => __( 'Enter a valid WhatsApp number with its country code: 8 to 15 digits. Spaces, hyphens and + are allowed.', 'hatnikotni-chat' ),
			),
			'role_too_long'        => array(
				'field'   => 'role',
				'message' => __( 'Contact role must be 100 characters or fewer.', 'hatnikotni-chat' ),
			),
			'description_too_long' => array(
				'field'   => 'description',
				'message' => __( 'Contact description must be 255 characters or fewer.', 'hatnikotni-chat' ),
			),
			'db_update_failed'     => array(
				'field'   => '',
				'message' => __( 'The contact could not be updated.', 'hatnikotni-chat' ),
			),
			'db_insert_failed'     => array(
				'field'   => '',
				'message' => __( 'The contact could not be created.', 'hatnikotni-chat' ),
			),
		);
	}

	/** Key of the short-lived copy of a rejected contact form, per administrator. */
	private static function contact_draft_key(): string {
		return 'hatnch_contact_draft_' . get_current_user_id();
	}

	/** Show the error for one contact form field, if it is the field that failed. */
	private static function render_field_error( string $field, string $error ): void {
		$errors = self::contact_form_errors();
		if ( isset( $errors[ $error ] ) && $field === $errors[ $error ]['field'] ) {
			printf( '<p class="hatnch-field-error" id="hatnch-%1$s-error">%2$s</p>', esc_attr( $field ), esc_html( $errors[ $error ]['message'] ) );
		}
	}

	private static function render_contact_form( ?array $contact, string $error, int $default_id ): void {
		$contact = $contact ?? array(
			'id'          => 0,
			'name'        => '',
			'phone'       => '',
			'role'        => '',
			'description' => '',
			'status'      => 1,
			'weight'      => 1,
			'sort_order'  => 0,
		);

		// After a rejected save, show what the administrator typed instead of an empty form.
		$draft = get_transient( self::contact_draft_key() );
		if ( is_array( $draft ) ) {
			delete_transient( self::contact_draft_key() );
			if ( '' !== $error && absint( $draft['id'] ?? 0 ) === absint( $contact['id'] ) ) {
				$contact = array_merge( $contact, $draft );
			}
		}
		$form_errors   = self::contact_form_errors();
		$invalid_field = $form_errors[ $error ]['field'] ?? '';
		$list_url      = admin_url( 'admin.php?page=hatnch-contacts' );
		$is_default    = $contact['id'] && absint( $contact['id'] ) === $default_id;
		$roles         = self::role_labels();
		// Keep a role stored by an extension or an older version instead of clearing it on save.
		if ( '' !== (string) $contact['role'] && ! isset( $roles[ $contact['role'] ] ) ) {
			$roles[ $contact['role'] ] = $contact['role'];
		}
		?>
		<a class="hatnch-back" href="<?php echo esc_url( $list_url ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><?php echo esc_html__( 'All contacts', 'hatnikotni-chat' ); ?></a>
		<?php self::render_heading( $contact['id'] ? __( 'Edit Contact', 'hatnikotni-chat' ) : __( 'Add Contact', 'hatnikotni-chat' ), __( 'Fields marked * are required.', 'hatnikotni-chat' ) ); ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hatnch-contact-form" data-hatnch-settings>
			<input type="hidden" name="action" value="hatnch_save_contact">
			<input type="hidden" name="id" value="<?php echo esc_attr( $contact['id'] ); ?>">
			<?php wp_nonce_field( 'hatnch_save_contact', 'hatnch_nonce' ); ?>
			<section class="hatnch-panel">
				<div class="hatnch-setting">
					<label for="hatnch-name"><?php echo esc_html__( 'Name', 'hatnikotni-chat' ); ?> <span aria-hidden="true">*</span></label>
					<input id="hatnch-name" name="name" type="text" maxlength="100" required autocomplete="off" value="<?php echo esc_attr( $contact['name'] ); ?>"<?php echo 'name' === $invalid_field ? ' aria-invalid="true" aria-describedby="hatnch-name-error"' : ''; ?>>
					<?php self::render_field_error( 'name', $error ); ?>
				</div>
				<div class="hatnch-setting">
					<label for="hatnch-phone"><?php echo esc_html__( 'WhatsApp Number', 'hatnikotni-chat' ); ?> <span aria-hidden="true">*</span></label>
					<input id="hatnch-phone" name="phone" type="tel" maxlength="40" inputmode="tel" placeholder="<?php echo esc_attr__( '601234567890', 'hatnikotni-chat' ); ?>" required autocomplete="off" value="<?php echo esc_attr( $contact['phone'] ); ?>" aria-describedby="hatnch-phone-help<?php echo 'phone' === $invalid_field ? ' hatnch-phone-error' : ''; ?>"<?php echo 'phone' === $invalid_field ? ' aria-invalid="true"' : ''; ?>>
					<?php self::render_field_error( 'phone', $error ); ?>
					<p class="description" id="hatnch-phone-help"><?php echo esc_html__( 'Include the country code. Spaces, hyphens and + are fine.', 'hatnikotni-chat' ); ?></p>
				</div>
				<?php if ( $is_default ) : ?>
					<input type="hidden" name="status" value="1">
					<p class="description"><?php echo esc_html__( 'This is the Default Contact, so it stays active.', 'hatnikotni-chat' ); ?></p>
				<?php else : ?>
					<?php self::render_switch( 'status', 1 === (int) $contact['status'], __( 'Active contact', 'hatnikotni-chat' ), __( 'Only active contacts receive visitors.', 'hatnikotni-chat' ) ); ?>
				<?php endif; ?>
			</section>
			<section class="hatnch-panel">
				<h3><?php echo esc_html__( 'Optional', 'hatnikotni-chat' ); ?></h3>
				<div class="hatnch-setting">
					<label for="hatnch-role"><?php echo esc_html__( 'Role', 'hatnikotni-chat' ); ?></label>
					<select id="hatnch-role" name="role" aria-describedby="hatnch-role-help">
						<option value=""><?php echo esc_html__( 'Unassigned', 'hatnikotni-chat' ); ?></option>
						<?php foreach ( $roles as $role => $role_name ) : ?>
							<option value="<?php echo esc_attr( $role ); ?>" <?php selected( $contact['role'], $role ); ?>><?php echo esc_html( $role_name ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description" id="hatnch-role-help"><?php echo esc_html__( 'Used when visitors choose a topic: the topic goes to active contacts with this role.', 'hatnikotni-chat' ); ?></p>
				</div>
				<div class="hatnch-setting">
					<label for="hatnch-description"><?php echo esc_html__( 'Description', 'hatnikotni-chat' ); ?></label>
					<input id="hatnch-description" name="description" type="text" maxlength="255" placeholder="<?php echo esc_attr__( 'Short internal note about this contact.', 'hatnikotni-chat' ); ?>" value="<?php echo esc_attr( $contact['description'] ); ?>"<?php echo 'description' === $invalid_field ? ' aria-invalid="true" aria-describedby="hatnch-description-error"' : ''; ?>>
					<?php self::render_field_error( 'description', $error ); ?>
				</div>
				<div class="hatnch-setting">
					<label for="hatnch-sort-order"><?php echo esc_html__( 'Sort Order', 'hatnikotni-chat' ); ?></label>
					<input id="hatnch-sort-order" name="sort_order" type="number" min="0" aria-describedby="hatnch-sort-order-help" value="<?php echo esc_attr( $contact['sort_order'] ); ?>">
					<p class="description" id="hatnch-sort-order-help"><?php echo esc_html__( 'Lower numbers come first in the list and in Round robin.', 'hatnikotni-chat' ); ?></p>
				</div>
			</section>
			<div class="hatnch-savebar">
				<?php submit_button( $contact['id'] ? __( 'Update Contact', 'hatnikotni-chat' ) : __( 'Add Contact', 'hatnikotni-chat' ), 'primary', '', false ); ?>
				<a class="button" href="<?php echo esc_url( $list_url ); ?>"><?php echo esc_html__( 'Cancel', 'hatnikotni-chat' ); ?></a>
				<span class="hatnch-savebar__status" role="status" data-hatnch-unsaved="<?php echo esc_attr__( 'You have unsaved changes.', 'hatnikotni-chat' ); ?>"></span>
			</div>
		</form>
		<?php
	}

	public static function save_contact(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'hatnikotni-chat' ) );
		}
		check_admin_referer( 'hatnch_save_contact', 'hatnch_nonce' );

		$id       = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$settings = HATNCH_Settings::all();
		if ( $id > 0 && absint( $settings['default_contact'] ?? 0 ) === $id && ! isset( $_POST['status'] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&error=default_contact_cannot_deactivate' ) );
			exit;
		}
		$data = array(
			'name'        => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'phone'       => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
			'role'        => isset( $_POST['role'] ) ? sanitize_text_field( wp_unslash( $_POST['role'] ) ) : '',
			'description' => isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '',
			'status'      => isset( $_POST['status'] ) ? 1 : 0,
			'weight'      => isset( $_POST['weight'] ) ? absint( $_POST['weight'] ) : 1,
			'sort_order'  => isset( $_POST['sort_order'] ) ? absint( $_POST['sort_order'] ) : 0,
		);

		$result = HATNCH_Contacts::save( $data, $id );
		if ( is_wp_error( $result ) ) {
			set_transient( self::contact_draft_key(), array_merge( $data, array( 'id' => $id ) ), 5 * MINUTE_IN_SECONDS );
			$form = $id > 0 ? '&edit=' . $id : '&action=new';
			wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts' . $form . '&error=' . rawurlencode( $result->get_error_code() ) ) );
			exit;
		}

		$default_set = self::adopt_only_contact( $result ) ? '&default_set=1' : '';
		wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&updated=1' . $default_set ) );
		exit;
	}

	/**
	 * Make a contact the default when no usable default exists and nobody else is active.
	 *
	 * With a single active contact there is nothing to choose, and without a
	 * default, Direct routing reaches nobody. With several, the administrator decides.
	 *
	 * @param int $id Contact that was just saved or activated.
	 * @return bool True when the default changed.
	 */
	private static function adopt_only_contact( int $id ): bool {
		$active = HATNCH_Contacts::get_active();
		if ( 1 !== count( $active ) || (int) $active[0]['id'] !== $id ) {
			return false;
		}

		$settings = HATNCH_Settings::all();
		if ( absint( $settings['default_contact'] ?? 0 ) === $id ) {
			return false;
		}

		$settings['default_contact'] = $id;
		return update_option( 'hatnch_settings', $settings, false );
	}

	public static function delete_contact(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to delete contacts.', 'hatnikotni-chat' ), '', array( 'response' => 403 ) );
		}
		$id    = isset( $_POST['contact_id'] ) ? absint( $_POST['contact_id'] ) : 0;
		$nonce = isset( $_POST['hatnch_delete_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['hatnch_delete_nonce'] ) ) : '';
		if ( $id < 1 || ! wp_verify_nonce( $nonce, 'hatnch_delete_contact_' . $id ) ) {
			wp_die( esc_html__( 'Security check failed. Reload and try again.', 'hatnikotni-chat' ), '', array( 'response' => 403 ) );
		}
		if ( ! HATNCH_Contacts::get( $id ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&error=contact_not_found' ) );
			exit;
		}
		$settings = HATNCH_Settings::all();
		if ( absint( $settings['default_contact'] ?? 0 ) === $id ) {
			wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&error=default_contact_required' ) );
			exit;
		}
		if ( ! HATNCH_Contacts::delete_preserving_analytics( $id ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&error=delete_failed' ) );
			exit;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&deleted=1' ) );
		exit;
	}

	/** Assign an active contact as the Default Contact. */
	public static function set_default_contact(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change the Default Contact.', 'hatnikotni-chat' ), '', array( 'response' => 403 ) );
		}
		$id    = isset( $_POST['contact_id'] ) ? absint( $_POST['contact_id'] ) : 0;
		$nonce = isset( $_POST['hatnch_default_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['hatnch_default_nonce'] ) ) : '';
		if ( $id < 1 || ! wp_verify_nonce( $nonce, 'hatnch_set_default_contact_' . $id ) ) {
			wp_die( esc_html__( 'Security check failed. Reload and try again.', 'hatnikotni-chat' ), '', array( 'response' => 403 ) );
		}
		$contact = HATNCH_Contacts::get( $id );
		if ( ! $contact ) {
			wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&error=contact_not_found' ) );
			exit;
		}
		if ( 1 !== (int) $contact['status'] ) {
			wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&error=default_contact_failed' ) );
			exit;
		}
		$settings                    = HATNCH_Settings::all();
		$settings['default_contact'] = $id;
		$saved                       = update_option( 'hatnch_settings', $settings, false );
		if ( ! $saved && absint( HATNCH_Settings::get( 'default_contact', 0 ) ) !== $id ) {
			wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&error=default_contact_failed' ) );
			exit;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&default_changed=1' ) );
		exit;
	}

	public static function toggle_contact(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'hatnikotni-chat' ), '', array( 'response' => 403 ) );
		}

		$id    = isset( $_POST['contact_id'] ) ? absint( $_POST['contact_id'] ) : 0;
		$nonce = isset( $_POST['hatnch_toggle_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['hatnch_toggle_nonce'] ) ) : '';

		if ( $id < 1 || ! wp_verify_nonce( $nonce, 'hatnch_toggle_contact_' . $id ) ) {
			wp_die( esc_html__( 'Security check failed. Reload and try again.', 'hatnikotni-chat' ), '', array( 'response' => 403 ) );
		}

		$contact = HATNCH_Contacts::get( $id );
		if ( ! $contact ) {
			wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&error=contact_not_found' ) );
			exit;
		}

		$make_active = 1 !== (int) $contact['status'];
		$settings    = HATNCH_Settings::all();
		$is_default  = absint( $settings['default_contact'] ?? 0 ) === $id;

		if ( ! $make_active && $is_default ) {
			wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&error=default_contact_cannot_deactivate' ) );
			exit;
		}

		if ( ! HATNCH_Contacts::set_status( $id, $make_active ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&error=contact_status_failed' ) );
			exit;
		}

		$default_set = $make_active && self::adopt_only_contact( $id ) ? '&default_set=1' : '';
		wp_safe_redirect( admin_url( 'admin.php?page=hatnch-contacts&updated=1' . $default_set ) );
		exit;
	}
}
