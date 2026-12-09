=== MesGaleries ===
Contributors: cedricmalvache
Tags: gallery, galerie, photos, lightbox, masonry
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.13.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Galeries photo et photothèque : galeries manuelles ou automatiques par mots-clés, 12 mises en page, visionneuse, imports Gmedia et NextGEN.

== Description ==

MesGaleries crée des galeries photo dans WordPress, sans service externe.

* **Photothèque** : vos photos rangées en dossiers, avec mots-clés, recherche et ajout par glisser-déposer ; on y pioche pour composer les galeries.
* **Galeries manuelles** (choix et ordre des photos) ou **automatiques** par mots-clés ou par dossier : une photo marquée « montagne » rejoint seule la galerie « montagne ».
* **12 mises en page** : Responsive, Grille, Justifiée, Masonry, Mosaïque, Blog, Vignette unique, Carrousel, Diaporama, Visionneuse intégrée, Pellicule, Nuage de mots-clés.
* **Visionneuse plein écran** intégrée : clavier, glisser sur mobile, diaporama, plein écran, miniatures, téléchargement.
* **Filtres par mot-clé**, nuage de mots-clés avec une adresse propre à chaque mot-clé, recherche, pagination.
* **Apparence réglable sans CSS** : bordures, coins, ombres, légendes, couleurs des mots-clés et des boutons.
* **Imports** : dossier du serveur (FTP), Gmedia, NextGEN Gallery (Imagely), avec titres, descriptions, dates, mots-clés et albums.
* **Outils** : recherche de doublons, export ZIP avec fichier CSV, colonne « Utilisée dans », préparation des miniatures en arrière-plan.
* **Insertion** : bloc « MesGaleries » ou code court `[mesgalerie id="12"]`, avec mise en page modifiable à chaque insertion.

Documentation complète : https://github.com/cedlelensois-lang/MesGaleries/blob/main/docs/guide.md

== Installation ==

1. Téléchargez `mesgaleries.zip` depuis la dernière version : https://github.com/cedlelensois-lang/MesGaleries/releases/latest
2. Dans WordPress : Extensions → Ajouter → Téléverser une extension, choisissez le fichier, puis Activer.
3. Menu « MesGaleries » : ajoutez des photos à la Photothèque, créez une galerie, puis insérez-la avec le bloc « MesGaleries ».

Les mises à jour sont ensuite proposées automatiquement dans Tableau de bord → Mises à jour.

== Frequently Asked Questions ==

= Mes photos restent-elles dans la médiathèque ? =

Oui. Les photos de la photothèque sont des médias WordPress ordinaires ; la photothèque ajoute des dossiers et des mots-clés.

= Comment créer une galerie qui se remplit toute seule ? =

Dans « Images de la galerie », choisissez « Par mots-clés ou dossier », puis cochez les mots-clés ou le dossier.

= L'extension contacte-t-elle un service externe ? =

Seulement api.github.com, au plus deux fois par jour, pour savoir si une nouvelle version existe. Aucune donnée du site n'est envoyée. Pour désactiver : `define( 'MESGALERIES_DISABLE_UPDATES', true );` dans wp-config.php.

= Que se passe-t-il si je supprime l'extension ? =

Les galeries, leurs réglages et les miniatures générées sont supprimés. Vos photos restent dans la médiathèque ; les mots-clés et dossiers sont conservés, sauf si `MESGALERIES_DELETE_TAGS` vaut `true` dans wp-config.php.

= Faut-il une extension PHP particulière ? =

GD (ou Imagick) pour les miniatures, présents sur presque tous les hébergements. L'export ZIP utilise l'extension PHP « zip ».

== Screenshots ==

1. Nuage de mots-clés : un clic sur un mot-clé affiche ses photos.
2. Masonry avec boutons de filtre et légendes.
3. Diaporama avec flèches, points et lecture automatique.

== Changelog ==

= 1.13.2 =
* Sécurité : la liste des galeries par l'API REST est réservée aux personnes qui peuvent écrire des articles (auparavant, les titres des galeries publiées étaient lisibles par tous).
* Sécurité : l'ajout de mots-clés ne crée plus de mot-clé quand aucune photo choisie n'est modifiable par l'utilisateur.
* Publication : actions GitHub figées par identifiant de commit.
* Audit de sécurité comparé aux CVE 2025-2026 des extensions de galerie (voir SECURITY.md).

= 1.13.1 =
* Lien « Vérifier les mises à jour » sous l'extension, dans la page Extensions.
* Le lien « Activer les mises à jour auto » apparaît maintenant aussi quand l'extension est à jour.

= 1.13.0 =
* Nouveau nom : MesGalleries devient MesGaleries (orthographe française). Le code court affiché devient [mesgalerie id="…"] ; [mesgallery], [mesgalleries] et le bloc existant continuent de fonctionner.
* Activer MesGaleries désactive l'ancienne extension MesGalleries et reprend ses galeries, réglages, mots-clés et miniatures sans rien recréer.
* Supprimer ensuite l'ancienne extension depuis l'administration ne supprime plus les galeries.

= 1.12.0 =
* Première publication sur GitHub.
* Mises à jour automatiques depuis les versions GitHub (désactivables).
* Fichier de traduction (languages/mesgaleries.pot) et traductions du bloc.
* Audit de sécurité et de conformité WordPress ; documentation complète.

