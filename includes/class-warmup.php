<?php
/**
 * Création des miniatures en arrière-plan (tâche programmée de WordPress).
 *
 * Les visites ne créent jamais de miniature : quand il en manque, la galerie s'affiche avec
 * les tailles déjà préparées par WordPress et une tâche est programmée pour créer les miniatures
 * par petits lots. Elle se reprogramme tant qu'il en reste (au plus quelques fois par galerie).
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Préparation des miniatures.
 */
class Warmup {

	const HOOK      = 'mesgalleries_warm';
	const MAX_RUNS  = 30;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Programme la préparation d'une galerie (sans doublon).
	 *
	 * @param int $gallery Galerie.
	 * @param int $delay   Délai en secondes.
	 */
	public static function schedule( int $gallery, int $delay = 0 ) {
		if ( $gallery && ! wp_next_scheduled( self::HOOK, array( $gallery ) ) ) {
			wp_schedule_single_event( time() + max( 0, $delay ), self::HOOK, array( $gallery ) );
		}
	}

	/**
	 * Tâche : crée un lot de miniatures, puis se reprogramme s'il en reste.
	 *
	 * @param int $gallery Galerie.
	 */
	public static function run( $gallery ) {
		$gallery = absint( $gallery );
		if ( ! $gallery || PostTypes::GALLERY !== get_post_type( $gallery ) ) {
			return;
		}
		$s     = Settings::get( $gallery );
		$specs = Renderer::thumb_specs( $s );
		if ( ! $specs ) {
			return;
		}
		$ids = Query::attachment_ids( $gallery, $s );

		Thumbnails::$warming = true;
		Thumbnails::$missing = false;
		$done                = 0;
		foreach ( $ids as $aid ) {
			if ( ! Thumbnails::within_budget() ) {
				Thumbnails::$missing = true;
				break;
			}
			foreach ( $specs as $spec ) {
				try {
					Thumbnails::get( (int) $aid, $spec[0], $spec[1], $spec[2] );
				} catch ( \Throwable $e ) {
					unset( $e );
				}
			}
			++$done;
		}
		Thumbnails::$warming = false;

		// Il en reste : nouveau lot dans une minute (nombre de reprises limité).
		$runs = (int) get_post_meta( $gallery, '_mg_warm_runs', true );
		if ( Thumbnails::$missing && $runs < self::MAX_RUNS ) {
			update_post_meta( $gallery, '_mg_warm_runs', $runs + 1 );
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK, array( $gallery ) );
		} else {
			delete_post_meta( $gallery, '_mg_warm_runs' );
		}
	}
}
