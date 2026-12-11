/**
 * Bulk titles & descriptions — sweep, preview, apply and undo.
 *
 * Was an inline <script> in includes/options-bulk.php, the largest of the three
 * on that screen. Enqueued now, for the WordPress.org rule that JS go through
 * the enqueue system.
 *
 * All twenty interpolated values — a nonce and nineteen translated strings —
 * arrive as `wellwebSeoBulkMeta`. They were written into the tag through
 * esc_js() and into single-quoted JS literals, which is correct escaping but
 * fragile: one apostrophe in a translated string, in any locale, and the page
 * stops parsing. As JSON they cannot break anything.
 */
(function(){
  var WWSEO = window.wellwebSeoBulkMeta || { i18n: {} };
  var nonce  = WWSEO.nonce;
  var btn    = document.getElementById('ww-bulk-start');
  var status = document.getElementById('ww-bulk-status');
  var wrap   = document.getElementById('ww-bulk-progress-wrap');
  var bar    = document.getElementById('ww-bulk-progress-bar');
  var text   = document.getElementById('ww-bulk-progress-text');
  var log    = document.getElementById('ww-bulk-log');
  var after  = document.getElementById('ww-bulk-after');
  var review = document.getElementById('ww-bulk-review');
  // Sources other than the built-in formula sweep are registered by add-ons
  // on window.wellwebSeoBulkSources, keyed 'meta:<radio value>':
  //   { action, extend(formData), delay, barClass }
  // Rows that belong to one source carry data-ww-bulk-source="<radio value>".
  function sourceDef(value){
    var all = window.wellwebSeoBulkSources || {};
    return all['meta:' + value] || null;
  }

  var formulaNote = document.getElementById('ww-bulk-formula-note');
  document.querySelectorAll('input[name="ww-bulk-source"]').forEach(function(r){
    r.addEventListener('change', function(){
      if (!r.checked) { return; }
      document.querySelectorAll('[data-ww-bulk-source]').forEach(function(row){
        row.style.display = row.getAttribute('data-ww-bulk-source') === r.value ? '' : 'none';
      });
      // The "Formula mode writes titles only" note is about the formula sweep.
      if (formulaNote) formulaNote.style.display = r.value === 'formula' ? '' : 'none';
      var def = sourceDef(r.value);
      bar.className = 'wpds-progress__bar' + (def && def.barClass ? ' ' + def.barClass : '');
    });
  });

  function appendLog(line){
    log.style.display = '';
    log.textContent += line + '\n';
    log.scrollTop = log.scrollHeight;
  }

  function escHtml(s){ return String(s).replace(/[&<>"]/g, function(c){ return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'})[c]; }); }

  var session = { run_id: '', dry_run: false, totals: { processed:0, total:0, applied:0, skipped:0 } };

  function showLiveDoneNotice(){
    var t = session.totals;
    after.style.display = '';
    after.innerHTML =
      '<div class="wpds-notice wpds-notice--success">' +
        '<div style="flex:1;">' +
          '<div class="wpds-notice__title">' + WWSEO.i18n.sweepComplete + '</div>' +
          WWSEO.i18n.wrote + ' ' + t.applied + ' ' + WWSEO.i18n.itemsSkipped + ' ' + t.skipped + '.' +
        '</div>' +
        '<button type="button" class="wpds-btn wpds-btn--ghost wpds-btn--sm" id="ww-bulk-undo">' + WWSEO.i18n.undoThisRun + '</button> ' +
        '<button type="button" class="wpds-btn wpds-btn--secondary wpds-btn--sm" id="ww-bulk-keep">' + WWSEO.i18n.keep + '</button>' +
      '</div>';
    document.getElementById('ww-bulk-undo').addEventListener('click', function(){
      if( !confirm(WWSEO.i18n.restoreTheValuesThese) ) return;
      var fd = new FormData(); fd.append('action','wellweb_seo_bulk_undo'); fd.append('nonce',nonce); fd.append('run_id',session.run_id);
      fetch(ajaxurl,{method:'POST',credentials:'same-origin',body:fd}).then(function(r){return r.json();}).then(function(j){
        if( j && j.success ){
          after.innerHTML = '<div class="wpds-notice wpds-notice--info">' + WWSEO.i18n.restored + ' ' + j.data.restored + ', ' + WWSEO.i18n.skippedEditedAfterRun + ' ' + j.data.skipped + '.</div>';
        } else {
          alert((j && j.data && j.data.message) || 'Undo failed');
        }
      });
    });
    document.getElementById('ww-bulk-keep').addEventListener('click', function(){ after.style.display = 'none'; });
  }

  function loadDryrunReview(){
    var fd = new FormData(); fd.append('action','wellweb_seo_bulk_dryrun_list'); fd.append('nonce',nonce); fd.append('run_id',session.run_id);
    fetch(ajaxurl,{method:'POST',credentials:'same-origin',body:fd}).then(function(r){return r.json();}).then(function(j){
      if( !j || !j.success ){ alert('Could not load preview'); return; }
      var rows = j.data.items.map(function(it){
        return '<tr>' +
          '<td><label class="wpds-check"><input type="checkbox" class="ww-dr-row" data-idx="' + it.idx + '" checked /></label></td>' +
          '<td><strong>#' + it.post_id + '</strong> ' + escHtml(it.post_title) + '<div style="font-size:11px;color:var(--wp-muted);font-family:var(--wp-mono);">' + escHtml(it.field) + '</div></td>' +
          '<td><code style="display:block;color:var(--wp-muted);font-size:11px;">' + escHtml(it.before || '— empty —') + '</code></td>' +
          '<td><code style="display:block;color:var(--wp-purple);font-size:11px;">' + escHtml(it.after) + '</code></td>' +
        '</tr>';
      }).join('');
      review.style.display = '';
      review.innerHTML =
        '<div class="wpds-card wpds-card--ai">' +
          '<div class="wpds-card__head">' +
            '<div class="wpds-card__title"><span aria-hidden="true">✨</span> ' + WWSEO.i18n.previewReviewAndApply + '</div>' +
            '<div class="wpds-card__sub">' + j.data.items.length + ' ' + WWSEO.i18n.proposedChanges + '</div>' +
            '<div class="wpds-card__meta">' +
              '<button type="button" class="wpds-btn wpds-btn--ghost wpds-btn--sm" id="ww-dr-toggle-all">' + WWSEO.i18n.toggleAll + '</button>' +
            '</div>' +
          '</div>' +
          '<div class="wpds-card__body" style="padding:0;">' +
            '<table class="wpds-tbl" style="border:0;border-radius:0;box-shadow:none;">' +
              '<thead><tr><th style="width:40px;"></th><th>' + WWSEO.i18n.post + '</th><th style="width:30%;">' + WWSEO.i18n.before + '</th><th style="width:30%;">' + WWSEO.i18n.after + '</th></tr></thead>' +
              '<tbody>' + rows + '</tbody>' +
            '</table>' +
          '</div>' +
          '<div class="wpds-card__foot">' +
            '<button type="button" class="wpds-btn" id="ww-dr-apply">' + WWSEO.i18n.applyChecked + '</button>' +
            '<button type="button" class="wpds-btn wpds-btn--ghost" id="ww-dr-discard">' + WWSEO.i18n.discardPreview + '</button>' +
          '</div>' +
        '</div>';

      document.getElementById('ww-dr-toggle-all').addEventListener('click', function(){
        var boxes = review.querySelectorAll('.ww-dr-row');
        var allChecked = Array.prototype.every.call(boxes, function(b){ return b.checked; });
        boxes.forEach(function(b){ b.checked = !allChecked; });
      });
      document.getElementById('ww-dr-apply').addEventListener('click', function(){
        var fd = new FormData(); fd.append('action','wellweb_seo_bulk_apply_dryrun'); fd.append('nonce',nonce); fd.append('run_id',session.run_id);
        review.querySelectorAll('.ww-dr-row:checked').forEach(function(b){ fd.append('idx[]', b.dataset.idx); });
        fetch(ajaxurl,{method:'POST',credentials:'same-origin',body:fd}).then(function(r){return r.json();}).then(function(j2){
          if( !j2 || !j2.success ){ alert((j2 && j2.data && j2.data.message) || 'Apply failed'); return; }
          session.run_id = j2.data.run_id;
          session.totals.applied = j2.data.applied;
          session.totals.skipped = 0;
          review.style.display = 'none';
          review.innerHTML = '';
          showLiveDoneNotice();
        });
      });
      document.getElementById('ww-dr-discard').addEventListener('click', function(){
        review.style.display = 'none';
        review.innerHTML = '';
      });
    });
  }

  function step(offset){
    var source = document.querySelector('input[name="ww-bulk-source"]:checked').value;
    var fd = new FormData();
    fd.append('nonce', nonce);
    fd.append('post_type', document.getElementById('ww-bulk-post-type').value);
    fd.append('only_empty', document.getElementById('ww-bulk-only-empty').checked ? '1' : '');
    fd.append('offset', offset);
    if( session.run_id ) fd.append('run_id', session.run_id);
    if( session.dry_run ) fd.append('dry_run', '1');

    var def = source === 'formula' ? null : sourceDef(source);
    if( def ){
      fd.append('action', def.action);
      if( typeof def.extend === 'function' ) def.extend(fd);
    } else {
      fd.append('action', 'wellweb_seo_bulk_titles');
      fd.append('batch_size', 25);
    }

    fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function(r){ return r.json(); })
      .then(function(json){
        if( !json || !json.success ){
          btn.disabled = false; btn.removeAttribute('aria-busy');
          status.textContent = (json && json.data && json.data.message) || 'Failed';
          return;
        }
        var d = json.data;
        session.run_id = d.run_id;
        session.totals.processed += d.processed;
        session.totals.total = d.total;
        session.totals.applied += (d.applied || 0) + (d.applied_title || 0) + (d.applied_desc || 0);
        session.totals.skipped += (d.skipped || 0);

        if( d.log ) appendLog(d.log);

        var pct = session.totals.total ? Math.min(100, Math.round( session.totals.processed / session.totals.total * 100 )) : 100;
        bar.style.width = pct + '%';
        text.textContent = session.totals.processed + ' / ' + session.totals.total + '  ·  applied ' + session.totals.applied + '  ·  skipped ' + session.totals.skipped;

        if( d.done ){
          btn.disabled = false; btn.removeAttribute('aria-busy');
          status.textContent = session.dry_run ? WWSEO.i18n.previewReady : WWSEO.i18n.done;
          if( session.dry_run ){
            loadDryrunReview();
          } else if( session.totals.applied > 0 ) {
            showLiveDoneNotice();
          }
        } else {
          setTimeout(function(){ step(d.next); }, def && def.delay ? def.delay : 0);
        }
      })
      .catch(function(err){ btn.disabled = false; btn.removeAttribute('aria-busy'); status.textContent = err.message; });
  }

  // Unticking "only empty" replaces titles people wrote by hand, so that
  // one case asks first. A preview writes nothing and needs no question.
  function confirmOverwrite(next){
    var dialog = window.WellWebSEO && window.WellWebSEO.dialog;
    if( dialog && dialog.confirm ){
      dialog.confirm(WWSEO.i18n.confirmOverwrite, { title: WWSEO.i18n.confirmOverwriteTitle, okLabel: WWSEO.i18n.overwrite, destructive: true })
        .then(function(ok){ if( ok ) next(); });
    } else if( window.confirm(WWSEO.i18n.confirmOverwrite) ){
      next();
    }
  }

  btn.addEventListener('click', function(){
    var overwrites = !document.getElementById('ww-bulk-only-empty').checked
      && !document.getElementById('ww-bulk-dryrun').checked;
    if( overwrites ){ confirmOverwrite(start); } else { start(); }
  });

  function start(){
    btn.disabled = true;
    btn.setAttribute('aria-busy', 'true'); // screen-reader cue: long-running op
    status.textContent = WWSEO.i18n.running;
    wrap.style.display = '';
    bar.style.width = '0%';
    log.textContent = '';
    log.style.display = 'none';
    after.style.display = 'none'; after.innerHTML = '';
    review.style.display = 'none'; review.innerHTML = '';
    session = { run_id: '', dry_run: !!document.getElementById('ww-bulk-dryrun').checked, totals: { processed:0, total:0, applied:0, skipped:0 } };
    step(0);
  }
})();
