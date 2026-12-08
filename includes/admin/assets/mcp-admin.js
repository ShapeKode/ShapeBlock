/**
 * Tabs and copy buttons of the ShapeBlock > MCP Server screen.
 *
 * Progressive: without this file every guide is shown, one under another, and
 * every value is in a read-only field the person can select and copy. Copy
 * buttons stay hidden unless the browser has `navigator.clipboard`, so a
 * button that cannot work is never shown.
 *
 * @package ShapeBlock
 */
( function () {
	'use strict';

	var labels = window.shapeblockMcp || { copy: 'Copy', copied: 'Copied' };

	if ( ! document.querySelectorAll ) {
		return;
	}

	function remembered( key ) {
		try {
			return window.localStorage.getItem( key ) || '';
		} catch ( e ) {
			return '';
		}
	}

	function remember( key, value ) {
		try {
			window.localStorage.setItem( key, value );
		} catch ( e ) {}
	}

	/*
	 * A tab list: [data-sb-tabs] holds role="tab" buttons, each naming its
	 * panel in aria-controls. The attribute's value is the storage key that
	 * keeps the last choice across visits.
	 */
	function initTabs( nav ) {
		var tabs = Array.prototype.slice.call( nav.querySelectorAll( '[role="tab"]' ) );
		var key  = nav.getAttribute( 'data-sb-tabs' );

		if ( ! tabs.length ) {
			return;
		}

		function select( tab, focus ) {
			tabs.forEach( function ( other ) {
				var panel    = document.getElementById( other.getAttribute( 'aria-controls' ) );
				var selected = other === tab;

				other.setAttribute( 'aria-selected', selected ? 'true' : 'false' );
				other.tabIndex = selected ? 0 : -1;

				if ( panel ) {
					panel.hidden = ! selected;
				}
			} );

			if ( focus ) {
				tab.focus();
			}

			remember( key, tab.id );
		}

		tabs.forEach( function ( tab, index ) {
			var panel = document.getElementById( tab.getAttribute( 'aria-controls' ) );

			if ( panel ) {
				panel.setAttribute( 'role', 'tabpanel' );
				panel.setAttribute( 'aria-labelledby', tab.id );
			}

			tab.addEventListener( 'click', function () {
				select( tab, false );
			} );

			tab.addEventListener( 'keydown', function ( event ) {
				var next = null;

				if ( 'ArrowDown' === event.key || 'ArrowRight' === event.key ) {
					next = tabs[ ( index + 1 ) % tabs.length ];
				} else if ( 'ArrowUp' === event.key || 'ArrowLeft' === event.key ) {
					next = tabs[ ( index - 1 + tabs.length ) % tabs.length ];
				} else if ( 'Home' === event.key ) {
					next = tabs[ 0 ];
				} else if ( 'End' === event.key ) {
					next = tabs[ tabs.length - 1 ];
				}

				if ( next ) {
					event.preventDefault();
					select( next, true );
				}
			} );
		} );

		var stored = document.getElementById( remembered( key ) );

		nav.hidden = false;
		nav.parentNode.closest( '.shapeblock-mcp-clients, .shapeblock-mcp' ).classList.add( 'is-tabbed' );
		select( -1 !== tabs.indexOf( stored ) ? stored : tabs[ 0 ], false );
	}

	Array.prototype.forEach.call( document.querySelectorAll( '.shapeblock-mcp [data-sb-tabs]' ), initTabs );

	/*
	 * The on / off switch: saves through admin-ajax.php and updates the card in
	 * place. Without fetch the form posts to admin-post.php and the page reloads.
	 */
	( function () {
		var form = document.querySelector( '.shapeblock-mcp-status' );

		if ( ! form || ! window.fetch || ! window.FormData || ! labels.ajaxUrl ) {
			return;
		}

		var toggle = form.querySelector( '.shapeblock-mcp-switch' );
		var field  = form.querySelector( 'input[name="enabled"]' );
		var badge  = form.querySelector( '.shapeblock-mcp-badge' );
		var text   = form.querySelector( '.shapeblock-mcp-status-text' );
		var busy   = false;

		function show( enabled ) {
			toggle.setAttribute( 'aria-checked', enabled ? 'true' : 'false' );
			field.value = enabled ? '0' : '1';
			badge.className = 'shapeblock-mcp-badge ' + ( enabled ? 'is-on' : 'is-off' );
			badge.textContent = enabled ? labels.on : labels.off;
			text.textContent = enabled ? labels.onText : labels.offText;
		}

		form.addEventListener( 'submit', function ( event ) {
			var was  = 'true' === toggle.getAttribute( 'aria-checked' );
			var data = new FormData( form );

			event.preventDefault();

			if ( busy ) {
				return;
			}

			busy = true;
			form.setAttribute( 'aria-busy', 'true' );
			show( ! was );

			window.fetch( labels.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( result ) {
					if ( ! result || ! result.success ) {
						throw new Error( 'failed' );
					}

					show( !! result.data.enabled );

					// An "on" / "off" notice from an earlier page load no longer holds.
					Array.prototype.forEach.call( document.querySelectorAll( '.shapeblock-mcp-state-notice' ), function ( notice ) {
						notice.parentNode.removeChild( notice );
					} );
				} )
				.catch( function () {
					show( was );
					text.textContent = labels.failed;
				} )
				.then( function () {
					busy = false;
					form.removeAttribute( 'aria-busy' );
				} );
		} );
	}() );

	if ( ! navigator.clipboard || 'function' !== typeof navigator.clipboard.writeText ) {
		return;
	}

	Array.prototype.forEach.call( document.querySelectorAll( '.shapeblock-mcp-copy-button' ), function ( button ) {
		var field = document.getElementById( button.getAttribute( 'data-copy-target' ) );
		var label = button.querySelector( '.shapeblock-mcp-copy-label' ) || button;

		if ( ! field ) {
			return;
		}

		button.hidden = false;

		field.addEventListener( 'focus', function () {
			field.select();
		} );

		button.addEventListener( 'click', function () {
			navigator.clipboard.writeText( field.value ).then( function () {
				label.textContent = labels.copied;

				window.setTimeout( function () {
					label.textContent = labels.copy;
				}, 2000 );
			}, function () {
				field.focus();
				field.select();
			} );
		} );
	} );
}() );
