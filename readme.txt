=== Coaderhub Conversion Relay for OpenAI ===
Contributors: coaderhub
Tags: conversions api, openai, contact form 7, gravity forms, server-side tracking
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Privacy-first server-side OpenAI Conversions API integration for Contact Form 7 & Gravity Forms with zero-PII, consent checks, and retries.

== Description ==

Coaderhub Conversion Relay for OpenAI provides a clean, server-side way to send conversion events (`lead_created`) to the OpenAI Conversions API when a visitor completes a Contact Form 7 or Gravity Forms submission.

*Disclaimer: Coaderhub Conversion Relay for OpenAI is an independent plugin developed by Coaderhub and is not affiliated with or endorsed by OpenAI.*

Events are triggered strictly on confirmed server-side submission hooks (`wpcf7_mail_sent` for Contact Form 7 and `gform_after_submission` for Gravity Forms). Button clicks, failed validations, spam blocks, and thank-you page visits or refreshes are never counted.

The plugin enforces a strict zero-PII policy: it never reads or transmits names, email addresses, phone numbers, or form answers.

All plugin settings are stored in `wp_options` (`sb_oai_settings`), and API credentials can optionally be defined in `wp-config.php` for production environments. Existing GA4 tags, Google Tag Manager containers, and campaign settings remain completely untouched.

== Features ==

* Server-side OpenAI Conversions API integration (`https://bzr.openai.com/v1/events`)
* Confirmed Contact Form 7 tracking via `wpcf7_mail_sent`
* Confirmed Gravity Forms tracking via `gform_after_submission`
* Enable Contact Form 7, Gravity Forms, or both individually
* Target all forms or select specific form IDs
* Unique UUIDv4 `event_id` and 13-digit `timestamp_ms` per submission
* Idempotent WP-Cron exponential backoff retries reusing the exact same `event_id` (halted automatically if the integration is disabled)
* Strict zero-PII enforcement (never reads form field values)
* Mandatory `source_url` sanitization (always strips query parameters, fragments, and userinfo, and redacts personal data in paths)
* Fail-closed advertising consent support (WP Consent API, Cookie Check presets for Complianz, CookieYes, and Cookiebot, or PHP filter)
* Optional consent-gated `oppref` click-reference attribution cookie
* Dry-Run validation mode (`validate_only: true`) and live Validation Ping tool
* Optional `wp-config.php` constants (`SB_OAI_PIXEL_ID`, `SB_OAI_API_KEY`)
* Event Log & Retries dashboard with manual retry and log retention cleanup
* Leaves existing GA4 and GTM tracking untouched

== Screenshots ==

1. API & Connection settings showing live status badge, KPI summary cards, credentials, and Validation Ping.
2. Forms & Attribution settings for Contact Form 7 and Gravity Forms targeting and `oppref` capture.
3. Consent & Privacy settings with WP Consent API, Cookie Check presets, and zero-PII guarantee.
4. Event Log & Retries table showing UUID `event_id`s, HTTP status codes, and manual retry controls.
5. Developer Guide with step-by-step setup instructions and filter hook examples.

== Usage ==

Open the plugin settings from:

Settings > OpenAI Conversion Relay

1. In the **API & Connection** tab, toggle **Enable Integration** ON and enter your OpenAI **Pixel ID (`pid`)** and **Conversions API Key** (or define `SB_OAI_PIXEL_ID` and `SB_OAI_API_KEY` in `wp-config.php`).
2. Keep **Dry-Run Validation Mode** enabled and click **Send Validation Ping (validate_only)** to confirm connectivity (`HTTP 200`).
3. In the **Forms & Attribution** tab, enable Contact Form 7, Gravity Forms, or both, and choose **All Forms** or **Only Selected Form IDs**.
4. In the **Consent & Privacy** tab, choose the **Consent Detection Mode** matching your site's cookie banner.
5. When validation is complete, disable **Dry-Run Validation Mode** and click **Save Settings** to switch to Live Production Mode.

== Developer Usage ==

Developers can define credentials in `wp-config.php` instead of storing them in `wp_options`:

define( 'SB_OAI_PIXEL_ID', 'your_pixel_id_here' );
define( 'SB_OAI_API_KEY', 'your_conversions_api_key_here' );

Custom consent logic can be integrated using the `sb_oai_has_advertising_consent` filter:

add_filter( 'sb_oai_has_advertising_consent', function( $allowed, $mode ) {
    return isset( $_COOKIE['my_cmp_marketing'] ) && '1' === $_COOKIE['my_cmp_marketing'];
}, 10, 2 );

