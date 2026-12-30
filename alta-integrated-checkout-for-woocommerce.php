<?php
/**
 * Plugin Name:       Alta Integrated Checkout for WooCommerce
 * Description:       Accept credit card (up to 12x) and Pix in WooCommerce through the InfinitePay Integrated Checkout API. Unofficial plugin, not affiliated with or endorsed by InfinitePay.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 6.0
 * Author:            Agton Souza
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       alta-integrated-checkout-for-woocommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'WCIP_VERSION', '1.0.0' );
define( 'WCIP_FILE', __FILE__ );
define( 'WCIP_DIR', plugin_dir_path( __FILE__ ) );
define( 'WCIP_URL', plugin_dir_url( __FILE__ ) );

/**
 * HPOS and block checkout compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WCIP_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WCIP_FILE, true );
		}
	}
);

/**
 * Load the gateway.
 */
add_action( 'plugins_loaded', 'wcip_init' );
function wcip_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-error"><p>' . wp_kses_post(
					__( '<strong>Alta Integrated Checkout for WooCommerce</strong> requires WooCommerce to be active.', 'alta-integrated-checkout-for-woocommerce' )
				) . '</p></div>';
			}
		);
		return;
	}

	require_once WCIP_DIR . 'includes/class-wcip-gateway.php';

	add_filter(
		'woocommerce_payment_gateways',
		function ( $gateways ) {
			$gateways[] = 'WCIP_Gateway';
			return $gateways;
		}
	);

	add_filter(
		'plugin_action_links_' . plugin_basename( WCIP_FILE ),
		function ( $links ) {
			$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=infinitepay' );
			array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'alta-integrated-checkout-for-woocommerce' ) . '</a>' );
			return $links;
		}
	);
}

/**
 * Block checkout support (default on new stores).
 */
add_action( 'woocommerce_blocks_loaded', 'wcip_register_blocks' );
function wcip_register_blocks() {
	if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}
	require_once WCIP_DIR . 'includes/class-wcip-blocks.php';
	add_action(
		'woocommerce_blocks_payment_method_type_registration',
		function ( $registry ) {
			$registry->register( new WCIP_Blocks() );
		}
	);
}

/**
 * Clean (query-string-free) route for the redirect URL.
 * The payment provider appends parameters to it, so a clean URL is safer.
 */
add_action( 'init', 'wcip_add_rewrite' );
function wcip_add_rewrite() {
	add_rewrite_rule( '^integrated-checkout-return/?$', 'index.php?wc-api=wcip_return', 'top' );
}

register_activation_hook(
	__FILE__,
	function () {
		wcip_add_rewrite();
		flush_rewrite_rules();
	}
);

register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );
