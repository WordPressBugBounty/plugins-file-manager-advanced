<?php
/*
@package: File Manager Advanced
@Class: fma_admin_menus
*/
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Legacy admin class name used across Free/Pro.

if ( class_exists( 'class_fma_admin_menus' ) ) {
	return;
}
class class_fma_admin_menus {

	public $langs;
	/**
	 * @var bool
	 */
	private static $hooks_registered = false;

	/**
	 * AFM - Languages
	 */
	public function __construct() {
		include 'class_fma_lang.php';
		$this->langs = new class_fma_adv_lang();

		if ( ! self::$hooks_registered ) {
			add_action( 'fma__settings_tab_notifications_content', array( $this, 'notification_callback' ) );
			// Free: Show AI Integration (Code Pilot) tab content as a PRO teaser
			add_action( 'fma__settings_tab_ai_content', array( $this, 'ai_integration_callback' ) );
			add_action( 'admin_init', array( $this, 'restrict_fm_only_admin_access' ) );
			add_action( 'admin_menu', array( $this, 'trim_fm_submenus_for_restricted_users' ), 99999 );
			add_action( 'admin_menu', array( $this, 'prune_react_admin_submenus' ), 99998 );
			add_action( 'admin_menu', array( $this, 'hide_menus_moved_to_react_ui' ), 99999 );
			add_action( 'load-file-manager_page_file_manager_advanced_dashboard', array( $this, 'redirect_dashboard_to_react_url' ) );
			add_action( 'admin_head', array( $this, 'hide_duplicate_file_manager_submenu_css' ), 3 );
			add_filter( 'submenu_file', array( $this, 'hide_pro_module_menus' ), 999, 2 );
			self::$hooks_registered = true;
		}
	}

