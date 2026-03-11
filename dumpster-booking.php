<?php
/**
 * Plugin Name: Dumpster Booking
 * Description: Custom date-first dumpster booking flow integrating with ova-brw and WooCommerce.
 * Version: 1.0.1
 * Author:      H M Shahadul Islam
 * Author URI:  https://github.com/shahadul878
 * Text Domain: dumpster-booking
 * Requires Plugins: woocommerce, ova-brw
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DUMPSTER_BOOKING_VERSION', '1.0.1' );
define( 'DUMPSTER_BOOKING_PATH', plugin_dir_path( __FILE__ ) );
define( 'DUMPSTER_BOOKING_URI', plugin_dir_url( __FILE__ ) );

/**
 * Main plugin class.
 */
final class Dumpster_Booking {

	private static $instance = null;

	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->includes();
		$this->init_hooks();
	}

	private function includes() {
		require_once DUMPSTER_BOOKING_PATH . 'includes/class-dumpster-booking-settings.php';
		require_once DUMPSTER_BOOKING_PATH . 'includes/class-dumpster-booking-availability.php';
		require_once DUMPSTER_BOOKING_PATH . 'includes/class-dumpster-booking-ajax.php';
	}

	private function init_hooks() {
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_shortcode( 'dumpster_booking', [ $this, 'render_shortcode' ] );
		add_filter( 'woocommerce_get_item_data', [ $this, 'display_cart_item_data' ], 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', [ $this, 'save_order_item_meta' ], 10, 4 );
	}

	public function display_cart_item_data( $item_data, $cart_item ) {
		if ( ! empty( $cart_item['dumpster_full_name'] ) ) {
			$item_data[] = [ 'key' => __( 'Full Name', 'dumpster-booking' ), 'value' => wc_clean( $cart_item['dumpster_full_name'] ) ];
		}
		if ( ! empty( $cart_item['dumpster_phone'] ) ) {
			$item_data[] = [ 'key' => __( 'Phone', 'dumpster-booking' ), 'value' => wc_clean( $cart_item['dumpster_phone'] ) ];
		}
		if ( ! empty( $cart_item['dumpster_delivery_address'] ) ) {
			$item_data[] = [ 'key' => __( 'Delivery Address', 'dumpster-booking' ), 'value' => wc_clean( $cart_item['dumpster_delivery_address'] ) ];
		}
		if ( ! empty( $cart_item['dumpster_notes'] ) ) {
			$item_data[] = [ 'key' => __( 'Additional Notes', 'dumpster-booking' ), 'value' => wc_clean( $cart_item['dumpster_notes'] ) ];
		}
		return $item_data;
	}

	public function save_order_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( ! empty( $values['dumpster_full_name'] ) ) {
			$item->add_meta_data( '_dumpster_full_name', $values['dumpster_full_name'] );
		}
		if ( ! empty( $values['dumpster_phone'] ) ) {
			$item->add_meta_data( '_dumpster_phone', $values['dumpster_phone'] );
		}
		if ( ! empty( $values['dumpster_delivery_address'] ) ) {
			$item->add_meta_data( '_dumpster_delivery_address', $values['dumpster_delivery_address'] );
		}
		if ( ! empty( $values['dumpster_notes'] ) ) {
			$item->add_meta_data( '_dumpster_notes', $values['dumpster_notes'] );
		}
	}

	public function enqueue_assets() {
		global $post;
		if ( ! $post || ! has_shortcode( $post->post_content, 'dumpster_booking' ) ) {
			return;
		}

		wp_enqueue_style(
			'dumpster-booking-wizard',
			DUMPSTER_BOOKING_URI . 'assets/css/booking-wizard.css',
			[],
			DUMPSTER_BOOKING_VERSION
		);

		wp_enqueue_style(
			'flatpickr',
			'https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css',
			[],
			'4.6.13'
		);
		wp_enqueue_script(
			'flatpickr',
			'https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js',
			[ 'jquery' ],
			'4.6.13',
			true
		);
		wp_enqueue_script(
			'dumpster-booking-wizard',
			DUMPSTER_BOOKING_URI . 'assets/js/booking-wizard.js',
			[ 'jquery', 'flatpickr' ],
			DUMPSTER_BOOKING_VERSION,
			true
		);

		wp_localize_script( 'dumpster-booking-wizard', 'dumpsterBooking', [
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( 'dumpster_booking_nonce' ),
			'checkoutUrl' => wc_get_checkout_url(),
			'dateFormat' => get_option( 'date_format', 'Y-m-d' ),
			'strings'    => [
				'selectDate'   => __( 'Select Delivery Date', 'dumpster-booking' ),
				'chooseSize'   => __( 'Choose Dumpster Size', 'dumpster-booking' ),
				'customerDetails' => __( 'Enter Customer Details', 'dumpster-booking' ),
				'checkout'     => __( 'Proceed to Checkout', 'dumpster-booking' ),
				'next'         => __( 'Continue', 'dumpster-booking' ),
				'loading'      => __( 'Loading...', 'dumpster-booking' ),
				'errorDate'    => __( 'Please select a delivery date.', 'dumpster-booking' ),
				'errorSize'    => __( 'Please select a dumpster size.', 'dumpster-booking' ),
				'errorDetails' => __( 'Please fill in all required fields.', 'dumpster-booking' ),
				'errorPhone'   => __( 'Please enter a valid phone number.', 'dumpster-booking' ),
				'select'       => __( 'Select', 'dumpster-booking' ),
			],
		] );
	}

	public function render_shortcode() {
		ob_start();
		include DUMPSTER_BOOKING_PATH . 'templates/booking-wizard.php';
		return ob_get_clean();
	}

	public function get_dumpster_product_ids() {
		$ids = get_option( 'dumpster_booking_product_ids', [] );
		if ( ! is_array( $ids ) ) {
			$ids = [];
		}
		$ids = array_filter( array_map( 'absint', $ids ) );

		if ( empty( $ids ) && class_exists( 'OVABRW' ) ) {
			$rental_ids = OVABRW()->options->get_rental_product_ids( [ 'include_type' => [ 'day', 'period_time' ] ] );
			if ( is_array( $rental_ids ) ) {
				$ids = array_values( $rental_ids );
			}
		}
		return apply_filters( 'dumpster_booking_product_ids', $ids );
	}
}

function dumpster_booking() {
	return Dumpster_Booking::instance();
}

add_action( 'plugins_loaded', function () {
	if ( class_exists( 'WooCommerce' ) ) {
		dumpster_booking();
	}
} );
