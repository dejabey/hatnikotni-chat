<?php
/**
 * Plugin settings storage.
 *
 * @package Hatnikotni_Chat
 */

defined( 'ABSPATH' ) || exit;

final class HATNCH_Settings {

	private const OPTION_KEY = 'hatnch_settings';

	/** Distance of the floating button from the screen edges, in pixels: default and maximum. */
	public const OFFSETS = array(
		'offset_desktop_side'   => array( 20, 200 ),
		'offset_desktop_bottom' => array( 20, 400 ),
		'offset_phone_side'     => array( 16, 80 ),
		'offset_phone_bottom'   => array( 16, 300 ),
	);

	public static function install_defaults(): void {
		if ( false !== get_option( self::OPTION_KEY, false ) ) {
			return;
		}

		add_option(
			self::OPTION_KEY,
			array(
				'enabled'           => true,
				'default_contact'   => 0,
				'default_message'   => '',
				'button_label'      => 'Contact Us',
				'button_show_label' => true,
				'button_position'   => 'right',
				'show_desktop'      => true,
				'show_mobile'       => true,
				'greeting_enabled'  => false,
				'greeting_title'    => '',
				'greeting_text'     => '',
				'greeting_delay'    => 5,
				'routing_method'    => 'direct',
			)
		);
	}

	public static function get( string $key, mixed $fallback = null ): mixed {
		$settings = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $settings ) ) {
			return $fallback;
		}

		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $fallback;
	}

	/**
	 * Turn a submitted or stored offset into a safe pixel value. Anything but a number means the default.
	 *
	 * @param string $key   One of the OFFSETS keys.
	 * @param mixed  $value Submitted or stored value.
	 */
	public static function sanitize_offset( string $key, mixed $value ): int {
		list( $fallback, $maximum ) = self::OFFSETS[ $key ];

		return is_numeric( $value ) ? max( 0, min( $maximum, (int) $value ) ) : $fallback;
	}

	public static function all(): array {
		$settings = get_option( self::OPTION_KEY, array() );

		return is_array( $settings ) ? $settings : array();
	}
}
