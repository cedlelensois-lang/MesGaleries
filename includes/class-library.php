<?php
/**
 * Photothèque : vos photos de galeries, rangées en dossiers, dans lesquelles
 * vous piochez pour composer les galeries.
 *
 * Les photos restent des médias WordPress (visibles aussi dans la médiathèque).
 * L'appartenance à la photothèque est une simple métadonnée ; les dossiers sont
 * une taxonomie hiérarchique (mg_media_folder).
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Photothèque.
 */
class Library {

	const META     = '_mg_in_library';
	const NONCE    = 'mesgalleries_library';
	const PAGE     = 'mesgalleries-library';
	const PER_PAGE = 60;

	/**
	 * Cache des dossiers créés pendant la requête.
	 *
	 * @var array<string,int>
	 */
	private static $folder_cache = array();

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'page_assets' ) );
		foreach ( array( 'query', 'folders', 'folder_save', 'action', 'upload' ) as $action ) {
			add_action( 'wp_ajax_mesgalleries_lib_' . $action, array( $this, 'ajax_' . $action ) );
		}
	}

	/**
	 * Droit d'utiliser la photothèque.
	 */
	public static function can(): bool {
		return current_user_can( 'upload_files' );
	}

	/* ---------------------------------------------------------------------
	 * Fonctions utilitaires (utilisées aussi par l'import et la médiathèque)
	 * ------------------------------------------------------------------ */

	/**
	 * Ajoute des médias à la photothèque.
	 *
	 * @param int[] $ids Médias.
	 */
	public static function add( array $ids ): int {
		$n = 0;
		foreach ( self::editable_images( $ids ) as $id ) {
			update_post_meta( $id, self::META, '1' );
			++$n;
		}
		return $n;
	}

	/**
	 * Retire des médias de la photothèque (le fichier n'est pas supprimé).
	 *
	 * @param int[] $ids Médias.
	 */
	public static function remove( array $ids ): int {
		$n = 0;
		foreach ( self::editable_images( $ids ) as $id ) {
			delete_post_meta( $id, self::META );
			wp_set_object_terms( $id, array(), PostTypes::FOLDER );
			++$n;
		}
		return $n;
	}

	/**
	 * Range des médias dans un dossier (0 = aucun dossier).
	 *
	 * @param int[] $ids    Médias.
	 * @param int   $folder Dossier.
	 */
	public static function move( array $ids, int $folder ): int {
		if ( $folder && ! term_exists( $folder, PostTypes::FOLDER ) ) {
			return 0;
		}
		$n = 0;
		foreach ( self::editable_images( $ids ) as $id ) {
			wp_set_object_terms( $id, $folder ? array( $folder ) : array(), PostTypes::FOLDER );
			update_post_meta( $id, self::META, '1' );
			++$n;
		}
		return $n;
	}

	/**
	 * Filtre une liste d'IDs : images que l'utilisateur peut modifier.
	 *
	 * @param int[] $ids IDs bruts.
	 * @return int[]
	 */
	public static function editable_images( array $ids ): array {
		$out = array();
		foreach ( array_slice( array_unique( array_map( 'absint', $ids ) ), 0, 2000 ) as $id ) {
			if ( $id && 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id ) && current_user_can( 'edit_post', $id ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Retrouve ou crée un chemin de dossiers (ex. array( 'Voyages', 'Alpes' )).
	 *
	 * @param string[] $names  Noms, du plus haut au plus bas.
	 * @param int      $parent Dossier de départ.
	 * @return int Dossier final.
	 */
	public static function folder_path( array $names, int $parent = 0 ): int {
		foreach ( $names as $name ) {
			$name = trim( sanitize_text_field( $name ) );
			if ( '' === $name ) {
				continue;
			}
			$key = $parent . '/' . Settings::lower( $name );
			if ( isset( self::$folder_cache[ $key ] ) ) {
				$parent = self::$folder_cache[ $key ];
				continue;
			}
			$found = term_exists( $name, PostTypes::FOLDER, $parent );
			if ( ! $found ) {
				$found = wp_insert_term( $name, PostTypes::FOLDER, array( 'parent' => $parent ) );
				if ( is_wp_error( $found ) ) {
					$existing = $found->get_error_data( 'term_exists' );
					$found    = $existing ? array( 'term_id' => (int) $existing ) : null;
				}
			}
			if ( ! $found ) {
				break;
			}
			$parent                      = (int) $found['term_id'];
			self::$folder_cache[ $key ] = $parent;
		}
		return $parent;
	}

	/**
	 * Données d'un média pour l'interface.
	 *
	 * @param int $id Média.
	 */
	public static function item( int $id ): ?array {
		$thumb = wp_get_attachment_image_src( $id, 'medium' );
		if ( ! $thumb ) {
			return null;
		}
		$tags    = get_the_terms( $id, PostTypes::TAG );
		$folders = get_the_terms( $id, PostTypes::FOLDER );
		$small   = wp_get_attachment_image_src( $id, 'thumbnail' );
		return array(
			'id'        => $id,
			'title'     => get_the_title( $id ),
			'thumb'     => $thumb[0],
			'small'     => $small ? $small[0] : $thumb[0],
			'tags'      => is_array( $tags ) ? wp_list_pluck( $tags, 'name' ) : array(),
			'folder'    => is_array( $folders ) && $folders ? (int) $folders[0]->term_id : 0,
			'inLibrary' => '1' === get_post_meta( $id, self::META, true ),
			'editUrl'   => current_user_can( 'edit_post', $id ) ? get_edit_post_link( $id, 'raw' ) : '',
		);
	}

	/* ---------------------------------------------------------------------
	 * Interface
	 * ------------------------------------------------------------------ */

	/**
	 * Menu.
	 */
	public function menu() {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::GALLERY,
			__( 'Photothèque', 'mesgalleries' ),
			__( 'Photothèque', 'mesgalleries' ),
			'upload_files',
			self::PAGE,
			array( $this, 'page' ),
			1
		);
	}

	/**
	 * Ressources de la page.
	 *
	 * @param string $hook Écran.
	 */
	public function page_assets( $hook ) {
		if ( PostTypes::GALLERY . '_page_' . self::PAGE === $hook ) {
			self::enqueue_app();
		}
	}

	/**
	 * Charge l'application Photothèque (page et sélecteur de l'écran galerie).
	 */
	public static function enqueue_app() {
		if ( ! self::can() ) {
			return;
		}
		wp_enqueue_style( 'mesgalleries-library', MESGALLERIES_URL . 'assets/css/library.css', array(), MESGALLERIES_VERSION );
		wp_enqueue_script( 'mesgalleries-library', MESGALLERIES_URL . 'assets/js/library.js', array( 'jquery' ), MESGALLERIES_VERSION, true );

		$galleries = array();
		foreach ( get_posts(
			array(
				'post_type'      => PostTypes::GALLERY,
				'post_status'    => array( 'publish', 'draft', 'private', 'future', 'pending' ),
				'posts_per_page' => 300,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		) as $g ) {
			if ( current_user_can( 'edit_post', $g->ID ) ) {
				$galleries[] = array(
					'id'    => $g->ID,
					'title' => '' !== $g->post_title ? $g->post_title : '#' . $g->ID,
				);
			}
		}
		$type = get_post_type_object( PostTypes::GALLERY );

		wp_localize_script(
			'mesgalleries-library',
			'MesGalleriesLibrary',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( self::NONCE ),
				'exportUrl'     => admin_url( 'admin-post.php' ),
				'exportNonce'   => wp_create_nonce( Export::NONCE ),
				'galleries'     => $galleries,
				'canCreate'     => $type && current_user_can( $type->cap->create_posts ),
				'canFolders'    => current_user_can( 'upload_files' ),
				'canDelFolders' => current_user_can( 'edit_others_posts' ),
				'canTags'       => BulkTags::can(),
				'maxUpload'     => (int) wp_max_upload_size(),
				'i18n'          => array(
					'folders'        => __( 'Dossiers', 'mesgalleries' ),
					'allPhotos'      => __( 'Toutes les photos', 'mesgalleries' ),
					'unfiled'        => __( 'Sans dossier', 'mesgalleries' ),
					'newFolder'      => __( 'Nouveau dossier', 'mesgalleries' ),
					'newFolderIn'    => __( 'Nom du nouveau dossier (créé dans « %s ») :', 'mesgalleries' ),
					'newFolderRoot'  => __( 'Nom du nouveau dossier :', 'mesgalleries' ),
					'rename'         => __( 'Renommer', 'mesgalleries' ),
					'renamePrompt'   => __( 'Nouveau nom du dossier :', 'mesgalleries' ),
					'delete'         => __( 'Supprimer', 'mesgalleries' ),
					'deleteConfirm'  => __( 'Supprimer le dossier « %s » ? Les photos ne sont pas supprimées : elles passent dans le dossier parent ou « Sans dossier ».', 'mesgalleries' ),
					'scopeLibrary'   => __( 'Photothèque', 'mesgalleries' ),
					'scopeAll'       => __( 'Toute la médiathèque', 'mesgalleries' ),
					'search'         => __( 'Rechercher…', 'mesgalleries' ),
					'allTags'        => __( 'Tous les mots-clés', 'mesgalleries' ),
					'untagged'       => __( 'Sans mot-clé', 'mesgalleries' ),
					'orderNew'       => __( 'Plus récentes', 'mesgalleries' ),
					'orderOld'       => __( 'Plus anciennes', 'mesgalleries' ),
					'orderTitle'     => __( 'Titre A→Z', 'mesgalleries' ),
					'upload'         => __( 'Ajouter des photos', 'mesgalleries' ),
					'drop'           => __( 'Déposez vos images ici pour les ajouter', 'mesgalleries' ),
					'dropIn'         => __( 'dans « %s »', 'mesgalleries' ),
					'tooBig'         => __( 'Fichier trop volumineux', 'mesgalleries' ),
					'notImage'       => __( 'Ce n’est pas une image', 'mesgalleries' ),
					'uploading'      => __( 'Envoi…', 'mesgalleries' ),
					'uploaded'       => __( 'Ajoutée', 'mesgalleries' ),
					'total'          => __( '%d photo(s)', 'mesgalleries' ),
					'empty'          => __( 'Aucune photo ici. Ajoutez-en avec le bouton « Ajouter des photos » ou en les glissant dans cette zone.', 'mesgalleries' ),
					'emptyFilter'    => __( 'Aucune photo ne correspond à ces filtres.', 'mesgalleries' ),
					'more'           => __( 'Charger plus', 'mesgalleries' ),
					'loading'        => __( 'Chargement…', 'mesgalleries' ),
					'error'          => __( 'Une erreur est survenue.', 'mesgalleries' ),
					'selected'       => __( '%d sélectionnée(s)', 'mesgalleries' ),
					'selectAll'      => __( 'Tout sélectionner', 'mesgalleries' ),
					'clear'          => __( 'Désélectionner', 'mesgalleries' ),
					'toGallery'      => __( 'Ajouter à la galerie…', 'mesgalleries' ),
					'add'            => __( 'Ajouter', 'mesgalleries' ),
					'newGallery'     => __( 'Nouvelle galerie avec la sélection', 'mesgalleries' ),
					'newGalleryName' => __( 'Titre de la nouvelle galerie :', 'mesgalleries' ),
					'moveTo'         => __( 'Déplacer vers…', 'mesgalleries' ),
					'tagsPh'         => __( 'mots-clés, séparés par des virgules', 'mesgalleries' ),
					'addTags'        => __( '+ Mots-clés', 'mesgalleries' ),
					'removeTags'     => __( '− Mots-clés', 'mesgalleries' ),
					'addLibrary'     => __( 'Ajouter à la photothèque', 'mesgalleries' ),
					'removeLibrary'  => __( 'Retirer de la photothèque', 'mesgalleries' ),
					'removeConfirm'  => __( 'Retirer ces photos de la photothèque ? Elles restent dans la médiathèque et dans les galeries.', 'mesgalleries' ),
					'export'         => __( 'Exporter (ZIP)', 'mesgalleries' ),
					'outside'        => __( 'Hors photothèque', 'mesgalleries' ),
					'edit'           => __( 'Modifier le média', 'mesgalleries' ),
					'pickAdd'        => __( 'Ajouter %d photo(s) à la galerie', 'mesgalleries' ),
					'cancel'         => __( 'Annuler', 'mesgalleries' ),
					'done'           => __( 'C’est fait.', 'mesgalleries' ),
					'dragHint'       => __( 'Astuce : glissez des photos sur un dossier pour les y ranger.', 'mesgalleries' ),
				),
			)
		);
	}

	/**
	 * Page Photothèque.
	 */
	public function page() {
		if ( ! self::can() ) {
			wp_die( esc_html__( 'Vous n’avez pas l’autorisation d’accéder à cette page.', 'mesgalleries' ) );
		}
		echo '<div class="wrap mg-library-wrap"><h1>' . esc_html__( 'Photothèque', 'mesgalleries' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Rangez ici vos photos, puis sélectionnez-les pour composer vos galeries. Elles restent aussi visibles dans la médiathèque WordPress.', 'mesgalleries' ) . '</p>';
		echo '<div id="mg-library-app" class="mg-library-app"></div>';
		echo '<noscript><p>' . esc_html__( 'La photothèque nécessite JavaScript.', 'mesgalleries' ) . '</p></noscript></div>';
	}

	/* ---------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------ */

	/**
	 * Contrôle commun.
	 */
	private function check() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! self::can() ) {
			wp_send_json_error( array( 'message' => __( 'Action non autorisée.', 'mesgalleries' ) ), 403 );
		}
	}

	/**
	 * Paramètre texte.
	 *
	 * @param string $key Clé.
	 */
	private static function param( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- vérifié dans check().
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * Liste d'IDs postée.
	 */
	private static function ids(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- vérifié dans check().
		return isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
	}

	/**
	 * Photos d'une vue (dossier, filtres, page).
	 */
	public function ajax_query() {
		$this->check();
		$folder = (int) self::param( 'folder' );
		$tag    = (int) self::param( 'tag' );
		$page   = max( 1, absint( self::param( 'page' ) ) );
		$order  = self::param( 'order' );
		$search = self::param( 's' );

		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'posts_per_page' => self::PER_PAGE,
			'paged'          => $page,
			'orderby'        => 'title_asc' === $order ? 'title' : 'date',
			'order'          => in_array( $order, array( 'title_asc', 'date_asc' ), true ) ? 'ASC' : 'DESC',
		);
		if ( '' !== $search ) {
			$args['s'] = mb_substr( $search, 0, 100 );
		}
		if ( 'all' !== self::param( 'scope' ) ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => self::META,
					'value' => '1',
				),
			);
		}
		$tax = array();
		if ( $folder > 0 ) {
			$tax[] = array(
				'taxonomy'         => PostTypes::FOLDER,
				'terms'            => array( $folder ),
				'include_children' => false,
			);
		} elseif ( -1 === $folder ) {
			$tax[] = array(
				'taxonomy' => PostTypes::FOLDER,
				'operator' => 'NOT EXISTS',
			);
		}
		if ( $tag > 0 ) {
			$tax[] = array(
				'taxonomy' => PostTypes::TAG,
				'terms'    => array( $tag ),
			);
		} elseif ( -1 === $tag ) {
			$tax[] = array(
				'taxonomy' => PostTypes::TAG,
				'operator' => 'NOT EXISTS',
			);
		}
		if ( $tax ) {
			$args['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		$q     = new \WP_Query( $args );
		$items = array();
		foreach ( $q->posts as $post ) {
			$item = self::item( (int) $post->ID );
			if ( $item ) {
				$items[] = $item;
			}
		}
		wp_send_json_success(
			array(
				'items' => $items,
				'total' => (int) $q->found_posts,
				'pages' => (int) $q->max_num_pages,
				'page'  => $page,
			)
		);
	}

	/**
	 * Arbre des dossiers, mots-clés et compteurs.
	 */
	public function ajax_folders() {
		$this->check();
		$terms   = get_terms(
			array(
				'taxonomy'   => PostTypes::FOLDER,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		$folders = array();
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				$folders[] = array(
					'id'     => (int) $t->term_id,
					'name'   => $t->name,
					'parent' => (int) $t->parent,
					'count'  => (int) $t->count,
				);
			}
		}
		$tags = get_terms(
			array(
				'taxonomy'   => PostTypes::TAG,
				'hide_empty' => false,
				'orderby'    => 'name',
				'number'     => 1000,
			)
		);
		$tag_list = array();
		if ( ! is_wp_error( $tags ) ) {
			foreach ( $tags as $t ) {
				$tag_list[] = array(
					'id'    => (int) $t->term_id,
					'name'  => $t->name,
					'count' => (int) $t->count,
				);
			}
		}

		$count = static function ( array $extra ) {
			$q = new \WP_Query(
				array_merge(
					array(
						'post_type'      => 'attachment',
						'post_status'    => 'inherit',
						'post_mime_type' => 'image',
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
							array(
								'key'   => self::META,
								'value' => '1',
							),
						),
					),
					$extra
				)
			);
			return (int) $q->found_posts;
		};

		wp_send_json_success(
			array(
				'folders' => $folders,
				'tags'    => $tag_list,
				'total'   => $count( array() ),
				'unfiled' => $count(
					array(
						'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
							array(
								'taxonomy' => PostTypes::FOLDER,
								'operator' => 'NOT EXISTS',
							),
						),
					)
				),
			)
		);
	}

	/**
	 * Créer, renommer ou supprimer un dossier.
	 */
	public function ajax_folder_save() {
		$this->check();
		$op   = self::param( 'op' );
		$id   = absint( self::param( 'id' ) );
		$name = mb_substr( trim( self::param( 'name' ) ), 0, 100 );
		$tax  = get_taxonomy( PostTypes::FOLDER );

		if ( 'create' === $op ) {
			if ( ! current_user_can( $tax->cap->edit_terms ) || '' === $name ) {
				wp_send_json_error( array( 'message' => __( 'Nom manquant ou action non autorisée.', 'mesgalleries' ) ), 400 );
			}
			$parent = absint( self::param( 'parent' ) );
			if ( $parent && ! term_exists( $parent, PostTypes::FOLDER ) ) {
				$parent = 0;
			}
			$res = wp_insert_term( $name, PostTypes::FOLDER, array( 'parent' => $parent ) );
		} elseif ( 'rename' === $op ) {
			if ( ! current_user_can( $tax->cap->edit_terms ) || '' === $name || ! term_exists( $id, PostTypes::FOLDER ) ) {
				wp_send_json_error( array( 'message' => __( 'Action non autorisée.', 'mesgalleries' ) ), 400 );
			}
			$res = wp_update_term( $id, PostTypes::FOLDER, array( 'name' => $name ) );
		} elseif ( 'delete' === $op ) {
			if ( ! current_user_can( $tax->cap->delete_terms ) || ! term_exists( $id, PostTypes::FOLDER ) ) {
				wp_send_json_error( array( 'message' => __( 'Action non autorisée.', 'mesgalleries' ) ), 403 );
			}
			$res = wp_delete_term( $id, PostTypes::FOLDER );
		} else {
			wp_send_json_error( array( 'message' => __( 'Action inconnue.', 'mesgalleries' ) ), 400 );
		}

		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'id' => is_array( $res ) ? (int) $res['term_id'] : $id ) );
	}

	/**
	 * Actions groupées sur une sélection.
	 */
	public function ajax_action() {
		$this->check();
		$ids = self::ids();
		$op  = self::param( 'op' );
		if ( ! $ids ) {
			wp_send_json_error( array( 'message' => __( 'Aucune photo sélectionnée.', 'mesgalleries' ) ), 400 );
		}

		switch ( $op ) {
			case 'add_library':
				$n = self::add( $ids );
				break;

			case 'remove_library':
				$n = self::remove( $ids );
				break;

			case 'move':
				$n = self::move( $ids, absint( self::param( 'folder' ) ) );
				break;

			case 'add_tags':
			case 'remove_tags':
				if ( ! BulkTags::can() ) {
					wp_send_json_error( array( 'message' => __( 'Action non autorisée.', 'mesgalleries' ) ), 403 );
				}
				$names = BulkTags::parse_names( self::param( 'tags' ) );
				if ( ! $names ) {
					wp_send_json_error( array( 'message' => __( 'Saisissez au moins un mot-clé.', 'mesgalleries' ) ), 400 );
				}
				$n = BulkTags::apply( $ids, $names, 'add_tags' === $op ? 'add' : 'remove' );
				break;

			case 'add_to_gallery':
				$gallery = absint( self::param( 'gallery' ) );
				if ( ! $gallery || PostTypes::GALLERY !== get_post_type( $gallery ) || ! current_user_can( 'edit_post', $gallery ) ) {
					wp_send_json_error( array( 'message' => __( 'Galerie introuvable ou non autorisée.', 'mesgalleries' ) ), 403 );
				}
				$valid = Source::sanitize_items( $ids );
				$items = array_values( array_unique( array_merge( Source::items( $gallery ), $valid ) ) );
				update_post_meta( $gallery, Source::META_ITEMS, $items );
				$n       = count( $valid );
				$message = 'tags' === Source::get( $gallery )['mode']
					? __( 'Photos ajoutées à la sélection manuelle. Attention : cette galerie est réglée sur « Par mots-clés » ; passez-la en « Sélection manuelle » pour les afficher.', 'mesgalleries' )
					: '';
				wp_send_json_success(
					array(
						'count'   => $n,
						'message' => $message,
						'editUrl' => get_edit_post_link( $gallery, 'raw' ),
					)
				);
				break;

			case 'new_gallery':
				$type = get_post_type_object( PostTypes::GALLERY );
				if ( ! $type || ! current_user_can( $type->cap->create_posts ) ) {
					wp_send_json_error( array( 'message' => __( 'Action non autorisée.', 'mesgalleries' ) ), 403 );
				}
				$title = self::param( 'title' );
				$id    = wp_insert_post(
					array(
						'post_type'   => PostTypes::GALLERY,
						'post_status' => 'draft',
						'post_title'  => '' !== $title ? $title : __( 'Nouvelle galerie', 'mesgalleries' ),
					),
					true
				);
				if ( is_wp_error( $id ) ) {
					wp_send_json_error( array( 'message' => $id->get_error_message() ), 400 );
				}
				$valid = Source::sanitize_items( $ids );
				update_post_meta( $id, Source::META_ITEMS, $valid );
				wp_send_json_success(
					array(
						'count'   => count( $valid ),
						'editUrl' => get_edit_post_link( $id, 'raw' ),
					)
				);
				break;

			default:
				wp_send_json_error( array( 'message' => __( 'Action inconnue.', 'mesgalleries' ) ), 400 );
		}

		wp_send_json_success( array( 'count' => $n ) );
	}

	/**
	 * Téléversement d'une image directement dans la photothèque.
	 */
	public function ajax_upload() {
		$this->check();
		if ( empty( $_FILES['file'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Aucun fichier reçu.', 'mesgalleries' ) ), 400 );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Contrôle du type par WordPress (extension + contenu réel).
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}
		try {
			$id = media_handle_upload( 'file', 0, array(), array( 'test_form' => false ) );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => __( 'Le serveur n’a pas pu traiter cette image (trop lourde ?).', 'mesgalleries' ) ), 500 );
		}
		if ( is_wp_error( $id ) ) {
			wp_send_json_error( array( 'message' => $id->get_error_message() ), 400 );
		}
		if ( ! wp_attachment_is_image( $id ) ) {
			wp_delete_attachment( $id, true );
			wp_send_json_error( array( 'message' => __( 'Seules les images sont acceptées.', 'mesgalleries' ) ), 400 );
		}

		update_post_meta( $id, self::META, '1' );
		$folder = absint( self::param( 'folder' ) );
		if ( $folder && term_exists( $folder, PostTypes::FOLDER ) ) {
			wp_set_object_terms( $id, array( $folder ), PostTypes::FOLDER );
		}
		$tags = BulkTags::parse_names( self::param( 'tags' ) );
		if ( $tags && BulkTags::can() ) {
			BulkTags::apply( array( $id ), $tags, 'add' );
		}
		wp_send_json_success( array( 'item' => self::item( (int) $id ) ) );
	}
}
