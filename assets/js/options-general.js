jQuery(function($){

  // The Settings screen it was written for is gone: its six cards became six
  // panels of one page, each carrying `data-autosave-group` instead of
  // `data-section`, inside `.wpds-settings` instead of
  // `#wellweb-general-container`. Every handler below was scoped to that id and
  // to those section names, so on the redesigned screen this file bound to
  // nothing at all — and the screen says "changes save automatically" and has
  // no Save button for most of what is on it.
  //
  // So: the container is either, and the handlers are scoped to the CONTROLS
  // rather than to the wrapper they happen to sit in. A control is what the
  // save function needs anyway; which panel it lives in only decides where the
  // "Saved" label appears.
  const container = $('.wpds-settings, #wellweb-general-container');

  /** The nearest thing that can show a save status, under either markup. */
  function groupOf(el){
    const g = $(el).closest('[data-autosave-group], [data-section]');
    return g.length ? g : container;
  }

  // Saving state per section
  const saveTimeouts = {};
  const savingState = {};

  /*
   * The collapsible-sections block lived here: ~55 lines of localStorage
   * bookkeeping bound to `.ww-settings-section.ww-collapsible`, a structure the
   * Settings redesign replaced with `.wpds-panel`. It had been running on every
   * load of that screen, reading and writing a preference for elements that were
   * not on the page, and toggling nothing. The panels do not collapse now — they
   * are one scannable page on purpose — so there is nothing for it to do.
   */

  // ============================================================
  // Plugin Toggle - auto-save on change
  // ============================================================
  container.on('change', '#wellweb-seo-toggle, [data-section="toggle"] input[type="checkbox"]', function(){
    const section = groupOf(this);
    scheduleAutoSave(section, 'toggle', 0);
  });

  // ============================================================
  // API Keys - save on tick click, cancel on X click
  // ============================================================
  container.on('click', '.wellweb-api-key-field .ww-field-confirm', function(){
    const field = $(this).closest('.wellweb-api-key-field');
    const input = field.find('input[type="password"]');
    const value = input.val().trim();
    if(!value) return;

    const keyName = field.data('key');
    const statusEl = field.find('.ww-field-status');

    statusEl.removeClass('--saved --error').addClass('--saving').text('Saving...');

    const data = {
      action: 'wellweb_autosave_single_api_key',
      nonce: wellwebGeneralSettings.nonce,
      key_name: keyName,
      key_value: value
    };

    $.ajax({
      url: wellwebGeneralSettings.ajaxUrl,
      type: 'POST',
      data: data,
      success: function(response){
        if(response.success) {
          statusEl.removeClass('--saving').addClass('--saved').text('Saved');
          input.val('');

          // The state pill, rebuilt to match exactly what the PHP renders on a
          // reload — same classes, same shape. This used to target
          // `.wellweb-api-key-status` with `--empty`/`--configured`, none of
          // which the markup has had since the Settings redesign: the key saved
          // and the field went on saying "Not configured" until you reloaded the
          // page. Which reads as "my key will not save", and is why nobody could
          // get the AI features switched on.
          const state = field.find('.wpds-key-state');
          state.removeClass('wpds-key-state--empty').addClass('wpds-key-state--saved');
          state.html(
            '<span class="dashicons dashicons-yes-alt"></span> ' +
            '<code class="wpds-key-state__bullets"></code>'
          );
          state.find('code').text(response.data.masked || '••••••••••••');
          // Clear status after delay
          setTimeout(function(){
            statusEl.removeClass('--saved').text('');
          }, 2000);
        } else {
          statusEl.removeClass('--saving').addClass('--error').text(response.data?.message || 'Failed');
        }
      },
      error: function(){
        statusEl.removeClass('--saving').addClass('--error').text('Network error');
      }
    });
  });

  container.on('click', '.wellweb-api-key-field .ww-field-cancel', function(){
    const field = $(this).closest('.wellweb-api-key-field');
    field.find('input[type="password"]').val('');
    field.find('.ww-field-status').removeClass('--saving --saved --error').text('');
  });

  // ============================================================
  // GSC Service Account - save on tick click, cancel on X click
  // ============================================================
  container.on('click', '.wellweb-gsc-settings .ww-field-confirm', function(){
    const field = $(this).closest('.wellweb-gsc-settings');
    const textarea = field.find('textarea');
    const value = textarea.val().trim();
    if(!value) return;

    const statusEl = field.find('.ww-field-status');
    statusEl.removeClass('--saved --error').addClass('--saving').text('Saving...');

    $.ajax({
      url: wellwebGeneralSettings.ajaxUrl,
      type: 'POST',
      data: {
        action: 'wellweb_autosave_gsc',
        nonce: wellwebGeneralSettings.nonce,
        service_account: value
      },
      success: function(response){
        if(response.success) {
          statusEl.removeClass('--saving').addClass('--saved').text('Saved');
          textarea.val('');
          // Update status display
          const statusDisplay = field.find('.wellweb-gsc-status');
          statusDisplay.addClass('--configured');
          if(response.data.email) {
            statusDisplay.empty().append(
              $('<span class="--title"><span class="dashicons dashicons-yes-alt"></span> Configured</span>'),
              $('<span class="--email"></span>').text(response.data.email)
            );
          }
          // Clear status after delay
          setTimeout(function(){
            statusEl.removeClass('--saved').text('');
          }, 2000);
        } else {
          statusEl.removeClass('--saving').addClass('--error').text(response.data?.message || 'Failed');
        }
      },
      error: function(){
        statusEl.removeClass('--saving').addClass('--error').text('Network error');
      }
    });
  });

  container.on('click', '.wellweb-gsc-settings .ww-field-cancel', function(){
    const field = $(this).closest('.wellweb-gsc-settings');
    field.find('textarea').val('');
    field.find('.ww-field-status').removeClass('--saving --saved --error').text('');
  });

  function saveToggle(section){
    const toggle = container.find('#wellweb-seo-toggle').is(':checked') ? '1' : '0';

    doSave(section, 'toggle', {
      action: 'wellweb_autosave_toggle',
      nonce: wellwebGeneralSettings.nonce,
      toggle: toggle
    });
  }

  // ============================================================
  // Schema Fields - auto-save on blur with 2s debounce
  // ============================================================
  // Organization or Person: show the fields for whichever is selected.
  //
  // Nothing was wired to these radios at all. The two blocks are printed with
  // an inline `display:none` on whichever is not current, so choosing the other
  // one did nothing you could see — and somebody who picked Person found no
  // Person fields to fill in, saved an empty entity, and reloaded to a form
  // that had "lost" what they typed into the fields that were still on screen.
  //
  // Bound by NAME. The radios have no id, and the handler below that names one
  // has therefore never matched anything either.
  container.on('change', 'input[name="wellweb-seo-schema-is-person"]', function(){
    const isPerson = $(this).val() === '1';
    container.find('[data-entity="person"]').toggle(isPerson);
    container.find('[data-entity="company"]').toggle(!isPerson);
  });

  container.on('blur', '[data-section="schema"] input, [data-section="schema"] textarea', function(){
    const section = groupOf(this);
    scheduleAutoSave(section, 'schema', 2000);
  });

  container.on('change', '#wellweb-seo-schema-is-person', function(){
    const section = groupOf(this);
    scheduleAutoSave(section, 'schema', 500);
  });

  function saveSchema(section){
    const isPerson = section.find('#wellweb-seo-schema-is-person').is(':checked') ? '1' : '0';

    // Collect person data
    const person = {};
    section.find('[name^="wellweb-seo-person["]').each(function(){
      const match = $(this).attr('name').match(/\[([^\]]+)\]$/);
      if(match) {
        person[match[1]] = $(this).val();
      }
    });

    // Collect company data
    const company = {};
    section.find('[name^="wellweb-seo-company["]').each(function(){
      const match = $(this).attr('name').match(/\[([^\]]+)\]$/);
      if(match) {
        company[match[1]] = $(this).val();
      }
    });

    doSave(section, 'schema', {
      action: 'wellweb_autosave_schema',
      nonce: wellwebGeneralSettings.nonce,
      is_person: isPerson,
      person: person,
      company: company
    });
  }

  // ============================================================
  // Content Settings (Post Types & Terms) - auto-save on change
  // ============================================================
  container.on('change', '#wellweb-seo-post-types-list input[type="checkbox"], #wellweb-seo-terms-list input[type="checkbox"], [data-section="content"] input[type="checkbox"]', function(){
    const section = groupOf(this);
    scheduleAutoSave(section, 'content', 300);
  });

  function saveContent(section){
    // Collect checked post types
    const postTypes = [];
    container.find('#wellweb-seo-post-types-list input[type="checkbox"]:checked').each(function(){
      postTypes.push($(this).val());
    });

    // Collect checked terms
    const terms = [];
    container.find('#wellweb-seo-terms-list input[type="checkbox"]:checked').each(function(){
      terms.push($(this).val());
    });

    doSave(section, 'content', {
      action: 'wellweb_autosave_content',
      nonce: wellwebGeneralSettings.nonce,
      post_types: postTypes,
      terms: terms
    });
  }

  // ============================================================
  // Robots.txt - auto-save on blur with 2s debounce
  // ============================================================
  container.on('blur', '#wellweb-seo-robots', function(){
    const section = groupOf(this);
    scheduleAutoSave(section, 'robots', 2000);
  });

  function saveRobots(section){
    const robots = container.find('#wellweb-seo-robots').val();

    doSave(section, 'robots', {
      action: 'wellweb_autosave_robots',
      nonce: wellwebGeneralSettings.nonce,
      robots: robots
    });
  }

  // ============================================================
  // Telemetry - auto-save on change
  // ============================================================
  container.on('change', '#wellweb-seo-telemetry', function(){
    const section = groupOf(this);
    scheduleAutoSave(section, 'telemetry', 0);
  });

  function saveTelemetry(section){
    const enabled = container.find('#wellweb-seo-telemetry').is(':checked') ? '1' : '0';

    doSave(section, 'telemetry', {
      action: 'wellweb_autosave_telemetry',
      nonce: wellwebGeneralSettings.nonce,
      enabled: enabled
    });
  }

  // ============================================================
  // Commerce platform - auto-save on change
  // ============================================================
  container.on('change', '#wellweb-seo-commerce-platform', function(){
    const section = groupOf(this);
    scheduleAutoSave(section, 'platform', 0);
  });

  function savePlatform(section){
    const platform = container.find('#wellweb-seo-commerce-platform').val();

    doSave(section, 'platform', {
      action: 'wellweb_autosave_platform',
      nonce: wellwebGeneralSettings.nonce,
      platform: platform
    });
  }

  // ============================================================
  // Generic Save Functions
  // ============================================================

  function scheduleAutoSave(section, type, delay){
    const key = type;

    if(saveTimeouts[key]) {
      clearTimeout(saveTimeouts[key]);
    }

    saveTimeouts[key] = setTimeout(function(){
      switch(type) {
        case 'toggle':
          saveToggle(section);
          break;
        case 'schema':
          saveSchema(section);
          break;
        case 'content':
          saveContent(section);
          break;
        case 'robots':
          saveRobots(section);
          break;
        case 'telemetry':
          saveTelemetry(section);
          break;
        case 'platform':
          savePlatform(section);
          break;
      }
    }, delay);
  }

  function doSave(section, type, data, onSuccess){
    if(savingState[type]) {
      // Queue another save after current one completes
      saveTimeouts[type] = setTimeout(function(){
        doSave(section, type, data, onSuccess);
      }, 500);
      return;
    }

    savingState[type] = true;
    showStatus(section, 'saving');

    $.ajax({
      url: wellwebGeneralSettings.ajaxUrl,
      type: 'POST',
      data: data,
      success: function(response){
        savingState[type] = false;
        if(response.success) {
          showStatus(section, 'saved');
          if(onSuccess) onSuccess();
        } else {
          showStatus(section, 'error', response.data?.message || 'Save failed');
        }
      },
      error: function(xhr, status, error){
        savingState[type] = false;
        showStatus(section, 'error', error || 'Network error');
      }
    });
  }

  function showStatus(section, status, message){
    const statusEl = section.find('.ww-autosave-status');
    statusEl.stop(true, true).css('opacity', 1).removeClass('--saving --saved --error');

    if(status === 'saving') {
      statusEl.addClass('--saving').html('<span class="dashicons dashicons-update ww-spin"></span> Saving...');
    } else if(status === 'saved') {
      statusEl.addClass('--saved').html('<span class="dashicons dashicons-yes"></span> Saved');
      // Auto-hide after 2 seconds
      setTimeout(function(){
        statusEl.fadeOut(300, function(){
          $(this).html('').css('opacity', 1);
        });
      }, 2000);
    } else if(status === 'error') {
      statusEl.addClass('--error').html('<span class="dashicons dashicons-warning"></span> ' + (message || 'Failed'));
    }
  }

});
