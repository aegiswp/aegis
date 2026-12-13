( function () {
	'use strict';

	// Same provider hosts as Embed::get_player_url(); post markup can add facade buttons too.
	const PLAYER_HOSTS = [
		'www.youtube.com',
		'youtube.com',
		'www.youtube-nocookie.com',
		'youtube-nocookie.com',
		'player.vimeo.com',
	];

	// The address comes from the page's markup, so it is rebuilt on a listed host.
	function getPlayerUrl( src ) {
		try {
			const url = new URL( src, window.location.href );
			const host = PLAYER_HOSTS.find( ( name ) => name === url.hostname );

			if ( url.protocol !== 'https:' || ! host ) {
				return '';
			}

			return 'https://' + host + url.pathname + url.search + url.hash;
		} catch ( e ) {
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
