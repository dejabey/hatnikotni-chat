=== Hatnikotni Chat ===
Contributors: zaryl
Tags: whatsapp, chat, contact, routing, analytics
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.34
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight WhatsApp contact routing with explicit visitor analytics choices and first-party campaign attribution.

== Description ==

Hatnikotni Chat is a focused WhatsApp enquiry-routing tool for WordPress sites. Rather than serving as a general social-sharing button, it combines configurable contact routing (direct, random and round-robin) with optional first-party click analytics and UTM campaign attribution. Analytics remains disabled until the visitor explicitly opts in, and WhatsApp stays usable when analytics is rejected. Core analytics is stored locally; no external analytics service is required.

Features include:

* Floating round WhatsApp button with an optional label and a privacy badge.
* Optional greeting card above the button (off by default).
* Shortcode: [hatnikotni_chat]
* Contact management with edit, activation controls and permanent deletion.
* Direct, random and round-robin routing. If round-robin cannot update its rotation, visitors still reach an active contact and the failure is counted (counts only, no visitor data).
* Explicit opt-in/opt-out controls for first-party WhatsApp click analytics.
* UTM campaign attribution when analytics consent is granted.
* 180-day analytics event retention.
* WordPress Privacy Policy Guide integration.
* Extension foundation for future integrations.

The plugin does not require an external analytics service. The WhatsApp button works regardless of the visitor's analytics choice.

= Privacy =

Hatnikotni Chat shows a small shield badge on the corner of the round floating WhatsApp button. Selecting it opens a compact consent card where visitors can explicitly reject or accept optional analytics, open a fuller explanation under Details, and open the site's WordPress Privacy Policy page when one is configured. The WhatsApp action remains available regardless of the choice.

Analytics and campaign attribution remain disabled when no explicit allow choice exists. The visitor's choice is stored in a first-party cookie named hatnch_analytics_consent for up to 180 days. The site can integrate or override the consent signal through the hatnch_has_analytics_consent filter.

When consent is granted, the plugin may store:

* Selected contact ID.
* WordPress page ID and page type.
* Broad device category: mobile, tablet or desktop.
* utm_source, utm_medium, utm_campaign, utm_term and utm_content.

The plugin does not intentionally store IP addresses, visitor names, phone numbers, email addresses, full user-agent strings, fingerprints, visitor IDs, browsing history or WhatsApp conversation content.

Analytics events are stored in the site's WordPress database and retained for 180 days. The hatnch_campaign first-party cookie may retain the latest supported UTM attribution for up to 30 days when consent is available. Rejecting analytics asks the server to expire this HttpOnly cookie immediately. If that request is blocked, the server clears it on the next request while consent remains rejected.

When a visitor chooses to contact the site through WhatsApp, the browser is redirected to WhatsApp. WhatsApp's own privacy policy and terms apply to that interaction.

The plugin also provides suggested privacy-policy text through WordPress's Privacy Policy Guide. English is the source language. Translations use the `hatnikotni-chat` text domain and the site's WordPress locale; WordPress.org language packs are supported.

= Contact management =

Contact changes are restricted to administrators with the required capability. Contact creation, editing, activation/deactivation and deletion use nonce-protected administrative requests.

Permanent deletion cannot be undone. Historical analytics events are retained, but their association with the deleted contact is removed. If Direct routing has no active Default Contact, the button is hidden from visitors and administrators see a notice. When a contact is saved or activated as the only active contact, it becomes the Default Contact and the plugin says so; with several active contacts, the administrator chooses.

The current Default Contact cannot be deactivated. Select another active Default Contact before deactivating it. The delete confirmation calls out the routing consequence when deleting the current Default Contact.

= Analytics management =

Administrators can export aggregate CSV reports for 7, 30, 90, or 180 days. Exports omit contact phone numbers, raw event IDs, and visitor identifiers.

Analytics events can be deleted by inclusive date range (WordPress site timezone) or cleared entirely after typing DELETE. These operations do not remove contacts or routing settings. Analytics retention remains 180 days.

When a contact is permanently deleted, future event attribution retains a numeric, non-identifying contact reference and displays Removed contact #ID. Historical events that were already anonymized without a reference remain Unknown / removed.

= Extension points =

Hatnikotni Chat is a reusable contact-routing core. Optional companion plugins can extend supported behavior without editing core files.

