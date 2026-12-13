/* Cookie scanner of the Total SEO admin: loads sample pages in hidden frames and reads the cookies they set. */
( function () {
	'use strict';
	var btn = document.getElementById( 'tseo-cookie-scan' ), A = window.TSEOConsentAdmin;
	if ( ! btn || ! A ) { return; }
	var status = document.getElementById( 'tseo-cookie-scan-status' );
	function say( t ) { status.textContent = t; }
	function post( data ) {
		var b = new URLSearchParams();
		b.append( 'action', 'tseo_cookie_scan' );
		b.append( 'nonce', A.nonce );
		Object.keys( data ).forEach( function ( k ) {
			if ( Array.isArray( data[ k ] ) ) { data[ k ].forEach( function ( v ) { b.append( k + '[]', v ); } ); } else { b.append( k, data[ k ] ); }
		} );
		return fetch( A.ajax, { method: 'POST', credentials: 'same-origin', body: b } ).then( function ( r ) { return r.json(); } ).then( function ( j ) {
			if ( ! j || ! j.success ) { throw new Error( ( j && j.data ) || 'Error' ); }
			return j.data;
		} );
	}
	function browserCookies() {
		return document.cookie.split( ';' ).map( function ( c ) { return c.split( '=' )[ 0 ].trim(); } ).filter( Boolean );
	}
	function frame( url ) {
		return new Promise( function ( resolve ) {
			var f = document.createElement( 'iframe' );
			f.style.cssText = 'position:absolute;left:-9999px;width:1024px;height:768px;border:0';
			f.setAttribute( 'aria-hidden', 'true' );
			f.src = url;
			var done = function () { setTimeout( function () { if ( f.parentNode ) { f.parentNode.removeChild( f ); } resolve(); }, A.wait ); };
			f.onload = done;
			f.onerror = function () { if ( f.parentNode ) { f.parentNode.removeChild( f ); } resolve(); };
			document.body.appendChild( f );
		} );
	}
	btn.addEventListener( 'click', function () {
		btn.disabled = true;
		var names = {}, services = {};
		say( A.working );
		post( { step: 'prepare' } ).then( function ( d ) {
			var i = 0;
			return ( function next() {
				if ( i >= d.urls.length ) { return Promise.resolve(); }
				var url = d.urls[ i++ ];
				say( A.page + ' ' + i + ' / ' + d.urls.length );
				return post( { step: 'server', url: url } ).then( function ( r ) {
					r.cookies.forEach( function ( n ) { names[ n ] = 1; } );
					Object.keys( r.services ).forEach( function ( s ) { services[ s ] = 1; } );
				} ).catch( function () { /* page unreachable: keep going */ } ).then( function () { return frame( url ); } ).then( function () {
					browserCookies().forEach( function ( n ) { names[ n ] = 1; } );
					return next();
				} );
			}() );
		} ).then( function () {
			return post( { step: 'save', names: Object.keys( names ), services: Object.keys( services ) } );
		} ).then( function ( r ) {
			say( r.message );
			setTimeout( function () { window.location.reload(); }, 1200 );
		} ).catch( function ( e ) { say( e.message ); btn.disabled = false; } );
	} );
}() );
