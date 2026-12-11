/**
 * Carry the Content screen's "Fix in bulk" choices onto the Bulk SEO screen.
 *
 * The drawer over on Content chooses a sweep; the runners are here. It arrives
 * as query arguments — `ww_type`, `ww_source`, `ww_empty`, `ww_preview` — and
 * this sets the matching controls on whichever tab the `tab` argument opened.
 *
 * Two things it deliberately does not do:
 *
 *   - **It does not start the sweep.** Landing on a screen that is already
 *     writing to your posts is not a preview, whatever the button that got you
 *     here was called. `ww_preview=1` ticks "Preview only" and stops; the next
 *     click is yours, and it is safe.
 *   - **It does not invent controls.** Each tab has a different set — alt text
 *     runs over the media library and has no post type at all — so anything the
 *     tab does not have is skipped rather than faked.
 *
 * Every control is given a `change` event afterwards, because the tabs' own
 * scripts show and hide their AI options in response to one. Setting `.checked`
 * without it leaves the radio selected and the panel it controls still hidden.
 */
( function () {
	var params = new URLSearchParams( window.location.search );
	if ( ! params.has( 'ww_source' ) && ! params.has( 'ww_type' ) && ! params.has( 'ww_preview' ) ) {
		return;
	}

	function fire( el ) {
		if ( el ) {
			el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
	}

	// tab → the controls that tab actually has.
	var MAP = {
		meta: {
			type:    '#ww-bulk-post-type',
			source:  'input[name="ww-bulk-source"]',
			empty:   '#ww-bulk-only-empty',
			preview: '#ww-bulk-dryrun'
		},
		alt: {
			source:  'input[name="ww-alt-source"]',
			empty:   '#ww-alt-only-empty',
			preview: '#ww-alt-preview'
		},
		schema: {
			type:    '#ww-schema-post-type',
			empty:   '#ww-schema-only-missing'
		}
	};

	var tab = params.get( 'tab' ) || 'meta';
	var map = MAP[ tab ];
	if ( ! map ) {
		return;
	}

	var type = params.get( 'ww_type' );
	if ( type && map.type ) {
		var select = document.querySelector( map.type );
		if ( select && select.querySelector( 'option[value="' + CSS.escape( type ) + '"]' ) ) {
			select.value = type;
			fire( select );
		}
	}

	var source = params.get( 'ww_source' );
	if ( source && map.source ) {
		var radio = document.querySelector( map.source + '[value="' + CSS.escape( source ) + '"]' );
		// A disabled radio means that source is not available on this site.
		// Forcing it would leave the screen
		// showing a selection it will refuse to act on.
		if ( radio && ! radio.disabled ) {
			radio.checked = true;
			fire( radio );
		}
	}

	if ( params.has( 'ww_empty' ) && map.empty ) {
		var empty = document.querySelector( map.empty );
		if ( empty ) {
			empty.checked = params.get( 'ww_empty' ) === '1';
			fire( empty );
		}
	}

	if ( params.get( 'ww_preview' ) === '1' && map.preview ) {
		var preview = document.querySelector( map.preview );
		if ( preview ) {
			preview.checked = true;
			fire( preview );
		}
	}
} )();
