// Barre d'outils de l'éditeur + sélecteur de médias (aucune dépendance).

function insertAtCursor(area, html) {
  if (window.pistacheVisualInsert && area.id === 'content'
      && window.pistacheVisualInsert(html)) return;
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

// Editeur visuel (Quill, auto-heberge) : articles uniquement.
// Le HTML complexe (canvas, script, colonnes...) reste en mode HTML :
// Quill normaliserait et perdrait ces elements. Les lecteurs video et
// audio, eux, sont declares comme blocs Quill : sans cela, Quill les
// supprimerait a l'ouverture comme a l'insertion via "Inserer un media".
(function () {
  var area = document.getElementById('content');
  var holder = document.getElementById('quill-editor');
  if (!area || !holder || typeof Quill === 'undefined') return;
  var BlockEmbed = Quill.import('blots/block/embed');
  class VideoBlot extends BlockEmbed {
    static create(value) {
      var node = super.create();
      node.setAttribute('src', (value && value.src) || value);
      node.setAttribute('controls', '');
      node.setAttribute('preload', 'metadata');
      return node;
    }
    static value(node) { return { src: node.getAttribute('src') }; }
  }
  VideoBlot.blotName = 'pistache-video';
  VideoBlot.tagName = 'video';
  class AudioBlot extends BlockEmbed {
    static create(value) {
      var node = super.create();
      node.setAttribute('src', (value && value.src) || value);
      node.setAttribute('controls', '');
      node.setAttribute('preload', 'metadata');
      return node;
    }
    static value(node) { return { src: node.getAttribute('src') }; }
  }
  AudioBlot.blotName = 'pistache-audio';
  AudioBlot.tagName = 'audio';
  Quill.register(VideoBlot);
  Quill.register(AudioBlot);
  var quill = new Quill(holder, {
    theme: 'snow',
    modules: { toolbar: [
      [{ header: [2, 3, false] }],
      ['bold', 'italic', 'underline', 'strike'],
      [{ list: 'ordered' }, { list: 'bullet' }],
      ['blockquote', 'code-block', 'link'],
      [{ align: [] }], ['clean']
    ] }
  });
  var visual = false;
  var htmlBox = document.getElementById('html-editor');
  function cleanHtml(html) {
    return html
      .replace(/&nbsp;/g, ' ')
      .replace(/<p>(\s|<br\s*\/?>)*<\/p>/g, '')
      .replace(/></g, '>\n<')
      .trim();
  }
  function complex(html) {
    // Tout ce que Quill ne sait pas relire sans perte ouvre en HTML brut :
    // canvas/script/tableau/colonnes (div), figure avec legende, iframe,
    // separateur, details/section, et toute classe maison (ex. text-center)
    // que Quill effacerait. Les classes ql-* de Quill restent en visuel.
    return /<(canvas|script|table|div|figure|iframe|hr|details|section)[\s>]/i.test(html)
      || /class\s*=\s*"(?!ql-)[^"]*"/i.test(html);
  }
  function toVisual() {
    quill.clipboard.dangerouslyPasteHTML(area.value || '<p></p>');
    visual = true;
    holder.style.display = '';
    var bar = holder.parentNode.querySelector('.ql-toolbar');
    if (bar) bar.style.display = '';
    htmlBox.style.display = 'none';
  }
  function toHtml() {
    if (visual) area.value = cleanHtml(quill.getSemanticHTML());
    visual = false;
    holder.style.display = 'none';
    var bar = holder.parentNode.querySelector('.ql-toolbar');
    if (bar) bar.style.display = 'none';
    htmlBox.style.display = '';
  }
  area.form.addEventListener('submit', function () {
    if (visual) area.value = cleanHtml(quill.getSemanticHTML());
  });
  window.pistacheVisualInsert = function (html) {
    if (!visual) return false;
    var range = quill.getSelection(true);
    var img = html.match(/<img src="([^"]+)"(?: alt="([^"]*)")?/);
    var video = html.match(/<video src="([^"]+)"/);
    var audio = html.match(/<audio src="([^"]+)"/);
    if (img) {
      quill.insertEmbed(range.index, 'image', img[1]);
      // Conserver le texte alternatif (la legende figure reste au HTML brut).
      var node = quill.root.querySelector('img[src="' + img[1] + '"]');
      if (node && img[2]) node.setAttribute('alt', img[2].replace(/&quot;/g, '"'));
    } else if (video) {
      quill.insertEmbed(range.index, 'pistache-video', { src: video[1] });
    } else if (audio) {
      quill.insertEmbed(range.index, 'pistache-audio', { src: audio[1] });
    } else {
      quill.clipboard.dangerouslyPasteHTML(range.index, html);
    }
    return true;
  };
  var toggle = document.getElementById('quill-toggle');
  if (toggle) {
    toggle.addEventListener('change', function () {
      if (toggle.checked) {
        if (complex(area.value) && !confirm(
          'Cet article contient du HTML que Quill ne sait pas gerer '
          + '(script, tableau, canvas, colonnes...). '
          + "L'editeur visuel risque de le simplifier. Continuer ?")) {
          toggle.checked = false;
          return;
        }
        toVisual();
      } else {
        toHtml();
      }
    });
    if (toggle.checked) { toVisual(); } else { toHtml(); }
  } else if (complex(area.value)) { toHtml(); } else { toVisual(); }
})();
