/**
 * Settings page: add / remove languages, keep the main language active.
 */
( function () {
	'use strict';

	var list     = document.getElementById( 'f2000tr-langs' );
	var template = document.getElementById( 'f2000tr-lang-template' );
	var picker   = document.getElementById( 'f2000tr-add-lang-select' );
	var addBtn   = document.getElementById( 'f2000tr-add-lang' );
	var i18n     = window.f2000trAdmin || {};

	if ( ! list || ! template || ! picker || ! addBtn ) {
		return;
	}

	function pickerOption( code ) {
		return picker.querySelector( 'option[value="' + code + '"]' );
	}

	/** Mark the row with a checked radio as main; its "На сайті" box stays on. */
	function syncMain() {
		list.querySelectorAll( '.f2000tr-lang' ).forEach( function ( row ) {
			var isMain = row.querySelector( '.f2000tr-lang__main input' ).checked;
			var active = row.querySelector( '.f2000tr-lang__active input[type="checkbox"]' );

			row.classList.toggle( 'is-main', isMain );
			if ( isMain ) {
				active.checked = true;
			}
			active.disabled = isMain;
		} );
	}

	addBtn.addEventListener( 'click', function () {
		var option = picker.options[ picker.selectedIndex ];
		var code   = picker.value;

		if ( ! code || list.querySelector( '[data-code="' + code + '"]' ) ) {
			return;
		}

		var html = template.innerHTML.split( '__code__' ).join( code );
		var wrap = document.createElement( 'ul' );
		wrap.innerHTML = html;

		var row = wrap.firstElementChild;
		row.querySelector( '.f2000tr-lang__name' ).value = option.getAttribute( 'data-label' );
		row.querySelector( 'input[name$="[wp_locale]"]' ).value = option.getAttribute( 'data-locale' );
		list.appendChild( row );

		option.disabled = true;
		picker.value = '';
		syncMain();
		row.querySelector( '.f2000tr-lang__name' ).focus();
	} );

	list.addEventListener( 'change', function ( event ) {
		if ( event.target.matches( '.f2000tr-lang__main input' ) ) {
			syncMain();
		}
	} );

	list.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.f2000tr-lang__remove' );
		if ( ! button ) {
			return;
		}

		var row  = button.closest( '.f2000tr-lang' );
		var name = row.querySelector( '.f2000tr-lang__name' ).value || row.getAttribute( 'data-code' );

		if ( row.classList.contains( 'is-main' ) ) {
			return;
		}
		if ( i18n.confirmRemove && ! window.confirm( i18n.confirmRemove.replace( '%s', name ) ) ) {
			return;
		}

		var option = pickerOption( row.getAttribute( 'data-code' ) );
		if ( option ) {
			option.disabled = false;
		}
		row.remove();
	} );

	// Disabled checkboxes are not submitted; re-enable right before saving.
	list.closest( 'form' ).addEventListener( 'submit', function () {
		list.querySelectorAll( '.f2000tr-lang__active input[type="checkbox"]' ).forEach( function ( box ) {
			box.disabled = false;
		} );
	} );

	syncMain();
}() );
