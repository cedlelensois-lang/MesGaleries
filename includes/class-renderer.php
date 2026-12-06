<?php
/**
 * Affichage public d'une galerie (code court et bloc).
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Rendu HTML.
 */
class Renderer {

	/**
	 * Mises en page à image principale (pilotées par JavaScript).
	 */
	const STAGE_LAYOUTS = array( 'slideshow', 'browser', 'filmstrip' );

	/**
	 * Nombre d'affichages par galerie dans la page (pour des id HTML uniques).
	 *
	 * @var array<int,int>
	 */
	private static $instances = array();

	/**
	 * Code court [mesgallery id="123"].
	 *
	 * @param array|string $atts Attributs.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'      => 0,
				'layout'  => '',
				'columns' => '',
				'per_page' => '',
			),
			$atts,
			'mesgallery'
		);
		return self::render( absint( $atts['id'] ), self::overrides( $atts['layout'], $atts['columns'], $atts['per_page'] ) );
	}

	/**
	 * Réglages imposés à l'insertion (code court ou bloc), validés par le schéma.
	 *
	 * Exemple : [mesgallery id="12" layout="slideshow"] ou [mesgallery id="12" layout="grid" columns="4" per_page="12"].
	 *
	 * @param mixed $layout   Mise en page.
	 * @param mixed $columns  Colonnes (auto, 1-6).
	 * @param mixed $per_page Images par page (active la pagination numérotée).
	 */
	public static function overrides( $layout, $columns, $per_page ): array {
		$fields = Settings::fields();
		$out    = array();
		$layout = is_scalar( $layout ) ? (string) $layout : '';
		if ( '' !== $layout && array_key_exists( $layout, Settings::layouts() ) ) {
			$out['layout'] = $layout;
		}
		$columns = is_scalar( $columns ) ? (string) $columns : '';
		if ( '' !== $columns && array_key_exists( $columns, Settings::options( $fields['columns'] ) ) ) {
			$out['columns'] = $columns;
		}
		if ( is_numeric( $per_page ) && (int) $per_page > 0 ) {
			$out['page_size'] = Settings::sanitize_value( $fields['page_size'], $per_page );
			$out['paging']    = 'numbers';
		}
		return $out;
	}

	/**
	 * Rendu du bloc.
	 *
	 * @param array $attributes Attributs du bloc.
	 */
	public static function render_block( $attributes ): string {
		$html = self::render(
			absint( $attributes['id'] ?? 0 ),
			self::overrides( $attributes['layout'] ?? '', $attributes['columns'] ?? '', $attributes['perPage'] ?? '' )
		);
		if ( '' === $html ) {
			return '';
		}
		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}

