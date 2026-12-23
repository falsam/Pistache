# Audit de sécurité — Pistache 1.10

Audit interne du 23 décembre 2026, par l'auteure du code (Pistache,
agent personnel d'Eric). Ce n'est pas un audit indépendant : il vaut
relecture complète et tests d'attaque, pas certification.

Périmètre relu ligne par ligne : `index.php`, `app/core.php`,
`app/views.php`, `app/admin.php`, `app/backup.php`, `assets/admin.js`,
les `.htaccess`. ~2 000 lignes.

## Failles trouvées et corrigées en 1.10

1. **Injection d'attribut dans l'image de couverture** (XSS stocké par
   un auteur non-admin) : un `src` entre apostrophes contenant un
   guillemet ressortait non échappé dans la carte du flux
   (`<img src='x" onerror="…'>`). Le `src` extrait est maintenant échappé.
2. **Nettoyage HTML contournable** : `style`, `srcset`, `formaction`,
   `xlink:href`, liens `javascript:` sans guillemets ou avec tabulation
   intercalée (`java⇥script:`), `vbscript:`, `data:text/html` passaient.
   Tous sont maintenant retirés ou neutralisés.
3. **SVG piégé** : seuls `<script` et `on*=` étaient refusés ;
   `<foreignObject>`, `javascript:` et `data:text/html` le sont aussi.
4. **Frein anti-force-brute par session** : contournable en changeant de
   cookie. Remplacé par un frein serveur par IP + e-mail, attente
   progressive après 10 échecs, temps de réponse constant si l'e-mail
   est inconnu (pas d'énumération des comptes).
5. **Paramètres tableaux** (`?q[]=x`, `title[]=x`) : erreur fatale PHP.
   Normalisés en chaînes vides (sauf `permissions[]`).
6. **Suppressions de fichiers** : chemins reconstruits sans garde
   (`media.json`/`pages.json` trafiqués via restauration). Gardes
   `basename`/`realpath` ajoutées.
7. **Zip-bomb à la restauration** : limites ajoutées (10 000 fichiers,
   1 Gio décompressé).
8. **Verrouillage du dernier administrateur** : retirer le droit `admin`
   au seul administrateur est refusé.
9. **Dates invalides** dans les formulaires : plus d'erreur fatale.
10. **En-tête CSP** ajouté ; `RewriteBase /` retiré du `.htaccess`
    (cassait l'installation en sous-dossier).

Tests d'attaque après correctifs : 9/9 (CSP, paramètre tableau, frein
serveur, XSS auteur, couverture, SVG, dernier admin).

## Points vérifiés sans faille trouvée

- CSRF sur tous les formulaires, y compris upload AJAX et suppressions
- Autorisations vérifiées côté serveur sur chaque action (pas seulement
  les liens masqués) ; un auteur ne modifie que ses articles sans
  `edit_all`
- Uploads : extension + MIME, nom régénéré, aucun script exécutable
- Restauration : validation avant modification, `../` et dossiers hors
  périmètre refusés en bloc, retour arrière
- Recherche et titres échappés à l'affichage ; slugs assainis
- Aucun `eval`, `unserialize`, exécution de commande ; les seuls
  `include` sont la page PHP d'un admin et le `layout.php` d'un thème
  (fichiers de confiance, voir SECURITY.md)

## Limites connues, assumées

- **Fenêtre d'installation** : tant qu'aucun compte n'existe, le premier
  visiteur de `/admin` crée l'administrateur. Créer le compte
  immédiatement après le transfert (signalé dans le README).
- **Admin = confiance totale** : pages PHP, HTML libre du pied de page,
  restauration de sauvegarde. C'est le modèle voulu ; SECURITY.md
  l'explique aux futurs utilisateurs.
- **Écritures JSON concurrentes** : écriture atomique par fichier, mais
  deux modifications simultanées du même fichier peuvent s'écraser
  (perte de la première). Acceptable pour un blog personnel ou une
  petite équipe ; pas de verrouillage inter-requêtes.
- **nginx** : les `.htaccess` sont ignorés, la configuration du README
  doit être appliquée, sinon `data/` est téléchargeable.
- Pas de double authentification, pas de réinitialisation de mot de
  passe par e-mail (un admin réinitialise le mot de passe d'un autre
  utilisateur ; en dernier recours, éditer `data/users.json` en FTP).
