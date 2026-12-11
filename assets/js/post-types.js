jQuery(function($){
  var holder = $('#wellweb-seo-post-types'),
      cont   = $('#wellweb-seo-post-types-list');
  
  cont
  .on('change', 'input', function(){
    var inputs = cont.find('input:checked'),
        values = [];

    inputs.each(function( i, input ) {

      values.push( $(input).val() );
    });

    holder.val( JSON.stringify(values) );
  })
  .on('click', 'button', function(event){
    event.preventDefault();

    var inputs  = cont.find('input'),
        checked = inputs.filter(':checked'),
        notChecked = inputs.not( checked );
    
    if( checked.length > notChecked.length ) {
      checked.prop('checked', false);
    }
    else {
      notChecked.prop('checked', true );
    }

    inputs.first().trigger('change');

  });
});