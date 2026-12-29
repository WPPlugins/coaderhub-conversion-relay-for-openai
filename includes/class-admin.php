<?php
/**
 * WordPress Admin UI, AJAX endpoints, and IT Handover Guide.
 *
 * @package SignalBridge_OAI
 */

namespace SignalBridge_OAI;

defined( 'ABSPATH' ) || exit;

class Admin {

	/**
	 * Admin page slug.
	 */
	const PAGE_SLUG = 'coaderhub-conversion-relay-for-openai';

	/**
	 * Registered menu hook suffix.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SB_OAI_PLUGIN_FILE ), array( __CLASS__, 'action_links' ) );

		// AJAX endpoints.
		add_action( 'wp_ajax_sb_oai_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_sb_oai_retry_event', array( __CLASS__, 'ajax_retry_event' ) );
		add_action( 'wp_ajax_sb_oai_clear_logs', array( __CLASS__, 'ajax_clear_logs' ) );
	}

	/**
	 * Add Settings link on Plugins list table.
	 *
	 * @param array<int, string> $links Existing links.
	 * @return array<int, string>
	 */
	public static function action_links( array $links ): array {
		$url = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'coaderhub-conversion-relay-for-openai' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Register settings page under Settings menu.
	 *
	 * @return void
	 */
	public static function register_menu(): void {
		self::$hook_suffix = (string) add_options_page(
			__( 'Coaderhub Conversion Relay for OpenAI', 'coaderhub-conversion-relay-for-openai' ),
			__( 'OpenAI Conversion Relay', 'coaderhub-conversion-relay-for-openai' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Enqueue admin CSS and JS only on our settings page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( $hook_suffix !== self::$hook_suffix && false === strpos( $hook_suffix, self::PAGE_SLUG ) ) {
			return;
		}

		$css_ver = (string) ( @filemtime( SB_OAI_PLUGIN_DIR . 'assets/css/admin.css' ) ?: SB_OAI_VERSION );
		$js_ver  = (string) ( @filemtime( SB_OAI_PLUGIN_DIR . 'assets/js/admin.js' ) ?: SB_OAI_VERSION );

		wp_enqueue_style(
			'sb-oai-admin',
			SB_OAI_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			$css_ver
		);

		wp_enqueue_script(
			'sb-oai-admin',
			SB_OAI_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			$js_ver,
			true
		);

		wp_localize_script(
			'sb-oai-admin',
			'sbOaiAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'sb_oai_admin_nonce' ),
				'i18n'    => array(
					'testing'      => __( 'Sending dry-run validation ping...', 'coaderhub-conversion-relay-for-openai' ),
					'retrying'     => __( 'Retrying...', 'coaderhub-conversion-relay-for-openai' ),
					'confirmClear' => __( 'Clear all event log entries? Pending retries will also be removed.', 'coaderhub-conversion-relay-for-openai' ),
					'networkError' => __( 'Network error while communicating with WordPress.', 'coaderhub-conversion-relay-for-openai' ),
				),
			)
		);
	}

	/**
	 * AJAX: Test OpenAI Conversions API connection with validate_only=true.
	 *
	 * @return void
	 */
	public static function ajax_test_connection(): void {
		check_ajax_referer( 'sb_oai_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'coaderhub-conversion-relay-for-openai' ) ), 403 );
		}

		$result = Capi_Client::test_connection();
		if ( $result['success'] ) {
			wp_send_json_success( $result );
		}

		wp_send_json_error( $result );
	}

	/**
	 * AJAX: Manually retry a failed/retrying event row using its original event_id.
	 *
	 * @return void
	 */
	public static function ajax_retry_event(): void {
		check_ajax_referer( 'sb_oai_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'coaderhub-conversion-relay-for-openai' ) ), 403 );
		}

		$row_id = absint( $_POST['row_id'] ?? 0 );
		if ( $row_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid event ID.', 'coaderhub-conversion-relay-for-openai' ) ), 400 );
		}

		$result = Event_Queue::dispatch_row( $row_id );
		if ( $result['success'] ) {
			wp_send_json_success( $result );
		}

		wp_send_json_error( $result );
	}

	/**
	 * AJAX: Clear event log table.
	 *
	 * @return void
	 */
	public static function ajax_clear_logs(): void {
		check_ajax_referer( 'sb_oai_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'coaderhub-conversion-relay-for-openai' ) ), 403 );
		}

		Event_Queue::clear_all();
		wp_send_json_success( array( 'message' => __( 'Event log cleared.', 'coaderhub-conversion-relay-for-openai' ) ) );
	}

	/**
	 * Get available Contact Form 7 forms if CF7 is installed.
	 *
	 * @return array<int, string> Map of form_id => title.
	 */
	private static function get_cf7_forms(): array {
		if ( ! post_type_exists( 'wpcf7_contact_form' ) ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'      => 'wpcf7_contact_form',
				'posts_per_page' => 100,
				'post_status'    => 'publish',
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		$forms = array();
		foreach ( $posts as $post ) {
			$forms[ (int) $post->ID ] = $post->post_title ? $post->post_title : sprintf( '#%d', $post->ID );
		}

		return $forms;
	}

	/**
	 * Get available Gravity Forms if Gravity Forms is installed.
	 *
	 * @return array<int, string> Map of form_id => title.
	 */
	private static function get_gf_forms(): array {
		if ( ! class_exists( 'GFAPI' ) ) {
			return array();
		}

		$raw_forms = \GFAPI::get_forms( true );
		if ( ! is_array( $raw_forms ) ) {
			return array();
		}

		$forms = array();
		foreach ( $raw_forms as $form ) {
			if ( is_array( $form ) && ! empty( $form['id'] ) ) {
				$fid           = (int) $form['id'];
				$forms[ $fid ] = ! empty( $form['title'] ) ? (string) $form['title'] : sprintf( '#%d', $fid );
			}
		}

		return $forms;
	}

	/**
	 * Render the admin settings page.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings       = Settings::get_all();
		$has_creds      = Settings::has_credentials();
		$pid_constant   = Settings::is_pixel_id_constant();
		$key_constant   = Settings::is_api_key_constant();
		$cf7_active     = defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7_ContactForm' );
		$gf_active      = class_exists( 'GFForms' ) || class_exists( 'GFAPI' );
		$wp_consent_api = function_exists( 'wp_has_consent' );
		$cf7_forms      = self::get_cf7_forms();
		$gf_forms       = self::get_gf_forms();
		$stats          = Event_Queue::get_stats();
		$recent_logs    = Event_Queue::get_recent( 50 );

		$status_label = __( 'Disabled', 'coaderhub-conversion-relay-for-openai' );
		$status_class = 'sb-badge--neutral';
		if ( $settings['enabled'] ) {
			if ( ! $has_creds ) {
				$status_label = __( 'Awaiting API Credentials', 'coaderhub-conversion-relay-for-openai' );
				$status_class = 'sb-badge--danger';
			} elseif ( $settings['validate_only'] ) {
				$status_label = __( 'Dry-Run Validation Mode', 'coaderhub-conversion-relay-for-openai' );
				$status_class = 'sb-badge--warning';
			} else {
				$status_label = __( 'Live Production Mode', 'coaderhub-conversion-relay-for-openai' );
				$status_class = 'sb-badge--success';
			}
		}
		?>
		<div class="wrap sb-oai-wrap">
			<div class="sb-header">
				<div class="sb-header__brand">
					<div class="sb-header__logo" aria-hidden="true">
						<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<path d="M12 2L2 7l10 5 10-5-10-5z"/>
							<path d="M2 17l10 5 10-5"/>
							<path d="M2 12l10 5 10-5"/>
						</svg>
					</div>
					<div>
						<h1 class="sb-header__title"><?php esc_html_e( 'Coaderhub Conversion Relay for OpenAI', 'coaderhub-conversion-relay-for-openai' ); ?></h1>
						<p class="sb-header__subtitle">
							<?php esc_html_e( 'Privacy-first server-side Conversions API bridge for Contact Form 7 & Gravity Forms. Zero PII • Consent-aware • Idempotent retries.', 'coaderhub-conversion-relay-for-openai' ); ?>
						</p>
					</div>
				</div>
				<div class="sb-header__status">
					<span class="sb-badge <?php echo esc_attr( $status_class ); ?>">
						<span class="sb-badge__dot"></span>
						<?php echo esc_html( $status_label ); ?>
					</span>
					<span class="sb-version">v<?php echo esc_html( SB_OAI_VERSION ); ?></span>
				</div>
			</div>

			<div class="sb-stats-grid">
				<div class="sb-stat-card sb-stat-card--sent">
					<div class="sb-stat-card__icon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
					</div>
					<div class="sb-stat-card__meta">
						<span class="sb-stat-card__label"><?php esc_html_e( 'Live Sent', 'coaderhub-conversion-relay-for-openai' ); ?></span>
						<strong class="sb-stat-card__value sb-text-success"><?php echo esc_html( (string) $stats['sent'] ); ?></strong>
					</div>
				</div>
				<div class="sb-stat-card sb-stat-card--validated">
					<div class="sb-stat-card__icon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
					</div>
					<div class="sb-stat-card__meta">
						<span class="sb-stat-card__label"><?php esc_html_e( 'Validated (Dry-Run)', 'coaderhub-conversion-relay-for-openai' ); ?></span>
						<strong class="sb-stat-card__value sb-text-info"><?php echo esc_html( (string) $stats['validated'] ); ?></strong>
					</div>
				</div>
				<div class="sb-stat-card sb-stat-card--retrying">
					<div class="sb-stat-card__icon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
					</div>
					<div class="sb-stat-card__meta">
						<span class="sb-stat-card__label"><?php esc_html_e( 'Retrying', 'coaderhub-conversion-relay-for-openai' ); ?></span>
						<strong class="sb-stat-card__value sb-text-warning"><?php echo esc_html( (string) $stats['retrying'] ); ?></strong>
					</div>
				</div>
				<div class="sb-stat-card sb-stat-card--failed">
					<div class="sb-stat-card__icon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
					</div>
					<div class="sb-stat-card__meta">
						<span class="sb-stat-card__label"><?php esc_html_e( 'Failed', 'coaderhub-conversion-relay-for-openai' ); ?></span>
						<strong class="sb-stat-card__value sb-text-danger"><?php echo esc_html( (string) $stats['failed'] ); ?></strong>
					</div>
				</div>
				<div class="sb-stat-card sb-stat-card--skipped">
					<div class="sb-stat-card__icon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
					</div>
					<div class="sb-stat-card__meta">
						<span class="sb-stat-card__label"><?php esc_html_e( 'Skipped (No Consent)', 'coaderhub-conversion-relay-for-openai' ); ?></span>
						<strong class="sb-stat-card__value sb-text-muted"><?php echo esc_html( (string) $stats['skipped_no_consent'] ); ?></strong>
					</div>
				</div>
			</div>

			<?php
			$allowed_tabs = array( 'api', 'forms', 'consent', 'logs', 'handover' );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'api';
			if ( ! in_array( $active_tab, $allowed_tabs, true ) ) {
				$active_tab = 'api';
			}
			$tab_labels = array(
				'api'      => array(
					'label' => __( 'API & Connection', 'coaderhub-conversion-relay-for-openai' ),
					'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
				),
				'forms'    => array(
					'label' => __( 'Forms & Attribution', 'coaderhub-conversion-relay-for-openai' ),
					'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 8h10M7 12h10M7 16h6"/></svg>',
				),
				'consent'  => array(
					'label' => __( 'Consent & Privacy', 'coaderhub-conversion-relay-for-openai' ),
					'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
				),
				'logs'     => array(
					'label' => __( 'Event Log & Retries', 'coaderhub-conversion-relay-for-openai' ),
					'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M7 14l4-4 4 4 5-5"/></svg>',
				),
				'handover' => array(
					'label' => __( 'Developer Guide', 'coaderhub-conversion-relay-for-openai' ),
					'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>',
				),
			);
			?>
			<nav class="sb-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Plugin Settings Sections', 'coaderhub-conversion-relay-for-openai' ); ?>">
				<?php foreach ( $tab_labels as $tab_key => $tab_meta ) : ?>
					<?php
					$is_active = ( $active_tab === $tab_key );
					$tab_url   = add_query_arg(
						array(
							'page' => self::PAGE_SLUG,
							'tab'  => $tab_key,
						),
						admin_url( 'options-general.php' )
					);
					?>
					<a href="<?php echo esc_url( $tab_url ); ?>" class="sb-tab <?php echo $is_active ? 'is-active' : ''; ?>" data-tab="<?php echo esc_attr( $tab_key ); ?>" role="tab" aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>">
						<?php echo $tab_meta['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( $tab_meta['label'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>

			<form method="post" action="options.php" id="sb-oai-settings-form">
				<?php settings_fields( 'sb_oai_settings_group' ); ?>

				<!-- TAB 1: API & Connection -->
				<section class="sb-panel <?php echo 'api' === $active_tab ? 'is-active' : ''; ?>" data-panel="api">
					<div class="sb-card">
						<div class="sb-card__header">
							<div class="sb-card__title-row">
								<span class="sb-card__title-icon" aria-hidden="true">
									<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
								</span>
								<h2><?php esc_html_e( 'OpenAI Conversions API Configuration', 'coaderhub-conversion-relay-for-openai' ); ?></h2>
							</div>
							<p><?php esc_html_e( 'Configure your OpenAI Ads Pixel ID and Conversions API key. All settings are stored in WordPress options (`sb_oai_settings`) or optionally overridden in `wp-config.php`.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-enabled"><?php esc_html_e( 'Enable Integration', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help"><?php esc_html_e( 'Master switch for sending Contact Form 7 and Gravity Forms conversion events.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							</div>
							<div class="sb-field-control">
								<label class="sb-switch">
									<input type="checkbox" id="sb-enabled" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?> />
									<span class="sb-switch__slider"></span>
								</label>
							</div>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-validate-only"><?php esc_html_e( 'Dry-Run Validation Mode', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help"><?php esc_html_e( 'Sends `validate_only: true` so IT can verify payload structure & auth without recording live conversions. Uncheck only when ready to go live.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							</div>
							<div class="sb-field-control">
								<label class="sb-switch">
									<input type="checkbox" id="sb-validate-only" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[validate_only]" value="1" <?php checked( ! empty( $settings['validate_only'] ) ); ?> />
									<span class="sb-switch__slider"></span>
								</label>
							</div>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-pixel-id"><?php esc_html_e( 'OpenAI Pixel ID (pid)', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help"><?php esc_html_e( 'Found in OpenAI Ads Manager → Conversions tab.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							</div>
							<div class="sb-field-control">
								<?php if ( $pid_constant ) : ?>
									<div class="sb-constant-badge">
										<?php esc_html_e( 'Configured via SB_OAI_PIXEL_ID constant in wp-config.php', 'coaderhub-conversion-relay-for-openai' ); ?>
									</div>
								<?php else : ?>
									<input
										type="text"
										id="sb-pixel-id"
										class="regular-text sb-input"
										name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[pixel_id]"
										value="<?php echo esc_attr( $settings['pixel_id'] ); ?>"
										placeholder="YOUR_PIXEL_ID"
										autocomplete="off"
									/>
								<?php endif; ?>
							</div>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-api-key"><?php esc_html_e( 'Conversions API Key', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help"><?php esc_html_e( 'Stored securely; never exposed in plain text once saved. Can also be set via `SB_OAI_API_KEY` in `wp-config.php`.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							</div>
							<div class="sb-field-control">
								<?php if ( $key_constant ) : ?>
									<div class="sb-constant-badge">
										<?php esc_html_e( 'Configured via SB_OAI_API_KEY constant in wp-config.php', 'coaderhub-conversion-relay-for-openai' ); ?>
									</div>
								<?php else : ?>
									<?php $has_saved_key = ! empty( $settings['api_key'] ); ?>
									<div class="sb-secret-group">
										<div class="sb-input-with-btn">
											<input
												type="password"
												id="sb-api-key"
												class="regular-text sb-input"
												name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[api_key]"
												value="<?php echo $has_saved_key ? '••••••••••••••••••••' : ''; ?>"
												placeholder="<?php esc_attr_e( 'Paste Conversions API key (placeholder)', 'coaderhub-conversion-relay-for-openai' ); ?>"
												autocomplete="new-password"
											/>
											<button type="button" id="sb-toggle-key" class="sb-eye-btn" title="<?php esc_attr_e( 'Show / Hide API Key', 'coaderhub-conversion-relay-for-openai' ); ?>" aria-label="<?php esc_attr_e( 'Show / Hide API Key', 'coaderhub-conversion-relay-for-openai' ); ?>">
												<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
											</button>
										</div>
										<?php if ( $has_saved_key ) : ?>
											<label class="sb-inline-check">
												<input type="checkbox" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[clear_api_key]" value="1" />
												<?php esc_html_e( 'Clear saved key', 'coaderhub-conversion-relay-for-openai' ); ?>
											</label>
										<?php endif; ?>
									</div>
								<?php endif; ?>
							</div>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-event-type"><?php esc_html_e( 'Conversion Event Type', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help"><?php esc_html_e( 'Standard OpenAI Ads event type for completed enquiries is `lead_created`.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							</div>
							<div class="sb-field-control">
								<select id="sb-event-type" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[event_type]" class="sb-select">
									<option value="lead_created" <?php selected( $settings['event_type'], 'lead_created' ); ?>>lead_created (Recommended)</option>
									<option value="sign_up" <?php selected( $settings['event_type'], 'sign_up' ); ?>>sign_up</option>
									<option value="purchase" <?php selected( $settings['event_type'], 'purchase' ); ?>>purchase</option>
								</select>
							</div>
						</div>

						<div class="sb-card__footer sb-flex-between">
							<div>
								<button type="button" id="sb-test-connection-btn" class="button sb-btn-outline" <?php disabled( ! $has_creds ); ?>>
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
									<span><?php esc_html_e( 'Send Validation Ping (validate_only)', 'coaderhub-conversion-relay-for-openai' ); ?></span>
								</button>
								<span id="sb-test-result" class="sb-inline-result"></span>
							</div>
							<button type="submit" name="submit" class="button button-primary sb-btn-primary">
								<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
								<span><?php esc_html_e( 'Save Settings', 'coaderhub-conversion-relay-for-openai' ); ?></span>
							</button>
						</div>
					</div>
				</section>

				<!-- TAB 2: Forms & Attribution -->
				<section class="sb-panel <?php echo 'forms' === $active_tab ? 'is-active' : ''; ?>" data-panel="forms">
					<div class="sb-card">
						<div class="sb-card__header">
							<h2><?php esc_html_e( 'Form Integrations & Attribution', 'coaderhub-conversion-relay-for-openai' ); ?></h2>
							<p><?php esc_html_e( 'Enable Contact Form 7, Gravity Forms, or both individually. Events fire only after confirmed submission — button clicks, validation errors, and thank-you page refreshes are ignored.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
						</div>

						<!-- Contact Form 7 -->
						<div class="sb-notice <?php echo $cf7_active ? 'sb-notice--success' : 'sb-notice--warning'; ?>">
							<?php if ( $cf7_active ) : ?>
								<strong><?php esc_html_e( 'Contact Form 7 detected:', 'coaderhub-conversion-relay-for-openai' ); ?></strong>
								<?php esc_html_e( 'Server-side hook `wpcf7_mail_sent` is available.', 'coaderhub-conversion-relay-for-openai' ); ?>
							<?php else : ?>
								<strong><?php esc_html_e( 'Contact Form 7 not active:', 'coaderhub-conversion-relay-for-openai' ); ?></strong>
								<?php esc_html_e( 'Install and activate Contact Form 7 to track CF7 submissions.', 'coaderhub-conversion-relay-for-openai' ); ?>
							<?php endif; ?>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-cf7-enabled"><?php esc_html_e( 'Enable Contact Form 7', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help"><?php esc_html_e( 'Turn Contact Form 7 tracking ON or OFF independently.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							</div>
							<div class="sb-field-control">
								<label class="sb-switch">
									<input type="checkbox" id="sb-cf7-enabled" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[cf7_enabled]" value="1" <?php checked( ! empty( $settings['cf7_enabled'] ) ); ?> />
									<span class="sb-switch__slider"></span>
								</label>
							</div>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-cf7-mode"><?php esc_html_e( 'Target CF7 Forms', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help"><?php esc_html_e( 'Choose whether all Contact Form 7 forms or only specific form IDs should send `lead_created`.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							</div>
							<div class="sb-field-control">
								<select id="sb-cf7-mode" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[cf7_mode]" class="sb-select" onchange="document.getElementById('sb-cf7-forms-list').style.display=this.value==='selected'?'block':'none';">
									<option value="all" <?php selected( $settings['cf7_mode'], 'all' ); ?>><?php esc_html_e( 'All Contact Form 7 Forms', 'coaderhub-conversion-relay-for-openai' ); ?></option>
									<option value="selected" <?php selected( $settings['cf7_mode'], 'selected' ); ?>><?php esc_html_e( 'Only Selected Form IDs', 'coaderhub-conversion-relay-for-openai' ); ?></option>
								</select>

								<div id="sb-cf7-forms-list" class="sb-checklist" <?php echo 'selected' !== $settings['cf7_mode'] ? 'style="display:none;"' : ''; ?>>
									<?php if ( ! empty( $cf7_forms ) ) : ?>
										<?php foreach ( $cf7_forms as $fid => $ftitle ) : ?>
											<label class="sb-checklist__item">
												<input
													type="checkbox"
													name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[cf7_form_ids][]"
													value="<?php echo esc_attr( (string) $fid ); ?>"
													<?php checked( in_array( $fid, array_map( 'intval', (array) $settings['cf7_form_ids'] ), true ) ); ?>
												/>
												<span><?php echo esc_html( $ftitle ); ?> <code>#<?php echo esc_html( (string) $fid ); ?></code></span>
											</label>
										<?php endforeach; ?>
									<?php else : ?>
										<p class="sb-help"><?php esc_html_e( 'No Contact Form 7 forms found. Enter comma-separated Form IDs:', 'coaderhub-conversion-relay-for-openai' ); ?></p>
										<input
											type="text"
											class="regular-text sb-input"
											name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[cf7_form_ids_csv]"
											value="<?php echo esc_attr( implode( ',', array_map( 'absint', (array) $settings['cf7_form_ids'] ) ) ); ?>"
											placeholder="123, 456"
										/>
									<?php endif; ?>
								</div>
							</div>
						</div>

						<!-- Gravity Forms -->
						<div class="sb-notice <?php echo $gf_active ? 'sb-notice--success' : 'sb-notice--info'; ?>">
							<?php if ( $gf_active ) : ?>
								<strong><?php esc_html_e( 'Gravity Forms detected:', 'coaderhub-conversion-relay-for-openai' ); ?></strong>
								<?php esc_html_e( 'Server-side hook `gform_after_submission` is available.', 'coaderhub-conversion-relay-for-openai' ); ?>
							<?php else : ?>
								<strong><?php esc_html_e( 'Gravity Forms not active:', 'coaderhub-conversion-relay-for-openai' ); ?></strong>
								<?php esc_html_e( 'Install and activate Gravity Forms to track GF submissions.', 'coaderhub-conversion-relay-for-openai' ); ?>
							<?php endif; ?>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-gf-enabled"><?php esc_html_e( 'Enable Gravity Forms', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help"><?php esc_html_e( 'Turn Gravity Forms tracking ON or OFF independently.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							</div>
							<div class="sb-field-control">
								<label class="sb-switch">
									<input type="checkbox" id="sb-gf-enabled" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[gf_enabled]" value="1" <?php checked( ! empty( $settings['gf_enabled'] ) ); ?> />
									<span class="sb-switch__slider"></span>
								</label>
							</div>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-gf-mode"><?php esc_html_e( 'Target Gravity Forms', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help"><?php esc_html_e( 'Choose whether all Gravity Forms or only specific form IDs should send `lead_created`.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							</div>
							<div class="sb-field-control">
								<select id="sb-gf-mode" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[gf_mode]" class="sb-select" onchange="document.getElementById('sb-gf-forms-list').style.display=this.value==='selected'?'block':'none';">
									<option value="all" <?php selected( $settings['gf_mode'], 'all' ); ?>><?php esc_html_e( 'All Gravity Forms', 'coaderhub-conversion-relay-for-openai' ); ?></option>
									<option value="selected" <?php selected( $settings['gf_mode'], 'selected' ); ?>><?php esc_html_e( 'Only Selected Form IDs', 'coaderhub-conversion-relay-for-openai' ); ?></option>
								</select>

								<div id="sb-gf-forms-list" class="sb-checklist" <?php echo 'selected' !== $settings['gf_mode'] ? 'style="display:none;"' : ''; ?>>
									<?php if ( ! empty( $gf_forms ) ) : ?>
										<?php foreach ( $gf_forms as $fid => $ftitle ) : ?>
											<label class="sb-checklist__item">
												<input
													type="checkbox"
													name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[gf_form_ids][]"
													value="<?php echo esc_attr( (string) $fid ); ?>"
													<?php checked( in_array( $fid, array_map( 'intval', (array) $settings['gf_form_ids'] ), true ) ); ?>
												/>
												<span><?php echo esc_html( $ftitle ); ?> <code>#<?php echo esc_html( (string) $fid ); ?></code></span>
											</label>
										<?php endforeach; ?>
									<?php else : ?>
										<p class="sb-help"><?php esc_html_e( 'No Gravity Forms found. Enter comma-separated Form IDs:', 'coaderhub-conversion-relay-for-openai' ); ?></p>
										<input
											type="text"
											class="regular-text sb-input"
											name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[gf_form_ids_csv]"
											value="<?php echo esc_attr( implode( ',', array_map( 'absint', (array) $settings['gf_form_ids'] ) ) ); ?>"
											placeholder="1, 2"
										/>
									<?php endif; ?>
								</div>
							</div>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-capture-oppref"><?php esc_html_e( 'Capture `oppref` Click Reference', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help"><?php esc_html_e( 'Stores OpenAI\'s privacy-preserving `?oppref=` click parameter in a first-party `__oppref` cookie only when advertising consent is granted.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							</div>
							<div class="sb-field-control">
								<label class="sb-switch">
									<input type="checkbox" id="sb-capture-oppref" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[capture_oppref]" value="1" <?php checked( ! empty( $settings['capture_oppref'] ) ); ?> />
									<span class="sb-switch__slider"></span>
								</label>
							</div>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label><?php esc_html_e( 'Source URL Zero-PII Sanitization', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help"><?php esc_html_e( 'Always enforced. Strips query parameters, fragments, and userinfo, and redacts personal data (emails, phone numbers, and user/profile path segments) from `source_url` before storage and dispatch.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							</div>
							<div class="sb-field-control">
								<span class="sb-badge sb-badge--success">
									<span class="sb-badge__dot"></span>
									<?php esc_html_e( 'Always Enabled', 'coaderhub-conversion-relay-for-openai' ); ?>
								</span>
							</div>
						</div>

						<div class="sb-card__footer sb-flex-end">
							<?php submit_button( __( 'Save Settings', 'coaderhub-conversion-relay-for-openai' ), 'primary', 'submit', false ); ?>
						</div>
					</div>
				</section>

				<!-- TAB 3: Consent & Privacy -->
				<section class="sb-panel <?php echo 'consent' === $active_tab ? 'is-active' : ''; ?>" data-panel="consent">
					<div class="sb-card">
						<div class="sb-card__header">
							<h2><?php esc_html_e( 'Advertising Consent & Zero-PII Policy', 'coaderhub-conversion-relay-for-openai' ); ?></h2>
							<p><?php esc_html_e( 'Fail-closed consent enforcement. If advertising consent cannot be verified, no conversion event is sent.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
						</div>

						<div class="sb-notice sb-notice--info">
							<strong><?php esc_html_e( 'Strict Zero-PII Guarantee:', 'coaderhub-conversion-relay-for-openai' ); ?></strong>
							<?php esc_html_e( 'This plugin never reads Contact Form 7 or Gravity Forms field values. Names, email addresses, phone numbers, and form answers are never stored or transmitted.', 'coaderhub-conversion-relay-for-openai' ); ?>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-consent-mode"><?php esc_html_e( 'Consent Detection Mode', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help">
									<?php
									echo $wp_consent_api
										? esc_html__( 'WP Consent API is active on this site (`wp_has_consent` detected).', 'coaderhub-conversion-relay-for-openai' )
										: esc_html__( 'WP Consent API plugin not detected. Use Cookie Check or Developer Filter if your CMP does not integrate with WP Consent API.', 'coaderhub-conversion-relay-for-openai' );
									?>
								</p>
							</div>
							<div class="sb-field-control">
								<select id="sb-consent-mode" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[consent_mode]" class="sb-select" onchange="document.getElementById('sb-cookie-consent-fields').style.display=this.value==='cookie'?'block':'none';">
									<option value="wp_consent_api" <?php selected( $settings['consent_mode'], 'wp_consent_api' ); ?>>
										<?php esc_html_e( 'WP Consent API (marketing category)', 'coaderhub-conversion-relay-for-openai' ); ?>
									</option>
									<option value="cookie" <?php selected( $settings['consent_mode'], 'cookie' ); ?>>
										<?php esc_html_e( 'Cookie Check (Complianz / CookieYes / Custom CMP)', 'coaderhub-conversion-relay-for-openai' ); ?>
									</option>
									<option value="filter" <?php selected( $settings['consent_mode'], 'filter' ); ?>>
										<?php esc_html_e( 'Developer PHP Filter (`sb_oai_has_advertising_consent`)', 'coaderhub-conversion-relay-for-openai' ); ?>
									</option>
									<option value="always_allow" <?php selected( $settings['consent_mode'], 'always_allow' ); ?>>
										<?php esc_html_e( 'Always Allow (No CMP / Handled Upstream)', 'coaderhub-conversion-relay-for-openai' ); ?>
									</option>
								</select>
							</div>
						</div>

						<div id="sb-cookie-consent-fields" <?php echo 'cookie' !== $settings['consent_mode'] ? 'style="display:none;"' : ''; ?>>
							<div class="sb-field-row">
								<div class="sb-field-label">
									<label><?php esc_html_e( 'CMP Quick Presets', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								</div>
								<div class="sb-field-control sb-preset-buttons">
									<button type="button" class="button button-small sb-cmp-preset" data-name="cmplz_marketing" data-match="equals" data-val="allow">Complianz</button>
									<button type="button" class="button button-small sb-cmp-preset" data-name="cookieyes-consent" data-match="contains" data-val="advertisement:yes">CookieYes</button>
									<button type="button" class="button button-small sb-cmp-preset" data-name="CookieConsent" data-match="contains" data-val="marketing:true">Cookiebot</button>
								</div>
							</div>

							<div class="sb-field-row">
								<div class="sb-field-label">
									<label for="sb-cookie-name"><?php esc_html_e( 'Consent Cookie Name', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								</div>
								<div class="sb-field-control">
									<input type="text" id="sb-cookie-name" class="regular-text sb-input" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[consent_cookie_name]" value="<?php echo esc_attr( $settings['consent_cookie_name'] ); ?>" />
								</div>
							</div>

							<div class="sb-field-row">
								<div class="sb-field-label">
									<label for="sb-cookie-match"><?php esc_html_e( 'Match Condition & Expected Value', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								</div>
								<div class="sb-field-control sb-inline-inputs">
									<select id="sb-cookie-match" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[consent_cookie_match]" class="sb-select">
										<option value="equals" <?php selected( $settings['consent_cookie_match'], 'equals' ); ?>><?php esc_html_e( 'Equals', 'coaderhub-conversion-relay-for-openai' ); ?></option>
										<option value="contains" <?php selected( $settings['consent_cookie_match'], 'contains' ); ?>><?php esc_html_e( 'Contains', 'coaderhub-conversion-relay-for-openai' ); ?></option>
									</select>
									<input type="text" id="sb-cookie-value" class="regular-text sb-input" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[consent_cookie_value]" value="<?php echo esc_attr( $settings['consent_cookie_value'] ); ?>" />
								</div>
							</div>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-max-retries"><?php esc_html_e( 'Max Retry Attempts', 'coaderhub-conversion-relay-for-openai' ); ?></label>
								<p class="sb-help"><?php esc_html_e( 'Retries reuse the exact same `event_id` and `timestamp_ms` via WP-Cron with exponential backoff.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							</div>
							<div class="sb-field-control">
								<input type="number" id="sb-max-retries" min="0" max="10" class="small-text sb-input" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[max_retries]" value="<?php echo esc_attr( (string) $settings['max_retries'] ); ?>" />
							</div>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-log-consent"><?php esc_html_e( 'Log Consent-Skipped Submissions', 'coaderhub-conversion-relay-for-openai' ); ?></label>
							</div>
							<div class="sb-field-control">
								<label class="sb-switch">
									<input type="checkbox" id="sb-log-consent" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[log_skipped_consent]" value="1" <?php checked( ! empty( $settings['log_skipped_consent'] ) ); ?> />
									<span class="sb-switch__slider"></span>
								</label>
							</div>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-retention"><?php esc_html_e( 'Log Retention (Days)', 'coaderhub-conversion-relay-for-openai' ); ?></label>
							</div>
							<div class="sb-field-control">
								<input type="number" id="sb-retention" min="1" max="365" class="small-text sb-input" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[log_retention_days]" value="<?php echo esc_attr( (string) $settings['log_retention_days'] ); ?>" />
							</div>
						</div>

						<div class="sb-field-row">
							<div class="sb-field-label">
								<label for="sb-uninstall"><?php esc_html_e( 'Delete All Data on Uninstall', 'coaderhub-conversion-relay-for-openai' ); ?></label>
							</div>
							<div class="sb-field-control">
								<label class="sb-switch">
									<input type="checkbox" id="sb-uninstall" name="<?php echo esc_attr( SB_OAI_OPTION_KEY ); ?>[delete_data_on_uninstall]" value="1" <?php checked( ! empty( $settings['delete_data_on_uninstall'] ) ); ?> />
									<span class="sb-switch__slider"></span>
								</label>
							</div>
						</div>

						<div class="sb-card__footer sb-flex-end">
							<?php submit_button( __( 'Save Settings', 'coaderhub-conversion-relay-for-openai' ), 'primary', 'submit', false ); ?>
						</div>
					</div>
				</section>
			</form>

			<!-- TAB 4: Event Log & Retries -->
			<section class="sb-panel <?php echo 'logs' === $active_tab ? 'is-active' : ''; ?>" data-panel="logs">
				<div class="sb-card">
					<div class="sb-card__header sb-flex-between">
						<div>
							<h2><?php esc_html_e( 'Recent Conversion Events (Zero-PII)', 'coaderhub-conversion-relay-for-openai' ); ?></h2>
							<p><?php esc_html_e( 'Shows the last 50 confirmed form submissions, their deduplicated `event_id`, HTTP status, and retry state.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
						</div>
						<button type="button" id="sb-clear-logs-btn" class="button button-secondary">
							<?php esc_html_e( 'Clear Log', 'coaderhub-conversion-relay-for-openai' ); ?>
						</button>
					</div>

					<div class="sb-table-wrap">
						<table class="widefat striped sb-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Event ID (UUID)', 'coaderhub-conversion-relay-for-openai' ); ?></th>
									<th><?php esc_html_e( 'Form', 'coaderhub-conversion-relay-for-openai' ); ?></th>
									<th><?php esc_html_e( 'Type', 'coaderhub-conversion-relay-for-openai' ); ?></th>
									<th><?php esc_html_e( 'Mode', 'coaderhub-conversion-relay-for-openai' ); ?></th>
									<th><?php esc_html_e( 'Status', 'coaderhub-conversion-relay-for-openai' ); ?></th>
									<th><?php esc_html_e( 'HTTP / Attempts', 'coaderhub-conversion-relay-for-openai' ); ?></th>
									<th><?php esc_html_e( 'Created (UTC)', 'coaderhub-conversion-relay-for-openai' ); ?></th>
									<th><?php esc_html_e( 'Action', 'coaderhub-conversion-relay-for-openai' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $recent_logs ) ) : ?>
									<tr>
										<td colspan="8" class="sb-empty-cell">
											<?php esc_html_e( 'No conversion events recorded yet.', 'coaderhub-conversion-relay-for-openai' ); ?>
										</td>
									</tr>
								<?php else : ?>
									<?php foreach ( $recent_logs as $row ) : ?>
										<tr>
											<td>
												<span class="sb-uuid-wrap">
													<code class="sb-uuid"><?php echo esc_html( $row->event_id ); ?></code>
													<button type="button" class="sb-copy-btn" data-copy="<?php echo esc_attr( $row->event_id ); ?>"><?php esc_html_e( 'Copy', 'coaderhub-conversion-relay-for-openai' ); ?></button>
												</span>
											</td>
											<?php
											$provider_label = ! empty( $row->form_provider ) ? strtoupper( (string) $row->form_provider ) : 'CF7';
											?>
											<td><code><?php echo esc_html( $provider_label ); ?></code> #<?php echo esc_html( (string) $row->form_id ); ?></td>
											<td><code><?php echo esc_html( $row->event_type ); ?></code></td>
											<td><?php echo $row->validate_only ? esc_html__( 'Dry-Run', 'coaderhub-conversion-relay-for-openai' ) : esc_html__( 'Live', 'coaderhub-conversion-relay-for-openai' ); ?></td>
											<td>
												<span class="sb-status-pill sb-status-pill--<?php echo esc_attr( $row->status ); ?>">
													<?php echo esc_html( $row->status ); ?>
												</span>
												<?php if ( ! empty( $row->last_error ) && 'sent' !== $row->status && 'validated' !== $row->status ) : ?>
													<div class="sb-error-note"><?php echo esc_html( $row->last_error ); ?></div>
												<?php endif; ?>
											</td>
											<td><?php echo esc_html( sprintf( '%d / %d', (int) $row->http_code, (int) $row->attempts ) ); ?></td>
											<td><?php echo esc_html( $row->created_at ); ?></td>
											<td>
												<?php if ( in_array( $row->status, array( 'failed', 'retrying', 'pending' ), true ) ) : ?>
													<button type="button" class="button button-small sb-retry-btn" data-row-id="<?php echo esc_attr( (string) $row->id ); ?>">
														<?php esc_html_e( 'Retry', 'coaderhub-conversion-relay-for-openai' ); ?>
													</button>
												<?php else : ?>
													—
												<?php endif; ?>
											</td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			</section>

			<!-- TAB 5: Developer Guide -->
			<section class="sb-panel <?php echo 'handover' === $active_tab ? 'is-active' : ''; ?>" data-panel="handover">
				<div class="sb-card">
					<div class="sb-card__header">
						<div class="sb-card__title-row">
							<span class="sb-card__title-icon" aria-hidden="true">
								<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>
							</span>
							<h2><?php esc_html_e( 'Developer & Setup Guide', 'coaderhub-conversion-relay-for-openai' ); ?></h2>
						</div>
						<p><?php esc_html_e( 'Complete step-by-step setup instructions, production validation checklist, and developer hooks for custom integrations.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
					</div>

					<ol class="sb-checklist-steps">
						<li>
							<strong><?php esc_html_e( '1. Get Your OpenAI Ads Credentials', 'coaderhub-conversion-relay-for-openai' ); ?></strong>
							<p><?php esc_html_e( 'Open OpenAI Ads Manager → Conversions, select your website source, copy the Pixel ID (pid), and generate a Conversions API Key.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
						</li>
						<li>
							<strong><?php esc_html_e( '2. Configure API Credentials (UI or wp-config.php)', 'coaderhub-conversion-relay-for-openai' ); ?></strong>
							<p><?php esc_html_e( 'Enter the Pixel ID and Conversions API Key in the "API & Connection" tab (saved in wp_options under sb_oai_settings), OR define them as constants in wp-config.php for environment-level secret management:', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							<div class="sb-code-wrap">
								<button type="button" class="sb-code-copy sb-copy-btn" data-copy="define( 'SB_OAI_PIXEL_ID', 'your_pixel_id_here' );&#10;define( 'SB_OAI_API_KEY', 'your_conversions_api_key_here' );"><?php esc_html_e( 'Copy', 'coaderhub-conversion-relay-for-openai' ); ?></button>
								<pre class="sb-code-block">define( 'SB_OAI_PIXEL_ID', 'your_pixel_id_here' );
define( 'SB_OAI_API_KEY', 'your_conversions_api_key_here' );</pre>
							</div>
						</li>
						<li>
							<strong><?php esc_html_e( '3. Choose Form Plugin(s) & Target Forms', 'coaderhub-conversion-relay-for-openai' ); ?></strong>
							<p><?php esc_html_e( 'In "Forms & Attribution", enable Contact Form 7 (wpcf7_mail_sent), Gravity Forms (gform_after_submission), or both individually. Target all forms or select specific form IDs. Query parameters and personal path data are always stripped from source_url to guarantee zero PII.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
						</li>
						<li>
							<strong><?php esc_html_e( '4. Configure Advertising Consent (Fail-Closed)', 'coaderhub-conversion-relay-for-openai' ); ?></strong>
							<p><?php esc_html_e( 'In "Consent & Privacy", select WP Consent API (recommended if installed), Cookie Check (use Complianz / CookieYes / Cookiebot presets or your banner\'s marketing cookie), or Developer PHP Filter. Events are blocked automatically when consent is not granted.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
						</li>
						<li>
							<strong><?php esc_html_e( '5. Dry-Run Validation (validate_only: true) & Go Live', 'coaderhub-conversion-relay-for-openai' ); ?></strong>
							<p><?php esc_html_e( 'Enable the integration with "Dry-Run Validation Mode" ON, save settings, and click "Send Validation Ping" (or submit a test form with marketing consent accepted). Confirm HTTP 200 in "Event Log & Retries". Then turn Dry-Run Mode OFF, save, and run one live test. Existing GA4/GTM tags remain untouched.', 'coaderhub-conversion-relay-for-openai' ); ?></p>
						</li>
						<li>
							<strong><?php esc_html_e( '6. Developer Hooks & Custom Consent Integration', 'coaderhub-conversion-relay-for-openai' ); ?></strong>
							<p><?php esc_html_e( 'Use these filters in your theme or MU-plugin to integrate custom CMPs or extend non-PII event metadata (never attach names, emails, phones, or form answers):', 'coaderhub-conversion-relay-for-openai' ); ?></p>
							<div class="sb-code-wrap">
								<button type="button" class="sb-code-copy sb-copy-btn" data-copy="add_filter( 'sb_oai_has_advertising_consent', function( $allowed, $mode ) {&#10;    return isset( $_COOKIE['my_cmp_marketing'] ) && '1' === $_COOKIE['my_cmp_marketing'];&#10;}, 10, 2 );&#10;&#10;add_filter( 'sb_oai_event_payload', function( $payload, $raw_event ) {&#10;    // Add non-PII custom metadata if needed.&#10;    return $payload;&#10;}, 10, 2 );"><?php esc_html_e( 'Copy', 'coaderhub-conversion-relay-for-openai' ); ?></button>
								<pre class="sb-code-block">// Custom CMP consent check (when Consent Mode = filter):
add_filter( 'sb_oai_has_advertising_consent', function( $allowed, $mode ) {
    return isset( $_COOKIE['my_cmp_marketing'] ) && '1' === $_COOKIE['my_cmp_marketing'];
}, 10, 2 );

// Customize non-PII payload before POST to https://bzr.openai.com/v1/events:
add_filter( 'sb_oai_event_payload', function( $payload, $raw_event ) {
    return $payload;
}, 10, 2 );</pre>
							</div>
						</li>
					</ol>
				</div>
			</section>
		</div>
		<?php
	}
}
