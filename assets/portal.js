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

// Voice notes: record in the browser, then send the recording with the form as a file.
( function () {
	'use strict';
	if ( ! window.MediaRecorder || ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia || ! window.DataTransfer ) {
		return; // Can't record here: the button stays hidden and typing works as normal.
	}
	var TYPES = [
		[ 'audio/webm;codecs=opus', 'webm' ],
		[ 'audio/mp4', 'm4a' ],
		[ 'audio/ogg;codecs=opus', 'ogg' ],
		[ 'audio/webm', 'webm' ]
	];
	var pick = TYPES.filter( function ( t ) { return MediaRecorder.isTypeSupported( t[ 0 ] ); } )[ 0 ];
	if ( ! pick ) {
		return;
	}
	var pad = function ( n ) { return ( n < 10 ? '0' : '' ) + n; };
	var clock = function ( s ) { return Math.floor( s / 60 ) + ':' + pad( s % 60 ); };

	document.querySelectorAll( '[data-whq-voice]' ).forEach( function ( box ) {
		var form = box.closest( 'form' );
		var input = form && form.querySelector( 'input[type=file][name="whq_files[]"]' );
		if ( ! input ) {
			return;
		}
		var $ = function ( sel ) { return box.querySelector( sel ); };
		var startBtn = $( '[data-voice-start]' ), rec = $( '[data-voice-recording]' ), done = $( '[data-voice-done]' );
		var timeEl = $( '[data-voice-time]' ), audio = $( '[data-voice-audio]' ), status = $( '[data-voice-status]' );
		var textarea = form.querySelector( '[data-whq-voice-optional]' );
		var maxSec = parseInt( box.getAttribute( 'data-max-seconds' ) || '300', 10 );
		var maxBytes = parseInt( input.getAttribute( 'data-whq-max-bytes' ) || '0', 10 );
		var recorder = null, stream = null, chunks = [], timer = null, secs = 0, file = null;

		box.hidden = false;

		var show = function ( state ) {
			startBtn.hidden = 'idle' !== state;
			rec.hidden = 'recording' !== state;
			done.hidden = 'done' !== state;
			if ( textarea ) {
				textarea.required = 'done' !== state; // A voice note can replace the typed description.
			}
		};
		var stopStream = function () {
			if ( stream ) {
				stream.getTracks().forEach( function ( t ) { t.stop(); } );
				stream = null;
			}
			clearInterval( timer );
		};
		var clear = function () {
			if ( audio.src ) {
				URL.revokeObjectURL( audio.src );
				audio.removeAttribute( 'src' );
			}
			file = null;
		};

		var start = function () {
			status.textContent = '';
			clear();
			navigator.mediaDevices.getUserMedia( { audio: true } ).then( function ( s ) {
				stream = s;
				chunks = [];
				recorder = new MediaRecorder( stream, { mimeType: pick[ 0 ], audioBitsPerSecond: 48000 } );
				recorder.ondataavailable = function ( e ) { if ( e.data && e.data.size ) { chunks.push( e.data ); } };
				recorder.onstop = function () {
					stopStream();
					var blob = new Blob( chunks, { type: pick[ 0 ].split( ';' )[ 0 ] } );
					if ( blob.size < 1000 ) {
						status.textContent = 'That recording was empty. Please try again.';
						show( 'idle' );
						return;
					}
					if ( maxBytes && blob.size > maxBytes ) {
						status.textContent = 'That voice note is too long to send. Please record a shorter one.';
						show( 'idle' );
						return;
					}
					var d = new Date();
					var name = 'voice-note-' + d.getFullYear() + '-' + pad( d.getMonth() + 1 ) + '-' + pad( d.getDate() ) + '-' + pad( d.getHours() ) + pad( d.getMinutes() ) + '.' + pick[ 1 ];
					file = new File( [ blob ], name, { type: blob.type } );
					audio.src = URL.createObjectURL( blob );
					if ( window.whqFixAudio && ! audio.dataset.fixed ) {
						audio.dataset.fixed = '1';
						window.whqFixAudio( audio );
					}
					show( 'done' );
					status.textContent = 'Voice note recorded (' + clock( secs ) + '). Listen back, then send.';
				};
				recorder.start( 1000 );
				secs = 0;
				timeEl.textContent = '0:00';
				show( 'recording' );
				status.textContent = 'Recording. Tap Stop when you\'ve finished.';
				timer = setInterval( function () {
					secs++;
					timeEl.textContent = clock( secs );
					if ( secs >= maxSec ) {
						status.textContent = 'That\'s the 5 minute limit, so we stopped recording.';
						recorder.stop();
					}
				}, 1000 );
				$( '[data-voice-stop]' ).focus();
			} ).catch( function () {
				stopStream();
				show( 'idle' );
				status.textContent = 'We couldn\'t use your microphone. Check your browser is allowed to use it, or type your message instead.';
			} );
		};

		startBtn.addEventListener( 'click', start );
		$( '[data-voice-again]' ).addEventListener( 'click', start );
		$( '[data-voice-stop]' ).addEventListener( 'click', function () {
			if ( recorder && 'recording' === recorder.state ) {
				recorder.stop();
			}
		} );
		$( '[data-voice-delete]' ).addEventListener( 'click', function () {
			clear();
			show( 'idle' );
			status.textContent = 'Voice note deleted.';
			startBtn.focus();
		} );

		// Add the recording to the form's files just before it's sent (capture runs before the double-submit guard).
		form.addEventListener( 'submit', function ( e ) {
			if ( recorder && 'recording' === recorder.state ) {
				e.preventDefault();
				e.stopImmediatePropagation();
				status.textContent = 'Please tap Stop to finish your voice note first.';
				return;
			}
			if ( ! file ) {
				return;
			}
			var dt = new DataTransfer();
			Array.prototype.forEach.call( input.files || [], function ( f ) {
				if ( ! /^voice-note/.test( f.name ) ) {
					dt.items.add( f );
				}
			} );
			dt.items.add( file );
			input.files = dt.files;
		}, true );
	} );
}() );

// Chrome's recordings don't store their length, so players can't show it or skip.
// Asking for a far-off position makes the browser work it out, then we jump back.
( function () {
	'use strict';
	var fix = function ( a ) {
		a.addEventListener( 'loadedmetadata', function () {
			if ( a.duration === Infinity || isNaN( a.duration ) ) {
				var back = function () {
					a.removeEventListener( 'timeupdate', back );
					a.currentTime = 0;
				};
				a.addEventListener( 'timeupdate', back );
				a.currentTime = 1e101;
			}
		} );
	};
	document.querySelectorAll( 'audio' ).forEach( fix );
	window.whqFixAudio = fix;
}() );
