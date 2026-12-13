/**
 * Total SEO - content analyser. Pure functions, no WordPress dependency.
 * window.TSEOAnalyzer.analyze(input, i18n, locale) -> { seo: [], read: [], light }
 * Each check: { status: 'good' | 'ok' | 'bad', text }
 */
( function ( root ) {
	'use strict';

	function fmt( str, args ) {
		var i = 0;
		return String( str ).replace( /%s/g, function () {
			return args[ i++ ] !== undefined ? args[ i - 1 ] : '';
		} );
	}

	function norm( s ) {
		return String( s || '' ).toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' );
	}

	function words( text ) {
		return text.match( /[\p{L}\p{N}][\p{L}\p{N}'’-]*/gu ) || [];
	}

	function containsKeyword( haystack, keyword ) {
		var h = norm( haystack );
		var k = norm( keyword ).trim();
		if ( ! k ) {
			return false;
		}
		if ( h.indexOf( k ) !== -1 ) {
			return true;
		}
		var parts = k.split( /\s+/ );
		return parts.length > 1 && parts.every( function ( p ) {
			return h.indexOf( p ) !== -1;
		} );
	}

	function countOccurrences( haystack, keyword ) {
		var h = norm( haystack );
		var k = norm( keyword ).trim();
		if ( ! k ) {
			return 0;
		}
		var n = 0;
		var pos = h.indexOf( k );
		while ( pos !== -1 ) {
			n++;
			pos = h.indexOf( k, pos + k.length );
		}
		return n;
	}

	function langOf( locale ) {
		var m = /^(es|fr|de|it|pt)/i.exec( locale || '' );
		return m ? m[1].toLowerCase() : 'en';
	}

	function syllables( word, lang ) {
		var w = norm( word ).replace( /[^a-z]/g, '' );
		if ( ! w ) {
			return 0;
		}
		if ( lang === 'es' || lang === 'it' || lang === 'pt' ) {
			var groups = ( w.match( /[aeiouy]+/g ) || [] ).length;
			var hiatus = ( w.match( /[aeo][aeo]/g ) || [] ).length;
			return Math.max( 1, groups + hiatus );
		}
		if ( lang === 'fr' ) {
			w = w.replace( /(?:[^aeiouy]es|e)$/, '' );
			return Math.max( 1, ( w.match( /[aeiouy]+/g ) || [] ).length );
		}
		if ( lang === 'de' ) {
			return Math.max( 1, ( w.match( /(?:[aeiouy]|ae|oe|ue)+/g ) || [] ).length );
		}
		w = w.replace( /(?:[^laeiouy]es|ed|[^laeiouy]e)$/, '' ).replace( /^y/, '' );
		return Math.max( 1, ( w.match( /[aeiouy]{1,2}/g ) || [] ).length );
	}

	/* Readability 0-100 (higher = easier) with the formula of each language. */
	function readingEase( lang, wc, sc, syl, letters ) {
		var asl = wc / sc, asw = syl / wc;
		switch ( lang ) {
			case 'es': return 206.84 - 0.6 * ( asw * 100 ) - 1.02 * ( sc / wc * 100 );   // Fernandez Huerta
			case 'fr': return 207 - 1.015 * asl - 73.6 * asw;                            // Kandel-Moles
			case 'de': return 180 - asl - 58.5 * asw;                                    // Amstad
			case 'it': return 89 + ( 300 * sc - 10 * letters ) / wc;                     // Gulpease
			case 'pt': return 248.835 - 1.015 * asl - 84.6 * asw;                        // Flesch (Martins)
			default: return 206.835 - 1.015 * asl - 84.6 * asw;                          // Flesch
		}
	}

	function analyze( input, i18n, locale ) {
		var t = function ( key ) {
			return fmt( i18n[ key ] || key, Array.prototype.slice.call( arguments, 1 ) );
		};
		var lang = langOf( locale );
		var kw = ( input.keyword || '' ).trim();

		var doc = new DOMParser().parseFromString( '<body>' + ( input.html || '' ) + '</body>', 'text/html' );
		var text = ( doc.body.textContent || '' ).replace( /\s+/g, ' ' ).trim();
		var wordList = words( text );
		var wc = wordList.length;

		var paragraphs = Array.prototype.slice.call( doc.querySelectorAll( 'p' ) )
			.map( function ( p ) { return p.textContent.trim(); } )
			.filter( Boolean );
		var headings = Array.prototype.slice.call( doc.querySelectorAll( 'h2,h3,h4,h5,h6' ) );
		var images = Array.prototype.slice.call( doc.querySelectorAll( 'img' ) );
		var links = Array.prototype.slice.call( doc.querySelectorAll( 'a[href]' ) );

		var host = '';
		try { host = new URL( input.siteUrl ).host; } catch ( e ) { /* ignore */ }
		var internal = 0;
		var external = 0;
		links.forEach( function ( a ) {
			var href = a.getAttribute( 'href' ) || '';
			if ( /^(#|mailto:|tel:)/i.test( href ) ) {
				return;
			}
			if ( /^\//.test( href ) || ( host && href.indexOf( host ) !== -1 ) || ! /^[a-z]+:/i.test( href ) ) {
				internal++;
			} else {
				external++;
			}
		} );

		var seo = [];
		var read = [];
		var add = function ( list, status, text ) { list.push( { status: status, text: text } ); };

		/* ---------------------------------------------------------- SEO */
		if ( ! kw ) {
			add( seo, 'bad', t( 'kw_missing' ) );
		} else {
			add( seo, containsKeyword( input.seoTitle, kw ) ? 'good' : 'bad', t( containsKeyword( input.seoTitle, kw ) ? 'kw_title_ok' : 'kw_title_bad' ) );
			add( seo, containsKeyword( input.desc, kw ) ? 'good' : 'bad', t( containsKeyword( input.desc, kw ) ? 'kw_desc_ok' : 'kw_desc_bad' ) );

			var slugText = String( input.slug || '' ).replace( /-/g, ' ' );
			var slugOk = containsKeyword( slugText, kw );
			add( seo, slugOk ? 'good' : 'bad', t( slugOk ? 'kw_slug_ok' : 'kw_slug_bad' ) );

			var intro = paragraphs.length ? paragraphs[ 0 ] : wordList.slice( 0, 100 ).join( ' ' );
			var introOk = containsKeyword( intro, kw );
			add( seo, introOk ? 'good' : 'bad', t( introOk ? 'kw_intro_ok' : 'kw_intro_bad' ) );

			var headOk = headings.some( function ( h ) { return containsKeyword( h.textContent, kw ); } );
			add( seo, headOk ? 'good' : 'ok', t( headOk ? 'kw_head_ok' : 'kw_head_bad' ) );

			if ( wc > 0 ) {
				var kwWords = Math.max( 1, words( kw ).length );
				var density = ( countOccurrences( text, kw ) * kwWords / wc ) * 100;
				var d = density.toFixed( 1 );
				if ( density >= 0.5 && density <= 2.5 ) {
					add( seo, 'good', t( 'density_ok', d ) );
				} else if ( density < 0.5 ) {
					add( seo, 'ok', t( 'density_low', d ) );
				} else {
					add( seo, 'bad', t( 'density_high', d ) );
				}
			}

			if ( images.length ) {
				var altOk = images.some( function ( img ) { return containsKeyword( img.getAttribute( 'alt' ) || '', kw ); } );
				add( seo, altOk ? 'good' : 'ok', t( altOk ? 'kw_alt_ok' : 'kw_alt_bad' ) );
			}
		}

		var tl = ( input.seoTitle || '' ).length;
		if ( tl >= 30 && tl <= 60 ) {
			add( seo, 'good', t( 'title_ok', tl ) );
		} else {
			add( seo, 'ok', t( tl < 30 ? 'title_short' : 'title_long', tl ) );
		}

		var dl = ( input.desc || '' ).length;
		if ( ! input.descIsCustom ) {
			add( seo, 'ok', t( 'desc_auto' ) );
		} else if ( dl >= 120 && dl <= 160 ) {
			add( seo, 'good', t( 'desc_ok', dl ) );
		} else {
			add( seo, 'ok', t( dl < 120 ? 'desc_short' : 'desc_long', dl ) );
		}

		if ( wc >= 300 ) {
			add( seo, 'good', t( 'words_ok', wc ) );
		} else if ( wc >= 150 ) {
			add( seo, 'ok', t( 'words_low', wc ) );
		} else {
			add( seo, 'bad', t( 'words_bad', wc ) );
		}

		add( seo, internal ? 'good' : 'ok', t( internal ? 'int_ok' : 'int_bad' ) );
		add( seo, external ? 'good' : 'ok', t( external ? 'ext_ok' : 'ext_bad' ) );

		if ( ! images.length ) {
			add( seo, 'ok', t( 'img_none' ) );
		} else {
			var noAlt = images.filter( function ( i ) { return ! ( i.getAttribute( 'alt' ) || '' ).trim(); } ).length;
			add( seo, noAlt ? 'bad' : 'good', noAlt ? t( 'img_noalt', noAlt ) : t( 'img_ok' ) );
		}

		/* --------------------------------------------------- Readability */
		if ( wc < 50 ) {
			add( read, 'ok', t( 'short_text' ) );
		} else {
			var sentences = text.split( /(?<=[.!?…])\s+(?=[\p{Lu}¿¡"“(\d])/u ).filter( function ( s ) { return words( s ).length > 0; } );
			var sc = Math.max( 1, sentences.length );
			var longS = sentences.filter( function ( s ) { return words( s ).length > 20; } ).length;
			var ratio = longS / sc;
			if ( ratio <= 0.25 ) {
				add( read, 'good', t( 'sent_ok', longS, sc ) );
			} else if ( ratio <= 0.35 ) {
				add( read, 'ok', t( 'sent_ok2', longS, sc ) );
			} else {
				add( read, 'bad', t( 'sent_bad', longS, sc ) );
			}

			var longP = paragraphs.filter( function ( p ) { return words( p ).length > 150; } ).length;
			add( read, longP ? 'bad' : 'good', longP ? t( 'para_bad', longP ) : t( 'para_ok' ) );

			if ( wc > 300 ) {
				var need = Math.floor( wc / 300 );
				var okHead = headings.length >= need;
				add( read, okHead ? 'good' : ( headings.length ? 'ok' : 'bad' ), okHead ? t( 'head_ok' ) : t( 'head_bad', need ) );
			}

			var syl = wordList.reduce( function ( n, w ) { return n + syllables( w, lang ); }, 0 );
			var letters = wordList.reduce( function ( n, w ) { return n + norm( w ).replace( /[^a-z]/g, '' ).length; }, 0 );
			var ease = readingEase( lang, wc, sc, syl, letters );
			ease = Math.max( 0, Math.min( 100, Math.round( ease ) ) );
			if ( ease >= 60 ) {
				add( read, 'good', t( 'ease_good', ease ) );
			} else if ( ease >= 40 ) {
				add( read, 'ok', t( 'ease_mid', ease ) );
			} else {
				add( read, 'bad', t( 'ease_bad', ease ) );
			}
		}

		var all = seo.concat( read );
		var light = all.some( function ( c ) { return c.status === 'bad'; } ) ? 'bad'
			: ( all.some( function ( c ) { return c.status === 'ok'; } ) ? 'ok' : 'good' );

		return { seo: seo, read: read, light: light, words: wc };
	}

	root.TSEOAnalyzer = { analyze: analyze, containsKeyword: containsKeyword };
}( window ) );
