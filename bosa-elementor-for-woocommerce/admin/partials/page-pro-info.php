<?php
/**
 * BEW Pro Info Page
 *
 * Listed under the BEW menu only while BEW Pro is active, whatever its license
 * state. Holds what belongs to BEW Pro itself: the Pro banner, the license
 * state, the BEW Pro version and its changelog. The free plugin's own info
 * stays on the BEW Info page (page-info.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once BEW_PATH . 'admin/partials/components/component-banner.php';
require_once BEW_PATH . 'admin/partials/components/component-version-eyebrow.php';
require_once BEW_PATH . 'admin/partials/components/component-box.php';
require_once BEW_PATH . 'admin/partials/components/component-changelog.php';

// BEW Pro license state (see BEW::pro_license()): 'active', 'expired' or 'none' here.
$bew_pro_status = BEW::pro_status();
$bew_pro_cta    = BEW::pro_cta();
$bew_pro_readme = defined( 'BEW_PRO_PATH' ) ? BEW_PRO_PATH . 'readme.txt' : '';
?>
<div class="wrap bew-admin-page bew-admin-page-info bew-admin-page-pro-info">

	<?php bew_render_version_eyebrow( true ); ?>

	<h1><?php esc_html_e( 'Welcome to BEW Pro - Premium Elementor Addons, Templates & AI Builder', 'bosa-elementor-for-woocommerce' ); ?></h1>

	<?php bew_render_banner( BEW_URL . 'admin/assets/images/bew-cta-pro-banner.jpg' ); ?>

	<p class="bew-welcome-text">
		<?php
		if ( 'active' === $bew_pro_status ) {
			echo wp_kses(
				__( 'Thanks for going Pro! <strong>BEW Pro is now installed and ready to use.</strong> We hope the following information will help and you enjoy using it!', 'bosa-elementor-for-woocommerce' ),
				[ 'strong' => [] ]
			);
		} elseif ( 'expired' === $bew_pro_status ) {
			esc_html_e( 'Your BEW Pro license has expired. Pages you already built keep working; renew to add Pro widgets, templates and AI content again and to keep getting updates.', 'bosa-elementor-for-woocommerce' );
		} else {
			esc_html_e( 'BEW Pro is installed. Activate your license to unlock Pro widgets, modules, templates and AI content generation.', 'bosa-elementor-for-woocommerce' );
		}
		?>
	</p>

	<?php if ( 'none' === $bew_pro_status || 'expired' === $bew_pro_status ) : ?>
		<div class="bew-info-boxes">
			<?php
			bew_render_box( [
				'title'        => 'none' === $bew_pro_status
					? __( 'Activate Your License', 'bosa-elementor-for-woocommerce' )
					: __( 'Renew Your License', 'bosa-elementor-for-woocommerce' ),
				'description'  => 'none' === $bew_pro_status
					? __( 'Enter your BEW Pro license key to unlock Pro widgets, modules, 3,000+ templates & AI-powered Content Generation.', 'bosa-elementor-for-woocommerce' )
					: __( 'Renew to add Pro widgets, modules, templates & AI content in the editor again, and to keep getting updates and priority support.', 'bosa-elementor-for-woocommerce' ),
				'button_text'  => $bew_pro_cta['text'],
				'button_link'  => $bew_pro_cta['url'],
				'button_class' => 'primary',
				'new_tab'      => $bew_pro_cta['new_tab'],
			] );
			?>
		</div>
	<?php endif; ?>

	<div class="bew-pro-version-control">
		<h3><?php esc_html_e( 'BEW Pro Version Control', 'bosa-elementor-for-woocommerce' ); ?></h3>
		<p>
			<?php
			printf(
				/* translators: %s: installed BEW Pro version number. */
				esc_html__( 'You are using BEW Pro %s. Updates arrive through your license on the Plugins page.', 'bosa-elementor-for-woocommerce' ),
				esc_html( defined( 'BEW_PRO_VERSION' ) ? BEW_PRO_VERSION : '' )
			);
			?>
		</p>

		<div class="bew-rollback-section">
			<h3><?php esc_html_e( 'Need an Earlier BEW Pro Version?', 'bosa-elementor-for-woocommerce' ); ?></h3>
			<p><?php esc_html_e( 'BEW Pro is delivered through your license, so an earlier Pro version can\'t be reinstalled from here. Contact Bosa support and our team will help you.', 'bosa-elementor-for-woocommerce' ); ?></p>
			<a href="https://bew.bosathemes.com/support/" class="bew-box-button bew-button-secondary" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'Contact Support', 'bosa-elementor-for-woocommerce' ); ?>
			</a>
			<p class="bew-pro-version-control-note">
				<?php esc_html_e( 'The rollback and changelog under BEW > Settings > Version Control are for the free BEW plugin.', 'bosa-elementor-for-woocommerce' ); ?>
			</p>
		</div>

		<?php
		if ( '' !== $bew_pro_readme ) {
			bew_render_changelog( [
				'readme'  => $bew_pro_readme,
				'current' => defined( 'BEW_PRO_VERSION' ) ? BEW_PRO_VERSION : '',
				'title'   => __( 'BEW Pro Changelog', 'bosa-elementor-for-woocommerce' ),
			] );
		}
		?>
	</div>
</div>
