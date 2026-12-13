/**
 * Total SEO - editor panel. Reads the post from the block or classic editor,
 * fills the automatic placeholders, draws the snippet preview and runs the analysis.
 */
( function () {
	'use strict';

	var cfg = window.TSEO;
	var box = document.getElementById( 'tseo-box' );
	if ( ! cfg || ! box || ! window.TSEOAnalyzer ) {
		return;
	}

	var $ = function ( id ) { return document.getElementById( id ); };
	var isFront = box.getAttribute( 'data-front' ) === '1';

	/* ---------------------------------------------------------------- Tabs */
	Array.prototype.forEach.call( box.querySelectorAll( '.tseo-tab' ), function ( tab ) {
		tab.addEventListener( 'click', function () {
			Array.prototype.forEach.call( box.querySelectorAll( '.tseo-tab, .tseo-pane' ), function ( el ) {
				el.classList.remove( 'is-active' );
			} );
			tab.classList.add( 'is-active' );
			box.querySelector( '[data-pane="' + tab.getAttribute( 'data-tab' ) + '"]' ).classList.add( 'is-active' );
		} );
	} );

	var pick = $( 'tseo-pick-image' );
	if ( pick && window.wp && wp.media ) {
		pick.addEventListener( 'click', function () {
			var frame = wp.media( { multiple: false, library: { type: 'image' } } );
			frame.on( 'select', function () {
				var att = frame.state().get( 'selection' ).first().toJSON();
				$( 'tseo_og_image' ).value = att.url;
			} );
			frame.open();
		} );
	}

	/* -------------------------------------------------------- Editor data */
	function slugify( s ) {
		return String( s ).toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' )
			.replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' );
	}

	function plain( html ) {
		var d = new DOMParser().parseFromString( '<body>' + html + '</body>', 'text/html' );
		return ( d.body.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	}

	function truncate( s, max ) {
		if ( s.length <= max ) {
			return s;
		}
		var cut = s.slice( 0, max );
		var sp = cut.lastIndexOf( ' ' );
		if ( sp > max * 0.6 ) {
			cut = cut.slice( 0, sp );
		}
		return cut.replace( /[\s,.;:-]+$/, '' ) + '…';
	}

	function editorData() {
		var d = { title: '', slug: '', excerpt: '', html: '' };
		var ed = window.wp && wp.data && wp.data.select( 'core/editor' );
		if ( ed && ed.getEditedPostAttribute ) {
			d.title = ed.getEditedPostAttribute( 'title' ) || '';
			d.slug = ed.getEditedPostAttribute( 'slug' ) || '';
			d.excerpt = ed.getEditedPostAttribute( 'excerpt' ) || '';
			d.html = ed.getEditedPostContent ? ed.getEditedPostContent() : ( ed.getEditedPostAttribute( 'content' ) || '' );
		} else {
			d.title = $( 'title' ) ? $( 'title' ).value : '';
			d.slug = $( 'post_name' ) ? $( 'post_name' ).value : '';
			d.excerpt = $( 'excerpt' ) ? $( 'excerpt' ).value : '';
			var mce = window.tinyMCE && window.tinyMCE.get( 'content' );
			d.html = mce && ! mce.isHidden() ? mce.getContent() : ( $( 'content' ) ? $( 'content' ).value : '' );
		}
		if ( cfg.builderText && d.html.replace( /<[^>]*>|\s+/g, '' ).length < 40 ) {
			d.html = '<p>' + cfg.builderText + '</p>'; // Page builders keep content outside the editor.
		}
		if ( ! d.slug ) {
			d.slug = slugify( d.title );
		}
		return d;
	}

	/* ----------------------------------------------------------- Templates */
	function replaceVars( tpl, ctx ) {
		var sep = cfg.sep;
		var map = {
			'%%sitename%%': cfg.siteName, '%%tagline%%': cfg.tagline, '%%sep%%': sep,
			'%%title%%': ctx.title || '', '%%excerpt%%': ctx.excerpt || '',
			'%%category%%': '', '%%date%%': '', '%%author%%': '', '%%term%%': '', '%%searchphrase%%': ''
		};
		var out = tpl.replace( /%%[a-z]+%%/g, function ( m ) { return map[ m ] !== undefined ? map[ m ] : ''; } );
		out = out.replace( /\s+/g, ' ' );
		var q = sep.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
		out = out.replace( new RegExp( '^(\\s*' + q + '\\s*)+|(\\s*' + q + '\\s*)+$', 'g' ), '' );
		return out.trim();
	}

	/* -------------------------------------------------------------- Render */
	var timer = null;
	var fTitle = $( 'tseo_title' );
	var fDesc = $( 'tseo_desc' );

	function run() {
		var d = editorData();
		var excerpt = d.excerpt.trim() ? plain( d.excerpt ) : truncate( plain( d.html ), 155 );
		var ctx = { title: d.title, excerpt: truncate( excerpt, 155 ) };

		var autoTitle = replaceVars( isFront ? cfg.homeTemplate : cfg.titleTemplate, ctx );
		var autoDesc = replaceVars( cfg.descTemplate, ctx );
		fTitle.placeholder = autoTitle;
		fDesc.placeholder = autoDesc;

		var seoTitle = fTitle.value.trim() ? replaceVars( fTitle.value, ctx ) : autoTitle;
		var desc = fDesc.value.trim() ? replaceVars( fDesc.value, ctx ) : autoDesc;

		var host = '';
		try { host = new URL( cfg.siteUrl ).host; } catch ( e ) { /* ignore */ }
		var snippet = $( 'tseo-snippet' );
		snippet.querySelector( '.tseo-snippet-url' ).textContent = host + ( d.slug ? ' › ' + d.slug : '' );
		snippet.querySelector( '.tseo-snippet-title' ).textContent = truncate( seoTitle, 60 );
		snippet.querySelector( '.tseo-snippet-desc' ).textContent = truncate( desc, 160 );

		Array.prototype.forEach.call( box.querySelectorAll( '.tseo-count' ), function ( el ) {
			var field = $( el.getAttribute( 'data-count-for' ) );
			var max = parseInt( el.getAttribute( 'data-max' ), 10 );
			var len = ( field === fTitle ? seoTitle : desc ).length;
			el.textContent = len + '/' + max;
			el.classList.toggle( 'is-over', len > max );
		} );

		var result = window.TSEOAnalyzer.analyze( {
			keyword: $( 'tseo_focuskw' ).value,
			seoTitle: seoTitle,
			desc: desc,
			descIsCustom: !! fDesc.value.trim(),
			slug: d.slug,
			html: d.html,
			siteUrl: cfg.siteUrl
		}, cfg.i18n, cfg.locale );

		[ [ 'tseo-checks-seo', result.seo ], [ 'tseo-checks-read', result.read ] ].forEach( function ( pair ) {
			var ul = $( pair[ 0 ] );
			ul.textContent = '';
			pair[ 1 ].forEach( function ( c ) {
				var li = document.createElement( 'li' );
				li.className = 'tseo-' + c.status;
				li.textContent = c.text;
				ul.appendChild( li );
			} );
		} );

		$( 'tseo-light' ).className = 'tseo-light tseo-' + result.light;
		$( 'tseo-light-label' ).textContent = cfg.i18n[ 'light_' + result.light ];
	}

	function schedule() {
		clearTimeout( timer );
		timer = setTimeout( run, 500 );
	}

	/* ----------------------------------------------------------- AI (optional) */
	if ( TSEO.ai ) {
		[ [ 'tseo_focuskw', 'focuskw' ], [ 'tseo_title', 'title' ], [ 'tseo_desc', 'desc' ] ].forEach( function ( pair ) {
			var field = $( pair[ 0 ] );
			if ( ! field ) { return; }
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'button button-small';
			btn.style.margin = '4px 0';
			btn.textContent = TSEO.ai.label;
			field.parentNode.insertBefore( btn, field.nextSibling );
			btn.addEventListener( 'click', function () {
				var d = editorData();
				var body = new URLSearchParams();
				body.append( 'action', 'tseo_ai' );
				body.append( 'nonce', TSEO.ai.nonce );
				body.append( 'kind', pair[ 1 ] );
				body.append( 'post_id', ( $( 'post_ID' ) || {} ).value || '' );
				body.append( 'title', d.title );
				body.append( 'kw', $( 'tseo_focuskw' ).value );
				body.append( 'content', plain( d.html ).slice( 0, 6000 ) );
				btn.disabled = true;
				btn.textContent = TSEO.ai.busy;
				fetch( TSEO.ai.url, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( j ) {
						if ( j && j.success ) {
							field.value = j.data;
							field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
						} else {
							window.alert( ( j && j.data ) || 'Error' );
						}
					} )
					.catch( function ( e ) { window.alert( e.message ); } )
					.then( function () { btn.disabled = false; btn.textContent = TSEO.ai.label; } );
			} );
		} );
	}

	box.addEventListener( 'input', schedule );
	if ( window.wp && wp.data && wp.data.subscribe && wp.data.select( 'core/editor' ) ) {
		wp.data.subscribe( schedule );
	} else {
		[ 'title', 'content', 'excerpt' ].forEach( function ( id ) {
			var el = $( id );
			el && el.addEventListener( 'input', schedule );
		} );
		setInterval( schedule, 3000 ); // TinyMCE changes.
	}
	run();
}() );
