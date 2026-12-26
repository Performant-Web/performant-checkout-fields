/* Reorder the classic checkout fields: drag, or the Move buttons (SPEC F4). */
( function ( $ ) {
	'use strict';

	const text = window.perfcfSorter || {};

	function announce( item ) {
		const message = ( text.moved || '%1$s moved to position %2$d of %3$d.' )
			.replace( '%1$s', item.find( '.perfcf-label' ).text() )
			.replace( '%2$d', item.index() + 1 )
			.replace( '%3$d', item.parent().children().length );
		window.wp.a11y.speak( message );
	}

	$( function () {
		$( '.perfcf-sort-list' ).sortable( {
			handle: '.perfcf-handle',
			axis: 'y',
			update( event, ui ) {
				announce( ui.item );
			},
		} );
		$( '.perfcf-sort-list' ).on( 'click', '.perfcf-move', function () {
			const item = $( this ).closest( 'li' );
			if ( $( this ).data( 'dir' ) === 'up' ) {
				item.prev().before( item );
			} else {
				item.next().after( item );
			}
			$( this ).trigger( 'focus' );
			announce( item );
		} );
	} );
} )( window.jQuery );
