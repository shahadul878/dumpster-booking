(function ($) {
	'use strict';

	var DumpsterBookingWizard = {
		currentStep: 1,
		deliveryDate: null,
		productId: null,
		packageId: null,
		productData: null,
		unavailableDates: [],

		init: function () {
			var self = this;
			$(document).ready(function () {
				self.bindEvents();
				self.loadUnavailableDates();
			});
		},

		bindEvents: function () {
			this.initStep1();
			this.initStep2();
			this.initStep3();
		},

		loadUnavailableDates: function () {
			var self = this;
			$.ajax({
				url: dumpsterBooking.ajaxUrl,
				type: 'POST',
				data: {
					action: 'dumpster_booking_get_unavailable_dates',
					nonce: dumpsterBooking.nonce
				},
				success: function (r) {
					if (r.success && r.data && r.data.unavailable_dates) {
						self.unavailableDates = r.data.unavailable_dates;
					}
					self.initDatepicker();
				},
				error: function () {
					self.initDatepicker();
				}
			});
		},

		initDatepicker: function () {
			var self = this;
			var $input = $('#dbw-delivery-date');
			if (!$input.length) return;

			if (typeof flatpickr !== 'undefined') {
				$input.off('focus'); 
				flatpickr($input[0], {
					altInput: true,
					altFormat: dumpsterBooking.dateFormat || 'F j, Y',
					dateFormat: 'Y-m-d',
					minDate: 'today',
					disable: self.unavailableDates,
					onChange: function (selectedDates, dateStr) {
						self.deliveryDate = dateStr;
						$('#dbw-delivery-date-val').val(dateStr);
						$('.dbw-step-1-next').prop('disabled', !dateStr);
					}
				});
			} else {
				self.initNativeDatepicker();
			}
		},

		initNativeDatepicker: function () {
			var self = this;
			var $input = $('#dbw-delivery-date');
			var today = new Date();
			today.setHours(0, 0, 0, 0);
			$input.attr('type', 'date');
			$input.attr('min', today.toISOString().split('T')[0]);
			$input.on('change', function () {
				var val = $(this).val();
				self.deliveryDate = val;
				$('#dbw-delivery-date-val').val(val);
				$('.dbw-step-1-next').prop('disabled', !val);
			});
		},

		initStep1: function () {
			var self = this;
			$('.dbw-step-1-next').on('click', function () {
				if (!self.deliveryDate) return;
				self.goToStep(2);
				self.loadAvailableSizes();
			});
		},

		loadAvailableSizes: function () {
			var self = this;
			var $products = $('#dbw-size-cards');
			var $packagesWrapper = $('#dbw-packages-wrapper');
			var $packageCards = $('#dbw-package-cards');

			$products.html('<div class="dbw-loading">' + dumpsterBooking.strings.loading + '</div>');
			$packagesWrapper.hide();
			$packageCards.empty();

			$.ajax({
				url: dumpsterBooking.ajaxUrl,
				type: 'POST',
				data: {
					action: 'dumpster_booking_get_available_sizes',
					nonce: dumpsterBooking.nonce,
					date: self.deliveryDate
				},
				success: function (r) {
					if (r.success && r.data && r.data.products) {
						self.renderProductCards(r.data.products, $products);
					} else {
						$products.html('<p class="dbw-no-sizes">' + dumpsterBooking.strings.errorDate + '</p>');
					}
				},
				error: function () {
					$products.html('<p class="dbw-error">Failed to load sizes.</p>');
				}
			});

			$('.dbw-selected-date-display').html(
				'<strong>' + dumpsterBooking.strings.selectDate + ':</strong> ' + self.formatDate(self.deliveryDate)
			);
		},

		formatDate: function (dateStr) {
			if (!dateStr) return '';
			var d = new Date(dateStr + 'T12:00:00');
			return d.toLocaleDateString(undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
		},

		renderProductCards: function (products, $container) {
			var self = this;
			var html = '';
			products.forEach(function (p) {
				var priceDisplay = p.price || (p.price_raw ? '' + p.price_raw : '');
				var hasPackages = !!p.has_packages;
				html += '<div class="dbw-size-card" data-kind="product" data-product-id="' + p.id + '" data-has-packages="' + (hasPackages ? '1' : '0') + '" data-product-name="' + (p.name || '').replace(/"/g, '&quot;') + '" data-product-price-display="' + (priceDisplay || '').replace(/"/g, '&quot;').replace(/<[^>]*>/g, '') + '">';
				html += '<h3 class="dbw-size-name">' + (p.name || '') + '</h3>';
				if (p.description) html += '<p class="dbw-size-desc">' + p.description + '</p>';
				html += '<div class="dbw-size-price">' + (p.price || '') + '</div>';
				html += '<button type="button" class="dbw-btn dbw-select-size">' + (dumpsterBooking.strings.select || 'Select') + '</button>';
				html += '</div>';
			});
			$container.html(html || '<p class="dbw-no-sizes">No sizes available for this date.</p>');

			$container.find('.dbw-size-card').on('click', function () {
				$container.find('.dbw-size-card').removeClass('selected');
				$container.find('.dbw-select-size').text(dumpsterBooking.strings.select || 'Select');

				$(this).addClass('selected');
				$(this).find('.dbw-select-size').text('Selected');

				var hasPackages = $(this).data('has-packages') === 1 || $(this).data('has-packages') === '1';

				self.productId = $(this).data('product-id');
				self.packageId = null;
				self.productData = {
					name: $(this).data('product-name'),
					price: $(this).data('product-price-display')
				};
				$('#dbw-product-id-val').val(self.productId);
				$('#dbw-package-id-val').val('');

				if (hasPackages) {
					self.loadPackagesForProduct(self.productId);
				} else {
					$('#dbw-packages-wrapper').hide();
					$('#dbw-package-cards').empty();
					$('.dbw-step-2-next').prop('disabled', false);
				}
			});
		},

		loadPackagesForProduct: function (productId) {
			var self = this;
			var $packagesWrapper = $('#dbw-packages-wrapper');
			var $packageCards = $('#dbw-package-cards');
			$packagesWrapper.show();
			$packageCards.html('<div class="dbw-loading">' + (dumpsterBooking.strings.loading || 'Loading...') + '</div>');

			$.ajax({
				url: dumpsterBooking.ajaxUrl,
				type: 'POST',
				data: {
					action: 'dumpster_booking_get_product_packages',
					nonce: dumpsterBooking.nonce,
					product_id: productId,
					date: self.deliveryDate
				},
				success: function (r) {
					if (r.success && r.data && r.data.packages && r.data.packages.length) {
						// Show selected product above the package list.
						var productName = self.productData && self.productData.name ? self.productData.name : '';
						var headerHtml = '<strong>' + dumpsterBooking.strings.selectDate + ':</strong> ' +
							self.formatDate(self.deliveryDate);
						if (productName) {
							headerHtml += '<br><strong>' + (dumpsterBooking.strings.chooseSize || 'Selected dumpster') +
								':</strong> ' + productName;
						}
						$('.dbw-selected-date-display').html(headerHtml);

						self.renderPackageCards(r.data.packages, $packageCards);
					} else {
						$packageCards.html('<p class="dbw-no-sizes">No packages available for this dumpster on this date.</p>');
					}
				},
				error: function () {
					$packageCards.html('<p class="dbw-error">Failed to load packages.</p>');
				}
			});
		},

		renderPackageCards: function (packages, $container) {
			var self = this;
			var html = '';
			packages.forEach(function (pkg) {
				var priceDisplay = pkg.price || (pkg.price_raw ? '' + pkg.price_raw : '');
				var name = (self.productData && self.productData.name ? self.productData.name : '') + ' - ' + (pkg.label || '');
				html += '<div class="dbw-size-card" data-kind="package" data-package-id="' + String(pkg.id).replace(/"/g, '&quot;') + '" data-product-name="' + name.replace(/"/g, '&quot;') + '" data-product-price-display="' + (priceDisplay || '').replace(/"/g, '&quot;').replace(/<[^>]*>/g, '') + '">';
				html += '<h3 class="dbw-size-name">' + (pkg.label || '') + '</h3>';
				html += '<div class="dbw-size-price">' + (pkg.price || '') + '</div>';
				html += '<button type="button" class="dbw-btn dbw-select-size">' + (dumpsterBooking.strings.select || 'Select') + '</button>';
				html += '</div>';
			});
			$container.html(html || '<p class="dbw-no-sizes">No packages available for this dumpster on this date.</p>');

			$container.find('.dbw-size-card').on('click', function () {
				$container.find('.dbw-size-card').removeClass('selected');
				$container.find('.dbw-select-size').text(dumpsterBooking.strings.select || 'Select');

				$(this).addClass('selected');
				$(this).find('.dbw-select-size').text('Selected');

				self.packageId = $(this).data('package-id');
				self.productData = {
					name: $(this).data('product-name'),
					price: $(this).data('product-price-display')
				};
				$('#dbw-package-id-val').val(self.packageId || '');
				$('.dbw-step-2-next').prop('disabled', false);
			});
		},

		initStep2: function () {
			var self = this;
			$('.dbw-step-2-prev').on('click', function () {
				self.goToStep(1);
			});
			$('.dbw-step-2-next').on('click', function () {
				if (!self.productId) return;
				self.goToStep(3);
				self.updateOrderSummary();
			});
		},

		updateOrderSummary: function () {
			var html = '<div class="dbw-summary-box">';
			html += '<p><strong>' + dumpsterBooking.strings.selectDate + ':</strong> ' + this.formatDate(this.deliveryDate) + '</p>';
			html += '<p><strong>' + dumpsterBooking.strings.chooseSize + ':</strong> ' + (this.productData && this.productData.name ? this.productData.name : '') + '</p>';
			if (this.productData && this.productData.price) {
				html += '<p><strong>Price:</strong> ' + this.productData.price + '</p>';
			}
			html += '</div>';
			$('.dbw-order-summary').html(html);
		},

		initStep3: function () {
			var self = this;
			$('.dbw-step-3-prev').on('click', function () {
				self.goToStep(2);
			});
			$('#dbw-submit-booking').on('click', function () {
				self.submitBooking();
			});
		},

		submitBooking: function () {
			var self = this;
			var $btn = $('#dbw-submit-booking');
			var fullName = $('#dbw-full-name').val();
			var phone = $('#dbw-phone').val();
			var address = $('#dbw-delivery-address').val();
			var notes = $('#dbw-notes').val();

			if (!fullName || !phone || !address) {
				alert(dumpsterBooking.strings.errorDetails);
				return;
			}
			if (!/^[\d\s\-\+\(\)]{7,}$/.test(phone)) {
				alert(dumpsterBooking.strings.errorPhone);
				return;
			}

			$btn.prop('disabled', true);
			$btn.find('.dbw-btn-text').hide();
			$btn.find('.dbw-btn-loading').show();

			$.ajax({
				url: dumpsterBooking.ajaxUrl,
				type: 'POST',
				data: {
					action: 'dumpster_booking_add_to_cart',
					nonce: dumpsterBooking.nonce,
					product_id: self.productId,
					package_id: self.packageId || '',
					delivery_date: self.deliveryDate,
					full_name: fullName,
					phone: phone,
					delivery_address: address,
					notes: notes
				},
				success: function (r) {
					if (r.success && r.data && r.data.redirect) {
						window.location.href = r.data.redirect;
					} else {
						alert(r.data && r.data.message ? r.data.message : 'An error occurred.');
						$btn.prop('disabled', false);
						$btn.find('.dbw-btn-text').show();
						$btn.find('.dbw-btn-loading').hide();
					}
				},
				error: function (xhr) {
					var msg = 'Could not complete booking.';
					if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
						msg = xhr.responseJSON.data.message;
					}
					alert(msg);
					$btn.prop('disabled', false);
					$btn.find('.dbw-btn-text').show();
					$btn.find('.dbw-btn-loading').hide();
				}
			});
		},

		goToStep: function (step) {
			this.currentStep = step;
			$('.dbw-step-content').hide();
			$('.dbw-step-content-' + step).show();
			$('.dbw-step').removeClass('active');
			$('.dbw-step-' + step).addClass('active');
			$('html, body').animate({ scrollTop: $('#dumpster-booking-wizard').offset().top - 50 }, 300);
		}
	};

	DumpsterBookingWizard.init();

})(jQuery);
