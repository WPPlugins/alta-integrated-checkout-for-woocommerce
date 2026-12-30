<?php
defined( 'ABSPATH' ) || exit;

/**
 * InfinitePay Integrated Checkout gateway.
 *
 * Flow: creates the link via POST /links, redirects the customer, and confirms
 * the payment on return and via webhook, always validating with /payment_check.
 */
class WCIP_Gateway extends WC_Payment_Gateway {

	const API_BASE = 'https://api.checkout.infinitepay.io';

	/** @var bool */
	protected $debug;

	public function __construct() {
		$this->id                 = 'infinitepay';
		$this->method_title       = 'InfinitePay';
		$this->method_description = __( 'Receive credit card (up to 12x) and Pix payments through the InfinitePay Integrated Checkout. The customer is redirected to the InfinitePay payment page.', 'alta-integrated-checkout-for-woocommerce' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );
		$this->enabled     = $this->get_option( 'enabled' );
		$this->debug       = 'yes' === $this->get_option( 'debug' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_wcip_return', array( $this, 'handle_return' ) );
		add_action( 'woocommerce_api_wcip_webhook', array( $this, 'handle_webhook' ) );
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	public function init_form_fields() {
		$installments = array( '' => __( 'Use the InfinitePay account setting', 'alta-integrated-checkout-for-woocommerce' ) );
		for ( $i = 0; $i <= 12; $i++ ) {
			if ( 0 === $i ) {
				$installments['0'] = __( '0 (customer pays the fees on all installments)', 'alta-integrated-checkout-for-woocommerce' );
			} else {
				/* translators: %d: number of installments */
				$installments[ (string) $i ] = sprintf( __( 'Up to %dx without fees for the customer', 'alta-integrated-checkout-for-woocommerce' ), $i );
			}
		}

		$this->form_fields = array(
			'enabled'              => array(
				'title'   => __( 'Enable', 'alta-integrated-checkout-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable InfinitePay', 'alta-integrated-checkout-for-woocommerce' ),
				'default' => 'no',
			),
			'title'                => array(
				'title'       => __( 'Title', 'alta-integrated-checkout-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Text shown to the customer at checkout.', 'alta-integrated-checkout-for-woocommerce' ),
				'default'     => __( 'Credit card and Pix', 'alta-integrated-checkout-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'description'          => array(
				'title'       => __( 'Description', 'alta-integrated-checkout-for-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Text shown below the title at checkout.', 'alta-integrated-checkout-for-woocommerce' ),
				'default'     => __( 'You will be redirected to the secure InfinitePay page to complete the payment in up to 12x by credit card or via Pix.', 'alta-integrated-checkout-for-woocommerce' ),
			),
			'handle'               => array(
				'title'       => __( 'Handle (InfiniteTag)', 'alta-integrated-checkout-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Your InfiniteTag without the leading $ sign. You can find it in the InfinitePay app or web account.', 'alta-integrated-checkout-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'api_key'              => array(
				'title'       => __( 'API Key (optional)', 'alta-integrated-checkout-for-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Key created in the Checkout settings (starts with inchk_). Only needed for the advanced options below. It must belong to the same account as the handle.', 'alta-integrated-checkout-for-woocommerce' ),
				'default'     => '',
			),
			'options_section'      => array(
				'title'       => __( 'Advanced link options', 'alta-integrated-checkout-for-woocommerce' ),
				'type'        => 'title',
				'description' => __( 'These require the API Key above. Without the key they are ignored.', 'alta-integrated-checkout-for-woocommerce' ),
			),
			'pix_enabled'          => array(
				'title'   => __( 'Pix', 'alta-integrated-checkout-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Allow payment via Pix (card is always enabled)', 'alta-integrated-checkout-for-woocommerce' ),
				'default' => 'yes',
			),
			'assured_installments' => array(
				'title'       => __( 'Installments without fees for the customer', 'alta-integrated-checkout-for-woocommerce' ),
				'type'        => 'select',
				'description' => __( 'Up to how many installments the fees are paid by you. It does not limit the number of installments shown.', 'alta-integrated-checkout-for-woocommerce' ),
				'default'     => '',
				'options'     => $installments,
			),
			'pix_discount'         => array(
				'title'       => __( 'Pix discount (%)', 'alta-integrated-checkout-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Greater than 0 and less than 100. Leave empty for no discount.', 'alta-integrated-checkout-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'cc_discount'          => array(
				'title'       => __( 'Credit card discount (%)', 'alta-integrated-checkout-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Greater than 0 and less than 100. Leave empty for no discount.', 'alta-integrated-checkout-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'single_payment'       => array(
				'title'   => __( 'Single-use link', 'alta-integrated-checkout-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'The link accepts only one payment', 'alta-integrated-checkout-for-woocommerce' ),
				'default' => 'yes',
			),
			'valid_days'           => array(
				'title'             => __( 'Link validity (days)', 'alta-integrated-checkout-for-woocommerce' ),
				'type'              => 'number',
				'description'       => __( 'From 1 to 365. Leave empty or 0 for a link that never expires.', 'alta-integrated-checkout-for-woocommerce' ),
				'default'           => '',
				'desc_tip'          => true,
				'custom_attributes' => array(
					'min' => 0,
					'max' => 365,
				),
			),
			'debug'                => array(
				'title'   => __( 'Debug log', 'alta-integrated-checkout-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Log events to WooCommerce > Status > Logs (source: infinitepay)', 'alta-integrated-checkout-for-woocommerce' ),
				'default' => 'no',
			),
		);
	}

	public function admin_options() {
		echo '<h2>InfinitePay</h2>';

		$notice = sprintf(
			/* translators: %s: link to the InfinitePay checkout settings */
			__( '<strong>Before you start:</strong> you need an InfinitePay merchant account with the <strong>"Habilitar checkout integrado"</strong> (Enable integrated checkout) option turned on in the Checkout settings (app or web account: %s). Without it, InfinitePay refuses to create payment links.', 'alta-integrated-checkout-for-woocommerce' ),
			'<a href="https://app.infinitepay.io/external-checkout#configuracoes?enabled=true" target="_blank" rel="noopener noreferrer">' . esc_html__( 'open settings', 'alta-integrated-checkout-for-woocommerce' ) . '</a>'
		);
		echo '<div class="notice notice-warning inline"><p>' . wp_kses(
			$notice,
			array(
				'strong' => array(),
				'a'      => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
			)
		) . '</p></div>';

		echo '<p>' . wp_kses(
			sprintf(
				/* translators: 1: webhook URL, 2: return URL */
				esc_html__( 'Webhook URL (filled in automatically on every link): %1$s. Return URL: %2$s.', 'alta-integrated-checkout-for-woocommerce' ),
				'<code>' . esc_html( $this->webhook_url() ) . '</code>',
				'<code>' . esc_html( $this->return_url() ) . '</code>'
			),
			array( 'code' => array() )
		) . '</p>';
		echo '<p><em>' . esc_html__( 'Unofficial plugin, not affiliated with InfinitePay. InfinitePay has no sandbox: test with a real R$ 1.00 purchase and refund it afterwards in the InfinitePay app.', 'alta-integrated-checkout-for-woocommerce' ) . '</em></p>';

		echo '<table class="form-table">';
		$this->generate_settings_html();
		echo '</table>';
	}

	/* ---------------------------------------------------------------------
	 * Availability
	 * ------------------------------------------------------------------ */

	public function is_available() {
		if ( ! parent::is_available() ) {
			return false;
		}
		if ( '' === $this->handle() ) {
			return false;
		}
		if ( 'BRL' !== get_woocommerce_currency() ) {
			return false;
		}
		if ( WC()->cart && ! is_admin() ) {
			$total = (float) WC()->cart->get_total( 'edit' );
			if ( $total > 0 && $total < 1 ) {
				return false; // Minimum is R$ 1.00.
			}
		}
		return true;
	}

	/* ---------------------------------------------------------------------
	 * Payment
	 * ------------------------------------------------------------------ */

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return array( 'result' => 'failure' );
		}

		$payload = $this->build_payload( $order );
		$hash    = md5( wp_json_encode( $payload ) );

		// Reuse the link if the order has not changed.
		$saved_url  = $order->get_meta( '_wcip_link_url' );
		$saved_hash = $order->get_meta( '_wcip_payload_hash' );
		if ( $saved_url && $saved_hash === $hash ) {
			$url = $saved_url;
		} else {
			$url = $this->create_link( $payload );
			if ( is_wp_error( $url ) ) {
				$this->log( 'Error creating link for order ' . $order->get_id() . ': ' . $url->get_error_message(), 'error' );
				$notice = __( 'Could not start the payment with InfinitePay. Please try again in a few moments.', 'alta-integrated-checkout-for-woocommerce' );
				if ( current_user_can( 'manage_woocommerce' ) ) {
					$notice .= ' ' . sprintf(
						/* translators: %s: error message returned by the API */
						__( '[Admin detail: %s If the error is "External checkout is not enabled", turn on "Habilitar checkout integrado" in your InfinitePay account and check the handle.]', 'alta-integrated-checkout-for-woocommerce' ),
						$url->get_error_message()
					);
				}
				wc_add_notice( esc_html( $notice ), 'error' );
				return array( 'result' => 'failure' );
			}
			$order->update_meta_data( '_wcip_link_url', $url );
			$order->update_meta_data( '_wcip_payload_hash', $hash );
			$order->save();
		}

		$order->update_status( 'on-hold', __( 'Awaiting payment on InfinitePay.', 'alta-integrated-checkout-for-woocommerce' ) );

		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}

		return array(
			'result'   => 'success',
			'redirect' => $url,
		);
	}

	/**
	 * Builds the POST /links payload. Amounts are in cents.
	 */
	protected function build_payload( WC_Order $order ) {
		$items = array();

		foreach ( $order->get_items() as $item ) {
			$total = (float) $item->get_total() + (float) $item->get_total_tax();
			$cents = $this->to_cents( $total );
			if ( $cents <= 0 ) {
				continue;
			}
			$qty  = max( 1, (int) $item->get_quantity() );
			$desc = $item->get_name();
			if ( $qty > 1 ) {
				$desc .= ' (x' . $qty . ')';
			}
			$items[] = array(
				'quantity'    => 1,
				'price'       => $cents,
				'description' => $this->truncate( $desc ),
			);
		}

		foreach ( $order->get_items( 'shipping' ) as $ship ) {
			$cents = $this->to_cents( (float) $ship->get_total() + (float) $ship->get_total_tax() );
			if ( $cents > 0 ) {
				$items[] = array(
					'quantity'    => 1,
					'price'       => $cents,
					'description' => $this->truncate(
						sprintf(
							/* translators: %s: shipping method name */
							__( 'Shipping: %s', 'alta-integrated-checkout-for-woocommerce' ),
							$ship->get_name()
						)
					),
				);
			}
		}

		foreach ( $order->get_items( 'fee' ) as $fee ) {
			$cents = $this->to_cents( (float) $fee->get_total() + (float) $fee->get_total_tax() );
			if ( $cents > 0 ) {
				$items[] = array(
					'quantity'    => 1,
					'price'       => $cents,
					'description' => $this->truncate( $fee->get_name() ),
				);
			}
		}

		// Make sure the items add up to the order total.
		$expected = $this->to_cents( $order->get_total() );
		$sum      = 0;
		foreach ( $items as $i ) {
			$sum += $i['price'];
		}
		$diff = $expected - $sum;
		if ( $diff > 0 && ! empty( $items ) ) {
			$items[] = array(
				'quantity'    => 1,
				'price'       => $diff,
				'description' => __( 'Adjustments and fees', 'alta-integrated-checkout-for-woocommerce' ),
			);
		} elseif ( $diff < 0 || empty( $items ) ) {
			$items = array(
				array(
					'quantity'    => 1,
					'price'       => $expected,
					'description' => sprintf(
						/* translators: %s: order number */
						__( 'Order #%s', 'alta-integrated-checkout-for-woocommerce' ),
						$order->get_order_number()
					),
				),
			);
		}

		$payload = array(
			'handle'       => $this->handle(),
			'items'        => $items,
			'order_nsu'    => (string) $order->get_id(),
			'redirect_url' => $this->return_url(),
		);

		// InfinitePay requires HTTPS for the webhook: omitted on localhost/HTTP.
		if ( 0 === strpos( $this->webhook_url(), 'https://' ) ) {
			$payload['webhook_url'] = $this->webhook_url();
		}

		$customer = array();
		$name     = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		if ( '' !== $name ) {
			$customer['name'] = $name;
		}
		if ( $order->get_billing_email() ) {
			$customer['email'] = $order->get_billing_email();
		}
		$phone = $this->format_phone( $order->get_billing_phone() );
		if ( $phone ) {
			$customer['phone_number'] = $phone;
		}
		if ( ! empty( $customer ) ) {
			$payload['customer'] = $customer;
		}

		if ( $order->needs_shipping_address() ) {
			$address = $this->build_address( $order );
			if ( ! empty( $address ) ) {
				$payload['address'] = $address;
			}
		}

		$options = $this->build_options();
		if ( ! empty( $options ) ) {
			$payload['options'] = $options;
		}

		return $payload;
	}

	protected function build_address( WC_Order $order ) {
		$cep = preg_replace( '/\D+/', '', $order->get_shipping_postcode() ? $order->get_shipping_postcode() : $order->get_billing_postcode() );
		if ( 8 !== strlen( $cep ) ) {
			return array();
		}

		$street = $order->get_shipping_address_1() ? $order->get_shipping_address_1() : $order->get_billing_address_1();
		// Compatible with the Brazilian Market plugin (number and neighborhood fields).
		$number       = $order->get_meta( '_shipping_number' ) ? $order->get_meta( '_shipping_number' ) : $order->get_meta( '_billing_number' );
		$neighborhood = $order->get_meta( '_shipping_neighborhood' ) ? $order->get_meta( '_shipping_neighborhood' ) : $order->get_meta( '_billing_neighborhood' );
		$complement   = $order->get_shipping_address_2() ? $order->get_shipping_address_2() : $order->get_billing_address_2();
		$city         = $order->get_shipping_city() ? $order->get_shipping_city() : $order->get_billing_city();
		$state        = $order->get_shipping_state() ? $order->get_shipping_state() : $order->get_billing_state();

		$address = array(
			'cep'    => $cep,
			'street' => $street,
			'city'   => $city,
			'state'  => $state,
		);
		if ( $number ) {
			$address['number'] = (string) $number;
		}
		if ( $neighborhood ) {
			$address['neighborhood'] = $neighborhood;
		}
		if ( $complement ) {
			$address['complement'] = $complement;
		}
		return array_filter(
			$address,
			function ( $v ) {
				return '' !== $v && null !== $v;
			}
		);
	}

	/**
	 * Advanced options (require an API Key).
	 */
	protected function build_options() {
		if ( '' === $this->api_key() ) {
			return array();
		}

		$options = array(
			'single_payment' => 'yes' === $this->get_option( 'single_payment' ),
		);

		if ( 'yes' !== $this->get_option( 'pix_enabled' ) ) {
			$options['payment_methods_enabled'] = array( 'credit_card' );
		} else {
			$options['payment_methods_enabled'] = array( 'credit_card', 'pix' );
		}

		$assured = $this->get_option( 'assured_installments' );
		if ( '' !== $assured && is_numeric( $assured ) ) {
			$options['assured_installments'] = max( 0, min( 12, (int) $assured ) );
		}

		$discounts = array();
		$pix       = (float) str_replace( ',', '.', $this->get_option( 'pix_discount' ) );
		$cc        = (float) str_replace( ',', '.', $this->get_option( 'cc_discount' ) );
		if ( $pix > 0 && $pix < 100 ) {
			$discounts['pix'] = $pix;
		}
		if ( $cc > 0 && $cc < 100 ) {
			$discounts['credit_card'] = $cc;
		}
		if ( ! empty( $discounts ) ) {
			$options['discounts'] = $discounts;
		}

		$days = (int) $this->get_option( 'valid_days' );
		if ( $days > 0 ) {
			$days                   = min( $days, 364 );
			$options['valid_until'] = gmdate( 'c', time() + $days * DAY_IN_SECONDS );
		}

		return $options;
	}

	/* ---------------------------------------------------------------------
	 * API
	 * ------------------------------------------------------------------ */

	protected function request( $path, array $body ) {
		$headers = array(
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
		);
		if ( '' !== $this->api_key() ) {
			$headers['X-Api-Key'] = $this->api_key();
		}

		$this->log( 'POST ' . $path . ' ' . wp_json_encode( $body ) );

		$response = wp_remote_post(
			self::API_BASE . $path,
			array(
				'timeout' => 30,
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$this->log( 'Response ' . $code . ': ' . substr( wp_strip_all_tags( $raw ), 0, 2000 ), ( $code >= 200 && $code < 300 ) ? 'info' : 'error' );

		$data = json_decode( $raw, true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = $raw;
			if ( is_array( $data ) ) {
				if ( isset( $data['message'] ) ) {
					$msg = $data['message'];
				} elseif ( isset( $data['error'] ) ) {
					$msg = is_string( $data['error'] ) ? $data['error'] : wp_json_encode( $data['error'] );
				}
			}
			return new WP_Error( 'wcip_http_' . $code, 'HTTP ' . $code . ': ' . $msg );
		}
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'wcip_invalid_json', __( 'Invalid response from InfinitePay.', 'alta-integrated-checkout-for-woocommerce' ) );
		}
		return $data;
	}

	/**
	 * Creates the link and returns the checkout URL.
	 */
	protected function create_link( array $payload ) {
		$data = $this->request( '/links', $payload );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$url = $this->find_url( $data );
		if ( ! $url ) {
			return new WP_Error( 'wcip_no_url', __( 'The InfinitePay response did not include the link URL. Enable the debug log to see the response.', 'alta-integrated-checkout-for-woocommerce' ) );
		}
		return $url;
	}

	/**
	 * The API docs do not describe the response format, so the URL is looked up
	 * in the most likely fields and, as a last resort, in any https value.
	 */
	protected function find_url( $data ) {
		foreach ( array( 'url', 'link', 'checkout_url', 'link_url', 'payment_url', 'checkout_link' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) && 0 === strpos( $data[ $key ], 'http' ) ) {
				return esc_url_raw( $data[ $key ] );
			}
		}
		foreach ( $data as $value ) {
			if ( is_array( $value ) ) {
				$found = $this->find_url( $value );
				if ( $found ) {
					return $found;
				}
			} elseif ( is_string( $value ) && 0 === strpos( $value, 'https://' ) ) {
				return esc_url_raw( $value );
			}
		}
		return '';
	}

	protected function check_payment( $order_nsu, $transaction_nsu, $slug ) {
		return $this->request(
			'/payment_check',
			array(
				'handle'          => $this->handle(),
				'order_nsu'       => (string) $order_nsu,
				'transaction_nsu' => (string) $transaction_nsu,
				'slug'            => (string) $slug,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Customer return and webhook
	 * ------------------------------------------------------------------ */

	public function handle_return() {
		// phpcs:disable WordPress.Security.NonceVerification
		$params = array(
			'order_nsu'       => isset( $_GET['order_nsu'] ) ? sanitize_text_field( wp_unslash( $_GET['order_nsu'] ) ) : '',
			'transaction_nsu' => isset( $_GET['transaction_nsu'] ) ? sanitize_text_field( wp_unslash( $_GET['transaction_nsu'] ) ) : '',
			'slug'            => isset( $_GET['slug'] ) ? sanitize_text_field( wp_unslash( $_GET['slug'] ) ) : '',
		);
		// phpcs:enable

		$order_nsu       = $this->clean_field( $params, 'order_nsu' );
		$transaction_nsu = $this->clean_field( $params, 'transaction_nsu' );
		$slug            = $this->clean_field( $params, 'slug' );

		$order = $this->find_order( $order_nsu );
		if ( ! $order ) {
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
			exit;
		}

		if ( $transaction_nsu && $slug && ! $order->is_paid() ) {
			$this->confirm( $order, $transaction_nsu, $slug, __( 'customer return', 'alta-integrated-checkout-for-woocommerce' ) );
		}

		wp_safe_redirect( $order->get_checkout_order_received_url() );
		exit;
	}

	public function handle_webhook() {
		// The payload is only used to locate the order. Nothing from it is trusted or logged
		// raw: every field is validated and sanitized, and the payment is re-checked with the API.
		$raw = file_get_contents( 'php://input' );
		if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 65536 ) {
			$this->respond( 400, 'invalid payload' );
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$this->respond( 400, 'invalid payload' );
		}

		$order_nsu       = $this->clean_field( $data, 'order_nsu' );
		$transaction_nsu = $this->clean_field( $data, 'transaction_nsu' );
		$slug            = $this->clean_field( $data, 'invoice_slug' );

		$this->log( sprintf( 'Webhook received: order_nsu=%s transaction_nsu=%s invoice_slug=%s', $order_nsu, $transaction_nsu, $slug ) );

		$order = $this->find_order( $order_nsu );
		if ( ! $order || '' === $transaction_nsu || '' === $slug ) {
			$this->respond( 400, 'order not found' );
		}

		if ( $order->is_paid() ) {
			$this->respond( 200, 'ok' );
		}

		// The webhook is not signed: always confirm with /payment_check.
		$ok = $this->confirm( $order, $transaction_nsu, $slug, __( 'webhook', 'alta-integrated-checkout-for-woocommerce' ) );
		$this->respond( $ok ? 200 : 400, $ok ? 'ok' : 'not confirmed' );
	}

	/**
	 * Confirms the payment with the API and completes the order.
	 */
	protected function confirm( WC_Order $order, $transaction_nsu, $slug, $source ) {
		if ( $order->is_paid() ) {
			return true;
		}

		$lock = 'wcip_lock_' . $order->get_id();
		if ( get_transient( $lock ) ) {
			return false;
		}
		set_transient( $lock, 1, 30 );

		try {
			$data = $this->check_payment( $order->get_id(), $transaction_nsu, $slug );
			if ( is_wp_error( $data ) ) {
				$this->log( 'payment_check failed (order ' . $order->get_id() . '): ' . $data->get_error_message(), 'error' );
				return false;
			}
			if ( empty( $data['success'] ) || empty( $data['paid'] ) ) {
				$this->log( 'Order ' . $order->get_id() . ' not paid yet according to payment_check.' );
				return false;
			}

			// Validate the original charge amount.
			$amount   = isset( $data['amount'] ) ? (int) $data['amount'] : 0;
			$expected = $this->to_cents( $order->get_total() );
			$maxdisc  = 0;
			if ( '' !== $this->api_key() ) {
				$maxdisc = max(
					(float) str_replace( ',', '.', $this->get_option( 'pix_discount' ) ),
					(float) str_replace( ',', '.', $this->get_option( 'cc_discount' ) )
				);
			}
			$min_allowed = (int) floor( $expected * ( 1 - $maxdisc / 100 ) ) - 1;
			if ( $amount > $expected + 1 || $amount < $min_allowed ) {
				$order->update_status(
					'on-hold',
					sprintf(
						/* translators: 1: amount confirmed by InfinitePay, 2: order total */
						__( 'InfinitePay: payment confirmed, but the amount (%1$s) differs from the order total (%2$s). Please review manually.', 'alta-integrated-checkout-for-woocommerce' ),
						wc_price( $amount / 100 ),
						wc_price( $expected / 100 )
					)
				);
				$this->log( 'Amount mismatch on order ' . $order->get_id() . ": amount={$amount} expected={$expected}", 'error' );
				return false;
			}

			$method       = isset( $data['capture_method'] ) ? sanitize_text_field( $data['capture_method'] ) : '';
			$paid         = isset( $data['paid_amount'] ) ? (int) $data['paid_amount'] : $amount;
			$installments = isset( $data['installments'] ) ? (int) $data['installments'] : 1;

			if ( 'pix' === $method ) {
				$method_label = 'Pix';
			} elseif ( 'credit_card' === $method ) {
				$method_label = __( 'credit card', 'alta-integrated-checkout-for-woocommerce' );
			} else {
				$method_label = $method;
			}

			$order->update_meta_data( '_wcip_transaction_nsu', $transaction_nsu );
			$order->update_meta_data( '_wcip_slug', $slug );
			$order->update_meta_data( '_wcip_capture_method', $method );
			$order->save();

			$order->add_order_note(
				sprintf(
					/* translators: 1: payment method, 2: installments, 3: charge amount, 4: amount paid, 5: transaction NSU, 6: confirmation source */
					__( 'InfinitePay: payment approved (%1$s, %2$dx). Charge amount: %3$s, amount paid: %4$s. NSU: %5$s. Confirmed via %6$s.', 'alta-integrated-checkout-for-woocommerce' ),
					$method_label,
					max( 1, $installments ),
					wc_price( $amount / 100 ),
					wc_price( $paid / 100 ),
					$transaction_nsu,
					$source
				)
			);
			$order->payment_complete( $transaction_nsu );
			return true;
		} finally {
			delete_transient( $lock );
		}
	}

	/**
	 * Reads a scalar field from decoded JSON, validating its type and format.
	 * Only letters, numbers, dashes and underscores are accepted (NSUs and slugs).
	 */
	protected function clean_field( array $data, $key ) {
		if ( ! isset( $data[ $key ] ) || ! is_scalar( $data[ $key ] ) ) {
			return '';
		}
		$value = sanitize_text_field( (string) $data[ $key ] );
		if ( strlen( $value ) > 100 || ! preg_match( '/^[A-Za-z0-9_\-]+$/', $value ) ) {
			return '';
		}
		return $value;
	}

	protected function find_order( $order_nsu ) {
		$id = absint( $order_nsu );
		if ( ! $id ) {
			return false;
		}
		$order = wc_get_order( $id );
		if ( ! $order || $order->get_payment_method() !== $this->id ) {
			return false;
		}
		return $order;
	}

	protected function respond( $status, $message ) {
		status_header( $status );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $message );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------ */

	protected function handle() {
		return ltrim( trim( (string) $this->get_option( 'handle' ) ), '$' );
	}

	protected function api_key() {
		return trim( (string) $this->get_option( 'api_key' ) );
	}

	protected function return_url() {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/integrated-checkout-return/' );
		}
		return WC()->api_request_url( 'wcip_return' );
	}

	protected function webhook_url() {
		return WC()->api_request_url( 'wcip_webhook' );
	}

	protected function to_cents( $amount ) {
		return (int) round( (float) $amount * 100 );
	}

	protected function truncate( $text ) {
		$text = wp_strip_all_tags( $text );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 120 ) : substr( $text, 0, 120 );
	}

	protected function format_phone( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		if ( 0 === strpos( $digits, '55' ) && strlen( $digits ) >= 12 ) {
			return '+' . $digits;
		}
		if ( 10 === strlen( $digits ) || 11 === strlen( $digits ) ) {
			return '+55' . $digits;
		}
		return '';
	}

	protected function log( $message, $level = 'info' ) {
		if ( ! $this->debug && 'error' !== $level ) {
			return;
		}
		wc_get_logger()->log( $level, $message, array( 'source' => 'infinitepay' ) );
	}
}
