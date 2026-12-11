jQuery(function($){

  const container = $('#wellweb-seo-status-codes');
  const tbody = container.find('.status-codes-body');
  const addRow = container.find('.add-row');
  const settings = typeof wellwebSeoStatusCodesSettings !== 'undefined' ? wellwebSeoStatusCodesSettings : {};
  const homeUrl = settings.homeUrl || location.origin + '/';
  const siteHost = settings.siteHost || location.host;

  let isSaving = false;
  let saveTimeout = null;

  // Initialize
  populateEntries();
  updateCount();

  // ============================================================
  // Add Row
  // ============================================================

  container.on('input', '.add-url', function(){
    updateAddButtonState();

    const val = $(this).val().trim();
    if( val ) {
      checkDuplicateUrl( addRow.find('.--url'), normalizePath(val), null );
    }
  });

  function updateAddButtonState(){
    const urlVal = addRow.find('.add-url').val().trim();
    addRow.find('.btn-add').prop('disabled', !urlVal);
  }

  // Add new entry
  container.on('click', '.add-row .btn-add', function(e){
    e.preventDefault();

    const urlVal = normalizePath( addRow.find('.add-url').val() );
    const codeVal = addRow.find('.add-code').val();
    const noteVal = addRow.find('.add-note').val().trim();

    if( !urlVal ) return;

    if( isDuplicateUrl(urlVal, null) ) return;

    const row = createRow({
      index: 0,
      url: urlVal,
      code: codeVal,
      note: noteVal,
      modified: new Date().toISOString()
    });

    addRow.after(row);
    reindex();
    row.addClass('--highlight');

    // Clear inputs
    addRow.find('.add-url').val('');
    addRow.find('.add-note').val('');
    addRow.find('.btn-add').prop('disabled', true);
    addRow.find('.--url').removeClass('--duplicate');
    addRow.find('.duplicate-warning').remove();

    updateCount();
    saveAll();
  });

  // ============================================================
  // Bulk Paste
  // ============================================================

  container.on('click', '.bulk-add-btn', function(e){
    e.preventDefault();

    const textarea = container.find('.bulk-urls');
    const raw = textarea.val().trim();
    if( !raw ) return;

    const code = container.find('.bulk-code').val();
    const lines = raw.split('\n').map(function(l){ return l.trim(); }).filter(Boolean);
    let added = 0;

    lines.forEach(function(line){
      const path = normalizePath(line);
      if( !path || isDuplicateUrl(path, null) ) return;

      const row = createRow({
        index: 0,
        url: path,
        code: code,
        note: '',
        modified: new Date().toISOString()
      });

      addRow.after(row);
      added++;
    });

    if( added > 0 ) {
      reindex();
      updateCount();
      saveAll();
      textarea.val('');
    }
  });

  // ============================================================
  // Inline Editing
  // ============================================================

  // URL change
  container.on('blur', '.status-code-url', function(){
    const input = $(this);
    const row = input.closest('tr.status-code-row');
    const originalValue = input.data('original');
    const newPath = normalizePath(input.val());
    const originalPath = normalizePath(originalValue);

    if( newPath !== originalPath ) {
      if( isDuplicateUrl(newPath, row.data('index')) ) {
        input.val(originalValue);
        return;
      }
      input.data('original', input.val());
      updateModifiedDate(row);
      saveAll();
    }
  });

  // Code select change
  container.on('change', '.status-code-row .status-code-select', function(){
    const row = $(this).closest('tr.status-code-row');
    if( row.length ) {
      updateModifiedDate(row);
      saveAll();
    }
  });

  // Note change
  container.on('blur', '.status-code-note', function(){
    const input = $(this);
    const row = input.closest('tr.status-code-row');
    const original = input.data('original') || '';
    if( input.val().trim() !== original ) {
      input.data('original', input.val().trim());
      updateModifiedDate(row);
      saveAll();
    }
  });

  // ============================================================
  // Actions
  // ============================================================

  // Test URL
  container.on('click', '.btn-test', function(e){
    e.preventDefault();
    e.stopPropagation();
    const row = $(this).closest('tr.status-code-row');
    const path = normalizePath( row.find('.status-code-url').val() );
    if( path ) {
      window.open(location.protocol + '//' + siteHost + path, '_blank');
    }
  });

  // Delete - show inline confirmation
  container.on('click', '.btn-delete', function(e){
    e.preventDefault();
    e.stopPropagation();
    const actionsDiv = $(this).closest('.status-code-actions');
    actionsDiv.html(
      '<div class="delete-confirm">' +
        '<button type="button" class="btn-confirm-delete">Delete</button>' +
        '<button type="button" class="btn-cancel-delete">Cancel</button>' +
      '</div>'
    );
  });

  container.on('click', '.btn-confirm-delete', function(e){
    e.preventDefault();
    e.stopPropagation();
    const row = $(this).closest('tr.status-code-row');
    row.fadeOut(200, function(){
      $(this).remove();
      reindex();
      updateCount();
      saveAll();
    });
  });

  container.on('click', '.btn-cancel-delete', function(e){
    e.preventDefault();
    e.stopPropagation();
    const actionsDiv = $(this).closest('.status-code-actions');
    actionsDiv.html(
      '<button type="button" class="btn-test">test</button>' +
      '<button type="button" class="btn-delete">delete</button>'
    );
  });

  // ============================================================
  // AJAX Save
  // ============================================================

  function saveAll(){
    if( saveTimeout ) clearTimeout(saveTimeout);
    saveTimeout = setTimeout(doSave, 300);
  }

  function doSave(){
    if( isSaving ) {
      saveTimeout = setTimeout(doSave, 500);
      return;
    }

    isSaving = true;

    const entries = [];
    tbody.find('tr.status-code-row').each(function(){
      const row = $(this);
      const url = normalizePath( row.find('.status-code-url').val() );
      const code = row.find('.status-code-select').val();
      if( !url ) return true;

      entries.push({
        url: url,
        code: code,
        note: row.find('.status-code-note').val() || '',
        modified: row.find('.status-code-modified-value').val() || null
      });
    });

    // Reverse for storage (oldest first)
    entries.reverse();

    showSaveStatus('saving');

    $.ajax({
      url: settings.ajaxUrl,
      type: 'POST',
      data: {
        action: 'wellweb_status_codes_save_all',
        nonce: settings.nonce,
        entries: JSON.stringify(entries)
      },
      success: function(response){
        isSaving = false;
        if( response.success ) {
          showSaveStatus('saved');
        } else {
          showSaveStatus('error', response.data?.message || 'Save failed');
        }
      },
      error: function(xhr, status, error){
        isSaving = false;
        showSaveStatus('error', error || 'Network error');
      }
    });
  }

  function showSaveStatus(status, message){
    const summary = container.find('.status-codes-summary');
    summary.find('.save-status').remove();

    if( status === 'saving' ) {
      summary.append('<span class="save-status ww-status-indicator --saving">Saving...</span>');
    } else if( status === 'saved' ) {
      summary.append('<span class="save-status ww-status-indicator --saved">Saved</span>');
      setTimeout(function(){
        summary.find('.save-status').fadeOut(300, function(){ $(this).remove(); });
      }, 2000);
    } else if( status === 'error' ) {
      summary.append('<span class="save-status ww-status-indicator --error">Error: ' + (message || 'Failed') + '</span>');
    }
  }

  // ============================================================
  // Helpers
  // ============================================================

  function populateEntries(){
    if( typeof wellwebSeoStatusCodes === 'undefined' || !wellwebSeoStatusCodes.length ) return;

    for( let i = 0; i < wellwebSeoStatusCodes.length; i++ ) {
      const item = wellwebSeoStatusCodes[i];
      if( !item.url ) continue;

      const row = createRow({
        index: i,
        url: item.url,
        code: item.code || '410',
        note: item.note || '',
        modified: item.modified || null
      });
      tbody.append(row);
    }
  }

  function createRow(data){
    const row = $('<tr></tr>').addClass('status-code-row').attr('data-index', data.index);

    // URL
    const urlTd = $('<td></td>').addClass('--url');
    urlTd.append(
      $('<input>').attr({ type: 'text', placeholder: homeUrl + 'example-page' })
        .addClass('status-code-url')
        .val( pathToUrl(data.url) )
        .data('original', pathToUrl(data.url))
    );
    row.append(urlTd);

    // Code
    const codeTd = $('<td></td>').addClass('--code');
    const codeSelect = $('<select></select>').addClass('status-code-select');
    codeSelect.append( $('<option>').val('410').text('410 Gone') );
    codeSelect.append( $('<option>').val('404').text('404 Not Found') );
    codeSelect.append( $('<option>').val('451').text('451 Legal') );
    codeSelect.append( $('<option>').val('503').text('503 Unavailable') );
    codeSelect.val(String(data.code));
    codeTd.append(codeSelect);
    row.append(codeTd);

    // Note
    const noteTd = $('<td></td>').addClass('--note');
    noteTd.append(
      $('<input>').attr({ type: 'text', placeholder: 'Optional note...' })
        .addClass('status-code-note')
        .val(data.note || '')
        .data('original', data.note || '')
    );
    row.append(noteTd);

    // Modified
    const modTd = $('<td></td>').addClass('--modified');
    const modSpan = $('<span></span>').addClass('status-code-modified');
    modSpan.append(
      $('<input>').attr('type', 'hidden').addClass('status-code-modified-value').val(data.modified || '')
    );
    if( data.modified ) {
      modSpan.append( document.createTextNode( formatRelativeDate(data.modified) ) );
    } else {
      modSpan.addClass('--never').append( document.createTextNode('-') );
    }
    modTd.append(modSpan);
    row.append(modTd);

    // Actions
    const actTd = $('<td></td>').addClass('--actions');
    const actDiv = $('<div></div>').addClass('status-code-actions');
    actDiv.append( $('<button>').attr('type', 'button').addClass('btn-test').text('test') );
    actDiv.append( $('<button>').attr('type', 'button').addClass('btn-delete').text('delete') );
    actTd.append(actDiv);
    row.append(actTd);

    return row;
  }

  function updateModifiedDate(row){
    const now = new Date().toISOString();
    const span = row.find('.status-code-modified');
    span.find('.status-code-modified-value').val(now);
    span.removeClass('--never');
    span.contents().filter(function(){ return this.nodeType === 3; }).remove();
    span.append( document.createTextNode( formatRelativeDate(now) ) );
  }

  function reindex(){
    tbody.find('tr.status-code-row').each(function(i){
      $(this).attr('data-index', i);
    });
  }

  function updateCount(){
    const count = tbody.find('tr.status-code-row').length;
    container.find('.status-codes-count').text(count);
  }

  function urlToPath(url){
    if( !url ) return '';
    url = url.trim();
    if( url.startsWith('/') ) return url;
    try {
      const u = new URL(url);
      return u.pathname + u.search + u.hash;
    } catch(e) {
      if( !url.startsWith('/') ) url = '/' + url;
      return url;
    }
  }

  function pathToUrl(path){
    if( !path ) return '';
    path = path.trim();
    if( path.startsWith('http://') || path.startsWith('https://') ) return path;
    if( !path.startsWith('/') ) path = '/' + path;
    return homeUrl.replace(/\/$/, '') + path;
  }

  function normalizePath(input){
    return urlToPath(input);
  }

  function isDuplicateUrl(path, excludeIndex){
    let found = false;
    tbody.find('tr.status-code-row').each(function(){
      const row = $(this);
      if( excludeIndex !== null && row.data('index') === excludeIndex ) return true;
      if( normalizePath(row.find('.status-code-url').val()) === path ) {
        found = true;
        return false;
      }
    });
    return found;
  }

  function checkDuplicateUrl(wrapper, path, excludeIndex){
    wrapper.find('.duplicate-warning').remove();
    wrapper.removeClass('--duplicate');
    if( path && isDuplicateUrl(path, excludeIndex) ) {
      wrapper.addClass('--duplicate');
      wrapper.append(
        $('<div></div>').addClass('duplicate-warning').text('This URL already has a status code')
      );
    }
  }

  function formatRelativeDate(dateStr){
    if( !dateStr ) return '-';
    const date = new Date(dateStr);
    const now = new Date();
    const diffMs = now - date;
    const diffDays = Math.floor(diffMs / (1000 * 60 * 60 * 24));
    if( diffDays === 0 ) return 'Today';
    if( diffDays === 1 ) return 'Yesterday';
    if( diffDays < 7 ) return diffDays + 'd ago';
    if( diffDays < 30 ) return Math.floor(diffDays / 7) + 'w ago';
    if( diffDays < 365 ) return Math.floor(diffDays / 30) + 'mo ago';
    return date.toLocaleDateString();
  }

});