= 1.11.2 =
* Une galerie mise à la corbeille n'est plus affichée, même pour les administrateurs (un message le signale à eux seuls).
* Une galerie non publiée affiche aux administrateurs un message indiquant que les visiteurs ne la voient pas.

= 1.11.1 =
* Onglet Avancé : le groupe « Boutons » devient « Navigation » (pagination, diaporama) pour ne plus le confondre
  avec les boutons de filtre, réglés par « Mots-clés ».

= 1.11.0 =
* Masonry rangé de gauche à droite (ordre de lecture conservé, colonnes pleines même après un filtre).
* Couleur du texte des boutons et mots-clés choisie automatiquement (foncé sur fond clair, blanc sur fond foncé).
* Option pour masquer le nombre de photos à côté des mots-clés.

= 1.10.0 =
* Colonne « Utilisée dans » dans la liste des galeries et boîte du même nom sur l'écran d'une galerie :
  pages, articles et widgets où la galerie est insérée (bloc ou code court), avec liens Modifier / Voir.

= 1.9.0 =
* Onglet Avancé, « Boutons » : apparence (contour, fond coloré, sans cadre), couleur, couleur active et coins
  de la pagination, du bouton « Charger plus », des flèches/points/lecture du diaporama, de la pellicule
  et du carrousel, du bouton « Diaporama » ; la couleur active s'applique aussi à la visionneuse plein écran.

= 1.8.0 =
* Plus aucune miniature créée pendant une visite (cause probable des erreurs 500 à la première visite) :
  la galerie s'affiche avec les tailles déjà préparées par WordPress, et les miniatures sont créées
  en arrière-plan par la tâche programmée de WordPress, par lots, jusqu'à ce qu'il n'en manque plus.
* Création programmée automatiquement à l'enregistrement d'une galerie et après les imports Gmedia / NextGEN.
* Moteur d'image GD utilisé de préférence pour les miniatures (mémoire surveillée par PHP).
* Une image dont le traitement a été interrompu n'est pas retentée en boucle (nouvel essai après 24 h).

= 1.7.1 =
* Les couleurs des mots-clés s'appliquent aussi avec « Selon le style choisi ».
* Les réglages d'aspect des mots-clés passent dans l'onglet Avancé (valeurs conservées).
* Espacement des choix dans les réglages corrigé.

= 1.7.0 =
* Apparence des mots-clés (contour, fond coloré, texte seul), couleur, couleur du mot-clé choisi,
  coins, casse (MAJUSCULES…), taille identique ou variable — sans écrire de CSS.

= 1.6.2 =
* Les apostrophes doublées dans les noms de mots-clés (« Steent''je », héritées de NextGEN) sont corrigées à l'import.

= 1.6.1 =
* Les mots-clés des filtres et du nuage sont de vrais liens (…?mgtag=…) : ouverture dans un nouvel onglet possible,
  et les styles de liens du thème peuvent s'y appliquer.

= 1.6.0 =
* Mise en page « Nuage de mots-clés » avec adresse propre à chaque mot-clé (?mgtag=…).
* Recherche de doublons dans une galerie (identiques, ressemblants, noms semblables).

= 1.5.0 =
* Import depuis NextGEN Gallery (Imagely) : originaux, textes, dates, tags, albums, ordre des galeries.

= 1.4.0 =
* Import depuis Gmedia (albums, tags, catégories, titres, descriptions, dates, ordre des albums).

= 1.3.1 =
* Correctif des erreurs 500 intermittentes : création des miniatures limitée par visite (8 images, 5 s),
  à partir d'une taille intermédiaire existante, mémoire augmentée, erreurs d'image interceptées,
  échecs mémorisés 24 h au lieu d'être retentés à chaque visite.
* Bouton « Préparer les miniatures » dans chaque galerie.
* Import par lots de 2 images, erreurs interceptées image par image.
* Fonctionne même sans l'extension PHP mbstring.

= 1.3.0 =
* Nouvelles mises en page : Diaporama, Visionneuse intégrée, Pellicule, Mosaïque, Blog.
* Champ de recherche, filtres en nuage de mots-clés, bouton « Diaporama ».
* Choix de la mise en page, des colonnes et des images par page à chaque insertion (bloc et code court).

= 1.2.0 =
* Photothèque : dossiers, filtres, téléversement, sélection et actions groupées, sélecteur dans l'écran galerie.
* Galeries automatiques par dossier.
* Export ZIP par galerie ou par sélection, avec fichier CSV des informations.
* Import : rangement dans la photothèque et ses dossiers.
* Médiathèque : action « Ajouter à la photothèque ».

= 1.1.0 =
* Import depuis un dossier du serveur (mots-clés dossiers / IPTC, dates EXIF, import par lots).
* Ajout et retrait de mots-clés photo sur plusieurs médias (médiathèque grille et liste).

= 1.0.0 =
* Première version.

== Upgrade Notice ==

= 1.13.2 =
Renforcement de la sécurité : mise à jour recommandée.

= 1.13.0 =
Nouveau nom MesGaleries : installez-la et activez-la, elle reprend vos galeries et désactive l'ancienne MesGalleries, que vous pourrez ensuite supprimer.

= 1.12.0 =
Première version publiée sur GitHub ; les mises à jour suivantes seront proposées automatiquement.
