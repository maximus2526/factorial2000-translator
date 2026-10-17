/**
 * Factorial2000 Translator — flags popup: click, Escape, outside click.
 *
 * The list works without this script (CSS hover/focus); here it only adds a
 * click toggle for touch screens and keeps the list inside the viewport.
 */
( function () {
	'use strict';

	var SELECTOR = '[data-f2000tr-popup]';

	function close( box, focusButton ) {
		var button = box.querySelector( '.f2000tr-popup-toggle' );
		box.classList.remove( 'is-open' );
		if ( button ) {
			button.setAttribute( 'aria-expanded', 'false' );
			if ( focusButton ) {
				button.focus();
			}
		}
	}

	function keepInViewport( box ) {
		var list = box.querySelector( '.f2000tr-popup-list' );
		if ( ! list ) {
			return;
		}
		var edge = document.documentElement.clientWidth;
		var gap = 8;
		var rect;

		box.classList.remove( 'is-align-end' );
		list.style.transform = '';
		rect = list.getBoundingClientRect();
		if ( rect.right > edge - gap ) {
			box.classList.add( 'is-align-end' );
			rect = list.getBoundingClientRect();
		}
		// A switcher at the very edge of a header column can still stick out.
		if ( rect.right > edge - gap ) {
			list.style.transform = 'translateX(' + Math.round( edge - gap - rect.right ) + 'px)';
		} else if ( rect.left < gap ) {
			list.style.transform = 'translateX(' + Math.round( gap - rect.left ) + 'px)';
		}
	}

	function open( box ) {
		var button = box.querySelector( '.f2000tr-popup-toggle' );
		document.querySelectorAll( SELECTOR + '.is-open' ).forEach( function ( other ) {
			if ( other !== box ) {
				close( other, false );
			}
		} );
		box.classList.add( 'is-open' );
		if ( button ) {
			button.setAttribute( 'aria-expanded', 'true' );
		}
		keepInViewport( box );
	}

	function init( box ) {
		var button = box.querySelector( '.f2000tr-popup-toggle' );
		if ( ! button || box.hasAttribute( 'data-enhanced' ) ) {
			return;
		}
		box.setAttribute( 'data-enhanced', '' );

		button.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			if ( box.classList.contains( 'is-open' ) ) {
				close( box, false );
			} else {
				open( box );
			}
		} );

		box.addEventListener( 'mouseenter', function () {
			keepInViewport( box );
		} );

		box.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && box.classList.contains( 'is-open' ) ) {
				event.stopPropagation();
				close( box, true );
			}
		} );

		box.addEventListener( 'focusout', function ( event ) {
			if ( event.relatedTarget && ! box.contains( event.relatedTarget ) ) {
				close( box, false );
			}
		} );
	}

	function boot() {
		document.querySelectorAll( SELECTOR ).forEach( init );
	}

	document.addEventListener( 'click', function ( event ) {
		document.querySelectorAll( SELECTOR + '.is-open' ).forEach( function ( box ) {
			if ( ! box.contains( event.target ) ) {
				close( box, false );
			}
		} );
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}

	// Header builders and page builders can inject markup later.
	if ( window.MutationObserver ) {
		var queued = false;
		new MutationObserver( function () {
			if ( queued ) {
				return;
			}
			queued = true;
			window.requestAnimationFrame( function () {
				queued = false;
				boot();
			} );
		} ).observe( document.body || document.documentElement, { childList: true, subtree: true } );
	}
}() );
