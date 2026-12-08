<?php
/**
 * Free DB Access upsell — Figma AFM-Backend DB Access screen.
 *
 * @package FileManagerAdvanced
 */

defined( 'ABSPATH' ) || exit;

require_once FMAFILEPATH . 'application/pro-tab-upsell.php';
?>
<div class="wrap afm-adminer-teaser-screen">
	<h1 class="fma__heading">
		<?php esc_html_e( 'DB Access', 'file-manager-advanced' ); ?>
		<span class="fma__heading-pro-tag"><?php esc_html_e( 'Pro', 'file-manager-advanced' ); ?></span>
	</h1>
	<?php fma_render_pro_tab_upsell( 'db' ); ?>
</div>
