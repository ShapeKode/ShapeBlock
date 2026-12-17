/**
 * Front-end script for the ShapeBlock "Menu" block.
 *
 * Handles the responsive (mobile) menu: the hamburger toggle slides the menu in as an
 * off-canvas drawer (with an overlay backdrop + close button), and below the breakpoint
 * parent items expand their dropdown as an accordion.
 */
( function () {
	'use strict';

	function isMobile( nav ) {
		// "Always" overlay behaves like mobile on every screen size.
		if ( nav.classList.contains( 'shapeblock-menu-overlay-always' ) ) {
			return true;
		}
		var bp = parseInt( nav.getAttribute( 'data-breakpoint' ), 10 ) || 782;
		return window.matchMedia && window.matchMedia( '(max-width:' + bp + 'px)' ).matches;
	}

	function initMenu( nav ) {
		if ( ! nav || nav.shapeblockMenuInit ) {
			return;
		}
		nav.shapeblockMenuInit = true;

		var toggle    = nav.querySelector( '.shapeblock-menu-toggle' );
		var overlay   = nav.querySelector( '.shapeblock-menu-overlay' );
		var closeEl   = nav.querySelector( '.shapeblock-menu-close' );
		var clickMode = nav.classList.contains( 'shapeblock-menu-click' );

		function setOpen( open ) {
			nav.classList.toggle( 'is-open', open );
			if ( toggle ) {
				toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			}
			// Lock body scroll while the off-canvas drawer is open on mobile.
			if ( open && isMobile( nav ) ) {
				document.body.style.overflow = 'hidden';
			} else {
				document.body.style.overflow = '';
			}
		}

		function closeMenu() {
			setOpen( false );
		}

		if ( toggle ) {
			toggle.addEventListener( 'click', function () {
				setOpen( ! nav.classList.contains( 'is-open' ) );
			} );
		}
		if ( overlay ) {
			overlay.addEventListener( 'click', closeMenu );
		}
		if ( closeEl ) {
			closeEl.addEventListener( 'click', closeMenu );
		}
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && nav.classList.contains( 'is-open' ) ) {
				closeMenu();
			}
		} );

		// Parent items: on mobile, tapping the item (or its arrow) expands the sub-menu instead
		// of following the link. On desktop the link works normally (CSS shows the dropdown on hover).
		var parents = nav.querySelectorAll( '.menu-item-has-children' );
		Array.prototype.forEach.call( parents, function ( li ) {
			var link  = li.querySelector( ':scope > a' );
			// The arrow now lives inside the link ( li > a > .shapeblock-menu-sub-toggle ).
			var arrow = li.querySelector( ':scope > a > .shapeblock-menu-sub-toggle' );
			var href  = link ? ( link.getAttribute( 'href' ) || '' ) : '';
			var hasRealLink = href && '#' !== href && '' !== href.replace( /\s/g, '' );

			function toggleSub( e ) {
				e.preventDefault();
				e.stopPropagation();
				// Close sibling open sub-menus for a clean accordion.
				var siblings = li.parentNode ? li.parentNode.children : [];
				Array.prototype.forEach.call( siblings, function ( s ) {
					if ( s !== li && s.classList && s.classList.contains( 'is-sub-open' ) ) {
						s.classList.remove( 'is-sub-open' );
					}
				} );
				li.classList.toggle( 'is-sub-open' );
			}

			// The arrow always toggles the sub-menu ( in the drawer or in click mode ).
			if ( arrow ) {
				arrow.addEventListener( 'click', function ( e ) {
					if ( ! isMobile( nav ) && ! clickMode ) { return; }
					toggleSub( e );
				} );
			}

			// The link: a real URL follows the link; a "#" / empty link opens the sub-menu instead.
			if ( link ) {
				link.addEventListener( 'click', function ( e ) {
					if ( ! isMobile( nav ) && ! clickMode ) { return; }
					if ( ! hasRealLink ) { toggleSub( e ); }
				} );
			}
		} );

		// Click mode ( desktop ): close open sub-menus when clicking outside the menu.
		if ( clickMode ) {
			document.addEventListener( 'click', function ( e ) {
				if ( isMobile( nav ) || nav.contains( e.target ) ) {
					return;
				}
				Array.prototype.forEach.call( nav.querySelectorAll( '.is-sub-open' ), function ( s ) {
					s.classList.remove( 'is-sub-open' );
				} );
			} );
		}

		// Reset mobile state when resizing back to desktop. During the resize we suppress the
		// drawer transition so it doesn't visibly slide across the screen at the breakpoint.
		// A dropdown that would run past the right edge of the screen opens to the left of its
		// item instead (and its side flyouts to the left too), so a closed dropdown near the
		// edge never makes the page wider than the screen. On a right-to-left page it is all
		// mirrored: dropdowns open leftwards, so the left edge is the one checked.
		// Parents come before their children in the list, so a flyout is measured after its
		// own dropdown has moved.
		function fitDropdowns() {
			var subs = nav.querySelectorAll( '.shapeblock-menu-list .sub-menu' );
			Array.prototype.forEach.call( subs, function ( sub ) {
				sub.classList.remove( 'shapeblock-sub-flip' );
			} );
			// Only a menu that really turns into the mobile drawer skips this; one without a
			// mobile menu stays a row of dropdowns on small screens and needs it most.
			var drawer = isMobile( nav ) && nav.classList.contains( 'shapeblock-menu-has-mobile' );
			if ( drawer || nav.classList.contains( 'shapeblock-menu--vertical' ) ) {
				return;
			}
			var edge = document.documentElement.clientWidth;
			var rtl  = 'rtl' === window.getComputedStyle( nav ).direction;
			Array.prototype.forEach.call( subs, function ( sub ) {
				var box = sub.getBoundingClientRect();
				if ( rtl ? box.left < 0 : box.right > edge ) {
					sub.classList.add( 'shapeblock-sub-flip' );
				}
			} );
		}
		fitDropdowns();

		var resizeTimer = null;
		window.addEventListener( 'resize', function () {
			nav.classList.add( 'shapeblock-menu-no-anim' );
			if ( resizeTimer ) {
				window.clearTimeout( resizeTimer );
			}
			resizeTimer = window.setTimeout( function () {
				nav.classList.remove( 'shapeblock-menu-no-anim' );
				fitDropdowns();
			}, 200 );

			if ( ! isMobile( nav ) ) {
				setOpen( false );
				Array.prototype.forEach.call( nav.querySelectorAll( '.is-sub-open' ), function ( s ) {
					s.classList.remove( 'is-sub-open' );
				} );
			}
		} );
	}

	function initAll() {
		Array.prototype.forEach.call( document.querySelectorAll( '.shapeblock-menu' ), initMenu );
	}

	if ( 'loading' !== document.readyState ) {
		initAll();
	} else {
		document.addEventListener( 'DOMContentLoaded', initAll );
	}
} )();
