( function () {
	'use strict';
	if ( ! window.TSEORun ) { return; }
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.tseo-run' ) : null;
		if ( ! btn || btn.disabled ) { return; }
		var status = btn.nextElementSibling;
		var state = { cursor: 0, done: 0 };
		var stop = false;
		btn.disabled = true;
		function say( t ) { if ( status ) { status.textContent = t; } }
		function step() {
			if ( stop ) { return; }
			var body = new URLSearchParams();
			body.append( 'action', 'tseo_run' );
			body.append( 'nonce', TSEORun.nonce );
			body.append( 'job', btn.getAttribute( 'data-job' ) );
			body.append( 'source', btn.getAttribute( 'data-source' ) || '' );
			body.append( 'cursor', state.cursor );
			body.append( 'done', state.done );
			fetch( TSEORun.url, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( j ) {
					if ( ! j || ! j.success ) { throw new Error( ( j && j.data ) || 'Error' ); }
					state.cursor = j.data.cursor;
					state.done = j.data.done;
					say( j.data.message );
					if ( j.data.finished ) {
						btn.disabled = false;
						if ( btn.getAttribute( 'data-reload' ) !== '0' ) { setTimeout( function () { window.location.reload(); }, 1200 ); }
					} else {
						step();
					}
				} )
				.catch( function ( err ) { say( err.message ); btn.disabled = false; } );
		}
		say( TSEORun.working );
		step();
	} );
}() );
