# MesGaleries : guide d'utilisation

Ce guide explique pas à pas comment utiliser MesGaleries : ranger ses photos, créer des galeries, les afficher dans une page, importer des photos depuis d'autres extensions, et régler l'apparence.

## Sommaire

1. [Installation et mises à jour](#1-installation-et-mises-à-jour)
2. [Vue d'ensemble](#2-vue-densemble)
3. [La photothèque](#3-la-photothèque)
4. [Les mots-clés photo](#4-les-mots-clés-photo)
5. [Créer une galerie](#5-créer-une-galerie)
6. [Afficher une galerie dans une page](#6-afficher-une-galerie-dans-une-page)
7. [Les 12 mises en page](#7-les-12-mises-en-page)
8. [Les réglages d'une galerie](#8-les-réglages-dune-galerie)
9. [Importer des photos](#9-importer-des-photos)
10. [Outils](#10-outils)
11. [Recettes](#11-recettes)
12. [Dépannage](#12-dépannage)
13. [Pour les développeurs](#13-pour-les-développeurs)
14. [Désinstallation](#14-désinstallation)

---

## 1. Installation et mises à jour

**Prérequis :** WordPress 6.4 ou plus récent (testé jusqu'à 7.1), PHP 7.4 ou plus récent. L'hébergement doit proposer l'extension PHP GD ou Imagick pour les miniatures, et l'extension PHP zip pour l'export. C'est le cas de presque tous les hébergements.

**Installer :**

1. Téléchargez `mesgaleries.zip` depuis la [dernière version GitHub](https://github.com/cedlelensois-lang/MesGaleries/releases/latest). Prenez le fichier joint à la version, et non « Source code ».
2. Dans WordPress, ouvrez **Extensions → Ajouter → Téléverser une extension**.
3. Choisissez le fichier, cliquez sur **Installer maintenant**, puis sur **Activer**.

**Mettre à jour :** les nouvelles versions apparaissent dans **Tableau de bord → Mises à jour**, comme pour toute extension. Pour vérifier tout de suite, cliquez sur **Vérifier les mises à jour** sous MesGaleries dans la page **Extensions**. Pour que les nouvelles versions s'installent seules, cliquez sur **Activer les mises à jour auto** dans la colonne de droite. Vous pouvez aussi téléverser la nouvelle archive : WordPress propose alors « Remplacer la version installée ». Vos galeries et vos réglages sont conservés.

**Vous aviez l'ancienne version « MesGalleries » (avant 1.13.0) :** l'extension a changé de nom, WordPress la voit donc comme une nouvelle extension et ne la propose pas en mise à jour.

1. Installez et activez MesGaleries comme ci-dessus, **sans supprimer l'ancienne d'abord**. L'activation désactive MesGalleries et reprend vos galeries, réglages, mots-clés, dossiers et miniatures.
2. Vérifiez une page contenant une galerie. Les anciens codes courts `[mesgallery …]` et les blocs déjà insérés fonctionnent toujours.
3. Supprimez l'ancienne extension MesGalleries dans **Extensions**. MesGaleries étant active, cette suppression ne touche plus aux galeries.

Les versions suivantes de MesGaleries arrivent ensuite par les mises à jour habituelles.

## 2. Vue d'ensemble

Le menu **MesGaleries** contient :

| Menu | Rôle |
|---|---|
| **Galeries** | La liste de vos galeries, avec un aperçu, la source des images, le nombre d'images, le code court et la colonne **Utilisée dans** (pages où chaque galerie est insérée) |
| **Photothèque** | Votre bibliothèque de photos, rangée en dossiers |
| **Ajouter** | Créer une nouvelle galerie |
| **Importer** | Importer des photos depuis un dossier du serveur, depuis Gmedia ou depuis NextGEN Gallery |

Dans le menu **Médias**, MesGaleries ajoute aussi la taxonomie **Mots-clés photo**.

**Principe :** les photos restent des médias WordPress ordinaires. La photothèque les range en dossiers, les mots-clés les décrivent, et une galerie est une sélection de photos accompagnée de ses réglages d'affichage.

## 3. La photothèque

**MesGaleries → Photothèque** est l'endroit où vous rangez vos photos et où vous les choisissez pour composer vos galeries.

### Ajouter des photos

- Cliquez sur **Ajouter des photos**, ou glissez des fichiers depuis votre ordinateur dans la zone des photos.
- Les photos sont ajoutées **dans le dossier ouvert**. Celles que vous venez d'ajouter sont sélectionnées d'office, prêtes à être mises dans une galerie.
- Pour ajouter des photos déjà présentes dans la médiathèque : choisissez **Toute la médiathèque** en haut à gauche, sélectionnez-les, puis cliquez sur **Ajouter à la photothèque**.

### Les dossiers

- **+ Nouveau dossier** crée un dossier dans le dossier ouvert.
- Au survol d'un dossier, l'icône crayon le **renomme** et la corbeille le **supprime**. Les photos ne sont pas supprimées : elles passent dans le dossier parent, ou dans « Sans dossier ».
- Pour **ranger** des photos, glissez-les sur un dossier, ou utilisez la liste **Déplacer vers…**.
- **Toutes les photos** et **Sans dossier** sont des vues fixes.

### Sélectionner et agir

- Un clic sélectionne une photo ; **Maj + clic** sélectionne une série ; **Tout sélectionner** sélectionne la page affichée.
- Un double-clic ouvre la fiche du média dans un nouvel onglet.
- La barre du bas agit sur la sélection :

| Action | Effet |
|---|---|
| **Ajouter à la galerie… → Ajouter** | Ajoute les photos à la sélection d'une galerie existante |
| **Nouvelle galerie avec la sélection** | Crée une galerie (brouillon) avec ces photos et l'ouvre |
| **Déplacer vers…** | Range les photos dans un dossier |
| **+ Mots-clés / − Mots-clés** | Ajoute ou retire les mots-clés saisis (séparés par des virgules) |
| **Exporter (ZIP)** | Télécharge les photos sélectionnées (voir [Export](#export-zip)) |
| **Retirer de la photothèque** | Retire les photos de la photothèque ; elles restent dans la médiathèque et dans les galeries |

### Filtres de la photothèque

En haut : recherche, filtre par mot-clé (dont « Sans mot-clé »), tri (plus récentes, plus anciennes, titre).

## 4. Les mots-clés photo

Les mots-clés servent à trois choses : remplir automatiquement les galeries, filtrer une galerie, et afficher un nuage de mots-clés.

**Ajouter des mots-clés :**

- **Sur une photo :** dans la fiche du média (fenêtre de la médiathèque), champ **Mots-clés photo**, séparés par des virgules.
- **Sur plusieurs photos :**
  - dans la photothèque, avec les boutons **+ Mots-clés / − Mots-clés** de la barre du bas ;
  - dans la médiathèque en **grille** : cliquez sur **Sélection multiple**, choisissez les photos, et un bandeau apparaît en bas, avec des suggestions pendant la saisie ;
  - dans la médiathèque en **liste** : cochez les photos, choisissez l'action groupée **Ajouter des mots-clés photo** (ou **Retirer**), saisissez les mots-clés dans le champ qui apparaît, puis cliquez sur **Appliquer**.
- **À l'import :** à partir des noms de dossiers, des mots-clés enregistrés dans les photos (IPTC : Lightroom, digiKam…), ou des tags Gmedia et NextGEN.

**Gérer les mots-clés :** **Médias → Mots-clés photo** permet de les renommer, de les supprimer ou d'en voir le nombre de photos.

## 5. Créer une galerie

1. Ouvrez **MesGaleries → Ajouter** et donnez un titre à la galerie.
2. **Mise en page :** cliquez sur une vignette (voir les [12 mises en page](#7-les-12-mises-en-page)). Les réglages qui ne concernent pas la mise en page choisie sont masqués.
3. **Images de la galerie :** choisissez la source.

### Sélection manuelle

- **Piocher dans la photothèque** ouvre la photothèque dans une fenêtre : cochez les photos, puis cliquez sur **Ajouter N photo(s) à la galerie**.
- **Depuis la médiathèque** ouvre la fenêtre habituelle de WordPress, qui permet aussi de téléverser de nouvelles photos.
- Glissez-déposez les vignettes pour changer l'ordre ; la croix retire une photo de la galerie, sans la supprimer de la médiathèque.

### Par mots-clés ou dossier (galerie automatique)

- Choisissez la **taxonomie** : *Mots-clés photo*, *Dossiers de la photothèque*, ou celle d'une autre extension.
- **Inclure les images ayant au moins un des mots-clés cochés** (ou **tous les mots-clés cochés**), puis cochez les mots-clés.
- **Exclure** certains mots-clés si besoin, fixez un **nombre maximum** (0 = jusqu'à 500), et incluez ou non les sous-dossiers.
- **Voir les images correspondantes** affiche un aperçu.
- Les nouvelles photos qui portent ces mots-clés apparaissent **automatiquement** dans la galerie.

4. **Tri des images** (colonne de droite) : par défaut (ordre manuel, ou plus récent en premier pour une galerie automatique), date de création, date de modification, titre, nom de fichier ou aléatoire.
5. **Réglages de la galerie :** voir la [section 8](#8-les-réglages-dune-galerie).
6. Cliquez sur **Publier**. Une galerie en brouillon n'est visible que des administrateurs, avec un message qui le rappelle.

**Mot de passe :** dans la boîte Publier, *Visibilité → Protégé par mot de passe*. Les visiteurs devront saisir le mot de passe pour voir la galerie.

## 6. Afficher une galerie dans une page

### Avec le bloc (éditeur WordPress)

1. Ajoutez le bloc **MesGaleries** (catégorie Médias).
2. Choisissez la galerie dans la liste : un aperçu s'affiche.
3. Dans la colonne de droite, **Affichage pour cette page** permet de changer la **mise en page**, les **colonnes** ou le nombre d'**images par page** pour cette insertion seulement. Les réglages de la galerie ne changent pas.

### Avec le code court

```text
[mesgalerie id="12"]
[mesgalerie id="12" layout="slideshow"]
[mesgalerie id="12" layout="grid" columns="4" per_page="12"]
```

Valeurs possibles de `layout` : `responsive`, `grid`, `justified`, `masonry`, `mosaic`, `blog`, `single`, `carousel`, `slideshow`, `browser`, `filmstrip`, `tagcloud`. Les valeurs de `columns` vont de `auto` à `6`, et `per_page` active une pagination numérotée. Les valeurs incorrectes sont ignorées.

Le code court de chaque galerie est indiqué dans sa boîte **Code court** (bouton **Copier**) et dans la liste des galeries.

## 7. Les 12 mises en page

| Mise en page | Description | Idéale pour |
|---|---|---|
| **Responsive** | Miniatures de taille fixe, retour à la ligne automatique | Usage général |
| **Grille** | Colonnes régulières (Auto ou 1 à 6), réduites automatiquement sur mobile | Catalogues, cartes postales |
| **Justifiée** | Lignes de même hauteur remplissant toute la largeur, proportions respectées | Photos de formats variés |
| **Masonry** | Colonnes de hauteurs libres, rangement de gauche à droite | Articles de presse, documents |
| **Mosaïque** | Cases de tailles variées (grandes, larges, hautes) | Pages d'accueil, mise en valeur |
| **Blog** | Une grande photo par ligne, titre et description complète dessous | Récits, reportages |
| **Vignette unique** | Une seule image avec le nombre de photos ; le clic ouvre toute la série | Encarts, colonnes latérales |
| **Carrousel** | Bande défilante avec flèches | Bandeaux |
| **Diaporama** | Grande image, flèches, points, lecture automatique avec pause | Pages d'accueil |
| **Visionneuse intégrée** | Une image à la fois avec Précédent / Suivant et la description | Lecture de documents |
| **Pellicule** | Grande image et bande de miniatures dessous | Albums de famille |
| **Nuage de mots-clés** | Liste des mots-clés (taille selon le nombre de photos) ; un clic affiche les photos | Cartes postales par ville, personnes |

## 8. Les réglages d'une galerie

Les réglages sont rangés en onglets. Seuls ceux qui concernent la mise en page choisie s'affichent.

### Général

Largeur, hauteur et recadrage des miniatures ; hauteur des lignes (Justifiée, Mosaïque) ; colonnes ; espacement ; alignement. **Lien des miniatures** : visionneuse, image pleine taille, page du fichier joint, URL personnalisée (champ *Lien personnalisé* de chaque média) ou aucun lien. Pour Diaporama, Visionneuse intégrée et Pellicule : hauteur et cadrage de l'image principale, transition, défilement automatique et durée par image. Pour Blog : largeur maximale. **Retina** : miniatures 2x pour les écrans haute densité.

### Visionneuse

Visionneuse plein écran ouverte au clic : thème clair ou foncé, transition, diaporama automatique, boucle, remplir l'écran, légendes, compteur, bande de miniatures, boutons plein écran et téléchargement. **Bouton Diaporama** : affiche au-dessus de la galerie un bouton qui lance la visionneuse en lecture automatique.

### Apparence

Thème clair ou foncé, taille de bordure, coins arrondis (jusqu'au cercle), ombre portée, effet d'apparition, icône de chargement.

### Effets au survol

Zoom, assombrir, éclaircir, noir et blanc → couleur ; icône loupe ou plus.

### Légendes

Affichage (masquées, au survol, toujours sur l'image, sous l'image), source du titre et de la description (titre, légende, texte alternatif ou description du média), alignement.

### Pagination

Aucune, numéros de page, bouton « Charger plus » ou défilement infini ; nombre d'images par page. La visionneuse parcourt toutes les images, y compris celles des autres pages.

### Filtres

- **Afficher des boutons pour filtrer par mot-clé**, avec le choix de la taxonomie, du libellé « Tout », de l'affichage du nombre de photos, de l'ordre (alphabétique ou par nombre d'images) et d'un minimum d'images.
- **Style des filtres** : boutons, ou nuage (taille selon le nombre de photos).
- **Au départ** (Nuage de mots-clés) : afficher toutes les photos et un lien « Tout », ou seulement le nuage.
- **Recherche** : champ de recherche dans le titre, la légende, la description et les mots-clés, sans tenir compte des accents.
- Chaque mot-clé a sa propre adresse, par exemple `…/ma-page/?mgtag=bailleul`, à partager ou à mettre en favori.

### Avancé

- **Chargement différé**, **Protection** (désactive le clic droit sur les images ; dissuasif seulement), **Classes CSS** supplémentaires.
- **Mots-clés** (boutons de filtre et nuage) : apparence (contour, fond coloré, texte seul), couleur, couleur du mot-clé choisi, coins, casse, taille (variable ou identique).
- **Navigation** (pagination, « Charger plus », flèches et lecture du diaporama, de la pellicule et du carrousel, bouton « Diaporama », boutons de la visionneuse plein écran) : apparence, couleur, couleur active, coins.
- La couleur du texte est choisie automatiquement : foncée sur un fond clair, blanche sur un fond foncé.

### CSS personnalisé

Boîte réservée aux administrateurs. Exemple : `.mesgallery-12 .mg-item { border-radius: 0; }`, où 12 est le numéro de la galerie.

## 9. Importer des photos

**MesGaleries → Importer** (réservé aux administrateurs). L'import se fait par petits lots, avec une barre de progression et un journal ; gardez la page ouverte jusqu'à la fin. Relancer un import ne crée **jamais de doublon** : les photos déjà importées sont ignorées ou complétées.

### Depuis Gmedia

Le bloc s'affiche si Gmedia est présent sur le site.

1. Choisissez toutes les images, ou certains albums.
2. Options :
   - un dossier de la photothèque par album, rangé où vous voulez ;
   - une galerie MesGaleries par album, dans l'ordre de l'album ;
   - les tags et catégories Gmedia repris comme mots-clés photo.
3. Cliquez sur **Analyser**, puis sur **Importer**.

Sont repris : le fichier original (s'il a été conservé), le titre, la description (comme légende), la date, l'auteur et le lien. Gmedia n'est pas modifié.

### Depuis NextGEN Gallery (Imagely)

Le bloc s'affiche si les données NextGEN existent, même si NextGEN est désactivé.

1. Choisissez toutes les galeries, ou certaines. Une option ignore les photos masquées.
2. Options :
   - un dossier par galerie, éventuellement rangé sous le nom de son album NextGEN ;
   - une galerie MesGaleries par galerie NextGEN, dans le même ordre ;
   - les tags NextGEN repris comme mots-clés.
3. Cliquez sur **Analyser**, puis sur **Importer**.

Le fichier d'origine `_backup` (avant redimensionnement par NextGEN) est repris s'il existe. Les codes courts NextGEN des pages (`[ngg …]`, `[imagely …]`) ne sont pas convertis : remplacez-les par le bloc MesGaleries des galeries créées. Les liens vers ces galeries s'affichent à la fin de l'import.

### Depuis un dossier du serveur

1. Envoyez vos photos par FTP, par exemple dans `wp-content/uploads/import/montagne/`.
2. Choisissez le dossier dans le navigateur de dossiers.
3. Options :
   - inclure les sous-dossiers ;
   - créer des mots-clés à partir des noms de dossiers (`montagne/photo.jpg` → « montagne ») ;
   - ajouter des mots-clés supplémentaires ;
   - reprendre les mots-clés et la date de prise de vue enregistrés dans les photos ;
   - ranger les photos dans la photothèque, en recréant les sous-dossiers ;
   - ajouter les photos à une galerie ;
   - ignorer certains dossiers (miniatures d'autres extensions).
4. Cliquez sur **Analyser le dossier**, puis sur **Importer**.

Les images qui sont déjà dans `wp-content/uploads` sont ajoutées **sans copie**. Les autres sont **copiées** dans le dossier des médias, et l'original n'est jamais modifié.

Pour importer depuis un dossier situé hors de WordPress (par exemple TNG installé à côté), voir le filtre `mesgaleries_import_roots` à la [section 13](#13-pour-les-développeurs).

## 10. Outils

### Miniatures

- Les miniatures sont créées aux dimensions de chaque galerie, **en arrière-plan**, jamais pendant la visite d'un visiteur. Avant qu'elles soient prêtes, la galerie s'affiche avec les tailles déjà préparées par WordPress.
- **Préparer les miniatures** (boîte Miniatures) les crée toutes immédiatement, avec une barre de progression. C'est utile après avoir ajouté beaucoup de photos ou changé la mise en page.
- **Effacer le cache des miniatures** les recrée, par exemple après avoir retouché des images.

### Doublons

Dans la boîte **Doublons** d'une galerie :

1. Choisissez le niveau de ressemblance : quasi identiques, très ressemblantes (conseillé) ou ressemblantes.
2. Cochez si besoin **Comparer aussi les noms de fichiers**.
3. Cliquez sur **Rechercher les doublons**.

Les doublons sont présentés par groupes, avec la taille en pixels, le poids et la date de chaque photo ; la **meilleure qualité** est entourée en vert. **Retirer de la galerie** enlève une photo de la sélection (enregistrez ensuite la galerie). Rien n'est supprimé de la médiathèque.

### Export ZIP

- **Depuis une galerie :** boîte **Exporter les photos** (originaux, ou version plus légère), ou lien **Exporter (ZIP)** dans la liste des galeries.
- **Depuis la photothèque :** bouton **Exporter (ZIP)** sur la sélection.
- Le ZIP contient les photos numérotées dans l'ordre de la galerie, et un fichier `photos.csv` (titre, légende, description, texte alternatif, mots-clés, dossier, date) qui s'ouvre dans Excel ou LibreOffice.

### Utilisée dans

La colonne **Utilisée dans** de la liste des galeries, et la boîte du même nom sur l'écran d'une galerie, indiquent les pages, articles et widgets où chaque galerie est insérée. Un tiret « — » signale une galerie insérée nulle part.

### Corbeille

Une galerie à la corbeille n'est plus affichée nulle part. Les administrateurs voient à sa place un message qui le signale ; les visiteurs ne voient rien.

## 11. Recettes

### Cartes postales par ville (nuage de mots-clés)

1. Donnez à chaque carte le mot-clé de sa ville.
2. Créez une galerie **Par mots-clés** (toutes les villes), ou une galerie manuelle avec toutes les cartes.
3. Choisissez la mise en page **Nuage de mots-clés**.
4. Dans **Avancé**, réglez les mots-clés : couleur du site, casse MAJUSCULES, taille selon le nombre de photos.
5. Option **Au départ** : laissez-la décochée pour n'afficher que le nuage, ou cochez-la pour afficher aussi toutes les cartes.

### Articles de presse filtrés par famille (Masonry + boutons)

| Onglet | Réglage |
|---|---|
| Mise en page | Masonry |
| Légendes | Sous l'image ; titre = Titre ; description = Légende ; à gauche |
| Filtres | Afficher des boutons ; style Boutons ; libellé « Tout » ; nombre de photos décoché |
| Avancé | Mots-clés : fond coloré, couleur `#E6E6E6`, couleur choisie `#2B2B2B`, coins carrés, taille identique |

### Diaporama de page d'accueil

Mise en page **Diaporama**, hauteur 500 px, cadrage « Remplir le cadre », défilement automatique de 5 s. Dans Avancé, réglez la navigation : fond coloré, ronds, couleur du site.

## 12. Dépannage

| Problème | Solution |
|---|---|
| Photos un peu floues ou mal cadrées à la première visite | Les miniatures sont en cours de préparation en arrière-plan. Cliquez sur **Préparer les miniatures** pour tout créer tout de suite |
| Erreurs 500 intermittentes | MesGaleries ne crée plus d'images pendant les visites. Si l'erreur arrive aussi sur des pages sans galerie, c'est une limite de l'hébergement : robots trop nombreux, extensions lourdes. Consultez les journaux de l'hébergeur, bloquez les robots gourmands, et utilisez un cache de pages |
| Les couleurs ou la mise en page ne changent pas | Videz le cache de votre extension de cache, puis le cache du navigateur (Ctrl + F5). Vérifiez aussi que la boîte CSS personnalisé ne force pas d'autres valeurs |
| Le nom d'un mot-clé contient `''` | Ancienne donnée NextGEN : renommez-le dans Médias → Mots-clés photo |
| Une galerie reste vide | Pour une galerie automatique, vérifiez les mots-clés cochés avec **Voir les images correspondantes** ; une galerie non publiée n'est pas montrée aux visiteurs |
| L'export ZIP est indisponible | Demandez à votre hébergeur d'activer l'extension PHP « zip » |
| La comparaison visuelle des doublons est indisponible | Il faut l'extension PHP GD ; sans elle, seuls les fichiers identiques et les noms sont comparés |

**Journal d'erreurs :** ajoutez `define( 'WP_DEBUG', true ); define( 'WP_DEBUG_LOG', true ); define( 'WP_DEBUG_DISPLAY', false );` dans `wp-config.php`, reproduisez le problème, puis lisez `wp-content/debug.log`. Remettez ensuite `WP_DEBUG` à `false`.

## 13. Pour les développeurs

### Constantes (`wp-config.php`)

| Constante | Effet |
|---|---|
| `MESGALERIES_DISABLE_UPDATES` | `true` : ne vérifie pas les mises à jour sur GitHub |
| `MESGALERIES_DELETE_TAGS` | `true` : la désinstallation supprime aussi les mots-clés, les dossiers et l'appartenance à la photothèque |

### Filtres

| Filtre | Rôle |
|---|---|
| `mesgaleries_attachment_ids( $ids, $gallery_id, $settings, $source )` | Modifie la liste finale des images d'une galerie |
| `mesgaleries_gallery_html( $html, $gallery_id, $settings )` | Modifie le HTML d'une galerie |
| `mesgaleries_default_tag_limit( 500 )` | Nombre maximal d'images d'une galerie automatique sans limite fixée |
| `mesgaleries_import_roots( $roots )` | Dossiers racines autorisés pour l'import par dossier |
| `mesgaleries_generate_on_view( false )` | `true` : crée les miniatures pendant les visites (déconseillé) |

Exemple : autoriser l'import depuis le dossier des photos de TNG installé à côté de WordPress :

```php
add_filter( 'mesgaleries_import_roots', function ( $roots ) {
	$roots['tng'] = array( 'label' => 'TNG', 'path' => '/chemin/vers/tng/photos' );
	return $roots;
} );
```

### Données

| Élément | Nom |
|---|---|
| Type de contenu des galeries | `mg_gallery` |
| Mots-clés photo / dossiers | taxonomies `mg_media_tag` / `mg_media_folder` (sur les médias) |
| Réglages, source, sélection, CSS d'une galerie | métadonnées `_mg_settings`, `_mg_source`, `_mg_items`, `_mg_custom_css` |
| Photothèque, lien personnalisé, miniatures, empreintes | métadonnées des médias `_mg_in_library`, `_mg_url`, `_mg_thumbs`, `_mg_hash` |
| Miniatures générées | `wp-content/uploads/mesgaleries/` |
| Tâche de préparation des miniatures | événement programmé `mesgaleries_warm` |

### Traduction

L'interface est rédigée en français. Le modèle `languages/mesgaleries.pot` sert à créer d'autres langues (avec Loco Translate ou Poedit). Pour le régénérer après une modification : `python3 bin/make-pot.py`.

## 14. Désinstallation

Désactiver l'extension ne supprime rien. **Supprimer** l'extension (Extensions → Supprimer) efface :

- les galeries et leurs réglages ;
- les miniatures générées et les données techniques (cache, empreintes de doublons, tâches programmées).

Sont **conservés** :

- vos photos, qui restent dans la médiathèque ;
- les mots-clés, les dossiers et l'appartenance à la photothèque, sauf si `MESGALERIES_DELETE_TAGS` vaut `true` dans `wp-config.php`.

Avant de supprimer l'extension, retirez ses blocs et codes courts des pages : la colonne **Utilisée dans** indique où ils se trouvent.
