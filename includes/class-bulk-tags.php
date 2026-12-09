<?php
/**
 * Ajout / retrait de mots-clés photo sur plusieurs médias à la fois.
 *
 * - Médiathèque en mode liste : actions groupées « Ajouter / Retirer des mots-clés photo ».
 * - Médiathèque en mode grille : panneau affiché pendant la « Sélection multiple ».
 *
 * @package MesGaleries
 */

namespace MesGaleries;

defined( 'ABSPATH' ) || exit;

/**
 * Mots-clés en masse.
 */
class BulkTags {

	const NONCE   = 'mesgaleries_bulk_tags';
	const MAX_IDS = 1000;

	/**
	 * Hooks (admin).
	 */
	public function __construct() {
		add_filter( 'bulk_actions-upload', array( $this, 'actions' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_filter( 'removable_query_args', array( $this, 'removable' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_mesgaleries_bulk_tags', array( $this, 'ajax' ) );
	}

	/**
	 * L'utilisateur peut-il attribuer des mots-clés photo ?
	 */
	public static function can(): bool {
		$tax = get_taxonomy( PostTypes::TAG );
		return $tax && current_user_can( 'upload_files' ) && current_user_can( $tax->cap->assign_terms );
	}

	/**
	 * Découpe « montagne, Alpes, été » en noms propres et uniques.
	 *
	 * @param string $raw Saisie.
	 * @return string[]
	 */
	public static function parse_names( string $raw ): array {
		$out = array();
		foreach ( explode( ',', $raw ) as $name ) {
			$name = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( $name ) ) );
			// Apostrophe doublée par d'anciennes extensions (échappement SQL) : « Steent''je » → « Steent'je ».
			$name = preg_replace( "/'{2,}/", "'", $name );
			$name = mb_substr( $name, 0, 100 );
			if ( '' !== $name ) {
				$out[ Settings::lower( $name ) ] = $name;
			}
		}
		return array_slice( array_values( $out ), 0, 50 );
	}

	/**
	 * Applique l'opération ; ignore les médias non modifiables.
	 *
	 * @param int[]    $ids   Médias.
	 * @param string[] $names Mots-clés.
	 * @param string   $op    add|remove.
	 * @return int Nombre de médias modifiés.
	 */
	public static function apply( array $ids, array $names, string $op ): int {
		if ( ! $names ) {
			return 0;
		}
		// Photos que l'utilisateur peut modifier ; sans aucune, on ne crée pas de mot-clé.
		$targets = array();
		foreach ( array_slice( array_unique( array_map( 'absint', $ids ) ), 0, self::MAX_IDS ) as $id ) {
			if ( $id && 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ) {
				$targets[] = $id;
			}
		}
		$tax = get_taxonomy( PostTypes::TAG );
		if ( ! $targets || ! $tax || ! current_user_can( $tax->cap->assign_terms ) ) {
			return 0;
		}
		$term_ids = array();
		foreach ( $names as $name ) {
			$term = term_exists( $name, PostTypes::TAG );
			if ( ! $term && 'add' === $op ) {
				$term = wp_insert_term( $name, PostTypes::TAG );
			}
			if ( $term && ! is_wp_error( $term ) ) {
				$term_ids[] = (int) ( is_array( $term ) ? $term['term_id'] : $term );
			}
		}
		if ( ! $term_ids ) {
			return 0;
		}
		$done = 0;
		foreach ( $targets as $id ) {
			$res = 'remove' === $op
				? wp_remove_object_terms( $id, $term_ids, PostTypes::TAG )
				: wp_set_object_terms( $id, $term_ids, PostTypes::TAG, true );
			if ( ! is_wp_error( $res ) ) {
				clean_post_cache( $id );
				++$done;
			}
		}
		return $done;
	}

	/* ---------------------------------------------------------------------
	 * Mode liste
	 * ------------------------------------------------------------------ */

	/**
	 * Ajoute les actions groupées.
	 *
	 * @param array $actions Actions.
	 */
	public function actions( $actions ) {
		if ( Library::can() ) {
			$actions['mg_add_library'] = __( 'Ajouter à la photothèque', 'mesgaleries' );
		}
		if ( self::can() ) {
			$actions['mg_add_tags']    = __( 'Ajouter des mots-clés photo', 'mesgaleries' );
			$actions['mg_remove_tags'] = __( 'Retirer des mots-clés photo', 'mesgaleries' );
		}
		return $actions;
	}

	/**
	 * Traite l'action (WordPress a déjà vérifié le jeton « bulk-media »).
	 *
	 * @param string $redirect URL de retour.
	 * @param string $action   Action.
	 * @param int[]  $ids      Médias.
	 */
	public function handle( $redirect, $action, $ids ) {
		if ( ! in_array( $action, array( 'mg_add_tags', 'mg_remove_tags', 'mg_add_library' ), true ) ) {
			return $redirect;
		}
		check_admin_referer( 'bulk-media' );
		$redirect = remove_query_arg( array( 'mg_tagged', 'mg_tag_op', 'mg_tag_err' ), $redirect );
		if ( 'mg_add_library' === $action ) {
			return add_query_arg(
				array(
					'mg_tagged' => Library::can() ? Library::add( (array) $ids ) : 0,
					'mg_tag_op' => 'library',
				),
				$redirect
			);
		}
		if ( ! self::can() ) {
			return add_query_arg( 'mg_tag_err', 'cap', $redirect );
		}
		$raw = '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nettoyé par parse_names().
		$posted = isset( $_REQUEST['mg_bulk_tags'] ) ? (array) wp_unslash( $_REQUEST['mg_bulk_tags'] ) : array();
		foreach ( $posted as $value ) {
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$raw = $value;
				break;
			}
		}
		$names = self::parse_names( $raw );
		if ( ! $names ) {
			return add_query_arg( 'mg_tag_err', 'empty', $redirect );
		}
		$op    = 'mg_remove_tags' === $action ? 'remove' : 'add';
		$count = self::apply( (array) $ids, $names, $op );
		return add_query_arg(
			array(
				'mg_tagged' => $count,
				'mg_tag_op' => $op,
			),
			$redirect
		);
	}

	/**
	 * Message de confirmation.
	 */
	public function notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'upload' !== $screen->id ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- affichage seulement.
		if ( isset( $_GET['mg_tag_err'] ) ) {
			$msg = 'empty' === $_GET['mg_tag_err']
				? __( 'Saisissez au moins un mot-clé dans le champ à côté de l’action.', 'mesgaleries' )
				: __( 'Vous n’avez pas le droit de modifier les mots-clés.', 'mesgaleries' );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		} elseif ( isset( $_GET['mg_tagged'] ) ) {
			$n   = absint( $_GET['mg_tagged'] );
			$op  = isset( $_GET['mg_tag_op'] ) ? sanitize_key( $_GET['mg_tag_op'] ) : '';
			$msg = 'library' === $op
				/* translators: %d: nombre de médias */
				? sprintf( _n( '%d média ajouté à la photothèque.', '%d médias ajoutés à la photothèque.', $n, 'mesgaleries' ), $n )
				: ( 'remove' === $op
				/* translators: %d: nombre de médias */
				? sprintf( _n( 'Mots-clés retirés de %d média.', 'Mots-clés retirés de %d médias.', $n, 'mesgaleries' ), $n )
				/* translators: %d: nombre de médias */
				: sprintf( _n( 'Mots-clés ajoutés à %d média.', 'Mots-clés ajoutés à %d médias.', $n, 'mesgaleries' ), $n ) );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
		// phpcs:enable
	}

	/**
	 * Paramètres d'URL à nettoyer après affichage.
	 *
	 * @param array $args Paramètres.
	 */
	public function removable( $args ) {
		return array_merge( $args, array( 'mg_tagged', 'mg_tag_op', 'mg_tag_err' ) );
	}

	/* ---------------------------------------------------------------------
	 * Mode grille + scripts
	 * ------------------------------------------------------------------ */

	/**
	 * Scripts de la médiathèque.
	 *
	 * @param string $hook Écran.
	 */
	public function assets( $hook ) {
		if ( 'upload.php' !== $hook || ! self::can() ) {
			return;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => PostTypes::TAG,
				'hide_empty' => false,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => 500,
				'fields'     => 'names',
			)
		);
		wp_enqueue_style( 'mesgaleries-media', MESGALERIES_URL . 'assets/css/media-bulk.css', array(), MESGALERIES_VERSION );
		wp_enqueue_script( 'mesgaleries-media', MESGALERIES_URL . 'assets/js/media-bulk.js', array( 'jquery', 'jquery-ui-autocomplete' ), MESGALERIES_VERSION, true );
		wp_localize_script(
			'mesgaleries-media',
			'MesGaleriesBulk',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'terms'   => is_wp_error( $terms ) ? array() : array_values( $terms ),
				'manage'  => admin_url( 'edit-tags.php?taxonomy=' . PostTypes::TAG . '&post_type=attachment' ),
				'i18n'    => array(
					'placeholder' => __( 'Mots-clés photo (séparés par des virgules)', 'mesgaleries' ),
					'label'       => __( 'Mots-clés photo', 'mesgaleries' ),
					'add'         => __( 'Ajouter', 'mesgaleries' ),
					'remove'      => __( 'Retirer', 'mesgaleries' ),
					/* translators: %d: nombre de médias */
					'selected'    => __( '%d média(s) sélectionné(s)', 'mesgaleries' ),
					'noSelection' => __( 'Sélectionnez des images dans la grille.', 'mesgaleries' ),
					'noTags'      => __( 'Saisissez au moins un mot-clé.', 'mesgaleries' ),
					'working'     => __( 'Enregistrement…', 'mesgaleries' ),
					/* translators: %d: nombre de médias */
					'added'       => __( 'Mots-clés ajoutés à %d média(s).', 'mesgaleries' ),
					/* translators: %d: nombre de médias */
					'removed'     => __( 'Mots-clés retirés de %d média(s).', 'mesgaleries' ),
					'error'       => __( 'Une erreur est survenue.', 'mesgaleries' ),
					'manageLink'  => __( 'Gérer les mots-clés', 'mesgaleries' ),
					'addLibrary'  => __( 'Ajouter à la photothèque', 'mesgaleries' ),
					/* translators: %d: nombre de médias */
					'libraryDone' => __( '%d média(s) ajouté(s) à la photothèque.', 'mesgaleries' ),
				),
			)
		);
	}

	/**
	 * AJAX (mode grille).
	 */
	public function ajax() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! self::can() ) {
			wp_send_json_error( array( 'message' => __( 'Action non autorisée.', 'mesgaleries' ) ), 403 );
		}
		$ids   = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$names = self::parse_names( isset( $_POST['tags'] ) && is_string( $_POST['tags'] ) ? sanitize_text_field( wp_unslash( $_POST['tags'] ) ) : '' );
		$op    = isset( $_POST['op'] ) && in_array( $_POST['op'], array( 'remove', 'library' ), true ) ? sanitize_key( $_POST['op'] ) : 'add';
		if ( 'library' === $op && $ids ) {
			wp_send_json_success( array( 'count' => Library::add( $ids ) ) );
		}
		if ( ! $ids || ! $names ) {
			wp_send_json_error( array( 'message' => __( 'Sélection ou mots-clés manquants.', 'mesgaleries' ) ), 400 );
		}
		wp_send_json_success( array( 'count' => self::apply( $ids, $names, $op ) ) );
	}
}
