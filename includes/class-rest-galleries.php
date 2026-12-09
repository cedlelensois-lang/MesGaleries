<?php
/**
 * API REST des galeries : lecture réservée aux personnes qui rédigent.
 *
 * Le bloc de l'éditeur a besoin de la liste des galeries. Le contrôleur standard de WordPress
 * laisse lire à tout visiteur les galeries publiées (titre, date, identifiant), même celles
 * qui ne sont insérées dans aucune page. Ici, seules les personnes qui peuvent écrire
 * des articles y ont accès. L'affichage des galeries dans les pages n'est pas concerné.
 *
 * @package MesGaleries
 */

namespace MesGaleries;

defined( 'ABSPATH' ) || exit;

/**
 * Contrôleur REST des galeries.
 */
class RestGalleries extends \WP_REST_Posts_Controller {

	/**
	 * Accès autorisé ?
	 *
	 * @return true|\WP_Error
	 */
	private function allowed() {
		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}
		return new \WP_Error(
			'rest_forbidden',
			__( 'Vous n’avez pas les droits suffisants pour lister les galeries.', 'mesgaleries' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Liste des galeries.
	 *
	 * @param \WP_REST_Request $request Requête.
	 * @return true|\WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		$ok = $this->allowed();
		return true === $ok ? parent::get_items_permissions_check( $request ) : $ok;
	}

	/**
	 * Une galerie.
	 *
	 * @param \WP_REST_Request $request Requête.
	 * @return true|\WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		$ok = $this->allowed();
		return true === $ok ? parent::get_item_permissions_check( $request ) : $ok;
	}
}
