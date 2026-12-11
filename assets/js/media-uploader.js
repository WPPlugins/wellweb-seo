(function($){
  $(function(){
    $(document).on('click', '.wellweb-seo-btn-media', function(e){
      e.preventDefault();

      var $btn = $(this);
      var targetSelector = $btn.data('target');
      var $target = $(targetSelector);
      if(!$target.length) return;

      var frame = wp.media({
        title: 'Select image',
        button: { text: 'Use this image' },
        multiple: false
      });

      frame.on('select', function(){
        var attachment = frame.state().get('selection').first().toJSON();
        if(attachment && attachment.url){
          $target.val(attachment.url).trigger('change');
        }
      });

      frame.open();
    });
  });
})(jQuery);


