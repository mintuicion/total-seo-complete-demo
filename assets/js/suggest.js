/* Internal link suggestions for the Total SEO editor panel. */
( function () {
	'use strict';
	var S = window.TSEOSuggest, box = document.getElementById( 'tseo-suggest' );
	if ( ! S || ! box ) { return; }

	function content() {
		if ( window.wp && wp.data && wp.data.select && wp.data.select( 'core/editor' ) && wp.data.select( 'core/editor' ).getEditedPostContent ) {
			return wp.data.select( 'core/editor' ).getEditedPostContent();
		}
		var t = document.getElementById( 'content' );
		return t ? t.value : '';
	}
	function title() {
		var t = document.getElementById( 'title' );
		if ( t ) { return t.value; }
		return window.wp && wp.data && wp.data.select( 'core/editor' ) ? wp.data.select( 'core/editor' ).getEditedPostAttribute( 'title' ) || '' : '';
	}
	function el( tag, text, cls ) {
		var e = document.createElement( tag );
		if ( text ) { e.textContent = text; }
		if ( cls ) { e.className = cls; }
		return e;
	}

	var btn = el( 'button', S.label, 'button' ), list = el( 'ul', '', 'tseo-suggest-list' );
	btn.type = 'button';
	box.appendChild( btn );
	box.appendChild( list );

	btn.addEventListener( 'click', function () {
		var body = new URLSearchParams();
		body.append( 'action', 'tseo_suggest' );
		body.append( 'nonce', S.nonce );
		body.append( 'post_id', ( document.getElementById( 'post_ID' ) || {} ).value || '' );
		body.append( 'kw', ( document.getElementById( 'tseo_focuskw' ) || {} ).value || '' );
		body.append( 'title', title() );
		body.append( 'content', content().replace( /<[^>]+>/g, ' ' ).slice( 0, 20000 ) );
		btn.disabled = true;
		list.innerHTML = '';
		list.appendChild( el( 'li', S.busy ) );
		fetch( S.url, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) {
				list.innerHTML = '';
				if ( ! j || ! j.success || ! j.data.length ) {
					list.appendChild( el( 'li', S.none ) );
					return;
				}
				j.data.forEach( function ( it ) {
					var li = el( 'li' ), a = el( 'a', it.title ), copy = el( 'button', S.copy, 'button button-small' );
					a.href = it.url; a.target = '_blank'; a.rel = 'noopener';
					copy.type = 'button';
					copy.style.marginLeft = '8px';
					copy.addEventListener( 'click', function () {
						var html = '<a href="' + it.url + '">' + ( it.anchor || it.title ) + '</a>';
						( navigator.clipboard ? navigator.clipboard.writeText( html ) : Promise.reject() ).then( function () { copy.textContent = S.copied; }, function () { window.prompt( S.copy, html ); } );
					} );
					li.appendChild( a );
					if ( it.anchor ) { li.appendChild( el( 'span', ' — ' + S.anchor + ': “' + it.anchor + '”', 'description' ) ); }
					li.appendChild( copy );
					list.appendChild( li );
				} );
			} )
			.catch( function ( e ) { list.innerHTML = ''; list.appendChild( el( 'li', e.message ) ); } )
			.then( function () { btn.disabled = false; } );
	} );
}() );