* `hatnch_purpose_definitions`: Filter visitor-facing purpose definitions. Return an associative array keyed by sanitized purpose ID, each containing a non-empty `label`.
* `hatnch_purpose_role_routes`: Filter purpose ID to contact-role routing mappings. Keys must correspond to registered purpose IDs; values are role IDs.
* `hatnch_allowed_contact_roles`: Filter permitted contact role IDs for purpose routing.
* `hatnch_admin_extension_panels`: Filter extension settings panel descriptors. Each descriptor may contain `title` and a trusted callable `callback` that renders escaped settings markup.
* `hatnch_routing_lock_release_failed`: Action fired if the Round Robin MySQL advisory lock cannot be confirmed as released. Receives the routing state key and the raw `RELEASE_LOCK()` result. Use it for operational monitoring; do not perform routing or database mutations from this callback.

Extension modules must perform their own capability checks, nonce validation, input validation, output escaping, uninstall/data-retention policy, and compatibility checks. Do not trust purpose, role, phone, or contact destination values supplied in public request parameters.

Purpose routing currently provides a configurable route map for the built-in purpose IDs. Registering a custom visitor purpose alone does not add custom admin mapping controls or a form workflow. Extensions supplying new purposes must also provide a valid role route and any required UI/configuration independently.

== External services ==

This plugin connects visitors to WhatsApp, a messaging service provided by WhatsApp LLC.

* What and when: only when a visitor clicks the floating WhatsApp button, the greeting card button or the [hatnikotni_chat] shortcode button. The click goes to the site's own admin-post.php endpoint, which then redirects the visitor's browser to https://wa.me/.
* What is sent: the WhatsApp number of the contact chosen by the site's routing settings, and the optional pre-filled message configured by the site owner (or the message for the topic the visitor chose), as part of the wa.me address. The visitor's browser makes this request, so WhatsApp also receives the usual browser request data, such as the IP address. The plugin itself sends nothing to WhatsApp from the server, and nothing is sent if the visitor does not click.
* Analytics are not shared with WhatsApp or any other service: they stay in the site's WordPress database.
* WhatsApp Terms of Service: https://www.whatsapp.com/legal/terms-of-service
* WhatsApp Privacy Policy: https://www.whatsapp.com/legal/privacy-policy

== Installation ==

1. Install and activate Hatnikotni Chat.
2. Open Hatnikotni Chat in wp-admin.
3. Add at least one active contact.
4. Configure the default contact, message, button and routing settings.
5. Test the privacy choices, WhatsApp button and routing on staging before production use.

== Frequently Asked Questions ==

= Does analytics run automatically? =

No. Analytics is disabled until the visitor explicitly allows it through the plugin's Privacy choices control, unless the site deliberately integrates a consent signal through the hatnch_has_analytics_consent filter.

= Does rejecting analytics block WhatsApp? =

No. Visitors can still use the WhatsApp button and shortcode. Rejecting analytics only disables optional analytics and campaign attribution.

= Can a visitor change their choice? =

Yes. The Privacy choices control remains available beside the floating button so visitors can change their selection. The latest choice is stored for up to 180 days in that browser.

= Does the plugin send analytics to an external service? =

No. Core analytics is stored locally in the site's WordPress database.

= Does a WhatsApp click prove that a message was sent? =

No. The event records that the visitor clicked the WhatsApp action. It does not confirm message delivery or conversation activity.

= Does the plugin depend on WooCommerce? =

No. WooCommerce is a future optional integration and is not required by the core plugin.

== Screenshots ==

1. Floating WhatsApp button and privacy choices.
2. Contact management.
3. General settings.
4. WhatsApp interaction analytics.

== Changelog ==

= 0.1.34 =
* New: set the button's distance from the side and the bottom of the screen, separately for desktop and phones. Useful when a back-to-top button or another widget uses the same corner. Existing sites keep the current position.
* Fix: with the button at the bottom left, the topic list opened on the right side of the screen. It now opens above the button.
* Fix: the topic list no longer extends past the top of very short screens, such as a phone held sideways.

= 0.1.33 =
* Redesigned admin screens: one side menu for Button, Messages, Routing, Contacts and Analytics on every screen. The contact list and settings now fit phone screens.
* The settings show a live preview of the button, greeting and first message, and warn before unsaved changes are lost.
* The Default Contact setting moved to Routing, beside the routing method that uses it.
* Analytics shows each contact, device and campaign as a share of all clicks. Deleting records is now behind a separate section.
* New: hide enquiry topics you do not use. Existing sites keep showing the same topics.
* Routing, consent and existing settings are unchanged.

