# Pistache

Blog personnel sans base de données : HTML, CSS, PHP et un peu de
JavaScript. **Toutes les données sont dans des fichiers JSON** (`data/`).

Volontairement absent : flux RSS, commentaires, tags, catégories.

## Installation

> Version 1.1 : `.htaccess` compatibles PHP-FPM (`php_flag` gardé par
> `IfModule mod_php.c`, sinon erreur 500 sur `uploads/`), Apache 2.2/2.4
> pour les dossiers interdits, et réécriture gardée par `mod_rewrite`.

1. Déposez le contenu de ce dossier à la racine du site (là où se trouve
   l'actuel `index.html`, à retirer ou renommer).
2. Droits d'écriture pour PHP sur : `data/`, `pages/`, `uploads/`
   (et leurs sous-dossiers).
3. Ouvrez `https://votre-site.example/admin` **immédiatement après le
   transfert** : tant qu'aucun compte n'existe, le premier visiteur de
   cette page crée le compte administrateur. Le premier écran crée le compte
   administrateur (mot de passe de 10 caractères minimum).
4. C'est tout. Aucune base de données à créer.

Prérequis : PHP 8.0+ (8.1 recommandé), Apache/LiteSpeed avec `mod_rewrite`
pour les URLs propres. Sans réécriture, le blog fonctionne aussi en
`index.php?route=article/mon-article`.

Test local :

```
php -S localhost:8000 router.php
```

## Ce que contient le blog

- **Articles** : création, modification, suppression, brouillon/publié,
  slug automatique, date, langue de l'article, pagination.
- **Recherche** plein texte (titre + contenu), insensible aux accents :
  `/search?q=purebasic`.
- **Multi-utilisateurs** avec autorisations par case à cocher :
  - `create` — édition : créer des articles
  - `edit` — modification : modifier ses articles
  - `edit_all` — modification : modifier tous les articles
  - `delete` — suppression : articles, pages, médias
  - `media` — envoyer et gérer les médias
  - `pages` — pages statiques HTML
  - `admin` — tout : utilisateurs, réglages, thèmes, pages PHP
- **Pages statiques** : fichier HTML ou PHP dans `pages/`, référencé dans
  `data/pages.json`. Deux options indépendantes : affichable dans le menu,
  et/ou incluse dans le flux des articles de la page d'accueil (à sa date,
  comme un article, mais le lien mène à la page). Une page PHP peut contenir
  du HTML, du PHP et du JavaScript libres — **réservée aux administrateurs**,
  car c'est du code exécuté par le serveur.
- **Médias** : dans l'éditeur d'article et de page, un sélecteur permet
  d'envoyer un fichier ou de cliquer un média déjà envoyé pour l'insérer
  à la position du curseur, avec la bonne URL. Envoi d'images, vidéos
  (MP4/WebM/MOV/M4V), fichiers musicaux (MP3/OGG/WAV/M4A/FLAC, lecteur
  audio) et documents (types vérifiés par extension et type MIME, nom de
  fichier régénéré, pas d'exécution PHP dans `uploads/`), URL à copier
  dans les articles. La taille max. affichée est la limite effective :
  le réglage du blog, plafonné par `upload_max_filesize` et
  `post_max_size` de PHP (à augmenter dans `php.ini` pour les grosses
  vidéos, puis redémarrer Apache).
- **Langues** : interface en français et anglais (`lang/fr.json`,
  `lang/en.json`). Ajouter une langue = déposer un fichier `lang/<code>.json`
  de plus ; le sélecteur FR/EN du site la proposera automatiquement.
- **Thèmes** : un dossier par thème dans `themes/` avec un `style.css`
  (responsive, mobile d'abord — smartphones et tablettes). Trois thèmes
  fournis : `pistache` (vert pistache et crème, par défaut), `default` et `sombre`. Un thème peut aussi fournir un
  `layout.php` pour changer complètement la mise en page.
- **Réécriture d'URLs** : `/article/<slug>`, `/page/<slug>`, `/search`,
  `/admin/...` (voir `.htaccess`).

## Structure

```
index.php          contrôleur (routes publiques et /admin)
.htaccess          réécriture d'URLs
app/core.php       JSON, utilisateurs, autorisations, recherche, i18n
app/views.php      mise en page publique et administration
app/admin.php      écrans d'administration
data/              config.json, articles.json, pages.json,
                   users.json, media.json   (protégé par .htaccess)
lang/              fr.json, en.json
themes/default/    style.css
themes/sombre/     style.css
pages/             pages statiques .html / .php
uploads/           images/ videos/ audio/ documents/
assets/            admin.css, admin.js, blog.css (règles structurelles, hors thèmes)
```

Le pied de page est modifiable dans **Réglages** (HTML accepté,
`{year}` et `{site}` sont remplacés automatiquement ; vide = pied de
page par défaut).

## Sauvegarde et restauration

Dans l'administration, onglet **Sauvegarde** (administrateurs uniquement) :

- **Créer** : télécharge un ZIP `pistache-backup-AAAAMMJJ-HHMMSS.zip`
  contenant `uploads/`, `data/`, `pages/` et `themes/` (plus un
  `backup.json` de description). Rien n'est conservé sur le serveur.
- **Restaurer** : envoyez un tel ZIP. Chaque entrée est validée avant
  tout changement : seuls les quatre dossiers sont acceptés, aucun
  script dans `uploads/`, JSON uniquement dans `data/`. Un dossier
  absent de l'archive laisse le dossier actuel intact. L'extraction se
  fait en zone temporaire puis les dossiers sont échangés, avec retour
  arrière si une étape échoue.
- Attention : `data/users.json` fait partie de la sauvegarde, la
  restauration remplace donc aussi les comptes. Téléchargez une
  sauvegarde de l'état actuel avant de restaurer.
- Requiert l'extension PHP `zip` (ZipArchive), activée par défaut dans
  Laragon et chez la plupart des hébergeurs.

## Sécurité

- Mots de passe hachés (`password_hash`), sessions `httponly`/`SameSite`,
  jeton CSRF sur tous les formulaires, frein anti-force-brute à la connexion.
- HTML des articles nettoyé pour les non-administrateurs (pas de script,
  pas d'attributs `on*`, pas de liens `javascript:`).
- `data/`, `app/`, `lang/`, `pages/` interdits d'accès web direct (Apache).
  **Sur nginx**, ajoutez l'équivalent, par exemple :

  ```nginx
  location ~ ^/(data|app|lang|pages)/ { deny all; }
  location / { try_files $uri $uri/ /index.php?route=$uri&$args; }
  ```

- Sauvegarde = copier le dossier. Restauration = le recopier.

## Contenu de départ

Les deux articles (EasySprite.js, PureBasic) et la page « Qui suis-je ? »
sont des exemples à remplacer par votre contenu.


## Sécurité

Voir `SECURITY.md`. En résumé : ne restaurez que des sauvegardes dont
vous êtes sûr de la provenance (une archive peut contenir des pages PHP
et des thèmes, comme le permet l'éditeur à un administrateur), servez le
blog en HTTPS, et gardez PHP à jour.

## Licence

MIT — voir le fichier `LICENSE`. Vous pouvez utiliser, modifier et
redistribuer Pistache librement, y compris commercialement, à condition
de conserver la mention de copyright.
