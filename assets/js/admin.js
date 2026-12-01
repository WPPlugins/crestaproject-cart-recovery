/**
 * CrestaProject Cart Recovery — admin screens.
 *
 * Links and buttons with data-cresta-cr-confirm ask before they act (delete a cart, a new link).
 */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( event ) {
		var target = event.target.closest ? event.target.closest( '[data-cresta-cr-confirm]' ) : null;
		if ( target && ! window.confirm( target.getAttribute( 'data-cresta-cr-confirm' ) ) ) {
			event.preventDefault();
		}
	} );
}() );
