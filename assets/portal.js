/* Webman HQ portal: small progressive enhancements. Everything works without JS. */
( function () {
	'use strict';

	// Show chosen file names on file pickers.
	document.querySelectorAll( '[data-whq-files]' ).forEach( function ( input ) {
		var label = input.parentNode.querySelector( '[data-whq-files-text]' );
		if ( ! label ) {
			return;
		}
		var original = label.textContent;
		var max = parseInt( input.getAttribute( 'data-whq-max-bytes' ) || '0', 10 );
		input.addEventListener( 'change', function () {
			var n = input.files ? input.files.length : 0;
			if ( max && n ) {
				var tooBig = Array.prototype.filter.call( input.files, function ( f ) { return f.size > max; } );
				if ( tooBig.length ) {
					window.alert( tooBig.map( function ( f ) { return f.name; } ).join( ', ' ) + ( tooBig.length > 1 ? ' are' : ' is' ) + ' too big to upload here (max ' + Math.floor( max / 1048576 ) + ' MB). Please share it as a Google Drive or WeTransfer link instead.' );
					input.value = '';
					n = 0;
				}
			}
			if ( n === 0 ) {
				label.textContent = original;
			} else if ( n === 1 ) {
				label.textContent = input.files[ 0 ].name;
			} else {
				label.textContent = n + ' files chosen';
			}
		} );
	} );

	// Website filter: apply as soon as a website is picked.
	document.querySelectorAll( 'select[data-whq-autosubmit]' ).forEach( function ( select ) {
		select.addEventListener( 'change', function () {
			select.form.submit();
		} );
	} );

	// Prevent double submits.
	document.querySelectorAll( 'form[data-whq-once]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function () {
			var btn = form.querySelector( 'button[type="submit"]' );
			if ( btn ) {
				window.setTimeout( function () {
					btn.disabled = true;
				}, 0 );
			}
		} );
	} );

	// "Ask a question" / "Needs changes" jump to the reply box and focus it.
	document.querySelectorAll( '[data-whq-focus]' ).forEach( function ( link ) {
		link.addEventListener( 'click', function () {
			var target = document.getElementById( link.getAttribute( 'data-whq-focus' ) );
			if ( target ) {
				window.setTimeout( function () {
					target.focus();
				}, 50 );
			}
		} );
	} );

	// Start at the newest message on a request page.
	var reply = document.getElementById( 'whq-reply' );
	if ( reply && ! window.location.hash && document.querySelectorAll( '.whq-msg' ).length > 3 ) {
		reply.scrollIntoView( { block: 'end' } );
	}
} )();

// "Needs changes": open the note box and put the cursor in it.
document.querySelectorAll( '.whq-checkitem__changes' ).forEach( function ( d ) {
	d.addEventListener( 'toggle', function () {
		if ( d.open ) {
			var t = d.closest( '.whq-checkitem' ).querySelector( '.whq-checkitem__noteform textarea' );
			if ( t ) { t.focus(); }
		}
	} );
} );
