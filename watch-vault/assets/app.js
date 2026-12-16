(function () {
  'use strict';

  // Selects that apply themselves.
  document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () { el.form.submit(); });
  });

  // Ask before destructive forms.
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (!confirm(f.getAttribute('data-confirm'))) e.preventDefault();
    });
  });

  // Gallery: thumbnails swap the main photo.
  var main = document.getElementById('main-img');
  var cap = document.getElementById('main-caption');
  document.querySelectorAll('.thumb').forEach(function (t) {
    t.addEventListener('click', function () {
      var id = t.getAttribute('data-id');
      main.src = '?p=img&s=medium&id=' + id;
      main.parentNode.href = '?p=img&s=full&id=' + id;
      if (cap) cap.textContent = t.getAttribute('data-caption');
      document.querySelectorAll('.thumb.on').forEach(function (o) { o.classList.remove('on'); });
      t.classList.add('on');
    });
  });

  // Lightbox for full-size photos.
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-lightbox]');
    if (!a || e.metaKey || e.ctrlKey) return;
    e.preventDefault();
    var box = document.createElement('div');
    box.className = 'lightbox';
    var img = document.createElement('img');
    img.src = a.href;
    img.alt = '';
    box.appendChild(img);
    var close = function () { box.remove(); document.removeEventListener('keydown', esc); };
    var esc = function (k) { if (k.key === 'Escape') close(); };
    box.addEventListener('click', close);
    document.addEventListener('keydown', esc);
    document.body.appendChild(box);
  });

  // Photo picker: previews, drag and drop.
  document.querySelectorAll('[data-drop]').forEach(function (zone) {
    var input = zone.querySelector('input[type=file]');
    var previews = zone.querySelector('[data-previews]');
    var show = function () {
      previews.innerHTML = '';
      Array.prototype.forEach.call(input.files, function (f) {
        if (!/^image\//.test(f.type)) return;
        var img = document.createElement('img');
        img.src = URL.createObjectURL(f);
        img.title = f.name;
        previews.appendChild(img);
      });
    };
    input.addEventListener('change', show);
    ['dragenter', 'dragover'].forEach(function (ev) {
      zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.add('over'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.remove('over'); });
    });
    zone.addEventListener('drop', function (e) {
      if (e.dataTransfer && e.dataTransfer.files.length) {
        input.files = e.dataTransfer.files;
        show();
      }
    });
  });

  // Warn before leaving an edit form with unsaved changes.
  var form = document.getElementById('watch-form');
  if (form) {
    var dirty = false;
    form.addEventListener('input', function () { dirty = true; });
    form.addEventListener('change', function () { dirty = true; });
    form.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (e) {
      if (dirty) { e.preventDefault(); e.returnValue = ''; }
    });
  }
})();
