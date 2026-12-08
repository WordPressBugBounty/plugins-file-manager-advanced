<?php
/**
 * File Manager Advanced Rest API Controller
 * @since 5.3.0
 *
 * @package File Manager Advanced
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- REST controller; FMA_* / fma_* are established API.

if ( ! class_exists( 'FMA_Controller' ) ) :
	/**
	 * File Manager Advanced Rest API Controller
	 * @since 5.3.0
	 */
	class FMA_Controller {

		/**
		 * Singleton Instance
		 * @since 5.3.0
		 *
		 * @var FMA_Controller $instance Instance.
		 */
		private static $instance = null;

		/**
		 * Rest API Namespace
		 * @since 5.3.0
		 *
		 * @var string $namespace Rest API Namespace.
		 */
		private $namespace = 'file-manager-advanced/v1';

		/**
		 * File Manager Advanced Rest API Controller Constructor
		 * @since 5.3.0
		 */
		private function __construct() {
			add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
		}

		/**
		 * Rest API Init
		 * @since 5.3.0
		 *
		 * @param WP_REST_Server $wp_rest_server Rest API Namespace.
		 */
		public function rest_api_init( $wp_rest_server ) {
			$has_pro = $this->is_pro_available();

			register_rest_route(
				$this->namespace,
				'/storage-usage',
				array(
					'methods'             => $wp_rest_server::READABLE,
					'permission_callback' => array( $this, 'settings_management_permission_callback' ),
					'callback'            => array( $this, 'get_storage_usage' ),
				)
			);

			register_rest_route(
				$this->namespace,
				'/roles-counts',
				array(
					'methods'             => $wp_rest_server::READABLE,
					'permission_callback' => array( $this, 'settings_management_permission_callback' ),
					'callback'            => array( $this, 'get_roles_counts' ),
				)
			);

			register_rest_route(
				$this->namespace,
				'/integrations-status',
				array(
					'methods'             => $wp_rest_server::READABLE,
					'permission_callback' => array( $this, 'settings_management_permission_callback' ),
					'callback'            => array( $this, 'get_integrations_status' ),
				)
			);

			register_rest_route(
				$this->namespace,
				'/recent-files',
				array(
					'methods'             => $wp_rest_server::READABLE,
					'permission_callback' => array( $this, 'settings_management_permission_callback' ),
					'callback'            => array( $this, 'get_recent_files' ),
				)
			);

			register_rest_route(
				$this->namespace,
				'/plugin-settings',
				array(
					'methods'             => $wp_rest_server::READABLE,
					'permission_callback' => array( $this, 'settings_management_permission_callback' ),
					'callback'            => array( $this, 'get_plugin_settings' ),
				)
			);

			register_rest_route(
				$this->namespace,
				'/settings',
				array(
					'methods'             => $wp_rest_server::READABLE,
					// Editors with FM access need GET settings for elFinder theme/UI reinit (not only admins).
					'permission_callback' => array( $this, 'permission_callback' ),
					'callback'            => array( $this, 'get_settings' ),
				)
			);

			register_rest_route(
				$this->namespace,
				'/settings',
				array(
					'methods'             => $wp_rest_server::CREATABLE,
					'permission_callback' => array( $this, 'settings_management_permission_callback' ),
					'callback'            => array( $this, 'save_settings' ),
				)
			);

			register_rest_route(
				$this->namespace,
				'/hide-banner',
				array(
					'methods'             => $wp_rest_server::CREATABLE,
					'permission_callback' => array( $this, 'settings_management_permission_callback' ),
					'callback'            => array( $this, 'hide_banner' ),
				)
			);

			register_rest_route(
				$this->namespace,
				'/minimize-maximize-banner',
				array(
					'methods'             => $wp_rest_server::CREATABLE,
					'permission_callback' => array( $this, 'settings_management_permission_callback' ),
					'callback'            => array( $this, 'minimize_maximize_banner' ),
				)
			);
		}

		/**
		 * Permission Callback
		 *
		 * @return bool
		 */
		public function permission_callback() {
			if ( ! class_exists( 'class_fma_permissions' ) ) {
				require_once dirname( __DIR__ ) . '/class_fma_permissions.php';
			}

			return class_fma_permissions::user_has_file_manager_access();
		}

		/**
		 * Settings and site-wide configuration (stricter on multisite).
		 *
		 * @return bool
		 */
		public function settings_management_permission_callback() {
			if ( ! class_exists( 'class_fma_permissions' ) ) {
				require_once dirname( __DIR__ ) . '/class_fma_permissions.php';
			}

			return class_fma_permissions::user_can_manage_plugin_settings();
		}

		/**
		 * Whether Pro functionality is available in the current runtime.
		 *
		 * @return bool
		 */
		private function is_pro_available() {
			$has_pro = (bool) apply_filters( 'fma__has_pro', false );
			if ( ! $has_pro && class_exists( 'file_manager_advanced_shortcode' ) ) {
				$has_pro = true;
			}
			return $has_pro;
		}

		/**
		 * Hide Banner
		 *
		 * @param WP_REST_Request $request Rest API Request.
		 * @return WP_REST_Response
		 */
		public function hide_banner( $unused_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Required callback signature.
			update_option( '_fma_banner_hide', 'yes' );
			return new WP_REST_Response( array( 'success' => true ), 200 );
		}

		/**
		 * Minimize Maximize Banner
		 *
		 * @param WP_REST_Request $request Rest API Request.
		 * @return WP_REST_Response
		 */
		public function minimize_maximize_banner( $request ) {
			$action = sanitize_text_field( wp_unslash( (string) $request->get_param( 'action' ) ) );
			update_option( '_fma_banner_minimize', $action );
			return new WP_REST_Response( array( 'success' => true ), 200 );
		}

		/**
		 * Get user counts by role (for Roles & Counts card)
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response
		 */
		public function get_roles_counts( $unused_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Required callback signature.
			global $wp_roles, $wpdb;
			$roles               = $wp_roles ? $wp_roles->roles : array();
			$result              = array();
			$table               = $wpdb->prefix . 'fma_addon_shortcodes';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema probe for optional Pro table.
			$has_shortcode_table = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );

			$settings      = get_option( 'fmaoptions' );
			$allowed_roles = array( 'administrator' );
			if ( isset( $settings['fma_user_roles'] ) && is_array( $settings['fma_user_roles'] ) ) {
				$allowed_roles = array_unique( array_merge( $allowed_roles, array_map( 'sanitize_text_field', $settings['fma_user_roles'] ) ) );
			}
			foreach ( $roles as $role_key => $role ) {
				$user_query          = new WP_User_Query(
					array(
						'role'   => $role_key,
						'fields' => 'ID',
						'number' => 1,
					)
				);
				$count               = in_array( $role_key, $allowed_roles, true ) ? (int) $user_query->get_total() : 0;
				$shortcodes_for_role = 0;
				if ( $has_shortcode_table ) {
					$like                = '%' . $wpdb->esc_like( $role_key ) . '%';
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix; esc_sql for identifier.
					$shortcodes_for_role = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . esc_sql( $table ) . '` WHERE `shortcode_data` LIKE %s', $like ) );
				}
				$result[] = array(
					'key'          => $role_key,
					'label'        => isset( $role['name'] ) ? $role['name'] : $role_key,
					'file_manager' => $count,
					'shortcodes'   => $shortcodes_for_role,
				);
			}
			return new WP_REST_Response( array( 'roles' => $result ), 200 );
		}

		/**
		 * Quick Integrations connection status (heuristic)
		 */
		public function get_integrations_status( $unused_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Required callback signature.
			if ( ! $this->is_pro_available() ) {
				return new WP_REST_Response(
					array(
						'connected' => array(
							'github'        => false,
							'onedrive'      => false,
							'googledrive'   => false,
							'googlecloud'   => false,
							'dropbox'       => false,
							'amazonses'     => false,
							'pcloud'        => false,
							'cloudflare-r2' => false,
							'cloudflarer2'  => false,
							'wasabi'        => false,
							'ai'            => false,
						),
					),
					200
				);
			}

			return new WP_REST_Response( array( 'connected' => array() ), 200 );
		}

		/**
		 * Get recent files and quick access directories
		 * @return WP_REST_Response
		 */
		public function get_recent_files( $unused_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Required callback signature.
			$root         = WP_CONTENT_DIR;
			$recent_files = array();
			$quick_dirs   = array(
				array(
					'name'       => 'Uploads',
					'path'       => wp_upload_dir()['basedir'],
					'short_path' => '/wp-content/uploads',
				),
				array(
					'name'       => 'Themes',
					'path'       => get_theme_root(),
					'short_path' => '/wp-content/themes',
				),
				array(
					'name'       => 'Plugins',
					'path'       => WP_PLUGIN_DIR,
					'short_path' => '/wp-content/plugins',
				),
			);

			// Get recent files (last 10 modified)
			if ( is_dir( $root ) ) {
				$files    = array();
				$iterator = new RecursiveIteratorIterator(
					new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
					RecursiveIteratorIterator::LEAVES_ONLY
				);
				foreach ( $iterator as $file ) {
					if ( $file->isFile() ) {
						$files[] = array(
							'path'  => $file->getPathname(),
							'name'  => $file->getFilename(),
							'size'  => $file->getSize(),
							'mtime' => $file->getMTime(),
							'ext'   => strtolower( pathinfo( $file->getFilename(), PATHINFO_EXTENSION ) ),
						);
					}
					// Limit to avoid memory issues - we only need the most recent
					if ( count( $files ) > 1000 ) {
						break;
					}
				}
				// Sort by modification time (newest first)
				usort(
					$files,
					function ( $a, $b ) {
						return $b['mtime'] - $a['mtime'];
					}
				);
				// Take top 10
				$recent_files = array_slice( $files, 0, 10 );
			}

			// Format files with relative paths
			foreach ( $recent_files as &$file ) {
				$file['relative_path'] = str_replace( ABSPATH, '/', $file['path'] );
				$file['time']          = gmdate( 'Y-m-d H:i:s', $file['mtime'] );
				unset( $file['mtime'] );
			}

			// Format quick directories with sizes
			foreach ( $quick_dirs as &$dir ) {
				if ( is_dir( $dir['path'] ) ) {
					$dir['exists'] = true;
					$size          = 0;
					$count         = 0;
					$iterator      = new RecursiveIteratorIterator(
						new RecursiveDirectoryIterator( $dir['path'], FilesystemIterator::SKIP_DOTS ),
						RecursiveIteratorIterator::LEAVES_ONLY
					);
					foreach ( $iterator as $file ) {
						if ( $file->isFile() ) {
							$size += $file->getSize();
							++$count;
						}
					}
					$dir['size']  = $size;
					$dir['files'] = $count;
				} else {
					$dir['exists'] = false;
					$dir['size']   = 0;
					$dir['files']  = 0;
				}
			}

			return new WP_REST_Response(
				array(
					'recent_files' => $recent_files,
					'quick_dirs'   => $quick_dirs,
				),
				200
			);
		}

		/**
		 * Get plugin settings and info
		 * @return WP_REST_Response
		 */
		public function get_plugin_settings( $unused_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Required callback signature.
			// Get plugin version
			$plugin_data = get_file_data( plugin_dir_path( dirname( __DIR__ ) ) . 'file_manager_advanced.php', array( 'Version' => 'Version' ), 'plugin' );
			$version     = isset( $plugin_data['Version'] ) ? $plugin_data['Version'] : '5.4.5';

			// Get plugin settings from options
			$fmaoptions = get_option( 'fmaoptions', array() );

			// Root directory
			if ( isset( $fmaoptions['public_path'] ) && ! empty( $fmaoptions['public_path'] ) ) {
				$root_dir = $fmaoptions['public_path'];
			} else {
				$root_dir = isset( $fmaoptions['root'] ) ? $fmaoptions['root'] : ABSPATH;
			}
			if ( empty( $root_dir ) ) {
				$root_dir = ABSPATH;
			}

			// Who can access (user roles)
			$allowed_roles = isset( $fmaoptions['fma_user_roles'] ) ? $fmaoptions['fma_user_roles'] : array( 'administrator' );
			if ( ! is_array( $allowed_roles ) ) {
				$allowed_roles = array( 'administrator' );
			}
			$roles_display = array();
			$wp_roles      = wp_roles();
			foreach ( $allowed_roles as $role ) {
				if ( isset( $wp_roles->roles[ $role ] ) ) {
					$roles_display[] = $wp_roles->roles[ $role ]['name'];
				}
			}

			// Theme
			if ( isset( $fmaoptions['fma_theme'] ) && ! empty( $fmaoptions['fma_theme'] ) ) {
				$theme = $fmaoptions['fma_theme'];
			} else {
				$theme = isset( $fmaoptions['theme'] ) ? $fmaoptions['theme'] : 'default';
			}

			$themes_map = array(
				'light'     => __( 'Default', 'file-manager-advanced' ),
				'mono'      => __( 'Mono', 'file-manager-advanced' ),
				'dark'      => __( 'Material Dark', 'file-manager-advanced' ),
				'm-light'   => __( 'Material Light', 'file-manager-advanced' ),
				'grey'      => __( 'Material Grey', 'file-manager-advanced' ),
				'windows10' => __( 'Windows 10', 'file-manager-advanced' ),
				'bootstrap' => __( 'Bootstrap', 'file-manager-advanced' ),
			);

			if ( isset( $themes_map[ $theme ] ) ) {
				$theme_display = $themes_map[ $theme ];
			} else {
				$theme_display = ucfirst( str_replace( array( '-', '_' ), ' ', $theme ) );
			}

			// Security features
			$hide_path         = isset( $fmaoptions['hide_path'] ) ? $fmaoptions['hide_path'] : 'no';
			$hide_path_display = ( 'yes' === $hide_path ) ? 'Enabled' : 'Disabled';

			// Settings URLs
			$settings_url     = admin_url( 'admin.php?page=file_manager_advanced_controls' );
			$file_manager_url = admin_url( 'admin.php?page=file_manager_advanced_ui' );

			return new WP_REST_Response(
				array(
					'version'               => $version,
					'root_directory'        => $root_dir,
					'allowed_roles'         => $allowed_roles,
					'allowed_roles_display' => $roles_display,
					'theme'                 => $theme,
					'theme_display'         => $theme_display,
					'hide_path'             => $hide_path,
					'hide_path_display'     => $hide_path_display,
					'settings_url'          => $settings_url,
					'file_manager_url'      => $file_manager_url,
				),
				200
			);
		}

		/**
		 * Storage usage for the configured file manager root.
		 * @return WP_REST_Response
		 */
		public function get_storage_usage( $request ) {
			require_once __DIR__ . '/class-afm-storage-stats.php';

			$force_refresh = is_object( $request ) && method_exists( $request, 'get_param' ) && $request->get_param( 'refresh' ) === '1';

			try {
				$data = AFM_Storage_Stats::get_usage( $force_refresh );
			} catch ( \Throwable $e ) {
				// AFM-963: TasteWP / low-resource hosts can fatally abort the scan.
				$data = AFM_Storage_Stats::get_fallback_response( $e->getMessage() );
			}

			if ( ! is_array( $data ) || empty( $data['breakdown'] ) ) {
				$data = AFM_Storage_Stats::get_fallback_response( 'Invalid storage payload' );
			}

			return new WP_REST_Response( $data, 200 );
		}

		/**
		 * Clear cached dashboard storage stats.
		 */
		public function clear_storage_usage_cache() {
			require_once __DIR__ . '/class-afm-storage-stats.php';
			AFM_Storage_Stats::clear_cache();
		}

		/**
		 * Get Settings
		 * @return WP_REST_Response
		 */
		public function get_settings( $unused_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Required callback signature.
			require_once dirname( __DIR__ ) . '/class_fma_permissions.php';
			require_once dirname( __DIR__ ) . '/class_fma_main.php';
			require_once dirname( __DIR__ ) . '/class_fma_admin_menus.php';
			$admin_menus = new class_fma_admin_menus();
			$settings    = $admin_menus->get();

			// Ensure settings is always an array, even if Pro is deactivated
			if ( ! is_array( $settings ) ) {
				$settings = array();
			}

			// Set default values if settings are empty
			$default_settings = array(
				'fma_locale'     => 'en',
				'fma_cm_theme'   => 'default',
				'fma_theme'      => 'light',
				'fma_user_roles' => array( 'administrator' ),
			);
			$settings         = wp_parse_args( $settings, $default_settings );

			// Get locales - handle case where langs might not be available
			$locales = array();
			if ( isset( $admin_menus->langs ) && is_object( $admin_menus->langs ) && method_exists( $admin_menus->langs, 'locales' ) ) {
				$locales = $admin_menus->langs->locales();
			}
			if ( ! is_array( $locales ) ) {
				$locales = array();
			}

			$path                = str_replace( '\\', '/', ABSPATH );
			$url                 = function_exists( 'fma_resolve_local_volume_url' )
				? fma_resolve_local_volume_url( $settings, $path )
				: home_url( '/' );
			$public_path_ui      = class_fma_permissions::get_public_path_settings_for_ui( $settings );
			$public_root_path    = $public_path_ui['public_root_path'];
			$public_path_suffix  = $public_path_ui['public_path_suffix'];
			$public_path_outside = $public_path_ui['public_path_outside'];
			$public_path_type    = $public_path_ui['public_path_type'];
			$public_url          = isset( $settings['public_url'] ) && ! empty( $settings['public_url'] ) ? $settings['public_url'] : $url;

			// Get roles - handle case where method might not be available
			$roles = array();
			if ( method_exists( $admin_menus, 'wpUserRoles' ) ) {
				$roles = $admin_menus->wpUserRoles();
			}
			if ( ! is_array( $roles ) ) {
				$roles = array();
			}

			// Get CodeMirror themes - handle case where class might not be available
			$cm_themes = array();
			if ( class_exists( 'class_fma_main' ) && method_exists( 'class_fma_main', 'cm_themes' ) ) {
				$cm_themes = class_fma_main::cm_themes();
			}
			if ( ! is_array( $cm_themes ) ) {
				$cm_themes = array();
			}

			// Get themes list
			$themes  = array(
				'light'     => array(
					'title' => __( 'Default', 'file-manager-advanced' ),
					'pro'   => false,
				),
				'mono'      => array(
					'title' => __( 'Mono', 'file-manager-advanced' ),
					'pro'   => false,
				),
				'dark'      => array(
					'title' => __( 'Material Dark', 'file-manager-advanced' ),
					'pro'   => true,
				),
				'm-light'   => array(
					'title' => __( 'Material Light', 'file-manager-advanced' ),
					'pro'   => true,
				),
				'grey'      => array(
					'title' => __( 'Material Grey', 'file-manager-advanced' ),
					'pro'   => true,
				),
				'windows10' => array(
					'title' => __( 'Windows 10', 'file-manager-advanced' ),
					'pro'   => true,
				),
				'bootstrap' => array(
					'title' => __( 'Bootstrap', 'file-manager-advanced' ),
					'pro'   => true,
				),
			);
			$has_pro = $this->is_pro_available();
			if ( ! $has_pro ) {
				$themes                           = array_filter(
					$themes,
					function ( $theme ) {
						return empty( $theme['pro'] );
					}
				);
				$cm_themes                        = array_values(
					array_filter(
						$cm_themes,
						function ( $theme ) {
							return empty( $theme['pro'] );
						}
					)
				);
				$settings['blocked_integrations'] = array();
				if ( isset( $settings['fma_theme'] ) && ! empty( $settings['fma_theme'] ) && isset( $themes[ $settings['fma_theme'] ] ) === false ) {
					$settings['fma_theme'] = 'light';
				}
				$free_cm_theme_titles = array_map(
					function ( $theme ) {
						return isset( $theme['title'] ) ? $theme['title'] : '';
					},
					$cm_themes
				);
				if ( isset( $settings['fma_cm_theme'] ) && ! in_array( $settings['fma_cm_theme'], $free_cm_theme_titles, true ) ) {
					$settings['fma_cm_theme'] = 'default';
				}
			}

			// Get UI options - always return the full list of available options (not the saved selections)
			// This is used to show all checkboxes in the UI
			// The saved display_ui_options in settings is what the user has selected
			$ui_options = defined( 'FMA_UI' ) ? FMA_UI : array( 'toolbar', 'tree', 'path', 'stat' );

			$fm_public_root_path = ABSPATH;
			if ( isset( $settings['public_path'] ) && ! empty( $settings['public_path'] ) ) {
				$fm_public_root_path = $settings['public_path'];
			}
			$public_url_wordpress_alias = function_exists( 'fma_public_root_can_serve_url_alias' )
				&& fma_public_root_can_serve_url_alias( $settings, $fm_public_root_path );
			$public_files_url_prefix    = function_exists( 'fma_get_public_files_url_path_prefix' )
				? fma_get_public_files_url_path_prefix( $settings )
				: '';
			$public_url_same_origin     = ! empty( $settings['public_url'] )
				&& function_exists( 'fma_public_root_url_is_same_origin' )
				&& fma_public_root_url_is_same_origin( $settings['public_url'] );
			$sign_public_file_urls      = $public_url_wordpress_alias
				|| ( '' !== $public_files_url_prefix && $public_url_same_origin );
			$public_alias_stream_key    = '';

			return new WP_REST_Response(
				array(
					'settings'            => $settings,
					'locales'             => $locales,
					'path'                => $path,
					'public_root_path'    => $public_root_path,
					'public_path_type'    => $public_path_type,
					'public_path_suffix'  => $public_path_suffix,
					'public_path_outside' => $public_path_outside,
					'public_url'          => $public_url,
					'site_url'            => site_url(),
					'url'                 => $url,
					'roles'               => $roles,
					'themes'              => $themes,
					'cm_themes'           => $cm_themes,
					'ui_options'                  => $ui_options,
					'has_pro'                     => class_fma_main::has_pro() || class_exists( 'file_manager_advanced_shortcode' ),
					'public_url_wordpress_alias'  => $public_url_wordpress_alias || ( '' !== $public_files_url_prefix && $public_url_same_origin ),
					'public_files_url_prefix'     => $public_files_url_prefix,
					'public_alias_stream_key'     => $public_alias_stream_key,
					'public_url_alias_uploads_relative' => ( '' !== $public_files_url_prefix && $public_url_same_origin )
						|| (
							class_exists( 'class_fma_permissions' )
							&& class_fma_permissions::configured_public_root_uses_url_alias_only( $settings )
						),
					'public_files_require_auth_urls'    => true,
				),
				200
			);
		}

		/**
		 * Save Settings
		 * @return WP_REST_Response
		 */
		public function save_settings( $request ) {
			if ( ! class_exists( 'class_fma_permissions' ) ) {
				require_once dirname( __DIR__ ) . '/class_fma_permissions.php';
			}
			if ( ! class_fma_permissions::user_can_manage_plugin_settings() ) {
				return new WP_Error( 'forbidden', __( 'You do not have permission to save settings.', 'file-manager-advanced' ), array( 'status' => 403 ) );
			}

			require_once dirname( __DIR__ ) . '/class_fma_main.php';
			require_once dirname( __DIR__ ) . '/class_fma_admin_menus.php';
			$admin_menus = new class_fma_admin_menus();

			$params = $request->get_json_params();
			if ( empty( $params ) ) {
				$params = $request->get_body_params();
			}
			$has_pro = $this->is_pro_available();

			// Get existing settings to preserve values not being updated
			$existing_settings = $admin_menus->get();
			if ( ! is_array( $existing_settings ) ) {
				$existing_settings = array();
			}

			$save        = array();
			$defaultRole = array( 'administrator' );
			if ( is_multisite() ) {
				$defaultRole = array();
			}

			$public_dir                = isset( $params['public_path'] ) ? sanitize_text_field( $params['public_path'] ) : '';
			$public_path_outside_param = isset( $params['public_path_outside'] ) ? sanitize_text_field( $params['public_path_outside'] ) : '';
			$public_path_type          = isset( $params['public_path_type'] ) && 'outside' === $params['public_path_type'] ? 'outside' : 'inside';
			// Only update fields that are explicitly provided in the request
			if ( isset( $params['fma_user_role'] ) ) {
				$save['fma_user_roles'] = array_map( 'sanitize_text_field', $params['fma_user_role'] );
			} else {
				$save['fma_user_roles'] = isset( $existing_settings['fma_user_roles'] ) ? $existing_settings['fma_user_roles'] : $defaultRole;
			}
			if ( isset( $params['fma_theme'] ) ) {
				$save['fma_theme'] = sanitize_text_field( $params['fma_theme'] );
			} else {
				$save['fma_theme'] = isset( $existing_settings['fma_theme'] ) ? $existing_settings['fma_theme'] : 'light';
			}
			$themes = array(
				'light'     => array( 'pro' => false ),
				'mono'      => array( 'pro' => false ),
				'dark'      => array( 'pro' => true ),
				'm-light'   => array( 'pro' => true ),
				'grey'      => array( 'pro' => true ),
				'windows10' => array( 'pro' => true ),
				'bootstrap' => array( 'pro' => true ),
			);
			if ( ! $has_pro && isset( $themes[ $save['fma_theme'] ] ) && ! empty( $themes[ $save['fma_theme'] ]['pro'] ) ) {
				$save['fma_theme'] = 'light';
			}
			if ( isset( $params['fma_locale'] ) ) {
				$save['fma_locale'] = sanitize_text_field( $params['fma_locale'] );
			} else {
				$save['fma_locale'] = isset( $existing_settings['fma_locale'] ) ? $existing_settings['fma_locale'] : 'en';
			}
			if ( isset( $params['public_path_type'] ) ) {
				$save['public_path_type'] = $public_path_type;
			} else {
				$save['public_path_type'] = isset( $existing_settings['public_path_type'] )
					? $existing_settings['public_path_type']
					: class_fma_permissions::infer_public_path_type( $existing_settings );
			}
			if ( isset( $params['public_path'] ) || isset( $params['public_path_outside'] ) || isset( $params['public_path_type'] ) ) {
				$raw_path            = ( 'outside' === $save['public_path_type'] )
					? $public_path_outside_param
					: $public_dir;
				$save['public_path'] = class_fma_permissions::sanitize_public_path_for_save( $raw_path, $save['public_path_type'] );
			} else {
				$save['public_path'] = isset( $existing_settings['public_path'] ) ? $existing_settings['public_path'] : '';
			}
			if ( isset( $params['public_url'] ) ) {
				$public_url = trim( (string) $params['public_url'] );
				if ( '' === $public_url ) {
					$save['public_url'] = class_fma_permissions::derive_public_url_for_path(
						isset( $save['public_path'] ) ? $save['public_path'] : ''
					);
				} else {
					$save['public_url'] = untrailingslashit( esc_url_raw( $public_url ) );
				}
			} else {
				$save['public_url'] = isset( $existing_settings['public_url'] ) ? $existing_settings['public_url'] : '';
			}
			if ( isset( $params['upload_max_size'] ) ) {
				$val                     = sanitize_text_field( $params['upload_max_size'] );
				$save['upload_max_size'] = ( '' === $val ) ? '0' : $val;
			} else {
				$save['upload_max_size'] = isset( $existing_settings['upload_max_size'] ) ? $existing_settings['upload_max_size'] : '0';
			}
			// Only update display_ui_options if it's explicitly provided in the request
			// This prevents clearing it when submitting from General Settings tab
			$default_ui_options = defined( 'FMA_UI' ) ? FMA_UI : array( 'toolbar', 'tree', 'path', 'stat' );
			if ( isset( $params['display_ui_options'] ) ) {
				$save['display_ui_options'] = array_map( 'sanitize_text_field', $params['display_ui_options'] );
			} elseif ( array_key_exists( 'display_ui_options', $existing_settings ) && is_array( $existing_settings['display_ui_options'] ) ) {
				// Preserve existing value (including an intentional empty array from Advanced Settings)
				$save['display_ui_options'] = $existing_settings['display_ui_options'];
			} else {
				// Never configured — default to all view types (matches legacy UI + elFinder init)
				$save['display_ui_options'] = $default_ui_options;
			}
			// Only update hide_path if it's explicitly provided in the request
			if ( isset( $params['hide_path'] ) ) {
				$save['hide_path'] = absint( $params['hide_path'] );
			} else {
				// Preserve existing value if not provided
				$save['hide_path'] = isset( $existing_settings['hide_path'] ) ? absint( $existing_settings['hide_path'] ) : 0;
			}
			// Only update enable_trash if it's explicitly provided
			if ( isset( $params['enable_trash'] ) ) {
				$save['enable_trash'] = absint( $params['enable_trash'] ) ? '1' : '0';
			} else {
				$save['enable_trash'] = isset( $existing_settings['enable_trash'] ) ? ( absint( $existing_settings['enable_trash'] ) ? '1' : '0' ) : '0';
			}
			// Only update enable_htaccess if it's explicitly provided
			if ( isset( $params['enable_htaccess'] ) ) {
				$save['enable_htaccess'] = absint( $params['enable_htaccess'] );
			} else {
				$save['enable_htaccess'] = isset( $existing_settings['enable_htaccess'] ) ? absint( $existing_settings['enable_htaccess'] ) : 0;
			}
			// Only update display_dot_files if it's explicitly provided
			if ( isset( $params['display_dot_files'] ) ) {
				$save['display_dot_files'] = absint( $params['display_dot_files'] );
			} else {
				$save['display_dot_files'] = isset( $existing_settings['display_dot_files'] ) ? absint( $existing_settings['display_dot_files'] ) : 0;
			}
			// Only update allowed_extensions if it's explicitly provided
			if ( isset( $params['allowed_extensions'] ) ) {
				$save['allowed_extensions'] = sanitize_text_field( $params['allowed_extensions'] );
			} else {
				$save['allowed_extensions'] = isset( $existing_settings['allowed_extensions'] ) ? $existing_settings['allowed_extensions'] : '';
			}
			// Only update blocked_extensions if it's explicitly provided
			if ( isset( $params['blocked_extensions'] ) ) {
				$save['blocked_extensions'] = sanitize_text_field( $params['blocked_extensions'] );
			} else {
				$save['blocked_extensions'] = isset( $existing_settings['blocked_extensions'] ) ? $existing_settings['blocked_extensions'] : '';
			}
			// Only update hidden_paths if it's explicitly provided
			if ( isset( $params['hidden_paths'] ) ) {
				$save['hidden_paths'] = sanitize_text_field( $params['hidden_paths'] );
			} else {
				$save['hidden_paths'] = isset( $existing_settings['hidden_paths'] ) ? $existing_settings['hidden_paths'] : '';
			}
			// Only update storage_type if it's explicitly provided
			if ( isset( $params['storage_type'] ) ) {
				$save['storage_type'] = sanitize_text_field( $params['storage_type'] );
			} else {
				$save['storage_type'] = isset( $existing_settings['storage_type'] ) ? $existing_settings['storage_type'] : 'Local Storage';
			}
			// Only update blocked_integrations if it's explicitly provided
			if ( $has_pro && isset( $params['blocked_integrations'] ) ) {
				$save['blocked_integrations'] = array_map( 'sanitize_text_field', $params['blocked_integrations'] );
			} elseif ( ! $has_pro ) {
				$save['blocked_integrations'] = array();
			} else {
				$save['blocked_integrations'] = isset( $existing_settings['blocked_integrations'] ) ? $existing_settings['blocked_integrations'] : array();
			}
			// Only update fma_upload_allow if it's explicitly provided
			if ( isset( $params['fma_upload_allow'] ) ) {
				$val                      = sanitize_text_field( $params['fma_upload_allow'] );
				$save['fma_upload_allow'] = ( '' === $val ) ? 'all' : $val;
			} else {
				$save['fma_upload_allow'] = isset( $existing_settings['fma_upload_allow'] ) ? $existing_settings['fma_upload_allow'] : 'all';
			}
			// Only update fma_cm_theme if it's explicitly provided
			if ( isset( $params['fma_cm_theme'] ) ) {
				$save['fma_cm_theme'] = sanitize_text_field( $params['fma_cm_theme'] );
			} else {
				$save['fma_cm_theme'] = isset( $existing_settings['fma_cm_theme'] ) ? $existing_settings['fma_cm_theme'] : 'default';
			}
			if ( ! $has_pro ) {
				$cm_themes = array();
				if ( class_exists( 'class_fma_main' ) && method_exists( 'class_fma_main', 'cm_themes' ) ) {
					$cm_themes = class_fma_main::cm_themes();
				}
				if ( ! is_array( $cm_themes ) ) {
					$cm_themes = array();
				}
				$free_cm_theme_titles = array_map(
					function ( $theme ) {
						return isset( $theme['title'] ) ? $theme['title'] : '';
					},
					array_filter(
						$cm_themes,
						function ( $theme ) {
							return empty( $theme['pro'] );
						}
					)
				);
				if ( ! in_array( $save['fma_cm_theme'], $free_cm_theme_titles, true ) ) {
					$save['fma_cm_theme'] = 'default';
				}
			}
			// Only update fma_debug_enabled if it's explicitly provided
			if ( isset( $params['fma_debug_enabled'] ) ) {
				// Handle fma_debug_enabled - can be '1', '0', 1, or 0
				$debug_enabled = $params['fma_debug_enabled'];
				// Convert to string '1' or '0' for consistency
				$save['fma_debug_enabled'] = ( $debug_enabled === '1' || $debug_enabled === 1 || $debug_enabled === true ) ? '1' : '0';
			} else {
				// Preserve existing value if not provided
				$save['fma_debug_enabled'] = isset( $existing_settings['fma_debug_enabled'] ) ? $existing_settings['fma_debug_enabled'] : '0';
			}

			// Ensure administrator is always included in fma_user_roles
			if ( empty( $save['fma_user_roles'] ) || ! in_array( 'administrator', $save['fma_user_roles'], true ) ) {
				if ( ! is_array( $save['fma_user_roles'] ) ) {
					$save['fma_user_roles'] = array();
				}
				array_unshift( $save['fma_user_roles'], 'administrator' );
				$save['fma_user_roles'] = array_unique( $save['fma_user_roles'] );
			}

			// Update option - update_option returns false if value didn't change, not necessarily an error
			// Note: $save already contains all fields with either new values or preserved existing values
			$updated = update_option( 'fmaoptions', $save );

			// If update_option returns false, check if it's because value didn't change or actual error
			// Get current saved value to compare
			$current_settings = get_option( 'fmaoptions', array() );

			// Compare arrays - if they're the same, update_option returns false but that's OK
			if ( $updated === false ) {
				// Sort arrays for comparison
				$save_sorted    = $save;
				$current_sorted = $current_settings;
				if ( isset( $save_sorted['fma_user_roles'] ) ) {
					sort( $save_sorted['fma_user_roles'] );
				}
				if ( isset( $current_sorted['fma_user_roles'] ) ) {
					sort( $current_sorted['fma_user_roles'] );
				}
				if ( isset( $save_sorted['display_ui_options'] ) ) {
					sort( $save_sorted['display_ui_options'] );
				}
				if ( isset( $current_sorted['display_ui_options'] ) ) {
					sort( $current_sorted['display_ui_options'] );
				}
				if ( $save_sorted === $current_sorted ) {
					// Value didn't change, but that's still success
					$updated = true;
				}
			}

			if ( $updated !== false ) {
				$this->clear_storage_usage_cache();
				if ( class_exists( 'class_fma_permissions' ) ) {
					class_fma_permissions::invalidate_public_files_routing_cache();
				}
				$path           = str_replace( '\\', '/', ABSPATH );
				$url            = function_exists( 'fma_resolve_local_volume_url' )
					? fma_resolve_local_volume_url( $save, $path )
					: home_url( '/' );
				$public_path_ui = class_fma_permissions::get_public_path_settings_for_ui( $save );
				$public_url     = isset( $save['public_url'] ) && ! empty( $save['public_url'] ) ? $save['public_url'] : $url;

				return new WP_REST_Response(
					array(
						'success'             => true,
						'message'             => __( 'Settings saved successfully.', 'file-manager-advanced' ),
						'settings'            => $save,
						'public_root_path'    => $public_path_ui['public_root_path'],
						'public_path_type'    => $public_path_ui['public_path_type'],
						'public_path_suffix'  => $public_path_ui['public_path_suffix'],
						'public_path_outside' => $public_path_ui['public_path_outside'],
						'public_url'          => $public_url,
						'site_url'            => site_url(),
						'url'                 => $url,
					),
					200
				);
			} else {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
					error_log( 'AFM Settings Save Error: Failed to update fmaoptions.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Logged only when WP_DEBUG is enabled.
				}
				return new WP_Error( 'save_failed', __( 'Failed to save settings.', 'file-manager-advanced' ), array( 'status' => 500 ) );
			}
		}


		/**
		 * Get Singleton Instance
		 * @since 5.3.0
		 *
		 * @return FMA_Controller
		 */
		public static function get_instance() {

			if ( is_null( self::$instance ) ) {
				self::$instance = new FMA_Controller();
			}

			return self::$instance;
		}
	}

	FMA_Controller::get_instance();
endif;
