( function () {
	'use strict';

	if ( typeof window.bulkAltTextEditorAdmin === 'undefined' || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}

	var config = window.bulkAltTextEditorAdmin;

	function setStatus( field, message, state ) {
		var status = field.querySelector( '.bulk-alt-text-editor-status' );

		if ( ! status ) {
			return;
		}

		status.textContent = message;
		status.classList.remove( 'bulk-alt-text-editor-status-success', 'bulk-alt-text-editor-status-error' );

		if ( state ) {
			status.classList.add( 'bulk-alt-text-editor-status-' + state );
		}
	}

	function updateCounter( previousValue, savedValue ) {
		var counter = document.querySelector( '.bulk-alt-text-editor-counter' );
		var previousHasAlt = '' !== previousValue.trim();
		var savedHasAlt = '' !== savedValue.trim();

		if ( ! counter || previousHasAlt === savedHasAlt ) {
			return;
		}

		var withoutAlt = parseInt( counter.getAttribute( 'data-without-alt' ), 10 );
		var total = parseInt( counter.getAttribute( 'data-total' ), 10 );

		withoutAlt += savedHasAlt ? -1 : 1;
		withoutAlt = Math.max( 0, withoutAlt );
		counter.setAttribute( 'data-without-alt', withoutAlt );
		counter.textContent = config.strings.counter
			.replace( '%1$d', withoutAlt )
			.replace( '%2$d', total );
	}

	function saveAltText( field ) {
		var attachmentId = parseInt( field.getAttribute( 'data-attachment-id' ), 10 );
		var input = field.querySelector( '.bulk-alt-text-editor-input' );
		var button = field.querySelector( '.bulk-alt-text-editor-save' );

		if ( ! attachmentId || ! input || ! button ) {
			return;
		}

		button.disabled = true;
		input.disabled = true;
		setStatus( field, config.strings.saving, '' );

		window.wp.apiFetch( {
			path: config.routeBase + attachmentId + '/alt-text',
			method: 'POST',
			headers: {
				'X-WP-Nonce': config.nonce,
				'X-Bulk-Alt-Text-Editor-Nonce': config.actionNonce
			},
			data: {
				alt_text: input.value
			}
		} ).then( function ( response ) {
			var previousValue = input.getAttribute( 'data-saved-value' ) || '';

			input.value = response.alt_text;
			input.setAttribute( 'data-saved-value', response.alt_text );
			updateCounter( previousValue, response.alt_text );
			setStatus( field, response.message || config.strings.saved, 'success' );
			document.dispatchEvent( new CustomEvent( 'bulkAltTextEditor:saved', {
				detail: { attachmentId: attachmentId, altText: response.alt_text }
			} ) );
		} ).catch( function ( error ) {
			var message = error && error.message ? error.message : config.strings.error;
			setStatus( field, message, 'error' );
		} ).finally( function () {
			button.disabled = false;
			input.disabled = false;
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.bulk-alt-text-editor-save' );

		if ( ! button ) {
			return;
		}

		var field = button.closest( '.bulk-alt-text-editor-field' );

		if ( field ) {
			saveAltText( field );
		}
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Enter' !== event.key || ! event.target.classList.contains( 'bulk-alt-text-editor-input' ) ) {
			return;
		}

		event.preventDefault();
		saveAltText( event.target.closest( '.bulk-alt-text-editor-field' ) );
	} );
}() );
