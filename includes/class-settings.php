<?php
/**
 * Schéma des réglages d'une galerie : définition, valeurs par défaut, nettoyage.
 *
 * Toutes les options sont décrites ici une seule fois ; l'interface d'administration
 * et la validation à l'enregistrement sont générées à partir de ce schéma.
 *
 * @package MesGaleries
 */

namespace MesGaleries;

defined( 'ABSPATH' ) || exit;

/**
 * Réglages.
 */
class Settings {

	const META     = '_mg_settings';
	const META_CSS = '_mg_custom_css';
	const CSS_MAX  = 50000;

	/**
	 * Cache du schéma.
	 *
	 * @var array|null
	 */
	private static $schema = null;

	/**
	 * Mises en page disponibles.
	 */
	public static function layouts(): array {
		return array(
			'responsive' => array(
				'label' => __( 'Responsive', 'mesgaleries' ),
				'rects' => array( array( 2, 2, 17, 13 ), array( 21, 2, 17, 13 ), array( 2, 17, 17, 13 ), array( 21, 17, 17, 13 ) ),
			),
			'grid'       => array(
				'label' => __( 'Grille', 'mesgaleries' ),
				'rects' => array( array( 2, 2, 10, 13 ), array( 15, 2, 10, 13 ), array( 28, 2, 10, 13 ), array( 2, 17, 10, 13 ), array( 15, 17, 10, 13 ), array( 28, 17, 10, 13 ) ),
			),
			'justified'  => array(
				'label' => __( 'Justifiée', 'mesgaleries' ),
				'rects' => array( array( 2, 2, 14, 8 ), array( 18, 2, 20, 8 ), array( 2, 12, 22, 8 ), array( 26, 12, 12, 8 ), array( 2, 22, 10, 8 ), array( 14, 22, 24, 8 ) ),
			),
			'masonry'    => array(
				'label' => __( 'Masonry', 'mesgaleries' ),
				'rects' => array( array( 2, 2, 10, 12 ), array( 15, 2, 10, 7 ), array( 28, 2, 10, 16 ), array( 2, 16, 10, 14 ), array( 15, 11, 10, 19 ), array( 28, 20, 10, 10 ) ),
			),
			'single'     => array(
				'label' => __( 'Vignette unique', 'mesgaleries' ),
				'rects' => array( array( 6, 2, 28, 22 ), array( 12, 27, 16, 3 ) ),
			),
			'carousel'   => array(
				'label' => __( 'Carrousel', 'mesgaleries' ),
				'rects' => array( array( 1, 8, 6, 16 ), array( 10, 4, 20, 24 ), array( 33, 8, 6, 16 ) ),
			),
			'slideshow'  => array(
				'label' => __( 'Diaporama', 'mesgaleries' ),
				'rects' => array( array( 2, 3, 36, 22 ), array( 15, 28, 2, 2 ), array( 19, 28, 2, 2 ), array( 23, 28, 2, 2 ) ),
			),
			'browser'    => array(
				'label' => __( 'Visionneuse intégrée', 'mesgaleries' ),
				'rects' => array( array( 8, 2, 24, 20 ), array( 1, 10, 4, 4 ), array( 35, 10, 4, 4 ), array( 14, 26, 12, 3 ) ),
			),
			'filmstrip'  => array(
				'label' => __( 'Pellicule', 'mesgaleries' ),
				'rects' => array( array( 2, 2, 36, 20 ), array( 2, 25, 8, 6 ), array( 12, 25, 8, 6 ), array( 22, 25, 8, 6 ), array( 32, 25, 6, 6 ) ),
			),
			'mosaic'     => array(
				'label' => __( 'Mosaïque', 'mesgaleries' ),
				'rects' => array( array( 2, 2, 17, 17 ), array( 21, 2, 17, 8 ), array( 21, 11, 8, 8 ), array( 30, 11, 8, 8 ), array( 2, 21, 8, 9 ), array( 12, 21, 26, 9 ) ),
			),
			'blog'       => array(
				'label' => __( 'Blog', 'mesgaleries' ),
				'rects' => array( array( 6, 1, 28, 11 ), array( 6, 13, 18, 2 ), array( 6, 17, 28, 11 ), array( 6, 29, 14, 2 ) ),
			),
			'tagcloud'   => array(
				'label' => __( 'Nuage de mots-clés', 'mesgaleries' ),
				'rects' => array( array( 2, 4, 10, 3 ), array( 15, 3, 16, 5 ), array( 33, 4, 5, 3 ), array( 4, 11, 14, 5 ), array( 21, 12, 9, 3 ), array( 2, 20, 6, 3 ), array( 11, 19, 20, 5 ), array( 33, 20, 5, 3 ), array( 8, 27, 24, 3 ) ),
			),
		);
	}

