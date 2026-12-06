<?php
/**
 * Source des images d'une galerie : sélection manuelle ou mots-clés.
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Source.
 */
class Source {

	const META       = '_mg_source';
	const META_ITEMS = '_mg_items';
	const MAX_LIMIT  = 1000;

	/**
	 * Valeurs par défaut.
	 */
	public static function defaults(): array {
		return array(
			'mode'     => 'manual',
			'taxonomy' => PostTypes::TAG,
			'terms'    => array(),
			'exclude'  => array(),
			'relation' => 'any',
			'children' => true,
			'limit'    => 0,
		);
	}

	/**
	 * Source enregistrée d'une galerie.
	 *
	 * @param int $post_id Galerie.
	 */
	public static function get( int $post_id ): array {
		$saved = $post_id ? get_post_meta( $post_id, self::META, true ) : array();
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Images choisies manuellement (IDs, dans l'ordre).
	 *
	 * @param int $post_id Galerie.
	 */
	public static function items( int $post_id ): array {
		$items = $post_id ? get_post_meta( $post_id, self::META_ITEMS, true ) : array();
		return is_array( $items ) ? array_values( array_filter( array_map( 'absint', $items ) ) ) : array();
	}

	/**
	 * Valide une liste d'IDs : uniquement des pièces jointes de type image.
	 *
	 * @param mixed $raw Liste brute.
	 */
	public static function sanitize_items( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) );
		$ids = array_slice( $ids, 0, 2000 );
		return array_values(
			array_filter(
				$ids,
				static function ( $id ) {
					return 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id );
				}
			)
		);
	}

	/**
	 * Nettoie la configuration de source.
	 *
	 * @param mixed $raw Données soumises (déjà « unslashées »).
	 */
	public static function sanitize( $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();
		$d   = self::defaults();
		$out = $d;

		$out['mode'] = ( isset( $raw['mode'] ) && 'tags' === $raw['mode'] ) ? 'tags' : 'manual';

		$tax = isset( $raw['taxonomy'] ) && is_string( $raw['taxonomy'] ) ? sanitize_key( $raw['taxonomy'] ) : '';
		if ( array_key_exists( $tax, PostTypes::attachment_taxonomies() ) ) {
			$out['taxonomy'] = $tax;
		}

		$out['terms']    = self::sanitize_terms( $raw['terms'] ?? array(), $out['taxonomy'] );
		$out['exclude']  = array_values( array_diff( self::sanitize_terms( $raw['exclude'] ?? array(), $out['taxonomy'] ), $out['terms'] ) );
		$out['relation'] = ( isset( $raw['relation'] ) && 'all' === $raw['relation'] ) ? 'all' : 'any';
		$out['children'] = ! empty( $raw['children'] );
		$out['limit']    = isset( $raw['limit'] ) && is_numeric( $raw['limit'] ) ? min( self::MAX_LIMIT, absint( $raw['limit'] ) ) : 0;

		return $out;
	}

	/**
	 * Ne garde que les termes existants de la taxonomie.
	 *
	 * @param mixed  $raw      IDs bruts.
	 * @param string $taxonomy Taxonomie.
	 */
	private static function sanitize_terms( $raw, string $taxonomy ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$valid = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'include'    => array_slice( $ids, 0, 200 ),
				'fields'     => 'ids',
				'hide_empty' => false,
			)
		);
		return is_wp_error( $valid ) ? array() : array_map( 'intval', $valid );
	}
}
