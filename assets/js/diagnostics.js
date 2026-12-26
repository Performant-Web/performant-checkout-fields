( function () {
	const button = document.getElementById( 'perfcf-copy' );
	const area = document.getElementById( 'perfcf-diagnostics' );
	const status = document.getElementById( 'perfcf-copied' );
	if ( ! button || ! area || ! status || ! navigator.clipboard ) {
		if ( button ) {
			button.hidden = true;
		}
		return;
	}
	button.addEventListener( 'click', function () {
		navigator.clipboard.writeText( area.value ).then( function () {
			status.textContent = window.perfcfDiagnostics.copied;
		} );
	} );
} )();