	/**
	 * Schéma complet, groupé par onglet.
	 */
	public static function schema(): array {
		if ( null !== self::$schema ) {
			return self::$schema;
		}

		$sized   = array( 'responsive', 'grid', 'single', 'carousel' );
		$texts   = array(
			'none'        => __( 'Aucun', 'mesgaleries' ),
			'title'       => __( 'Titre', 'mesgaleries' ),
			'caption'     => __( 'Légende', 'mesgaleries' ),
			'alt'         => __( 'Texte alternatif', 'mesgaleries' ),
			'description' => __( 'Description', 'mesgaleries' ),
		);
		$align   = array(
			'left'   => __( 'À gauche', 'mesgaleries' ),
			'center' => __( 'Centré', 'mesgaleries' ),
			'right'  => __( 'À droite', 'mesgaleries' ),
		);
		$columns = array( 'auto' => __( 'Auto', 'mesgaleries' ) );
		for ( $i = 1; $i <= 6; $i++ ) {
			/* translators: %d: nombre de colonnes */
			$columns[ (string) $i ] = sprintf( _n( '%d colonne', '%d colonnes', $i, 'mesgaleries' ), $i );
		}

		self::$schema = array(
			'_hidden'    => array(
				'hidden' => true,
				'fields' => array(
					'layout' => array(
						'type'    => 'radio',
						'default' => 'responsive',
						'options' => wp_list_pluck( self::layouts(), 'label' ),
					),
					'sort'   => array(
						'type'    => 'radio',
						'default' => 'default',
						'options' => array(
							'default'       => __( 'Par défaut (ordre manuel, ou plus récent en premier)', 'mesgaleries' ),
							'date_desc'     => __( 'Date de création – plus récent en premier', 'mesgaleries' ),
							'date_asc'      => __( 'Date de création – plus ancien en premier', 'mesgaleries' ),
							'modified_desc' => __( 'Date de modification – plus récent en premier', 'mesgaleries' ),
							'modified_asc'  => __( 'Date de modification – plus ancien en premier', 'mesgaleries' ),
							'title_asc'     => __( 'Titre – ordre alphabétique', 'mesgaleries' ),
							'title_desc'    => __( 'Titre – ordre inverse', 'mesgaleries' ),
							'filename_asc'  => __( 'Nom de fichier – ordre alphabétique', 'mesgaleries' ),
							'filename_desc' => __( 'Nom de fichier – ordre inverse', 'mesgaleries' ),
							'random'        => __( 'Aléatoire', 'mesgaleries' ),
						),
					),
				),
			),

			'general'    => array(
				'label'  => __( 'Général', 'mesgaleries' ),
				'icon'   => 'dashicons-admin-generic',
				'fields' => array(
					'thumb_width'  => array(
						'type'    => 'number',
						'label'   => __( 'Largeur des miniatures', 'mesgaleries' ),
						'default' => 270,
						'min'     => 40,
						'max'     => 1600,
						'unit'    => 'px',
						'layouts' => array( 'responsive', 'grid', 'masonry', 'single', 'carousel' ),
					),
					'thumb_height' => array(
						'type'    => 'number',
						'label'   => __( 'Hauteur des miniatures', 'mesgaleries' ),
						'default' => 230,
						'min'     => 0,
						'max'     => 1600,
						'unit'    => 'px',
						'desc'    => __( '0 = hauteur automatique (proportions d’origine).', 'mesgaleries' ),
						'layouts' => $sized,
					),
					'thumb_crop'   => array(
						'type'           => 'checkbox',
						'label'          => __( 'Recadrage', 'mesgaleries' ),
						'checkbox_label' => __( 'Recadrer les miniatures aux dimensions exactes', 'mesgaleries' ),
						'default'        => true,
						'layouts'        => $sized,
					),
					'row_height'   => array(
						'type'    => 'number',
						'label'   => __( 'Hauteur des lignes', 'mesgaleries' ),
						'default' => 220,
						'min'     => 60,
						'max'     => 800,
						'unit'    => 'px',
						'desc'    => __( 'Justifiée : hauteur cible de chaque ligne. Mosaïque : taille d’une case.', 'mesgaleries' ),
						'layouts' => array( 'justified', 'mosaic' ),
					),
					'columns'      => array(
						'type'    => 'radio',
						'label'   => __( 'Colonnes', 'mesgaleries' ),
						'default' => 'auto',
						'options' => $columns,
						'desc'    => __( 'Auto utilise toute la place disponible selon la largeur des miniatures. Le nombre diminue automatiquement sur mobile.', 'mesgaleries' ),
						'layouts' => array( 'grid', 'masonry' ),
					),
					'gap'          => array(
						'type'    => 'number',
						'label'   => __( 'Espacement', 'mesgaleries' ),
						'default' => 10,
						'min'     => 0,
						'max'     => 80,
						'unit'    => 'px',
					),
					'alignment'    => array(
						'type'    => 'radio',
						'label'   => __( 'Alignement', 'mesgaleries' ),
						'default' => 'center',
						'options' => $align,
						'layouts' => array( 'responsive', 'single' ),
					),
					'link'         => array(
						'type'    => 'radio',
						'label'   => __( 'Lien des miniatures', 'mesgaleries' ),
						'default' => 'lightbox',
						'options' => array(
							'lightbox'   => __( 'Visionneuse (lightbox)', 'mesgaleries' ),
							'file'       => __( 'Image pleine taille', 'mesgaleries' ),
							'attachment' => __( 'Page du fichier joint', 'mesgaleries' ),
							'custom'     => __( 'URL personnalisée (champ du média)', 'mesgaleries' ),
							'none'       => __( 'Aucun lien', 'mesgaleries' ),
						),
						'desc'    => __( 'L’URL personnalisée se règle dans la fiche de chaque média (« Lien personnalisé MesGaleries »).', 'mesgaleries' ),
					),
					'link_target'  => array(
						'type'    => 'radio',
						'label'   => __( 'Ouverture des liens', 'mesgaleries' ),
						'default' => '_self',
						'options' => array(
							'_self'  => __( 'Même onglet', 'mesgaleries' ),
							'_blank' => __( 'Nouvel onglet', 'mesgaleries' ),
						),
						'desc'    => __( 'Sans effet avec la visionneuse.', 'mesgaleries' ),
					),
					'stage_height' => array(
						'type'    => 'number',
						'label'   => __( 'Hauteur de l’image principale', 'mesgaleries' ),
						'default' => 520,
						'min'     => 200,
						'max'     => 1200,
						'unit'    => 'px',
						'desc'    => __( 'Réduite automatiquement sur les petits écrans.', 'mesgaleries' ),
						'layouts' => array( 'slideshow', 'browser', 'filmstrip' ),
					),
					'stage_fit'    => array(
						'type'    => 'radio',
						'label'   => __( 'Cadrage de l’image principale', 'mesgaleries' ),
						'default' => 'contain',
						'options' => array(
							'contain' => __( 'Image entière', 'mesgaleries' ),
							'cover'   => __( 'Remplir le cadre (peut rogner)', 'mesgaleries' ),
						),
						'layouts' => array( 'slideshow', 'browser', 'filmstrip' ),
					),
					'stage_transition' => array(
						'type'    => 'radio',
						'label'   => __( 'Transition', 'mesgaleries' ),
						'default' => 'fade',
						'options' => array(
							'fade'  => __( 'Fondu', 'mesgaleries' ),
							'slide' => __( 'Glissement', 'mesgaleries' ),
							'none'  => __( 'Aucune', 'mesgaleries' ),
						),
						'layouts' => array( 'slideshow', 'browser', 'filmstrip' ),
					),
					'stage_autoplay' => array(
						'type'           => 'checkbox',
						'label'          => __( 'Défilement automatique', 'mesgaleries' ),
						'checkbox_label' => __( 'Passer à l’image suivante automatiquement (avec bouton pause)', 'mesgaleries' ),
						'default'        => true,
						'layouts'        => array( 'slideshow', 'filmstrip' ),
					),
					'stage_delay'  => array(
						'type'    => 'number',
						'label'   => __( 'Durée par image', 'mesgaleries' ),
						'default' => 5,
						'min'     => 2,
						'max'     => 60,
						'unit'    => 's',
						'layouts' => array( 'slideshow', 'filmstrip' ),
					),
					'blog_width'   => array(
						'type'    => 'number',
						'label'   => __( 'Largeur maximale', 'mesgaleries' ),
						'default' => 900,
						'min'     => 0,
						'max'     => 2400,
						'unit'    => 'px',
						'desc'    => __( '0 = toute la largeur disponible. Les légendes s’affichent sous chaque photo, description complète.', 'mesgaleries' ),
						'layouts' => array( 'blog' ),
					),
					'retina'       => array(
						'type'           => 'checkbox',
						'label'          => __( 'Retina', 'mesgaleries' ),
						'checkbox_label' => __( 'Générer aussi des miniatures 2x pour les écrans haute densité', 'mesgaleries' ),
						'default'        => false,
						'desc'           => __( 'Augmente l’espace disque utilisé.', 'mesgaleries' ),
					),
				),
			),

			'lightbox'   => array(
				'label'  => __( 'Visionneuse', 'mesgaleries' ),
				'icon'   => 'dashicons-format-image',
				'fields' => array(
					'slideshow_link' => array(
						'type'           => 'checkbox',
						'label'          => __( 'Bouton Diaporama', 'mesgaleries' ),
						'checkbox_label' => __( 'Afficher un bouton « Diaporama » au-dessus de la galerie (ouvre la visionneuse en lecture automatique)', 'mesgaleries' ),
						'default'        => false,
					),
					'lb_theme'      => array(
						'type'    => 'radio',
						'label'   => __( 'Thème', 'mesgaleries' ),
						'default' => 'dark',
						'options' => array(
							'dark'  => __( 'Foncé', 'mesgaleries' ),
							'light' => __( 'Clair', 'mesgaleries' ),
						),
					),
					'lb_transition' => array(
						'type'    => 'radio',
						'label'   => __( 'Transition', 'mesgaleries' ),
						'default' => 'fade',
						'options' => array(
							'fade'  => __( 'Fondu', 'mesgaleries' ),
							'slide' => __( 'Glissement', 'mesgaleries' ),
							'none'  => __( 'Aucune', 'mesgaleries' ),
						),
					),
					'lb_autoplay'   => array(
						'type'           => 'checkbox',
						'label'          => __( 'Diaporama', 'mesgaleries' ),
						'checkbox_label' => __( 'Démarrer automatiquement le diaporama', 'mesgaleries' ),
						'default'        => false,
					),
					'lb_delay'      => array(
						'type'    => 'number',
						'label'   => __( 'Durée par image', 'mesgaleries' ),
						'default' => 4,
						'min'     => 1,
						'max'     => 30,
						'unit'    => 's',
					),
					'lb_loop'       => array(
						'type'           => 'checkbox',
						'label'          => __( 'Boucle', 'mesgaleries' ),
						'checkbox_label' => __( 'Revenir à la première image après la dernière', 'mesgaleries' ),
						'default'        => true,
					),
					'lb_fit'        => array(
						'type'           => 'checkbox',
						'label'          => __( 'Remplir l’écran', 'mesgaleries' ),
						'checkbox_label' => __( 'Agrandir les images pour couvrir toute la zone (peut rogner)', 'mesgaleries' ),
						'default'        => false,
					),
					'lb_captions'   => array(
						'type'           => 'checkbox',
						'label'          => __( 'Légendes', 'mesgaleries' ),
						'checkbox_label' => __( 'Afficher titre et description', 'mesgaleries' ),
						'default'        => true,
					),
					'lb_counter'    => array(
						'type'           => 'checkbox',
						'label'          => __( 'Compteur', 'mesgaleries' ),
						'checkbox_label' => __( 'Afficher « 3 / 24 »', 'mesgaleries' ),
						'default'        => true,
					),
					'lb_thumbs'     => array(
						'type'           => 'checkbox',
						'label'          => __( 'Bande de miniatures', 'mesgaleries' ),
						'checkbox_label' => __( 'Afficher les miniatures en bas', 'mesgaleries' ),
						'default'        => true,
					),
					'lb_fullscreen' => array(
						'type'           => 'checkbox',
						'label'          => __( 'Plein écran', 'mesgaleries' ),
						'checkbox_label' => __( 'Afficher le bouton plein écran', 'mesgaleries' ),
						'default'        => true,
					),
					'lb_download'   => array(
						'type'           => 'checkbox',
						'label'          => __( 'Téléchargement', 'mesgaleries' ),
						'checkbox_label' => __( 'Afficher le bouton de téléchargement', 'mesgaleries' ),
						'default'        => false,
					),
				),
			),

			'appearance' => array(
				'label'  => __( 'Apparence', 'mesgaleries' ),
				'icon'   => 'dashicons-admin-appearance',
				'fields' => array(
					'theme'  => array(
						'type'    => 'radio',
						'label'   => __( 'Thème', 'mesgaleries' ),
						'default' => 'light',
						'options' => array(
							'light' => __( 'Clair', 'mesgaleries' ),
							'dark'  => __( 'Foncé', 'mesgaleries' ),
						),
					),
					'border' => array(
						'type'    => 'radio',
						'label'   => __( 'Taille de bordure', 'mesgaleries' ),
						'default' => 'none',
						'options' => array(
							'none'   => __( 'Aucune', 'mesgaleries' ),
							'thin'   => __( 'Fine', 'mesgaleries' ),
							'medium' => __( 'Moyenne', 'mesgaleries' ),
							'thick'  => __( 'Épaisse', 'mesgaleries' ),
						),
					),
					'radius' => array(
						'type'    => 'radio',
						'label'   => __( 'Coins arrondis', 'mesgaleries' ),
						'default' => 'none',
						'options' => array(
							'none'   => __( 'Aucun', 'mesgaleries' ),
							'small'  => __( 'Petit', 'mesgaleries' ),
							'medium' => __( 'Moyen', 'mesgaleries' ),
							'large'  => __( 'Grand', 'mesgaleries' ),
							'xl'     => __( 'Très grand', 'mesgaleries' ),
							'full'   => __( 'Cercle / ovale', 'mesgaleries' ),
						),
					),
					'shadow' => array(
						'type'    => 'radio',
						'label'   => __( 'Ombre portée', 'mesgaleries' ),
						'default' => 'medium',
						'options' => array(
							'none'    => __( 'Aucune', 'mesgaleries' ),
							'outline' => __( 'Contour', 'mesgaleries' ),
							'small'   => __( 'Petite', 'mesgaleries' ),
							'medium'  => __( 'Moyenne', 'mesgaleries' ),
							'large'   => __( 'Grande', 'mesgaleries' ),
						),
					),
					'appear' => array(
						'type'    => 'radio',
						'label'   => __( 'Effet d’apparition', 'mesgaleries' ),
						'default' => 'fade',
						'options' => array(
							'none'     => __( 'Aucun', 'mesgaleries' ),
							'fade'     => __( 'Fondu', 'mesgaleries' ),
							'slide-up' => __( 'Glissé vers le haut', 'mesgaleries' ),
							'zoom'     => __( 'Agrandissement', 'mesgaleries' ),
							'flip'     => __( 'Bascule', 'mesgaleries' ),
						),
						'desc'    => __( 'Désactivé automatiquement si le visiteur a demandé à réduire les animations.', 'mesgaleries' ),
					),
					'loader' => array(
						'type'           => 'checkbox',
						'label'          => __( 'Icône de chargement', 'mesgaleries' ),
						'checkbox_label' => __( 'Afficher un indicateur pendant le chargement des miniatures', 'mesgaleries' ),
						'default'        => true,
					),
				),
			),

			'hover'      => array(
				'label'  => __( 'Effets au survol', 'mesgaleries' ),
				'icon'   => 'dashicons-star-filled',
				'fields' => array(
					'hover'      => array(
						'type'    => 'radio',
						'label'   => __( 'Effet', 'mesgaleries' ),
						'default' => 'zoom',
						'options' => array(
							'none'      => __( 'Aucun', 'mesgaleries' ),
							'zoom'      => __( 'Zoom', 'mesgaleries' ),
							'darken'    => __( 'Assombrir', 'mesgaleries' ),
							'lighten'   => __( 'Éclaircir', 'mesgaleries' ),
							'grayscale' => __( 'Noir & blanc → couleur', 'mesgaleries' ),
						),
					),
					'hover_icon' => array(
						'type'    => 'radio',
						'label'   => __( 'Icône', 'mesgaleries' ),
						'default' => 'none',
						'options' => array(
							'none' => __( 'Aucune', 'mesgaleries' ),
							'zoom' => __( 'Loupe', 'mesgaleries' ),
							'plus' => __( 'Plus', 'mesgaleries' ),
						),
					),
				),
			),

			'captions'   => array(
				'label'  => __( 'Légendes', 'mesgaleries' ),
				'icon'   => 'dashicons-format-quote',
				'fields' => array(
					'caption_position' => array(
						'type'    => 'radio',
						'label'   => __( 'Affichage', 'mesgaleries' ),
						'default' => 'hover',
						'options' => array(
							'none'    => __( 'Masquées', 'mesgaleries' ),
							'hover'   => __( 'Au survol', 'mesgaleries' ),
							'overlay' => __( 'Toujours sur l’image', 'mesgaleries' ),
							'below'   => __( 'Sous l’image', 'mesgaleries' ),
						),
					),
					'caption_title'    => array(
						'type'    => 'select',
						'label'   => __( 'Source du titre', 'mesgaleries' ),
						'default' => 'title',
						'options' => $texts,
					),
					'caption_desc'     => array(
						'type'    => 'select',
						'label'   => __( 'Source de la description', 'mesgaleries' ),
						'default' => 'caption',
						'options' => $texts,
					),
					'caption_align'    => array(
						'type'    => 'radio',
						'label'   => __( 'Alignement du texte', 'mesgaleries' ),
						'default' => 'center',
						'options' => $align,
					),
				),
			),

			'pagination' => array(
				'label'  => __( 'Pagination', 'mesgaleries' ),
				'icon'   => 'dashicons-admin-page',
				'fields' => array(
					'paging'    => array(
						'type'    => 'radio',
						'label'   => __( 'Type', 'mesgaleries' ),
						'default' => 'none',
						'options' => array(
							'none'     => __( 'Aucune', 'mesgaleries' ),
							'numbers'  => __( 'Numéros de page', 'mesgaleries' ),
							'loadmore' => __( 'Bouton « Charger plus »', 'mesgaleries' ),
							'infinite' => __( 'Défilement infini', 'mesgaleries' ),
						),
						'desc'    => __( 'Sans effet pour Vignette unique, Carrousel, Diaporama, Visionneuse intégrée et Pellicule.', 'mesgaleries' ),
					),
					'page_size' => array(
						'type'    => 'number',
						'label'   => __( 'Images par page', 'mesgaleries' ),
						'default' => 24,
						'min'     => 1,
						'max'     => 500,
					),
				),
			),

			'filtering'  => array(
				'label'  => __( 'Filtres', 'mesgaleries' ),
				'icon'   => 'dashicons-filter',
				'fields' => array(
					'filter_enabled'  => array(
						'type'           => 'checkbox',
						'label'          => __( 'Filtres', 'mesgaleries' ),
						'checkbox_label' => __( 'Afficher des boutons pour filtrer par mot-clé', 'mesgaleries' ),
						'default'        => false,
					),
					'filter_taxonomy' => array(
						'type'    => 'select',
						'label'   => __( 'Taxonomie des filtres', 'mesgaleries' ),
						'default' => PostTypes::TAG,
						'options' => 'attachment_taxonomies',
					),
					'filter_all'      => array(
						'type'    => 'text',
						'label'   => __( 'Libellé « Tout »', 'mesgaleries' ),
						'default' => __( 'Tout', 'mesgaleries' ),
					),
					'filter_counts'   => array(
						'type'           => 'checkbox',
						'label'          => __( 'Nombre de photos', 'mesgaleries' ),
						'checkbox_label' => __( 'Afficher le nombre de photos à côté de chaque mot-clé (boutons)', 'mesgaleries' ),
						'default'        => true,
					),
					'filter_order'    => array(
						'type'    => 'radio',
						'label'   => __( 'Ordre des filtres', 'mesgaleries' ),
						'default' => 'name',
						'options' => array(
							'name'  => __( 'Alphabétique', 'mesgaleries' ),
							'count' => __( 'Nombre d’images', 'mesgaleries' ),
						),
					),
					'filter_min'      => array(
						'type'    => 'number',
						'label'   => __( 'Minimum d’images', 'mesgaleries' ),
						'default' => 1,
						'min'     => 1,
						'max'     => 100,
						'desc'    => __( 'Masque les mots-clés présents sur moins d’images que ce nombre.', 'mesgaleries' ),
					),
					'cloud_show_all'  => array(
						'type'           => 'checkbox',
						'label'          => __( 'Au départ', 'mesgaleries' ),
						'checkbox_label' => __( 'Afficher toutes les photos (et un lien « Tout ») avant qu’un mot-clé soit choisi', 'mesgaleries' ),
						'default'        => false,
						'desc'           => __( 'Sinon, seul le nuage s’affiche ; un clic sur un mot-clé fait apparaître ses photos. Chaque mot-clé a sa propre adresse (…?mgtag=bailleul), à partager ou mettre en favori.', 'mesgaleries' ),
						'layouts'        => array( 'tagcloud' ),
					),
					'filter_style'    => array(
						'type'    => 'radio',
						'label'   => __( 'Style des filtres', 'mesgaleries' ),
						'default' => 'pills',
						'options' => array(
							'pills' => __( 'Boutons', 'mesgaleries' ),
							'cloud' => __( 'Nuage de mots-clés (taille selon le nombre de photos)', 'mesgaleries' ),
						),
					),
					'search_enabled'  => array(
						'type'           => 'checkbox',
						'label'          => __( 'Recherche', 'mesgaleries' ),
						'checkbox_label' => __( 'Afficher un champ de recherche (titre, légende, description, mots-clés)', 'mesgaleries' ),
						'default'        => false,
					),
					'filter_align'    => array(
						'type'    => 'radio',
						'label'   => __( 'Alignement', 'mesgaleries' ),
						'default' => 'center',
						'options' => $align,
					),
				),
			),

			'advanced'   => array(
				'label'  => __( 'Avancé', 'mesgaleries' ),
				'icon'   => 'dashicons-admin-tools',
				'fields' => array(
					'lazy'          => array(
						'type'           => 'checkbox',
						'label'          => __( 'Chargement différé', 'mesgaleries' ),
						'checkbox_label' => __( 'Charger les images seulement à l’approche de l’écran (lazy loading natif)', 'mesgaleries' ),
						'default'        => true,
					),
					'no_rightclick' => array(
						'type'           => 'checkbox',
						'label'          => __( 'Protection', 'mesgaleries' ),
						'checkbox_label' => __( 'Désactiver le clic droit et le glisser-déposer sur les images', 'mesgaleries' ),
						'default'        => false,
						'desc'           => __( 'Dissuasif seulement : une image affichée peut toujours être récupérée.', 'mesgaleries' ),
					),
					'css_class'     => array(
						'type'    => 'text',
						'label'   => __( 'Classes CSS', 'mesgaleries' ),
						'default' => '',
						'desc'    => __( 'Classes supplémentaires, séparées par des espaces.', 'mesgaleries' ),
					),
					'tag_shape'       => array(
						'type'    => 'radio',
						'label'   => __( 'Mots-clés : apparence', 'mesgaleries' ),
						'desc'    => __( 'Boutons de filtre (« Tout », chaque mot-clé) et nuage de mots-clés.', 'mesgaleries' ),
						'default' => 'auto',
						'options' => array(
							'auto'    => __( 'Selon le style choisi', 'mesgaleries' ),
							'outline' => __( 'Contour', 'mesgaleries' ),
							'filled'  => __( 'Fond coloré', 'mesgaleries' ),
							'plain'   => __( 'Texte seul', 'mesgaleries' ),
						),
					),
					'tag_color'       => array(
						'type'    => 'color',
						'label'   => __( 'Couleur des mots-clés', 'mesgaleries' ),
						'default' => '',
						'desc'    => __( 'Pour les filtres et le nuage de mots-clés : texte et contour (ou fond). Vide = couleur par défaut.', 'mesgaleries' ),
					),
					'tag_active'      => array(
						'type'    => 'color',
						'label'   => __( 'Couleur du mot-clé choisi', 'mesgaleries' ),
						'default' => '',
						'desc'    => __( 'Fond du mot-clé sélectionné (et au survol). Vide = même couleur que ci-dessus.', 'mesgaleries' ),
					),
					'tag_radius'      => array(
						'type'    => 'radio',
						'label'   => __( 'Mots-clés : coins', 'mesgaleries' ),
						'default' => 'pill',
						'options' => array(
							'square'  => __( 'Carrés', 'mesgaleries' ),
							'rounded' => __( 'Arrondis', 'mesgaleries' ),
							'pill'    => __( 'Pilule', 'mesgaleries' ),
						),
					),
					'tag_case'        => array(
						'type'    => 'radio',
						'label'   => __( 'Mots-clés : casse', 'mesgaleries' ),
						'default' => 'none',
						'options' => array(
							'none'       => __( 'Telle quelle', 'mesgaleries' ),
							'upper'      => __( 'MAJUSCULES', 'mesgaleries' ),
							'capitalize' => __( 'Première Lettre En Majuscule', 'mesgaleries' ),
						),
					),
					'tag_size'        => array(
						'type'    => 'radio',
						'label'   => __( 'Mots-clés : taille', 'mesgaleries' ),
						'default' => 'varied',
						'options' => array(
							'varied' => __( 'Selon le nombre de photos (nuage)', 'mesgaleries' ),
							'same'   => __( 'Identique pour tous', 'mesgaleries' ),
						),
					),
					'ctrl_shape'      => array(
						'type'    => 'radio',
						'label'   => __( 'Navigation : apparence', 'mesgaleries' ),
						'default' => 'auto',
						'options' => array(
							'auto'    => __( 'Par défaut', 'mesgaleries' ),
							'outline' => __( 'Contour', 'mesgaleries' ),
							'filled'  => __( 'Fond coloré', 'mesgaleries' ),
							'plain'   => __( 'Sans cadre', 'mesgaleries' ),
						),
						'desc'    => __( 'Pagination (‹ 1 2 ›), « Charger plus », flèches et lecture du diaporama, de la pellicule et du carrousel, bouton « Diaporama ». Les boutons de filtre (« Tout », noms…) se règlent avec « Mots-clés » ci-dessus.', 'mesgaleries' ),
					),
					'ctrl_color'      => array(
						'type'    => 'color',
						'label'   => __( 'Navigation : couleur', 'mesgaleries' ),
						'default' => '',
						'desc'    => __( 'Texte et contour (ou fond). Vide = couleur par défaut.', 'mesgaleries' ),
					),
					'ctrl_active'     => array(
						'type'    => 'color',
						'label'   => __( 'Navigation : couleur active', 'mesgaleries' ),
						'default' => '',
						'desc'    => __( 'Page en cours, point du diaporama, survol, et boutons de la visionneuse plein écran. Vide = même couleur que ci-dessus.', 'mesgaleries' ),
					),
					'ctrl_radius'     => array(
						'type'    => 'radio',
						'label'   => __( 'Navigation : coins', 'mesgaleries' ),
						'default' => 'auto',
						'options' => array(
							'auto'    => __( 'Par défaut', 'mesgaleries' ),
							'square'  => __( 'Carrés', 'mesgaleries' ),
							'rounded' => __( 'Arrondis', 'mesgaleries' ),
							'pill'    => __( 'Ronds / pilule', 'mesgaleries' ),
						),
					),
				),
			),
		);

		return self::$schema;
	}

