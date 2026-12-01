/**
 * CrestaProject Cart Recovery — privacy notice or consent checkbox in the Checkout block.
 *
 * A forced inner block of the Contact information block: WooCommerce draws it right after the email
 * field even when the page does not contain it. Answers go to the server through
 * extensionCartUpdate; the state comes back with the cart data (extensions["cresta-cr"]).
 * Texts arrive translated from the server.
 */
( function () {
	var checkout = window.wc && window.wc.blocksCheckout;
	var settingsApi = window.wc && window.wc.wcSettings;
	if ( ! checkout || ! checkout.registerCheckoutBlock || ! settingsApi || ! window.wp || ! window.wp.data ) {
		return;
	}
	var el = window.wp.element.createElement;
	var useState = window.wp.element.useState;
	var useSelect = window.wp.data.useSelect;
	var settings = settingsApi.getSetting( 'crestaproject-cart-recovery_data', {} );
	var texts = settings.texts || {};
	var components = window.wc.blocksComponents || {};

	function send( data ) {
		return checkout.extensionCartUpdate( { namespace: 'cresta-cr', data: data } );
	}

	function Privacy() {
		var state = useSelect( function ( select ) {
			var cart = select( 'wc/store/cart' ).getCartData();
			return ( cart && cart.extensions && cart.extensions[ 'cresta-cr' ] ) || {};
		}, [] );
		// The checkbox answers at once, without waiting for the server.
		var local = useState( null );

		if ( 'optin' === settings.mode ) {
			var checked = null === local[ 0 ] ? !! state.optin : local[ 0 ];
			var onChange = function ( value ) {
				local[ 1 ]( !! value );
				send( { action: 'optin', value: !! value } );
			};
			if ( components.CheckboxControl ) {
				return el( components.CheckboxControl, {
					className: 'cresta-cr-optin',
					label: texts.optin,
					checked: checked,
					onChange: onChange,
				} );
			}
			return el(
				'label',
				{ className: 'cresta-cr-optin' },
				el( 'input', {
					type: 'checkbox',
					checked: checked,
					onChange: function ( event ) {
						onChange( event.target.checked );
					},
				} ),
				' ' + texts.optin
			);
		}

		if ( state.forgotten || true === local[ 0 ] ) {
			return el( 'p', { className: 'cresta-cr-notice' }, texts.forgotten );
		}
		return el(
			'p',
			{ className: 'cresta-cr-notice' },
			texts.notice + ' ',
			el(
				'a',
				{
					href: '#',
					role: 'button',
					className: 'cresta-cr-forget',
					onClick: function ( event ) {
						event.preventDefault();
						local[ 1 ]( true );
						send( { action: 'forget' } );
					},
				},
				texts.forget
			)
		);
	}

	checkout.registerCheckoutBlock( {
		metadata: {
			name: 'crestaproject-cart-recovery/privacy',
			parent: [ 'woocommerce/checkout-contact-information-block' ],
		},
		component: Privacy,
		force: true,
	} );
} )();
