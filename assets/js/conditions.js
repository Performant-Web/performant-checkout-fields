/* Show and hide conditioned fields on the classic checkout (SPEC F12). The server decides for the order. */
( function () {
	'use strict';

	function read( name ) {
		const inputs = document.querySelectorAll( '[name="' + name + '"]' );
		let value = '';
		inputs.forEach( function ( input ) {
			if ( 'checkbox' === input.type ) {
				value = input.checked ? '1' : value;
			} else if ( 'radio' === input.type ) {
				value = input.checked ? input.value : value;
			} else if ( 'hidden' !== input.type || '' === value ) {
				value = input.value;
			}
		} );
		return value.trim();
	}

	function holds( test, value, expected ) {
		switch ( test ) {
			case 'is':
				return value === expected;
			case 'is_not':
				return value !== expected;
			case 'any':
				return '' !== value;
			case 'empty':
				return '' === value;
			case 'checked':
				return '1' === value;
			case 'not_checked':
				return '1' !== value;
		}
		return true;
	}

	function apply() {
		document
			.querySelectorAll( '[data-perfcf-on]' )
			.forEach( function ( input ) {
				const row = input.closest( '.form-row' );
				if ( row ) {
					row.hidden = ! holds(
						input.dataset.perfcfTest,
						read( input.dataset.perfcfOn ),
						input.dataset.perfcfValue
					);
				}
			} );
	}

	document.addEventListener( 'change', apply );
	document.addEventListener( 'input', apply );
	if ( window.jQuery ) {
		window.jQuery( document.body ).on( 'updated_checkout', apply );
	}
	apply();
} )();
