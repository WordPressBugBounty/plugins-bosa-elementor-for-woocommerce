<?php
/**
 * Version Eyebrow UI Component
 *
 * Small "Version x.y.z" label shown above the title on every BEW admin page.
 * With BEW Pro active, the free pages say "BEW Version" so the number isn't
 * mistaken for the BEW Pro version, which the BEW Pro Info page shows.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param bool $pro Show the BEW Pro version instead of the free one.
 */
function bew_render_version_eyebrow( $pro = false ) {
	?>
	<div class="bew-version-eyebrow">
		<?php
		if ( $pro ) {
			/* translators: %s: BEW Pro version number, e.g. "2.0.5". */
			printf( esc_html__( 'BEW Pro Version %s', 'bosa-elementor-for-woocommerce' ), esc_html( defined( 'BEW_PRO_VERSION' ) ? BEW_PRO_VERSION : '' ) );
		} elseif ( BEW::is_pro_installed() ) {
			/* translators: %s: BEW version number, e.g. "2.1.4". */
			printf( esc_html__( 'BEW Version %s', 'bosa-elementor-for-woocommerce' ), esc_html( BEW_VERSION ) );
		} else {
			/* translators: %s: BEW version number, e.g. "2.1.3". */
			printf( esc_html__( 'Version %s', 'bosa-elementor-for-woocommerce' ), esc_html( BEW_VERSION ) );
		}
		?>
	</div>
	<?php
}
