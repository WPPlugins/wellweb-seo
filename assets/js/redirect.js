jQuery(function(){
  let jqXHR;
  let highlightedIndex = -1;

  jQuery('body')
  .on('click', '.wellweb-seo-redirect--toggle', function(){
    const btn = jQuery( this ),
          wrap = btn.closest('.wellweb-seo-redirect'),
          code = wrap.find('.wellweb-seo-redirect--code'),
          input = wrap.find('.wellweb-seo-redirect--input'),
          label = wrap.find('.wellweb-seo-redirect--label');

    btn.toggleClass('--is-on');

    if( btn.hasClass('--is-on') ) {
      code.val( btn.data('code') || code.val() || 301 );

      input.val( btn.data('to') || "" );

      // Use text() to safely display stored label data
      label.text( btn.data('label') || input.val() || "" );
    }
    else {
      btn.data({
        code: code.val(),
        to: input.val(),
        label: label.text() // Store text content, not HTML
      });

      code.val('');
      input.val('');
      label.empty();
    }
  })
  .on('input', '.wellweb-seo-redirect--search, .add-search, .edit-search', function(){
    const search = jQuery( this ),
          wrap = search.closest('.wellweb-seo-redirect, .target-search-wrapper'),
          ul = wrap.find('.wellweb-seo-redirect--list, .search-dropdown');

    const value = search.val().trim();

    if( !value || value.length < 3 ) {
      hideList( ul, wrap );
      if( value.length > 0 && value.length < 3 ) {
        ul.html('<li class="loading-indicator">Type at least 3 characters...</li>');
        showList( ul, wrap );
      }
      return;
    }

    showList( ul, wrap );
    highlightedIndex = -1;

    if( jqXHR && jqXHR.readyState != 4 ) {
      jqXHR.abort();
    }

    // Get list of already used target IDs/URLs for highlighting
    const usedTargets = getUsedTargets();

    jqXHR = jQuery.ajax({
      url: ajaxurl,
      cache: false,
      data: {
        action: 'wellweb-seo-post-search',
        search: value,
        nonce: wellwebRedirectSettings.nonce
      },
      beforeSend: function(){
        search.addClass('--loading');
        ul.html('<li class="loading-indicator">Searching...</li>');
      },
      success: function( response, status, jqXHR ){
        const list = [];

        let url = '';
        if( value.match( /^http[s]{0,1}:\/\// ) ) {
          url = value;
        }
        else {
          url = location.protocol + '//' + location.host;
          if( !value.match( /^\// ) ) {
            url += '/';
          }
          url += value;
        }

        // Create URL option with safe DOM methods
        const urlLi = jQuery( '<li></li>' )
          .addClass('--option')
          .attr('data-url', url )
          .attr('data-type', 'url')
          .attr('data-title', url);

        // Check if this URL is already used
        if( usedTargets.indexOf(url) !== -1 ) {
          urlLi.addClass('--used');
          urlLi.append( jQuery('<span>').addClass('used-badge').text('used') );
        }

        urlLi.append( jQuery( '<code>' ).text( 'URL' ) );
        urlLi.append( ' ' );
        urlLi.append( document.createTextNode( url ) );
        list.push( urlLi );

        if( response.length ) {
          for( let i = 0; i < response.length; i++ ) {
            const postId = String(response[i].ID);
            const isUsed = usedTargets.indexOf(postId) !== -1;

            // Create post option with safe DOM methods
            const postLi = jQuery( '<li></li>' )
              .addClass('--option')
              .attr('data-id', response[i].ID )
              .attr('data-url', response[i].url )
              .attr('data-type', response[i].post_type )
              .attr('data-title', response[i].post_title );

            if( isUsed ) {
              postLi.addClass('--used');
              postLi.append( jQuery('<span>').addClass('used-badge').text('used') );
            }

            postLi.append( jQuery( '<code>' ).text( response[i].post_type ) );
            postLi.append( ' ' );
            postLi.append( document.createTextNode( response[i].post_title ) );
            list.push( postLi );
          }
        }

        ul.html( list );
        highlightedIndex = -1;

      },
      complete: function(){
        search.removeClass('--loading');
      }
    });
  })
  .on('focus', '.wellweb-seo-redirect--search, .add-search, .edit-search', function(){
    const search = jQuery( this ),
          wrap = search.closest('.wellweb-seo-redirect, .target-search-wrapper'),
          ul = wrap.find('.wellweb-seo-redirect--list, .search-dropdown');

    if( search.val() && search.val().length >= 3 ) {
      showList( ul, wrap );
    }
  })
  // Use mousedown instead of click to fire before blur
  .on('mousedown', 'li.--option', function(e){
    e.preventDefault(); // Prevent blur from firing

    const li = jQuery( this );
    selectOption( li );
  })
  // Keyboard navigation
  .on('keydown', '.wellweb-seo-redirect--search, .add-search, .edit-search', function(e){
    const search = jQuery( this ),
          wrap = search.closest('.wellweb-seo-redirect, .target-search-wrapper'),
          ul = wrap.find('.wellweb-seo-redirect--list, .search-dropdown'),
          items = ul.find('li.--option');

    if( !items.length ) return;

    // Arrow down
    if( e.keyCode === 40 ) {
      e.preventDefault();
      highlightedIndex = Math.min(highlightedIndex + 1, items.length - 1);
      updateHighlight(items);
    }
    // Arrow up
    else if( e.keyCode === 38 ) {
      e.preventDefault();
      highlightedIndex = Math.max(highlightedIndex - 1, 0);
      updateHighlight(items);
    }
    // Enter
    else if( e.keyCode === 13 ) {
      e.preventDefault();
      if( highlightedIndex >= 0 && highlightedIndex < items.length ) {
        selectOption( items.eq(highlightedIndex) );
      }
    }
    // Escape
    else if( e.keyCode === 27 ) {
      hideList( ul, wrap );
      search.blur();
    }
  })
  .on('blur', '.wellweb-seo-redirect--search, .add-search, .edit-search', function(e){
    const search = jQuery( this ),
          wrap = search.closest('.wellweb-seo-redirect, .target-search-wrapper'),
          ul = wrap.find('.wellweb-seo-redirect--list, .search-dropdown');

    // Delay hiding to allow mousedown to fire first
    setTimeout(function(){
      hideList( ul, wrap );
    }, 150);
  });


  function selectOption( li ) {
    const id = li.data('id'),
          url = li.data('url'),
          type = li.data('type'),
          title = li.data('title');

    const wrap = li.closest('.wellweb-seo-redirect, .target-search-wrapper, .add-row'),
          search = wrap.find('.wellweb-seo-redirect--search, .add-search'),
          input = wrap.find('.wellweb-seo-redirect--input, .add-to'),
          label = wrap.find('.wellweb-seo-redirect--label'),
          targetType = wrap.find('.add-target-type'),
          targetTitle = wrap.find('.add-target-title'),
          ul = wrap.find('.wellweb-seo-redirect--list, .search-dropdown');

    if( id ) {
      input.val( id );
    }
    else {
      input.val( url );
    }

    // Store type and title for new add row
    if( targetType.length ) {
      targetType.val( type || 'url' );
    }
    if( targetTitle.length ) {
      targetTitle.val( title || url );
    }

    // For old-style label (backwards compat)
    if( label.length ) {
      const link = jQuery( '<a>' )
        .attr({
          href: url,
          target: "_blank"
        });
      li.contents().clone().appendTo( link );
      label.empty().append( link );
    }

    input.trigger('change');
    search.val('');
    hideList( ul, wrap );
    highlightedIndex = -1;
  }

  function updateHighlight( items ) {
    items.removeClass('--highlighted');
    if( highlightedIndex >= 0 && highlightedIndex < items.length ) {
      items.eq(highlightedIndex).addClass('--highlighted');
      // Scroll into view if needed
      const item = items.eq(highlightedIndex);
      const container = item.closest('ul');
      if( item.length && container.length ) {
        const itemTop = item.position().top;
        const itemHeight = item.outerHeight();
        const containerHeight = container.height();
        const scrollTop = container.scrollTop();

        if( itemTop < 0 ) {
          container.scrollTop(scrollTop + itemTop);
        } else if( itemTop + itemHeight > containerHeight ) {
          container.scrollTop(scrollTop + itemTop + itemHeight - containerHeight);
        }
      }
    }
  }

  function hideList( ul, wrap ){
    ul.fadeOut(100);
    if( wrap ) {
      wrap.removeClass('--active');
    }
  }

  function showList( ul, wrap ){
    ul.stop().fadeIn(100);
    if( wrap ) {
      wrap.addClass('--active');
    }
  }

  // Get list of already used target IDs/URLs from existing redirects
  function getUsedTargets(){
    const targets = [];

    // Check redirects table (options page)
    jQuery('.wellweb-redirect-table .redirect-row').each(function(){
      const toVal = jQuery(this).find('.redirect-to').val();
      if( toVal ) {
        targets.push( String(toVal) );
      }
    });

    // Check metabox redirects (post editor)
    jQuery('.wellweb-seo-redirect--input').each(function(){
      const toVal = jQuery(this).val();
      if( toVal ) {
        targets.push( String(toVal) );
      }
    });

    return targets;
  }

});
