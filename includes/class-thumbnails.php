<?php
/**
 * Génération et cache des miniatures aux dimensions exactes de chaque galerie.
 *
 * Les fichiers sont créés à la demande dans wp-content/uploads/mesgaleries/.
 *
 * @package MesGaleries
 */

namespace MesGaleries;

defined( 'ABSPATH' ) || exit;

/**
 * Miniatures.
 */
class Thumbnails {

	const META = '_mg_thumbs';
	// Nom de dossier hérité de l'ancien nom de l'extension, conservé : les miniatures déjà créées restent valides.
	const DIR  = 'mesgalleries';

	/**
	 * Nombre de miniatures générées pendant la requête courante.
	 *
	 * @var int
	 */
	private static $generated = 0;

	/**
	 * Début de la première génération de la requête.
	 *
	 * @var float|null
	 */
	private static $started = null;

	/**
	 * Préparation en arrière-plan (bouton « Préparer les miniatures ») : budget plus large.
	 *
	 * @var bool
	 */
	public static $warming = false;

	/**
	 * Une miniature manquait pendant l'affichage (elle sera créée en arrière-plan).
	 *
	 * @var bool
	 */
	public static $missing = false;

	/**
	 * Reste-t-il du budget pour créer une miniature pendant cette requête ?
	 */
	public static function within_budget(): bool {
		if ( null === self::$started ) {
			self::$started = microtime( true );
		}
		$max_count = self::$warming ? 40 : (int) apply_filters( 'mesgaleries_max_generate_per_request', 8 );
		$max_time  = self::$warming ? 12.0 : (float) apply_filters( 'mesgaleries_max_generate_seconds', 5 );
		return self::$generated < $max_count && ( microtime( true ) - self::$started ) < $max_time;
	}

