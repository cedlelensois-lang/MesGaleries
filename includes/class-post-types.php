<?php
/**
 * Type de contenu « galerie » et taxonomie « mots-clés photo ».
 *
 * @package MesGaleries
 */

namespace MesGaleries;

defined( 'ABSPATH' ) || exit;

/**
 * Enregistrement des types.
 */
class PostTypes {

	const GALLERY = 'mg_gallery';
	const TAG     = 'mg_media_tag';
	const FOLDER  = 'mg_media_folder';

	/**
	 * Enregistre le CPT et la taxonomie.
	 */
	public static function register() {
		register_post_type(
			self::GALLERY,
			array(
				'labels'              => array(
					'name'               => __( 'Galeries', 'mesgaleries' ),
					'singular_name'      => __( 'Galerie', 'mesgaleries' ),
					'menu_name'          => __( 'MesGaleries', 'mesgaleries' ),
					'all_items'          => __( 'Galeries', 'mesgaleries' ),
					'add_new'            => __( 'Ajouter', 'mesgaleries' ),
					'add_new_item'       => __( 'Ajouter une nouvelle galerie', 'mesgaleries' ),
					'edit_item'          => __( 'Modifier la galerie', 'mesgaleries' ),
					'new_item'           => __( 'Nouvelle galerie', 'mesgaleries' ),
					'search_items'       => __( 'Rechercher des galeries', 'mesgaleries' ),
					'not_found'          => __( 'Aucune galerie trouvée.', 'mesgaleries' ),
					'not_found_in_trash' => __( 'Aucune galerie dans la corbeille.', 'mesgaleries' ),
					'item_updated'       => __( 'Galerie mise à jour.', 'mesgaleries' ),
					'item_published'     => __( 'Galerie publiée.', 'mesgaleries' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => true,
				'show_in_rest'        => true, // Pour la liste du bloc ; lecture réservée aux rédacteurs (voir RestGalleries).
				'rest_base'           => 'mesgaleries',
				'rest_controller_class' => class_exists( __NAMESPACE__ . '\\RestGalleries' ) ? __NAMESPACE__ . '\\RestGalleries' : 'WP_REST_Posts_Controller',
				'menu_position'       => 11,
				'menu_icon'           => 'dashicons-format-gallery',
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'hierarchical'        => false,
				'supports'            => array( 'title', 'thumbnail' ),
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'delete_with_user'    => false,
			)
		);

		register_taxonomy(
			self::TAG,
			'attachment',
			array(
				'labels'                => array(
					'name'                       => __( 'Mots-clés photo', 'mesgaleries' ),
					'singular_name'              => __( 'Mot-clé photo', 'mesgaleries' ),
					'menu_name'                  => __( 'Mots-clés photo', 'mesgaleries' ),
					'search_items'               => __( 'Rechercher des mots-clés', 'mesgaleries' ),
					'all_items'                  => __( 'Tous les mots-clés', 'mesgaleries' ),
					'edit_item'                  => __( 'Modifier le mot-clé', 'mesgaleries' ),
					'update_item'                => __( 'Mettre à jour le mot-clé', 'mesgaleries' ),
					'add_new_item'               => __( 'Ajouter un mot-clé', 'mesgaleries' ),
					'new_item_name'              => __( 'Nom du nouveau mot-clé', 'mesgaleries' ),
					'separate_items_with_commas' => __( 'Séparez les mots-clés par des virgules', 'mesgaleries' ),
					'add_or_remove_items'        => __( 'Ajouter ou retirer des mots-clés', 'mesgaleries' ),
					'choose_from_most_used'      => __( 'Choisir parmi les plus utilisés', 'mesgaleries' ),
					'not_found'                  => __( 'Aucun mot-clé trouvé.', 'mesgaleries' ),
				),
				// « public » est requis pour que WordPress affiche le champ dans la fenêtre des médias ;
				// aucune page publique n'est créée (pas de réécriture ni de query var).
				'public'                => true,
				'publicly_queryable'    => false,
				'show_ui'               => true,
				'show_in_menu'          => true,
				'show_in_nav_menus'     => false,
				'show_tagcloud'         => false,
				'show_in_quick_edit'    => true,
				'show_admin_column'     => true,
				'show_in_rest'          => true,
				'hierarchical'          => false,
				'rewrite'               => false,
				'query_var'             => false,
				'update_count_callback' => '_update_generic_term_count',
			)
		);

		register_taxonomy(
			self::FOLDER,
			'attachment',
			array(
				'labels'                => array(
					'name'          => __( 'Dossiers de la photothèque', 'mesgaleries' ),
					'singular_name' => __( 'Dossier', 'mesgaleries' ),
					'menu_name'     => __( 'Dossiers photo', 'mesgaleries' ),
					'all_items'     => __( 'Tous les dossiers', 'mesgaleries' ),
					'edit_item'     => __( 'Modifier le dossier', 'mesgaleries' ),
					'add_new_item'  => __( 'Ajouter un dossier', 'mesgaleries' ),
					'parent_item'   => __( 'Dossier parent', 'mesgaleries' ),
					'not_found'     => __( 'Aucun dossier.', 'mesgaleries' ),
				),
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => false, // Géré dans l'écran Photothèque.
				'show_in_nav_menus'     => false,
				'show_tagcloud'         => false,
				'show_in_quick_edit'    => false,
				'show_admin_column'     => true,
				'show_in_rest'          => false,
				'hierarchical'          => true,
				'rewrite'               => false,
				'query_var'             => false,
				'update_count_callback' => '_update_generic_term_count',
				'capabilities'          => array(
					'manage_terms' => 'upload_files',
					'edit_terms'   => 'upload_files',
					'delete_terms' => 'edit_others_posts',
					'assign_terms' => 'upload_files',
				),
			)
		);
	}

	/**
	 * Taxonomies utilisables sur les médias (la nôtre + celles d'autres extensions).
	 *
	 * @return array<string,string> nom => libellé
	 */
	public static function attachment_taxonomies(): array {
		$out = array();
		foreach ( get_object_taxonomies( 'attachment', 'objects' ) as $tax ) {
			if ( $tax->show_ui ) {
				$out[ $tax->name ] = $tax->labels->name;
			}
		}
		return $out;
	}
}
