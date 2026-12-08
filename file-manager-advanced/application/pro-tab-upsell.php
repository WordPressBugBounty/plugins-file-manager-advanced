<?php
/**
 * Pro tab upsell markup for standalone admin screens (DB Access, Blocks).
 *
 * @package FileManagerAdvanced
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Admin upsell template; fma_* / file-scoped vars.

/**
 * Full-size screenshot URL (Figma flow assets: *-full.png).
 *
 * @param string $thumb_src Thumbnail URL or filename.
 * @return string
 */
function fma_pro_tab_shot_full_url( $thumb_src ) {
	$filename = basename( (string) $thumb_src );
	if ( preg_match( '/\.png$/i', $filename ) ) {
		$filename = preg_replace( '/\.png$/i', '-full.png', $filename );
	}
	return FMA_PLUGIN_URL . 'application/assets/images/pro-tabs/' . $filename;
}

/**
 * Enqueue lightbox script for PHP-rendered upsell screens.
 */
function fma_enqueue_pro_tab_upsell_assets() {
	static $enqueued = false;
	if ( $enqueued ) {
		return;
	}
	$enqueued = true;

	$js_path = FMAFILEPATH . 'application/assets/js/afm-pro-tab-upsell.js';
	$js_ver  = file_exists( $js_path ) ? (string) filemtime( $js_path ) : FMA_VERSION;
	wp_enqueue_script(
		'afm-pro-tab-upsell',
		FMA_PLUGIN_URL . 'application/assets/js/afm-pro-tab-upsell.js',
		array(),
		$js_ver,
		true
	);
}

/**
 * Upsell section definitions (mirrors React proTabUpsellContent.js).
 *
 * @return array<string, array<string, mixed>>
 */
function fma_get_pro_tab_upsell_sections() {
	$img_base = FMA_PLUGIN_URL . 'application/assets/images/pro-tabs/';
	$check    = FMA_PLUGIN_URL . 'application/assets/images/pro-tabs/feature-check.svg';
	$arrow    = FMA_PLUGIN_URL . 'application/assets/images/arrow.svg';

	return array(
		'db'      => array(
			'title'       => __( 'Manage Your Database Inside WordPress', 'file-manager-advanced' ),
			'description' => __( 'View and manage your website database without opening cPanel or phpMyAdmin.', 'file-manager-advanced' ),
			'features'    => array(
				array(
					__( 'View MySQL and MariaDB database tables.', 'file-manager-advanced' ),
					__( 'Manage database tables and indexes.', 'file-manager-advanced' ),
				),
				array(
					__( 'Run SQL queries directly from WordPress.', 'file-manager-advanced' ),
					__( 'Import and export database backups.', 'file-manager-advanced' ),
				),
			),
			'shots'       => array(
				array(
					'src'     => $img_base . 'db-database-overview.png',
					'alt'     => __( 'Database Overview', 'file-manager-advanced' ),
					'caption' => __( 'Database Overview', 'file-manager-advanced' ),
				),
			),
			'utm_medium'  => 'db_access',
		),
		'blocks'  => array(
			'title'       => __( 'Blocks', 'file-manager-advanced' ),
			'description' => __( 'Add a file manager to any WordPress page and control who can access your files.', 'file-manager-advanced' ),
			'features'    => array(
				array(
					__( 'Add a file manager to any page using a shortcode or block.', 'file-manager-advanced' ),
					__( 'Allow visitors or logged-in users to access files.', 'file-manager-advanced' ),
				),
				array(
					__( 'Create separate personal folders for users.', 'file-manager-advanced' ),
					__( 'Control who can upload, download, edit, or delete files.', 'file-manager-advanced' ),
				),
			),
			'shots'       => array(
				array(
					'src'     => $img_base . 'blocks-frontend.png',
					'alt'     => __( 'Frontend File Manager', 'file-manager-advanced' ),
					'caption' => __( 'Frontend File Manager', 'file-manager-advanced' ),
				),
				array(
					'src'     => $img_base . 'blocks-user-access.png',
					'alt'     => __( 'User Access & Permissions', 'file-manager-advanced' ),
					'caption' => __( 'User Access & Permissions', 'file-manager-advanced' ),
				),
				array(
					'src'     => $img_base . 'blocks-settings.png',
					'alt'     => __( 'Blocks Settings', 'file-manager-advanced' ),
					'caption' => __( 'Blocks Settings', 'file-manager-advanced' ),
				),
				array(
					'src'     => $img_base . 'blocks-logs.png',
					'alt'     => __( 'Blocks Logs', 'file-manager-advanced' ),
					'caption' => __( 'Blocks Logs', 'file-manager-advanced' ),
				),
			),
			'shots_class'    => 'afm-pro-tab-upsell__shots afm-pro-tab-upsell__shots--quad',
			'utm_medium'     => 'blocks_screen',
			'variant'        => 'blocks-page',
			'feature_layout' => 'blocks',
			'cta_outside'    => true,
		),
		'check'   => $check,
		'arrow'   => $arrow,
	);
}

/**
 * Render upsell card HTML.
 *
 * @param string $section_key Section key (db, blocks).
 */
