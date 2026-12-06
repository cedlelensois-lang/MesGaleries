<?php
/**
 * « Utilisée dans » : pages, articles et widgets où chaque galerie est insérée
 * (code court [mesgallery id="…"] / [mesgalleries id="…"] ou bloc MesGalleries).
 *
 * Le résultat est mis en cache et recalculé dès qu'un contenu est enregistré ou supprimé.
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Utilisation des galeries.
 */
class Usage {

	const CACHE = 'mesgalleries_usage';

	/**
	 * Hooks (administration).
	 */
	public function __construct() {
		add_filter( 'manage_' . PostTypes::GALLERY . '_posts_columns', array( $this, 'columns' ), 20 );
		add_action( 'manage_' . PostTypes::GALLERY . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
		add_action( 'add_meta_boxes_' . PostTypes::GALLERY, array( $this, 'meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'flush' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush' ) );
		add_action( 'trashed_post', array( __CLASS__, 'flush' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'flush' ) );
		add_action( 'update_option_widget_block', array( __CLASS__, 'flush' ) );
	}

	/**
	 * Vide le cache.
	 */
	public static function flush() {
		delete_transient( self::CACHE );
	}

	/**
	 * Toutes les utilisations : id de galerie => liste de contenus.
	 *
	 * @return array<int,array<int,array{type:string,id:int,title:string,status:string,edit:string,view:string}>>
	 */
	public static function map(): array {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$map      = array();
		$excluded = array( 'revision', 'attachment', 'nav_menu_item', PostTypes::GALLERY, 'customize_changeset', 'oembed_cache', 'user_request' );
		$ph       = implode( ',', array_fill( 0, count( $excluded ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- requête préparée, nombre de marqueurs calculé.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_type, post_status, post_content FROM {$wpdb->posts}
				WHERE post_status IN ('publish','future','draft','pending','private')
				AND post_type NOT IN ({$ph})
				AND ( post_content LIKE %s OR post_content LIKE %s )",
				array_merge( $excluded, array( '%[mesgallery%', '%wp:mesgalleries/gallery%' ) )
			)
		);
		// phpcs:enable
		foreach ( (array) $rows as $row ) {
			$ids = self::ids_in( (string) $row->post_content );
			if ( ! $ids ) {
				continue;
			}
			$type  = get_post_type_object( $row->post_type );
			$entry = array(
				'type'   => $type ? $type->labels->singular_name : $row->post_type,
				'id'     => (int) $row->ID,
				'title'  => '' !== $row->post_title ? $row->post_title : '#' . $row->ID,
				'status' => $row->post_status,
				'edit'   => (string) get_edit_post_link( (int) $row->ID, 'raw' ),
				'view'   => 'publish' === $row->post_status ? (string) get_permalink( (int) $row->ID ) : '',
			);
			foreach ( $ids as $gid ) {
				$map[ $gid ][ (int) $row->ID ] = $entry;
			}
		}

		// Widgets en blocs.
		$widgets = get_option( 'widget_block' );
		if ( is_array( $widgets ) ) {
			foreach ( $widgets as $num => $widget ) {
				if ( ! is_array( $widget ) || empty( $widget['content'] ) ) {
					continue;
				}
				foreach ( self::ids_in( (string) $widget['content'] ) as $gid ) {
					$map[ $gid ][ 'w' . $num ] = array(
						'type'   => __( 'Widget', 'mesgalleries' ),
						'id'     => 0,
						'title'  => __( 'Zone de widgets', 'mesgalleries' ),
						'status' => 'publish',
						'edit'   => admin_url( 'widgets.php' ),
						'view'   => '',
					);
				}
			}
		}

		foreach ( $map as $gid => $list ) {
			$map[ $gid ] = array_values( $list );
		}
		set_transient( self::CACHE, $map, DAY_IN_SECONDS );
		return $map;
	}

	/**
	 * Identifiants de galeries présents dans un contenu.
	 *
	 * @param string $content Contenu.
	 * @return int[]
	 */
	public static function ids_in( string $content ): array {
		$ids = array();
		// Codes courts (y compris dans un bloc « Code court » ou un bloc classique).
		if ( preg_match_all( '/\[mesgaller(?:y|ies)\b([^\]]*)\]/i', $content, $m ) ) {
			foreach ( $m[1] as $atts ) {
				$parsed = shortcode_parse_atts( $atts );
				if ( is_array( $parsed ) && ! empty( $parsed['id'] ) ) {
					$ids[] = absint( $parsed['id'] );
				}
			}
		}
		// Blocs MesGalleries : <!-- wp:mesgalleries/gallery {"id":12,…} /-->.
		if ( preg_match_all( '#<!--\s+wp:mesgalleries/gallery\s+(\{.*?\})\s+/?-->#s', $content, $m ) ) {
			foreach ( $m[1] as $json ) {
				$attrs = json_decode( $json, true );
				if ( is_array( $attrs ) && ! empty( $attrs['id'] ) ) {
					$ids[] = absint( $attrs['id'] );
				}
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Liste HTML des contenus.
	 *
	 * @param array $list    Contenus.
	 * @param bool  $compact Affichage court (colonne de la liste).
	 */
	private static function list_html( array $list, bool $compact ): string {
		$statuses = array(
			'draft'   => __( 'brouillon', 'mesgalleries' ),
			'pending' => __( 'en attente', 'mesgalleries' ),
			'private' => __( 'privé', 'mesgalleries' ),
			'future'  => __( 'planifié', 'mesgalleries' ),
		);
		$html = '<ul class="mg-usage">';
		foreach ( $list as $i => $item ) {
			if ( $compact && $i >= 4 ) {
				/* translators: %d: nombre de contenus supplémentaires */
				$html .= '<li class="mg-usage-more">' . esc_html( sprintf( __( '+ %d autre(s)', 'mesgalleries' ), count( $list ) - 4 ) ) . '</li>';
				break;
			}
			$html .= '<li>';
			$html .= '' !== $item['edit'] ? '<a href="' . esc_url( $item['edit'] ) . '">' . esc_html( $item['title'] ) . '</a>' : esc_html( $item['title'] );
			$extra = array();
			if ( ! $compact ) {
				$extra[] = $item['type'];
			}
			if ( isset( $statuses[ $item['status'] ] ) ) {
				$extra[] = $statuses[ $item['status'] ];
			}
			if ( $extra ) {
				$html .= ' <span class="mg-usage-meta">(' . esc_html( implode( ', ', $extra ) ) . ')</span>';
			}
			if ( '' !== $item['view'] ) {
				$html .= ' <a class="mg-usage-view" href="' . esc_url( $item['view'] ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( sprintf( /* translators: %s: titre */ __( 'Voir « %s »', 'mesgalleries' ), $item['title'] ) ) . '"><span class="dashicons dashicons-external" aria-hidden="true"></span></a>';
			}
			$html .= '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Colonne « Utilisée dans ».
	 *
	 * @param array $cols Colonnes.
	 */
	public function columns( $cols ) {
		$out = array();
		foreach ( $cols as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'mg_shortcode' === $key ) {
				$out['mg_usage'] = __( 'Utilisée dans', 'mesgalleries' );
			}
		}
		if ( ! isset( $out['mg_usage'] ) ) {
			$out['mg_usage'] = __( 'Utilisée dans', 'mesgalleries' );
		}
		return $out;
	}

	/**
	 * Contenu de la colonne.
	 *
	 * @param string $col     Colonne.
	 * @param int    $post_id Galerie.
	 */
	public function column( $col, $post_id ) {
		if ( 'mg_usage' !== $col ) {
			return;
		}
		$map = self::map();
		if ( empty( $map[ (int) $post_id ] ) ) {
			echo '<span class="mg-usage-none" aria-label="' . esc_attr__( 'Utilisée nulle part', 'mesgalleries' ) . '">—</span>';
			return;
		}
		echo self::list_html( $map[ (int) $post_id ], true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- échappé dans list_html().
	}

	/**
	 * Boîte latérale sur l'écran de la galerie.
	 */
	public function meta_box() {
		add_meta_box( 'mg-usage', __( 'Utilisée dans', 'mesgalleries' ), array( $this, 'box' ), null, 'side', 'default' );
	}

	/**
	 * Contenu de la boîte.
	 *
	 * @param \WP_Post $post Galerie.
	 */
	public function box( $post ) {
		$map = self::map();
		if ( empty( $map[ (int) $post->ID ] ) ) {
			echo '<p>' . esc_html__( 'Cette galerie n’est insérée dans aucune page, aucun article ni aucun widget pour l’instant.', 'mesgalleries' ) . '</p>';
			return;
		}
		echo self::list_html( $map[ (int) $post->ID ], false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- échappé dans list_html().
	}
}
