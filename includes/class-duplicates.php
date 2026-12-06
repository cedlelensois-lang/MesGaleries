<?php
/**
 * Recherche de doublons dans une galerie.
 *
 * Trois critères :
 * - fichiers identiques (empreinte MD5 du fichier) ;
 * - photos visuellement ressemblantes (empreinte « dHash » de 64 bits calculée sur une petite
 *   copie de l'image : retrouve la même photo scannée deux fois, recompressée ou redimensionnée) ;
 * - noms de fichiers semblables (option).
 *
 * Les empreintes sont calculées par lots (AJAX) et mémorisées dans la métadonnée « _mg_hash »
 * de chaque média (recalculées si le fichier change). Rien n'est supprimé automatiquement.
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Doublons.
 */
class Duplicates {

	const META      = '_mg_hash';
	const MAX_ITEMS = 2000;

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'add_meta_boxes_' . PostTypes::GALLERY, array( $this, 'meta_box' ) );
		add_action( 'wp_ajax_mesgalleries_dupes', array( $this, 'ajax' ) );
	}

	/**
	 * Boîte « Doublons ».
	 */
	public function meta_box() {
		add_meta_box( 'mg-dupes', __( 'Doublons', 'mesgalleries' ), array( $this, 'box' ), null, 'normal', 'low' );
	}

	/**
	 * Contenu de la boîte.
	 *
	 * @param \WP_Post $post Galerie.
	 */
	public function box( $post ) {
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p>' . esc_html__( 'Enregistrez la galerie pour pouvoir y chercher des doublons.', 'mesgalleries' ) . '</p>';
			return;
		}
		?>
		<p><?php esc_html_e( 'Repère les fichiers identiques et les photos qui se ressemblent (même photo scannée deux fois, recadrée légèrement ou enregistrée à une autre taille). La recherche porte sur la galerie telle qu’elle est enregistrée.', 'mesgalleries' ); ?></p>
		<p class="mg-dupes-options">
			<label for="mg-dupes-level"><?php esc_html_e( 'Ressemblance :', 'mesgalleries' ); ?></label>
			<select id="mg-dupes-level">
				<option value="3"><?php esc_html_e( 'Quasi identiques seulement', 'mesgalleries' ); ?></option>
				<option value="6" selected><?php esc_html_e( 'Très ressemblantes (conseillé)', 'mesgalleries' ); ?></option>
				<option value="10"><?php esc_html_e( 'Ressemblantes (plus de résultats, à vérifier)', 'mesgalleries' ); ?></option>
			</select>
			<label><input type="checkbox" id="mg-dupes-names" value="1"> <?php esc_html_e( 'Comparer aussi les noms de fichiers', 'mesgalleries' ); ?></label>
			<button type="button" class="button button-primary" id="mg-dupes-run" data-gallery="<?php echo (int) $post->ID; ?>"><?php esc_html_e( 'Rechercher les doublons', 'mesgalleries' ); ?></button>
		</p>
		<progress id="mg-dupes-progress" max="100" value="0" hidden style="width:100%"></progress>
		<div id="mg-dupes-status" class="mg-dupes-status" aria-live="polite"></div>
		<div id="mg-dupes-results" class="mg-dupes-results"></div>
		<?php
	}

	/**
	 * AJAX : calcule les empreintes par lots, puis renvoie les groupes de doublons.
	 */
	public function ajax() {
		check_ajax_referer( Admin::NONCE_AJAX, 'nonce' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- vérifié ci-dessus.
		$gallery = isset( $_POST['gallery'] ) ? absint( $_POST['gallery'] ) : 0;
		$offset  = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$level   = isset( $_POST['level'] ) ? min( 12, max( 0, absint( $_POST['level'] ) ) ) : 6;
		$names   = isset( $_POST['names'] ) && '1' === $_POST['names'];
		// phpcs:enable
		if ( ! $gallery || PostTypes::GALLERY !== get_post_type( $gallery ) || ! current_user_can( 'edit_post', $gallery ) ) {
			wp_send_json_error( array( 'message' => __( 'Action non autorisée.', 'mesgalleries' ) ), 403 );
		}

		$ids   = array_slice( Query::attachment_ids( $gallery, Settings::get( $gallery ) ), 0, self::MAX_ITEMS );
		$total = count( $ids );
		$start = microtime( true );
		$first = $offset;
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}
		while ( $offset < $total && ( microtime( true ) - $start ) < 8 ) {
			try {
				self::fingerprint( (int) $ids[ $offset ] );
			} catch ( \Throwable $e ) {
				unset( $e ); // Image illisible : simplement ignorée pour la ressemblance.
			}
			++$offset;
		}
		// La comparaison finale se fait dans sa propre requête si celle-ci a déjà travaillé longtemps.
		$busy = ( microtime( true ) - $start ) > 3;
		if ( $offset < $total || ( $busy && $offset > $first ) ) {
			wp_send_json_success(
				array(
					'offset' => $offset,
					'total'  => $total,
					'done'   => false,
				)
			);
		}

		$source = Source::get( $gallery );
		wp_send_json_success(
			array(
				'offset'  => $total,
				'total'   => $total,
				'done'    => true,
				'groups'  => self::groups( $ids, $level, $names, Source::items( $gallery ) ),
				'manual'  => 'manual' === $source['mode'],
				'visual'  => function_exists( 'imagecreatefromstring' ),
			)
		);
	}

	/**
	 * Empreintes d'un média (mises en cache tant que le fichier ne change pas).
	 *
	 * @param int $id Média.
	 * @return array{t:int,m:string,d:string,s:int}|null
	 */
	public static function fingerprint( int $id ): ?array {
		$file = get_attached_file( $id );
		if ( ! $file || ! is_file( $file ) || ! is_readable( $file ) ) {
			return null;
		}
		$mtime  = (int) filemtime( $file );
		$cached = get_post_meta( $id, self::META, true );
		if ( is_array( $cached ) && isset( $cached['t'], $cached['m'], $cached['d'] ) && (int) $cached['t'] === $mtime ) {
			return $cached;
		}
		$data = array(
			't' => $mtime,
			'm' => (string) md5_file( $file ),
			'd' => self::dhash( $id, $file ),
			's' => (int) filesize( $file ),
		);
		update_post_meta( $id, self::META, $data );
		return $data;
	}

	/**
	 * Empreinte visuelle dHash (64 bits, en hexadécimal) calculée sur une petite copie.
	 *
	 * @param int    $id   Média.
	 * @param string $file Fichier principal.
	 */
	private static function dhash( int $id, string $file ): string {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return '';
		}
		// Taille « medium » (non recadrée) de préférence : rapide et économe en mémoire.
		$src  = $file;
		$meta = wp_get_attachment_metadata( $id );
		foreach ( array( 'medium', 'medium_large', 'large' ) as $size ) {
			if ( ! empty( $meta['sizes'][ $size ]['file'] ) ) {
				$candidate = path_join( dirname( $file ), wp_basename( $meta['sizes'][ $size ]['file'] ) );
				if ( is_file( $candidate ) ) {
					$src = $candidate;
					break;
				}
			}
		}
		if ( $src === $file && filesize( $file ) > 15 * MB_IN_BYTES ) {
			return '';
		}
		$bytes = file_get_contents( $src ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$img   = false !== $bytes ? @imagecreatefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		unset( $bytes );
		if ( ! $img ) {
			return '';
		}
		$small = imagecreatetruecolor( 9, 8 );
		imagecopyresampled( $small, $img, 0, 0, 0, 0, 9, 8, imagesx( $img ), imagesy( $img ) );
		imagedestroy( $img );
		$bits = '';
		for ( $y = 0; $y < 8; $y++ ) {
			$prev = null;
			for ( $x = 0; $x < 9; $x++ ) {
				$rgb  = imagecolorat( $small, $x, $y );
				$gray = ( ( $rgb >> 16 ) & 0xFF ) * 0.299 + ( ( $rgb >> 8 ) & 0xFF ) * 0.587 + ( $rgb & 0xFF ) * 0.114;
				if ( null !== $prev ) {
					$bits .= $prev > $gray ? '1' : '0';
				}
				$prev = $gray;
			}
		}
		imagedestroy( $small );
		$hex = '';
		foreach ( str_split( $bits, 4 ) as $nibble ) {
			$hex .= dechex( bindec( $nibble ) );
		}
		return $hex;
	}

	/**
	 * Nombre de bits différents entre deux empreintes hexadécimales de 64 bits.
	 *
	 * @param string $a Empreinte.
	 * @param string $b Empreinte.
	 */
	public static function distance( string $a, string $b ): int {
		static $pop = null;
		if ( null === $pop ) {
			$pop = array();
			for ( $i = 0; $i < 16; $i++ ) {
				$pop[ dechex( $i ) ] = substr_count( decbin( $i ), '1' );
			}
		}
		$d = 0;
		for ( $i = 0; $i < 16; $i++ ) {
			if ( $a[ $i ] !== $b[ $i ] ) {
				$d += $pop[ dechex( hexdec( $a[ $i ] ) ^ hexdec( $b[ $i ] ) ) ];
			}
		}
		return $d;
	}

	/**
	 * Nom de fichier « normalisé » : sans extension, ni -scaled, ni -1/-2, ni -e123456 (retouches).
	 *
	 * @param int $id Média.
	 */
	private static function base_name( int $id ): string {
		$name = Settings::lower( pathinfo( (string) get_post_meta( $id, '_wp_attached_file', true ), PATHINFO_FILENAME ) );
		$name = preg_replace( array( '/-scaled$/', '/-e\d{10,}$/', '/-\d{1,3}$/', '/[\s_\-.]+/' ), array( '', '', '', ' ' ), $name );
		return trim( (string) $name );
	}

	/**
	 * Regroupe les doublons.
	 *
	 * @param int[] $ids    Médias de la galerie.
	 * @param int   $level  Écart maximal entre empreintes visuelles (0-12 sur 64).
	 * @param bool  $names  Comparer aussi les noms.
	 * @param int[] $manual Sélection manuelle de la galerie.
	 */
	public static function groups( array $ids, int $level, bool $names, array $manual ): array {
		$fp = array();
		foreach ( $ids as $id ) {
			$data = get_post_meta( $id, self::META, true );
			if ( is_array( $data ) && ! empty( $data['m'] ) ) {
				$fp[ $id ] = $data;
			}
		}

		// Union-find : chaque lien fusionne deux groupes.
		$parent = array();
		$find   = static function ( $x ) use ( &$parent, &$find ) {
			if ( ! isset( $parent[ $x ] ) || $parent[ $x ] === $x ) {
				$parent[ $x ] = $x;
				return $x;
			}
			$parent[ $x ] = $find( $parent[ $x ] );
			return $parent[ $x ];
		};
		$links = array(); // "a-b" => [raison, distance].
		$link  = static function ( $a, $b, $reason, $dist ) use ( &$parent, $find, &$links ) {
			$parent[ $find( $a ) ] = $find( $b );
			$key                   = min( $a, $b ) . '-' . max( $a, $b );
			if ( ! isset( $links[ $key ] ) || 'identical' === $reason ) {
				$links[ $key ] = array( $reason, $dist );
			}
		};

		// 1. Fichiers identiques.
		$by_md5 = array();
		foreach ( $fp as $id => $data ) {
			$by_md5[ $data['m'] ][] = $id;
		}
		foreach ( $by_md5 as $same ) {
			for ( $i = 1, $n = count( $same ); $i < $n; $i++ ) {
				$link( $same[0], $same[ $i ], 'identical', 0 );
			}
		}

		// 2. Ressemblance visuelle.
		$visual = array();
		foreach ( $fp as $id => $data ) {
			if ( 16 === strlen( (string) $data['d'] ) ) {
				$visual[ $id ] = $data['d'];
			}
		}
		$vid = array_keys( $visual );
		for ( $i = 0, $n = count( $vid ); $i < $n; $i++ ) {
			for ( $j = $i + 1; $j < $n; $j++ ) {
				if ( $fp[ $vid[ $i ] ]['m'] === $fp[ $vid[ $j ] ]['m'] ) {
					continue;
				}
				$d = self::distance( $visual[ $vid[ $i ] ], $visual[ $vid[ $j ] ] );
				if ( $d <= $level ) {
					$link( $vid[ $i ], $vid[ $j ], 'similar', $d );
				}
			}
		}

		// 3. Noms semblables (option).
		if ( $names ) {
			$by_name = array();
			foreach ( $ids as $id ) {
				$base = self::base_name( (int) $id );
				if ( '' !== $base ) {
					$by_name[ $base ][] = (int) $id;
				}
			}
			foreach ( $by_name as $same ) {
				for ( $i = 1, $n = count( $same ); $i < $n; $i++ ) {
					$key = min( $same[0], $same[ $i ] ) . '-' . max( $same[0], $same[ $i ] );
					if ( ! isset( $links[ $key ] ) ) {
						$link( $same[0], $same[ $i ], 'name', null );
					}
				}
			}
		}

		// Constitution des groupes, dans l'ordre de la galerie.
		$groups = array();
		foreach ( $ids as $id ) {
			if ( isset( $parent[ $id ] ) ) {
				$groups[ $find( $id ) ][] = (int) $id;
			}
		}
		$out = array();
		foreach ( $groups as $members ) {
			if ( count( $members ) < 2 ) {
				continue;
			}
			$reasons = array();
			$best    = null;
			foreach ( $links as $key => $info ) {
				list( $a, $b ) = array_map( 'intval', explode( '-', $key ) );
				if ( in_array( $a, $members, true ) && in_array( $b, $members, true ) ) {
					$reasons[ $info[0] ] = true;
					if ( 'similar' === $info[0] ) {
						$best = null === $best ? $info[1] : min( $best, $info[1] );
					}
				}
			}
			$items = array();
			foreach ( $members as $id ) {
				$meta    = wp_get_attachment_metadata( $id );
				$thumb   = wp_get_attachment_image_src( $id, 'medium' );
				$items[] = array(
					'id'      => $id,
					'title'   => get_the_title( $id ),
					'thumb'   => $thumb ? $thumb[0] : '',
					'w'       => (int) ( $meta['width'] ?? 0 ),
					'h'       => (int) ( $meta['height'] ?? 0 ),
					'kb'      => isset( $fp[ $id ]['s'] ) ? (int) round( $fp[ $id ]['s'] / 1024 ) : 0,
					'date'    => get_the_date( 'd/m/Y', $id ),
					'file'    => wp_basename( (string) get_post_meta( $id, '_wp_attached_file', true ) ),
					'manual'  => in_array( $id, $manual, true ),
					'editUrl' => current_user_can( 'edit_post', $id ) ? get_edit_post_link( $id, 'raw' ) : '',
				);
			}
			$out[] = array(
				'reasons'    => array_keys( $reasons ),
				'similarity' => null === $best ? null : (int) round( 100 - $best / 64 * 100 ),
				'items'      => $items,
			);
		}
		return $out;
	}
}
