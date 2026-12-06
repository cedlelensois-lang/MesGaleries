<?php
/**
 * Résolution de la liste des images d'une galerie.
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Requêtes.
 */
class Query {

	/**
	 * IDs des images à afficher, triés.
	 *
	 * @param int        $gallery_id Galerie (0 pour un aperçu).
	 * @param array      $settings   Réglages.
	 * @param array|null $source     Source (sinon lue en base).
	 * @param array|null $items      Sélection manuelle (sinon lue en base).
	 * @return int[]
	 */
	public static function attachment_ids( int $gallery_id, array $settings, ?array $source = null, ?array $items = null ): array {
		$source = $source ?? Source::get( $gallery_id );
		$sort   = $settings['sort'] ?? 'default';

		$args = array(
			'post_type'              => 'attachment',
			'post_status'            => 'inherit',
			'post_mime_type'         => 'image',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
		);

		if ( 'tags' === $source['mode'] ) {
			if ( empty( $source['terms'] ) ) {
				return array();
			}
			$tax_query = array( 'relation' => 'AND' );
			if ( 'all' === $source['relation'] ) {
				foreach ( $source['terms'] as $term_id ) {
					$tax_query[] = array(
						'taxonomy'         => $source['taxonomy'],
						'field'            => 'term_id',
						'terms'            => array( (int) $term_id ),
						'include_children' => (bool) $source['children'],
					);
				}
			} else {
				$tax_query[] = array(
					'taxonomy'         => $source['taxonomy'],
					'field'            => 'term_id',
					'terms'            => array_map( 'intval', $source['terms'] ),
					'operator'         => 'IN',
					'include_children' => (bool) $source['children'],
				);
			}
			if ( ! empty( $source['exclude'] ) ) {
				$tax_query[] = array(
					'taxonomy'         => $source['taxonomy'],
					'field'            => 'term_id',
					'terms'            => array_map( 'intval', $source['exclude'] ),
					'operator'         => 'NOT IN',
					'include_children' => (bool) $source['children'],
				);
			}
			$limit                  = (int) $source['limit'] > 0 ? (int) $source['limit'] : (int) apply_filters( 'mesgalleries_default_tag_limit', 500 );
			$args['tax_query']      = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$args['posts_per_page'] = max( 1, min( Source::MAX_LIMIT, $limit ) );
			$args                  += self::order_args( $sort, array( 'orderby' => 'date', 'order' => 'DESC' ) );
		} else {
			$items = $items ?? Source::items( $gallery_id );
			if ( ! $items ) {
				return array();
			}
			$args['post__in']       = $items;
			$args['posts_per_page'] = count( $items );
			$args                  += self::order_args( $sort, array( 'orderby' => 'post__in' ) );
		}

		$ids = array_map( 'intval', get_posts( $args ) );

		if ( 'filename_asc' === $sort || 'filename_desc' === $sort ) {
			$names = array();
			foreach ( $ids as $id ) {
				$names[ $id ] = wp_basename( (string) get_post_meta( $id, '_wp_attached_file', true ) );
			}
			natcasesort( $names );
			$ids = array_keys( $names );
			if ( 'filename_desc' === $sort ) {
				$ids = array_reverse( $ids );
			}
		} elseif ( 'random' === $sort ) {
			shuffle( $ids );
		}

		/**
		 * Filtre la liste finale des images d'une galerie.
		 *
		 * @param int[] $ids        IDs des images.
		 * @param int   $gallery_id Galerie.
		 * @param array $settings   Réglages.
		 * @param array $source     Source.
		 */
		return (array) apply_filters( 'mesgalleries_attachment_ids', $ids, $gallery_id, $settings, $source );
	}

	/**
	 * Arguments de tri WP_Query.
	 *
	 * @param string $sort     Clé de tri.
	 * @param array  $fallback Tri par défaut.
	 */
	private static function order_args( string $sort, array $fallback ): array {
		switch ( $sort ) {
			case 'date_desc':
				return array( 'orderby' => 'date', 'order' => 'DESC' );
			case 'date_asc':
				return array( 'orderby' => 'date', 'order' => 'ASC' );
			case 'modified_desc':
				return array( 'orderby' => 'modified', 'order' => 'DESC' );
			case 'modified_asc':
				return array( 'orderby' => 'modified', 'order' => 'ASC' );
			case 'title_asc':
				return array( 'orderby' => 'title', 'order' => 'ASC' );
			case 'title_desc':
				return array( 'orderby' => 'title', 'order' => 'DESC' );
			case 'random':
				return array( 'orderby' => 'rand' );
			default:
				return $fallback;
		}
	}
}
