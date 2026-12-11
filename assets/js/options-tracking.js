jQuery(function($){
  // Fix admin menu highlighting
  $('#adminmenu')
    .find('[href$="wellweb-seo-settings"]')
    .addClass('current')
    .closest('li')
    .addClass('current');

  $('#adminmenu')
    .find('.toplevel_page_wellweb')
    .removeClass('wp-not-current-submenu')
    .addClass('wp-has-current-submenu wp-menu-open')
    .closest('li')
    .removeClass('wp-not-current-submenu')
    .addClass('wp-has-current-submenu wp-menu-open');

  // Main functionality
  const block = $('#list-of-codes');
  const ul = block.find('#tracking-list');
  const statusEl = $('#tracking-save-status');

  const codesTxt = $('#wellweb-seo-tracking-codes-json').val();
  const codes = JSON.parse(codesTxt || '[]');
  const tpl = $(block.find('template').html());

  // Saving state
  let saveTimeout = null;
  let isSaving = false;

  // Initialize existing codes
  $.each(codes, function(i, item){
    _populateItem(item);
  });

  // Auto-save on blur (for textarea content)
  block.on('blur', '.tracking-code', function(){
    scheduleAutoSave();
  });

  // Auto-save on radio change (position)
  block.on('change', '.tracking-position', function(){
    scheduleAutoSave();
  });

  // Up button - move and save
  block.on('click', '.btn-up', function(e){
    e.preventDefault();

    const btn = $(this);
    const li = btn.closest('li');
    const prev = li.prev();

    if(prev.length) {
      li.detach().insertBefore(prev);
      scheduleAutoSave();
    }
  });

  // Down button - move and save
  block.on('click', '.btn-down', function(e){
    e.preventDefault();

    const btn = $(this);
    const li = btn.closest('li');
    const next = li.next();

    if(next.length) {
      li.detach().insertAfter(next);
      scheduleAutoSave();
    }
  });

  // Delete button
  block.on('click', '.btn-delete', function(e){
    e.preventDefault();

    const li = $(this).closest('li');
    li.fadeOut(200, function(){
      $(this).remove();
      scheduleAutoSave();
    });
  });

  // Add new code - create and save immediately
  block.on('click', '#add_new_code', function(e){
    e.preventDefault();

    _populateItem({});

    // Focus the new textarea
    ul.find('li:last-child .tracking-code').focus();

    // Save immediately (the code will be empty but position will be set)
    scheduleAutoSave();
  });

  // ============================================================
  // Helper Functions
  // ============================================================

  function _populateItem(item){
    let li = tpl.clone();

    // Get list of names
    let names = [];
    li.find('input,select,textarea')
      .filter('[name$="[]"]')
      .each(function(i, e){
        if(names.indexOf(e.name) == -1)
          names.push(e.name);
      });

    $.each(names, function(i, name){
      let id;
      do {
        id = '_' + Math.random().toString(36).substr(2, 9);
      } while($('[name="' + name.replace(/\[\]$/, '[' + id + ']' + '"]')).length);

      li.find('[name="' + name + '"]').attr('name', name.replace(/\[\]$/, '[' + id + ']'));
    });

    if(item.position) {
      li.find('.tracking-position')
        .filter('[value="' + item.position + '"]')
        .prop('checked', true);
    } else {
      // Default to footer
      li.find('.tracking-position')
        .filter('[value="footer"]')
        .prop('checked', true);
    }

    if(item.code) {
      li.find('.tracking-code').val(item.code);
    }

    ul.append(li);
  }

  function scheduleAutoSave(){
    // Debounce rapid changes
    if(saveTimeout) {
      clearTimeout(saveTimeout);
    }
    saveTimeout = setTimeout(doSave, 500);
  }

  function doSave(){
    if(isSaving) {
      // Queue another save
      saveTimeout = setTimeout(doSave, 500);
      return;
    }

    isSaving = true;

    // Collect all codes
    const data = [];
    ul.children().each(function(i, li){
      const $li = $(li);
      const code = $li.find('.tracking-code').val();
      const position = $li.find('.tracking-position:checked').val() || 'footer';

      // Only include items with code content
      if(code && code.trim()) {
        data.push({
          code: code,
          position: position
        });
      }
    });

    showStatus('saving');

    $.ajax({
      url: wellwebTrackingSettings.ajaxUrl,
      type: 'POST',
      data: {
        action: 'wellweb_autosave_tracking',
        nonce: wellwebTrackingSettings.nonce,
        codes: JSON.stringify(data)
      },
      success: function(response){
        isSaving = false;
        if(response.success) {
          showStatus('saved');
        } else {
          showStatus('error', response.data?.message || 'Save failed');
        }
      },
      error: function(xhr, status, error){
        isSaving = false;
        showStatus('error', error || 'Network error');
      }
    });
  }

  function showStatus(status, message){
    statusEl.removeClass('--saving --saved --error');

    if(status === 'saving') {
      statusEl.addClass('--saving').text('Saving...');
    } else if(status === 'saved') {
      statusEl.addClass('--saved').text('Saved');
      // Auto-hide after 2 seconds
      setTimeout(function(){
        statusEl.fadeOut(300, function(){
          $(this).text('').show();
        });
      }, 2000);
    } else if(status === 'error') {
      statusEl.addClass('--error').text('Error: ' + (message || 'Failed'));
    }
  }

});
