<?php
/**
 * Dumpster booking AJAX handlers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dumpster_Booking_Ajax {

	private $availability;

	public function __construct() {
		$this->availability = new Dumpster_Booking_Availability();

		add_action( 'wp_ajax_dumpster_booking_get_unavailable_dates', [ $this, 'get_unavailable_dates' ] );
		add_action( 'wp_ajax_nopriv_dumpster_booking_get_unavailable_dates', [ $this, 'get_unavailable_dates' ] );

		add_action( 'wp_ajax_dumpster_booking_get_available_sizes', [ $this, 'get_available_sizes' ] );
		add_action( 'wp_ajax_nopriv_dumpster_booking_get_available_sizes', [ $this, 'get_available_sizes' ] );

		add_action( 'wp_ajax_dumpster_booking_get_product_packages', [ $this, 'get_product_packages' ] );
		add_action( 'wp_ajax_nopriv_dumpster_booking_get_product_packages', [ $this, 'get_product_packages' ] );

		add_action( 'wp_ajax_dumpster_booking_add_to_cart', [ $this, 'add_to_cart' ] );
		add_action( 'wp_ajax_nopriv_dumpster_booking_add_to_cart', [ $this, 'add_to_cart' ] );
	}

	private function verify_nonce() {
		if ( ! wp_verify_nonce( isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '', 'dumpster_booking_nonce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed.', 'dumpster-booking' ) ] );
		}
	}

	public function get_unavailable_dates() {
		$this->verify_nonce();
		$unavailable = $this->availability->get_unavailable_dates();
		wp_send_json_success( [ 'unavailable_dates' => $unavailable ] );
	}

	public function get_available_sizes() {
		$this->verify_nonce();
		$date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		if ( ! $date || ! strtotime( $date ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid date.', 'dumpster-booking' ) ] );
		}

		$available_ids = $this->availability->get_available_products_for_date( $date );
		$products      = [];

		foreach ( $available_ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product || ! $product->is_purchasable() ) {
				continue;
			}

			$rental_product = class_exists( 'OVABRW' ) ? OVABRW()->rental->get_rental_product( $product_id ) : null;
			$type           = $rental_product ? $rental_product->get_type() : '';
			$has_packages   = ( 'period_time' === $type );

			$products[] = [
				'id'           => $product_id,
				'name'         => $product->get_name(),
				'description'  => $product->get_short_description(),
				'price'        => $product->get_price_html(),
				'price_raw'    => $product->get_price(),
				'has_packages' => $has_packages,
			];
		}
		wp_send_json_success( [ 'products' => $products ] );
	}

	public function get_product_packages() {
		$this->verify_nonce();

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$date       = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';

		if ( ! $product_id || ! $date || ! strtotime( $date ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid product or date.', 'dumpster-booking' ) ] );
		}

		if ( ! class_exists( 'OVABRW' ) ) {
			wp_send_json_error( [ 'message' => __( 'Rental engine is not available.', 'dumpster-booking' ) ] );
		}

		$rental_product = OVABRW()->rental->get_rental_product( $product_id );
		if ( ! $rental_product || 'period_time' !== $rental_product->get_type() ) {
			wp_send_json_success( [ 'packages' => [] ] );
		}

		$pickup_ts = strtotime( $date );
		$packages  = $rental_product->get_packages( $pickup_ts, '', '' );
		$result    = [];

		if ( is_array( $packages ) ) {
			foreach ( $packages as $pkg ) {
				if ( ! empty( $pkg['disabled'] ) ) {
					continue;
				}
				$pkg_data = $rental_product->get_package_data( $pickup_ts, $pkg['id'] );
				if ( ! is_array( $pkg_data ) ) {
					continue;
				}
				$price = isset( $pkg_data['price'] ) ? (float) $pkg_data['price'] : 0;
				$label = isset( $pkg_data['label'] ) ? $pkg_data['label'] : $pkg['label'];

				$result[] = [
					'id'        => $pkg['id'],
					'label'     => $label,
					'price'     => $price > 0 ? wc_price( $price ) : '',
					'price_raw' => $price > 0 ? (string) $price : '',
				];
			}
		}

		wp_send_json_success( [ 'packages' => $result ] );
	}

	public function add_to_cart() {
		$this->verify_nonce();

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$package_id = isset( $_POST['package_id'] ) ? sanitize_text_field( wp_unslash( $_POST['package_id'] ) ) : '';
		$date       = isset( $_POST['delivery_date'] ) ? sanitize_text_field( wp_unslash( $_POST['delivery_date'] ) ) : '';
		$full_name  = isset( $_POST['full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['full_name'] ) ) : '';
		$phone      = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$address    = isset( $_POST['delivery_address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['delivery_address'] ) ) : '';
		$notes      = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';

		if ( ! $product_id || ! $date ) {
			wp_send_json_error( [ 'message' => __( 'Missing product or date.', 'dumpster-booking' ) ] );
		}
		if ( ! $full_name || ! $phone || ! $address ) {
			wp_send_json_error( [ 'message' => __( 'Please fill in all required fields.', 'dumpster-booking' ) ] );
		}

		if ( ! $this->availability->is_product_available_on_date( $product_id, $date ) ) {
			wp_send_json_error( [ 'message' => __( 'This size is no longer available for the selected date.', 'dumpster-booking' ) ] );
		}

		// Enforce optional daily booking limit.
		$limit = absint( get_option( 'dumpster_booking_daily_limit', 0 ) );
		if ( $limit > 0 ) {
			$date_key    = gmdate( 'Y-m-d', strtotime( $date ) );
			$product_ids = dumpster_booking()->get_dumpster_product_ids();
			$count       = (int) $this->availability->get_booking_count_for_date( $date_key, $product_ids );
			if ( $count >= $limit ) {
				wp_send_json_error( [ 'message' => __( 'No more bookings are available for this date.', 'dumpster-booking' ) ] );
			}
		}

		$date_format = class_exists( 'OVABRW' ) ? OVABRW()->options->get_date_format() : 'Y-m-d';
		$date_str   = gmdate( $date_format, strtotime( $date ) );

		$_POST['ovabrw_pickup_date']     = $date_str;
		$_POST['ovabrw_pickup_location'] = $address;
		$_POST['ovabrw_dropoff_location'] = $address;
		$_POST['ovabrw_quantity']        = 1;
		$_REQUEST['ovabrw_pickup_date']     = $date_str;
		$_REQUEST['ovabrw_pickup_location'] = $address;
		$_REQUEST['ovabrw_dropoff_location'] = $address;
		$_REQUEST['ovabrw_quantity']        = 1;

		// Period-time (rental type 4): package determines dropoff. Let ova-brw compute from package_data.
		if ( ! empty( $package_id ) ) {
			$_POST['ovabrw_package_id']   = $package_id;
			$_REQUEST['ovabrw_package_id'] = $package_id;
		} else {
			$_POST['ovabrw_dropoff_date']  = $date_str;
			$_REQUEST['ovabrw_dropoff_date'] = $date_str;
		}

		if ( ! empty( $notes ) ) {
			$_POST['ovabrw_notes']   = $notes;
			$_REQUEST['ovabrw_notes'] = $notes;
		}

		if ( ! WC()->cart ) {
			wc_load_cart();
		}

		// Empty cart so checkout contains only this dumpster booking.
		WC()->cart->empty_cart();

		$rental_product = class_exists( 'OVABRW' ) ? OVABRW()->rental->get_rental_product( $product_id ) : null;
		$is_period_time = $rental_product && 'period_time' === $rental_product->get_type();

		if ( $is_period_time && ! empty( $package_id ) ) {
			$pickup_ts  = strtotime( $date );
			$pkg_data   = $rental_product->get_package_data( $pickup_ts, $package_id );
			$dropoff_str = is_array( $pkg_data ) && ! empty( $pkg_data['end'] )
				? gmdate( $date_format, $pkg_data['end'] )
				: $date_str;
		} else {
			$dropoff_str = $date_str;
		}

		$cart_item_data = [
			'pickup_date'       => $date_str,
			'dropoff_date'      => $dropoff_str,
			'pickup_location'   => $address,
			'dropoff_location'  => $address,
			'ovabrw_quantity'   => 1,
		];

		if ( ! empty( $package_id ) ) {
			$cart_item_data['package_id'] = $package_id;
		}

		if ( ! empty( $notes ) ) {
			$cart_item_data['ovabrw_notes'] = $notes;
		}

		$cart_item_data['dumpster_full_name']        = $full_name;
		$cart_item_data['dumpster_phone']            = $phone;
		$cart_item_data['dumpster_delivery_address'] = $address;
		$cart_item_data['dumpster_notes']            = $notes;

		$added = WC()->cart->add_to_cart( $product_id, 1, 0, [], $cart_item_data );

		if ( $added ) {
			wp_send_json_success( [
				'redirect' => wc_get_checkout_url(),
			] );
		}

		$messages = wc_get_notices( 'error' );
		$message  = ! empty( $messages ) ? strip_tags( $messages[0]['notice'] ) : __( 'Could not add to cart.', 'dumpster-booking' );
		wc_clear_notices();
		wp_send_json_error( [ 'message' => $message ] );
	}
}

add_action( 'init', function () {
	if ( class_exists( 'WooCommerce' ) && class_exists( 'OVABRW' ) ) {
		new Dumpster_Booking_Ajax();
	}
} );
