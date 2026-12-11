/**
 * Bulk image alt text — the run/preview controls and their progress poll.
 *
 * Was an inline <script> in includes/options-bulk.php. Enqueued now, for the
 * WordPress.org rule that JS go through the enqueue system.
 *
 * The eight values it used to interpolate — a nonce and seven translated
 * strings — arrive as `wellwebSeoBulkAlt`. They were previously written through
 * esc_js() into single-quoted JS literals, which works but puts translator
 * text inside a quoted string where one stray apostrophe in a locale file
 * breaks the page; passed as JSON they cannot.
 */
(function(){
  var WWSEO = window.wellwebSeoBulkAlt || { i18n: {} };
  var nonce  = WWSEO.nonce;
  var btn    = document.getElementById('ww-alt-start');
  var previewBtn = document.getElementById('ww-alt-preview');
  var status = document.getElementById('ww-alt-status');
  var wrap   = document.getElementById('ww-alt-progress-wrap');
  var bar    = document.getElementById('ww-alt-progress-bar');
  var text   = document.getElementById('ww-alt-progress-text');
  var log    = document.getElementById('ww-alt-log');
  var fmRow  = document.getElementById('ww-alt-formula-row');

  // Sources other than the formula are registered by add-ons on
  // window.wellwebSeoBulkSources, keyed 'alt:<radio value>':
  //   { action, extend(formData), delay }
  // Rows that belong to one source carry data-ww-alt-source="<radio value>".
  function sourceDef(value){
    var all = window.wellwebSeoBulkSources || {};
    return all['alt:' + value] || null;
  }

  document.querySelectorAll('input[name="ww-alt-source"]').forEach(function(r){
    r.addEventListener('change', function(){
      if (!r.checked) { return; }
      document.querySelectorAll('[data-ww-alt-source]').forEach(function(row){
        row.style.display = row.getAttribute('data-ww-alt-source') === r.value ? '' : 'none';
      });
      fmRow.style.display = r.value === 'formula' ? '' : 'none';
    });
  });

  // Inline-save the formula via wp_options REST? Use admin-ajax write.
  var saveBtn    = document.getElementById('ww-alt-formula-save');
  var saveStatus = document.getElementById('ww-alt-formula-save-status');
  saveBtn.addEventListener('click', function(){
    saveStatus.textContent = WWSEO.i18n.saving;
    var fd = new FormData();
    fd.append('action', 'wellweb_seo_bulk_alt_save_formula');
    fd.append('nonce', nonce);
    fd.append('formula', document.getElementById('ww-alt-formula').value);
    fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function(r){ return r.json(); })
      .then(function(j){ saveStatus.textContent = (j && j.success) ? WWSEO.i18n.saved : 'Failed'; })
      .catch(function(err){ saveStatus.textContent = err.message; });
  });

  function appendLog(line){ log.style.display = ''; log.textContent += line + '\n'; log.scrollTop = log.scrollHeight; }

  var totals = { processed: 0, total: 0, applied: 0, skipped: 0 };
  // Preview mode: dry-run the first few images so nothing is written until
  // the operator likes what they see. Null when running for real.
  var previewLimit = null;
  var previewRunId = '';

  function step(offset){
    var source = document.querySelector('input[name="ww-alt-source"]:checked').value;
    var fd = new FormData();
    fd.append('nonce', nonce);
    fd.append('only_empty', document.getElementById('ww-alt-only-empty').checked ? '1' : '');
    fd.append('offset', offset);
    if( previewLimit !== null ){
      fd.append('dry_run', '1');
      if( previewRunId ){ fd.append('run_id', previewRunId); }
    }

    var def = source === 'formula' ? null : sourceDef(source);
    if( def ){
      fd.append('action', def.action);
      if( typeof def.extend === 'function' ) def.extend(fd);
    } else {
      fd.append('action', 'wellweb_seo_bulk_alt_formula');
      fd.append('batch_size', previewLimit !== null ? previewLimit : 25);
    }

    fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function(r){ return r.json(); })
      .then(function(json){
        if( !json || !json.success ){ btn.disabled = false; btn.removeAttribute('aria-busy'); status.textContent = (json && json.data && json.data.message) || 'Failed'; return; }
        var d = json.data;
        totals.processed += d.processed; totals.total = d.total;
        totals.applied += (d.applied || 0); totals.skipped += (d.skipped || 0);
        if( d.log ) appendLog(d.log);

        if( d.run_id ){ previewRunId = d.run_id; }

        var denominator = (previewLimit !== null) ? Math.min(previewLimit, totals.total || previewLimit) : totals.total;
        var pct = denominator ? Math.min(100, Math.round( totals.processed / denominator * 100 )) : 100;
        bar.style.width = pct + '%';
        text.textContent = totals.processed + ' / ' + denominator + '  ·  applied ' + totals.applied + '  ·  skipped ' + totals.skipped
          + (previewLimit !== null ? '  ·  ' + WWSEO.i18n.previewNote : '');

        var reachedPreviewLimit = (previewLimit !== null && totals.processed >= previewLimit);
        if( d.done || reachedPreviewLimit ){
          finish(reachedPreviewLimit && !d.done);
        } else {
          setTimeout(function(){ step(d.next); }, def && def.delay ? def.delay : 0);
        }
      })
      .catch(function(err){ btn.disabled = false; previewBtn.disabled = false; btn.removeAttribute('aria-busy'); status.textContent = err.message; });
  }

  function finish(wasPreview){
    btn.disabled = false; previewBtn.disabled = false;
    btn.removeAttribute('aria-busy'); previewBtn.removeAttribute('aria-busy');
    status.textContent = wasPreview || previewLimit !== null
      ? WWSEO.i18n.previewDone
      : WWSEO.i18n.done;
  }

  function run(limit){
    previewLimit = limit;
    previewRunId = '';
    btn.disabled = true; previewBtn.disabled = true;
    // screen-reader cue: long-running op
    (limit === null ? btn : previewBtn).setAttribute('aria-busy', 'true');
    status.textContent = limit === null
      ? WWSEO.i18n.running
      : WWSEO.i18n.previewing;
    wrap.style.display = '';
    bar.style.width = '0%';
    log.textContent = ''; log.style.display = 'none';
    totals = { processed: 0, total: 0, applied: 0, skipped: 0 };
    step(0);
  }

  // Unticking "only empty" replaces alt text people wrote by hand, so that
  // one case asks first. The preview writes nothing and needs no question.
  btn.addEventListener('click', function(){
    if( document.getElementById('ww-alt-only-empty').checked ){ run(null); return; }
    var dialog = window.WellWebSEO && window.WellWebSEO.dialog;
    if( dialog && dialog.confirm ){
      dialog.confirm(WWSEO.i18n.confirmOverwrite, { title: WWSEO.i18n.confirmOverwriteTitle, okLabel: WWSEO.i18n.overwrite, destructive: true })
        .then(function(ok){ if( ok ) run(null); });
    } else if( window.confirm(WWSEO.i18n.confirmOverwrite) ){
      run(null);
    }
  });
  previewBtn.addEventListener('click', function(){ run(5); });
})();