= 0.1.32 =
* Fix: the button is no longer shown when no contact can receive visitors. Before, it sent them to the home page. Administrators see a notice explaining why the button is hidden. The shortcode follows the same rule.
* Fix: pre-filled messages containing &, #, + or line breaks now reach WhatsApp complete.
* Fix: the Add/Edit Contact form no longer breaks out of its panel.
* Phone numbers can be typed with +, spaces and hyphens. Numbers without a country code are rejected with an explanation, and the form keeps what you typed.
* Fix: the first save of the settings no longer assigns every enquiry topic to General Enquiries. The Routing tab shows which contacts have each role.
* The only active contact becomes the Default Contact automatically when none is set. A link to test each number was added to the contact list.
* If you use a page cache, clear it after adding your first contact.

= 0.1.31 =
* The floating button now shows a generic message bubble instead of a glyph that resembled the WhatsApp logo. The button colour, label and behaviour are unchanged.

= 0.1.30 =
* Documentation: added an "External services" section describing when visitors are sent to WhatsApp, what is included, and links to WhatsApp's terms and privacy policy. No code changes.

= 0.1.29 =
* New look: a round WhatsApp button with an optional label and a shield badge for privacy choices. Text and icons now meet WCAG AA contrast (the previous white text on WhatsApp green did not).
* Compact privacy card with Reject/Accept buttons. With no saved choice, neither option is shown as selected. The stored choice and its effect are unchanged.
* Optional greeting card (off by default). It appears once per browser session after a delay and sets no cookies.
* Fix: if round-robin could not lock or save its rotation, visitors were sent to the home page. They now reach the default contact, or the first active contact, and the failure is counted under Routing → Routing failures.
* New hook `hatnch_routing_failure` and filter `hatnch_routing_fallback_contact`.
* Malay translation complete.

= 0.1.28 =
* Fix: UTM campaign attribution was never stored on WhatsApp click events. The attribution cookie was sanitized before it was decoded, which removed its percent-encoded content. The cookie is now decoded first and each field sanitized. Clicks recorded before this fix have no campaign data and cannot be recovered.
* Add a WordPress-backed regression test for the full capture → cookie → click → stored-event path.
* Restructure this readme into the standard WordPress.org sections and regenerate the translation template.

= 0.1.27 =
* Resolve all Plugin Check warnings: document the intentional direct database calls that serialize Round Robin routing (advisory lock and cache-bypassing cursor reads/writes) and the read-only admin notice flag. No routing, persistence or admin behavior changed.
* Coding standards: direct-query and nonce-recommendation sniffs are no longer excluded project-wide; each exception is justified inline.

= 0.1.26 =
* Fix status-update handling when a contact record no longer exists.
* Persist and verify Round Robin cursors atomically in the database while holding the routing advisory lock, avoiding stale option-cache reads.
* Add a concurrent WordPress/MySQL regression test for twelve simultaneous Round Robin requests.
* Sanitize purpose-role input and harden analytics action verification and admin HTTP error responses.
* Remove temporary Round Robin QA diagnostics.

= 0.1.25 =
* Serialize global and purpose-role Round Robin cursor selection using database advisory locks.
* Fail closed if a routing lane lock cannot be acquired.
* Preserve purpose-routing behavior and existing cursor option formats.

= 0.1.24 =
* Removed redundant table-scroll guidance beneath the Contacts table while preserving its real horizontal scrolling behavior.
* Tightened Analytics table layout: two-column reports wrap long values within their cards and no longer expose unnecessary horizontal scrolling.
* Retained the existing admin workspace navigation and all routing, consent, and analytics behavior.

= 0.1.23 =
* Refined mobile purpose chooser sizing, safe-area spacing, scroll behavior, and option touch targets.
* Improved privacy shield visibility and compacted privacy links.
* Removed theme-derived border styling from the primary WhatsApp action while preserving visible keyboard focus.

= 0.1.22 =
* Replaced the oversized privacy disc with a compact shield icon control overlapping the WhatsApp action.
* Shortened the privacy explanation and brought the Privacy Policy and Read More links closer together.
* Added an optional Support Page URL setting for the purpose chooser, with support email as fallback. Support URLs are restricted to HTTP/HTTPS.
* Changed the admin workspace navigation to plain text links with an active underline.

