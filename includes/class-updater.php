<?php
/**
 * Mises à jour automatiques depuis les versions (« Releases ») GitHub.
 *
 * L'en-tête « Update URI » de l'extension pointe vers GitHub : WordPress ne cherche donc pas
 * de mise à jour sur wordpress.org et appelle le filtre « update_plugins_github.com ».
 * On y répond avec la dernière version publiée sur GitHub, si elle est plus récente.
 *
 * - Seule requête externe : https://api.github.com (une fois toutes les 12 heures au plus),
 *   sans aucune donnée du site.
 * - Le fichier installé est la pièce jointe « mesgalleries.zip » de la version GitHub.
 * - Désactivable : define( 'MESGALLERIES_DISABLE_UPDATES', true ); dans wp-config.php.
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Mises à jour GitHub.
 */
class Updater {

	const REPO      = 'cedlelensois-lang/MesGalleries';
	const ASSET     = 'mesgalleries.zip';
	const TRANSIENT = 'mesgalleries_github_release';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( defined( 'MESGALLERIES_DISABLE_UPDATES' ) && MESGALLERIES_DISABLE_UPDATES ) {
			return;
		}
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'flush' ), 10, 0 );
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
					'User-Agent' => 'MesGalleries/' . MESGALLERIES_VERSION . '; WordPress',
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
		if ( plugin_basename( MESGALLERIES_FILE ) !== $plugin_file ) {
			return $update; // Une autre extension hébergée sur GitHub.
		}
		$latest = self::latest();
		if ( ! $latest || version_compare( $latest['version'], MESGALLERIES_VERSION, '<=' ) ) {
			return $update;
		}
		return array(
			'id'           => 'https://github.com/' . self::REPO,
			'slug'         => 'mesgalleries',
			'plugin'       => $plugin_file,
			'version'      => $latest['version'],
			'new_version'  => $latest['version'],
			'url'          => 'https://github.com/' . self::REPO,
			'package'      => $latest['package'],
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
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'mesgalleries' !== $args->slug ) {
			return $result;
		}
		$latest = self::latest();
		if ( ! $latest ) {
			return $result;
		}
		return (object) array(
			'name'          => 'MesGalleries',
			'slug'          => 'mesgalleries',
			'version'       => $latest['version'],
			'author'        => '<a href="https://malvache.net">Cédric Malvache</a>',
			'homepage'      => 'https://github.com/' . self::REPO,
			'requires'      => '6.4',
			'requires_php'  => '7.4',
			'last_updated'  => $latest['date'],
			'download_link' => $latest['package'],
			'sections'      => array(
				'changelog' => '<pre>' . esc_html( $latest['notes'] ) . '</pre><p><a href="' . esc_url( $latest['url'] ) . '">' . esc_html__( 'Voir la version sur GitHub', 'mesgalleries' ) . '</a></p>',
			),
		);
	}
}
