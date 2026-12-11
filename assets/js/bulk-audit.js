/**
 * Image audit — the scan control, its progress poll, and the results table.
 *
 * Was an inline <script> in includes/options-bulk.php. Enqueued now.
 *
 * Twelve interpolated values, in two different shapes: eight written through
 * esc_js() into quoted JS literals, and four through wp_json_encode() unquoted.
 * Both are gone; everything arrives as `wellwebSeoBulkAudit`.
 */
  (function(){
var WWSEO = window.wellwebSeoBulkAudit || { i18n: {} };
var startBtn  = document.getElementById('ww-audit-start');
var cancelBtn = document.getElementById('ww-audit-cancel');
var checkHttp = document.getElementById('ww-audit-check-http');
var statusEl  = document.getElementById('ww-audit-status');
var resultsEl = document.getElementById('ww-audit-results');
var tbody     = document.getElementById('ww-audit-tbody');
var countEl   = document.getElementById('ww-audit-count');

var nonce   = WWSEO.nonce;
var ajaxurl = WWSEO.ajaxUrl;
var cancelled = false;
var totalOffenders = 0;

var verdictLabel = {
  missing_internal: WWSEO.i18n.notInMediaLibrary,
  broken_external:  WWSEO.i18n.externalXxXx
};

function escHtml(s){ var d=document.createElement('div'); d.appendChild(document.createTextNode(s == null ? '' : String(s))); return d.innerHTML; }

function renderOffenders(list) {
  list.forEach(function(o){
    totalOffenders++;
    var tr = document.createElement('tr');

    var tdPost = document.createElement('td');
    tdPost.innerHTML = '<strong>' + escHtml(o.title || '(no title)') + '</strong><br>'
      + '<span style="color: var(--wp-muted, #666); font-size: 11px;">#' + o.post_id + '</span>';
    tr.appendChild(tdPost);

    var tdImgs = document.createElement('td');
    var ul = document.createElement('ul');
    ul.style.margin = '0';
    ul.style.padding = '0 0 0 16px';
    o.bad.forEach(function(b){
      var li = document.createElement('li');
      li.style.fontSize = '12px';
      li.style.wordBreak = 'break-all';
      li.innerHTML = '<code>' + escHtml(b.src) + '</code> '
        + '<span class="wpds-badge wpds-badge--warn" style="margin-inline-start: 6px;">'
        + escHtml(verdictLabel[b.verdict] || b.verdict) + '</span>';
      ul.appendChild(li);
    });
    tdImgs.appendChild(ul);
    tr.appendChild(tdImgs);

    var tdAct = document.createElement('td');
    var actions = '';
    if (o.edit) actions += '<a href="' + escHtml(o.edit) + '" class="button button-small" target="_blank">'
      + WWSEO.i18n.edit + '</a> ';
    if (o.view) actions += '<a href="' + escHtml(o.view) + '" class="button button-small" target="_blank">'
      + WWSEO.i18n.view + '</a>';
    tdAct.innerHTML = actions;
    tr.appendChild(tdAct);

    tbody.appendChild(tr);
  });
  countEl.textContent = totalOffenders;
  if (totalOffenders > 0) resultsEl.style.display = '';
}

function step(offset, totalSoFar) {
  if (cancelled) return;
  statusEl.innerHTML = '<span class="dashicons dashicons-update ww-spin" style="vertical-align: middle;"></span> '
    + WWSEO.i18n.scanning + ' '
    + (totalSoFar ? ('(' + Math.min(offset, totalSoFar) + ' / ' + totalSoFar + ')') : '');

  var fd = new FormData();
  fd.append('action', 'wellweb_seo_audit_broken_images');
  fd.append('nonce', nonce);
  fd.append('offset', String(offset));
  fd.append('batch', '25');
  if (checkHttp.checked) fd.append('check_http', '1');

  fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
    .then(function(r){ return r.json(); })
    .then(function(json){
      if (cancelled) return;
      if (!json || !json.success) {
        statusEl.innerHTML = '<span style="color: var(--wp-error, #b00);">'
          + WWSEO.i18n.scanFailed + ' '
          + escHtml((json && json.data) || '') + '</span>';
        startBtn.disabled = false;
        cancelBtn.style.display = 'none';
        return;
      }
      if (json.data.offenders && json.data.offenders.length) {
        renderOffenders(json.data.offenders);
      }
      if (json.data.done) {
        statusEl.innerHTML = '<span class="dashicons dashicons-yes" style="color: var(--wp-success, #46b450); vertical-align: middle;"></span> '
          + WWSEO.i18n.scanComplete + ' '
          + totalOffenders + ' ' + WWSEO.i18n.postSFlagged;
        startBtn.disabled = false;
        cancelBtn.style.display = 'none';
        return;
      }
      step(json.data.next, json.data.total);
    })
    .catch(function(){
      statusEl.innerHTML = '<span style="color: var(--wp-error, #b00);">'
        + WWSEO.i18n.networkError + '</span>';
      startBtn.disabled = false;
      cancelBtn.style.display = 'none';
    });
}

startBtn.addEventListener('click', function(){
  cancelled = false;
  totalOffenders = 0;
  tbody.innerHTML = '';
  countEl.textContent = '0';
  resultsEl.style.display = 'none';
  startBtn.disabled = true;
  cancelBtn.style.display = '';
  step(0, 0);
});

cancelBtn.addEventListener('click', function(){
  cancelled = true;
  cancelBtn.style.display = 'none';
  startBtn.disabled = false;
  statusEl.innerHTML = WWSEO.i18n.scanCancelled;
});
  })();
