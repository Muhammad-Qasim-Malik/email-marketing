/* Metaviz Outreach admin helpers. */
( function ( $ ) {
	'use strict';
	$( function () {
		// Templates page: click a variable chip to insert its token into the
		// last subject/body field the user focused, at the caret position.
		var $last = null;
		$( document ).on( 'focus', '.mvo-mergeable', function () {
			$last = $( this );
		} );

		$( document ).on( 'click', '.mvo-var', function () {
			var token = $( this ).data( 'var' );
			if ( ! token ) {
				return;
			}
			// Default to the body field if nothing has been focused yet.
			var $field = ( $last && $last.length ) ? $last : $( '#body' );
			if ( ! $field.length ) {
				return;
			}
			var el    = $field[0];
			var start = el.selectionStart;
			var end   = el.selectionEnd;
			var val   = $field.val();

			if ( typeof start === 'number' && typeof end === 'number' ) {
				$field.val( val.slice( 0, start ) + token + val.slice( end ) );
				var pos = start + token.length;
				el.focus();
				el.setSelectionRange( pos, pos );
			} else {
				$field.val( val + token ).focus();
			}
			$last = $field;
		} );

		// Contacts list: "select all" toggles every row checkbox; keep the
		// header box in sync when individual rows change.
		$( document ).on( 'change', '.mvo-check-all', function () {
			$( '.mvo-row-check' ).prop( 'checked', this.checked );
		} );
		$( document ).on( 'change', '.mvo-row-check', function () {
			var $all = $( '.mvo-row-check' );
			$( '.mvo-check-all' ).prop( 'checked', $all.length === $all.filter( ':checked' ).length );
		} );

		// Contact form: add / remove custom-field rows.
		$( document ).on( 'click', '.mvo-cf-add', function () {
			var $rows = $( this ).closest( '.mvo-cf' ).find( '.mvo-cf-rows' );
			var $row  = $rows.children( '.mvo-cf-row' ).last().clone();
			$row.find( 'input' ).val( '' );
			$rows.append( $row );
			$row.find( 'input' ).first().trigger( 'focus' );
		} );
		$( document ).on( 'click', '.mvo-cf-remove', function () {
			var $rows = $( this ).closest( '.mvo-cf-rows' );
			if ( $rows.children( '.mvo-cf-row' ).length > 1 ) {
				$( this ).closest( '.mvo-cf-row' ).remove();
			} else {
				$( this ).closest( '.mvo-cf-row' ).find( 'input' ).val( '' );
			}
		} );

		// SMTP Accounts form: live "Test connection" without saving.
		$( document ).on( 'click', '.mvo-test-conn', function () {
			var $btn    = $( this );
			var $form   = $btn.closest( 'form' );
			var $result = $form.find( '.mvo-test-result' );

			if ( typeof mvoAdmin === 'undefined' ) {
				return;
			}
			var data = $form.serializeArray().reduce( function ( acc, f ) {
				acc[ f.name ] = f.value;
				return acc;
			}, {} );
			data.action = 'mvo_test_smtp';
			data.nonce  = mvoAdmin.testNonce;

			$btn.prop( 'disabled', true );
			$result.css( 'color', '#64748b' ).text( 'Testing…' );

			$.post( mvoAdmin.ajaxUrl, data )
				.done( function ( resp ) {
					if ( ! resp || ! resp.success ) {
						var m;
						if ( resp && resp.data && resp.data.message ) {
							m = resp.data.message;
						} else if ( '0' === resp || 0 === resp ) {
							m = 'Test failed: server has no handler (action not registered). Hard-refresh the page (Cmd+Shift+R).';
						} else if ( '-1' === resp || -1 === resp ) {
							m = 'Test failed: security token expired. Reload this page (Cmd+Shift+R) and try again.';
						} else {
							m = 'Test failed (unexpected response: ' + JSON.stringify( resp ) + ')';
						}
						$result.css( 'color', '#a00' ).text( m );
						return;
					}
					var r    = resp.data;
					var smtp = r.smtp ? 'SMTP ✓' : 'SMTP ✗';
					var imap = r.imap ? 'IMAP ✓' : 'IMAP ✗';
					var ok   = r.smtp && ( r.imap || ! data.imap_host );
					var msg  = smtp + '  ' + imap + ( r.message ? '  — ' + r.message : '' );
					$result.css( 'color', ok ? '#0a6b22' : '#8a6d00' ).text( msg );
				} )
				.fail( function ( xhr ) {
					$result.css( 'color', '#a00' ).text( 'Request failed (HTTP ' + ( xhr && xhr.status ? xhr.status : '?' ) + ').' );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );

		// SMTP Accounts form: send a real test email using this account.
		$( document ).on( 'click', '.mvo-send-test', function () {
			var $btn    = $( this );
			var $form   = $btn.closest( 'form' );
			var $result = $form.find( '.mvo-send-test-result' );

			if ( typeof mvoAdmin === 'undefined' ) {
				return;
			}
			var data = $form.serializeArray().reduce( function ( acc, f ) {
				acc[ f.name ] = f.value;
				return acc;
			}, {} );
			data.action = 'mvo_send_test_smtp';
			data.nonce  = mvoAdmin.testNonce;

			$btn.prop( 'disabled', true );
			$result.css( 'color', '#64748b' ).text( 'Sending…' );

			$.post( mvoAdmin.ajaxUrl, data )
				.done( function ( resp ) {
					var ok = resp && resp.success;
					var m  = resp && resp.data && resp.data.message ? resp.data.message : ( ok ? 'Sent.' : 'Send failed.' );
					$result.css( 'color', ok ? '#0a6b22' : '#a00' ).text( m );
				} )
				.fail( function () {
					$result.css( 'color', '#a00' ).text( 'Request failed.' );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );
	} );
} )( jQuery );
