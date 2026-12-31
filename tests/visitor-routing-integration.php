<?php
/**
 * WordPress + MySQL regression tests for the 0.1.32 UX fixes.
 *
 * Covers: no button without a recipient, complete pre-filled messages, the
 * contact form markup, phone number input, and purpose-role defaults.
 *
 * Disposable database only: it replaces the contacts and settings, then
 * restores them. No WhatsApp message is sent and no redirect is followed.
 *
 * Run with: wp eval-file tests/visitor-routing-integration.php
 *
 * @package Hatnikotni_Chat
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	fwrite( STDERR, "Run this test through WP-CLI.\n" );
	exit( 1 );
}

require_once ABSPATH . 'wp-admin/includes/admin.php';

global $wpdb;

$hatnch_expect = static function ( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
	echo 'PASS: ' . $message . "\n";
};
$hatnch_capture = static function ( callable $callback ): string {
	ob_start();
	$callback();
	return (string) ob_get_clean();
};
$hatnch_button  = static fn(): string => $hatnch_capture( array( 'HATNCH_WhatsApp', 'render_floating_button' ) );
$hatnch_set     = static function ( array $values ): void {
	update_option( 'hatnch_settings', array_merge( HATNCH_Settings::all(), $values ), false );
};
$hatnch_text    = static function ( string $url ): string {
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	return (string) ( $query['text'] ?? '' );
};
// Runs an admin-post handler and returns the redirect it asked for.
$hatnch_submit = static function ( string $handler, string $nonce_action, array $post ): string {
	$stop = static function ( $location ) {
		throw new RuntimeException( $location );
	};
	$_POST    = wp_slash( array_merge( array( 'hatnch_nonce' => wp_create_nonce( $nonce_action ) ), $post ) );
	$_REQUEST = $_POST;
	// Priority 1: before WP-CLI's own handler, which prints a backtrace.
	add_filter( 'wp_redirect', $stop, 1 );
	$location = '';
	try {
		HATNCH_Admin::$handler();
	} catch ( RuntimeException $redirect ) {
		$location = $redirect->getMessage();
	}
	remove_filter( 'wp_redirect', $stop, 1 );
	$_POST    = array();
	$_REQUEST = array();
	return $location;
};

$hatnch_table    = HATNCH_Contacts::table_name();
$hatnch_settings = HATNCH_Settings::all();
$hatnch_rows     = HATNCH_Contacts::get_all();
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $hatnch_table ) );
delete_option( 'hatnch_settings' );
HATNCH_Settings::install_defaults();
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'fields' => 'ID' ) )[0] );

// 1. Fresh install: nothing to click until somebody can receive the visitor.
$hatnch_expect( '' === $hatnch_button(), 'no floating button without a contact' );
$hatnch_expect( '' === do_shortcode( '[hatnikotni_chat]' ), 'no shortcode button without a contact' );
set_current_screen( 'plugins' );
$hatnch_expect( str_contains( $hatnch_capture( array( 'HATNCH_Admin', 'recipient_notice' ) ), 'action=new' ), 'administrator is told and linked to Add Contact' );

// 2. Rejected numbers explain themselves and keep the input.
$hatnch_location = $hatnch_submit( 'save_contact', 'hatnch_save_contact', array( 'name' => 'Aisyah', 'phone' => '012-345 6789', 'status' => '1' ) );
$hatnch_expect( str_contains( $hatnch_location, 'action=new' ) && str_contains( $hatnch_location, 'error=phone_country_code' ), 'local number is rejected back to the form' );
$_GET        = array( 'page' => 'hatnch-contacts', 'action' => 'new', 'error' => 'phone_country_code' );
$hatnch_page = $hatnch_capture( array( 'HATNCH_Admin', 'render_contacts' ) );
$hatnch_expect( str_contains( $hatnch_page, 'value="Aisyah"' ) && str_contains( $hatnch_page, 'value="012-345 6789"' ), 'rejected form keeps what was typed' );
$hatnch_expect( str_contains( $hatnch_page, 'id="hatnch-phone-error"' ) && str_contains( $hatnch_page, 'aria-invalid="true"' ), 'error is shown at the phone field' );
$hatnch_expect( ! str_contains( $hatnch_capture( array( 'HATNCH_Admin', 'render_contacts' ) ), 'Aisyah' ), 'rejected input is shown once only' );

// 3. The form markup is balanced and holds its own buttons.
$hatnch_expect( substr_count( $hatnch_page, '<div' ) === substr_count( $hatnch_page, '</div>' ), 'contact page div tags are balanced' );
$hatnch_expect( ! str_contains( $hatnch_page, 'hatnch-pane-integrations' ), 'settings panels are not inside the contact form' );
$_GET = array();

// 4. The first contact becomes the default; a second one changes nothing.
$hatnch_location = $hatnch_submit( 'save_contact', 'hatnch_save_contact', array( 'name' => 'Aisyah', 'phone' => '+60 12-345 6789', 'status' => '1', 'role' => 'general_enquiries' ) );
$hatnch_first    = HATNCH_Contacts::get_active()[0];
$hatnch_expect( '60123456789' === $hatnch_first['phone'], 'formatted number is stored as digits' );
$hatnch_expect( str_contains( $hatnch_location, 'default_set=1' ) && (int) $hatnch_first['id'] === HATNCH_Settings::get( 'default_contact' ), 'only active contact becomes the default' );
$hatnch_expect( str_contains( $hatnch_button(), 'hatnch-floating' ), 'button appears once a contact can receive visitors' );
$hatnch_submit( 'save_contact', 'hatnch_save_contact', array( 'name' => 'Chong', 'phone' => '60122222222', 'status' => '1', 'role' => 'business_support' ) );
$hatnch_expect( (int) $hatnch_first['id'] === HATNCH_Settings::get( 'default_contact' ), 'second contact does not replace the default' );
$hatnch_set( array( 'default_contact' => 0 ) );
$hatnch_expect( '' === $hatnch_button(), 'Direct routing without a default hides the button' );
$hatnch_set( array( 'routing_method' => 'round_robin' ) );
delete_option( 'hatnch_routing_state' );
$hatnch_expect( '' !== $hatnch_button() && false === get_option( 'hatnch_routing_state' ), 'rendering with Round Robin does not move the cursor' );
$hatnch_set( array( 'routing_method' => 'direct', 'purpose_routing_enabled' => true ) );
$hatnch_html = $hatnch_button();
$hatnch_expect( str_contains( $hatnch_html, 'hatnch_purpose=technical_question' ) && ! str_contains( $hatnch_html, 'hatnch_purpose=business_partnerships' ), 'topics that reach nobody are not offered' );
$hatnch_set( array( 'default_contact' => (int) $hatnch_first['id'], 'purpose_routing_enabled' => false ) );

// 4b. A hidden topic is not offered, and hiding all of them links the button to WhatsApp.
$hatnch_all_hidden = array_fill_keys( array_keys( HATNCH_Routing::PURPOSE_ROLES ), HATNCH_Routing::PURPOSE_HIDDEN );
$hatnch_set( array( 'purpose_routing_enabled' => true, 'purpose_roles' => array_merge( HATNCH_Routing::PURPOSE_ROLES, array( 'technical_question' => HATNCH_Routing::PURPOSE_HIDDEN ) ) ) );
$hatnch_html = $hatnch_button();
$hatnch_expect( ! str_contains( $hatnch_html, 'hatnch_purpose=technical_question' ) && 3 === substr_count( $hatnch_html, 'hatnch_purpose=' ), 'only the hidden topic is left out' );
$hatnch_set( array( 'purpose_roles' => $hatnch_all_hidden ) );
$hatnch_html = $hatnch_button();
$hatnch_expect( str_contains( $hatnch_html, 'hatnch_whatsapp_click' ) && ! str_contains( $hatnch_html, 'hatnch-purpose-panel' ), 'with every topic hidden the button links to WhatsApp' );
$hatnch_submit( 'save_settings', 'hatnch_save_settings', array( 'enabled' => '1', 'default_contact' => (string) $hatnch_first['id'], 'purpose_routing_enabled' => '1', 'purpose_roles' => $hatnch_all_hidden ) );
$hatnch_expect( $hatnch_all_hidden === HATNCH_Settings::get( 'purpose_roles' ) && 4 === preg_match_all( '/value="hatnch_hidden"\s+selected/', $hatnch_capture( array( 'HATNCH_Admin', 'render_general' ) ) ), 'hidden topics are saved and shown as hidden' );
$hatnch_submit( 'save_settings', 'hatnch_save_settings', array( 'enabled' => '1', 'default_contact' => (string) $hatnch_first['id'] ) );
$hatnch_expect( $hatnch_all_hidden === HATNCH_Settings::get( 'purpose_roles' ), 'a save without topic fields keeps hidden topics hidden' );
$hatnch_saved = HATNCH_Settings::all();
unset( $hatnch_saved['purpose_roles'], $hatnch_saved['purpose_roles_reviewed'] );
update_option( 'hatnch_settings', $hatnch_saved, false );

// 4c. Offsets: defaults add no markup, values are limited, and an empty field restores the default.
$hatnch_expect( ! str_contains( $hatnch_button(), '--hatnch-offset' ), 'default offsets add no inline style' );
$hatnch_offset_form = array( 'enabled' => '1', 'show_desktop' => '1', 'default_contact' => (string) $hatnch_first['id'] );
$hatnch_submit( 'save_settings', 'hatnch_save_settings', $hatnch_offset_form + array( 'offset_desktop_side' => '0', 'offset_desktop_bottom' => '90', 'offset_phone_side' => '9999', 'offset_phone_bottom' => '-5' ) );
$hatnch_expect( str_contains( $hatnch_button(), 'style="--hatnch-offset-desktop-side:0px;--hatnch-offset-desktop-bottom:90px;--hatnch-offset-phone-side:80px;--hatnch-offset-phone-bottom:0px;"' ), 'saved offsets reach the button within their limits' );
$hatnch_submit( 'save_settings', 'hatnch_save_settings', $hatnch_offset_form + array( 'offset_desktop_side' => '', 'offset_desktop_bottom' => 'red;}', 'offset_phone_side' => '16' ) );
$hatnch_expect( ! str_contains( $hatnch_button(), '--hatnch-offset' ), 'empty or invalid offsets restore the defaults' );
$hatnch_set( array( 'offset_desktop_bottom' => '20px;color:red', 'offset_phone_bottom' => array( 1 ) ) );
$hatnch_expect( ! str_contains( $hatnch_button(), 'color:red' ), 'a malformed stored offset never reaches the page' );

// 5. The whole message reaches WhatsApp.
foreach ( array( 'Produk A & B, harga?', 'Pesanan #123', '1+1 = 50% & "percuma"', "Baris satu\nBaris dua", 'Selamat pagi 👋' ) as $hatnch_message ) {
	$hatnch_expect( $hatnch_message === $hatnch_text( HATNCH_WhatsApp::build_url( '60123456789', $hatnch_message ) ), 'message survives: ' . wp_json_encode( $hatnch_message ) );
}
parse_str( (string) wp_parse_url( HATNCH_WhatsApp::action_url( 'Kopi & Teh #1' ), PHP_URL_QUERY ), $hatnch_query );
$hatnch_expect( 'Kopi & Teh #1' === $hatnch_query['hatnch_message'], 'shortcode message survives the click endpoint' );
$hatnch_set( array( 'default_message' => "Satu\nDua" ) );
$hatnch_expect( ! str_contains( do_shortcode( '[hatnikotni_chat]' ), 'hatnch_message' ), 'shortcode leaves the default message to the click handler' );

// 6. Saving one tab does not send every topic to one role.
$hatnch_submit( 'save_settings', 'hatnch_save_settings', array( 'enabled' => '1', 'default_contact' => (string) $hatnch_first['id'] ) );
$hatnch_expect( HATNCH_Routing::PURPOSE_ROLES === HATNCH_Settings::get( 'purpose_roles' ), 'first save keeps the real topic defaults' );
$hatnch_all_general = array_fill_keys( array_keys( HATNCH_Routing::PURPOSE_ROLES ), 'general_enquiries' );
$hatnch_submit( 'save_settings', 'hatnch_save_settings', array( 'enabled' => '1', 'default_contact' => (string) $hatnch_first['id'], 'purpose_roles' => $hatnch_all_general ) );
$hatnch_expect( $hatnch_all_general === HATNCH_Settings::get( 'purpose_roles' ), 'a deliberate choice is saved' );
$hatnch_page = $hatnch_capture( array( 'HATNCH_Admin', 'render_general' ) );
$hatnch_expect( 4 === preg_match_all( '/value="general_enquiries"\s+selected/', $hatnch_page ), 'a deliberate choice is still shown afterwards' );
$hatnch_expect( str_contains( $hatnch_page, 'Business Support (Chong)' ) && str_contains( $hatnch_page, '(no contact yet, follows the routing method)' ), 'roles show who receives them' );
$hatnch_legacy = HATNCH_Settings::all();
unset( $hatnch_legacy['purpose_roles_reviewed'] );
update_option( 'hatnch_settings', $hatnch_legacy, false );
$hatnch_expect( 1 === preg_match_all( '/value="general_enquiries"\s+selected/', $hatnch_capture( array( 'HATNCH_Admin', 'render_general' ) ) ), 'an untouched pre-0.1.32 map is offered the real defaults' );
$hatnch_legacy['purpose_routing_enabled'] = true;
update_option( 'hatnch_settings', $hatnch_legacy, false );
$hatnch_expect( 4 === preg_match_all( '/value="general_enquiries"\s+selected/', $hatnch_capture( array( 'HATNCH_Admin', 'render_general' ) ) ), 'a map in use is never changed' );

// 7. The admin workspace (0.1.33): one form holds every section, and editing loses nothing.
$_GET        = array( 'page' => 'hatnch', 'tab' => 'message' );
$hatnch_page = $hatnch_capture( array( 'HATNCH_Admin', 'render_general' ) );
$hatnch_expect( 1 === preg_match( '/id="hatnch-pane-message" data-hatnch-pane="message">/', $hatnch_page ) && 1 === preg_match( '/id="hatnch-pane-setup"[^>]* hidden>/', $hatnch_page ), 'the requested section is open without JavaScript' );
$hatnch_form = substr( $hatnch_page, (int) strpos( $hatnch_page, 'data-hatnch-settings' ), (int) strpos( $hatnch_page, '</form>' ) - (int) strpos( $hatnch_page, 'data-hatnch-settings' ) );
foreach ( array( 'enabled', 'default_contact', 'default_message', 'button_label', 'button_show_label', 'button_position', 'show_desktop', 'show_mobile', 'offset_desktop_side', 'offset_desktop_bottom', 'offset_phone_side', 'offset_phone_bottom', 'greeting_enabled', 'greeting_title', 'greeting_text', 'greeting_delay', 'routing_method', 'purpose_routing_enabled', 'purpose_roles[technical_question]', 'support_email', 'support_url' ) as $hatnch_name ) {
	$hatnch_expect( str_contains( $hatnch_form, 'name="' . $hatnch_name . '"' ), 'settings form submits ' . $hatnch_name );
}
$hatnch_expect( substr_count( $hatnch_page, '<div' ) === substr_count( $hatnch_page, '</div>' ), 'settings page div tags are balanced' );
$hatnch_expect( ! str_contains( $hatnch_page, 'data-hatnch-nav="integrations"' ), 'Extensions is hidden when nothing is registered' );
add_filter(
	'hatnch_admin_extension_panels',
	$hatnch_panel = static fn() => array(
		array(
			'title'    => 'Demo module',
			'callback' => static function () {
				echo 'demo-module-body';
			},
		),
	)
);
$_GET        = array( 'page' => 'hatnch', 'tab' => 'integrations' );
$hatnch_page = $hatnch_capture( array( 'HATNCH_Admin', 'render_general' ) );
$hatnch_expect( str_contains( $hatnch_page, 'data-hatnch-nav="integrations"' ) && 1 === substr_count( $hatnch_page, 'demo-module-body' ), 'a registered extension panel is shown once' );
remove_filter( 'hatnch_admin_extension_panels', $hatnch_panel );

$_GET        = array( 'page' => 'hatnch-contacts', 'edit' => (string) $hatnch_first['id'] );
$hatnch_page = $hatnch_capture( array( 'HATNCH_Admin', 'render_contacts' ) );
$hatnch_expect( str_contains( $hatnch_page, '<input type="hidden" name="status" value="1">' ), 'editing the Default Contact keeps it active' );
$wpdb->update( $hatnch_table, array( 'role' => 'Custom role' ), array( 'id' => (int) $hatnch_first['id'] ) );
wp_cache_flush();
$hatnch_expect( 1 === preg_match( '/<option value="Custom role"\s+selected/', $hatnch_capture( array( 'HATNCH_Admin', 'render_contacts' ) ) ), 'an unknown stored role is kept in the form' );
$_GET        = array( 'page' => 'hatnch-contacts' );
$hatnch_page = $hatnch_capture( array( 'HATNCH_Admin', 'render_contacts' ) );
$hatnch_expect( 1 === substr_count( $hatnch_page, 'value="hatnch_delete_contact"' ) && substr_count( $hatnch_page, '<div' ) === substr_count( $hatnch_page, '</div>' ), 'only the other contact can be deleted, and the list markup is balanced' );
$hatnch_page = $hatnch_capture( array( 'HATNCH_Analytics_Admin', 'render' ) );
$hatnch_expect( str_contains( $hatnch_page, 'value="hatnch_delete_analytics_range"' ) && str_contains( $hatnch_page, 'value="hatnch_delete_analytics_all"' ) && substr_count( $hatnch_page, '<div' ) === substr_count( $hatnch_page, '</div>' ), 'analytics page is complete and balanced' );
$_GET = array();

// Restore the fixture for later tests in the same job.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $hatnch_table ) );
foreach ( $hatnch_rows as $hatnch_row ) {
	$wpdb->insert( $hatnch_table, $hatnch_row );
}
update_option( 'hatnch_settings', $hatnch_settings, false );

echo "PASS: Visitor routing and contact form regression suite\n";
