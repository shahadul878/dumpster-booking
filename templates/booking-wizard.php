<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$product_ids = dumpster_booking()->get_dumpster_product_ids();
?>
<div id="dumpster-booking-wizard" class="dumpster-booking-wizard">
	<div class="dbw-progress">
		<div class="dbw-progress-steps">
			<div class="dbw-step dbw-step-1 active" data-step="1">
				<span class="dbw-step-num">1</span>
				<span class="dbw-step-label"><?php esc_html_e( 'Select Date', 'dumpster-booking' ); ?></span>
			</div>
			<div class="dbw-step dbw-step-2" data-step="2">
				<span class="dbw-step-num">2</span>
				<span class="dbw-step-label"><?php esc_html_e( 'Choose Size', 'dumpster-booking' ); ?></span>
			</div>
			<div class="dbw-step dbw-step-3" data-step="3">
				<span class="dbw-step-num">3</span>
				<span class="dbw-step-label"><?php esc_html_e( 'Your Details', 'dumpster-booking' ); ?></span>
			</div>
			<div class="dbw-step dbw-step-4" data-step="4">
				<span class="dbw-step-num">4</span>
				<span class="dbw-step-label"><?php esc_html_e( 'Checkout', 'dumpster-booking' ); ?></span>
			</div>
		</div>
	</div>

	<div class="dbw-steps-container">
		<!-- Step 1: Select Delivery Date -->
		<div class="dbw-step-content dbw-step-content-1" data-step="1">
			<h2 class="dbw-step-title"><?php esc_html_e( 'Select Delivery Date', 'dumpster-booking' ); ?></h2>
			<p class="dbw-step-desc"><?php esc_html_e( 'Choose your preferred dumpster delivery date from the calendar below.', 'dumpster-booking' ); ?></p>
			<div class="dbw-datepicker-wrap">
				<input type="text" id="dbw-delivery-date" class="dbw-date-input" readonly placeholder="<?php esc_attr_e( 'Click to select date', 'dumpster-booking' ); ?>" autocomplete="off" />
			</div>
			<div class="dbw-step-actions">
				<button type="button" class="dbw-btn dbw-btn-next dbw-step-1-next" disabled>
					<?php esc_html_e( 'Continue', 'dumpster-booking' ); ?>
				</button>
			</div>
		</div>

		<!-- Step 2: Choose Dumpster Size -->
		<div class="dbw-step-content dbw-step-content-2" data-step="2" style="display:none;">
			<h2 class="dbw-step-title"><?php esc_html_e( 'Choose Dumpster Size', 'dumpster-booking' ); ?></h2>
			<p class="dbw-step-desc"><?php esc_html_e( 'Select the dumpster size that fits your needs.', 'dumpster-booking' ); ?></p>
			<div class="dbw-selected-date-display"></div>
			<div class="dbw-size-cards" id="dbw-size-cards">
				<div class="dbw-loading"><?php esc_html_e( 'Loading available sizes...', 'dumpster-booking' ); ?></div>
			</div>
			<div class="dbw-packages-wrapper" id="dbw-packages-wrapper" style="display:none;">
				<h3 class="dbw-packages-title"><?php esc_html_e( 'Available Packages', 'dumpster-booking' ); ?></h3>
				<div class="dbw-size-cards" id="dbw-package-cards"></div>
			</div>
			<div class="dbw-step-actions">
				<button type="button" class="dbw-btn dbw-btn-prev dbw-step-2-prev">
					<?php esc_html_e( 'Back', 'dumpster-booking' ); ?>
				</button>
				<button type="button" class="dbw-btn dbw-btn-next dbw-step-2-next" disabled>
					<?php esc_html_e( 'Continue', 'dumpster-booking' ); ?>
				</button>
			</div>
		</div>

		<!-- Step 3: Enter Customer Details -->
		<div class="dbw-step-content dbw-step-content-3" data-step="3" style="display:none;">
			<h2 class="dbw-step-title"><?php esc_html_e( 'Enter Customer Details', 'dumpster-booking' ); ?></h2>
			<p class="dbw-step-desc"><?php esc_html_e( 'Please provide your contact and delivery information.', 'dumpster-booking' ); ?></p>
			<div class="dbw-order-summary"></div>
			<form id="dbw-customer-form" class="dbw-form">
				<div class="dbw-form-row">
					<label for="dbw-full-name"><?php esc_html_e( 'Full Name', 'dumpster-booking' ); ?> <span class="required">*</span></label>
					<input type="text" id="dbw-full-name" name="full_name" required />
				</div>
				<div class="dbw-form-row">
					<label for="dbw-phone"><?php esc_html_e( 'Phone Number', 'dumpster-booking' ); ?> <span class="required">*</span></label>
					<input type="tel" id="dbw-phone" name="phone" required />
				</div>
				<div class="dbw-form-row">
					<label for="dbw-delivery-address"><?php esc_html_e( 'Delivery Address', 'dumpster-booking' ); ?> <span class="required">*</span></label>
					<textarea id="dbw-delivery-address" name="delivery_address" rows="3" required></textarea>
				</div>
				<div class="dbw-form-row">
					<label for="dbw-notes"><?php esc_html_e( 'Additional Notes', 'dumpster-booking' ); ?></label>
					<textarea id="dbw-notes" name="notes" rows="2" placeholder="<?php esc_attr_e( 'Optional instructions or special requests', 'dumpster-booking' ); ?>"></textarea>
				</div>
			</form>
			<div class="dbw-step-actions">
				<button type="button" class="dbw-btn dbw-btn-prev dbw-step-3-prev">
					<?php esc_html_e( 'Back', 'dumpster-booking' ); ?>
				</button>
				<button type="button" class="dbw-btn dbw-btn-primary dbw-submit-booking" id="dbw-submit-booking">
					<span class="dbw-btn-text"><?php esc_html_e( 'Proceed to Checkout', 'dumpster-booking' ); ?></span>
					<span class="dbw-btn-loading" style="display:none;"><?php esc_html_e( 'Processing...', 'dumpster-booking' ); ?></span>
				</button>
			</div>
		</div>
	</div>

	<input type="hidden" id="dbw-delivery-date-val" name="delivery_date" value="" />
	<input type="hidden" id="dbw-product-id-val" name="product_id" value="" />
	<input type="hidden" id="dbw-package-id-val" name="package_id" value="" />
</div>
