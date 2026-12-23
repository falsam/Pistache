# Sécurité — Pistache

## Signaler une faille

Merci de ne pas publier une faille avant qu'un correctif soit disponible.
Contactez le mainteneur du dépôt en privé (ou via l'onglet *Security* de
GitHub, « Report a vulnerability », si activé), avec les étapes de
reproduction. Réponse visée sous 7 jours.

## Modèle de confiance

- **Visiteurs** : aucune écriture, aucun formulaire public (pas de
  commentaires). Recherche et lecture seulement.
- **Utilisateurs connectés** : droits par cases à cocher. Le HTML des
  non-administrateurs est nettoyé (pas de script, pas d'attributs `on*`,
  pas de protocoles `javascript:`/`vbscript:`/`data:text/html`).
- **Administrateurs** : confiance totale, par conception. Un admin peut
  créer des pages PHP exécutées par le serveur, mettre du HTML libre dans
  le pied de page et restaurer une sauvegarde. Ne donnez le droit `admin`
  qu'à des personnes de confiance, et ne restaurez que des sauvegardes
  dont vous êtes sûr de la provenance.

## Protections en place

- Mots de passe hachés (`password_hash`), minimum 10 caractères
- Sessions `httponly`, `SameSite=Lax`, `Secure` en HTTPS, régénération
  d'identifiant à la connexion
- Jeton CSRF sur tous les formulaires, vérifié en temps constant
- Frein anti-force-brute par IP + e-mail, côté serveur, avec attente
  progressive ; temps de réponse constant si l'e-mail est inconnu
- Dossiers `data/`, `app/`, `lang/`, `pages/` interdits en accès web
  direct (`.htaccess` Apache/LiteSpeed ; équivalent nginx dans le README)
- Uploads : liste blanche d'extensions et de types MIME, nom de fichier
  régénéré, scripts refusés, exécution bloquée dans `uploads/`, SVG
  avec script/`foreignObject` refusés
- Restauration ZIP : validation complète avant modification, périmètre
  limité à `uploads/`, `data/`, `pages/`, `themes/`, limites anti
  zip-bomb, retour arrière en cas d'échec
- En-têtes `nosniff`, `X-Frame-Options`, `Referrer-Policy`, CSP
  (embarquement et objets bloqués)

## À la charge de l'hébergeur / de l'installateur

- **Créer le compte administrateur immédiatement après le transfert** :
  tant qu'aucun compte n'existe, le premier visiteur de `/admin` le crée
- HTTPS sur le domaine
- PHP 8.0+ à jour (8.1 recommandé), extension `zip` pour les sauvegardes
- Sur nginx, appliquer la configuration du README (les `.htaccess` y
  sont ignorés)
- Sauvegardes régulières téléchargées hors du serveur