function fma_render_pro_tab_upsell( $section_key ) {
	$sections = fma_get_pro_tab_upsell_sections();
	if ( ! isset( $sections[ $section_key ] ) || ! is_array( $sections[ $section_key ] ) ) {
		return;
	}

	fma_enqueue_pro_tab_upsell_assets();

	$section     = $sections[ $section_key ];
	$check_icon  = $sections['check'];
	$arrow_icon  = $sections['arrow'];
	$shots_class    = isset( $section['shots_class'] ) ? $section['shots_class'] : 'afm-pro-tab-upsell__shots';
	$variant        = isset( $section['variant'] ) ? $section['variant'] : '';
	$feature_layout = isset( $section['feature_layout'] ) ? $section['feature_layout'] : '';
	$cta_outside    = ! empty( $section['cta_outside'] );
	$wrapper_class  = 'afm-pro-tab-upsell afm-pro-tab-upsell--standalone';
	if ( 'blocks-page' === $variant ) {
		$wrapper_class = 'afm-pro-tab-upsell afm-pro-tab-upsell--blocks-page';
	}
	$card_class = 'afm-pro-tab-upsell__card';
	if ( 'blocks-page' === $variant ) {
		$card_class .= ' afm-pro-tab-upsell__card--blocks';
	}
	$feature_grid_class = 'afm-pro-tab-upsell__feature-grid';
	if ( 'blocks' === $feature_layout ) {
		$feature_grid_class .= ' afm-pro-tab-upsell__feature-grid--blocks';
	}
	$pricing_url = add_query_arg(
		array(
			'utm_source'   => 'plugin',
			'utm_medium'   => $section['utm_medium'],
			'utm_campaign' => 'plugin',
		),
		'https://advancedfilemanager.com/pricing/'
	);
	?>
	<div class="<?php echo esc_attr( $wrapper_class ); ?>">
		<div class="<?php echo esc_attr( $card_class ); ?>">
			<header class="afm-pro-tab-upsell__header">
				<h2 class="afm-pro-tab-upsell__title"><?php echo esc_html( $section['title'] ); ?></h2>
				<p class="afm-pro-tab-upsell__desc"><?php echo esc_html( $section['description'] ); ?></p>
			</header>
			<hr class="afm-pro-tab-upsell__divider" />
			<section class="afm-pro-tab-upsell__features">
				<h3 class="afm-pro-tab-upsell__features-title"><?php esc_html_e( 'Key Features:', 'file-manager-advanced' ); ?></h3>
				<div class="<?php echo esc_attr( $feature_grid_class ); ?>">
					<?php foreach ( $section['features'] as $feature_row ) : ?>
						<div class="afm-pro-tab-upsell__feature-row">
							<?php foreach ( $feature_row as $label ) : ?>
								<div class="afm-pro-tab-upsell__feature">
									<img src="<?php echo esc_url( $check_icon ); ?>" alt="" width="14" height="14" />
									<span><?php echo esc_html( $label ); ?></span>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
			<div class="<?php echo esc_attr( $shots_class ); ?>">
				<?php foreach ( $section['shots'] as $shot ) : ?>
					<figure class="afm-pro-tab-upsell__shot">
						<button
							type="button"
							class="afm-pro-tab-upsell__shot-frame afm-pro-tab-upsell__shot-trigger"
							data-full-src="<?php echo esc_url( fma_pro_tab_shot_full_url( $shot['src'] ) ); ?>"
							data-shot-alt="<?php echo esc_attr( $shot['alt'] ); ?>"
							aria-label="<?php echo esc_attr( sprintf( /* translators: %s: screenshot title */ __( 'View full size: %s', 'file-manager-advanced' ), $shot['alt'] ) ); ?>"
						>
							<img
								src="<?php echo esc_url( $shot['src'] ); ?>"
								alt="<?php echo esc_attr( $shot['alt'] ); ?>"
								width="300"
								height="200"
								loading="lazy"
								decoding="async"
							/>
						</button>
						<figcaption><?php echo esc_html( $shot['caption'] ); ?></figcaption>
					</figure>
				<?php endforeach; ?>
			</div>
			<?php if ( ! $cta_outside ) : ?>
			<a
				href="<?php echo esc_url( $pricing_url ); ?>"
				class="afm-pro-tab-upsell__cta"
				target="_blank"
				rel="noopener noreferrer"
			>
				<span><?php esc_html_e( 'Upgrade Now', 'file-manager-advanced' ); ?></span>
				<img src="<?php echo esc_url( $arrow_icon ); ?>" alt="" width="16" height="12" />
			</a>
			<?php endif; ?>
		</div>
		<?php if ( $cta_outside ) : ?>
		<a
			href="<?php echo esc_url( $pricing_url ); ?>"
			class="afm-pro-tab-upsell__cta"
			target="_blank"
			rel="noopener noreferrer"
		>
			<span><?php esc_html_e( 'Upgrade Now', 'file-manager-advanced' ); ?></span>
			<img src="<?php echo esc_url( $arrow_icon ); ?>" alt="" width="16" height="12" />
		</a>
		<?php endif; ?>
	</div>
	<?php
}
