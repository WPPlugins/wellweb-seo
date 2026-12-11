jQuery(function(){

  const container = jQuery('#wellweb-seo-redirect-static');
  const tbody = container.find('.redirect-body');
  const addRow = container.find('.add-row');
  const siteHost = typeof wellwebSeoSiteHost !== 'undefined' ? wellwebSeoSiteHost : location.host;
  const homeUrl = typeof wellwebSeoHomeUrl !== 'undefined' ? wellwebSeoHomeUrl : location.origin + '/';

  // Saving state
  let isSaving = false;
  let saveTimeout = null;

  // Initialize
  populateRedirects();
  updateRedirectCount();

  // ============================================================
  // Add Row functionality
  // ============================================================

  // Enable/disable add button based on input
  container.on('input change', '.add-from', function(){
    updateAddButtonState();

    // Check for duplicates
    const fromVal = addRow.find('.add-from').val().trim();
    if( fromVal ) {
      checkDuplicatePath( addRow.find('.--from'), normalizePath(fromVal), null );
    }
  });

  // When target is selected in add row, show the display
  container.on('change', '.add-row .add-to', function(){
    const toVal = addRow.find('.add-to').val();
    const targetType = addRow.find('.add-target-type').val() || 'url';
    const targetTitle = addRow.find('.add-target-title').val() || toVal;

    if( toVal ) {
      // Update and show the target display
      const display = addRow.find('.add-target-display');
      display.find('.badge').text(targetType);
      display.find('.title').text(targetTitle);
      display.show();

      // Hide the search wrapper
      addRow.find('.add-search-wrapper').hide();
    }

    updateAddButtonState();
  });

  // Click to change target in add row
  container.on('click', '.add-row .btn-change', function(e){
    e.preventDefault();

    // Hide display, show search
    addRow.find('.add-target-display').hide();
    addRow.find('.add-search-wrapper').show();
    addRow.find('.add-search').focus();
  });

  function updateAddButtonState(){
    const fromVal = addRow.find('.add-from').val().trim();
    const toVal = addRow.find('.add-to').val();
    const addBtn = addRow.find('.btn-add');
    addBtn.prop('disabled', !fromVal || !toVal);
  }

  // Add new redirect - save immediately
  container.on('click', '.btn-add', function(e){
    e.preventDefault();

    const fromVal = normalizePath( addRow.find('.add-from').val() );
    const toVal = addRow.find('.add-to').val();
    const codeVal = addRow.find('.add-code').val();
    const targetType = addRow.find('.add-target-type').val() || 'url';
    const targetTitle = addRow.find('.add-target-title').val() || toVal;

    if( !fromVal || !toVal ) {
      return;
    }

    // Check for duplicates - silently skip
    if( isDuplicatePath( fromVal, null ) ) {
      return;
    }

    // Check for redirect loops - silently skip
    if( fromVal === toVal || fromVal === normalizePath(toVal) ) {
      return;
    }

    // Create new row with index 0 (will be first after add row)
    const row = createRedirectRow({
      index: 0,
      from: fromVal,
      to: toVal,
      code: codeVal,
      target_type: targetType,
      target_title: targetTitle,
      target_url: targetType === 'url' ? toVal : '',
      modified: new Date().toISOString(),
      used: null
    });

    // Insert after add row (new items at top)
    addRow.after(row);

    // Reindex all rows
    reindexRedirects();

    // Highlight the new row
    row.addClass('--highlight');

    // Clear add row inputs
    addRow.find('.add-from').val('');
    addRow.find('.add-to').val('');
    addRow.find('.add-target-type').val('');
    addRow.find('.add-target-title').val('');
    addRow.find('.add-search').val('');
    addRow.find('.btn-add').prop('disabled', true);
    addRow.find('.--from').removeClass('--duplicate');
    addRow.find('.duplicate-warning').remove();

    // Reset target display
    addRow.find('.add-target-display').hide();
    addRow.find('.add-search-wrapper').show();

    updateRedirectCount();

    // Save immediately
    saveAllRedirects();
  });

  // ============================================================
  // Inline Editing with Auto-Save
  // ============================================================

  // URL input change - auto-save on blur
  container.on('blur', '.redirect-from', function(){
    const input = jQuery(this);
    const row = input.closest('tr.redirect-row');
    const originalValue = input.data('original');
    const inputValue = input.val().trim();

    // Convert to path for comparison
    const newPath = normalizePath( inputValue );
    const originalPath = normalizePath( originalValue );

    if( newPath !== originalPath ) {
      // Check for duplicates
      if( isDuplicatePath( newPath, row.data('index') ) ) {
        input.val( originalValue );
        return;
      }

      input.data('original', inputValue);
      updateModifiedDate( row );

      // Auto-save
      saveAllRedirects();
    }

    // Update duplicate checking
    checkDuplicatePath( input.closest('.--from'), newPath, row.data('index') );
  });

  // Code select change - auto-save
  container.on('change', '.redirect-code', function(){
    const select = jQuery(this);
    const row = select.closest('tr.redirect-row');

    if( row.length ) {
      updateModifiedDate( row );
      saveAllRedirects();
    }
  });

  // Click to change target
  container.on('click', '.redirect-row .btn-change', function(e){
    e.preventDefault();
    const btn = jQuery(this);
    const row = btn.closest('tr.redirect-row');
    const display = row.find('.target-display');
    const searchWrapper = row.find('.target-search-wrapper');

    display.hide();
    searchWrapper.show().find('input[type="search"]').focus();
  });

  // Target search selection in existing rows - auto-save
  container.on('change', '.redirect-to', function(){
    const input = jQuery(this);
    const row = input.closest('tr.redirect-row');

    if( row.length ) {
      const toVal = input.val();
      const searchWrapper = row.find('.target-search-wrapper');
      const targetType = searchWrapper.find('.edit-target-type').val() || 'url';
      const targetTitle = searchWrapper.find('.edit-target-title').val() || toVal;

      // Update display
      updateTargetDisplay( row, targetType, targetTitle, toVal );

      // Hide search, show display
      searchWrapper.hide();
      row.find('.target-display').show();

      updateModifiedDate( row );

      // Auto-save
      saveAllRedirects();
    }
  });

  // ============================================================
  // Actions with Inline Delete Confirmation
  // ============================================================

  // Test redirect
  jQuery(document).on('click', '.wellweb-redirect-table .btn-test', function(e){
    e.preventDefault();
    e.stopPropagation();
    const row = jQuery(this).closest('tr.redirect-row');
    const path = row.find('.redirect-from').val();

    if( path ) {
      const url = location.protocol + '//' + siteHost + normalizePath(path);
      window.open(url, '_blank');
    }
  });

  // Delete redirect - show inline confirmation
  jQuery(document).on('click', '.wellweb-redirect-table .btn-delete', function(e){
    e.preventDefault();
    e.stopPropagation();

    const btn = jQuery(this);
    const actionsDiv = btn.closest('.redirect-actions');

    // Replace with confirmation buttons
    actionsDiv.html(
      '<div class="delete-confirm">' +
        '<button type="button" class="btn-confirm-delete">Delete</button>' +
        '<button type="button" class="btn-cancel-delete">Cancel</button>' +
      '</div>'
    );
  });

  // Confirm delete - remove and save
  jQuery(document).on('click', '.wellweb-redirect-table .btn-confirm-delete', function(e){
    e.preventDefault();
    e.stopPropagation();

    const row = jQuery(this).closest('tr.redirect-row');
    if( row.length ) {
      row.fadeOut(200, function(){
        jQuery(this).remove();
        reindexRedirects();
        updateRedirectCount();
        saveAllRedirects();
      });
    }
  });

  // Cancel delete - restore buttons
  jQuery(document).on('click', '.wellweb-redirect-table .btn-cancel-delete', function(e){
    e.preventDefault();
    e.stopPropagation();

    const actionsDiv = jQuery(this).closest('.redirect-actions');
    actionsDiv.html(
      '<button type="button" class="btn-test">test</button>' +
      '<button type="button" class="btn-delete">delete</button>'
    );
  });

  // ============================================================
  // AJAX Save Function
  // ============================================================

  function saveAllRedirects(){
    // Debounce rapid saves
    if( saveTimeout ) {
      clearTimeout( saveTimeout );
    }

    saveTimeout = setTimeout( doSave, 300 );
  }

  function doSave(){
    if( isSaving ) {
      // Queue another save after current one completes
      saveTimeout = setTimeout( doSave, 500 );
      return;
    }

    isSaving = true;

    // Collect all redirects data
    const redirects = [];
    tbody.find('tr.redirect-row').each(function(){
      const row = jQuery(this);
      const fromVal = normalizePath( row.find('.redirect-from').val() );
      const toVal = row.find('.redirect-to').val();

      if( !fromVal || !toVal ) {
        return true; // continue
      }

      redirects.push({
        from: fromVal,
        to: toVal,
        code: row.find('.redirect-code').val(),
        modified: row.find('.redirect-modified-value').val() || null,
        used: row.find('.redirect-used-value').val() || null
      });
    });

    // Reverse order for storage (oldest first)
    redirects.reverse();

    // Show saving indicator
    showSaveStatus('saving');

    jQuery.ajax({
      url: wellwebRedirectSettings.ajaxUrl,
      type: 'POST',
      data: {
        action: 'wellweb_redirect_save_all',
        nonce: wellwebRedirectSettings.saveNonce,
        redirects: JSON.stringify( redirects )
      },
      success: function( response ){
        isSaving = false;
        if( response.success ) {
          showSaveStatus('saved');
        } else {
          showSaveStatus('error', response.data?.message || 'Save failed');
        }
      },
      error: function( xhr, status, error ){
        isSaving = false;
        showSaveStatus('error', error || 'Network error');
      }
    });
  }

  function showSaveStatus( status, message ){
    const summary = container.find('.redirect-summary');

    // Remove existing status
    summary.find('.save-status').remove();

    if( status === 'saving' ) {
      summary.append('<span class="save-status ww-status-indicator --saving">Saving...</span>');
    } else if( status === 'saved' ) {
      summary.append('<span class="save-status ww-status-indicator --saved">Saved</span>');
      // Auto-hide after 2 seconds
      setTimeout(function(){
        summary.find('.save-status').fadeOut(300, function(){ jQuery(this).remove(); });
      }, 2000);
    } else if( status === 'error' ) {
      summary.append('<span class="save-status ww-status-indicator --error">Error: ' + (message || 'Failed') + '</span>');
    }
  }

  // ============================================================
  // Helper Functions
  // ============================================================

  function populateRedirects(){
    if( typeof wellwebSeoRedirects === 'undefined' || !wellwebSeoRedirects.length ) {
      return;
    }

    // Data comes in reversed (newest first), so just append in order
    for( let i = 0; i < wellwebSeoRedirects.length; i++ ) {
      const item = wellwebSeoRedirects[i];

      if( !item.from || !item.to ) {
        continue;
      }

      const row = createRedirectRow({
        index: i,
        from: item.from,
        to: item.to,
        code: item.code || '301',
        target_type: item.target_type || 'url',
        target_title: item.target_title || item.to,
        target_url: item.target_url || item.to,
        target_edit: item.target_edit || '',
        modified: item.modified || null,
        used: item.used || null
      });

      tbody.append(row);
    }
  }

  function createRedirectRow( data ){
    const row = jQuery('<tr></tr>')
      .addClass('redirect-row')
      .attr('data-index', data.index);

    // From column - display full URL
    const fromTd = jQuery('<td></td>').addClass('--from');
    const fullUrl = pathToUrl(data.from);
    fromTd.append(
      jQuery('<input>')
        .attr({
          type: 'text',
          placeholder: homeUrl + 'example-page'
        })
        .addClass('redirect-from redirect-from-input')
        .val(fullUrl)
        .data('original', fullUrl)
    );
    row.append(fromTd);

    // To column
    const toTd = jQuery('<td></td>').addClass('--to');

    // Target display (shown by default)
    const targetDisplay = jQuery('<div></div>').addClass('target-display');
    targetDisplay.append(
      jQuery('<span></span>').addClass('badge').text(data.target_type)
    );

    const titleSpan = jQuery('<span></span>').addClass('title');
    if( data.target_url ) {
      const titleLink = jQuery('<a></a>')
        .attr({ href: data.target_url, target: '_blank' })
        .text(data.target_title);
      titleSpan.append(titleLink);
    } else {
      titleSpan.text(data.target_title);
    }
    targetDisplay.append(titleSpan);

    targetDisplay.append(
      jQuery('<button></button>')
        .attr('type', 'button')
        .addClass('btn-change')
        .text('edit')
    );
    toTd.append(targetDisplay);

    // Target search (hidden by default, shown when editing)
    const searchWrapper = jQuery('<div></div>')
      .addClass('target-search-wrapper')
      .css('display', 'none');
    searchWrapper.append(
      jQuery('<input>')
        .attr({
          type: 'search',
          placeholder: 'Search page or enter URL...'
        })
        .addClass('add-search edit-search')
    );
    searchWrapper.append(
      jQuery('<input>')
        .attr('type', 'hidden')
        .addClass('redirect-to add-to')
        .val(data.to)
    );
    searchWrapper.append(
      jQuery('<input>').attr('type', 'hidden').addClass('edit-target-type add-target-type')
    );
    searchWrapper.append(
      jQuery('<input>').attr('type', 'hidden').addClass('edit-target-title add-target-title')
    );
    searchWrapper.append(
      jQuery('<ul></ul>').addClass('search-dropdown')
    );
    toTd.append(searchWrapper);

    row.append(toTd);

    // Code column
    const codeTd = jQuery('<td></td>').addClass('--code');
    const codeSelect = jQuery('<select></select>')
      .addClass('redirect-code');
    codeSelect.append( jQuery('<option>').val('301').text('301') );
    codeSelect.append( jQuery('<option>').val('302').text('302') );
    codeSelect.append( jQuery('<option>').val('307').text('307') );
    codeSelect.val(data.code);
    codeTd.append(codeSelect);
    row.append(codeTd);

    // Modified column
    const modifiedTd = jQuery('<td></td>').addClass('--modified');
    const modifiedSpan = jQuery('<span></span>').addClass('redirect-modified');
    modifiedSpan.append(
      jQuery('<input>')
        .attr('type', 'hidden')
        .addClass('redirect-modified-value')
        .val(data.modified || '')
    );
    if( data.modified ) {
      modifiedSpan.append( document.createTextNode( formatRelativeDate(data.modified) ) );
    } else {
      modifiedSpan.addClass('--never').append( document.createTextNode('-') );
    }
    modifiedTd.append(modifiedSpan);
    row.append(modifiedTd);

    // Used column
    const usedTd = jQuery('<td></td>').addClass('--used');
    const usedSpan = jQuery('<span></span>').addClass('redirect-used');
    usedSpan.append(
      jQuery('<input>')
        .attr('type', 'hidden')
        .addClass('redirect-used-value')
        .val(data.used || '')
    );
    if( data.used ) {
      usedSpan.append( document.createTextNode( formatRelativeDate(data.used) ) );
    } else {
      usedSpan.addClass('--never').append( document.createTextNode('-') );
    }
    usedTd.append(usedSpan);
    row.append(usedTd);

    // Actions column
    const actionsTd = jQuery('<td></td>').addClass('--actions');
    const actionsDiv = jQuery('<div></div>').addClass('redirect-actions');
    actionsDiv.append(
      jQuery('<button></button>')
        .attr('type', 'button')
        .addClass('btn-test')
        .text('test')
    );
    actionsDiv.append(
      jQuery('<button></button>')
        .attr('type', 'button')
        .addClass('btn-delete')
        .text('delete')
    );
    actionsTd.append(actionsDiv);
    row.append(actionsTd);

    return row;
  }

  function updateTargetDisplay( row, type, title, url ){
    const display = row.find('.target-display');
    display.find('.badge').text(type);

    const titleSpan = display.find('.title');
    titleSpan.empty();
    if( url && type !== 'deleted' ) {
      const titleLink = jQuery('<a></a>')
        .attr({ href: url, target: '_blank' })
        .text(title);
      titleSpan.append(titleLink);
    } else {
      titleSpan.text(title);
    }
  }

  function updateModifiedDate( row ){
    const now = new Date().toISOString();
    const modifiedSpan = row.find('.redirect-modified');
    modifiedSpan.find('.redirect-modified-value').val(now);
    modifiedSpan.removeClass('--never');

    // Update displayed text
    modifiedSpan.contents().filter(function(){ return this.nodeType === 3; }).remove();
    modifiedSpan.append( document.createTextNode( formatRelativeDate(now) ) );
  }

  function reindexRedirects(){
    tbody.find('tr.redirect-row').each(function(i){
      const row = jQuery(this);
      row.attr('data-index', i);
    });
  }

  function updateRedirectCount(){
    const count = tbody.find('tr.redirect-row').length;
    container.find('.redirect-count').text(count);
  }

  // Convert full URL to path (extract path from URL)
  function urlToPath( url ){
    if( !url ) return '';
    url = url.trim();

    // If it's already a path (starts with /), return as-is
    if( url.startsWith('/') ) {
      return url;
    }

    // Try to extract path from full URL
    try {
      const urlObj = new URL(url);
      return urlObj.pathname + urlObj.search + urlObj.hash;
    } catch(e) {
      // If URL parsing fails, treat as path
      if( !url.startsWith('/') ) {
        url = '/' + url;
      }
      return url;
    }
  }

  // Convert path to full URL
  function pathToUrl( path ){
    if( !path ) return '';
    path = path.trim();

    // If it's already a full URL, return as-is
    if( path.startsWith('http://') || path.startsWith('https://') ) {
      return path;
    }

    // Add leading slash if missing
    if( !path.startsWith('/') ) {
      path = '/' + path;
    }

    // Combine with homeUrl (remove trailing slash from homeUrl to avoid double slash)
    return homeUrl.replace(/\/$/, '') + path;
  }

  // Normalize to path for storage
  function normalizePath( input ){
    return urlToPath(input);
  }

  function pathKey( path ){
    path = String( path || '' );
    const q = path.indexOf('?');
    const query = q === -1 ? '' : path.slice(q);
    const base = ( q === -1 ? path : path.slice(0, q) ).split('#')[0];
    return '/' + base.replace(/^\/+|\/+$/g, '').toLowerCase() + query;
  }

  function isDuplicatePath( path, excludeIndex ){
    let isDuplicate = false;
    tbody.find('tr.redirect-row').each(function(){
      const row = jQuery(this);
      const rowIndex = row.data('index');

      if( excludeIndex !== null && rowIndex === excludeIndex ) {
        return true; // continue
      }

      // /blog and /blog/ are one address: the server matches without the
      // trailing slash and without regard to case, so the check does too.
      const rowPath = normalizePath( row.find('.redirect-from').val() );
      if( pathKey( rowPath ) === pathKey( path ) ) {
        isDuplicate = true;
        return false; // break
      }
    });
    return isDuplicate;
  }

  function checkDuplicatePath( wrapper, path, excludeIndex ){
    wrapper.find('.duplicate-warning').remove();
    wrapper.removeClass('--duplicate');

    if( path && isDuplicatePath( path, excludeIndex ) ) {
      wrapper.addClass('--duplicate');
      wrapper.append(
        jQuery('<div></div>')
          .addClass('duplicate-warning')
          .text('This path already has a redirect')
      );
    }
  }

  function formatRelativeDate( dateStr ){
    if( !dateStr ) return '-';

    const date = new Date(dateStr);
    const now = new Date();
    const diffMs = now - date;
    const diffDays = Math.floor(diffMs / (1000 * 60 * 60 * 24));

    if( diffDays === 0 ) {
      return 'Today';
    } else if( diffDays === 1 ) {
      return 'Yesterday';
    } else if( diffDays < 7 ) {
      return diffDays + 'd ago';
    } else if( diffDays < 30 ) {
      const weeks = Math.floor(diffDays / 7);
      return weeks + 'w ago';
    } else if( diffDays < 365 ) {
      const months = Math.floor(diffDays / 30);
      return months + 'mo ago';
    } else {
      return date.toLocaleDateString();
    }
  }

});
