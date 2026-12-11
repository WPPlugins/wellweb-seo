jQuery(function($){

  // robots
  var robots = $('#robots-result'),
      robotsOptions = $('#wellweb-seo-robots-options');
  
  robotsOptions
  .on('input', 'input[name!="robots"],select[name!="robots"]', function(event){

    event.stopPropagation();

    var $this   = $(this),
        name    = $this.attr('name'),
        val     = $this.val(),
        $label  = $this.closest('.ww-col'),
        $target = $label.find('[name="robots"]'),
        prefix  = $target.data('prefix');

    var newVal;
    switch( prefix ) {
      case "max-snippet":
      case "max-image-preview":
      case "max-video-preview":            
        newVal = prefix + ':' + val;
        break;
      case "unavailable_after":
        var _date = $label.find('[type="date"]').val();
        var _time = $label.find('[type="time"]').val();
        
        var vals = [];
        if( _date ) vals.push( _date );
        if( _date && _time ) vals.push( _time );

        newVal = prefix + ':' + vals.join(' '); 
        break;
    }

    var isChecked = $target.prop('checked');
    $target.prop('value', newVal ).trigger('change');
  })
  // update result
  .on('change', 'input', function(event){

    var $this = $(this),

        inputs = robotsOptions.find('[name="robots"]'),
        values = [],
        result = '';
        

    if( $this.data('value') ) {
      var toSet = $this.data('value').split(',');
      
      $.each( toSet, function(i,v){
        inputs.filter('[value="' + v + '"]').prop('checked', true );
      });
    }

    if( $this.data('unset') ) {
      var toUnset = $this.data('unset').split(',');

      $.each( toUnset, function(i,v){
        inputs.filter('[value="' + v + '"]').prop('checked', false );
      });
    }

    inputs.filter(':checked').each( function(i,input){
      values.push( $(input).val() );
    });

    result = values.join(',');

    robots.val( result );
    // The tag strip that echoed these values underneath is gone: the chips
    // are the directives AND the preview, so it was the same list twice.
  });


  robotsOptions.find('[name!="robots"]').each(function(i,e){ $(e).trigger('input') });
});