// Icons come from wellweb_seo_icon() via wellwebAjax.icons — one source for
// the paths, so this cannot drift back to an icon font.
function WWICO( name ) {
  return ( window.wellwebAjax && wellwebAjax.icons && wellwebAjax.icons[ name ] ) || '';
}
/**
 * The post metabox's behaviour: OG image picker, schema fixer, the schema
 * review modal, and the Search Console inspect control.
 *
 * Was a 568-line inline <script> in includes/metabox-headers.php — the largest
 * in the plugin. Enqueued now, for the WordPress.org rule that JS go through
 * the enqueue system.
 *
 * Thirty-four interpolated values, and they were not all the same shape:
 * twenty-four translated strings through esc_js(), two more in double quotes
 * (because their text contains an apostrophe), two separate nonces, and four
 * copies of the metabox's field-name prefix built into jQuery selectors. All of
 * it arrives as `wellwebSeoMetabox`.
 *
 * The field-name prefix is why this could not simply become a static file
 * earlier: `$name` differs between the post and term metaboxes, so the
 * selectors have to be built at runtime from a value the PHP supplies.
 */
    (function($){
      var WWSEO = window.wellwebSeoMetabox || { i18n: {}, nonces: {} };
      var frame;
      var $url = $("input[name='" + WWSEO.fieldName + "[og:image]']");
      var $id  = $("input[name='" + WWSEO.fieldName + "[og:image:id]']");
      var $w   = $("input[name='" + WWSEO.fieldName + "[og:image:width]']");
      var $h   = $("input[name='" + WWSEO.fieldName + "[og:image:height]']");
      var $preview = $('#wellweb-og-image-preview');

      // Featured image data from the input
      var featuredUrl = $url.data('featured-url') || '';
      var featuredWidth = $url.data('featured-width') || '';
      var featuredHeight = $url.data('featured-height') || '';

      // Update preview based on current state
      function updatePreview(customUrl, customImageSrc) {
        if (!$preview.length) return;

        if (customUrl) {
          // Custom image set
          var imgSrc = customImageSrc || customUrl;
          $preview.css({'background': 'var(--wp-sunken)', 'border-color': 'var(--wp-line)'});
          $preview.html(
            '<img src="' + imgSrc + '" alt="" style="max-width: 120px; max-height: 80px; border-radius: 3px; object-fit: cover;" />' +
            '<div style="flex: 1; min-width: 0;">' +
              '<div style="color: var(--wp-ink); font-weight: 500; margin-bottom: 4px;">' +
                WWICO('check') + ' ' +
                WWSEO.i18n.customImageSet +
              '</div>' +
              '<div style="font-size: 11px; color: var(--wp-muted); word-break: break-all;">' + customUrl + '</div>' +
            '</div>'
          );
        } else if (featuredUrl) {
          // Using featured image
          $preview.css({'background': 'var(--wp-blue-tint)', 'border-color': 'var(--wp-blue-line)'});
          $preview.html(
            '<img src="' + featuredUrl + '" alt="" style="max-width: 120px; max-height: 80px; border-radius: 3px; object-fit: cover;" />' +
            '<div style="flex: 1; min-width: 0;">' +
              '<div style="color: var(--wp-blue); font-weight: 500; margin-bottom: 4px;">' +
                WWICO('plus') + ' ' +
                WWSEO.i18n.usingFeaturedImage +
              '</div>' +
              '<div style="font-size: 11px; color: var(--wp-muted);">' +
                WWSEO.i18n.thisWillBeUsed +
              '</div>' +
            '</div>'
          );
        } else {
          // No image at all
          $preview.css({'background': 'var(--wp-warn-bg)', 'border-color': 'var(--wp-warn-line)'});
          $preview.html(
            WWICO('alert') + ' ' +
            WWSEO.i18n.noFeaturedImageSet
          );
        }
        $preview.show();
      }

      $('#wellweb-og-image-select').on('click', function(e){
        e.preventDefault();
        if( frame ){
          frame.open();
          return;
        }
        frame = wp.media({
          title: WWSEO.i18n.selectOgTwitterImage,
          button: { text: WWSEO.i18n.useThisImage },
          multiple: false
        });
        frame.on('select', function(){
          var attachment = frame.state().get('selection').first().toJSON();
          $id.val( attachment.id );
          $url.val( attachment.url ).trigger('change');

          var imgSrc = attachment.url;
          if( attachment && attachment.sizes ){
            var size = attachment.sizes.full || attachment.sizes.large || attachment.sizes.medium || attachment.sizes.thumbnail;
            if( size ){
              $w.val( size.width );
              $h.val( size.height );
              imgSrc = size.url || attachment.url;
            }
          }
          $('#wellweb-og-image-remove').show();

          // Update preview with new custom image
          updatePreview(attachment.url, imgSrc);
        });
        frame.open();
      });

      $('#wellweb-og-image-remove').on('click', function(e){
        e.preventDefault();
        $id.val('');
        $url.val('');
        $w.val('');
        $h.val('');
        $(this).hide();

        // Revert preview to featured image (or warning)
        updatePreview('');
      });

      // Dismiss control on the two stale-prone schema notices at the top of
      // the metabox. Click → fire-and-forget AJAX → hide the block. Server
      // clears the underlying state (transient or validation meta); a later
      // save_post / front-end render will reassert if the schema is still
      // malformed.
      var dismissNonce = WWSEO.nonces.dismissSchemaNotice;
      $(document).on('click', '.wellweb-seo-dismissible-notice .wellweb-seo-dismiss-notice', function(e){
        e.preventDefault();
        var $notice = $(this).closest('.wellweb-seo-dismissible-notice');
        var kind    = $notice.data('dismiss-kind');
        var postId  = parseInt( $notice.data('post-id'), 10 ) || 0;
        if ( ! postId || ! kind ) return;
        $notice.css({ opacity: 0.5, pointerEvents: 'none' });
        $.post( ajaxurl, {
          action:  'wellweb_seo_dismiss_schema_notice',
          nonce:   dismissNonce,
          post_id: postId,
          kind:    kind
        }).done(function(){
          $notice.closest('.wpds').slideUp(120, function(){ $(this).remove(); });
        }).fail(function(){
          $notice.css({ opacity: 1, pointerEvents: '' });
        });
      });

      // "Clear malformed schema" — destructive, so confirm first. Reuses
      // the dismiss-notice nonce since it gates the same per-post capability.
      $(document).on('click', '.wellweb-seo-clear-schema', function(e){
        e.preventDefault();
        var $btn   = $(this);
        var postId = parseInt( $btn.data('post-id'), 10 ) || 0;
        if ( ! postId ) return;
        if ( ! window.confirm(WWSEO.i18n.confirmRemoveSchema) ) {
          return;
        }
        $btn.prop('disabled', true);
        // Also wipe the hidden schema field on the page so an immediate
        // "Update" save doesn't write the stale value back.
        $('#wellweb-chatgpt-schema-field').val('');
        $.post( ajaxurl, {
          action:  'wellweb_seo_clear_chatgpt_schema',
          nonce:   dismissNonce,
          post_id: postId
        }).done(function(){
          // Remove both notices (transient one + validation one).
          $('.wellweb-seo-dismissible-notice').each(function(){
            $(this).closest('.wpds').slideUp(120, function(){ $(this).remove(); });
          });
        }).fail(function(){
          $btn.prop('disabled', false);
        });
      });

      // ── Review modal controller ───────────────────────────────────────
      //
      // Opens the schema-review modal, fetches a proposal via AJAX, renders
      // the side-by-side diff, and wires the three foot actions. The
      // proposed JSON is held in memory on the modal element so the Edit-
      // manually + Apply paths don't have to re-call the endpoint.
      var $reviewModal   = $('#wellweb-schema-review-modal');
      var $reviewLoading = $('#wellweb-schema-review-loading');
      var $reviewError   = $('#wellweb-schema-review-error');
      var $reviewContent = $('#wellweb-schema-review-content');
      var $tierBadge     = $('#wellweb-schema-review-tier-badge');
      var $summary       = $('#wellweb-schema-review-summary');
      var $beforePane    = $('#wellweb-schema-review-before');
      var $afterPane     = $('#wellweb-schema-review-after');
      var $applyBtn      = $('#wellweb-schema-review-apply');
      var $editBtn       = $('#wellweb-schema-review-edit-manually');
      var $errorMsg      = $('#wellweb-schema-review-error-msg');
      var currentPostId  = 0;
      var currentProposed = '';
      var currentTier    = '';

      // extra: more fields for the request, from whoever opened the modal
      // (an add-on asking for a different kind of proposal).
      function openReviewModal( postId, extra ) {
        currentPostId = postId;
        $reviewLoading.removeAttr('hidden');
        $reviewError.attr('hidden', true);
        $reviewContent.attr('hidden', true);
        $tierBadge.text('').removeClass('wpds-badge--ai wpds-badge--ghost');
        $applyBtn.prop('disabled', true);
        $editBtn.prop('disabled', true);
        $(document).trigger('wellweb:schemaReviewOpen');
        currentProposed = '';
        currentTier     = '';
        $reviewModal.removeAttr('hidden');
        $('body').addClass('wpds-modal-open');

        $.post( ajaxurl, $.extend( {}, extra || {}, {
          action:           'wellweb_seo_schema_get_proposed_fix',
          nonce:            dismissNonce,
          post_id:          postId
        } ) ).done(function( resp ){
          $reviewLoading.attr('hidden', true);
          if ( ! resp || ! resp.success ) {
            var msg = ( resp && resp.data && resp.data.message ) || WWSEO.i18n.failedToFetchA;
            renderError( msg );
            return;
          }
          renderProposal( resp.data );
        }).fail(function( xhr ){
          $reviewLoading.attr('hidden', true);
          var msg = ( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message )
            || WWSEO.i18n.failedToReachThe;
          renderError( msg );
        });
      }

      function renderError( message ) {
        $errorMsg.text( message );
        $reviewError.removeAttr('hidden');
      }

      function renderProposal( data ) {
        $reviewContent.removeAttr('hidden');
        $summary.text( data.summary || '' );

        // Tier badge: the server names the step that produced the proposal.
        $tierBadge
          .text( data.tier_label || ( data.tier === 'mechanical' ? WWSEO.i18n.mechanical : data.tier ) )
          .removeClass('wpds-badge--ai wpds-badge--ghost')
          .addClass('wpds-badge wpds-badge--ghost');
        currentTier = data.tier || 'mechanical';

        // Anything else in the modal (an add-on's own notes) reacts here.
        $(document).trigger('wellweb:schemaReviewProposal', [ data ]);

        // Render the diff. data.diff is a {stats, hunks[]} structure.
        // On accepted=false the server doesn't compute diff data; we still
        // render the current body on the left and leave the right empty.
        if ( data.accepted === false ) {
          renderError( data.summary || WWSEO.i18n.noFixProduced );
          renderSinglePane( $beforePane, ( data.current || '' ).split('\n'), 'same' );
          $afterPane.empty().append( $('<div class="row row--empty">').text( '—' ) );
          $('#wellweb-schema-review-stats').hide();
          return;
        }

        var diff = data.diff || { stats: {}, hunks: [] };
        var hunks = diff.hunks || [];
        renderHunks( diff );
        currentProposed = data.proposed || '';
        // If the proposed schema is textually identical to what's saved
        // (rare: a no-op repair, e.g. the schema already parses cleanly and
        // re-serialising produces the same bytes) there's nothing for the
        // user to apply. Disable Apply and surface the situation in the
        // summary line so they aren't stuck staring at two empty panes.
        if ( hunks.length === 0 ) {
          $applyBtn.prop('disabled', true);
          $editBtn.prop('disabled', currentProposed === '');
          $summary.text( WWSEO.i18n.yourSavedSchemaAlready );
          return;
        }
        $applyBtn.prop('disabled', false);
        $editBtn.prop('disabled', currentProposed === '');
      }

      // Hunk renderer — git-style: hunk header strip + paired rows with
      // -/+ prefix markers. Stats summary at the top counts changed rows
      // as 1 add + 1 remove because they're paired (removed, added)
      // underneath.
      function renderHunks( diff ) {
        $beforePane.empty();
        $afterPane.empty();

        var stats = diff.stats || {};
        var changed = parseInt( stats.changed || 0, 10 );
        var added   = parseInt( stats.added   || 0, 10 ) + changed;
        var removed = parseInt( stats.removed || 0, 10 ) + changed;
        var same    = parseInt( stats.same    || 0, 10 );
        var $stats = $('#wellweb-schema-review-stats').show();
        $stats.find('[data-stat="added"]').text( added );
        $stats.find('[data-stat="removed"]').text( removed );
        $stats.find('[data-stat="same"]').text( same );

        var hunks = diff.hunks || [];
        if ( hunks.length === 0 ) {
          // Identical schemas — shouldn't normally hit here (the modal
          // wouldn't have been opened), but be defensive.
          $beforePane.append( $('<div class="row row--empty">').text( WWSEO.i18n.noChanges ) );
          $afterPane.append( $('<div class="row row--empty">').text( '' ) );
          return;
        }

        hunks.forEach(function( hunk ){
          var leftHdr  = '@@ Lines ' + hunk.before_start + '-' + ( hunk.before_start + hunk.before_count - 1 ) + ' @@';
          var rightHdr = '@@ Lines ' + hunk.after_start  + '-' + ( hunk.after_start  + hunk.after_count  - 1 ) + ' @@';
          $beforePane.append( $('<div class="hunk-hdr">').text( leftHdr ) );
          $afterPane.append(  $('<div class="hunk-hdr">').text( rightHdr ) );

          hunk.rows.forEach(function( row ){
            var left   = row[0];
            var right  = row[1];
            var status = row[2];

            if ( status === 'changed' ) {
              $beforePane.append( $('<div class="row row--removed">').text( '- ' + ( left  === null ? '' : left  ) ) );
              $afterPane.append(  $('<div class="row row--added">').text(   '+ ' + ( right === null ? '' : right ) ) );
            } else if ( status === 'removed' ) {
              $beforePane.append( $('<div class="row row--removed">').text( '- ' + ( left  === null ? '' : left  ) ) );
              $afterPane.append(  $('<div class="row row--empty">').text(   '' ) );
            } else if ( status === 'added' ) {
              $beforePane.append( $('<div class="row row--empty">').text(   '' ) );
              $afterPane.append(  $('<div class="row row--added">').text(   '+ ' + ( right === null ? '' : right ) ) );
            } else { // same
              $beforePane.append( $('<div class="row">').text( '  ' + ( left  === null ? '' : left  ) ) );
              $afterPane.append(  $('<div class="row">').text( '  ' + ( right === null ? '' : right ) ) );
            }
          });
        });
      }

      function renderSinglePane( $pane, lines, status ) {
        $pane.empty();
        lines.forEach(function( line ){
          $pane.append( $('<div>').addClass( 'row row--' + status ).text( line ) );
        });
      }

      function closeReviewModal() {
        $reviewModal.attr('hidden', true);
        $('body').removeClass('wpds-modal-open');
        currentPostId   = 0;
        currentProposed = '';
        currentTier     = '';
      }

      // Click-target wiring.
      $(document).on('click', '.wellweb-seo-review-fix', function( e ){
        e.preventDefault();
        var postId = parseInt( $(this).data('post-id'), 10 ) || 0;
        if ( ! postId ) return;
        openReviewModal( postId, false );
      });

      $reviewModal.on('click', '[data-close]', function( e ){
        e.preventDefault();
        closeReviewModal();
      });

      $(document).on('click', '#wellweb-schema-review-discard', function( e ){
        e.preventDefault();
        closeReviewModal();
      });

      // Edit manually — load the proposed JSON into the existing schema
      // editor and let the user save through the normal Update flow.
      $(document).on('click', '#wellweb-schema-review-edit-manually', function( e ){
        e.preventDefault();
        if ( ! currentProposed ) return;
        $('#wellweb-chatgpt-modal-editor').val( currentProposed );
        closeReviewModal();
        $('#wellweb-chatgpt-modal').removeAttr('hidden');
        $('body').addClass('wpds-modal-open');
      });

      // Apply — server writes the proposed body, re-validates, and rolls
      // back automatically if the new value still doesn't validate. JS
      // handles three response branches: ok / reverted / generic failure.
      $(document).on('click', '#wellweb-schema-review-apply', function( e ){
        e.preventDefault();
        if ( ! currentPostId || ! currentProposed ) return;
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.post( ajaxurl, {
          action:   'wellweb_seo_schema_apply_fix',
          nonce:    dismissNonce,
          post_id:  currentPostId,
          proposed: currentProposed,
          tier:     currentTier
        }).done(function( resp ){
          // Server signals success only when the write + re-validation
          // both passed. Sync the in-page state without a reload:
          //   - update the hidden form input so a follow-up Update Post
          //     doesn't write the old body back from the form;
          //   - remove the validator + transient notices (they describe a
          //     state that no longer exists);
          //   - show a transient success line that fades after ~6s.
          $('#wellweb-chatgpt-schema-field').val( currentProposed );
          $('.wellweb-seo-dismissible-notice').each(function(){
            $(this).closest('.wpds').slideUp(120, function(){ $(this).remove(); });
          });
          var $ok = $(
            '<div class="wpds"><div class="wpds-notice wpds-notice--success" role="status">' +
              '<div style="flex:1;">' +
                '<span class="wpds-notice__title">' + WWSEO.i18n.schemaFixApplied + '</span> ' +
                ( ( resp && resp.data && resp.data.message ) ? $('<div>').text(resp.data.message).html() : '' ) +
              '</div>' +
            '</div></div>'
          );
          $('#wellweb-schema-block .wwsh-col').first().prepend( $ok );
          setTimeout(function(){ $ok.slideUp(160, function(){ $(this).remove(); }); }, 6000 );
          closeReviewModal();
        }).fail(function( xhr ){
          $btn.prop('disabled', false);
          var data = ( xhr && xhr.responseJSON && xhr.responseJSON.data ) || null;
          var msg  = ( data && data.message ) || WWSEO.i18n.applyFailed;

          // HTTP 422 = the server wrote then auto-rolled back. The post is
          // back to its previous state, but the user needs to know the
          // attempted fix didn't stick. Keep the modal open, show the
          // message inline, and surface the previous validation state so
          // the diff context stays meaningful.
          if ( xhr && xhr.status === 422 ) {
            renderError( msg );
            return;
          }
          renderError( msg );
        });
      });

      // GSC Re-inspect — delegated so the handler survives the AJAX-driven
      // card swap that follows a successful re-inspection. The response
      // payload includes `card_html` which the server output-buffered
      // around wellweb_seo_render_gsc_verdict_card(); we just replace the
      // wrapping .wellweb-gsc-verdict-wrap with it.
      var gscNonce = WWSEO.nonces.gscInspect;
      $(document).on('click', '#wellweb-gsc-reinspect', function( e ){
        e.preventDefault();
        var $btn  = $(this);
        var $stat = $('#wellweb-gsc-reinspect-status');
        var postId = parseInt( $btn.data('post-id'), 10 ) || 0;
        if ( ! postId ) return;
        $btn.prop('disabled', true);
        $stat.text(WWSEO.i18n.inspecting);
        $.post( ajaxurl, {
          action:  'wellweb_seo_gsc_inspect_one',
          nonce:   gscNonce,
          post_id: postId
        }).done(function( resp ){
          if ( ! resp || ! resp.success ) {
            var msg = ( resp && resp.data && resp.data.message ) || WWSEO.i18n.failed;
            $btn.prop('disabled', false);
            $stat.text( msg );
            return;
          }
          // Server returned the freshly-rendered card. Swap the wrapper
          // element with the new HTML — handlers stay bound because they
          // use $(document).on().
          if ( resp.data && resp.data.card_html ) {
            var $wrap = $btn.closest('.wellweb-gsc-verdict-wrap');
            if ( $wrap.length ) {
              $wrap.replaceWith( resp.data.card_html );
            } else {
              // Fallback if the wrapper class was missed: at least
              // surface the queued/updated state inline.
              $btn.prop('disabled', false);
              $stat.text( resp.data.queued
                ? WWSEO.i18n.queuedQuotaExhaustedWill
                : WWSEO.i18n.updated );
            }
          } else if ( resp.data && resp.data.queued ) {
            $btn.prop('disabled', false);
            $stat.text(WWSEO.i18n.queuedQuotaExhaustedWill);
          }
        }).fail(function( xhr ){
          $btn.prop('disabled', false);
          $stat.text( ( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message )
            || WWSEO.i18n.failed );
        });
      });

      // GSC Edit-manually — opens the existing schema editor modal.
      $(document).on('click', '#wellweb-gsc-fix-manual', function( e ){
        e.preventDefault();
        // The button this used to click — #wellweb-chatgpt-edit-current — had
        // no handler bound to it, so "Edit manually" clicked a control that
        // did nothing and the modal never opened. Target the ones the editor
        // actually listens on; -edit-manual is always rendered, -edit only
        // once a schema exists.
        var $open = $('#wellweb-chatgpt-edit-manual');
        if ( ! $open.length ) $open = $('#wellweb-chatgpt-edit');
        if ( $open.length ) {
          $open[0].click();
          $open[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else {
          $('#wellweb-gsc-fix-hint').text(WWSEO.i18n.schemaEditorNotAvailable);
        }
      });

      // Apply suggestion — single-shot mutation (truncate, set, reformat)
      // routed through the same apply flow as Apply fix, so the guardrails
      // (backup + revalidate + rollback) are uniform. The button carries
      // the suggested_fix payload as a JSON string in data-suggested-fix.
      $(document).on('click', '.wellweb-schema-apply-suggestion', function( e ){
        e.preventDefault();
        var $btn   = $(this);
        var postId = parseInt( $btn.data('post-id'), 10 ) || 0;
        var raw    = $btn.attr('data-suggested-fix') || '';
        if ( ! postId || ! raw ) return;
        $btn.prop('disabled', true);
        $.post( ajaxurl, {
          action:        'wellweb_seo_schema_apply_suggestion',
          nonce:         dismissNonce,
          post_id:       postId,
          suggested_fix: raw
        }).done(function(){
          // Quietly remove the row — its issue should no longer fire on the
          // next save_post / page reload.
          $btn.closest('.wellweb-schema-suggestion').slideUp(120, function(){ $(this).remove(); });
        }).fail(function( xhr ){
          $btn.prop('disabled', false);
          var msg = ( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message )
            || WWSEO.i18n.suggestionFailed;
          window.alert( msg );
        });
      });

      // The modal's public surface: open it for a post, with extra request
      // fields, and read which post it is showing.
      window.wellwebSchemaReview = {
        open: openReviewModal,
        currentPostId: function () { return currentPostId; }
      };
    })(jQuery);
