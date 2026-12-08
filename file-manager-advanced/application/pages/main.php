<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Dashboard view template; file-scoped variables.
$fma_settings    = get_option( 'fmaoptions' );
$fma_review_done = get_option( 'fma_hide_review_section' );
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals

?>
<style>
/* Header/nav full-bleed; body content stays on gray canvas (Figma) */
.toplevel_page_file_manager_advanced_ui #wpcontent {
	padding-left: 0 !important;
}
.toplevel_page_file_manager_advanced_ui #wpbody-content {
	padding-top: 0 !important;
	float: none;
	background: #f0f0f1;
}
.toplevel_page_file_manager_advanced_ui .wrap.fma {
	margin: 0 !important;
	padding: 0 !important;
	max-width: none !important;
	width: 100% !important;
	background: #f0f0f1;
}
.toplevel_page_file_manager_advanced_ui .afm__left-side {
	width: 100% !important;
	max-width: none !important;
	margin: 0 !important;
	padding: 0 !important;
	background: #f0f0f1;
}
.notice,
.updated,
.error,
.fs-notice {
	margin-top: 15px !important;
	margin-left: 20px !important;
	margin-right: 20px !important;
	position: relative;
	z-index: 1;
}
#afm-react-root {
	position: relative;
	z-index: 100;
	width: 100%;
	max-width: none;
	margin: 0;
	padding: 0;
	box-sizing: border-box;
}
#afm-react-root:not(:empty) ~ #file_manager_advanced,
#afm-react-root:not(:empty) ~ .description {
	display: none !important;
}
</style>
<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcodeUpdateNotice returns escaped markup.
echo class_fma_admin_menus::shortcodeUpdateNotice();
?>
<div class="wrap fma afm__clearfix">
	<div class="afm__left-side">

		<?php if ( 'done' !== $fma_review_done ) { ?>
			<div class="gb-fm-row review-block" id="fma_rate_us">
				<div class="message">
					<img src="<?php echo esc_url( plugins_url( 'images/rateme.png', __FILE__ ) ); ?>" class="fma_img_rate_me" alt="">
					<?php
					echo wp_kses_post(
						sprintf(
							/* translators: %s: plugin name wrapped in strong tags */
							__( '<strong>%s</strong>, we always support you and provide better features for you, please spend some seconds to review our plugin.', 'file-manager-advanced' ),
							esc_html__( 'Advanced File Manager', 'file-manager-advanced' )
						)
					);
					?>
				</div>
				<div class="actions">
					<a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( 'https://wordpress.org/support/plugin/file-manager-advanced/reviews/' ); ?>" class="btn btn-review fma_review_link" title="<?php echo esc_attr__( 'Leave us a review', 'file-manager-advanced' ); ?>" data-task="done"><?php esc_html_e( 'I love your plugin!', 'file-manager-advanced' ); ?></a>
					<a href="javascript:void(0)" class="btn fma_review_link" title="<?php echo esc_attr__( 'Remind me later', 'file-manager-advanced' ); ?>" data-task="done"><?php esc_html_e( 'Not Now', 'file-manager-advanced' ); ?></a>
				</div>
			</div>
			<hr>
		<?php } ?>

		<div id="afm-react-root"></div>
		<div id="file_manager_advanced">
			<center>
				<img src="<?php echo esc_url( plugins_url( 'images/wait.gif', __FILE__ ) ); ?>" alt="">
			</center>
		</div>

		<div style="width:100%; text-align:center;" class="description">
		<span>
			<a href="<?php echo esc_url( 'https://advancedfilemanager.com/documentation/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'file-manager-advanced' ); ?></a> | <a href="<?php echo esc_url( 'https://advancedfilemanager.com/contact/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'file-manager-advanced' ); ?></a> | <a href="<?php echo esc_url( 'https://advancedfilemanager.com/shortcodes/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Shortcodes', 'file-manager-advanced' ); ?></a>
		</span>
			<span id="thankyou">
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: 1: opening anchor to plugin page, 2: closing anchor */
					__( 'Thank you for using %1$sAdvanced File Manager%2$s. If you are happy then please ', 'file-manager-advanced' ),
					'<a href="' . esc_url( 'https://wordpress.org/plugins/file-manager-advanced/' ) . '">',
					'</a>'
				)
			);
			?>
			<a href="<?php echo esc_url( 'https://wordpress.org/support/plugin/file-manager-advanced/reviews/' ); ?>"><?php esc_html_e( 'Rate Us', 'file-manager-advanced' ); ?> <img src="<?php echo esc_url( plugins_url( 'images/5stars.png', __FILE__ ) ); ?>" style="width:100px; top: 11px; position: relative;" alt=""></a>
		</span>
		</div>
	</div>

	<?php
	// Pro side banner is rendered by the React File Manager tab (Figma).
	// Keep the legacy PHP markup out of the React shell to avoid a flash/duplicate.
	?>
</div>

<?php if ( 'done' !== $fma_review_done ) { ?>
<style>
.fma .review-block {
	background-color: #fff;
	min-height: 100px;
	margin: 5px 5px 20px;
	padding-top: 24px;
	padding-bottom: 24px;
	text-align: center;
	font-size: 1.2em;
	border: 1px dashed #0d5ed9;
	border-radius: 10px;
	display:none;
}
.fma .review-block .message {
	margin-top: 16px;
}
.fma .review-block .actions {
	margin-top: 24px;
}
.fma .review-block .actions .btn-review {
	background-color: #0d5ed9;
	color: #fff;
	font-weight: 700;
	border-radius: 5px;
	-webkit-transition-duration: .6s;
	transition-duration: .6s;
}
.fma .review-block .actions a {
	padding: 5px 10px;
	text-decoration: none;
	border: 1px solid #0d5ed9;
}
.fma .fma_img_rate_me {
	width:20px;
}
</style>
<script>
jQuery(document).ready(function(e) {

setTimeout(function(){ 
	
	jQuery('#fma_rate_us').slideDown('slow');

}, 5000);


jQuery('.fma_review_link').click(function() {
	var fmaajaxurl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
	var task = jQuery(this).data('task');
	var nonce = <?php echo wp_json_encode( wp_create_nonce( 'afm_review' ) ); ?>;
	jQuery.ajax({
						type : "post",
						url : fmaajaxurl,
						data : {action: "fma_review_ajax", 'task' : task, 'nonce' : nonce},
						success: function(response) {
							jQuery('#fma_rate_us').slideUp('slow');
						}
						});
});

});
</script>
<?php } ?>
