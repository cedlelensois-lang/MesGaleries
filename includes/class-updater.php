<?php
/**
 * Mises à jour automatiques depuis les versions (« Releases ») GitHub.
 *
 * L'en-tête « Update URI » de l'extension pointe vers GitHub : WordPress ne cherche donc pas
 * de mise à jour sur wordpress.org et appelle le filtre « update_plugins_github.com ».
 * On y répond toujours (même sans nouveauté) : WordPress affiche alors le lien
 * « Activer les mises à jour auto » et propose la mise à jour quand une version plus récente existe.
 * Un lien « Vérifier les mises à jour » dans la liste des extensions force la vérification.
 *
 * - Seule requête externe : https://api.github.com (une fois toutes les 12 heures au plus),
 *   sans aucune donnée du site.
 * - Le fichier installé est la pièce jointe « mesgaleries.zip » de la version GitHub.
 * - Désactivable : define( 'MESGALERIES_DISABLE_UPDATES', true ); dans wp-config.php.
 *
 * @package MesGaleries
 */

namespace MesGaleries;

defined( 'ABSPATH' ) || exit;

/**
 * Mises à jour GitHub.
 */
class Updater {

	const REPO      = 'cedlelensois-lang/MesGaleries';
	const ASSET     = 'mesgaleries.zip';
	const TRANSIENT = 'mesgaleries_github_release';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( defined( 'MESGALERIES_DISABLE_UPDATES' ) && MESGALERIES_DISABLE_UPDATES ) {
			return;
		}
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'flush' ), 10, 0 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_link' ), 10, 2 );
		add_action( 'admin_post_mesgaleries_check_updates', array( __CLASS__, 'check_now' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * Lien « Vérifier les mises à jour » sous la description de l'extension.
	 *
	 * @param string[] $links Liens.
	 * @param string   $file  Extension.
	 * @return string[]
	 */
	public static function row_link( $links, $file ) {
		if ( plugin_basename( MESGALERIES_FILE ) === $file && current_user_can( 'update_plugins' ) ) {
			$url     = wp_nonce_url( admin_url( 'admin-post.php?action=mesgaleries_check_updates' ), 'mesgaleries_check_updates' );
			$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Vérifier les mises à jour', 'mesgaleries' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Vérification immédiate : oublie les réponses mémorisées et interroge GitHub.
	 */
	public static function check_now() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Vous n’avez pas les droits suffisants.', 'mesgaleries' ), 403 );
		}
		check_admin_referer( 'mesgaleries_check_updates' );
		self::flush();
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();

		$file    = plugin_basename( MESGALERIES_FILE );
		$updates = get_site_transient( 'update_plugins' );
		if ( is_object( $updates ) && isset( $updates->response[ $file ] ) ) {
			$status = 'available';
		} elseif ( self::latest() ) {
			$status = 'uptodate';
		} else {
			$status = 'unreachable';
		}
		wp_safe_redirect( add_query_arg( 'mg_update_check', $status, self_admin_url( 'plugins.php' ) ) );
		exit;
	}

	/**
	 * Résultat de la vérification, en haut de la page Extensions.
	 */
	public static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- simple affichage d'un message.
		$status = isset( $_GET['mg_update_check'] ) ? sanitize_key( wp_unslash( $_GET['mg_update_check'] ) ) : '';
		if ( '' === $status || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		$latest = self::latest();
		if ( 'available' === $status && $latest ) {
			/* translators: %s: numéro de version. */
			$text  = sprintf( __( 'MesGaleries %s est disponible : cliquez sur « Mettre à jour maintenant » sous l’extension.', 'mesgaleries' ), $latest['version'] );
			$class = 'notice-warning';
		} elseif ( 'uptodate' === $status ) {
			/* translators: %s: numéro de version. */
			$text  = sprintf( __( 'MesGaleries est à jour (version %s).', 'mesgaleries' ), MESGALERIES_VERSION );
			$class = 'notice-success';
		} else {
			$text  = __( 'Impossible de trouver une version de MesGaleries sur GitHub pour le moment (aucune version publiée avec le fichier mesgaleries.zip, ou GitHub injoignable). Réessayez plus tard.', 'mesgaleries' );
			$class = 'notice-error';
		}
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Oublie la version mémorisée (après une mise à jour).
	 */
	public static function flush() {
		delete_site_transient( self::TRANSIENT );
	}

	/**
	 * Dernière version publiée sur GitHub (mise en cache 12 h).
	 *
	 * @return array{version:string,package:string,url:string,notes:string,date:string}|null
	 */
	private static function latest(): ?array {
		$cached = get_site_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached['version'] ? $cached : null;
		}
		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 8,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'MesGaleries/' . MESGALERIES_VERSION . '; WordPress',
				),
			)
		);
		$data = null;
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( is_array( $json ) && empty( $json['draft'] ) && empty( $json['prerelease'] ) && ! empty( $json['tag_name'] ) ) {
				$package = '';
				foreach ( (array) ( $json['assets'] ?? array() ) as $asset ) {
					if ( isset( $asset['name'], $asset['browser_download_url'] ) && self::ASSET === $asset['name'] ) {
						$package = (string) $asset['browser_download_url'];
					}
				}
				$version = ltrim( (string) $json['tag_name'], 'vV' );
				if ( $package && preg_match( '/^\d+(\.\d+){0,3}$/', $version ) && 0 === stripos( $package, 'https://github.com/' . self::REPO . '/' ) ) {
					$data = array(
						'version' => $version,
						'package' => $package,
						'url'     => (string) ( $json['html_url'] ?? '' ),
						'notes'   => (string) ( $json['body'] ?? '' ),
						'date'    => (string) ( $json['published_at'] ?? '' ),
					);
				}
			}
		}
		// En cas d'échec, on réessaiera dans une heure seulement.
		set_site_transient( self::TRANSIENT, $data ? $data : array( 'version' => '' ), $data ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $data;
	}

	/**
	 * Répond à WordPress quand il cherche une mise à jour pour cette extension.
	 *
	 * @param array|false $update      Réponse précédente.
	 * @param array       $plugin_data En-têtes de l'extension.
	 * @param string      $plugin_file Fichier de l'extension.
	 * @return array|false
	 */
	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( MESGALERIES_FILE ) !== $plugin_file ) {
			return $update; // Une autre extension hébergée sur GitHub.
		}
		$latest = self::latest();
		$newer  = $latest && version_compare( $latest['version'], MESGALERIES_VERSION, '>' );
		// Toujours répondre : sans nouveauté, WordPress range l'extension parmi les extensions à jour
		// (et affiche le lien des mises à jour automatiques) ; sinon il propose la mise à jour.
		$version = $newer ? $latest['version'] : MESGALERIES_VERSION;
		return array(
			'id'           => 'https://github.com/' . self::REPO,
			'slug'         => 'mesgaleries',
			'plugin'       => $plugin_file,
			'version'      => $version,
			'new_version'  => $version,
			'url'          => 'https://github.com/' . self::REPO,
			'package'      => $newer ? $latest['package'] : '',
			'requires'     => '6.4',
			'requires_php' => '7.4',
		);
	}

	/**
	 * Fenêtre « Voir les détails » de la mise à jour.
	 *
	 * @param false|object|array $result Résultat.
	 * @param string             $action Action.
	 * @param object             $args   Arguments.
	 * @return false|object|array
	 */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'mesgaleries' !== $args->slug ) {
			return $result;
		}
		$latest = self::latest();
		if ( ! $latest ) {
			return $result;
		}
		return (object) array(
			'name'          => 'MesGaleries',
			'slug'          => 'mesgaleries',
			'version'       => $latest['version'],
			'author'        => '<a href="https://malvache.net">Cédric Malvache</a>',
			'homepage'      => 'https://github.com/' . self::REPO,
			'requires'      => '6.4',
			'requires_php'  => '7.4',
			'last_updated'  => $latest['date'],
			'download_link' => $latest['package'],
			'sections'      => array(
				'changelog' => '<pre>' . esc_html( $latest['notes'] ) . '</pre><p><a href="' . esc_url( $latest['url'] ) . '">' . esc_html__( 'Voir la version sur GitHub', 'mesgaleries' ) . '</a></p>',
			),
		);
	}
}