Non-PII event payload properties can be customized before dispatch using the `sb_oai_event_payload` filter:

add_filter( 'sb_oai_event_payload', function( $payload, $raw_event ) {
    return $payload;
}, 10, 2 );

== Installation ==

1. Upload the `coaderhub-conversion-relay-for-openai` folder to `/wp-content/plugins/`.
2. Activate the plugin from the WordPress Plugins screen.
3. Open **Settings > OpenAI Conversion Relay** from the WordPress admin menu.
4. Configure your OpenAI Pixel ID, Conversions API Key, form targets (Contact Form 7 and/or Gravity Forms), and consent mode.
5. Test in Dry-Run mode, then disable Dry-Run mode to go live.

== Frequently Asked Questions ==

= Does this plugin send names, emails, phone numbers, or form answers? =

No. The plugin never reads Contact Form 7 or Gravity Forms field values. It only sends a generated UUIDv4 `event_id`, event `type` (`lead_created`), 13-digit `timestamp_ms`, `action_source` (`web`), sanitized `source_url`, and optional consent-gated `oppref` click reference.

= Will button clicks, failed submissions, or thank-you page refreshes be counted? =

No. Events are dispatched strictly on `wpcf7_mail_sent` (Contact Form 7) and `gform_after_submission` (Gravity Forms), which fire only after a confirmed submission.

= Can I use Contact Form 7 and Gravity Forms individually or together? =

Yes. In **Forms & Attribution**, you can enable Contact Form 7, Gravity Forms, or both independently, and target all forms or specific form IDs for each.

= How does retry deduplication work? =

Each confirmed submission generates one unique UUIDv4 `event_id` and `timestamp_ms` stored in `{$wpdb->prefix}sb_oai_events`. All WP-Cron retries and manual retries reuse that exact same `event_id` and `timestamp_ms`. If the integration is disabled by an administrator, scheduled retries are skipped and no data is transmitted.

= Will this affect our existing GA4 or Google Tag Manager tags? =

No. The plugin runs on server-side PHP submission hooks and does not modify GA4, `gtag`, `dataLayer`, or GTM containers.

= Can IT store the API key in wp-config.php instead of the database? =

Yes. Define `SB_OAI_PIXEL_ID` and `SB_OAI_API_KEY` in `wp-config.php` and they will override the settings form values automatically.

== External services ==

This plugin connects to the **OpenAI Conversions API** (`https://bzr.openai.com/v1/events`) to send server-side conversion events for ad attribution.

Data is transmitted only when:
* The integration is enabled by a site administrator and valid API credentials are configured, AND
* A targeted Contact Form 7 or Gravity Forms submission completes with advertising consent granted (including scheduled WP-Cron retries while the integration remains enabled), OR
* An administrator manually clicks **Send Validation Ping** (`validate_only: true`) or **Retry** in the plugin settings.

The following non-PII data is sent in each request:
* Generated UUIDv4 `event_id`
* Event `type` (e.g., `lead_created`)
* 13-digit `timestamp_ms`
* `action_source` (`web`)
* Sanitized `source_url` (query parameters, fragments, userinfo, and personal data in URL paths are always stripped or redacted)
* Optional consent-gated `oppref` click-reference identifier (when present and enabled)

No personal form data (names, email addresses, phone numbers, or form answers) is ever read, logged, or transmitted.

This service is provided by OpenAI:
* [OpenAI Terms of Use](https://openai.com/policies/terms-of-use/)
* [OpenAI Privacy Policy](https://openai.com/policies/privacy-policy/)
* [OpenAI Conversions API Documentation](https://developers.openai.com/ads/conversions-api)


== Screenshots ==

1. API & Connection settings with live status badge, KPI summary cards, and Dry-Run Validation Ping.
2. Forms & Attribution settings for Contact Form 7 targeting and consent-aware `oppref` capture.

== Changelog ==

= 1.0.0 =

* Initial release.
* Added server-side OpenAI Conversions API integration (`lead_created`).
* Added Contact Form 7 (`wpcf7_mail_sent`) and Gravity Forms (`gform_after_submission`) support with individual toggles and form ID filtering.
* Added unique UUIDv4 `event_id` generation and idempotent WP-Cron retry queue.
* Added strict zero-PII enforcement and `source_url` query-parameter stripping.
* Added fail-closed advertising consent support (WP Consent API, Cookie Check with CMP presets, PHP filter, Always Allow).
* Added Dry-Run validation mode (`validate_only: true`), live Validation Ping, `wp-config.php` constant overrides, Event Log, and Developer Guide.
