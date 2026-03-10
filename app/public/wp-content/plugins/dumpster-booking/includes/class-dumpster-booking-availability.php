<?php
/**
 * Dumpster booking availability - wraps ova-brw availability checks.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dumpster_Booking_Availability {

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
