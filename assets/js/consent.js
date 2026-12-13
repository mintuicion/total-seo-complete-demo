/* Total SEO cookie consent: banner, blocking release, cookie deletion, Google Consent Mode. */
( function () {
	'use strict';
	var cfgEl = document.getElementById( 'tseo-consent-cfg' );
	if ( ! cfgEl ) { return; }
	var C = JSON.parse( cfgEl.textContent ), T = C.txt, CK = 'tseo_consent';
	var LET = { preferences: 'p', statistics: 's', marketing: 'm' };
	var allowed = { necessary: true, preferences: false, statistics: false, marketing: false };
	var model = 'optin', region = '', root = null, tabEl = null, backdrop = null, lastFocus = null;
	var gpc = !! ( navigator.globalPrivacyControl );

	function h( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) { e.className = cls; }
		if ( text ) { e.textContent = text; }
		return e;
	}
	function getCookie( n ) {
		var m = document.cookie.match( new RegExp( '(?:^|; )' + n.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) + '=([^;]*)' ) );
		return m ? decodeURIComponent( m[ 1 ] ) : '';
	}
	function setCookie( n, v, days ) {
		document.cookie = n + '=' + encodeURIComponent( v ) + ';expires=' + new Date( Date.now() + days * 864e5 ).toUTCString() + ';path=/;SameSite=Lax' + ( location.protocol === 'https:' ? ';Secure' : '' );
	}
	function parse() {
		var m = /^(\d+)\.(\d+)\.([pnsm0]*)$/.exec( getCookie( CK ) );
		return m && +m[ 1 ] === C.v ? { ts: +m[ 2 ], cats: m[ 3 ] } : null;
	}
	function letters() {
		return [ 'preferences', 'statistics', 'marketing' ].filter( function ( c ) { return allowed[ c ]; } ).map( function ( c ) { return LET[ c ]; } ).join( '' );
	}
	function setAllowed( cats ) {
		allowed.preferences = cats.indexOf( 'p' ) > -1;
		allowed.statistics = cats.indexOf( 's' ) > -1;
		allowed.marketing = cats.indexOf( 'm' ) > -1;
	}

	/* ---- release blocked scripts and frames ---- */
	function activate() {
		var q = [].slice.call( document.querySelectorAll( 'script[type="text/plain"][data-tseo-cat], iframe[data-tseo-cat]' ) ).filter( function ( n ) { return allowed[ n.getAttribute( 'data-tseo-cat' ) ]; } );
		( function next() {
			var n = q.shift();
			if ( ! n ) { return; }
			if ( n.tagName === 'IFRAME' ) {
				var ph = n.previousElementSibling;
				if ( ph && ph.className === 'tseo-cc-ph' ) { ph.parentNode.removeChild( ph ); }
				n.src = n.getAttribute( 'data-tseo-src' );
				n.removeAttribute( 'data-tseo-cat' );
				n.removeAttribute( 'data-tseo-src' );
				return next();
			}
			var s = document.createElement( 'script' );
			[].forEach.call( n.attributes, function ( a ) {
				if ( a.name === 'type' || a.name === 'data-tseo-cat' || a.name === 'data-tseo-type' ) { return; }
				s.setAttribute( a.name === 'data-tseo-src' ? 'src' : a.name, a.value );
			} );
			if ( n.getAttribute( 'data-tseo-type' ) ) { s.type = n.getAttribute( 'data-tseo-type' ); }
			s.text = n.textContent;
			var ext = s.hasAttribute( 'src' );
			s.async = false;
			if ( ext ) { s.onload = s.onerror = next; }
			n.parentNode.replaceChild( s, n );
			if ( ! ext ) { next(); }
		}() );
	}
	function placeholders() {
		[].forEach.call( document.querySelectorAll( 'iframe[data-tseo-cat]' ), function ( f ) {
			if ( allowed[ f.getAttribute( 'data-tseo-cat' ) ] || ( f.previousElementSibling && f.previousElementSibling.className === 'tseo-cc-ph' ) ) { return; }
			var d = h( 'div', 'tseo-cc-ph' ), b = h( 'button', '', T.tab );
			d.appendChild( h( 'p', '', T.blocked ) );
			b.type = 'button';
			b.setAttribute( 'data-tseo-consent-open', '' );
			d.appendChild( b );
			f.parentNode.insertBefore( d, f );
		} );
	}

	/* ---- delete cookies that were not accepted ---- */
	function expire( name ) {
		var parts = location.hostname.split( '.' ), doms = [ '' ], paths = [ '/' ], p = '', i;
		for ( i = 0; i < parts.length - 1; i++ ) {
			doms.push( parts.slice( i ).join( '.' ), '.' + parts.slice( i ).join( '.' ) );
		}
		location.pathname.split( '/' ).forEach( function ( s ) { if ( s ) { p += '/' + s; paths.push( p, p + '/' ); } } );
		doms.forEach( function ( d ) {
			paths.forEach( function ( path ) {
				document.cookie = name + '=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=' + path + ( d ? ';domain=' + d : '' ) + ';SameSite=Lax' + ( location.protocol === 'https:' ? ';Secure' : '' );
			} );
		} );
	}
	function purge( guardList ) {
		var rules = ( guardList ? C.guard : C.del ).filter( function ( r ) { return ! allowed[ r[ 1 ] ]; } ).map( function ( r ) {
			return new RegExp( '^' + r[ 0 ].replace( /[.+?^${}()|[\]\\]/g, '\\$&' ).replace( /\*/g, '.*' ) + '$' );
		} );
		if ( ! rules.length ) { return; }
		document.cookie.split( ';' ).forEach( function ( c ) {
			var n = c.split( '=' )[ 0 ].trim();
			if ( n && rules.some( function ( re ) { return re.test( n ); } ) ) { expire( n ); }
		} );
	}

	/* Until the visitor decides, nothing but essential cookies may stay: sweep now and for a while after load. */
	function guard() {
		var n = 0, t = setInterval( function () { purge( true ); if ( ++n > 20 ) { clearInterval( t ); } }, 1500 );
		purge( true );
	}

	/* ---- Google Consent Mode v2 ---- */
	function gcmUpdate() {
		if ( C.gcm === 'off' || typeof window.gtag !== 'function' ) { return; }
		var g = function ( c ) { return allowed[ c ] ? 'granted' : 'denied'; };
		window.gtag( 'consent', 'update', { ad_storage: g( 'marketing' ), ad_user_data: g( 'marketing' ), ad_personalization: g( 'marketing' ), analytics_storage: g( 'statistics' ), functionality_storage: g( 'preferences' ), personalization_storage: g( 'preferences' ), security_storage: 'granted' } );
	}

	function apply() {
		activate();
		purge();
		placeholders();
		gcmUpdate();
		try { document.dispatchEvent( new CustomEvent( 'tseo:consent', { detail: { allowed: JSON.parse( JSON.stringify( allowed ) ) } } ) ); } catch ( e ) { /* old browser */ }
	}

	function decide( choice ) {
		var cats = letters(), beyond = cats !== '', days = beyond ? C.days : ( C.reask > 0 ? C.reask : C.days );
		setCookie( CK, C.v + '.' + Math.floor( Date.now() / 1000 ) + '.' + ( cats || '0' ), days );
		var body = new URLSearchParams();
		body.append( 'action', 'tseo_consent_log' );
		body.append( 'choice', choice );
		body.append( 'cats', cats );
		body.append( 'v', C.v );
		body.append( 'region', region );
		body.append( 'url', location.href );
		try { fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: body, keepalive: true } ); } catch ( e ) { /* ignore */ }
		apply();
		close();
		showTab();
	}

	/* ---- interface ---- */
	var CSS = '.tseo-cc,.tseo-cc *,.tseo-cc-tab{box-sizing:border-box}.tseo-cc{position:fixed;z-index:2147483000;background:var(--tcc-bg);color:var(--tcc-tx);font:15px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;box-shadow:0 8px 30px rgba(0,0,0,.25);padding:20px;max-height:90vh;overflow:auto}.tseo-cc--bar{left:0;right:0;bottom:0;border-top:1px solid rgba(0,0,0,.1)}.tseo-cc--bar .tseo-cc-in{max-width:1100px;margin:0 auto}.tseo-cc--left,.tseo-cc--right{bottom:16px;width:380px;max-width:calc(100% - 32px);border-radius:12px}.tseo-cc--left{left:16px}.tseo-cc--right{right:16px}.tseo-cc--center{left:50%;top:50%;transform:translate(-50%,-50%);width:520px;max-width:calc(100% - 32px);border-radius:14px}.tseo-cc-bd{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:2147482999}.tseo-cc h2{margin:0 0 8px;font-size:18px;color:inherit}.tseo-cc p{margin:0 0 12px;color:inherit}.tseo-cc a{color:var(--tcc-p)}.tseo-cc-btns{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}.tseo-cc-btns button,.tseo-cc-ph button{font:inherit;font-weight:600;cursor:pointer;border-radius:8px;padding:10px 16px;border:2px solid var(--tcc-p);background:var(--tcc-p);color:#fff;flex:1 1 auto}.tseo-cc-btns button.tseo-alt{background:transparent;color:var(--tcc-p)}.tseo-cc-cat{border-top:1px solid rgba(0,0,0,.12);padding:10px 0}.tseo-cc-cat label{display:flex;justify-content:space-between;align-items:center;gap:12px;font-weight:600}.tseo-cc-cat input{width:20px;height:20px;accent-color:var(--tcc-p)}.tseo-cc-cat small{display:block;opacity:.8;font-weight:400}.tseo-cc-cat details{margin-top:6px;font-size:13px}.tseo-cc-cat table{width:100%;border-collapse:collapse;margin-top:6px}.tseo-cc-cat td,.tseo-cc-cat th{border:1px solid rgba(0,0,0,.12);padding:4px 6px;text-align:left;vertical-align:top;word-break:break-word}.tseo-cc-tab{position:fixed;bottom:16px;z-index:2147482990;background:var(--tcc-bg);color:var(--tcc-tx);border:1px solid rgba(0,0,0,.2);border-radius:999px;padding:8px 14px;font:600 13px system-ui,sans-serif;cursor:pointer;box-shadow:0 2px 10px rgba(0,0,0,.2)}.tseo-cc-ph{background:#f3f4f6;color:#1f2937;padding:16px;text-align:center;border-radius:8px;margin:8px 0}.tseo-cc-ph button{max-width:260px}@media(max-width:600px){.tseo-cc--left,.tseo-cc--right{left:0;right:0;bottom:0;width:100%;max-width:100%;border-radius:12px 12px 0 0}}';

	function style() {
		var s = h( 'style' );
		s.textContent = CSS;
		document.head.appendChild( s );
		document.documentElement.style.setProperty( '--tcc-p', C.colors.p );
		document.documentElement.style.setProperty( '--tcc-bg', C.colors.bg );
		document.documentElement.style.setProperty( '--tcc-tx', C.colors.tx );
	}
	function btn( label, alt, fn ) {
		var b = h( 'button', alt ? 'tseo-alt' : '', label );
		b.type = 'button';
		b.addEventListener( 'click', fn );
		return b;
	}
	function links( p ) {
		var any = false;
		[ [ C.policy, T.policy ], [ C.cpolicy, T.cpolicy ] ].forEach( function ( l ) {
			if ( ! l[ 0 ] ) { return; }
			var a = h( 'a', '', l[ 1 ] );
			a.href = l[ 0 ];
			a.target = '_blank';
			a.rel = 'noopener';
			p.appendChild( document.createTextNode( any ? ' · ' : ' ' ) );
			p.appendChild( a );
			any = true;
		} );
	}
	function close() {
		if ( root && root.parentNode ) { root.parentNode.removeChild( root ); }
		if ( backdrop && backdrop.parentNode ) { backdrop.parentNode.removeChild( backdrop ); }
		root = backdrop = null;
		if ( lastFocus && lastFocus.focus ) { try { lastFocus.focus(); } catch ( e ) { /* gone */ } }
	}
	function setAll( on ) {
		[ 'preferences', 'statistics', 'marketing' ].forEach( function ( c ) { allowed[ c ] = on; } );
	}
	function build( panel ) {
		close();
		if ( tabEl ) { tabEl.style.display = 'none'; }
		lastFocus = document.activeElement;
		root = h( 'div', 'tseo-cc tseo-cc--' + C.pos );
		root.setAttribute( 'role', 'dialog' );
		root.setAttribute( 'aria-labelledby', 'tseo-cc-title' );
		if ( C.pos === 'center' ) { root.setAttribute( 'aria-modal', 'true' ); }
		var inner = h( 'div', 'tseo-cc-in' ), t = h( 'h2', '', T.title ), p = h( 'p', '', model === 'optout' ? T.msg_optout : T.msg_optin );
		t.id = 'tseo-cc-title';
		links( p );
		inner.appendChild( t );
		inner.appendChild( p );
		if ( model === 'optout' && gpc ) { inner.appendChild( h( 'p', '', T.gpc ) ); }
		var checks = {};
		if ( panel ) {
			C.cats.forEach( function ( c ) {
				var box = h( 'div', 'tseo-cc-cat' ), lab = h( 'label' ), left = h( 'span', '', c.name ), small = h( 'small', '', c.desc ), inp = h( 'input' );
				left.appendChild( small );
				inp.type = 'checkbox';
				if ( c.id === 'necessary' ) { inp.checked = true; inp.disabled = true; } else { inp.checked = !! allowed[ c.id ]; checks[ c.id ] = inp; }
				lab.appendChild( left );
				lab.appendChild( c.id === 'necessary' ? h( 'span', '', T.always ) : inp );
				box.appendChild( lab );
				var d = h( 'details' ), sm = h( 'summary', '', T.details + ' (' + c.cookies.length + ')' );
				d.appendChild( sm );
				if ( c.cookies.length ) {
					var tb = h( 'table' ), hr = h( 'tr' );
					[ T.name, T.provider, T.purpose, T.duration ].forEach( function ( x ) { hr.appendChild( h( 'th', '', x ) ); } );
					tb.appendChild( hr );
					c.cookies.forEach( function ( k ) {
						var r = h( 'tr' );
						[ k.n, k.p, k.u, k.d ].forEach( function ( x ) { r.appendChild( h( 'td', '', x ) ); } );
						tb.appendChild( r );
					} );
					d.appendChild( tb );
				} else {
					d.appendChild( h( 'p', '', T.none ) );
				}
				box.appendChild( d );
				inner.appendChild( box );
			} );
		}
		var row = h( 'div', 'tseo-cc-btns' );
		if ( panel ) {
			row.appendChild( btn( T.save, false, function () {
				Object.keys( checks ).forEach( function ( k ) { allowed[ k ] = checks[ k ].checked; } );
				decide( letters() === '' ? 'none' : 'custom' );
			} ) );
			row.appendChild( btn( T.accept, true, function () { setAll( true ); decide( 'all' ); } ) );
			row.appendChild( btn( T.reject, true, function () { setAll( false ); decide( 'none' ); } ) );
		} else if ( model === 'optout' ) {
			row.appendChild( btn( T.accept, false, function () { setAll( true ); decide( 'all' ); } ) );
			row.appendChild( btn( T.optout, false, function () { setAll( true ); allowed.marketing = false; decide( 'optout' ); } ) );
			row.appendChild( btn( T.custom, true, function () { build( true ); } ) );
		} else {
			// Same weight for accepting and rejecting, as the GDPR and the UK regulator expect.
			row.appendChild( btn( T.accept, false, function () { setAll( true ); decide( 'all' ); } ) );
			row.appendChild( btn( T.reject, false, function () { setAll( false ); decide( 'none' ); } ) );
			row.appendChild( btn( T.custom, true, function () { build( true ); } ) );
		}
		inner.appendChild( row );
		root.appendChild( inner );
		if ( C.pos === 'center' && C.backdrop ) {
			backdrop = h( 'div', 'tseo-cc-bd' );
			document.body.appendChild( backdrop );
		}
		document.body.appendChild( root );
		var first = root.querySelector( 'button' );
		if ( first ) { first.focus(); }
	}
	function showTab() {
		if ( ! C.tab ) { return; }
		if ( ! tabEl ) {
			tabEl = h( 'button', 'tseo-cc-tab', T.tab );
			tabEl.type = 'button';
			tabEl.setAttribute( 'data-tseo-consent-open', '' );
			tabEl.style[ C.pos === 'left' ? 'right' : 'left' ] = '16px';
			document.body.appendChild( tabEl );
		}
		tabEl.style.display = '';
	}

	document.addEventListener( 'click', function ( e ) {
		var o = e.target.closest ? e.target.closest( '[data-tseo-consent-open], a[href="#cookie-settings"]' ) : null;
		if ( o ) { e.preventDefault(); build( true ); }
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( ! root ) { return; }
		if ( e.key === 'Escape' ) { close(); showTab(); }
		if ( e.key === 'Tab' && C.pos === 'center' ) {
			var f = root.querySelectorAll( 'button:not([disabled]),a[href],input:not([disabled]),summary' );
			if ( ! f.length ) { return; }
			var a = f[ 0 ], z = f[ f.length - 1 ];
			if ( e.shiftKey && document.activeElement === a ) { e.preventDefault(); z.focus(); }
			else if ( ! e.shiftKey && document.activeElement === z ) { e.preventDefault(); a.focus(); }
		}
	} );

	function resolveRegion( cb ) {
		if ( C.regions.length === 1 ) { return cb( C.regions[ 0 ] ); }
		var strict = function () { return C.models.indexOf( 'optin' ) > -1 ? C.regions[ C.models.indexOf( 'optin' ) ] : C.regions[ 0 ]; };
		var cached = '';
		try { cached = sessionStorage.getItem( 'tseo_geo' ); } catch ( e ) { /* blocked */ }
		var done = function ( r ) { cb( C.regions.indexOf( r ) > -1 ? r : strict() ); };
		if ( cached !== null && cached !== '' ) { return done( cached === '-' ? '' : cached ); }
		fetch( C.ajax + '?action=tseo_consent_geo', { credentials: 'same-origin' } ).then( function ( r ) { return r.json(); } ).then( function ( j ) {
			var r = j && j.success ? j.data.r : '';
			try { sessionStorage.setItem( 'tseo_geo', r || '-' ); } catch ( e ) { /* blocked */ }
			done( r );
		} ).catch( function () { done( '' ); } );
	}

	window.TSEOConsent = { open: function () { build( true ); }, allowed: function ( c ) { return !! allowed[ c ]; } };

	function init() {
		style();
		var st = parse();
		if ( st ) {
			setAllowed( st.cats );
			apply();
			showTab();
			return;
		}
		resolveRegion( function ( r ) {
			region = r;
			model = C.models[ C.regions.indexOf( r ) ];
			// Opt-out regions run everything until the visitor opts out; opt-in regions run nothing optional.
			setAllowed( model === 'optout' ? ( gpc ? 'ps' : 'psm' ) : '' );
			apply();
			if ( model !== 'optout' ) { guard(); }
			build( false );
		} );
	}
	if ( document.readyState === 'loading' ) { document.addEventListener( 'DOMContentLoaded', init ); } else { init(); }
}() );
