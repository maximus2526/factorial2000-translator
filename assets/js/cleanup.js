/**
 * "Прибрати переклади": dry run, batched cleanup and undo over admin-ajax.
 * The server keeps every changed value in a backup file; the browser only
 * drives the batches and shows progress.
 */
( function () {
	'use strict';

	var cfg = window.f2000trCleanup;

	if ( ! cfg || ! cfg.stages || ! cfg.stages.length ) {
		return;
	}

	var statusEl = document.getElementById( 'f2000tr-cleanup-status' );
	var buttons  = [
		document.getElementById( 'f2000tr-cleanup-dry' ),
		document.getElementById( 'f2000tr-cleanup-run' ),
		document.getElementById( 'f2000tr-cleanup-terms' ),
		document.getElementById( 'f2000tr-cleanup-menus' ),
		document.getElementById( 'f2000tr-cleanup-undo' )
	].filter( Boolean );
	var busy = false;

	function setBusy( on ) {
		busy = on;
		buttons.forEach( function ( button ) {
			button.disabled = on;
		} );
	}

	function status( text ) {
		if ( statusEl ) {
			statusEl.textContent = text;
		}
	}

	/** Fill %1$s, %2$s … placeholders of a localized string. */
	function fill( template, values ) {
		var text = String( template );
		values.forEach( function ( value, index ) {
			text = text.split( '%' + ( index + 1 ) + '$s' ).join( value );
		} );
		return text;
	}

	function dispatch( data ) {
		data.action = cfg.action;
		data.nonce = cfg.nonce;

		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: new URLSearchParams( data )
		} )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( ( json && json.data && json.data.message ) || cfg.i18n.error );
				}
				return json.data;
			} );
	}

	function fail( error ) {
		setBusy( false );
		status( cfg.i18n.failed + ' ' + ( error && error.message ? error.message : '' ) );
	}

	/**
	 * Walk every stage batch by batch.
	 *
	 * @param {Object}   params   Extra request fields (mode/run).
	 * @param {Function} onBatch  Receives each reply.
	 * @param {Function} onDone   Called after the last stage.
	 * @param {Function} label    Stage label formatter.
	 * @param {string}   scope    all | terms | menus (stages to walk).
	 */
	function walk( params, onBatch, onDone, label, scope ) {
		var stages = ( ( cfg.scopes && cfg.scopes[ scope || 'all' ] ) || cfg.stages ).slice();
		var index = 0;
		var cursor = 0;

		function next() {
			if ( index >= stages.length ) {
				onDone();
				return;
			}
			var stage = stages[ index ];
			status( label( stage.label ) );

			var data = Object.assign( { stage: stage.key, cursor: cursor }, params );
			dispatch( data )
				.then( function ( reply ) {
					onBatch( reply );
					if ( reply.done ) {
						index += 1;
						cursor = 0;
					} else {
						cursor = reply.cursor;
					}
					next();
				} )
				.catch( fail );
		}

		next();
	}

	/* ---- Dry run: count what would change. ---- */

	function dryRun() {
		if ( busy ) {
			return;
		}
		setBusy( true );

		var changed = 0;
		var fallback = 0;

		walk(
			{ mode: 'dry', step: 'batch' },
			function ( reply ) {
				changed += reply.changed;
				fallback += reply.fallback;
			},
			function () {
				setBusy( false );
				status( fill( cfg.i18n.dryDone, [ changed, fallback ] ) );
			},
			function ( stageLabel ) {
				return fill( cfg.i18n.checking, [ stageLabel ] );
			}
		);
	}

	/* ---- Run: write backup, change values, finish. ---- */

	function runCleanup( scope ) {
		scope = 'terms' === scope || 'menus' === scope ? scope : 'all';
		var confirmText = { all: cfg.i18n.confirmRun, terms: cfg.i18n.confirmTerms, menus: cfg.i18n.confirmMenus }[ scope ];
		if ( busy || ! window.confirm( confirmText ) ) {
			return;
		}
		setBusy( true );
		status( cfg.i18n.working );

		dispatch( { mode: 'run', step: 'start' } )
			.then( function ( start ) {
				walk(
					{ mode: 'run', step: 'batch', run: start.run },
					function () {},
					function () {
						dispatch( { mode: 'run', step: 'finish', run: start.run, scope: scope } )
							.then( function ( done ) {
								window.location.href = cfg.returnUrl + '&f2000tr_cleaned=' + encodeURIComponent( done.changed );
							} )
							.catch( fail );
					},
					function ( stageLabel ) {
						return fill( cfg.i18n.removing, [ stageLabel ] );
					},
					scope
				);
			} )
			.catch( fail );
	}

	/* ---- Undo: restore from the backup file. ---- */

	function undo() {
		if ( busy || ! window.confirm( cfg.i18n.confirmUndo ) ) {
			return;
		}
		setBusy( true );
		status( cfg.i18n.working );

		dispatch( { mode: 'restore', step: 'start' } )
			.then( function ( start ) {
				var cursor = 0;
				var restored = 0;

				function next() {
					dispatch( { mode: 'restore', step: 'batch', cursor: cursor } )
						.then( function ( reply ) {
							cursor = reply.cursor;
							restored += reply.restored;
							if ( ! reply.done ) {
								status( fill( cfg.i18n.restoring, [ restored ] ) );
								next();
								return;
							}
							dispatch( { mode: 'restore', step: 'finish' } )
								.then( function () {
									window.location.href = cfg.returnUrl + '&f2000tr_restored=1';
								} )
								.catch( fail );
						} )
						.catch( fail );
				}

				status( fill( cfg.i18n.restoring, [ start.total ] ) );
				next();
			} )
			.catch( fail );
	}

	var dryButton  = document.getElementById( 'f2000tr-cleanup-dry' );
	var runButton  = document.getElementById( 'f2000tr-cleanup-run' );
	var undoButton = document.getElementById( 'f2000tr-cleanup-undo' );

	if ( dryButton ) {
		dryButton.addEventListener( 'click', dryRun );
	}
	if ( runButton ) {
		runButton.addEventListener( 'click', function () {
			runCleanup( 'all' );
		} );
	}
	[ 'terms', 'menus' ].forEach( function ( scope ) {
		var button = document.getElementById( 'f2000tr-cleanup-' + scope );
		if ( button ) {
			button.addEventListener( 'click', function () {
				runCleanup( scope );
			} );
		}
	} );
	if ( undoButton ) {
		undoButton.addEventListener( 'click', undo );
	}
}() );
