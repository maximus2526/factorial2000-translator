/**
 * Language tabs above the editor (classic and block editor).
 * A tab reloads the screen in that editing language.
 */
( function () {
	'use strict';

	var data = window.f2000trTabs;

	if ( ! data || ! data.tabs || data.tabs.length < 2 ) {
		return;
	}

	// Block editor: every REST call (load, save, autosave) carries the language of
	// this screen, so another tab switching languages can't redirect our saves.
	if ( window.wp && window.wp.apiFetch && data.current ) {
		window.wp.apiFetch.use( function ( options, next ) {
			var target = options.path || options.url || '';
			if ( /(^|\/)wp\/v2\//.test( target ) && target.indexOf( data.param + '=' ) === -1 ) {
				var joined = target + ( target.indexOf( '?' ) === -1 ? '?' : '&' ) + data.param + '=' + encodeURIComponent( data.current );
				if ( options.path ) {
					options.path = joined;
				} else {
					options.url = joined;
				}
			}
			return next( options );
		} );
	}

	var formDirty = false;
	document.addEventListener( 'input', function ( event ) {
		if ( event.target.closest && event.target.closest( '#post, .edit-post-meta-boxes-area, .metabox-location-normal, .metabox-location-side' ) ) {
			formDirty = true;
		}
	} );

	function hasUnsavedChanges() {
		var editor = window.wp && window.wp.data && window.wp.data.select( 'core/editor' );
		if ( editor && editor.isEditedPostDirty && editor.isEditedPostDirty() ) {
			return true;
		}
		return formDirty;
	}

	function build() {
		var bar = document.createElement( 'nav' );
		bar.className = 'f2000tr-editor-tabs';
		bar.setAttribute( 'aria-label', data.label );

		data.tabs.forEach( function ( tab ) {
			var link = document.createElement( 'a' );
			link.className = 'f2000tr-editor-tabs__tab' + ( tab.active ? ' is-active' : '' );
			link.href = tab.url;
			link.textContent = tab.name;
			if ( tab.active ) {
				link.setAttribute( 'aria-current', 'page' );
			} else {
				link.addEventListener( 'click', function ( event ) {
					if ( hasUnsavedChanges() && ! window.confirm( data.unsaved ) ) {
						event.preventDefault();
						return;
					}
					// Leave other plugins' beforeunload handlers alone: assigning
					// window.onbeforeunload would remove theirs and can't remove
					// addEventListener-based ones anyway.
					formDirty = false;
				} );
			}
			bar.appendChild( link );
		} );

		return bar;
	}

	/** Place the bar before the title (classic) or before the canvas (block editor). */
	function place() {
		if ( document.querySelector( '.f2000tr-editor-tabs' ) ) {
			return true;
		}

		var anchor = document.getElementById( 'titlediv' ) ||
			document.getElementById( 'post-body-content' ) ||
			document.querySelector( '.editor-visual-editor, .edit-post-visual-editor' );

		if ( ! anchor || ! anchor.parentNode ) {
			return false;
		}

		anchor.parentNode.insertBefore( build(), anchor.id === 'post-body-content' ? anchor.firstChild : anchor );
		return true;
	}

	if ( place() && document.getElementById( 'post' ) ) {
		return; // Classic editor: static markup, nothing re-renders the bar away.
	}

	// The block editor renders late and may re-render its canvas; re-add the bar
	// when it disappears. Checks are batched to one per animation frame.
	var queued = false;
	new MutationObserver( function () {
		if ( queued ) {
			return;
		}
		queued = true;
		window.requestAnimationFrame( function () {
			queued = false;
			place();
		} );
	} ).observe( document.body, { childList: true, subtree: true } );
}() );
