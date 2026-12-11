/**
 * 404 Log admin UI — row actions, bulk actions, settings save.
 *
 * Server renders the table on page load (so pagination/filters/sort all work
 * without JS). This script adds optimistic ignore/delete/redirect actions on
 * top of that.
 */
( function ( $ ) {
  'use strict';

  if ( typeof wellwebSeoNotFound === 'undefined' ) {
    return;
  }

  var cfg = wellwebSeoNotFound;
  var $root = $( '#wellweb-seo-not-found' );
  if ( ! $root.length ) {
    return;
  }

  function ajax( action, data ) {
    return $.post( cfg.ajaxUrl, $.extend( {
      action: action,
      nonce:  cfg.nonce
    }, data || {} ) );
  }

  function getRow( id ) {
    return $root.find( 'tr.nf-row[data-id="' + id + '"]' );
  }

  function getInlineForm( id ) {
    return $root.find( 'tr.nf-redirect-form[data-id="' + id + '"]' );
  }

  // ─── Bulk action selector — show target+code inputs when "redirect" picked
  $root.on( 'change', '.bulk-action', function () {
    var show = $( this ).val() === 'redirect';
    $root.find( '.bulk-target, .bulk-code' ).toggle( show );
  } );

  // Put the bulk strip back the way it opened. Applying an action left the
  // whole thing armed — the select still on "Redirect selected to…", the
  // target URL still filled in, the header checkbox still ticked — which
  // reads as "not finished yet" and makes a second Apply one click away from
  // redirecting whatever got selected next.
  function resetBulk() {
    $root.find( '.bulk-action' ).val( '' );
    $root.find( '.bulk-target' ).val( '' ).hide();
    $root.find( '.bulk-code' ).val( '301' ).hide();
    $root.find( '.select-all' ).prop( 'checked', false );
  }

  // ─── Select all
  $root.on( 'change', '.select-all', function () {
    $root.find( '.nf-select' ).prop( 'checked', $( this ).prop( 'checked' ) );
  } );

  // ─── Per-row Ignore
  $root.on( 'click', '.nf-ignore', function () {
    var $row = $( this ).closest( 'tr' );
    var id   = $row.data( 'id' );
    ajax( 'wellweb_not_found_ignore', { id: id } ).done( function () {
      $row.fadeOut( 150, function () {
        $row.remove();
        getInlineForm( id ).remove();
      } );
    } ).fail( function () { window.alert( cfg.i18n.genericError ); } );
  } );

  // ─── Per-row Restore (from ignored)
  $root.on( 'click', '.nf-unignore', function () {
    var $row = $( this ).closest( 'tr' );
    var id   = $row.data( 'id' );
    ajax( 'wellweb_not_found_unignore', { id: id } ).done( function () {
      $row.fadeOut( 150, function () {
        $row.remove();
        getInlineForm( id ).remove();
      } );
    } ).fail( function () { window.alert( cfg.i18n.genericError ); } );
  } );

  // ─── Per-row Delete
  $root.on( 'click', '.nf-delete', function () {
    if ( ! window.confirm( cfg.i18n.confirmDelete ) ) {
      return;
    }
    var $row = $( this ).closest( 'tr' );
    var id   = $row.data( 'id' );
    ajax( 'wellweb_not_found_delete', { id: id } ).done( function () {
      $row.fadeOut( 150, function () {
        $row.remove();
        getInlineForm( id ).remove();
      } );
    } ).fail( function () { window.alert( cfg.i18n.genericError ); } );
  } );

  // ─── Per-row Redirect — toggle inline form
  $root.on( 'click', '.nf-redirect-toggle', function () {
    var $row = $( this ).closest( 'tr' );
    var id   = $row.data( 'id' );
    getInlineForm( id ).toggle();
  } );

  $root.on( 'click', '.nf-redirect-cancel', function () {
    $( this ).closest( 'tr.nf-redirect-form' ).hide();
  } );

  $root.on( 'click', '.nf-redirect-save', function () {
    var $form  = $( this ).closest( 'tr.nf-redirect-form' );
    var id     = $form.data( 'id' );
    var target = $form.find( '.nf-redirect-target' ).val().trim();
    var code   = $form.find( '.nf-redirect-code' ).val();
    if ( ! target ) {
      window.alert( cfg.i18n.missingTarget );
      return;
    }
    var $btn = $( this ).prop( 'disabled', true );
    ajax( 'wellweb_not_found_redirect', { id: id, target: target, code: code } )
      .done( function ( resp ) {
        if ( resp && resp.success ) {
          var $row = getRow( id );
          $row.fadeOut( 150, function () {
            $row.remove();
            $form.remove();
          } );
        } else {
          window.alert( ( resp && resp.data && resp.data.message ) || cfg.i18n.genericError );
          $btn.prop( 'disabled', false );
        }
      } )
      .fail( function ( xhr ) {
        var msg = ( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) || cfg.i18n.genericError;
        window.alert( msg );
        $btn.prop( 'disabled', false );
      } );
  } );

  // ─── Bulk Apply
  $root.on( 'click', '.bulk-apply', function () {
    var action = $root.find( '.bulk-action' ).val();
    if ( ! action ) { return; }
    var ids = $root.find( '.nf-select:checked' ).map( function () { return $( this ).val(); } ).get();
    if ( ! ids.length ) { return; }

    if ( action === 'delete' ) {
      if ( ! window.confirm( cfg.i18n.confirmDeleteN ) ) { return; }
      ajax( 'wellweb_not_found_delete_many', { ids: ids } ).done( function () {
        ids.forEach( function ( id ) {
          getRow( id ).remove();
          getInlineForm( id ).remove();
        } );
        resetBulk();
      } );
      return;
    }

    if ( action === 'ignore' ) {
      var pending = ids.length;
      ids.forEach( function ( id ) {
        ajax( 'wellweb_not_found_ignore', { id: id } ).always( function () {
          getRow( id ).remove();
          getInlineForm( id ).remove();
          if ( --pending === 0 ) {
            resetBulk();
          }
        } );
      } );
      return;
    }

    if ( action === 'redirect' ) {
      var target = $root.find( '.bulk-target' ).val().trim();
      var code   = $root.find( '.bulk-code' ).val();
      if ( ! target ) { window.alert( cfg.i18n.missingTarget ); return; }
      ajax( 'wellweb_not_found_bulk_redirect', { ids: ids, target: target, code: code } )
        .done( function ( resp ) {
          if ( resp && resp.success ) {
            ids.forEach( function ( id ) {
              getRow( id ).remove();
              getInlineForm( id ).remove();
            } );
            resetBulk();
          } else {
            window.alert( ( resp && resp.data && resp.data.message ) || cfg.i18n.genericError );
          }
        } )
        .fail( function () { window.alert( cfg.i18n.genericError ); } );
    }
  } );

  // Add-ons build on the log through this: the request helper, the inline
  // redirect form, the root element and the localized config.
  window.wellwebSeoNotFoundApi = {
    ajax: ajax,
    getRow: getRow,
    getInlineForm: getInlineForm,
    root: $root,
    cfg: cfg
  };

  // ─── Settings panel save
  $root.on( 'click', '.nf-settings-save', function () {
    var $btn = $( this ).prop( 'disabled', true );
    var $status = $root.find( '.nf-settings-status' ).text( '…' );
    var settings = {
      enabled:         $root.find( '.nf-setting[data-key="enabled"]' ).prop( 'checked' )         ? 1 : 0,
      filter_bots:     $root.find( '.nf-setting[data-key="filter_bots"]' ).prop( 'checked' )     ? 1 : 0,
      retention_days:  parseInt( $root.find( '.nf-setting[data-key="retention_days"]' ).val(), 10 ) || 90,
      ignore_patterns: $root.find( '.nf-setting[data-key="ignore_patterns"]' ).val() || ''
    };
    ajax( 'wellweb_not_found_save_settings', { settings: settings } )
      .done( function ( resp ) {
        if ( resp && resp.success ) {
          $status.text( resp.data.message || 'Saved.' );
        } else {
          $status.text( ( resp && resp.data && resp.data.message ) || cfg.i18n.genericError );
        }
      } )
      .fail( function () { $status.text( cfg.i18n.genericError ); } )
      .always( function () { $btn.prop( 'disabled', false ); } );
  } );

} )( jQuery );
