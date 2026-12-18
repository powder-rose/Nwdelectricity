(function () {
  'use strict';
  var about = document.getElementById('nwd-about');
  if (!about) { return; }
  about.addEventListener('click', function (event) {
    var link = event.target.closest('[data-about-service]');
    var select = document.getElementById('nwd-about-service');
    if (!link || !select || !about.contains(link)) { return; }
    select.value = link.getAttribute('data-about-service');
  });
}());