= 0.1.21 =
* Added consistent workspace navigation between General, Contacts and Analytics screens.
* Preserved the active Setup, Routing or Extensions tab after settings are saved.
* Refined the privacy notice spacing and shortened its explanatory copy.
* Adjusted the floating privacy control to sit partially behind the WhatsApp action.
* Kept existing consent choice behavior and global routing implementation.
* Added keyboard-operable workspace links and retained existing admin page slugs.

= 0.1.20 =
* Generalized purpose chooser language for broader plugin reuse.
* Added compact keyboard-operable settings tabs and an Extensions settings surface.
* Added filters for purpose definitions, purpose-to-role mappings, permitted roles, and extension admin panels.
* No database schema changes.

= 0.1.19 =
* Added optional purpose-based routing for the floating WhatsApp button.
* Added standardized contact roles, purpose-to-role mapping, and optional support email.
* Preserved legacy shortcode and global routing behavior when the feature is disabled.

= 0.1.18 =
* The inline shortcode link and the floating WhatsApp button open the click endpoint in a new tab, which then redirects to WhatsApp.
* Added `rel="noopener noreferrer"` to outbound-opening anchors.
* Server-side routing, consent-aware analytics recording and destination selection are unchanged.

= 0.1.9 – 0.1.17 =
* Analytics management (CSV export, date-range and full deletion, non-identifying removed-contact references, database schema 1.2.0), Default Contact controls, and Analytics layout refinements. See CHANGELOG.md in the plugin repository for per-version detail.

= 0.1.8 =
* Fixed production ZIP structure so the archive contains the stable `hatnikotni-chat/` plugin directory.
* Replaced the visible Privacy text control with a compact shield icon beside the WhatsApp button.
* Reduced privacy card horizontal padding and justified the expanded explanation.
* Replaced the admin phone example with generic number 601234567890 without changing saved contacts.
* Added a packaging contract check to prevent version-specific install folders and accidental duplicate installations.

= 0.1.7 =
* Set English as the source language for plugin interface strings.
* Added Malay translations for the interface and consent status messages.
* Added text-domain loading and compiled translations in the production package.
* Preserved the Contact Us fatal-error fix and compact privacy panel.

= 0.1.6 =
* Fixed the fatal class-name typo in the WhatsApp click handler.
* Reduced the privacy panel to 250px maximum width and tightened typography/padding.
* Made the “Privasi” control quieter and renamed the disclosure to “Butiran”.

= 0.1.5 =
* Localized the consent panel labels and status messages in Malay.
* Shortened the floating privacy control label to “Privasi”.
* Reduced panel width and spacing while preserving readable consent details.

= 0.1.4 =
* Replaced separate analytics action buttons with a compact, accessible Reject/Accept toggle.
* Added a Read more disclosure beside the Analytics heading.
* Preserved explicit consent, saved preference, and WhatsApp availability regardless of analytics choice.

= 0.1.3 =
* Refined the native privacy panel with shorter copy, tighter spacing and responsive sizing.
* Kept explicit Allow analytics and Reject analytics choices and the expandable data-use explanation.
* Kept WhatsApp routing available regardless of analytics choice.

= 0.1.2 =
* Added native visitor analytics privacy choices with explicit allow/reject actions.
* Kept WhatsApp routing available regardless of analytics choice.
* Added a collapsible data-use explanation and link to the site's Privacy Policy page.
* Added a 180-day first-party consent preference cookie and updated privacy documentation.

= 0.1.1 =
* Migrated plugin declarations and stored data to the unique hatnch namespace for WordPress.org compatibility.
* Added migration handling for existing settings, routing state and custom tables.
* Added explicit WordPress.org prefix compliance documentation.
* Added consent-aware analytics and campaign attribution.
* Added WordPress Privacy Policy Guide integration.
* Added WordPress.org readiness documentation and readme.

== Upgrade Notice ==

= 0.1.29 =
Redesigns the floating button and privacy card, and stops round-robin failures from sending visitors to the home page. Check the button on your theme on staging before production use.

= 0.1.28 =
Fixes UTM campaign attribution, which was not being stored on click events. Clicks recorded before this update have no campaign data. Test on staging before production use.

= 0.1.8 =
Fixes the ZIP directory structure so WordPress can identify the package as an update to the existing Hatnikotni Chat plugin. Back up first and test on staging.

= 0.1.6 =
Fixes the Contact Us critical error and further compacts the privacy controls. Validate the WhatsApp redirect and both consent states on staging before production use.
