# Sécurité

## Signaler une faille

Merci de **ne pas ouvrir de ticket public** pour une faille de sécurité. Utilisez le signalement privé de GitHub : onglet **Security → Report a vulnerability** de ce dépôt. Indiquez la version concernée, les étapes pour reproduire et l'impact possible. Vous recevrez une réponse dès que possible, et la correction sera publiée dans une nouvelle version.

## Versions suivies

Seule la dernière version publiée reçoit des correctifs de sécurité. Les sites se mettent à jour depuis **Tableau de bord → Mises à jour**.

## Mesures en place

- Toutes les actions d'administration (AJAX et formulaires) vérifient un **jeton de sécurité** (nonce) et les **droits** de l'utilisateur :
  - modifier une galerie : `edit_post` ;
  - utiliser la photothèque : `upload_files` ;
  - importer : `manage_options` ;
  - CSS personnalisé : `unfiltered_html`.
- **Entrées** : chaque réglage est validé selon son type (liste de valeurs autorisées, nombres bornés, couleurs `#rrggbb`) ; les identifiants sont convertis en entiers ; les textes sont nettoyés.
- **Sorties** : tout est échappé (`esc_html`, `esc_attr`, `esc_url`) ; le JavaScript insère les textes avec `textContent`.
- **Base de données** : requêtes préparées (`$wpdb->prepare`) ; pas de requête construite avec des données externes.
- **Fichiers** :
  - l'import ne lit que des dossiers autorisés (chemins résolus, sortie par `../` ou lien symbolique refusée) et vérifie le contenu réel de chaque image ;
  - les envois passent par `media_handle_upload` de WordPress ;
  - aucun fichier n'est jamais exécuté.
- **CSS personnalisé** : réservé à `unfiltered_html`, nettoyé de toute balise et du caractère `<`.
- **Données NextGEN** : décodage sans reconstruction d'objets PHP (`allowed_classes => false`).
- **Export CSV** : cellules commençant par `= + - @` neutralisées (injection de formules).
- **Droits sur chaque objet** : une action sur plusieurs photos ou une galerie vérifie `edit_post` pour **chacune**, et pas seulement le droit général. Les identifiants pour lesquels ce droit manque sont ignorés.
- **API REST** : la liste des galeries (`/wp-json/wp/v2/mesgaleries`) est réservée aux personnes qui peuvent écrire des articles (`edit_posts`).
- **Visibilité** : les galeries en brouillon, privées ou à la corbeille ne sont jamais montrées aux visiteurs ; le mot de passe de WordPress est respecté.
- **Réseau** : la seule requête sortante interroge `api.github.com` pour les mises à jour (désactivable avec `MESGALERIES_DISABLE_UPDATES`) ; le paquet de mise à jour n'est accepté que depuis ce dépôt.
- **Aucune bibliothèque tierce** n'est embarquée : le JavaScript est propre à l'extension et ne dépend que de composants fournis par WordPress (jQuery, sélecteur de couleur).
- **Publication** : les actions GitHub sont figées par identifiant de commit, et non par étiquette, pour qu'une étiquette déplacée ne puisse pas injecter de code (cf. CVE-2025-30066). L'action ne garde pas le jeton d'accès après la récupération du code. Pour mettre à jour une action, remplacez l'identifiant par celui de la nouvelle version vérifiée.

## Audit

Dernier audit : décembre 2026 (version 1.13.2). Le code a été comparé aux familles de failles publiées en 2025-2026 pour les extensions de galerie (FooGallery, NextGEN, Gmedia, Envira, Photo Gallery by 10Web, BestWebSoft) :

| Famille de failles | Exemples publiés | MesGaleries |
|---|---|---|
| XSS stocké par attributs de code court ou de bloc | CVE-2026-9134, CVE-2026-85414 (FooGallery), CVE-2026-5361 (Envira) | Attributs limités à une liste fixe ; sorties échappées |
| XSS dans la visionneuse (DOM) | CVE-2026-116563 (NextGEN), CVE-2025-6068 (FooGallery) | Textes insérés avec `textContent` uniquement |
| Injection SQL (`orderby`, listes d'identifiants) | CVE-2026-9059 (NextGEN), CVE-2026-96661 (Gmedia), CVE-2026-7048 (10Web), CVE-2026-2497 (BestWebSoft) | Tris par liste fixe ; requêtes préparées ; identifiants en entiers |
| Droits manquants / accès direct aux objets (IDOR) | CVE-2026-25363, CVE-2024-12114 (FooGallery), CVE-2026-6566 (NextGEN), CVE-2026-54190 (Envira) | Jeton + droit général + droit sur chaque objet ; aucune action ouverte aux visiteurs |
| Exposition de données de galerie | CVE-2025-15524 (FooGallery) | API REST réservée aux rédacteurs depuis 1.13.2 |
| Lecture, envoi ou suppression de fichiers arbitraires | CVE-2026-94123, CVE-2026-81650, CVE-2026-118191 (NextGEN) | Chemins résolus et confinés ; contenu d'image vérifié ; suppression limitée au dossier des miniatures |
| Inclusion de fichier / exécution de code | CVE-2026-1463, CVE-2026-76010 (NextGEN) | Aucun `include` construit à partir de données |
| Injection d'objet PHP | CVE-2026-22345 (Image Gallery) | `unserialize` sans classes |
| CSRF | CVE-2026-32330 (10Web), CVE-2025-63014 (Gmedia) | Jeton sur toutes les actions |
| Proxy ouvert / SSRF | CVE-2015-4339 (Gmedia) | Une seule requête sortante, vers une adresse fixe |
