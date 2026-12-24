// v8.9.0 Profilbild-/Banner-Editor: Drag&Drop, Vorschau (rund+eckig),
// Zuschneiden per Ziehen, Zoom (Slider/Knoepfe/Pinch), Drehen, Reset.
// Ergebnis als Canvas-Data-URL im Hidden-Feld; Server validiert erneut.
(function () {
  'use strict';
  document.querySelectorAll('[data-image-editor]').forEach(function (root) {
    var kind = root.getAttribute('data-image-editor'); // avatar|banner
    var outW = kind === 'avatar' ? 512 : 1600;
    var outH = kind === 'avatar' ? 512 : 400;
    var fileInput = root.querySelector('[data-editor-file]');
    var drop = root.querySelector('[data-editor-drop]');
    var canvas = root.querySelector('[data-editor-canvas]');
    var ctx = canvas.getContext('2d');
    var hidden = root.querySelector('[data-editor-data]');
    var removeBox = root.querySelector('[data-editor-remove]');
    var info = root.querySelector('[data-editor-info]');
    var zoomRange = root.querySelector('[data-editor-zoom]');
    var qualityRange = root.querySelector('[data-editor-quality]');
    var previews = root.querySelectorAll('[data-editor-preview]');
    var img = null, fileName = '', fileSize = 0, dirty = false;
    var zoom = 1, rot = 0, offX = 0, offY = 0;
    var pointers = new Map(), pinchDist = 0, lastX = 0, lastY = 0;

    function fmtBytes(n) {
      if (n > 1048576) return (n / 1048576).toFixed(1).replace('.', ',') + ' MB';
      return Math.max(1, Math.round(n / 1024)) + ' KB';
    }
    function baseScale() {
      var w = rot % 180 === 0 ? img.naturalWidth : img.naturalHeight;
      var h = rot % 180 === 0 ? img.naturalHeight : img.naturalWidth;
      return Math.max(canvas.width / w, canvas.height / h);
    }
    function clampOffsets() {
      if (!img) return;
      var s = baseScale() * zoom;
      var w = (rot % 180 === 0 ? img.naturalWidth : img.naturalHeight) * s;
      var h = (rot % 180 === 0 ? img.naturalHeight : img.naturalWidth) * s;
      var mx = Math.max(0, (w - canvas.width) / 2), my = Math.max(0, (h - canvas.height) / 2);
      offX = Math.max(-mx, Math.min(mx, offX));
      offY = Math.max(-my, Math.min(my, offY));
    }
    function draw(target, tw, th) {
      var c = target.getContext('2d');
      c.clearRect(0, 0, tw, th);
      c.fillStyle = '#1e1b4b'; c.fillRect(0, 0, tw, th);
      if (!img) return;
      var s = baseScale() * zoom * (tw / canvas.width);
      c.save();
      c.translate(tw / 2 + offX * (tw / canvas.width), th / 2 + offY * (th / canvas.height));
      c.rotate(rot * Math.PI / 180);
      c.scale(s, s);
      c.drawImage(img, -img.naturalWidth / 2, -img.naturalHeight / 2);
      c.restore();
    }
    function render() {
      clampOffsets();
      draw(canvas, canvas.width, canvas.height);
      previews.forEach(function (p) { draw(p, p.width, p.height); });
      if (img && info) {
        var q = qualityRange ? parseFloat(qualityRange.value) : 0.88;
        info.textContent = fileName + ' · Original ' + img.naturalWidth + '×' + img.naturalHeight +
          (fileSize ? ' (' + fmtBytes(fileSize) + ')' : '') + ' → Ausgabe ' + outW + '×' + outH +
          ', Qualität ' + Math.round(q * 100) + ' %' + (dirty ? ' · wird beim Speichern übernommen' : '');
      }
    }
    function loadFile(file) {
      if (!file) return;
      if (!/^image\/(jpeg|png|gif|webp)$/.test(file.type)) {
        if (info) info.textContent = 'Nur JPG, PNG, GIF oder WebP erlaubt.';
        return;
      }
      if (file.size > 8 * 1048576) {
        if (info) info.textContent = 'Das Bild darf höchstens 8 MB groß sein.';
        return;
      }
      fileName = file.name; fileSize = file.size;
      var url = URL.createObjectURL(file);
      var im = new Image();
      im.onload = function () {
        img = im; zoom = 1; rot = 0; offX = 0; offY = 0; dirty = true;
        if (zoomRange) zoomRange.value = '1';
        if (removeBox) removeBox.checked = false;
        root.classList.add('has-image');
        render();
        URL.revokeObjectURL(url);
      };
      im.onerror = function () { if (info) info.textContent = 'Bild konnte nicht geladen werden.'; };
      im.src = url;
    }
    if (fileInput) fileInput.addEventListener('change', function () { loadFile(fileInput.files[0]); });
    if (drop) {
      ['dragenter', 'dragover'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('drag-over'); });
      });
      ['dragleave', 'drop'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('drag-over'); });
      });
      drop.addEventListener('drop', function (e) {
        var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
        if (f && fileInput) { try { fileInput.files = e.dataTransfer.files; } catch (err) {} }
        loadFile(f);
      });
    }
    // Ziehen + Pinch (Pointer Events, touch-freundlich)
    canvas.addEventListener('pointerdown', function (e) {
      canvas.setPointerCapture(e.pointerId);
      pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
      lastX = e.clientX; lastY = e.clientY;
      if (pointers.size === 2) {
        var p = Array.from(pointers.values());
        pinchDist = Math.hypot(p[0].x - p[1].x, p[0].y - p[1].y);
      }
    });
    canvas.addEventListener('pointermove', function (e) {
      if (!pointers.has(e.pointerId) || !img) return;
      pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
      var rect = canvas.getBoundingClientRect();
      var ratio = canvas.width / rect.width;
      if (pointers.size === 2) {
        var p = Array.from(pointers.values());
        var d = Math.hypot(p[0].x - p[1].x, p[0].y - p[1].y);
        if (pinchDist > 0) setZoom(zoom * d / pinchDist);
        pinchDist = d;
      } else {
        offX += (e.clientX - lastX) * ratio;
        offY += (e.clientY - lastY) * ratio;
        dirty = true; render();
      }
      lastX = e.clientX; lastY = e.clientY;
    });
    ['pointerup', 'pointercancel'].forEach(function (ev) {
      canvas.addEventListener(ev, function (e) { pointers.delete(e.pointerId); pinchDist = 0; });
    });
    function setZoom(z) {
      zoom = Math.max(1, Math.min(3, z));
      if (zoomRange) zoomRange.value = String(zoom);
      dirty = true; render();
    }
    if (zoomRange) zoomRange.addEventListener('input', function () { setZoom(parseFloat(zoomRange.value)); });
    if (qualityRange) qualityRange.addEventListener('input', render);
    root.querySelectorAll('[data-editor-action]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var a = btn.getAttribute('data-editor-action');
        if (a === 'zoom-in') setZoom(zoom + 0.15);
        if (a === 'zoom-out') setZoom(zoom - 0.15);
        if (a === 'rotate' && img) { rot = (rot + 90) % 360; offX = 0; offY = 0; dirty = true; render(); }
        if (a === 'reset' && img) { zoom = 1; rot = 0; offX = 0; offY = 0; if (zoomRange) zoomRange.value = '1'; dirty = true; render(); }
        if (a === 'remove') {
          img = null; dirty = false; hidden.value = '';
          if (fileInput) fileInput.value = '';
          if (removeBox) removeBox.checked = true;
          root.classList.remove('has-image');
          if (info) info.textContent = 'Wird beim Speichern entfernt.';
          render();
        }
      });
    });
    // Bestehendes lokales Bild in den Editor laden (neu zuschneiden).
    var existing = root.getAttribute('data-existing-src');
    if (existing) {
      var im2 = new Image();
      im2.onload = function () {
        img = im2; fileName = 'Aktuelles Bild'; fileSize = 0; dirty = false;
        root.classList.add('has-image'); render();
      };
      im2.src = existing;
    } else {
      render();
    }
    var form = root.closest('form');
    if (form) form.addEventListener('submit', function () {
      if (img && dirty) {
        var out = document.createElement('canvas');
        out.width = outW; out.height = outH;
        draw(out, outW, outH);
        var q = qualityRange ? parseFloat(qualityRange.value) : 0.88;
        var data = out.toDataURL('image/webp', q);
        if (data.indexOf('data:image/webp') !== 0) data = out.toDataURL('image/jpeg', q);
        hidden.value = data;
        if (fileInput) fileInput.value = ''; // Canvas-Ergebnis hat Vorrang
      }
    });
  });
})();
