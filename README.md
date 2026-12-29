# Pistache

Blog personnel sans base de données : HTML, CSS, PHP et un peu de
JavaScript. **Toutes les données sont dans des fichiers JSON** (`data/`).

Volontairement absent : flux RSS, commentaires, tags, catégories.

## Installation

1. Déposez le contenu de ce dossier à la racine du site (là où se trouve
   l'actuel `index.html`, à retirer ou renommer).
2. Droits d'écriture pour PHP sur : `data/`, `pages/`, `uploads/`
   (et leurs sous-dossiers).
3. Ouvrez `https://votre-site.example/admin` **immédiatement après le
   transfert** : tant qu'aucun compte n'existe, le premier visiteur de
   cette page crée le compte administrateur (mot de passe de 10 caractères
   minimum).
4. C'est tout. Aucune base de données à créer.

Prérequis : PHP 8.0+ (8.1 recommandé), Apache/LiteSpeed avec `mod_rewrite`
pour les URLs propres. Sans réécriture, le blog fonctionne aussi en
`index.php?route=article/mon-article`. Les `.htaccess` fournis sont
compatibles PHP-FPM et Apache 2.2/2.4. Chez certains hébergeurs
(ex. IONOS mutualisé), ajoutez `RewriteBase /` après `RewriteEngine On`
dans le `.htaccess` racine si le blog est à la racine du domaine, puis
cochez « URLs propres » dans les Réglages de l'administration.

Test local :

```
php -S localhost:8000 router.php
```

## Ce que contient le blog

- **Articles** : création, modification, suppression, brouillon/publié,
  slug automatique, date, langue de l'article, pagination. La première
  image du contenu devient l'image de couverture dans le flux.
- **Recherche** plein texte (titre + contenu), insensible aux accents :
  `/search?q=developpement`.
- **Multi-utilisateurs** avec autorisations par case à cocher :
  - `create` — édition : créer des articles
  - `edit` — modification : modifier ses articles
  - `edit_all` — modification : modifier tous les articles
  - `delete` — suppression : articles, pages, médias
  - `media` — envoyer et gérer les médias
  - `pages` — pages statiques HTML
  - `admin` — tout : utilisateurs, réglages, thèmes, pages PHP
- **Pages statiques** : fichier HTML ou PHP dans `pages/`, référencé dans
  `data/pages.json`, avec langue (ou toutes les langues) et statut
  brouillon/publié comme les articles. Deux options indépendantes :
  affichable dans le menu, et/ou incluse dans le flux des articles de la
  page d'accueil (à sa date, comme un article, mais le lien mène à la page).
  Une page PHP peut contenir du HTML, du PHP et du JavaScript libres —
  **réservée aux administrateurs**,
  car c'est du code exécuté par le serveur.
- **Éditeur** : les articles s'écrivent dans un éditeur visuel
  (Quill, hébergé localement, sans CDN) ; une case « Quill » par
  article permet de repasser en HTML brut pour un script ou un
  tableau. Les pages statiques gardent la barre de boutons HTML
  (gras, italique, titre, lien, code, liste, citation). Les médias
  s'insèrent par le bouton « Insérer un média » de Pistache.
- **Liens internes par slug** : `<a href="mon-article">` pointe vers
  l'article ou la page portant ce slug, avec ou sans réécriture d'URLs.
  Le slug doit être exact, sinon le lien reste tel quel.
- **Médias** : dans l'éditeur d'article et de page, un sélecteur permet
  d'envoyer un fichier ou de cliquer un média déjà envoyé pour l'insérer
  à la position du curseur, avec la bonne URL. Envoi d'images, vidéos
  (MP4/WebM/MOV/M4V), fichiers musicaux (MP3/OGG/WAV/M4A/FLAC, lecteur
  audio) et documents (types vérifiés par extension et type MIME, nom de
  fichier régénéré, pas d'exécution PHP dans `uploads/`). La taille max.
  affichée est la limite effective : le réglage du blog, plafonné par
  `upload_max_filesize` et `post_max_size` de PHP (à augmenter dans
  `php.ini` pour les grosses vidéos, puis redémarrer Apache).
- **Langues** : interface en français et anglais (`lang/fr.json`,
  `lang/en.json`). Ajouter une langue = déposer un fichier
  `lang/<code>.json` de plus ; le sélecteur du site la proposera
  automatiquement.
- **Thèmes** : un dossier par thème dans `themes/` avec un `style.css`
  (responsive, mobile d'abord — smartphones et tablettes). Quatre thèmes
  fournis : `pistache` (vert pistache et crème, par défaut), `grille`
  (articles en cartes côte à côte, premier article à la une), `default`
  et `sombre`. Un thème peut aussi fournir un `layout.php` pour changer
  complètement la mise en page.
- **Réécriture d'URLs** : `/article/<slug>`, `/page/<slug>`, `/search`,
  `/admin/...` (voir `.htaccess`).
- **Pied de page** modifiable dans **Réglages** (HTML accepté, `{year}` et
  `{site}` sont remplacés automatiquement ; vide = pied de page par défaut).

## Structure

```
index.php          contrôleur (routes publiques et /admin)
router.php         routeur pour le serveur intégré de PHP
.htaccess          réécriture d'URLs
app/core.php       JSON, utilisateurs, autorisations, recherche, i18n
app/views.php      mise en page publique et administration
app/admin.php      écrans d'administration
app/backup.php     sauvegarde et restauration ZIP
data/              config.json, articles.json, pages.json,
                   users.json, media.json   (protégé par .htaccess)
lang/              fr.json, en.json
themes/pistache/   style.css (thème par défaut)
themes/default/    style.css
themes/grille/     style.css
themes/sombre/     style.css
pages/             pages statiques .html / .php
uploads/           images/ videos/ audio/ documents/
assets/            admin.css, admin.js, blog.css (règles structurelles, hors thèmes)
assets/js/         vos scripts personnels, chargés automatiquement
assets/css/        vos styles personnels, chargés automatiquement
assets/vendor/     Quill, hébergé localement (éditeur visuel des articles)
assets/image/      vos images de démonstration, noms exacts préservés
                   (tout autre dossier assets/<nom> est accepté aussi)
```

## Sauvegarde et restauration

Dans l'administration, onglet **Sauvegarde** (administrateurs uniquement) :

- **Créer** : télécharge un ZIP `pistache-backup-AAAAMMJJ-HHMMSS.zip`
  contenant `uploads/`, `data/`, `pages/`, `themes/` et tous vos
  dossiers de personnalisation dans `assets/` (`assets/js/`,
  `assets/css/`, `assets/image/`, et tout dossier que vous ajouterez,
  par exemple `assets/sound/`), plus un `backup.json` de description.
  Seul `assets/vendor/` (livré avec Pistache) est exclu. Rien n'est
  conservé sur le serveur.
- **Restaurer** : envoyez un tel ZIP. Chaque entrée est validée avant
  tout changement : seuls ces dossiers sont acceptés, aucun script
  dans `uploads/` ni dans les dossiers `assets/`, JSON uniquement
  dans `data/`. Les dossiers de personnalisation absents de
  l'installation (par exemple sur une installation neuve) sont créés
  à la restauration. Un dossier
  absent de l'archive laisse le dossier actuel intact. L'extraction se
  fait en zone temporaire puis les dossiers sont échangés, avec retour
  arrière si une étape échoue.
- Attention : `data/users.json` fait partie de la sauvegarde, la
  restauration remplace donc aussi les comptes. Téléchargez une
  sauvegarde de l'état actuel avant de restaurer.
- Requiert l'extension PHP `zip` (ZipArchive), activée par défaut dans
  Laragon et chez la plupart des hébergeurs.

## Sécurité

Voir `SECURITY.md` et le rapport `AUDIT-SECURITE.md`. En résumé :

- Mots de passe hachés (`password_hash`), sessions `httponly`/`SameSite`,
  jeton CSRF sur tous les formulaires, frein anti-force-brute côté serveur
  à la connexion.
- HTML des articles nettoyé pour les non-administrateurs (pas de script,
  pas d'attributs `on*`, pas de liens `javascript:`).
- `data/`, `app/`, `lang/`, `pages/` interdits d'accès web direct (Apache).
  **Sur nginx**, ajoutez l'équivalent, par exemple :

  ```nginx
  location ~ ^/(data|app|lang|pages)/ { deny all; }
  location / { try_files $uri $uri/ /index.php?route=$uri&$args; }
  ```

- Ne restaurez que des sauvegardes dont vous êtes sûr de la provenance
  (une archive peut contenir des pages PHP et des thèmes, comme le permet
  l'éditeur à un administrateur), servez le blog en HTTPS, et gardez PHP
  à jour.

## Contenu de départ

Une installation neuve contient deux articles de bienvenue (« Bienvenue
sur Pistache » et « Welcome to Pistache ») et deux pages génériques,
« Qui suis-je ? » (français) et « Who am I? » (anglais) : des exemples
à remplacer par votre contenu.

## Licence

MIT — voir le fichier `LICENSE`. Vous pouvez utiliser, modifier et
redistribuer Pistache librement, y compris commercialement, à condition
de conserver la mention de copyright.

## Personnalisation locale (assets/js/ et assets/css/)

Tous les fichiers `.js` déposés dans `assets/js/` et tous les `.css`
déposés dans `assets/css/` sont chargés automatiquement dans l'en-tête
de toutes les pages, par ordre alphabétique. C'est l'endroit prévu
pour vos bibliothèques personnelles (moteur de jeu, framework 3D,
widget...) : elles ne font pas partie de la distribution et survivent
aux mises à jour, tant que vous ne remplacez pas le dossier `assets/`
en bloc. Pour maîtriser l'ordre de chargement de plusieurs scripts,
préfixez leurs noms : `01-...`, `02-...`.

## Colonnes et texte centré dans un article ou une page

Les thèmes fournis héritent de classes utilitaires pour mettre du
contenu côte à côte, sans écrire de CSS :

- `.grid` : le conteneur des colonnes ;
- `.col` : une colonne, à combiner avec une largeur `.col-25`,
  `.col-33`, `.col-50`, `.col-66`, `.col-75` ou `.col-100` ;
- `.text-center` : centre le texte, paragraphes compris.

Exemple, trois colonnes centrées :

```html
<div class="grid">
  <div class="col col-33 text-center">
    <strong>Sans base de données</strong>
    <p>Toutes les données sont stockées dans des fichiers JSON.</p>
  </div>
  <div class="col col-33 text-center">
    <strong>Collaboratif</strong>
    <p>Profils avec des niveaux d'autorisations différents.</p>
  </div>
  <div class="col col-33 text-center">
    <strong>Personnalisable</strong>
    <p>Des thèmes graphiques pour un site à votre image.</p>
  </div>
</div>
```

Sous 600 px de large, les colonnes s'empilent en pleine largeur.
