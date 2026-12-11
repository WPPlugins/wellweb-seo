/**
 * Home — the Undo buttons in Recent changes.
 *
 * The endpoint (wellweb_seo_bulk_undo) and the undo log predate this file;
 * the button on Home was rendered for two releases with nothing listening to
 * it, which reads as "the plugin is broken" rather than "unfinished". This is
 * the listener.
 *
 * No jQuery: two fetch calls do not need a library.
 */
(function () {
  'use strict';

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.wellweb-undo-run');
    if (!btn || typeof window.wellwebSeoHome === 'undefined' || btn.disabled) {
      return;
    }

    btn.disabled = true;

    var fd = new FormData();
    fd.append('action', 'wellweb_seo_bulk_undo');
    fd.append('nonce', window.wellwebSeoHome.nonce);
    fd.append('run_id', btn.getAttribute('data-run') || '');

    fetch(window.wellwebSeoHome.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: fd
    })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        // Success or failure, the answer lands in the row itself — no alert,
        // no toast that outlives the fact it reports.
        var note = document.createElement('span');
        note.className = 'wpds-muted';
        note.textContent = r && r.success
          ? window.wellwebSeoHome.undoneText
          : window.wellwebSeoHome.failedText;
        btn.replaceWith(note);
      })
      .catch(function () {
        // A network failure is retryable; a dead button is not.
        btn.disabled = false;
      });
  });
})();
