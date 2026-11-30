/* AWD Client Mailer admin scripts. */
jQuery( function ( $ ) {
	'use strict';

	// Confirm destructive actions.
	$( document ).on( 'click', '[data-awdcm-confirm]', function ( e ) {
		if ( ! window.confirm( $( this ).data( 'awdcm-confirm' ) ) ) {
			e.preventDefault();
		}
	} );

	// Copy buttons.
	$( document ).on( 'click', '[data-awdcm-copy]', function () {
		var $btn = $( this );
		var $input = $( $btn.data( 'awdcm-copy' ) );
		$input.trigger( 'select' );
		var done = function () {
			$btn.text( 'Copied' );
			setTimeout( function () { $btn.text( 'Copy' ); }, 2000 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( $input.val() ).then( done );
		} else {
			document.execCommand( 'copy' );
			done();
		}
	} );

	// Colour picker.
	if ( $.fn.wpColorPicker ) {
		$( '.awdcm-color' ).wpColorPicker();
	}

	// Logo picker.
	var frame;
	$( '#awdcm-logo-select' ).on( 'click', function ( e ) {
		e.preventDefault();
		if ( frame ) {
			frame.open();
			return;
		}
		frame = wp.media( { title: 'Choose a logo', library: { type: 'image' }, multiple: false, button: { text: 'Use this logo' } } );
		frame.on( 'select', function () {
			var a = frame.state().get( 'selection' ).first().toJSON();
			var url = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
			$( '#awdcm-logo-id' ).val( a.id );
			$( '#awdcm-logo-preview' ).empty().append( $( '<img>' ).attr( { src: url, alt: '' } ) );
		} );
		frame.open();
	} );
	$( '#awdcm-logo-remove' ).on( 'click', function ( e ) {
		e.preventDefault();
		$( '#awdcm-logo-id' ).val( '0' );
		$( '#awdcm-logo-preview' ).empty();
	} );

	// Recipients: show the tag list or the contact picker for the chosen option.
	function toggleRecipients() {
		var mode = $( 'input[name="recipients_mode"]:checked' ).val();
		$( '#awdcm-tag-list' ).toggle( mode === 'tags' );
		$( '#awdcm-contact-picker' ).toggle( mode === 'contacts' );
	}
	$( 'input[name="recipients_mode"]' ).on( 'change', toggleRecipients );
	toggleRecipients();

	// Contact picker: search, count, clear.
	var $picker = $( '#awdcm-contact-picker' );
	function pickedCount() {
		$( '#awdcm-picked-count' ).text( $picker.find( 'input[type="checkbox"]:checked' ).length );
	}
	$picker.on( 'change', 'input[type="checkbox"]', pickedCount );
	$picker.find( '.awdcm-picker-search' ).on( 'input', function () {
		var q = $( this ).val().toLowerCase().trim();
		$picker.find( '.awdcm-picker-list label' ).each( function () {
			var $l = $( this );
			$l.toggle( ! q || String( $l.data( 'search' ) ).indexOf( q ) !== -1 );
		} );
	} );
	$( '#awdcm-picked-clear' ).on( 'click', function ( e ) {
		e.preventDefault();
		$picker.find( 'input[type="checkbox"]:checked' ).prop( 'checked', false );
		pickedCount();
	} );
	// Show picked contacts first.
	$picker.find( '.awdcm-picker-list input:checked' ).closest( 'label' ).prependTo( $picker.find( '.awdcm-picker-list' ) );

	// Sending progress.
	var $p = $( '#awdcm-progress' );
	if ( $p.length && $p.data( 'status' ) === 'sending' ) {
		var poll = function () {
			$.post( AWDCM.ajax, { action: 'awdcm_process_queue', nonce: AWDCM.nonce, campaign: $p.data( 'campaign' ) } )
				.done( function ( r ) {
					if ( ! r || ! r.success ) {
						$( '#awdcm-progress-text' ).text( ( r && r.data ) || 'Something went wrong. Refresh the page.' );
						return;
					}
					var d = r.data;
					var done = d.sent + d.failed + d.skipped;
					var pct = d.total ? Math.floor( ( 100 * done ) / d.total ) : 100;
					$p.find( '.awdcm-bar span' ).css( 'width', pct + '%' );
					$( '#awdcm-n-sent' ).text( d.sent );
					$( '#awdcm-n-failed' ).text( d.failed );
					$( '#awdcm-n-skipped' ).text( d.skipped );
					$( '#awdcm-progress-text' ).text( 'Sending: ' + done + ' of ' + d.total + ' done.' );
					if ( d.status === 'sending' ) {
						setTimeout( poll, 3000 );
					} else {
						window.location.reload();
					}
				} )
				.fail( function () {
					setTimeout( poll, 10000 );
				} );
		};
		setTimeout( poll, 1000 );
	}
} );
