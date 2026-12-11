jQuery(function($){

  const container = $('#wellweb-sitemap-container');
  const statusEl = $('#sitemap-save-status');

  // Debounce timeout
  let saveTimeout = null;
  let isSaving = false;

  // Auto-save on any checkbox/radio change
  container.on('change', 'input[type="checkbox"], input[type="radio"]', function(){
    // Debounce rapid clicking (300ms)
    if( saveTimeout ) {
      clearTimeout( saveTimeout );
    }

    saveTimeout = setTimeout( saveSettings, 300 );
  });

  function saveSettings(){
    if( isSaving ) {
      // Queue another save after current one completes
      saveTimeout = setTimeout( saveSettings, 500 );
      return;
    }

    isSaving = true;

    // Collect all settings
    const data = {
      action: 'wellweb_autosave_sitemap',
      nonce: wellwebSitemapSettings.nonce,
      state: container.find('#wellweb-seo-sitemap-toggle-on').is(':checked') ? '1' : '0',
      providers: [],
      taxonomies: [],
      post_types: []
    };

    // Collect providers
    container.find('#wellweb-seo-sitemap-providers-list input[type="checkbox"]:checked').each(function(){
      data.providers.push( $(this).val() );
    });

    // Collect taxonomies
    container.find('#wellweb-seo-sitemap-taxonomies-list input[type="checkbox"]:checked').each(function(){
      data.taxonomies.push( $(this).val() );
    });

    // Collect post types
    container.find('#wellweb-seo-sitemap-post-types-list input[type="checkbox"]:checked').each(function(){
      data.post_types.push( $(this).val() );
    });

    showStatus('saving');

    $.ajax({
      url: wellwebSitemapSettings.ajaxUrl,
      type: 'POST',
      data: data,
      success: function( response ){
        isSaving = false;
        if( response.success ) {
          showStatus('saved');
        } else {
          showStatus('error', response.data?.message || 'Save failed');
        }
      },
      error: function( xhr, status, error ){
        isSaving = false;
        showStatus('error', error || 'Network error');
      }
    });
  }

  function showStatus( status, message ){
    statusEl.removeClass('--saving --saved --error');

    if( status === 'saving' ) {
      statusEl.addClass('--saving').text('Saving...');
    } else if( status === 'saved' ) {
      statusEl.addClass('--saved').text('Saved');
      // Auto-hide after 2 seconds
      setTimeout(function(){
        statusEl.fadeOut(300, function(){
          $(this).text('').show();
        });
      }, 2000);
    } else if( status === 'error' ) {
      statusEl.addClass('--error').text('Error: ' + (message || 'Failed'));
    }
  }

});