	/**
	 * Contextual Pro upgrade notice (no fake settings UI).
	 *
	 * @param string $title       Screen title.
	 * @param string $description Plain-language explanation.
	 * @param string $utm_medium  UTM medium for pricing link.
	 */
	public function render_pro_upgrade_notice( $title, $description, $utm_medium = 'plugin' ) {
		$pricing_url = add_query_arg(
			array(
				'utm_source'   => 'plugin',
				'utm_medium'   => sanitize_key( $utm_medium ),
				'utm_campaign' => 'plugin',
			),
			'https://advancedfilemanager.com/pricing/'
		);
		$fm_home     = admin_url( 'admin.php?page=file_manager_advanced_ui' );
		?>
		<div class="wrap fma-pro-upgrade-screen">
			<h1>
				<?php echo esc_html( $title ); ?>
				<span class="fma-pro-upgrade-screen__badge"><?php esc_html_e( 'Pro', 'file-manager-advanced' ); ?></span>
			</h1>
			<div class="notice notice-info fma-pro-upgrade-screen__notice">
				<p><?php echo esc_html( $description ); ?></p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( $pricing_url ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'View Pro plans', 'file-manager-advanced' ); ?>
					</a>
					<a class="button" href="<?php echo esc_url( $fm_home ); ?>">
						<?php esc_html_e( 'Back to File Manager', 'file-manager-advanced' ); ?>
					</a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Notification Callback
	 * @since 6.7.3
	 */
	public function notification_callback() {
		if ( class_exists( 'AFMP\\Modules\\EmailNotification\\EmailNotification' ) && class_exists( 'AFMP\\Modules\\SlackNotification\\SlackNotification' ) ) {
			return;
		}

		$this->render_pro_upgrade_notice(
			__( 'Email & Slack notifications', 'file-manager-advanced' ),
			__( 'Email and Slack alerts for file activity are available in File Manager Advanced Pro. Install and activate Pro to configure notifications from the File Manager dashboard.', 'file-manager-advanced' ),
			'email_notification'
		);
	}

	/**
	 * AI Integration (Code Pilot) Callback
	 * @since 5.4.1
	 */
	public function ai_integration_callback() {
		if ( class_exists( 'AFMP\\Modules\\AFMP_AI_Integration' ) ) {
			return;
		}

		$this->render_pro_upgrade_notice(
			__( 'AI Integration (Code Pilot)', 'file-manager-advanced' ),
			__( 'Code Pilot AI assistance in the file editor is a Pro feature. Upgrade to connect your API key and use AI from the File Manager.', 'file-manager-advanced' ),
			'ai_integration'
		);
	}

	/**
	 * Loading Menus
	 */
	public function load_menus() {

		$fma_per = $this->fmaPer();

		/** Authorizing only super admin to manage settings */
		$subPer = 'manage_options';
		if ( is_multisite() && ! is_network_admin() ) {
			$subPer  = 'manage_network';
			$fma_per = $this->networkPer();
		}

		$this->register_file_manager_admin_menus( $fma_per );

		// Settings, File Logs, and Integration submenus removed - now handled in new React UI
		// Settings: Now in Settings tab
		// File Logs: Now in Logs tab
		// Integrations: Now in Integrations tab

		if ( $this->should_register_free_blocks_menu() ) {
			add_submenu_page(
				'file_manager_advanced_ui',
				__( 'Blocks', 'file-manager-advanced' ),
				__( 'Blocks', 'file-manager-advanced' ),
				'manage_options',
				'afm-blocks',
				array( $this, 'blocks_menu' )
			);
		}

		if ( ! class_exists( 'AFMP\\Modules\\Adminer' ) ) {
			add_submenu_page(
				'file_manager_advanced_ui',
				__( 'DB Access', 'file-manager-advanced' ),
				__( 'DB Access', 'file-manager-advanced' ),
				'manage_options',
				'afmp-adminer',
				array( $this, 'adminer_menu' )
			);
		}
	}

	/**
	 * Whether the Free Blocks upsell submenu should appear (Pro Blocks CPT not active).
	 *
	 * @return bool
	 */
	public function should_register_free_blocks_menu() {
		if ( post_type_exists( 'fma_shortcode' ) ) {
			return false;
		}
		if ( class_exists( 'file_manager_advanced_shortcode' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Keep only the Dashboard entry under File Manager (drop the auto "File Manager" duplicate slug).
	 */
	public function prune_react_admin_submenus() {
		if ( ! function_exists( 'fma_has_react_admin_navigation' ) || ! fma_has_react_admin_navigation() ) {
			return;
		}

		if ( self::is_file_manager_only_user() ) {
			return;
		}

		global $submenu;
		if ( ! isset( $submenu['file_manager_advanced_ui'] ) || ! is_array( $submenu['file_manager_advanced_ui'] ) ) {
			return;
		}

		foreach ( $submenu['file_manager_advanced_ui'] as $key => $menu_item ) {
			if ( ! isset( $menu_item[2] ) ) {
				continue;
			}
			if ( 'file_manager_advanced_ui' === $menu_item[2] ) {
				unset( $submenu['file_manager_advanced_ui'][ $key ] );
			}
		}

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reorder admin submenu entries.
		$submenu['file_manager_advanced_ui'] = array_values( $submenu['file_manager_advanced_ui'] );
	}

	/**
	 * Fallback if another plugin re-registers the duplicate submenu slug.
	 */
	public function hide_duplicate_file_manager_submenu_css() {
		if ( ! function_exists( 'fma_has_react_admin_navigation' ) || ! fma_has_react_admin_navigation() ) {
			return;
		}

		if ( self::is_file_manager_only_user() ) {
			return;
		}

		echo '<style id="afm-hide-duplicate-fm-submenu">#toplevel_page_file_manager_advanced_ui .wp-submenu a[href*="page=file_manager_advanced_ui"]:not([href*="#/dashboard"]):not([href*="file_manager_advanced_dashboard"]){display:none!important;}</style>';
	}

	/**
	 * Remove legacy File Manager submenu items replaced by React UI tabs.
	 * Runs after Pro (released) registers Integrations / File Logs on partial Free upgrades.
	 */
	public function hide_menus_moved_to_react_ui() {
		if ( ! function_exists( 'fma_has_react_admin_navigation' ) || ! fma_has_react_admin_navigation() ) {
			return;
		}

		global $submenu;
		if ( ! isset( $submenu['file_manager_advanced_ui'] ) || ! is_array( $submenu['file_manager_advanced_ui'] ) ) {
			return;
		}

		$react_tab_slugs = array(
			'file_manager_advanced_controls', // Settings tab
			'afmp-integrations',            // Integrations tab (Pro)
			'afm-integrations-pro',         // Integrations fallback (Free legacy)
			'afmp-file-logs',               // Logs tab
		);

		// DB Access (afmp-adminer) is a standalone admin screen — not a React tab. Pro registers it when Adminer loads.

		$pro_module_slugs = array(
			'afmp-dropbox',
			'afmp-googledrive',
			'afmp-onedrive',
			'afmp-aws',
			'afmp-amazons3',
			'afmp-github',
			'afmp-googlecloud',
			'afmp-pcloud',
			'afmp-cloudflarer2',
			'afmp-wasabi',
		);

		if ( defined( 'AFMP_IS_APPSUMO' ) && AFMP_IS_APPSUMO ) {
			$pro_module_slugs[] = 'afmp-plan-features';
		}

		$hidden_slugs   = array_merge( $react_tab_slugs, $pro_module_slugs );
		$smtp_slug      = ( defined( 'FMA_PLUGIN_SLUG' ) ? FMA_PLUGIN_SLUG : 'file-manager-advanced' ) . '-recommend-post-smtp';
		$hidden_slugs[] = $smtp_slug;

		foreach ( $submenu['file_manager_advanced_ui'] as $key => $menu_item ) {
			if ( ! isset( $menu_item[2] ) ) {
				continue;
			}
			$slug = $menu_item[2];
			if ( in_array( $slug, $hidden_slugs, true ) || false !== strpos( $slug, 'recommend-post-smtp' ) ) {
				unset( $submenu['file_manager_advanced_ui'][ $key ] );
			}
		}
	}

	// Settings, File Logs, and Integration submenu hide functions removed - menus are no longer registered

	/**
	 * Hide Pro module menus from admin menu display (fallback for late submenu mutations).
	 */
	public function hide_pro_module_menus( $submenu_file, $parent_file ) {
		if ( 'file_manager_advanced_ui' !== $parent_file ) {
			return $submenu_file;
		}

		if ( function_exists( 'fma_has_react_admin_navigation' ) && fma_has_react_admin_navigation() ) {
			$this->hide_menus_moved_to_react_ui();
		}

		return $submenu_file;
	}

	/**
	 * AI Code Pilot callback - redirect to settings
	 */
	public function ai_code_pilot_callback() {
		$target_url = admin_url( 'admin.php?page=file_manager_advanced_controls&tab=ai' );
		?>
		<script>
			window.location.href = '<?php echo esc_url( $target_url ); ?>';
		</script>
		<p><?php echo esc_html__( 'Redirecting to AI Integration Settings...', 'file-manager-advanced' ); ?> <a href="<?php echo esc_url( $target_url ); ?>"><?php echo esc_html__( 'Click here', 'file-manager-advanced' ); ?></a></p>
		<?php
		exit;
	}

	/**
	 * Legacy Pro integration screens (not registered in Free; kept for direct URLs).
	 */
	public function dropbox_menu() {
		$this->render_pro_upgrade_notice(
			__( 'Dropbox Settings', 'file-manager-advanced' ),
			__( 'Dropbox storage integration is included in File Manager Advanced Pro.', 'file-manager-advanced' ),
			'dropbox_integration'
		);
	}

	public function onedrive_menu() {
		$this->render_pro_upgrade_notice(
			__( 'OneDrive Settings', 'file-manager-advanced' ),
			__( 'Microsoft OneDrive integration is included in File Manager Advanced Pro.', 'file-manager-advanced' ),
			'onedrive_integration'
		);
	}

	public function googledrive_menu() {
		$this->render_pro_upgrade_notice(
			__( 'Google Drive Settings', 'file-manager-advanced' ),
			__( 'Google Drive integration is included in File Manager Advanced Pro.', 'file-manager-advanced' ),
			'googledrive_integration'
		);
	}

	public function github_menu() {
		$this->render_pro_upgrade_notice(
			__( 'GitHub Settings', 'file-manager-advanced' ),
			__( 'GitHub integration is included in File Manager Advanced Pro.', 'file-manager-advanced' ),
			'github_integration'
		);
	}

	public function aws_menu() {
		$this->render_pro_upgrade_notice(
			__( 'Amazon S3 Settings', 'file-manager-advanced' ),
			__( 'Amazon S3 storage integration is included in File Manager Advanced Pro.', 'file-manager-advanced' ),
			'amazons3_integration'
		);
	}

	public function googlecloud_menu() {
		$this->render_pro_upgrade_notice(
			__( 'Google Cloud Storage Settings', 'file-manager-advanced' ),
			__( 'Google Cloud Storage integration is included in File Manager Advanced Pro.', 'file-manager-advanced' ),
			'googlecloud_integration'
		);
	}

	/**
	 * Adminer menu
	 * @since 6.7.2
	 */
	public function adminer_menu() {
		if ( class_exists( 'AFMP\\Modules\\Adminer' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		include FMAFILEPATH . 'templates/adminer.php';
	}

	/**
	 * Blocks menu (Free upsell).
	 *
	 * @since 6.8.0
	 */
	public function blocks_menu() {
		if ( ! $this->should_register_free_blocks_menu() ) {
			wp_safe_redirect( admin_url( 'edit.php?post_type=fma_shortcode' ) );
			exit;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		include FMAFILEPATH . 'templates/blocks.php';
	}

	public function afmp__file_logs() {
		$this->render_pro_upgrade_notice(
			__( 'File Logs', 'file-manager-advanced' ),
			__( 'Audit file operations with detailed logs in File Manager Advanced Pro.', 'file-manager-advanced' ),
			'file_log_banner'
		);
	}

	/**
	 * Register top-level File Manager admin menus with a literal capability per fmaPer() result.
	 *
	 * @param string $fma_per Capability slug from fmaPer() or networkPer().
	 */
	private function register_file_manager_admin_menus( $fma_per ) {
		switch ( $fma_per ) {
			case 'read':
				$this->register_file_manager_admin_menus_for_readers();
				break;
			case 'manage_network':
				$this->register_file_manager_admin_menus_for_network_admins();
				break;
			default:
				$this->register_file_manager_admin_menus_for_site_admins();
				break;
		}
	}

	private function register_file_manager_admin_menus_for_readers() {
		$this->register_file_manager_admin_menus_core( 'read' );
	}

	private function register_file_manager_admin_menus_for_network_admins() {
		$this->register_file_manager_admin_menus_core( 'manage_network' );
	}

	private function register_file_manager_admin_menus_for_site_admins() {
		$this->register_file_manager_admin_menus_core( 'manage_options' );
	}

	/**
	 * @param string $menu_capability Literal capability for add_menu_page (read|manage_network|manage_options).
	 */
	private function register_file_manager_admin_menus_core( $menu_capability ) {
		$has_react_admin = function_exists( 'fma_has_react_admin_navigation' ) && fma_has_react_admin_navigation();

		if ( 'read' === $menu_capability ) {
			add_menu_page(
				__( 'File Manager', 'file-manager-advanced' ),
				__( 'File Manager', 'file-manager-advanced' ),
				'read',
				'file_manager_advanced_ui',
				array( $this, 'file_manager_advanced_ui' ),
				plugins_url( 'assets/icon/fma-menu.png', __FILE__ ),
				4
			);
		} elseif ( 'manage_network' === $menu_capability ) {
			add_menu_page(
				__( 'File Manager', 'file-manager-advanced' ),
				__( 'File Manager', 'file-manager-advanced' ),
				'manage_network',
				'file_manager_advanced_ui',
				array( $this, 'file_manager_advanced_ui' ),
				plugins_url( 'assets/icon/fma-menu.png', __FILE__ ),
				4
			);
		} else {
			add_menu_page(
				__( 'File Manager', 'file-manager-advanced' ),
				__( 'File Manager', 'file-manager-advanced' ),
				'manage_options',
				'file_manager_advanced_ui',
				array( $this, 'file_manager_advanced_ui' ),
				plugins_url( 'assets/icon/fma-menu.png', __FILE__ ),
				4
			);
		}

		if ( $has_react_admin ) {
			remove_submenu_page( 'file_manager_advanced_ui', 'file_manager_advanced_ui' );
			if ( 'read' === $menu_capability ) {
				add_submenu_page(
					'file_manager_advanced_ui',
					__( 'Dashboard', 'file-manager-advanced' ),
					__( 'Dashboard', 'file-manager-advanced' ),
					'read',
					'file_manager_advanced_dashboard',
					array( $this, 'file_manager_advanced_dashboard' )
				);
			} elseif ( 'manage_network' === $menu_capability ) {
				add_submenu_page(
					'file_manager_advanced_ui',
					__( 'Dashboard', 'file-manager-advanced' ),
					__( 'Dashboard', 'file-manager-advanced' ),
					'manage_network',
					'file_manager_advanced_dashboard',
					array( $this, 'file_manager_advanced_dashboard' )
				);
			} else {
				add_submenu_page(
					'file_manager_advanced_ui',
					__( 'Dashboard', 'file-manager-advanced' ),
					__( 'Dashboard', 'file-manager-advanced' ),
					'manage_options',
					'file_manager_advanced_dashboard',
					array( $this, 'file_manager_advanced_dashboard' )
				);
			}
		} elseif ( 'read' === $menu_capability ) {
			add_submenu_page(
				'file_manager_advanced_ui',
				__( 'Advanced File Manager', 'file-manager-advanced' ),
				__( 'File Manager', 'file-manager-advanced' ),
				'read',
				'file_manager_advanced_ui',
				array( $this, 'file_manager_advanced_ui' )
			);
		} elseif ( 'manage_network' === $menu_capability ) {
			add_submenu_page(
				'file_manager_advanced_ui',
				__( 'Advanced File Manager', 'file-manager-advanced' ),
				__( 'File Manager', 'file-manager-advanced' ),
				'manage_network',
				'file_manager_advanced_ui',
				array( $this, 'file_manager_advanced_ui' )
			);
		} else {
			add_submenu_page(
				'file_manager_advanced_ui',
				__( 'Advanced File Manager', 'file-manager-advanced' ),
				__( 'File Manager', 'file-manager-advanced' ),
				'manage_options',
				'file_manager_advanced_ui',
				array( $this, 'file_manager_advanced_ui' )
			);
		}
	}

	/**
	 * Fma permissions
	 */
	public function fmaPer() {
		$settings               = $this->get();
		$user                   = wp_get_current_user();
		$allowed_fma_user_roles = isset( $settings['fma_user_roles'] ) ? $settings['fma_user_roles'] : array( 'administrator' );

		if ( ! in_array( 'administrator', $allowed_fma_user_roles, true ) ) {
			$fma_user_roles = array_merge( array( 'administrator' ), $allowed_fma_user_roles );
		} else {
			$fma_user_roles = $allowed_fma_user_roles;
		}

		$checkUserRoleExistance = array_intersect( $fma_user_roles, $user->roles );

		if ( count( $checkUserRoleExistance ) > 0 && ! in_array( 'administrator', $checkUserRoleExistance, true ) ) {
			$fmaPer = 'read';
		} else {
			$fmaPer = 'manage_options';
		}
		return $fmaPer;
	}

	/**
	 * True when the user may open File Manager but must not see settings/admin tabs (non-administrator in fma_user_roles).
	 *
	 * @return bool
	 */
	public static function is_file_manager_only_user() {
		if ( ! is_user_logged_in() || current_user_can( 'manage_options' ) ) {
			return false;
		}

		$settings = get_option( 'fmaoptions' );
		if ( ! is_array( $settings ) ) {
			return false;
		}

		$user                   = wp_get_current_user();
		$allowed_fma_user_roles = isset( $settings['fma_user_roles'] ) && is_array( $settings['fma_user_roles'] )
			? $settings['fma_user_roles']
			: array( 'administrator' );

		if ( ! in_array( 'administrator', $allowed_fma_user_roles, true ) ) {
			$fma_user_roles = array_merge( array( 'administrator' ), $allowed_fma_user_roles );
		} else {
			$fma_user_roles = $allowed_fma_user_roles;
		}

		$check_user_role_existance = array_intersect( $fma_user_roles, $user->roles );
		if ( count( $check_user_role_existance ) === 0 ) {
			return false;
		}

		return ! in_array( 'administrator', $check_user_role_existance, true );
	}

	/**
	 * Redirect FM-only users away from other AFM admin pages (DB Access, legacy settings URLs, etc.).
	 */
	public function restrict_fm_only_admin_access() {
		if ( ! self::is_file_manager_only_user() ) {
			return;
		}

		if ( ! is_admin() || wp_doing_ajax() ) {
			return;
		}

		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request data; capability or connector auth applies.
		if ( $page === '' || $page === 'file_manager_advanced_ui' ) {
			return;
		}

		$blocked_pages = array(
			'afmp-adminer',
			'afm-blocks',
		);
		if ( in_array( $page, $blocked_pages, true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=file_manager_advanced_ui#/filemanager' ) );
			exit;
		}

		$blocked_prefixes = array(
			'file_manager_advanced',
			'afmp-',
			'fma_',
		);

		foreach ( $blocked_prefixes as $prefix ) {
			if ( strpos( $page, $prefix ) === 0 ) {
				wp_safe_redirect( admin_url( 'admin.php?page=file_manager_advanced_ui#/filemanager' ) );
				exit;
			}
		}
	}

	/**
	 * Hide all File Manager submenus except the main UI entry for FM-only roles.
	 */
	public function trim_fm_submenus_for_restricted_users() {
		if ( ! self::is_file_manager_only_user() ) {
			return;
		}

		global $submenu;
		if ( ! isset( $submenu['file_manager_advanced_ui'] ) || ! is_array( $submenu['file_manager_advanced_ui'] ) ) {
			return;
		}

		if ( function_exists( 'fma_has_react_admin_navigation' ) && fma_has_react_admin_navigation() ) {
			remove_submenu_page( 'file_manager_advanced_ui', 'file_manager_advanced_dashboard' );
			remove_submenu_page( 'file_manager_advanced_ui', 'afmp-adminer' );
			remove_submenu_page( 'file_manager_advanced_ui', 'afm-blocks' );
			return;
		}

		$trimmed = array();
		foreach ( $submenu['file_manager_advanced_ui'] as $item ) {
			if ( isset( $item[2] ) && $item[2] === 'file_manager_advanced_ui' ) {
				$trimmed[] = $item;
				break;
			}
		}

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Trim duplicate submenu slug.
		$submenu['file_manager_advanced_ui'] = $trimmed;
	}

	/**
	 * Fma - Network Permissions
	 */
	public function networkPer() {
		$settings               = $this->get();
		$user                   = wp_get_current_user();
		$allowed_fma_user_roles = isset( $settings['fma_user_roles'] ) ? $settings['fma_user_roles'] : array();

		$fma_user_roles = $allowed_fma_user_roles;

		$checkUserRoleExistance = array_intersect( $fma_user_roles, $user->roles );

		if ( count( $checkUserRoleExistance ) > 0 ) {
			if ( ! in_array( 'administrator', $checkUserRoleExistance, true ) ) {
				$fmaPer = 'read';
			} elseif ( class_fma_permissions::is_network_authority() ) {
				$fmaPer = 'manage_options';
			} else {
				$fmaPer = 'read';
			}
		} else {
			$fmaPer = 'manage_network';
		}
		return $fmaPer;
	}
	/**
	 * Diaplying AFM
	 */
	public function file_manager_advanced_ui() {
		if ( class_fma_permissions::current_user_can_capability( $this->fmaPer() ) ) {
			include 'pages/main.php';
		}
	}

	/**
	 * Redirect legacy dashboard submenu slug to the React shell hash route.
	 */
	public function redirect_dashboard_to_react_url() {
		if ( ! class_fma_permissions::current_user_can_capability( $this->fmaPer() ) ) {
			return;
		}

		$target = admin_url( 'admin.php?page=file_manager_advanced_ui' ) . '#/dashboard';
		// Hash routes are not preserved by wp_safe_redirect().
		wp_redirect( $target ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Dashboard submenu callback (redirect runs on load-* before this renders).
	 */
	public function file_manager_advanced_dashboard() {
		$this->redirect_dashboard_to_react_url();
	}

	/**
	 * Settings
	 */
	public function file_manager_advanced_controls() {
		if ( class_fma_permissions::user_can_manage_plugin_settings() ) {
			include 'pages/controls.php';
		}
	}
	/**
	 * Shortcode
	 */
	public function file_manager_advanced_shortcodes() {
		if ( current_user_can( 'manage_options' ) ) {
			include 'pages/buy_shortcode.php';
		}
	}
	/**
	 * Saving Options
	 */
	public function save() {
		$fma_form_nonce = isset( $_POST['_fmaform'] ) ? sanitize_text_field( wp_unslash( $_POST['_fmaform'] ) ) : '';
		if ( isset( $_POST['submit'] ) && '' !== $fma_form_nonce && wp_verify_nonce( $fma_form_nonce, 'fmaform' ) ) {
			if ( ! class_fma_permissions::user_can_manage_plugin_settings() ) {
				wp_die( esc_html__( 'You do not have permission to save these settings.', 'file-manager-advanced' ) );
			}
			esc_html_e( 'Saving options, Please wait...', 'file-manager-advanced' );
			$save        = array();
			$defaultRole = array( 'administrator' );
			if ( is_multisite() ) {
				$defaultRole = array();
			}
			$public_path_type         = isset( $_POST['public_path_type'] ) && 'outside' === sanitize_text_field( wp_unslash( $_POST['public_path_type'] ) ) ? 'outside' : 'inside';
			$public_dir               = isset( $_POST['public_path'] ) ? sanitize_text_field( wp_unslash( $_POST['public_path'] ) ) : '';
			$public_dir_outside       = isset( $_POST['public_path_outside'] ) ? sanitize_text_field( wp_unslash( $_POST['public_path_outside'] ) ) : '';
			$save['fma_user_roles']   = isset( $_POST['fma_user_role'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['fma_user_role'] ) ) : $defaultRole;
			$save['fma_theme']        = isset( $_POST['fma_theme'] ) ? sanitize_text_field( wp_unslash( $_POST['fma_theme'] ) ) : 'light';
			$save['fma_locale']       = isset( $_POST['fma_locale'] ) ? sanitize_text_field( wp_unslash( $_POST['fma_locale'] ) ) : 'en';
			$save['public_path_type'] = $public_path_type;
			$raw_public_path          = ( 'outside' === $public_path_type ) ? $public_dir_outside : $public_dir;
			$save['public_path']      = class_fma_permissions::sanitize_public_path_for_save( $raw_public_path, $public_path_type );
			$save['public_url']       = isset( $_POST['public_url'] ) ? esc_url_raw( wp_unslash( $_POST['public_url'] ) ) : '';
			//25122022
			$save['upload_max_size']    = isset( $_POST['upload_max_size'] ) ? sanitize_text_field( wp_unslash( $_POST['upload_max_size'] ) ) : '0';
			$save['display_ui_options'] = isset( $_POST['display_ui_options'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['display_ui_options'] ) ) : array();
			$save['hide_path']          = isset( $_POST['hide_path'] ) ? sanitize_text_field( wp_unslash( $_POST['hide_path'] ) ) : 0;
			$save['enable_trash']       = isset( $_POST['enable_trash'] ) ? sanitize_text_field( wp_unslash( $_POST['enable_trash'] ) ) : 0;
			$save['enable_htaccess']    = isset( $_POST['enable_htaccess'] ) ? sanitize_text_field( wp_unslash( $_POST['enable_htaccess'] ) ) : 0;
			$save['fma_upload_allow']   = isset( $_POST['fma_upload_allow'] ) ? sanitize_text_field( wp_unslash( $_POST['fma_upload_allow'] ) ) : 'all';
			$save['fma_cm_theme']       = isset( $_POST['fma_cm_theme'] ) ? sanitize_text_field( wp_unslash( $_POST['fma_cm_theme'] ) ) : 'default';
			$save['fma_debug_enabled']  = isset( $_POST['fma_debug_enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['fma_debug_enabled'] ) ) : 0;
			$u                          = update_option( 'fmaoptions', $save );
			if ( $u && class_exists( 'class_fma_permissions' ) ) {
				class_fma_permissions::invalidate_public_files_routing_cache();
			}
			if ( $u ) {
				$this->f( '?page=file_manager_advanced_controls&status=1' );
			} else {
				$this->f( '?page=file_manager_advanced_controls&status=2' );
			}
		}
	}
	/**
	 * Sanitize directory path
	 */
	public function afm_sanitize_directory( $path = '' ) {
		if ( ! empty( $path ) ) {
			$path = str_replace( '..', '', htmlentities( trim( $path ) ) );
		}
		return $path;
	}
	/**
	 * Getting Options
	 */
	public function get() {
		return get_option( 'fmaoptions' );
	}
	/**
	 * Diplay Notices
	 */
	public function notice( $type, $message ) {
		if ( isset( $type ) && ! empty( $type ) ) {
			$class = ( $type === '1' ) ? 'updated' : 'error';
			return '<div class="' . esc_attr( $class ) . ' notice">
		  <p>' . esc_html( $message ) . '</p>
		  </div>';
		}
	}
	/**
	 * Redirection
	 */
	public function f( $u ) {
		$url = esc_url_raw( $u );
		wp_register_script( 'fma-redirect-script', '', array(), defined( 'FMA_VERSION' ) ? FMA_VERSION : '1.0.0' ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NotInFooter -- Admin script must load in header for inline config.
		wp_enqueue_script( 'fma-redirect-script' );
		wp_add_inline_script(
			'fma-redirect-script',
			' window.location.href="' . $url . '" ;'
		);
	}
	public static function shortcodeUpdateNotice() {
		if ( ! class_exists( 'file_manager_advanced_shortcode' ) ) {
			return '';
		}

		$account_url = 'https://advancedfilemanager.com/my-account/';
		$message     = '';

		if ( defined( 'fmas_ver' ) && version_compare( (string) fmas_ver, '2.4.1', '<' ) ) {
			$message = sprintf(
				/* translators: 1: addon version number */
				__( '<strong>Advanced File manager shortcode addon update:</strong> You are using version <strong>%1$s</strong> we recommend you to update to latest version. If you did not receive update please download from <a href="%2$s" target="_blank" rel="noopener noreferrer">my account</a> page.', 'file-manager-advanced' ),
				esc_html( (string) fmas_ver ),
				esc_url( $account_url )
			);
		} elseif ( ! defined( 'fmas_ver' ) ) {
			$message = sprintf(
				/* translators: %s: my account URL */
				__( '<strong>Advanced File manager shortcode addon update:</strong> You are using old version, we recommend you to update to latest version. If you did not receive update please download from <a href="%s" target="_blank" rel="noopener noreferrer">my account</a> page.', 'file-manager-advanced' ),
				esc_url( $account_url )
			);
		}

		if ( $message === '' ) {
			return '';
		}

		return '<div class="error notice" style="background: #f7dfdf"><p>' . wp_kses_post( $message ) . '</p></div>';
	}
	/**
	 * Get User Roles
	 */
	public function wpUserRoles() {
		global $wp_roles;
		return $wp_roles->roles;
	}
}


