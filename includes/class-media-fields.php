<?php
/**
 * Champ « lien personnalisé » dans la fiche des médias.
 *
 * Les mots-clés photo, eux, apparaissent automatiquement dans la fenêtre
 * des médias (champ géré par WordPress pour les taxonomies de pièces jointes).
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Champs médias.
 */
class MediaFields {

	const META_URL = '_mg_url';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'edit' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( __CLASS__, 'save' ), 10, 2 );
	}

	/**
	 * Ajoute le champ.
	 *
	 * @param array    $fields Champs.
	 * @param \WP_Post $post   Média.
	 */
	public static function edit( $fields, $post ) {
		if ( ! $post instanceof \WP_Post || ! wp_attachment_is_image( $post ) ) {
			return $fields;
		}
		$fields['mg_url'] = array(
			'label' => __( 'Lien personnalisé (MesGalleries)', 'mesgalleries' ),
			'input' => 'text',
			'value' => (string) get_post_meta( $post->ID, self::META_URL, true ), // Échappé par WordPress à l'affichage.
			'helps' => __( 'Utilisé quand une galerie est réglée sur « URL personnalisée ».', 'mesgalleries' ),
		);
		return $fields;
	}

	/**
	 * Enregistre le champ (WordPress a déjà vérifié le droit edit_post).
	 *
	 * @param array $post       Données du média.
	 * @param array $attachment Champs soumis.
	 */
	public static function save( $post, $attachment ) {
		if ( ! isset( $post['ID'], $attachment['mg_url'] ) || ! current_user_can( 'edit_post', (int) $post['ID'] ) ) {
			return $post;
		}
		$url = esc_url_raw( trim( (string) $attachment['mg_url'] ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			delete_post_meta( (int) $post['ID'], self::META_URL );
		} else {
			update_post_meta( (int) $post['ID'], self::META_URL, $url );
		}
		return $post;
	}
}
