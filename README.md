# MesGaleries

Français · [English below](#english)

Extension WordPress de **galeries photo** avec **photothèque** : galeries manuelles ou automatiques par mots-clés, 12 mises en page, visionneuse plein écran, imports Gmedia et NextGEN, recherche de doublons, export ZIP. Tout fonctionne dans WordPress, sans service externe.

![Nuage de mots-clés : un clic sur « Ferme » affiche ses photos](docs/images/nuage-mots-cles.jpg)

## Présentation et documentation

📖 **Guide complet (mode opératoire) : [docs/guide.md](docs/guide.md)**

| Domaine | Fonctions |
|---|---|
| **Photothèque** | Photos rangées en dossiers, mots-clés, recherche, ajout par glisser-déposer, sélection multiple et actions groupées |
| **Galeries** | Sélection manuelle (ordre libre) ou **automatique par mots-clés ou par dossier** : une photo marquée « montagne » rejoint seule la galerie « montagne » |
| **Mises en page** | Responsive, Grille, Justifiée, Masonry, Mosaïque, Blog, Vignette unique, Carrousel, Diaporama, Visionneuse intégrée, Pellicule, Nuage de mots-clés |
| **Navigation** | Visionneuse plein écran (clavier, glisser sur mobile, diaporama, plein écran), filtres par mot-clé avec adresse propre (`?mgtag=bailleul`), recherche, pagination |
| **Apparence** | Bordures, coins, ombres, légendes, effets, couleurs des mots-clés et des boutons : réglages par galerie, sans CSS |
| **Imports** | Dossier du serveur (FTP), **Gmedia**, **NextGEN Gallery (Imagely)** : titres, descriptions, dates, mots-clés, albums et ordre repris |
| **Outils** | Recherche de doublons (identiques et ressemblants), export ZIP + CSV, colonne « Utilisée dans », miniatures préparées en arrière-plan |
| **Insertion** | Bloc « MesGaleries » ou code court `[mesgalerie id="12"]`, mise en page modifiable à chaque insertion |

![Masonry avec boutons de filtre](docs/images/masonry-filtres.jpg)

## Installation

1. Téléchargez **`mesgaleries.zip`** depuis la [dernière version](https://github.com/cedlelensois-lang/MesGaleries/releases/latest) (fichier joint à la version, et non « Source code »).
2. Dans WordPress : **Extensions → Ajouter → Téléverser une extension**, choisissez le fichier, puis **Activer**.
3. Menu **MesGaleries** : ajoutez des photos à la **Photothèque**, créez une galerie, puis insérez-la dans une page avec le bloc **MesGaleries**.

Vous aviez l'ancienne **MesGalleries** (avant 1.13.0) ? Installez et activez MesGaleries **avant** de supprimer l'ancienne : elle la désactive et reprend vos galeries telles quelles ([détails](docs/guide.md#1-installation-et-mises-à-jour)).

Prérequis : WordPress 6.4 ou plus récent (testé jusqu'à 7.1), PHP 7.4 ou plus récent, extension PHP GD ou Imagick (miniatures), extension PHP zip (export).

## Confidentialité et sécurité

- **Aucun service externe** pour l'affichage : pas de CDN, pas de police distante, pas de statistiques. La seule requête sortante est la vérification des mises à jour (voir ci-dessous).
- Chaque action d'administration vérifie un **jeton de sécurité** (nonce) et les **droits** de l'utilisateur ; toutes les données sont **validées à l'entrée** et **échappées à l'affichage** ; requêtes SQL préparées.
- Le **CSS personnalisé** n'est modifiable que par les utilisateurs autorisés à publier du code (`unfiltered_html`) et il est nettoyé de toute balise.
- Les **imports** ne lisent que des dossiers autorisés (sans sortie possible par `../` ou lien symbolique) et vérifient que chaque fichier est une vraie image.
- Les galeries en brouillon, privées ou à la corbeille ne sont **jamais montrées aux visiteurs** ; les galeries protégées par mot de passe demandent le mot de passe.
- Signaler une faille : voir [SECURITY.md](SECURITY.md).

## Mises à jour automatiques

Les nouvelles versions publiées ici sont proposées dans **Tableau de bord → Mises à jour**, comme pour une extension de wordpress.org. L'extension interroge `api.github.com` au plus deux fois par jour, sans envoyer aucune donnée du site. Dans **Extensions**, le lien **Vérifier les mises à jour** sous MesGaleries force la vérification, et **Activer les mises à jour auto** installe les nouvelles versions sans intervention.

Pour désactiver cette vérification, ajoutez dans `wp-config.php` :

```php
define( 'MESGALERIES_DISABLE_UPDATES', true );
```

## Publier une version (mainteneur)

1. Mettre à jour le numéro de version dans `mesgaleries.php` (en-tête `Version` et constante `MESGALERIES_VERSION`), `readme.txt` (`Stable tag`), `blocks/gallery/block.json` et `blocks/gallery/index.asset.php` ; compléter `CHANGELOG.md` et la section `== Changelog ==` de `readme.txt`.
2. Régénérer le fichier de traduction : `python3 bin/make-pot.py`.
3. Publier la version, au choix :
   - sur GitHub : **Releases → Draft a new release**, étiquette `v1.13.0` (« Create new tag on publish », cible `main`), titre, puis **Publish release** ;
   - ou depuis un ordinateur : `git tag v1.13.0 && git push origin v1.13.0`.
4. L'action GitHub **Release** construit `mesgaleries.zip` (dossier `mesgaleries/`, sans les fichiers de développement) et le joint à la version en une à deux minutes. Les sites l'installent ensuite via la mise à jour automatique.

Pour construire l'archive à la main : `bin/build-zip.sh`.

## Notes

- Les photos restent des **médias WordPress** ordinaires ; la photothèque y ajoute des dossiers et des mots-clés.
- Désinstaller l'extension supprime les galeries, leurs réglages et les miniatures générées. Les photos, les mots-clés et les dossiers sont conservés, sauf si `MESGALERIES_DELETE_TAGS` vaut `true` dans `wp-config.php`.
- Interface en français ; un modèle de traduction est fourni (`languages/mesgaleries.pot`).
- Licence : [GPL-2.0-or-later](LICENSE). Historique : [CHANGELOG.md](CHANGELOG.md).

---

## English

**MesGaleries** is a WordPress **photo gallery and photo library** plugin: manual galleries or **automatic galleries by tag or folder**, 12 layouts, a built-in lightbox, imports from Gmedia and NextGEN, duplicate detection and ZIP export. Everything runs inside WordPress, with no external service. The admin interface is in French; a translation template is provided.

![Slideshow layout](docs/images/diaporama.jpg)

### Overview and documentation

| Area | Features |
|---|---|
| **Photo library** | Photos organised in folders, tags, search, drag-and-drop upload, multiple selection and bulk actions |
| **Galleries** | Manual selection (custom order) or **automatic by tag or folder**: a photo tagged "mountain" joins the "mountain" gallery by itself |
| **Layouts** | Responsive, Grid, Justified, Masonry, Mosaic, Blog, Single thumbnail, Carousel, Slideshow, Image browser, Filmstrip, Tag cloud |
| **Navigation** | Full-screen lightbox (keyboard, swipe, slideshow, full screen), tag filters with their own URL (`?mgtag=…`), search, pagination |
| **Appearance** | Borders, corners, shadows, captions, effects, tag and button colours: per-gallery settings, no CSS needed |
| **Imports** | Server folder (FTP), **Gmedia**, **NextGEN Gallery (Imagely)**: titles, descriptions, dates, tags, albums and order are kept |
| **Tools** | Duplicate finder (identical and similar images), ZIP + CSV export, "Used in" column, background thumbnail generation |
| **Embedding** | "MesGaleries" block or `[mesgalerie id="12"]` shortcode, layout can be changed per insertion |

The full user guide is in French: [docs/guide.md](docs/guide.md).

### Installation

1. Download **`mesgaleries.zip`** from the [latest release](https://github.com/cedlelensois-lang/MesGaleries/releases/latest) (the attached file, not "Source code").
2. In WordPress: **Plugins → Add New → Upload Plugin**, choose the file, then **Activate**.
3. Open the **MesGaleries** menu: add photos to the photo library (**Photothèque**), create a gallery, then insert it with the **MesGaleries** block.

Requirements: WordPress 6.4+ (tested up to 7.1), PHP 7.4+, GD or Imagick (thumbnails), PHP zip extension (export).

### Privacy and security

- **No external service** for display: no CDN, no remote fonts, no tracking. The only outgoing request is the update check (see below).
- Every admin action checks a **nonce** and the user's **capabilities**; all input is **validated** and all output **escaped**; SQL queries are prepared.
- **Custom CSS** can only be edited by users with `unfiltered_html` and is stripped of any tag.
- **Imports** only read allowed folders (no escape through `../` or symlinks) and check that every file is a real image.
- Draft, private and trashed galleries are **never shown to visitors**; password-protected galleries ask for the password.
- Reporting a vulnerability: see [SECURITY.md](SECURITY.md).

### Automatic updates

New releases published here appear in **Dashboard → Updates** like any wordpress.org plugin. The plugin queries `api.github.com` at most twice a day and sends no site data. To disable it, add to `wp-config.php`:

```php
define( 'MESGALERIES_DISABLE_UPDATES', true );
```

### Notes

- Photos remain ordinary **WordPress media**; the photo library adds folders and tags.
- Uninstalling deletes galleries, their settings and generated thumbnails. Photos, tags and folders are kept unless `MESGALERIES_DELETE_TAGS` is `true` in `wp-config.php`.
- License: [GPL-2.0-or-later](LICENSE). History: [CHANGELOG.md](CHANGELOG.md).
