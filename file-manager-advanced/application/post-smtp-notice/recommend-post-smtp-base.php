<?php

namespace RecommendPostSMTP\Base;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( __NAMESPACE__ . '\\Recommend_Post_SMTP_Base' ) ) :

	class Recommend_Post_SMTP_Base {


		private $slug   = '';
		private $format = 'png';

		/**
		 * Get or generate a unique per-site secret key.
		 * Stored in wp_options so each site has its own key instead of a shared hardcoded one.
		 */
		public static function get_site_secret_key() {
			$key = get_option( 'fma_recommend_smtp_site_key', false );
			if ( empty( $key ) ) {
				$key = wp_generate_password( 48, true, true );
				update_option( 'fma_recommend_smtp_site_key', $key, false );
			}
			return $key;
		}

		/**
		 * Check if admin has given consent to share site data with external servers.
		 */
		public static function has_data_consent() {
			return (bool) get_option( 'fma_recommend_smtp_data_consent', false );
		}

		/**
		 * Grant consent to share site data.
		 */
		public static function grant_data_consent() {
			update_option( 'fma_recommend_smtp_data_consent', true, false );
		}

		private $plugins = array(
			'post-smtp/postman-smtp.php',
			'wp-mail-smtp/wp_mail_smtp.php',
			'wp-mail-smtp-pro/wp_mail_smtp_pro.php',
			'easy-wp-smtp/easy-wp-smtp.php',
			'fluent-smtp/fluent-smtp.php',
			'gosmtp/gosmtp.php',
			'smtp-mailer/smtp-mailer.php',
			'suremails/suremails.php',
			'mailin/mailin.php',
			'site-mailer/site-mailer.php',
			'wp-smtp/wp-smtp.php',
		);

		private $is_installed = false;

		public function __construct( $slug, $show_admin_notice = true, $parent_menu = false, $format = 'png' ) {
			$this->slug   = $slug;
			$this->format = $format;
			// Only show notice if global option not set
			$global_notice_hidden = get_option( 'post_smtp_global_recommendation_notice_hidden', false );
			if ( $global_notice_hidden ) {
				$show_admin_notice = false;
			}
			add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );

			// Register AJAX actions early
			add_action( 'wp_ajax_post_smtp_request', array( $this, 'request_post_smtp_ajax' ) );

			if ( $show_admin_notice || $parent_menu ) {
				add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
				add_action( 'admin_head', array( $this, 'admin_head' ) );

				if ( ! function_exists( 'is_plugin_active' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}

				foreach ( $this->plugins as $plugin ) {
					if ( is_plugin_active( $plugin ) ) {
						break;
					} else {
						if ( $parent_menu ) {
							if ( 'login-designer' === $this->slug ) {
								add_action(
									'admin_menu',
									function () use ( $parent_menu ) {
										add_theme_page( 'SMTP', 'SMTP <span class="awaiting-mod"><span class="pending-count">Free</span></span>', 'manage_options', "{$this->slug}-recommend-post-smtp", array( $this, 'recommend_post_smtp_submenu' ), 99 );
									},
									9999
								);
							} else {
								add_action(
									'admin_menu',
									function () use ( $parent_menu ) {
										add_submenu_page(
											$parent_menu,
											'SMTP',
											'SMTP <span class="awaiting-mod"><span class="pending-count">Free</span></span>',
											'manage_options',
											"{$this->slug}-recommend-post-smtp",
											array( $this, 'recommend_post_smtp_submenu' ),
											99
										);
									},
									9999
								);
							}
						}

						if ( file_exists( WP_PLUGIN_DIR . "/{$this->plugins[0]}" ) ) {
							$this->is_installed = true;
						}
						break;
					}
				}
			}
		}


		/**
		 * Hide the admin notice | Action Callback
		 *
		 * @return void
		 */
		public function hide_post_smtp_recommendation_notice() {
			$hide_nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';
			if ( ! current_user_can( 'manage_options' ) || '' === $hide_nonce || ! wp_verify_nonce( $hide_nonce, 'hide-post-smtp-recommendation-notice' ) ) {
				wp_die( esc_html__( 'Security Check.', 'file-manager-advanced' ) );
			}

			$hide_action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
			if ( 'hide-post-smtp-recommendation-notice' === $hide_action ) {
				update_option( 'post-smtp-recommendation-notice-hidden', true );

				wp_safe_redirect( wp_get_referer() );
			}
		}

		/**
		 * Display the submenu page for the plugin | Action Callback
		 *
		 * @return void
		 */
		public function recommend_post_smtp_submenu() {
			$button = array(
				'text'   => 'Install and Activate Post SMTP Now!',
				'action' => 'install-plugin_post-smtp',
			);

			if ( $this->is_installed ) {
				$button['text']   = 'Activate Post SMTP Now!';
				$button['action'] = 'activate-plugin_post-smtp';
			}

			?>
			<div class="recommend-post-smtp-container">
				<div class="recommend-post-smtp-header">
					<div class="recommend-post-smtp-logos">
						<img src="<?php echo esc_url( "https://plugins.svn.wordpress.org/{$this->slug}/assets/icon-128x128.{$this->format}" ); ?>"
							alt="<?php echo esc_attr( $this->slug . ' Logo' ); ?>" width="75px" />
						<img src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . '/assets/images/attachment.png' ); ?>"
							alt="Attachment" width="28px" />
						<img src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'assets/images/post-smtp-logo.gif' ); ?>"
							alt="Post SMTP Logo" width="75px" />
					</div>
					<h1>Boost WordPress Email Deliverability with Post SMTP</h1>
					<p>
						Post SMTP is #1 SMTP plugin trusted by over 400,000 WordPress sites. Experience flawless email
						deliverability, detailed email logs, instant failure notifications and much more.
					</p>
					<a href="" data-action="<?php echo esc_attr( $button['action'] ); ?>"
						class="post-smtp-notice-install recommend-post-smtp-secondary">
						<?php echo esc_html( $button['text'] ); ?> <span class="dashicons dashicons-arrow-right-alt"></span>
					</a>
				</div>
				<div class="recommend-post-smtp-section">
					<img src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'assets/images/post-smtp-banner.jpg' ); ?>"
						alt="Post SMTP Banner" width="100%" />
					<div class="recommend-post-smtp-container">
						<h2>Post SMTP - Your WordPress Email Solution</h2>
						<p>Ensure guaranteed email deliverability with seamless integration to top SMTP services. Manage your emails
							confidently and ensure they always reach the inbox. <a href="https://postmansmtp.com/"
								target="_blank">Learn more about Post SMTP</a></p>
						<hr />
					</div>
					<div class="recommend-post-smtp-container">
						<h2>Exclusive API support for all popular ESPs</h2>
						<div class="recommend-post-smtp-providers">
							<div>
								<h3><span class="dashicons dashicons-yes-alt"></span> Gmail SMTP</h3>
								<h3><span class="dashicons dashicons-yes-alt"></span> Microsoft 365 (Office 365)</h3>
								<h3><span class="dashicons dashicons-yes-alt"></span> Mailgun</h3>
							</div>
							<div>
								<h3><span class="dashicons dashicons-yes-alt"></span> SendGrid</h3>
								<h3><span class="dashicons dashicons-yes-alt"></span> Brevo (fomerly SendInBlue)</h3>
								<h3><span class="dashicons dashicons-yes-alt"></span> Amazon SES</h3>
							</div>
							<div>
								<h3><span class="dashicons dashicons-yes-alt"></span> Twilio (SMS Notifications)</h3>
								<h3><span class="dashicons dashicons-yes-alt"></span> Zoho Mail</h3>
								<h3><span class="dashicons dashicons-yes-alt"></span> +Any SMTP Provider</h3>
							</div>
						</div>
						<div class="recommend-post-smtp-footer">
							<a href="" data-action="<?php echo esc_attr( $button['action'] ); ?>"
								class="post-smtp-notice-install recommend-post-smtp-primary">
								<?php echo esc_html( $button['text'] ); ?> <span class="dashicons dashicons-arrow-right-alt"></span>
							</a>
						</div>
					</div>
				</div>
			</div>
			<div id="fma-consent-overlay" class="fma-consent-overlay" role="dialog" aria-modal="true" aria-labelledby="fma-consent-title">
				<div class="fma-consent-modal">
					<button type="button" id="fma-consent-close" class="fma-consent-close" aria-label="<?php esc_attr_e( 'Close', 'file-manager-advanced' ); ?>">&times;</button>
					<h2 id="fma-consent-title"><?php esc_html_e( 'Share site data with Post SMTP Connect?', 'file-manager-advanced' ); ?></h2>
					<p><?php esc_html_e( 'If you agree, we send your site URL, plugin slug, and install status to Post SMTP Connect so they can provide install analytics. You can skip and install Post SMTP without sharing data.', 'file-manager-advanced' ); ?></p>
					<div class="fma-consent-actions">
						<button type="button" id="fma-consent-agree" class="button button-primary"><?php esc_html_e( 'Agree and continue', 'file-manager-advanced' ); ?></button>
						<button type="button" id="fma-consent-skip" class="button"><?php esc_html_e( 'Install without sharing', 'file-manager-advanced' ); ?></button>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Add custom styles to the admin head | Action Callback
		 *
		 * @return void
		 */
		public function admin_head() {
			$image_path = plugin_dir_url( __FILE__ ) . 'assets/images';
			?>
			<style type="text/css">
				<?php
				$smtp_page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request data; capability or connector auth applies.
				if ( $smtp_page === $this->slug . '-recommend-post-smtp' ) {
					echo '.notice.is-dismissible { display: none; }';
				}
				?>
				.post-smtp-notice-install {
					text-decoration: none;
					font-weight: bold;
				}

				.recommend-post-smtp-notice {
					background-color: #FFFFFF;
					padding: 20px;
					border-left: 5px solid #00a0d2;
				}

				.post-smtp-notice-wrapper {
					display: flex;
					align-items: center;
					gap: 20px;
				}

				.post-smtp-notice-content {
					flex: 1;
				}

				.post-smtp-notice-content p {
					color: #000000;
					font-size: 14px;
					margin: 0;
					line-height: 1.5;
				}

				.post-smtp-notice-right {
					display: flex;
					align-items: center;
					gap: 15px;
				}

				.post-smtp-notice-icon {
					flex-shrink: 0;
				}

				.post-smtp-notice-actions {
					display: flex;
					flex-direction: column;
					align-items: center;
					gap: 8px;
				}

				.post-smtp-notice-install {
					margin: 0 !important;
				}

				.notice-link {
					text-align: center;
					font-size: 12px;
				}

				.post-smtp-dont-show-again {
					color: #666 !important;
					text-decoration: underline;
					font-size: 12px;
				}

				.post-smtp-dont-show-again:hover {
					color: #333 !important;
					text-decoration: underline;
				}

				.recommend-post-smtp-container {
					width: 90%;
					margin: 75px auto;
				}

				.recommend-post-smtp-header {
					background-color: #FFFFFF;
					border-radius: 18px;
					text-align: center;
					padding: 70px 75px;
				}

				.recommend-post-smtp-logos {
					display: flex;
					justify-content: center;
					align-items: center;
					gap: 15px;
				}

				.recommend-post-smtp-logos img {
					display: block;
				}

				.recommend-post-smtp-logos img:nth-child(1),
				.recommend-post-smtp-logos img:nth-child(3) {
					border: 1px solid #B3C1D5;
					border-radius: 10px;
					padding: 10px;
				}

				.recommend-post-smtp-logos img:nth-child(2) {
					align-self: center;
				}

				.recommend-post-smtp-header h1 {
					color: #214A72;
					margin-top: 45px;
				}

				.recommend-post-smtp-header p {
					color: #949494;
					font-size: 16px;
					margin-bottom: 55px;
				}

				.recommend-post-smtp-secondary {
					color: #046BD2 !important;
					border: 1px solid #046BD2;
					border-radius: 10px;
					padding: 16px 25px;
					font-size: 18px;
				}

				.recommend-post-smtp-primary {
					background-color: #046BD2;
					color: #FFFFFF !important;
					border-radius: 10px;
					padding: 16px 25px;
					font-size: 18px;
				}

				.recommend-post-smtp-primary:hover {
					background-color: #FFFFFF;
					color: #046BD2 !important;
					border: 1px solid #046BD2;
					transition: all 0.2s ease-in-out;
				}

				.recommend-post-smtp-secondary:hover {
					background-color: #046BD2;
					color: #FFFFFF !important;
					transition: all 0.2s ease-in-out;
				}

				.recommend-post-smtp-section {
					border-radius: 18px;
					background: #FFFFFF;
					padding: 25px;
					margin-top: 30px;
					background-image: url('<?php echo esc_url( $image_path . '/bottom-right.png' ); ?>'), url('<?php echo esc_url( $image_path . '/bottom-left.png' ); ?>');
					background-position: bottom right, bottom left;
					background-repeat: no-repeat, no-repeat;
				}

				.recommend-post-smtp-section .recommend-post-smtp-container {
					width: 97%;
					margin: 30px auto;
				}

				.recommend-post-smtp-section h2 {
					color: #484848;
					font-weight: 700;
					font-size: 25px;
				}

				.recommend-post-smtp-section p {
					color: #484848;
					font-size: 19px;
				}

				.recommend-post-smtp-section hr {
					border-color: #D8D9DA;
					margin: 35px 0;
				}

				.recommend-post-smtp-providers {
					display: flex;
					justify-content: space-between;
				}

				.recommend-post-smtp-providers h3 {
					color: #565353;
					font-weight: 500;
				}

				.recommend-post-smtp-providers .dashicons {
					color: #8FC895;
					margin-right: 5px;
				}

				.recommend-post-smtp-footer {
					text-align: center;
					margin-top: 60px;
				}

				.fma-consent-overlay {
					display: none;
					position: fixed;
					inset: 0;
					z-index: 100000;
					background: rgba(0, 0, 0, 0.55);
					align-items: center;
					justify-content: center;
				}

				.fma-consent-overlay.fma-consent-visible {
					display: flex;
				}

				.fma-consent-modal {
					position: relative;
					max-width: 520px;
					margin: 20px;
					padding: 24px 28px;
					background: #fff;
					border-radius: 4px;
					box-shadow: 0 8px 32px rgba(0, 0, 0, 0.2);
				}

				.fma-consent-close {
					position: absolute;
					top: 8px;
					right: 12px;
					border: 0;
					background: transparent;
					font-size: 24px;
					line-height: 1;
					cursor: pointer;
				}

				.fma-consent-actions {
					display: flex;
					flex-wrap: wrap;
					gap: 10px;
					margin-top: 16px;
				}
			</style>
			<?php
		}

		/**
		 * Registers AJAX actions | Action Callback
		 *
		 * @return void
		 */
		public function rest_api_init() {
			// AJAX handlers are registered in constructor
		}

		/**
		 * AJAX callback for Post SMTP request
		 *
		 * @return void
		 */
		public function request_post_smtp_ajax() {
			check_ajax_referer( 'post_smtp_request_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => 'Insufficient permissions' ), 403 );
			}

			if ( ! isset( $_POST['status'] ) ) {
				wp_send_json_error( array( 'message' => 'No status provided' ) );
			}

			$grant_consent = isset( $_POST['grant_consent'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_POST['grant_consent'] ) );
			if ( $grant_consent ) {
				self::grant_data_consent();
			}

			if ( ! self::has_data_consent() ) {
				wp_send_json_error( array( 'message' => __( 'Data sharing consent is required before contacting Post SMTP Connect.', 'file-manager-advanced' ) ), 403 );
			}

			$site_url    = get_bloginfo( 'url' );
			$status      = sanitize_text_field( wp_unslash( (string) $_POST['status'] ) );
			$plugin_slug = $this->slug;
			$secret_key  = self::get_site_secret_key();

			$endpoint = add_query_arg(
				array(
					'site_url'    => $site_url,
					'status'      => $status,
					'plugin_slug' => $plugin_slug,
				),
				'https://connect.postmansmtp.com/wp-json/update/v1/update'
			);

			$response = wp_remote_post(
				esc_url_raw( $endpoint ),
				array(
					'method'  => 'POST',
					'headers' => array(
						'Content-Type' => 'application/json',
						'Secret-Key'   => $secret_key,
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				wp_send_json_error(
					array(
						'message' => 'Failed to send request: ' . $response->get_error_message(),
					)
				);
			}

			wp_send_json_success(
				array(
					'message' => __( 'Request sent successfully', 'file-manager-advanced' ),
				)
			);
		}

		/**
		 * Add the admin footer script to the notice | Action Callback
		 */
		public function admin_enqueue_scripts( $hook = '' ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$page   = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen gate only.
			$on_recommend_page = ( '' !== $page && false !== strpos( $page, 'recommend-post-smtp' ) );
			$on_plugin_screen  = $screen && isset( $screen->id ) && (
				false !== strpos( (string) $screen->id, 'file_manager_advanced' )
				|| false !== strpos( (string) $screen->id, 'file-manager' )
				|| false !== strpos( (string) $hook, 'file_manager_advanced' )
				|| false !== strpos( (string) $hook, 'file-manager' )
			);
			// G00-006: load recommendation assets only on AFM / SMTP recommend screens.
			if ( ! $on_recommend_page && ! $on_plugin_screen ) {
				return;
			}

			wp_enqueue_script( 'updates' );
			wp_enqueue_script( 'recommend-post-smtp-script', plugin_dir_url( __FILE__ ) . 'assets/js/admin-script.js', array( 'updates', 'jquery' ), '1.0.0', true );
			wp_localize_script(
				'recommend-post-smtp-script',
				'recommendPostSMTP',
				array(
					'redirectURL' => admin_url( 'admin-post.php?action=hide-post-smtp-recommendation-notice&nonce=' . wp_create_nonce( 'hide-post-smtp-recommendation-notice' ) ),
					'postSMTPURL' => admin_url( 'admin.php?page=postman' ),
					'ajaxURL'     => admin_url( 'admin-ajax.php' ),
					'ajaxNonce'   => wp_create_nonce( 'post_smtp_request_nonce' ),
					'hasConsent'  => self::has_data_consent(),
				)
			);
		}
	}
endif;