	/**
	 * Liste à plat des champs.
	 */
	public static function fields(): array {
		$out = array();
		foreach ( self::schema() as $tab ) {
			$out += $tab['fields'];
		}
		return $out;
	}

	/**
	 * Options d'un champ (résout les listes dynamiques).
	 *
	 * @param array $field Définition.
	 */
	public static function options( array $field ): array {
		if ( 'attachment_taxonomies' === ( $field['options'] ?? null ) ) {
			return PostTypes::attachment_taxonomies();
		}
		return is_array( $field['options'] ?? null ) ? $field['options'] : array();
	}

	/**
	 * Valeurs par défaut.
	 */
	public static function defaults(): array {
		return wp_list_pluck( self::fields(), 'default' );
	}

	/**
	 * Réglages d'une galerie, complétés par les valeurs par défaut.
	 *
	 * @param int $post_id Galerie.
	 */
	public static function get( int $post_id ): array {
		$saved = $post_id ? get_post_meta( $post_id, self::META, true ) : array();
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Nettoie et valide un tableau brut (déjà « unslashé »).
	 *
	 * @param mixed $raw Données soumises.
	 */
	public static function sanitize( $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( self::fields() as $key => $field ) {
			$out[ $key ] = self::sanitize_value( $field, $raw[ $key ] ?? null );
		}
		return $out;
	}

	/**
	 * Nettoie une valeur selon son type.
	 *
	 * @param array $field Définition.
	 * @param mixed $value Valeur brute.
	 * @return mixed
	 */
	public static function sanitize_value( array $field, $value ) {
		switch ( $field['type'] ) {
			case 'checkbox':
				return ! empty( $value );

			case 'color':
				$color = is_string( $value ) ? sanitize_hex_color( trim( $value ) ) : '';
				return $color ? $color : '';

			case 'number':
				if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
					return $field['default'];
				}
				$n = (int) $value;
				if ( isset( $field['min'] ) ) {
					$n = max( (int) $field['min'], $n );
				}
				if ( isset( $field['max'] ) ) {
					$n = min( (int) $field['max'], $n );
				}
				return $n;

			case 'radio':
			case 'select':
				$value   = is_scalar( $value ) ? (string) $value : '';
				$allowed = array_map( 'strval', array_keys( self::options( $field ) ) );
				return in_array( $value, $allowed, true ) ? $value : $field['default'];

			case 'text':
			default:
				$value = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
				return mb_substr( $value, 0, 200 );
		}
	}

