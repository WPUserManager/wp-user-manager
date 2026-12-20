/*! WP User Manager - v2.10.13
 * https://wpusermanager.com
 * Copyright (c) 2026; * Licensed GPLv2+ */
(function($) {

	$( document ).ready( function() {

		$('.wpum-registration-form form').on('submit', function(e){
			if ( ! $('input[name="wpum_stripe_plan"]').length ) {
				return;
			}

			e.preventDefault();

			$('.wpum-message').remove();

			var $submit = $("input[type=submit]",this);
			var submitLabel = $submit.val();
			$submit.attr('disabled', 'disabled').css('opacity', '0.8').val('Registering...');
			var self = this;

			function register() {
				var data = $( self ).serialize();
				data = data + '&' + $submit.attr('name') + '=1';

				$.post( wpum_stripe.ajaxurl, {
						action: 'wpum_stripe_register',
						data: data
					},
					function( response ) {
						if ( !response.success && response.data ) {
							$( self ).before( response.data );
							$submit.removeAttr( 'disabled' ).css( 'opacity', '1' ).val( submitLabel );
							return;
						}

						if ( response.data.id ) {
							const stripe = Stripe( wpum_stripe.stripe );

							stripe.redirectToCheckout( {
								sessionId: response.data.id,
							} );
						} else {
							window.location.href = '/';
						}
					} )
					.fail( function() {
						alert( "error" );
						$submit.removeAttr('disabled').css('opacity', '1').val( submitLabel );
					} );
			}

			// reCAPTCHA v3 tokens expire after two minutes and can only be used once, so the
			// token WPUM reCAPTCHA Pro fetches on page load fails for slow forms and every retry.
			// Fetch a fresh one at submit time.
			var siteKey = $( '#wpum_recaptcha', self ).data( 'sitekey' );
			if ( ! siteKey || ! window.grecaptcha || ! grecaptcha.execute ) {
				register();
				return;
			}

			grecaptcha.ready( function() {
				// execute() throws straight away for a bad or unloaded site key, instead of
				// rejecting, so catch that too and register without a fresh token.
				try {
					grecaptcha.execute( siteKey, { action: 'register' } ).then( function( token ) {
						$( 'input[name="g-recaptcha-response"]', self ).val( token );
						register();
					}, register );
				} catch ( error ) {
					register();
				}
			} );
		} );

		$( '#wpum-stripe-manage-billing').on('click', function(e) {
			e.preventDefault();
			var button = $( this );

			button.attr( 'disabled', 'disabled' ).css( 'opacity', '0.8' )
			$.post( wpum_stripe.ajaxurl, {
					action: 'wpum_stripe_manage_billing',
					nonce: button.data('nonce'),
				},
				function( response ) {
					if ( !response.success && response.data ) {
						alert( response.data );
						button.removeAttr( 'disabled' ).css( 'opacity', '1' );
						return;
					}

					if ( response.data.url ) {
						window.location.href = response.data.url;
					}
					$( this ).removeAttr( 'disabled' ).css( 'opacity', '1' );
				} )
				.fail( function() {
					alert( "Error" );
					$( this ).removeAttr( 'disabled' ).css( 'opacity', '1' );
				} );
		} );

		$( '.wpum-stripe-checkout').on('click', function(e) {
			e.preventDefault();

			var button = $( this );
			var plan_id = button.data('plan-id');

			button.attr( 'disabled', 'disabled' ).css( 'opacity', '0.8' )
			$.post( wpum_stripe.ajaxurl, {
					action: 'wpum_stripe_checkout',
					plan: plan_id,
					nonce: button.data('nonce'),
				},
				function( response ) {
					if ( !response.success && response.data ) {
						alert( response.data );
						button.removeAttr( 'disabled' ).css( 'opacity', '1' );
						return;
					}

					if ( response.data.id ) {
						const stripe = Stripe( wpum_stripe.stripe );

						stripe.redirectToCheckout( {
							sessionId: response.data.id,
						} );
					} else {
						alert( "error" );
					}
					$( this ).removeAttr( 'disabled' ).css( 'opacity', '1' );
				} )
				.fail( function() {
					alert( "error" );
					button.removeAttr( 'disabled' ).css( 'opacity', '1' );
				} );
		} );

	});

}(jQuery));
