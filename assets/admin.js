// Barre d'outils de l'éditeur + sélecteur de médias (aucune dépendance).

function insertAtCursor(area, html) {
  var s = area.selectionStart, e = area.selectionEnd;
  area.value = area.value.slice(0, s) + html + area.value.slice(e);
  area.focus();
  area.selectionStart = area.selectionEnd = s + html.length;
}

function mediaHtml(url, kind, name) {
  var safeName = name.replace(/"/g, '&quot;');
  if (kind === 'images') {
    return '<figure>\n  <img src="' + url + '" alt="' + safeName + '">\n'
      + '  <figcaption>' + safeName + '</figcaption>\n</figure>\n';
  }
  if (kind === 'videos') {
    return '<video src="' + url + '" controls preload="metadata"></video>\n';
  }
  if (kind === 'audio' || /\.(mp3|ogg|wav|m4a|flac)$/i.test(url)) {
    return '<figure>\n  <figcaption>' + safeName + '</figcaption>\n'
      + '  <audio src="' + url + '" controls preload="metadata"></audio>\n</figure>\n';
  }
  return '<a href="' + url + '">' + safeName + '</a>\n';
}

document.querySelectorAll('.toolbar').forEach(function (bar) {
  var area = document.getElementById(bar.dataset.target);
  if (!area) return;
  var actions = [
    ['Gras', '<strong>', '</strong>'],
    ['Italique', '<em>', '</em>'],
    ['Titre', '<h2>', '</h2>'],
    ['Lien', '<a href="https://">', '</a>'],
    ['Code', '<pre><code>', '</code></pre>'],
    ['Liste', '<ul>\n<li>', '</li>\n</ul>'],
    ['Citation', '<blockquote>', '</blockquote>']
  ];
  actions.forEach(function (a) {
    var b = document.createElement('button');
    b.type = 'button';
    b.textContent = a[0];
    b.addEventListener('click', function () {
      var s = area.selectionStart, e = area.selectionEnd;
      var sel = area.value.slice(s, e) || 'texte';
      area.value = area.value.slice(0, s) + a[1] + sel + a[2] + area.value.slice(e);
      area.focus();
    });
    bar.appendChild(b);
  });
});

// Sélecteur de médias : clic = insertion, envoi = upload AJAX + insertion.
document.querySelectorAll('.media-picker').forEach(function (picker) {
  var area = document.getElementById(picker.dataset.target);
  if (!area) return;
  var grid = picker.querySelector('.media-pick-grid');

  function bindPick(btn) {
    btn.addEventListener('click', function () {
      insertAtCursor(area, mediaHtml(btn.dataset.url, btn.dataset.kind, btn.dataset.name));
    });
  }
  grid.querySelectorAll('.media-pick').forEach(bindPick);

  var fileInput = picker.querySelector('.media-file');
  var uploadBtn = picker.querySelector('.media-upload');
  uploadBtn.addEventListener('click', function () {
    if (!fileInput.files.length) {
      fileInput.click();
      return;
    }
    var csrf = document.querySelector('input[name="csrf"]');
    var data = new FormData();
    data.append('csrf', csrf ? csrf.value : '');
    data.append('file', fileInput.files[0]);
    uploadBtn.disabled = true;
    fetch(picker.dataset.uploadUrl, { method: 'POST', body: data })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        uploadBtn.disabled = false;
        if (!res.ok) {
          alert(res.error || 'Erreur');
          return;
        }
        insertAtCursor(area, mediaHtml(res.url, res.kind, res.name));
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'media-pick';
        btn.dataset.url = res.url;
        btn.dataset.kind = res.kind;
        btn.dataset.name = res.name;
        if (res.kind === 'images') {
          var img = document.createElement('img');
          img.src = res.url;
          img.alt = '';
          btn.appendChild(img);
        }
        var label = document.createElement('span');
        label.textContent = res.name;
        btn.appendChild(label);
        grid.prepend(btn);
        bindPick(btn);
        fileInput.value = '';
      })
      .catch(function () {
        uploadBtn.disabled = false;
        alert('Erreur réseau');
      });
  });
});