	/**
	 * HTML d'une galerie.
	 *
	 * @param int   $id        Galerie.
	 * @param array $overrides Réglages imposés à l'insertion (déjà validés).
	 */
	public static function render( int $id, array $overrides = array() ): string {
		if ( ! $id ) {
			return '';
		}
		$post = get_post( $id );
		if ( ! $post || PostTypes::GALLERY !== $post->post_type ) {
			return '';
		}
		$can_edit = current_user_can( 'edit_post', $id );
		$notice   = '';
		if ( 'trash' === $post->post_status ) {
			// Galerie à la corbeille : jamais affichée ; simple message pour qui peut la restaurer.
			if ( ! $can_edit ) {
				return '';
			}
			return '<p class="mesgallery-notice">' . esc_html(
				sprintf(
					/* translators: %s: titre de la galerie */
					__( 'MesGalleries : la galerie « %s » est dans la corbeille. Elle n’est pas affichée (ce message n’est visible que par les administrateurs).', 'mesgalleries' ),
					get_the_title( $post )
				)
			) . '</p>';
		}
		if ( 'publish' !== $post->post_status ) {
			if ( ! $can_edit ) {
				return '';
			}
			$notice = '<p class="mesgallery-notice">' . esc_html(
				sprintf(
					/* translators: %s: titre de la galerie */
					__( 'MesGalleries : la galerie « %s » n’est pas publiée. Vous la voyez parce que vous pouvez la modifier ; les visiteurs ne la voient pas.', 'mesgalleries' ),
					get_the_title( $post )
				)
			) . '</p>';
		}
		if ( post_password_required( $post ) ) {
			return get_the_password_form( $post );
		}

		$s   = array_merge( Settings::get( $id ), $overrides );
		Thumbnails::$missing = false;
		$ids = Query::attachment_ids( $id, $s );
		if ( ! $ids ) {
			return $can_edit ? '<p class="mesgallery-empty">' . esc_html__( 'MesGalleries : cette galerie ne contient aucune image pour le moment.', 'mesgalleries' ) . '</p>' : '';
		}

		$layout = $s['layout'];
		// La vignette unique n'a ni pagination ni filtres ; le carrousel n'a pas de pagination.
		if ( 'single' === $layout ) {
			$s['paging']         = 'none';
			$s['filter_enabled'] = false;
		} elseif ( in_array( $layout, self::STAGE_LAYOUTS, true ) || 'carousel' === $layout ) {
			$s['paging'] = 'none';
		}
		// Nuage de mots-clés : les filtres en nuage sont la mise en page elle-même ; photos en grille.
		$cloud_hide = false;
		if ( 'tagcloud' === $layout ) {
			$s['filter_enabled'] = true;
			$s['filter_style']   = 'cloud';
			$cloud_hide          = ! $s['cloud_show_all'];
		}
		if ( 'blog' === $layout && 'none' !== $s['caption_position'] ) {
			$s['caption_position'] = 'below';
		}

		list( $tw, $th, $crop ) = self::thumb_spec( $s );
		$filter_tax             = ( $s['filter_enabled'] && taxonomy_exists( $s['filter_taxonomy'] ) ) ? $s['filter_taxonomy'] : '';
		$terms_used             = array();

		if ( $filter_tax ) {
			update_object_term_cache( $ids, 'attachment' );
		}
		update_postmeta_cache( $ids );
		_prime_post_caches( $ids, false, false );

		if ( $s['search_enabled'] ) {
			update_object_term_cache( $ids, 'attachment' );
		}
		$items_html = '';
		$index      = 0;
		$first      = null;
		foreach ( $ids as $aid ) {
			$item = self::item_data( $aid, $s, $tw, $th, $crop, $filter_tax, $terms_used );
			if ( $item ) {
				$first = $first ?? $item;
				$items_html .= self::item_html( $item, $s, $index, count( $ids ) );
				++$index;
			}
		}
		if ( '' === $items_html ) {
			return '';
		}

		// Ressources.
		wp_enqueue_style( 'mesgalleries' );
		wp_enqueue_script( 'mesgalleries' );

		self::$instances[ $id ] = ( self::$instances[ $id ] ?? 0 ) + 1;
		if ( 1 === self::$instances[ $id ] ) {
			$css = Settings::sanitize_css( get_post_meta( $id, Settings::META_CSS, true ) );
			if ( '' !== $css ) {
				wp_add_inline_style( 'mesgalleries', $css );
			}
		}
		$dom_id = 'mesgallery-' . $id . ( self::$instances[ $id ] > 1 ? '-' . self::$instances[ $id ] : '' );

		$classes = array_merge(
			array(
				'mesgallery',
				'mesgallery-' . $id,
				'mg-layout-' . $layout,
				'tagcloud' === $layout ? 'mg-layout-grid' : '',
				'mg-theme-' . $s['theme'],
				'mg-border-' . $s['border'],
				'mg-radius-' . $s['radius'],
				'mg-shadow-' . $s['shadow'],
				'mg-hover-' . $s['hover'],
				'mg-hover-icon-' . $s['hover_icon'],
				'mg-appear-' . $s['appear'],
				'mg-caption-' . $s['caption_position'],
				'mg-caption-align-' . $s['caption_align'],
				'mg-align-' . $s['alignment'],
				'mg-cols-' . $s['columns'],
				'mg-fit-' . $s['stage_fit'],
				'mg-stage-tr-' . $s['stage_transition'],
				'mg-tags-' . $s['tag_shape'],
				'mg-tags-radius-' . $s['tag_radius'],
				'mg-tags-case-' . $s['tag_case'],
				'mg-tags-size-' . $s['tag_size'],
				'' !== $s['tag_color'] ? 'mg-tags-colored' : '',
				'mg-ctrl-' . $s['ctrl_shape'],
				'mg-ctrl-radius-' . $s['ctrl_radius'],
				( '' !== $s['ctrl_color'] || '' !== $s['ctrl_active'] ) ? 'mg-ctrl-colored' : '',
			),
			$s['loader'] ? array( 'mg-loader' ) : array(),
			Settings::sanitize_classes( (string) $s['css_class'] )
		);

		$vars = array(
			'--mg-gap'     => (int) $s['gap'] . 'px',
			'--mg-thumb-w' => (int) $s['thumb_width'] . 'px',
			'--mg-row-h'   => (int) $s['row_height'] . 'px',
			'--mg-stage-h' => (int) $s['stage_height'] . 'px',
		);
		// Couleurs des mots-clés (déjà validées : #rrggbb uniquement).
		// Couleurs choisies + couleur de texte lisible calculée pour chaque fond.
		$tag_active  = '' !== $s['tag_active'] ? $s['tag_active'] : $s['tag_color'];
		$ctrl_active = '' !== $s['ctrl_active'] ? $s['ctrl_active'] : $s['ctrl_color'];
		if ( '' !== $s['tag_color'] ) {
			$vars['--mg-tag-color'] = $s['tag_color'];
			$vars['--mg-tag-on']    = Settings::text_on( $s['tag_color'] );
		}
		if ( '' !== $tag_active ) {
			$vars['--mg-tag-active']    = $tag_active;
			$vars['--mg-tag-active-on'] = Settings::text_on( $tag_active );
		}
		if ( '' !== $s['ctrl_color'] ) {
			$vars['--mg-ctrl-color'] = $s['ctrl_color'];
			$vars['--mg-ctrl-on']    = Settings::text_on( $s['ctrl_color'] );
		}
		if ( '' !== $ctrl_active ) {
			$vars['--mg-ctrl-active']    = $ctrl_active;
			$vars['--mg-ctrl-active-on'] = Settings::text_on( $ctrl_active );
		}
		if ( (int) $s['blog_width'] > 0 ) {
			$vars['--mg-blog-w'] = (int) $s['blog_width'] . 'px';
		}
		if ( $crop && (int) $s['thumb_height'] > 0 ) {
			$vars['--mg-thumb-ratio'] = (int) $s['thumb_width'] . ' / ' . (int) $s['thumb_height'];
		}
		$style = '';
		foreach ( $vars as $k => $v ) {
			$style .= $k . ':' . $v . ';';
		}

		$config = array(
			'layout'       => $layout,
			'paging'       => $s['paging'],
			'pageSize'     => (int) $s['page_size'],
			'appear'       => 'none' !== $s['appear'],
			'noRightClick' => (bool) $s['no_rightclick'],
			'cloudHide'    => $cloud_hide,
			'link'         => $s['link'],
			'stage'        => array(
				'autoplay'   => 'slideshow' === $layout || 'filmstrip' === $layout ? (bool) $s['stage_autoplay'] : false,
				'delay'      => (int) $s['stage_delay'] * 1000,
				'transition' => $s['stage_transition'],
			),
			'lightbox'     => array(
				'theme'      => $s['lb_theme'],
				'transition' => $s['lb_transition'],
				'autoplay'   => (bool) $s['lb_autoplay'],
				'delay'      => (int) $s['lb_delay'] * 1000,
				'loop'       => (bool) $s['lb_loop'],
				'fit'        => (bool) $s['lb_fit'],
				'captions'   => (bool) $s['lb_captions'],
				'counter'    => (bool) $s['lb_counter'],
				'thumbs'     => (bool) $s['lb_thumbs'],
				'fullscreen' => (bool) $s['lb_fullscreen'],
				'download'   => (bool) $s['lb_download'],
			),
		);

		$html  = sprintf(
			'<div id="%1$s" class="%2$s" style="%3$s" data-mg="%4$s">',
			esc_attr( $dom_id ),
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( $style ),
			esc_attr( wp_json_encode( $config ) )
		);
		$html .= self::filters_html( $terms_used, $s );
		if ( $s['slideshow_link'] && 'lightbox' === $s['link'] && $index > 1 ) {
			$html .= '<p class="mg-toolbar"><button type="button" class="mg-slideshow-link" hidden><span aria-hidden="true">&#9654;</span> ' . esc_html__( 'Diaporama', 'mesgalleries' ) . '</button></p>';
		}
		if ( $s['search_enabled'] ) {
			$html .= '<div class="mg-search"><input type="search" class="mg-search-input" placeholder="' . esc_attr__( 'Rechercher dans la galerie…', 'mesgalleries' ) . '" aria-label="' . esc_attr__( 'Rechercher dans la galerie', 'mesgalleries' ) . '"><span class="mg-search-status" aria-live="polite"></span></div>';
		}
		if ( in_array( $layout, self::STAGE_LAYOUTS, true ) && $first ) {
			$html .= self::stage_html( $first, $s, $index );
		}

		if ( 'carousel' === $layout ) {
			$html .= '<div class="mg-carousel">';
			$html .= '<button type="button" class="mg-carousel-btn mg-carousel-prev" aria-label="' . esc_attr__( 'Images précédentes', 'mesgalleries' ) . '"><span aria-hidden="true">&#8249;</span></button>';
			$html .= '<div class="mg-items" tabindex="0" role="list">' . $items_html . '</div>';
			$html .= '<button type="button" class="mg-carousel-btn mg-carousel-next" aria-label="' . esc_attr__( 'Images suivantes', 'mesgalleries' ) . '"><span aria-hidden="true">&#8250;</span></button>';
			$html .= '</div>';
		} else {
			$html .= '<div class="mg-items" role="list">' . $items_html . '</div>';
		}

		if ( 'none' !== $s['paging'] ) {
			$html .= '<nav class="mg-pagination" hidden></nav>';
		}
		$html .= '</div>';

		/**
		 * Filtre le HTML final d'une galerie.
		 *
		 * @param string $html HTML.
		 * @param int    $id   Galerie.
		 * @param array  $s    Réglages.
		 */
		// Miniatures manquantes : création en arrière-plan, jamais pendant la visite.
		if ( Thumbnails::$missing ) {
			Warmup::schedule( $id );
		}

		return (string) apply_filters( 'mesgalleries_gallery_html', $notice . $html, $id, $s );
	}

