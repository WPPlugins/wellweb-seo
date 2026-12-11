/**
 * Live counters and previews in the SEO metabox.
 *
 * Two jobs, both of them "show the author what they are actually shipping":
 * a character count next to each label, and the Google result and shared-link
 * cards updating as they type. Knowing a title truncates after it has been
 * published is knowing it too late.
 *
 * No dependencies, and no framework: this reads two inputs and writes text
 * into four elements.
 */
( function () {
	'use strict';

	/**
	 * Wire one counter.
	 *
	 * The limit is advisory, not enforced — a 62-character title is not an
	 * error, it is a title Google may cut. So the counter turns red at the
	 * limit and says "empty" when there is nothing, and nothing is ever
	 * blocked or truncated on the author's behalf.
	 */
	function counter( el ) {
		var id    = el.getAttribute( 'data-count-for' );
		var field = document.getElementById( id );
		var max   = parseInt( el.getAttribute( 'data-count-max' ), 10 ) || 0;
		if ( ! field ) { return null; }

		// Three things say the same number in three shapes: the count beside
		// the label, the bar under the field, and the pill in the summary
		// strip. They are painted together so they cannot disagree.
		var bar     = document.querySelector( '[data-bar-for="' + id + '"]' );
		var pill    = document.querySelector( '[data-summary-count="' + id + '"]' );
		var pillDot = document.querySelector( '[data-summary-dot="' + id + '"]' );

		function paint() {
			var len  = ( field.value || '' ).length;
			var over = len > max;

			el.textContent = len === 0
				? '0 / ' + max + ' · empty'
				: len + ' / ' + max;
			// Empty and over-long are both worth flagging, and for the same
			// reason: the page will not read the way the author expects.
			el.classList.toggle( 'wpds-count--bad', len === 0 || len > max );

			if ( bar ) {
				// The bar fills to the budget and stops there. Past it the
				// colour is what changes, not the length — a bar that keeps
				// growing says "more" where the truth is "too much".
				bar.style.width = Math.min( 100, max ? ( len / max ) * 100 : 0 ) + '%';
				bar.classList.toggle( 'wpds-char-bar__fill--warn', over );
			}

			if ( pill ) { pill.textContent = len + '/' + max; }
			if ( pillDot ) {
				pillDot.classList.remove( 'wpds-dot--success', 'wpds-dot--warn' );
				if ( len > 0 ) {
					pillDot.classList.add( over ? 'wpds-dot--warn' : 'wpds-dot--success' );
				}
			}
		}

		field.addEventListener( 'input', paint );
		paint();
		return field;
	}

	var fields = {};
	Array.prototype.forEach.call( document.querySelectorAll( '[data-count-for]' ), function ( el ) {
		var field = counter( el );
		if ( field ) { fields[ el.getAttribute( 'data-count-for' ) ] = field; }
	} );

	// ── Previews ──────────────────────────────────────────────────────────
	var serpTitle   = document.getElementById( 'wellweb-serp-title' );
	var serpSnippet = document.getElementById( 'wellweb-serp-snippet' );
	var socialTitle = document.getElementById( 'wellweb-social-title' );

	var titleField = fields['wellweb-seo-title'];
	var descField  = fields['wellweb-seo-description'];

	// The server rendered the resolved fallbacks, so an empty field shows what
	// the page would ACTUALLY use — the title formula's output, not a blank.
	// Captured once, before the first keystroke overwrites them.
	var titleFallback = serpTitle ? serpTitle.textContent : '';
	var descFallback  = serpSnippet ? serpSnippet.textContent : '';

	function paintPreview() {
		var t = titleField && titleField.value ? titleField.value : titleFallback;
		var d = descField && descField.value ? descField.value : descFallback;

		// textContent, not innerHTML: this is a page title somebody typed, and
		// the preview is not a place to start executing it.
		if ( serpTitle ) { serpTitle.textContent = t; }
		if ( socialTitle ) { socialTitle.textContent = t; }
		if ( serpSnippet ) { serpSnippet.textContent = d; }
	}

	if ( titleField ) { titleField.addEventListener( 'input', paintPreview ); }
	if ( descField ) { descField.addEventListener( 'input', paintPreview ); }

	// ── Tabs ──────────────────────────────────────────────────────────────
	// Three panels, one visible. `hidden` rather than a class, so a panel that
	// is not showing is also not in the accessibility tree — and so a form
	// control inside it is still submitted, which a `display:none` panel also
	// manages but a detached one would not.
	function panelSwitcher( stripId, attr, onClass ) {
		var strip = document.getElementById( stripId );
		if ( ! strip ) { return; }

		var buttons = Array.prototype.slice.call( strip.querySelectorAll( '[' + attr + ']' ) );

		function show( target ) {
			buttons.forEach( function ( btn ) {
				var id    = btn.getAttribute( attr );
				var panel = document.getElementById( id );
				var on    = id === target;
				btn.classList.toggle( onClass, on );
				btn.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				if ( panel ) { panel.hidden = ! on; }
			} );
		}

		strip.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest ? e.target.closest( '[' + attr + ']' ) : null;
			if ( ! btn || ! strip.contains( btn ) ) { return; }
			e.preventDefault();
			show( btn.getAttribute( attr ) );
		} );
	}

	panelSwitcher( 'wellweb-seo-tabs', 'data-tab', 'wpds-metabox__tab--on' );
	panelSwitcher( 'wellweb-preview-switch', 'data-preview', 'wpds-seg__opt--active' );

	// ── Image details ─────────────────────────────────────────────────────
	// Two controls open the same fold: the "Change" button on the compact row
	// and the "Image details" line under it.
	var ogDetails = document.getElementById( 'wellweb-og-details' );
	if ( ogDetails ) {
		Array.prototype.forEach.call(
			document.querySelectorAll( '.wellweb-og-details-toggle' ),
			function ( btn ) {
				btn.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					var open = ! ogDetails.hidden;
					ogDetails.hidden = open;
					Array.prototype.forEach.call(
						document.querySelectorAll( '.wellweb-og-details-toggle[aria-controls]' ),
						function ( t ) { t.setAttribute( 'aria-expanded', open ? 'false' : 'true' ); }
					);
				} );
			}
		);
	}

	// ── Collapse ──────────────────────────────────────────────────────────
	// The box draws its own head, so the native postbox header is hidden — and
	// with it the handle WordPress collapses by. This toggles the same class
	// that handle would have, which is what every other postbox is keyed on.
	var mbToggle = document.querySelector( '.wpds-metabox__toggle' );
	var postbox  = document.getElementById( 'wellweb-seo-header' );
	if ( mbToggle && postbox ) {
		mbToggle.addEventListener( 'click', function () {
			var closed = postbox.classList.toggle( 'closed' );
			mbToggle.setAttribute( 'aria-expanded', closed ? 'false' : 'true' );
		} );
	}

	// ── The page-check disclosure ─────────────────────────────────────────
	// The content checker used to be a tab, which hid the page's score behind
	// a click. Its results expand under the fields instead; this is the toggle.
	var toggle = document.getElementById( 'wellweb-page-check-toggle' );
	var panel  = document.getElementById( 'ww-seo-content-checker' );
	if ( toggle && panel ) {
		// Toggle the class, not the inline style. The panel is a `.ww-tab`
		// inside #wellweb-seoheader, and that pair of rules is
		//   .ww-tab          { display: none }
		//   .ww-tab.current  { display: block }
		// so clearing the inline display handed the element straight back to
		// the `display: none` rule. The button reported itself expanded and
		// nothing appeared — the page's score was visible but the reasons
		// behind it were unreachable.
		panel.classList.remove( 'current' );
		toggle.addEventListener( 'click', function () {
			var open = panel.classList.toggle( 'current' );
			toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		} );
		toggle.setAttribute( 'aria-expanded', 'false' );
		toggle.setAttribute( 'aria-controls', 'ww-seo-content-checker' );
	}
} )();
