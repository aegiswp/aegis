( function () {
	'use strict';

	/*
	 * Post markup can add facade buttons too, so the address is rebuilt after a
	 * written-out host. Keep these in step with Embed::get_player_url().
	 */
	function getPlayerUrl( src ) {
		let url;

		try {
			url = new URL( src, window.location.href );
		} catch ( e ) {
			return '';
		}

		if ( url.protocol !== 'https:' ) {
			return '';
		}

		const path = url.pathname.slice( 1 ) + url.search + url.hash;

		switch ( url.hostname ) {
			case 'www.youtube.com':
				return 'https://www.youtube.com/' + path;
			case 'youtube.com':
				return 'https://youtube.com/' + path;
			case 'www.youtube-nocookie.com':
				return 'https://www.youtube-nocookie.com/' + path;
			case 'youtube-nocookie.com':
				return 'https://youtube-nocookie.com/' + path;
			case 'player.vimeo.com':
				return 'https://player.vimeo.com/' + path;
			default:
				return '';
		}
	}

	function activateEmbed( button ) {
		const wrapper = button.closest( '.aegis-embed__wrapper' );

		if ( ! wrapper ) {
			return;
		}

		const src = getPlayerUrl( button.getAttribute( 'data-embed-src' ) || '' );

		if ( ! src ) {
			return;
		}

		const facade = wrapper.querySelector( '.aegis-embed__facade' );
		const player = wrapper.querySelector( '.aegis-embed__player' );

		if ( ! player ) {
			return;
		}

		const iframe = document.createElement( 'iframe' );
		iframe.src = src;
		iframe.title = button.getAttribute( 'aria-label' ) || 'Embedded content';
		iframe.loading = 'lazy';
		iframe.allowFullscreen = true;
		iframe.setAttribute(
			'allow',
			'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share'
		);
		iframe.setAttribute( 'referrerpolicy', 'strict-origin-when-cross-origin' );

		player.appendChild( iframe );
		player.hidden = false;

		if ( facade ) {
			facade.remove();
		}

		iframe.focus();
	}

	function initEmbeds() {
		document.querySelectorAll( '.aegis-embed__activate' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				activateEmbed( button );
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initEmbeds );
	} else {
		initEmbeds();
	}
} )();
