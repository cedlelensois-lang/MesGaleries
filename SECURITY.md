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
- **Visibilité** : les galeries en brouillon, privées ou à la corbeille ne sont jamais montrées aux visiteurs ; le mot de passe de WordPress est respecté.
- **Réseau** : la seule requête sortante interroge `api.github.com` pour les mises à jour (désactivable avec `MESGALLERIES_DISABLE_UPDATES`) ; le paquet de mise à jour n'est accepté que depuis ce dépôt.
