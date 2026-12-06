<?php
/**
 * Désinstallation : supprime les galeries, leurs réglages et les miniatures générées.
 *
 * Les photos elles-mêmes restent dans la médiathèque. Les mots-clés et dossiers photo sont CONSERVÉS (ce sont des données sur vos
 * photos, réutilisables si l'extension est réinstallée). Pour les supprimer aussi,
 * ajoutez dans wp-config.php : define( 'MESGALERIES_DELETE_TAGS', true );
 *
 * @package MesGaleries
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Nettoie un site.
 */
function mesgaleries_uninstall_site() {
	global $wpdb;

	// Tâches programmées de préparation des miniatures.
	wp_unschedule_hook( 'mesgaleries_warm' );
	wp_unschedule_hook( 'mesgalleries_warm' ); // Ancien nom de l'extension.

	delete_transient( 'mesgaleries_usage' );
	delete_site_transient( 'mesgaleries_github_release' );
	delete_transient( 'mesgalleries_usage' ); // Ancien nom de l'extension.
	delete_site_transient( 'mesgalleries_github_release' );

	// Galeries.
	$ids = get_posts(
		array(
			'post_type'      => 'mg_gallery',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}

	// Métadonnées posées sur les médias.
	delete_post_meta_by_key( '_mg_thumbs' );
	delete_post_meta_by_key( '_mg_url' );
	delete_post_meta_by_key( '_mg_import_src' );
	delete_post_meta_by_key( '_mg_gmedia_id' );
	delete_post_meta_by_key( '_mg_ngg_id' );
	delete_post_meta_by_key( '_mg_hash' );

	// Miniatures générées.
	$uploads = wp_upload_dir( null, false );
	$base    = realpath( $uploads['basedir'] );
	$dir     = realpath( trailingslashit( $uploads['basedir'] ) . 'mesgalleries' ); // Dossier hérité de l'ancien nom.
	if ( $base && $dir && 0 === strpos( $dir, $base . DIRECTORY_SEPARATOR ) && is_dir( $dir ) ) {
		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	// Mots-clés photo (optionnel).
	if ( defined( 'MESGALERIES_DELETE_TAGS' ) && MESGALERIES_DELETE_TAGS ) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$tt_ids = $wpdb->get_col( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy IN (%s, %s)", 'mg_media_tag', 'mg_media_folder' ) );
		foreach ( $tt_ids as $tt_id ) {
			$tt_id   = (int) $tt_id;
			$term_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", $tt_id ) );
			$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => $tt_id ), array( '%d' ) );
			$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => $tt_id ), array( '%d' ) );
			$still_used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $term_id ) );
			if ( ! $still_used ) {
				$wpdb->delete( $wpdb->termmeta, array( 'term_id' => $term_id ), array( '%d' ) );
				$wpdb->delete( $wpdb->terms, array( 'term_id' => $term_id ), array( '%d' ) );
			}
		}
		// phpcs:enable
		clean_taxonomy_cache( 'mg_media_tag' );
		clean_taxonomy_cache( 'mg_media_folder' );
		delete_post_meta_by_key( '_mg_in_library' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
		switch_to_blog( $site_id );
		mesgaleries_uninstall_site();
		restore_current_blog();
	}
} else {
	mesgaleries_uninstall_site();
}
