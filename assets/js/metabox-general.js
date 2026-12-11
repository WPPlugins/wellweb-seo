jQuery(function($){
  $('body').on('click', '#ww-seo-tabs > *', function(e){
    e.preventDefault();

    const item = $(this),
          siblings = item.siblings(),
          tabs = $('#wellweb-seo-header .ww-tab');

    siblings.removeClass('current');
    item.addClass('current');


    tabs.removeClass('current')
    .eq( item.index() )
    .addClass('current');
  })
  .find('> :first-child')
  .trigger('click');

});
