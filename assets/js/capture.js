/**
 * CrestaProject Cart Recovery — capture on the classic checkout (and Cresta Checkout).
 *
 * When the email is valid, the billing fields go to ?wc-ajax=cresta_cr_capture after a one second
 * pause, once per change. The consent checkbox and "Don't remember me" have their own requests.
 * Texts arrive translated from the server. An add-on has them sent again by dispatching the
 * "cresta-cr-capture" event on document.
 */
( function () {
	var config = window.crestaCrCapture;
	if ( ! config || ! window.fetch || ! document.getElementById( 'billing_email' ) ) {
		return;
	}
	var timer = null;
	var last = '';
	var forgotten = false;
	var fields = [ 'first_name', 'last_name', 'phone', 'country', 'postcode' ];

	function value( id ) {
		var field = document.getElementById( id );
		return field && 'string' === typeof field.value ? field.value.trim() : '';
	}

	function post( action, data ) {
		data.security = config.nonce;
		return window.fetch( config.endpoint.replace( '%%endpoint%%', action ), {
			method: 'POST',
			credentials: 'same-origin',
			body: new URLSearchParams( data ),
		} );
	}

	function consentGiven() {
		var box = document.getElementById( 'cresta_cr_optin' );
		return !! ( box && box.checked );
	}

	function send() {
		var email = value( 'billing_email' );
		if ( forgotten || ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( email ) ) {
			return;
		}
		if ( 'optin' === config.mode && ! consentGiven() ) {
			return;
		}
		var data = { email: email };
		fields.forEach( function ( name ) {
			data[ name ] = value( 'billing_' + name );
		} );
		var key = JSON.stringify( data );
		if ( key === last ) {
			return;
		}
		last = key;
		post( 'cresta_cr_capture', data );
	}

	function schedule() {
		window.clearTimeout( timer );
		timer = window.setTimeout( send, 1000 );
	}

	function isWatched( target ) {
		return target && /^billing_(email|first_name|last_name|phone|country|postcode)$/.test( target.id );
	}

	document.addEventListener( 'input', function ( event ) {
		if ( isWatched( event.target ) ) {
			schedule();
		}
	} );

	document.addEventListener( 'change', function ( event ) {
		if ( event.target && 'cresta_cr_optin' === event.target.id ) {
			last = '';
			post( 'cresta_cr_optin', { value: event.target.checked ? '1' : '0' } ).then( function () {
				if ( event.target.checked ) {
					schedule();
				}
			} );
			return;
		}
		if ( isWatched( event.target ) ) {
			schedule();
		}
	} );

	// An add-on asks for the fields to be sent again: a box of its own changed what is saved.
	document.addEventListener( 'cresta-cr-capture', function () {
		last = '';
		schedule();
	} );

	document.addEventListener( 'click', function ( event ) {
		var link = event.target && event.target.closest ? event.target.closest( '.cresta-cr-forget' ) : null;
		if ( ! link ) {
			return;
		}
		event.preventDefault();
		window.clearTimeout( timer );
		forgotten = true;
		post( 'cresta_cr_forget', {} );
		var notice = document.getElementById( 'cresta-cr-notice' );
		if ( notice ) {
			notice.textContent = config.texts.forgotten;
		}
	} );
} )();
