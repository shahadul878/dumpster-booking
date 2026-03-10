<?php
/**
 * Dumpster booking admin settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dumpster_Booking_Settings {

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_filter( 'plugin_action_links_dumpster-booking/dumpster-booking.php', [ $this, 'plugin_links' ] );
	}

	public function add_menu() {
		add_menu_page(
			__( 'Dumpster Booking', 'dumpster-booking' ),
			__( 'Dumpster Booking', 'dumpster-booking' ),
			'edit_posts',
			'dumpster-booking',
			[ $this, 'render_page' ],
			'dashicons-calendar-alt',
			56
		);
	}

	public function register_settings() {
		register_setting( 'dumpster_booking_settings', 'dumpster_booking_product_ids', [
			'type'              => 'array',
			'sanitize_callback' => [ $this, 'sanitize_product_ids' ],
		] );
		register_setting( 'dumpster_booking_settings', 'dumpster_booking_daily_limit', [
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'default'           => 0,
		] );
	}

	public function sanitize_product_ids( $input ) {
		if ( ! is_array( $input ) ) {
			return [];
		}
		return array_values( array_filter( array_map( 'absint', $input ) ) );
	}

	public function plugin_links( $links ) {
		$links[] = '<a href="' . admin_url( 'admin.php?page=dumpster-booking' ) . '">' . __( 'Settings', 'dumpster-booking' ) . '</a>';
		return $links;
	}

	public function render_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'dumpster-booking' ) );
		}
		$product_ids = get_option( 'dumpster_booking_product_ids', [] );
		if ( ! is_array( $product_ids ) ) {
			$product_ids = [];
		}
		$daily_limit = absint( get_option( 'dumpster_booking_daily_limit', 0 ) );

		$rental_products = [];
		if ( class_exists( 'OVABRW' ) && class_exists( 'WooCommerce' ) ) {
			// Include day and period_time (rental type 4 with packages).
			$rental_products = OVABRW()->options->get_rental_product_ids( [ 'include_type' => [ 'day', 'period_time' ] ] );
			if ( ! is_array( $rental_products ) ) {
				$rental_products = [];
			}
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Dumpster Booking Settings', 'dumpster-booking' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'dumpster_booking_settings' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row">
							<label for="dumpster_booking_product_ids"><?php esc_html_e( 'Dumpster Products', 'dumpster-booking' ); ?></label>
						</th>
						<td>
							<select name="dumpster_booking_product_ids[]" id="dumpster_booking_product_ids" multiple style="min-width: 300px; height: 120px;">
								<?php foreach ( $rental_products as $pid ) : ?>
									<?php $product = wc_get_product( $pid ); ?>
									<?php if ( $product ) : ?>
										<option value="<?php echo esc_attr( $pid ); ?>" <?php selected( in_array( (string) $pid, $product_ids, true ) ); ?>>
											<?php echo esc_html( $product->get_name() ); ?> (ID: <?php echo esc_html( $pid ); ?>)
										</option>
									<?php endif; ?>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php esc_html_e( 'Select the dumpster rental products (day or period-time with packages) to show in the booking wizard. Hold Ctrl/Cmd to select multiple. Leave empty to use first 3 products.', 'dumpster-booking' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="dumpster_booking_daily_limit"><?php esc_html_e( 'Daily Booking Limit', 'dumpster-booking' ); ?></label>
						</th>
						<td>
							<input
								type="number"
								min="0"
								step="1"
								name="dumpster_booking_daily_limit"
								id="dumpster_booking_daily_limit"
								value="<?php echo esc_attr( $daily_limit ); ?>"
								class="small-text"
							/>
							<p class="description">
								<?php esc_html_e( 'Maximum number of dumpster bookings allowed per delivery date. Use 0 for unlimited.', 'dumpster-booking' ); ?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<hr>
			<p>
				<?php esc_html_e( 'Add the shortcode [dumpster_booking] to any page to display the booking wizard.', 'dumpster-booking' ); ?>
			</p>
		</div>
		<?php
	}
}

// admin_menu fires before admin_init in wp-admin/admin.php. Create Settings on init so the menu is registered in time.
add_action( 'init', function () {
	if ( is_admin() ) {
		new Dumpster_Booking_Settings();
	}
} );
