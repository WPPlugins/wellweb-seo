/**
 * Brand screen repeaters — contact points and offices.
 *
 * "Add" clones the row in the repeater's <template>, giving it an index no
 * other row has; "Remove" drops the row. The indexes need only be unique, not
 * sequential: the settings sanitizer re-numbers the rows on save.
 */
(function () {
  'use strict';

  var next = Date.now();

  document.addEventListener('click', function (event) {
    var add = event.target.closest('.wellweb-repeater__add');
    if (add) {
      var repeater = add.closest('.wellweb-repeater');
      var template = repeater.querySelector('.wellweb-repeater__template');
      var row = template.content.firstElementChild.cloneNode(true);
      var index = String(next++);
      row.querySelectorAll('[name]').forEach(function (input) {
        input.name = input.name.replace('[__i__]', '[' + index + ']');
      });
      repeater.querySelector('.wellweb-repeater__rows').appendChild(row);
      var first = row.querySelector('input');
      if (first) {
        first.focus();
      }
      return;
    }

    var remove = event.target.closest('.wellweb-repeater__remove');
    if (remove) {
      remove.closest('.wellweb-repeater__row').remove();
    }
  });
})();