	/**
	 * Miniatures nécessaires à une galerie (1x et, si activé, 2x) : utilisé pour les préparer à l'avance.
	 *
	 * @param array $s Réglages.
	 * @return array<int,array{0:int,1:int,2:bool}>
	 */
	public static function thumb_specs( array $s ): array {
		if ( 'blog' === $s['layout'] ) {
			return array();
		}
		$spec  = self::thumb_spec( $s );
		$specs = array( $spec );
		if ( $s['retina'] ) {
			$specs[] = array( $spec[0] * 2, $spec[1] * 2, $spec[2] );
		}
		return $specs;
	}

	/**
	 * Dimensions des miniatures selon la mise en page.
	 *
	 * @param array $s Réglages.
	 * @return array{0:int,1:int,2:bool}
	 */
	private static function thumb_spec( array $s ): array {
		switch ( $s['layout'] ) {
			case 'justified':
				return array( 0, (int) $s['row_height'], false );
			case 'masonry':
				return array( (int) $s['thumb_width'], 0, false );
			case 'mosaic':
				return array( max( 420, (int) $s['row_height'] * 2 ), 0, false );
			case 'slideshow':
			case 'browser':
			case 'filmstrip':
				return array( 160, 106, true );
			case 'blog':
				return array( 0, 0, false ); // Taille « large » de WordPress, avec srcset.
			default:
				$h = (int) $s['thumb_height'];
				return array( (int) $s['thumb_width'], $h, $h > 0 && (bool) $s['thumb_crop'] );
		}
	}

