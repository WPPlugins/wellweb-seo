jQuery(function($){

  const container = $('#wellweb-seo-custom-sitemaps');
  const tbody = container.find('.custom-sitemaps-body');
  const settings = typeof wellwebSeoCustomSitemapsSettings !== 'undefined' ? wellwebSeoCustomSitemapsSettings : {};
  const homeUrl = settings.homeUrl || location.origin + '/';

  let isSaving = false;
  let saveTimeout = null;

  // Initialize
  populateSitemaps();
  updateCount();

  // ============================================================
  // Create Sitemap
  // ============================================================

  container.on('click', '.cs-create-btn', function(e){
    e.preventDefault();

    const name = container.find('.cs-name').val().trim();
    if( !name ) return;

    const source = container.find('.cs-source').val();
    const filter = container.find('.cs-filter').val();
    const inIndex = container.find('.cs-in-index').is(':checked');
    const slug = slugify(name);
    const id = generateId();
    const now = new Date().toISOString();

    // Check for duplicate slug
    let dupSlug = false;
    tbody.find('tr.custom-sitemap-row').each(function(){
      if( $(this).data('slug') === slug ) {
        dupSlug = true;
        return false;
      }
    });
    if( dupSlug ) {
      alert('A sitemap with this slug already exists: ' + slug);
      return;
    }

    const row = createRow({
      id: id,
      name: name,
      slug: slug,
      source: source,
      filter: filter,
      active: true,
      in_index: inIndex,
      created: now,
      modified: now,
      url_count: '—'
    });

    tbody.append(row);

    // Clear form
    container.find('.cs-name').val('');
    container.find('.cs-in-index').prop('checked', false);

    updateCount();
    saveAll();
  });

  // ============================================================
  // Actions
  // ============================================================

  // Toggle active
  container.on('change', '.sitemap-active-toggle', function(){
    saveAll();
  });

  // View sitemap
  container.on('click', '.btn-view', function(e){
    e.preventDefault();
    const row = $(this).closest('tr.custom-sitemap-row');
    const slug = row.data('slug');
    window.open(homeUrl + 'wellweb-sitemap-' + slug + '.xml', '_blank');
  });

  // Delete - inline confirm
  container.on('click', '.btn-delete', function(e){
    e.preventDefault();
    e.stopPropagation();
    const actionsDiv = $(this).closest('.custom-sitemap-actions');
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
    $(this).closest('tr.custom-sitemap-row').fadeOut(200, function(){
      $(this).remove();
      updateCount();
      saveAll();
    });
  });

  container.on('click', '.btn-cancel-delete', function(e){
    e.preventDefault();
    e.stopPropagation();
    $(this).closest('.custom-sitemap-actions').html(
      '<button type="button" class="btn-view">view</button>' +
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

    const sitemaps = [];
    tbody.find('tr.custom-sitemap-row').each(function(){
      const row = $(this);
      sitemaps.push({
        id: row.data('id'),
        name: row.data('name'),
        slug: row.data('slug'),
        source: row.data('source'),
        filter: row.data('filter'),
        active: row.find('.sitemap-active-toggle').is(':checked'),
        in_index: row.data('in-index') === true || row.data('in-index') === 'true',
        created: row.data('created'),
        modified: new Date().toISOString()
      });
    });

    showSaveStatus('saving');

    $.ajax({
      url: settings.ajaxUrl,
      type: 'POST',
      data: {
        action: 'wellweb_custom_sitemap_save',
        nonce: settings.nonce,
        sitemaps: JSON.stringify(sitemaps)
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
    const summary = container.find('.custom-sitemaps-summary');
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

  function populateSitemaps(){
    if( typeof wellwebSeoCustomSitemaps === 'undefined' || !wellwebSeoCustomSitemaps.length ) return;

    wellwebSeoCustomSitemaps.forEach(function(item){
      tbody.append( createRow(item) );
    });
  }

  function createRow(data){
    const row = $('<tr></tr>')
      .addClass('custom-sitemap-row')
      .attr('data-id', data.id)
      .attr('data-slug', data.slug)
      .attr('data-name', data.name)
      .attr('data-source', data.source || 'status-code')
      .attr('data-filter', data.filter || 'all')
      .attr('data-in-index', data.in_index ? 'true' : 'false')
      .attr('data-created', data.created || '');

    // Name
    row.append( $('<td>').addClass('--name').text(data.name) );

    // Source
    const sourceLabel = (data.source === 'status-code' ? 'Status Codes' : data.source) +
      (data.filter && data.filter !== 'all' ? ' (' + data.filter + ')' : '');
    row.append( $('<td>').addClass('--source').text(sourceLabel) );

    // URL
    const sitemapUrl = homeUrl + 'wellweb-sitemap-' + data.slug + '.xml';
    const urlTd = $('<td>').addClass('--url');
    urlTd.append(
      $('<a>').attr({ href: sitemapUrl, target: '_blank' })
        .text('/wellweb-sitemap-' + data.slug + '.xml')
        .css('font-size', '12px')
    );
    row.append(urlTd);

    // URL count
    row.append( $('<td>').addClass('--count').text(data.url_count !== undefined ? data.url_count : '—') );

    // Active toggle
    const activeTd = $('<td>').addClass('--active');
    activeTd.append(
      $('<input>').attr('type', 'checkbox')
        .addClass('sitemap-active-toggle')
        .prop('checked', !!data.active)
    );
    row.append(activeTd);

    // Actions
    const actTd = $('<td>').addClass('--actions');
    const actDiv = $('<div>').addClass('custom-sitemap-actions');
    actDiv.append( $('<button>').attr('type', 'button').addClass('btn-view').text('view') );
    actDiv.append( $('<button>').attr('type', 'button').addClass('btn-delete').text('delete') );
    actTd.append(actDiv);
    row.append(actTd);

    return row;
  }

  function updateCount(){
    container.find('.custom-sitemaps-count').text( tbody.find('tr.custom-sitemap-row').length );
  }

  function slugify(text){
    return text.toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '')
      .substring(0, 50);
  }

  function generateId(){
    return Math.random().toString(36).substring(2, 8);
  }

});