	/**
	 * Nettoie le CSS personnalisé : aucune balise, aucun « < » (impossible de fermer la balise <style>).
	 *
	 * @param mixed $css CSS brut.
	 */
	public static function sanitize_css( $css ): string {
		if ( ! is_string( $css ) ) {
			return '';
		}
		$css = wp_strip_all_tags( $css );
		$css = str_replace( array( '<', "\0" ), '', $css );
		return trim( mb_substr( $css, 0, self::CSS_MAX ) );
	}

	/**
	 * Couleur de texte lisible sur un fond donné : foncé sur fond clair, blanc sur fond foncé.
	 *
	 * @param string $hex Couleur de fond (#rgb ou #rrggbb, déjà validée).
	 */
	public static function text_on( string $hex ): string {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}
		$lum = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			$lum += $weight * $c;
		}
		// Seuil où le contraste avec le noir dépasse celui avec le blanc.
		return $lum > 0.179 ? '#1d2327' : '#ffffff';
	}

	/**
	 * Minuscules, même si l'extension PHP mbstring est absente du serveur.
	 *
	 * @param string $str Texte.
	 */
	public static function lower( string $str ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $str, 'UTF-8' ) : strtolower( $str );
	}

	/**
	 * Nettoie une liste de classes CSS.
	 *
	 * @param string $classes Classes séparées par des espaces.
	 */
	public static function sanitize_classes( string $classes ): array {
		$out = array();
		foreach ( preg_split( '/\s+/', $classes ) as $class ) {
			$class = sanitize_html_class( $class );
			if ( '' !== $class ) {
				$out[] = $class;
			}
		}
		return array_unique( $out );
	}
}