	/**
	 * Données d'une image.
	 *
	 * @param int    $aid        Pièce jointe.
	 * @param array  $s          Réglages.
	 * @param int    $tw         Largeur.
	 * @param int    $th         Hauteur.
	 * @param bool   $crop       Recadrer.
	 * @param string $filter_tax Taxonomie des filtres.
	 * @param array  $terms_used Termes rencontrés (par référence).
	 */
	private static function item_data( int $aid, array $s, int $tw, int $th, bool $crop, string $filter_tax, array &$terms_used ): ?array {
		$post = get_post( $aid );
		if ( ! $post ) {
			return null;
		}
		$thumb = Thumbnails::get( $aid, $tw, $th, $crop );
		$full  = wp_get_attachment_image_src( $aid, 'full' );
		if ( ! $thumb || ! $full ) {
			return null;
		}

		$srcset = '';
		$sizes  = '';
		if ( 'blog' === $s['layout'] ) {
			$large  = wp_get_attachment_image_src( $aid, 'large' );
			$thumb  = $large ? array( $large[0], (int) $large[1], (int) $large[2] ) : $thumb;
			$srcset = (string) wp_get_attachment_image_srcset( $aid, 'large' );
			$bw     = (int) $s['blog_width'];
			$sizes  = $bw > 0 ? '(max-width: ' . $bw . 'px) 100vw, ' . $bw . 'px' : '100vw';
		} elseif ( $s['retina'] ) {
			$t2 = Thumbnails::get( $aid, $tw * 2, $th * 2, $crop );
			if ( $t2 && $t2[1] > $thumb[1] ) {
				$srcset = $thumb[0] . ' 1x, ' . $t2[0] . ' 2x';
			}
		}

		$alt   = trim( (string) get_post_meta( $aid, '_wp_attachment_image_alt', true ) );
		$texts = array(
			'none'        => '',
			'title'       => $post->post_title,
			'caption'     => $post->post_excerpt,
			'alt'         => $alt,
			'description' => $post->post_content,
		);
		$title = trim( wp_strip_all_tags( (string) ( $texts[ $s['caption_title'] ] ?? '' ) ) );
		$desc  = trim( wp_strip_all_tags( (string) ( $texts[ $s['caption_desc'] ] ?? '' ) ) );
		if ( $desc === $title ) {
			$desc = '';
		}

		$tags = array();
		if ( $filter_tax ) {
			$terms = get_the_terms( $aid, $filter_tax );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$slug   = sanitize_html_class( $term->slug, 't' . $term->term_id );
					$tags[] = $slug;
					if ( ! isset( $terms_used[ $slug ] ) ) {
						$terms_used[ $slug ] = array(
							'name'  => $term->name,
							'count' => 0,
						);
					}
					++$terms_used[ $slug ]['count'];
				}
			}
		}

		$href = '';
		switch ( $s['link'] ) {
			case 'lightbox':
			case 'file':
				$href = $full[0];
				break;
			case 'attachment':
				$href = get_attachment_link( $aid );
				break;
			case 'custom':
				$href = (string) get_post_meta( $aid, MediaFields::META_URL, true );
				break;
		}

		$search = '';
		if ( $s['search_enabled'] ) {
			$all_tags = get_the_terms( $aid, PostTypes::TAG );
			$search   = implode( ' ', array( $post->post_title, $post->post_excerpt, wp_strip_all_tags( $post->post_content ), $alt, is_array( $all_tags ) ? implode( ' ', wp_list_pluck( $all_tags, 'name' ) ) : '' ) );
			$search   = Settings::lower( remove_accents( mb_substr( preg_replace( '/\s+/u', ' ', $search ), 0, 2000 ) ) );
		}

		$stage = null;
		if ( in_array( $s['layout'], self::STAGE_LAYOUTS, true ) ) {
			$large = wp_get_attachment_image_src( $aid, 'large' );
			$stage = array(
				'src'    => $large ? $large[0] : $full[0],
				'w'      => $large ? (int) $large[1] : (int) $full[1],
				'h'      => $large ? (int) $large[2] : (int) $full[2],
				'srcset' => (string) wp_get_attachment_image_srcset( $aid, 'large' ),
			);
		}

		return array(
			'id'     => $aid,
			'thumb'  => $thumb,
			'srcset' => $srcset,
			'sizes'  => $sizes,
			'search' => $search,
			'stage'  => $stage,
			'full'   => $full,
			'alt'    => '' !== $alt ? $alt : $title,
			'title'  => $title,
			'desc'   => $desc,
			'tags'   => $tags,
			'href'   => $href,
		);
	}

	/**
	 * HTML d'une image.
	 *
	 * @param array $item  Données.
	 * @param array $s     Réglages.
	 * @param int   $index Position.
	 * @param int   $total Nombre total.
	 */
	private static function item_html( array $item, array $s, int $index, int $total ): string {
		list( $src, $w, $h ) = $item['thumb'];

		$class = 'mg-item';
		if ( 'mosaic' === $s['layout'] && $h > 0 ) {
			$ratio = $w / $h;
			if ( 0 === $index % 9 && $total > 4 ) {
				$class .= ' mg-span-big';
			} elseif ( $ratio > 1.45 ) {
				$class .= ' mg-span-wide';
			} elseif ( $ratio < 0.75 ) {
				$class .= ' mg-span-tall';
			}
		}
		$attrs = ' class="' . $class . '" role="listitem"';
		if ( '' !== $item['search'] ) {
			$attrs .= ' data-mg-search="' . esc_attr( $item['search'] ) . '"';
		}
		if ( $item['stage'] ) {
			$attrs .= sprintf(
				' data-mg-src="%1$s" data-mg-srcset="%2$s" data-mg-w="%3$d" data-mg-h="%4$d" data-mg-title="%5$s" data-mg-desc="%6$s"',
				esc_url( $item['stage']['src'] ),
				esc_attr( $item['stage']['srcset'] ),
				(int) $item['stage']['w'],
				(int) $item['stage']['h'],
				esc_attr( $item['title'] ),
				esc_attr( mb_substr( $item['desc'], 0, 1500 ) )
			);
		}
		if ( $item['tags'] ) {
			$attrs .= ' data-mg-tags="' . esc_attr( implode( ' ', $item['tags'] ) ) . '"';
		}
		if ( 'justified' === $s['layout'] && $h > 0 ) {
			$attrs .= ' style="--mg-ratio:' . esc_attr( number_format( $w / $h, 4, '.', '' ) ) . '"';
		}

		$img = sprintf(
			'<img class="mg-img" src="%1$s"%2$s width="%3$d" height="%4$d" alt="%5$s" loading="%6$s" decoding="async">',
			esc_url( $src ),
			( $item['srcset'] ? ' srcset="' . esc_attr( $item['srcset'] ) . '"' : '' ) . ( $item['sizes'] ? ' sizes="' . esc_attr( $item['sizes'] ) . '"' : '' ),
			(int) $w,
			(int) $h,
			esc_attr( $item['alt'] ),
			( $s['lazy'] && $index >= 4 ) ? 'lazy' : 'eager'
		);
		$inner = '<span class="mg-thumb">' . $img . '</span>';

		if ( 'single' === $s['layout'] && 0 === $index && $total > 1 ) {
			/* translators: %d: nombre de photos */
			$inner .= '<span class="mg-count">' . esc_html( sprintf( _n( '%d photo', '%d photos', $total, 'mesgalleries' ), $total ) ) . '</span>';
		}

		if ( '' !== $item['href'] ) {
			$is_lb = 'lightbox' === $s['link'];
			$label = '' !== $item['title'] ? $item['title'] : ( '' !== $item['alt'] ? $item['alt'] : __( 'Ouvrir l’image', 'mesgalleries' ) );
			$a     = '<a class="mg-link' . ( $is_lb ? ' mg-open' : '' ) . '" href="' . esc_url( $item['href'] ) . '"';
			if ( $is_lb ) {
				$a .= sprintf(
					' data-mg-w="%d" data-mg-h="%d" data-mg-title="%s" data-mg-desc="%s"',
					(int) $item['full'][1],
					(int) $item['full'][2],
					esc_attr( $item['title'] ),
					esc_attr( mb_substr( $item['desc'], 0, 1500 ) )
				);
			} elseif ( '_blank' === $s['link_target'] ) {
				$a .= ' target="_blank" rel="noopener"';
			}
			$a    .= ' aria-label="' . esc_attr( $label ) . '">';
			$inner = $a . $inner . '</a>';
		} else {
			$inner = '<span class="mg-link mg-nolink">' . $inner . '</span>';
		}

		$caption = '';
		if ( 'none' !== $s['caption_position'] && ( '' !== $item['title'] || '' !== $item['desc'] ) ) {
			$caption = '<figcaption class="mg-caption">';
			if ( '' !== $item['title'] ) {
				$caption .= '<span class="mg-caption-title">' . esc_html( $item['title'] ) . '</span>';
			}
			if ( '' !== $item['desc'] ) {
				$caption .= 'blog' === $s['layout']
					? '<span class="mg-caption-desc mg-caption-full">' . nl2br( esc_html( $item['desc'] ) ) . '</span>'
					: '<span class="mg-caption-desc">' . esc_html( wp_trim_words( $item['desc'], 30 ) ) . '</span>';
			}
			$caption .= '</figcaption>';
		}

		return '<figure' . $attrs . '>' . $inner . $caption . '</figure>';
	}

	/**
	 * Image principale (Diaporama, Visionneuse intégrée, Pellicule).
	 *
	 * @param array $item  Première image.
	 * @param array $s     Réglages.
	 * @param int   $total Nombre d'images.
	 */
	private static function stage_html( array $item, array $s, int $total ): string {
		$st     = $item['stage'];
		$layout = $s['layout'];
		$html   = '<div class="mg-stage" tabindex="0" role="region" aria-roledescription="' . esc_attr__( 'diaporama', 'mesgalleries' ) . '" aria-label="' . esc_attr__( 'Image principale de la galerie (flèches gauche et droite pour naviguer)', 'mesgalleries' ) . '">';
		$html  .= '<div class="mg-stage-frame">';
		$html  .= sprintf(
			'<img class="mg-stage-img is-in" src="%1$s"%2$s sizes="100vw" width="%3$d" height="%4$d" alt="%5$s" decoding="async" fetchpriority="high">',
			esc_url( $st['src'] ),
			'' !== $st['srcset'] ? ' srcset="' . esc_attr( $st['srcset'] ) . '"' : '',
			(int) $st['w'],
			(int) $st['h'],
			esc_attr( $item['alt'] )
		);
		$html .= '</div>';
		if ( $total > 1 ) {
			$html .= '<button type="button" class="mg-stage-btn mg-stage-prev" aria-label="' . esc_attr__( 'Image précédente', 'mesgalleries' ) . '"><span aria-hidden="true">&#8249;</span></button>';
			$html .= '<button type="button" class="mg-stage-btn mg-stage-next" aria-label="' . esc_attr__( 'Image suivante', 'mesgalleries' ) . '"><span aria-hidden="true">&#8250;</span></button>';
		}
		$show_caption = 'none' !== $s['caption_position'];
		$html        .= '<div class="mg-stage-caption"' . ( $show_caption && ( '' !== $item['title'] || '' !== $item['desc'] ) ? '' : ' hidden' ) . ' data-mg-show="' . ( $show_caption ? '1' : '0' ) . '">';
		$html        .= '<span class="mg-stage-title">' . esc_html( $item['title'] ) . '</span>';
		$html        .= '<span class="mg-stage-desc">' . esc_html( $item['desc'] ) . '</span></div>';
		if ( $total > 1 ) {
			$html .= '<div class="mg-stage-bar">';
			$html .= '<span class="mg-stage-counter" aria-live="polite">1 / ' . (int) $total . '</span>';
			if ( 'browser' !== $layout ) {
				$html .= '<button type="button" class="mg-stage-play" aria-pressed="false"><span class="mg-stage-play-icon" aria-hidden="true"></span><span class="screen-reader-text mg-sr">' . esc_html__( 'Lecture / pause', 'mesgalleries' ) . '</span></button>';
			}
			if ( 'slideshow' === $layout && $total <= 30 ) {
				$html .= '<span class="mg-stage-dots" role="group" aria-label="' . esc_attr__( 'Choisir une image', 'mesgalleries' ) . '"></span>';
			}
			$html .= '</div>';
		}
		return $html . '</div>';
	}

	/**
	 * Boutons de filtre.
	 *
	 * @param array $terms Termes rencontrés.
	 * @param array $s     Réglages.
	 */
	private static function filters_html( array $terms, array $s ): string {
		if ( ! $s['filter_enabled'] || ! $terms ) {
			return '';
		}
		$min   = max( 1, (int) $s['filter_min'] );
		$terms = array_filter(
			$terms,
			static function ( $t ) use ( $min ) {
				return $t['count'] >= $min;
			}
		);
		if ( ! $terms ) {
			return '';
		}
		uasort(
			$terms,
			static function ( $a, $b ) use ( $s ) {
				if ( 'count' === $s['filter_order'] && $a['count'] !== $b['count'] ) {
					return $b['count'] <=> $a['count'];
				}
				return strnatcasecmp( remove_accents( $a['name'] ), remove_accents( $b['name'] ) );
			}
		);

		$all        = '' !== $s['filter_all'] ? $s['filter_all'] : __( 'Tout', 'mesgalleries' );
		$cloud_only = 'tagcloud' === $s['layout'] && ! $s['cloud_show_all'];
		$html       = '<div class="mg-filters mg-filters-' . esc_attr( $s['filter_align'] ) . ( 'cloud' === $s['filter_style'] ? ' mg-filters-cloud' : '' ) . '" role="group" aria-label="' . esc_attr__( 'Filtrer la galerie', 'mesgalleries' ) . '">';
		if ( ! $cloud_only ) {
			$html .= '<a class="mg-filter is-active" href="' . esc_url( remove_query_arg( 'mgtag' ) ) . '" data-mg-filter="" aria-current="true">' . esc_html( $all ) . '</a>';
		}
		$cloud = 'cloud' === $s['filter_style'];
		$max   = max( wp_list_pluck( $terms, 'count' ) );
		$min_c = min( wp_list_pluck( $terms, 'count' ) );
		foreach ( $terms as $slug => $t ) {
			$size = '';
			if ( $cloud ) {
				$scale = $max > $min_c ? ( $t['count'] - $min_c ) / ( $max - $min_c ) : 0.5;
				$size  = ' style="font-size:' . number_format( 0.85 + $scale * 0.95, 2, '.', '' ) . 'em"';
			}
			$html .= sprintf(
				'<a class="mg-filter" href="%5$s" data-mg-filter="%1$s"%4$s>%2$s%3$s</a>',
				esc_attr( $slug ),
				esc_html( $t['name'] ),
				$s['filter_counts'] ? ' <span class="mg-filter-count">' . (int) $t['count'] . '</span>' : '',
				$size, // Valeur numérique construite ci-dessus.
				esc_url( add_query_arg( 'mgtag', $slug ) )
			);
		}
		$html .= '</div>';
		if ( 'tagcloud' === $s['layout'] ) {
			$html .= '<p class="mg-cloud-hint"' . ( $cloud_only ? '' : ' hidden' ) . '>' . esc_html__( 'Cliquez sur un mot-clé pour afficher ses photos.', 'mesgalleries' ) . '</p>';
			$html .= '<h3 class="mg-cloud-title" hidden tabindex="-1"></h3>';
		}
		return $html;
	}
}
