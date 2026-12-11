/**
 * WPDS dialog helper — drop-in replacements for native confirm/alert/prompt
 * that render as a .wpds-modal so they match the rest of the plugin admin.
 *
 * Why we wrote our own (vs. SweetAlert2 / WP @wordpress/components):
 *   - Zero dependency cost. The .wpds-modal CSS already exists for the schema
 *     editor + Snapshots; this file is ~200 lines on top.
 *   - Promise-based API so we can be a near-drop-in for the existing
 *     `if (confirm(msg)) { … }` blocks (`confirm()` returns a thenable now).
 *
 * Usage:
 *   WellWebSEO.dialog.confirm('Delete forever?', { destructive: true })
 *     .then(function(ok){ if (ok) doIt(); });
 *   WellWebSEO.dialog.alert('Schema saved.');
 *   WellWebSEO.dialog.prompt('New column name', { default: 'foo' })
 *     .then(function(value){ if (value !== null) addColumn(value); });
 *
 * The modal traps focus, closes on Esc / backdrop click / Cancel, and
 * returns its result via the resolved promise. `confirm()` resolves true/false,
 * `alert()` resolves undefined when dismissed, `prompt()` resolves the entered
 * string OR null when cancelled.
 */
(function( $ ) {
    'use strict';

    var dialogCounter = 0;

    function escapeHtml( s ) {
        return $( '<div>' ).text( s == null ? '' : String( s ) ).html();
    }

    function openModal( opts ) {
        // opts: { title, body, footer, kind ('confirm'|'alert'|'prompt'),
        //         destructive, onClose: function(result) }
        var id = 'wpds-dialog-' + ( ++dialogCounter );
        var className = 'wpds-modal' + ( opts.wide ? ' wpds-modal--wide' : '' );

        var $modal = $(
            '<div class="' + className + '" id="' + id + '" role="dialog" aria-modal="true">' +
                '<div class="wpds-modal__backdrop" data-close></div>' +
                '<div class="wpds-modal__panel">' +
                    '<div class="wpds-modal__head">' +
                        '<h3 class="wpds-modal__title">' + escapeHtml( opts.title || '' ) + '</h3>' +
                        '<button type="button" class="wpds-modal__close" data-close aria-label="Close">&times;</button>' +
                    '</div>' +
                    '<div class="wpds-modal__body"></div>' +
                    '<div class="wpds-modal__foot"></div>' +
                '</div>' +
            '</div>'
        );

        $modal.find( '.wpds-modal__body' ).html( opts.body || '' );
        $modal.find( '.wpds-modal__foot' ).html( opts.footer || '' );

        $( 'body' ).append( $modal ).addClass( 'wpds-modal-open' );

        // Focus management — move focus into the modal (first focusable
        // control), restore to the previous active element when we close.
        var previouslyFocused = document.activeElement;
        var $focusables = $modal.find( 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])' );
        if ( $focusables.length ) {
            // Default: focus the first NON-Close button so a confirm dialog's
            // primary action (or prompt's input) is highlighted instead of the
            // dismiss control.
            var $primary = $focusables.not( '[data-close]' ).first();
            ( $primary.length ? $primary : $focusables.first() ).trigger( 'focus' );
        }

        function close( result ) {
            $( document ).off( 'keydown.wpdsDialog' + id );
            $modal.remove();
            if ( ! $( '.wpds-modal' ).length ) {
                $( 'body' ).removeClass( 'wpds-modal-open' );
            }
            if ( previouslyFocused && typeof previouslyFocused.focus === 'function' ) {
                try { previouslyFocused.focus(); } catch ( e ) {}
            }
            if ( typeof opts.onClose === 'function' ) {
                opts.onClose( result );
            }
        }

        // Esc / click-outside / explicit [data-close] all dismiss with no result.
        $modal.on( 'click', '[data-close]', function() { close( null ); } );
        $( document ).on( 'keydown.wpdsDialog' + id, function( e ) {
            if ( e.key === 'Escape' ) { close( null ); }
            if ( e.key === 'Tab' ) {
                // Simple focus trap — wrap around at the ends of the focusable list.
                var $f = $modal.find( 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])' )
                              .filter( ':visible:not([disabled])' );
                if ( ! $f.length ) { return; }
                var first = $f[0], last = $f[$f.length - 1];
                if ( e.shiftKey && document.activeElement === first ) {
                    e.preventDefault(); last.focus();
                } else if ( ! e.shiftKey && document.activeElement === last ) {
                    e.preventDefault(); first.focus();
                }
            }
        } );

        return { $modal: $modal, close: close };
    }

    function buttonHtml( label, classNames, attrs ) {
        var attrStr = '';
        if ( attrs ) {
            for ( var k in attrs ) {
                if ( Object.prototype.hasOwnProperty.call( attrs, k ) ) {
                    attrStr += ' ' + k + '="' + escapeHtml( attrs[k] ) + '"';
                }
            }
        }
        return '<button type="button" class="wpds-btn ' + classNames + '"' + attrStr + '>' + escapeHtml( label ) + '</button>';
    }

    var dialog = {
        /**
         * Show a confirm dialog. Returns a promise resolving true/false.
         * opts:
         *   - title          Default: 'Confirm'
         *   - okLabel        Default: 'OK'
         *   - cancelLabel    Default: 'Cancel'
         *   - destructive    When true, OK button uses .wpds-btn--danger
         */
        confirm: function( message, opts ) {
            opts = opts || {};
            return new Promise( function( resolve ) {
                var ctx;
                var okClass = opts.destructive ? 'wpds-btn--danger' : '';
                var footer = buttonHtml( opts.cancelLabel || 'Cancel', 'wpds-btn--ghost', { 'data-action': 'cancel' } )
                           + buttonHtml( opts.okLabel || 'OK', okClass, { 'data-action': 'ok' } );
                ctx = openModal( {
                    title:  opts.title || 'Confirm',
                    body:   '<p>' + escapeHtml( message || '' ) + '</p>',
                    footer: footer,
                    onClose: function( result ) { resolve( result === true ); }
                } );
                ctx.$modal.on( 'click', '[data-action="cancel"]', function() { ctx.close( false ); } );
                ctx.$modal.on( 'click', '[data-action="ok"]',     function() { ctx.close( true );  } );
            } );
        },

        /**
         * Show an alert dialog. Returns a promise that resolves when dismissed.
         */
        alert: function( message, opts ) {
            opts = opts || {};
            return new Promise( function( resolve ) {
                var ctx;
                var footer = buttonHtml( opts.okLabel || 'OK', '', { 'data-action': 'ok' } );
                ctx = openModal( {
                    title:  opts.title || 'Notice',
                    body:   '<p>' + escapeHtml( message || '' ) + '</p>',
                    footer: footer,
                    onClose: function() { resolve(); }
                } );
                ctx.$modal.on( 'click', '[data-action="ok"]', function() { ctx.close( true ); } );
            } );
        },

        /**
         * Show a prompt dialog. Resolves with the entered string, or null
         * if the user cancelled.
         */
        prompt: function( message, opts ) {
            opts = opts || {};
            return new Promise( function( resolve ) {
                var ctx;
                var inputId = 'wpds-prompt-' + ( ++dialogCounter );
                var body = '<p>' + escapeHtml( message || '' ) + '</p>' +
                           '<input type="text" id="' + inputId + '" class="wpds-input" ' +
                           'value="' + escapeHtml( opts['default'] || '' ) + '" ' +
                           'placeholder="' + escapeHtml( opts.placeholder || '' ) + '" />';
                var footer = buttonHtml( opts.cancelLabel || 'Cancel', 'wpds-btn--ghost', { 'data-action': 'cancel' } )
                           + buttonHtml( opts.okLabel || 'OK', '', { 'data-action': 'ok' } );
                ctx = openModal( {
                    title:  opts.title || 'Input',
                    body:   body,
                    footer: footer,
                    onClose: function( result ) {
                        resolve( result === null ? null : ( typeof result === 'string' ? result : null ) );
                    }
                } );
                // Enter on the input submits.
                ctx.$modal.on( 'keydown', '#' + inputId, function( e ) {
                    if ( e.key === 'Enter' ) {
                        e.preventDefault();
                        ctx.close( $( '#' + inputId ).val() || '' );
                    }
                } );
                ctx.$modal.on( 'click', '[data-action="cancel"]', function() { ctx.close( null ); } );
                ctx.$modal.on( 'click', '[data-action="ok"]', function() {
                    ctx.close( $( '#' + inputId ).val() || '' );
                } );
                // Move focus to the input so the user can start typing immediately.
                setTimeout( function() { $( '#' + inputId ).trigger( 'focus' ).select(); }, 30 );
            } );
        }
    };

    // Expose under the existing WellWebSEO namespace if present, otherwise
    // create it. Keeps a single global per the rest of the plugin.
    window.WellWebSEO = window.WellWebSEO || {};
    window.WellWebSEO.dialog = dialog;

})( jQuery );
