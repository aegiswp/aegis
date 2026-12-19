/**
 * Lets Escape close a submenu that is shown by pointer hover or keyboard focus.
 *
 * WordPress only closes submenus that were opened by a click, and WCAG 1.4.13
 * requires content shown on hover or focus to be dismissible.
 *
 * @package Aegis
 * @since   1.2.0
 */
( () => {
	const ITEM = '.wp-block-navigation-item.has-child';
	const SUBMENU = ':scope > .wp-block-navigation__submenu-container';

	const dismiss = ( item, submenu ) => {
		if ( submenu.contains( document.activeElement ) ) {
			item.querySelector( ':scope > a, :scope > button' )?.focus();
		}

		// Inline, because it has to beat Core's :hover and :focus-within rules.
		submenu.style.visibility = 'hidden';
		submenu.style.opacity = '0';

		const controller = new AbortController();
		const restore = () => {
			submenu.style.visibility = '';
			submenu.style.opacity = '';
			controller.abort();
		};
		const options = { signal: controller.signal };

		item.addEventListener( 'mouseleave', restore, options );
		item.addEventListener( 'click', restore, options );
		item.addEventListener(
			'focusout',
			( event ) => {
				if ( ! item.contains( event.relatedTarget ) ) {
					restore();
				}
			},
			options
		);
	};

	document.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' !== event.key ) {
			return;
		}

		document.querySelectorAll( ITEM ).forEach( ( item ) => {
			// The open overlay menu handles Escape itself.
			if ( item.closest( '.is-menu-open' ) || ! item.matches( ':hover, :focus-within' ) ) {
				return;
			}

			const submenu = item.querySelector( SUBMENU );

			if ( submenu && 'visible' === getComputedStyle( submenu ).visibility ) {
				dismiss( item, submenu );
			}
		} );
	} );
} )();
