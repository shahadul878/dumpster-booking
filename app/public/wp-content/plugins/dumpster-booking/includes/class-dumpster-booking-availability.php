<?php
/**
 * Dumpster booking availability - wraps ova-brw availability checks.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dumpster_Booking_Availability {

	private function get_daily_limit() {
		return absint( get_option( 'dumpster_booking_daily_limit', 0 ) );
	}

	public function get_booking_count_for_date( $date_str, $product_ids = [] ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return 0;
		}
		$product_ids = ! empty( $product_ids ) ? $product_ids : dumpster_booking()->get_dumpster_product_ids();
		$product_ids = array_filter( array_map( 'absint', (array) $product_ids ) );
		if ( empty( $product_ids ) ) {
			return 0;
		}

		global $wpdb;

		$date_key = gmdate( 'Y-m-d', strtotime( $date_str ) );
		$count    = 0;

		// Count bookings from all WooCommerce orders by looking at order item meta.
		// ova-brw stores pickup date on line items as meta key 'ovabrw_pickup_date'.
		$statuses = array_keys( wc_get_order_statuses() );
		$placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );
		$status_placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$sql = "
			SELECT COUNT(DISTINCT oi.order_item_id)
			FROM {$wpdb->prefix}woocommerce_order_items oi
			INNER JOIN {$wpdb->posts} p ON p.ID = oi.order_id
			INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta pm_pid
				ON pm_pid.order_item_id = oi.order_item_id AND pm_pid.meta_key = '_product_id'
			INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta pm_pickup
				ON pm_pickup.order_item_id = oi.order_item_id AND pm_pickup.meta_key = 'ovabrw_pickup_date'
			WHERE oi.order_item_type = 'line_item'
				AND p.post_type = 'shop_order'
				AND p.post_status IN ($status_placeholders)
				AND CAST(pm_pid.meta_value AS UNSIGNED) IN ($placeholders)
				AND pm_pickup.meta_value LIKE %s
		";

		$params = array_merge( $statuses, $product_ids, [ '%' . $wpdb->esc_like( $date_key ) . '%' ] );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$count += (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) );

		if ( WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $cart_item ) {
				$pid = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;
				if ( ! in_array( $pid, $product_ids, true ) ) {
					continue;
				}
				$pickup = isset( $cart_item['pickup_date'] ) ? (string) $cart_item['pickup_date'] : '';
				$pickup_key = $pickup ? gmdate( 'Y-m-d', strtotime( $pickup ) ) : '';
				if ( $pickup_key === $date_key ) {
					$count++;
				}
			}
		}

		return $count;
	}

	public function get_unavailable_dates( $product_ids = [], $months_ahead = 6 ) {
		$unavailable = [];
		$product_ids = ! empty( $product_ids ) ? $product_ids : dumpster_booking()->get_dumpster_product_ids();
		if ( empty( $product_ids ) ) {
			return $unavailable;
		}

		$today = strtotime( 'today' );
		$end = strtotime( "+{$months_ahead} months" );
		$date_format = class_exists( 'OVABRW' ) ? OVABRW()->options->get_date_format() : 'Y-m-d';

		for ( $ts = $today; $ts <= $end; $ts = strtotime( '+1 day', $ts ) ) {
			$date_str = gmdate( $date_format, $ts );
			if ( $this->is_date_unavailable_for_all( $date_str, $product_ids ) ) {
				$unavailable[] = $date_str;
			}
		}
		return $unavailable;
	}

	public function is_date_unavailable_for_all( $date_str, $product_ids = [] ) {
		$product_ids = ! empty( $product_ids ) ? $product_ids : dumpster_booking()->get_dumpster_product_ids();
		if ( empty( $product_ids ) ) {
			return true;
		}

		$limit = $this->get_daily_limit();
		if ( $limit > 0 ) {
			$count = $this->get_booking_count_for_date( $date_str, $product_ids );
			if ( $count >= $limit ) {
				return true;
			}
		}

		foreach ( $product_ids as $product_id ) {
			if ( $this->is_product_available_on_date( $product_id, $date_str ) ) {
				return false;
			}
		}
		return true;
	}

	public function is_product_available_on_date( $product_id, $date_str ) {
		if ( ! class_exists( 'OVABRW' ) ) {
			return false;
		}

		$rental_product = OVABRW()->rental->get_rental_product( $product_id );
		if ( ! $rental_product ) {
			return false;
		}

		$pickup_ts = strtotime( $date_str );
		if ( ! $pickup_ts ) {
			return false;
		}

		// Period-time (rental type 4): check if any package is available for this start date.
		if ( 'period_time' === $rental_product->get_type() ) {
			$packages = $rental_product->get_packages( $pickup_ts, '', '' );
			if ( ! is_array( $packages ) ) {
				return false;
			}
			foreach ( $packages as $pkg ) {
				if ( empty( $pkg['disabled'] ) ) {
					return true;
				}
			}
			return false;
		}

		// Day rental: same-day pickup and dropoff.
		$date_format = OVABRW()->options->get_date_format();
		$pickup_str  = gmdate( $date_format, $pickup_ts );
		$dropoff_str = gmdate( $date_format, $pickup_ts );

		$items_available = $rental_product->get_items_available(
			$pickup_ts,
			$pickup_ts,
			'',
			'',
			'search'
		);

		if ( is_array( $items_available ) ) {
			return count( $items_available ) > 0;
		}
		return (int) $items_available > 0;
	}

	public function get_available_products_for_date( $date_str, $product_ids = [] ) {
		$product_ids = ! empty( $product_ids ) ? $product_ids : dumpster_booking()->get_dumpster_product_ids();
		$available = [];

		foreach ( $product_ids as $product_id ) {
			if ( $this->is_product_available_on_date( $product_id, $date_str ) ) {
				$available[] = $product_id;
			}
		}
		return $available;
	}
}