	/**
	 * Plus petite taille intermédiaire existante suffisante pour produire la miniature.
	 *
	 * @param string     $file Fichier principal.
	 * @param array      $meta Métadonnées.
	 * @param int        $ow   Largeur d'origine.
	 * @param int        $oh   Hauteur d'origine.
	 * @param int        $w    Largeur voulue.
	 * @param int        $h    Hauteur voulue.
	 * @param bool       $crop Recadrage.
	 * @param array|bool $dims Résultat de image_resize_dimensions().
	 */
	private static function best_source( string $file, $meta, int $ow, int $oh, int $w, int $h, bool $crop, $dims ): string {
		if ( empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) || ! is_array( $dims ) ) {
			return $file;
		}
		// Facteur d'échelle appliqué à l'original.
		$scale = $crop ? max( $w / $ow, $h / $oh ) : ( (int) $dims[4] / $ow );
		$need_w = (int) floor( $ow * $scale );
		$need_h = (int) floor( $oh * $scale );
		$ratio  = $ow / $oh;
		$best   = null;
		foreach ( $meta['sizes'] as $size ) {
			$sw = (int) ( $size['width'] ?? 0 );
			$sh = (int) ( $size['height'] ?? 0 );
			if ( ! $sw || ! $sh || empty( $size['file'] ) || abs( $sw / $sh - $ratio ) > 0.01 ) {
				continue; // Taille recadrée : proportions différentes.
			}
			if ( $sw >= $need_w && $sh >= $need_h && ( null === $best || $sw < $best[0] ) ) {
				$path = path_join( dirname( $file ), wp_basename( $size['file'] ) );
				if ( is_file( $path ) ) {
					$best = array( $sw, $path );
				}
			}
		}
		return $best ? $best[1] : $file;
	}

	/**
	 * Dossier et URL du cache.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function location(): array {
		$u = wp_upload_dir( null, false );
		return array( trailingslashit( $u['basedir'] ) . self::DIR, set_url_scheme( trailingslashit( $u['baseurl'] ) . self::DIR ) );
	}

	/**
	 * Miniature d'une image.
	 *
	 * @param int  $id   Pièce jointe.
	 * @param int  $w    Largeur (0 = libre).
	 * @param int  $h    Hauteur (0 = libre).
	 * @param bool $crop Recadrer.
	 * @return array{0:string,1:int,2:int}|null URL, largeur, hauteur.
	 */
	public static function get( int $id, int $w, int $h, bool $crop ): ?array {
		$w = max( 0, $w );
		$h = max( 0, $h );
		if ( ! $w || ! $h ) {
			$crop = false;
		}

		$meta = wp_get_attachment_metadata( $id );
		$ow   = (int) ( $meta['width'] ?? 0 );
		$oh   = (int) ( $meta['height'] ?? 0 );
		$file = get_attached_file( $id );
		$mime = (string) get_post_mime_type( $id );

		// Formats à ne pas redimensionner (animations, vectoriel) ou fichier introuvable.
		if ( ( ! $w && ! $h ) || ! $ow || ! $oh || ! $file || ! file_exists( $file ) || in_array( $mime, array( 'image/gif', 'image/svg+xml' ), true ) ) {
			return self::fallback( $id, $w, $h );
		}

		$dims = image_resize_dimensions( $ow, $oh, $w, $h, $crop );
		if ( ! $dims ) {
			// L'original est déjà plus petit : on l'utilise tel quel.
			$src = wp_get_attachment_image_src( $id, 'full' );
			return $src ? array( $src[0], (int) $src[1], (int) $src[2] ) : null;
		}

		$key   = $w . 'x' . $h . ( $crop ? 'c' : '' );
		$cache = get_post_meta( $id, self::META, true );
		$cache = is_array( $cache ) ? $cache : array();
		list( $dir, $url ) = self::location();

		if ( isset( $cache[ $key ]['file'] ) ) {
			$name = wp_basename( (string) $cache[ $key ]['file'] );
			if ( file_exists( $dir . '/' . $name ) ) {
				return array( $url . '/' . rawurlencode( $name ), (int) $cache[ $key ]['w'], (int) $cache[ $key ]['h'] );
			}
		}

		// Échec récent sur cette image (fichier corrompu, trop lourd…) : on ne réessaie pas à chaque visite.
		if ( isset( $cache[ $key ]['failed'] ) && (int) $cache[ $key ]['failed'] > time() - DAY_IN_SECONDS ) {
			return self::fallback( $id, $w, $h );
		}

		// Pendant une visite, on ne crée jamais de miniature : le traitement d'image peut faire couper
		// la page par l'hébergeur. On sert la taille WordPress la plus proche et on signale le manque ;
		// la création se fait en arrière-plan (tâche programmée) ou via « Préparer les miniatures ».
		if ( ! self::$warming && ! apply_filters( 'mesgaleries_generate_on_view', false ) ) {
			self::$missing = true;
			return self::fallback( $id, $w, $h );
		}
		if ( ! self::within_budget() ) {
			self::$missing = true;
			return self::fallback( $id, $w, $h );
		}
		++self::$generated;

		// Marqué « échec » avant de commencer : si le processus est coupé net par l'hébergeur,
		// cette image ne sera pas retentée en boucle (nouvel essai au bout de 24 h).
		$cache[ $key ] = array( 'failed' => time() );
		update_post_meta( $id, self::META, $cache );

		// Part d'une taille intermédiaire déjà existante quand c'est possible : beaucoup moins de mémoire.
		$source = self::best_source( $file, $meta, $ow, $oh, $w, $h, $crop, $dims );

		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}

		$saved = null;
		// GD de préférence : sa mémoire est surveillée par PHP (Imagick peut dépasser les limites
		// de l'hébergement sans que PHP le voie, et le processus est alors tué sans message).
		$prefer_gd = static function ( $editors ) {
			return array_values( array_unique( array_merge( array( 'WP_Image_Editor_GD' ), (array) $editors ) ) );
		};
		add_filter( 'wp_image_editors', $prefer_gd );
		try {
			$editor = wp_get_image_editor( $source );
			if ( ! is_wp_error( $editor ) ) {
				$resized = $editor->resize( $w ? $w : null, $h ? $h : null, $crop );
				if ( ! is_wp_error( $resized ) && wp_mkdir_p( $dir ) ) {
					self::protect_dir( $dir );
					$ext   = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
					$hash  = substr( md5( $file . '|' . (string) filemtime( $file ) ), 0, 8 );
					$saved = $editor->save( sprintf( '%s/%d-%s-%s.%s', $dir, $id, $key, $hash, $ext ) );
				}
				unset( $editor );
			}
		} catch ( \Throwable $e ) {
			$saved = null;
		}
		remove_filter( 'wp_image_editors', $prefer_gd );

		if ( ! is_array( $saved ) || empty( $saved['path'] ) ) {
			$cache[ $key ] = array( 'failed' => time() );
			update_post_meta( $id, self::META, $cache );
			return self::fallback( $id, $w, $h );
		}

		$name          = wp_basename( $saved['path'] );
		$cache[ $key ] = array(
			'file' => $name,
			'w'    => (int) $saved['width'],
			'h'    => (int) $saved['height'],
		);
		update_post_meta( $id, self::META, $cache );

		return array( $url . '/' . rawurlencode( $name ), (int) $saved['width'], (int) $saved['height'] );
	}

	/**
	 * Taille WordPress existante la plus proche.
	 *
	 * @param int $id Pièce jointe.
	 * @param int $w  Largeur.
	 * @param int $h  Hauteur.
	 */
	private static function fallback( int $id, int $w, int $h ): ?array {
		$size = ( $w || $h ) ? array( $w ? $w : 9999, $h ? $h : 9999 ) : 'large';
		$src  = wp_get_attachment_image_src( $id, $size );
		return $src ? array( $src[0], (int) $src[1], (int) $src[2] ) : null;
	}

	/**
	 * Empêche le listage du dossier.
	 *
	 * @param string $dir Dossier.
	 */
	private static function protect_dir( string $dir ) {
		$index = $dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * Supprime les miniatures d'une image.
	 *
	 * @param int $id Pièce jointe.
	 * @return int Nombre de fichiers supprimés.
	 */
	public static function purge_attachment( $id ): int {
		$id    = absint( $id );
		$cache = get_post_meta( $id, self::META, true );
		$count = 0;
		if ( is_array( $cache ) ) {
			list( $dir ) = self::location();
			foreach ( $cache as $entry ) {
				if ( empty( $entry['file'] ) ) {
					continue;
				}
				$path = $dir . '/' . wp_basename( (string) $entry['file'] );
				if ( is_file( $path ) && wp_delete_file_from_directory( $path, $dir ) ) {
					++$count;
				}
			}
		}
		delete_post_meta( $id, self::META );
		return $count;
	}
}
