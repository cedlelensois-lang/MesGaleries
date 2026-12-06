<?php
/**
 * Écran d'édition des galeries, colonnes de liste et requêtes AJAX.
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Administration.
 */
class Admin {

	const NONCE_AJAX = 'mesgalleries_admin';

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'add_meta_boxes_' . PostTypes::GALLERY, array( $this, 'meta_boxes' ) );
		add_action( 'save_post_' . PostTypes::GALLERY, array( $this, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'enter_title_here', array( $this, 'title_placeholder' ), 10, 2 );
		add_filter( 'post_updated_messages', array( $this, 'messages' ) );

		add_filter( 'manage_' . PostTypes::GALLERY . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . PostTypes::GALLERY . '_posts_custom_column', array( $this, 'column' ), 10, 2 );

		add_action( 'wp_ajax_mesgalleries_terms', array( $this, 'ajax_terms' ) );
		add_action( 'wp_ajax_mesgalleries_preview', array( $this, 'ajax_preview' ) );
		add_action( 'wp_ajax_mesgalleries_clear_cache', array( $this, 'ajax_clear_cache' ) );
		add_action( 'wp_ajax_mesgalleries_warm_cache', array( $this, 'ajax_warm_cache' ) );
	}

	/* ---------------------------------------------------------------------
	 * Ressources
	 * ------------------------------------------------------------------ */

	/**
	 * Scripts et styles de l'écran galerie.
	 */
	public function assets() {
		$screen = get_current_screen();
		if ( ! $screen || PostTypes::GALLERY !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'mesgalleries-admin', MESGALLERIES_URL . 'assets/css/admin.css', array(), MESGALLERIES_VERSION );
		if ( 'post' !== $screen->base ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		Library::enqueue_app();
		$code_editor = current_user_can( 'unfiltered_html' ) ? wp_enqueue_code_editor( array( 'type' => 'text/css' ) ) : false;

		wp_enqueue_script( 'mesgalleries-admin', MESGALLERIES_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable', 'wp-color-picker' ), MESGALLERIES_VERSION, true );
		wp_localize_script(
			'mesgalleries-admin',
			'MesGalleriesAdmin',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( self::NONCE_AJAX ),
				'codeEditor' => $code_editor ? $code_editor : null,
				'i18n'       => array(
					'mediaTitle'  => __( 'Ajouter des images à la galerie', 'mesgalleries' ),
					'mediaButton' => __( 'Ajouter à la galerie', 'mesgalleries' ),
					'remove'      => __( 'Retirer de la galerie', 'mesgalleries' ),
					'confirmAll'  => __( 'Retirer toutes les images de cette galerie ? (Les fichiers ne sont pas supprimés de la médiathèque.)', 'mesgalleries' ),
					'loading'     => __( 'Chargement…', 'mesgalleries' ),
					'error'       => __( 'Une erreur est survenue. Rechargez la page et réessayez.', 'mesgalleries' ),
					'noTerms'     => __( 'Cochez au moins un mot-clé à inclure.', 'mesgalleries' ),
					/* translators: %d: nombre d'images */
					'found'       => __( '%d image(s) correspondent actuellement.', 'mesgalleries' ),
					'copied'      => __( 'Copié !', 'mesgalleries' ),
					'pickTitle'   => __( 'Piocher dans la photothèque', 'mesgalleries' ),
					/* translators: 1: images traitées, 2: total */
					'warming'     => __( 'Préparation : %1$d / %2$d images…', 'mesgalleries' ),
					'warmDone'    => __( 'Miniatures prêtes.', 'mesgalleries' ),
					/* translators: 1: images analysées, 2: total */
					'dupesProgress' => __( 'Analyse : %1$d / %2$d images…', 'mesgalleries' ),
					'dupesNone'     => __( 'Aucun doublon trouvé.', 'mesgalleries' ),
					/* translators: %d: nombre de groupes */
					'dupesFound'    => __( '%d groupe(s) de doublons possibles. Gardez la meilleure version de chaque groupe.', 'mesgalleries' ),
					'dupesNoVisual' => __( 'La comparaison visuelle n’est pas disponible sur ce serveur (extension PHP GD absente) : seuls les fichiers identiques et les noms sont comparés.', 'mesgalleries' ),
					'identical'     => __( 'Fichiers identiques', 'mesgalleries' ),
					/* translators: %d: pourcentage */
					'similar'       => __( 'Photos ressemblantes (%d %%)', 'mesgalleries' ),
					'sameName'      => __( 'Noms de fichiers semblables', 'mesgalleries' ),
					'best'          => __( 'Meilleure qualité', 'mesgalleries' ),
					'removeFrom'    => __( 'Retirer de la galerie', 'mesgalleries' ),
					'removed'       => __( 'Retirée — pensez à enregistrer la galerie', 'mesgalleries' ),
					'editMedia'     => __( 'Ouvrir le média', 'mesgalleries' ),
					'notManual'     => __( 'Galerie automatique (mots-clés ou dossier) : pour écarter une photo, retirez-lui le mot-clé ou changez-la de dossier depuis la photothèque.', 'mesgalleries' ),
					'close'       => __( 'Fermer', 'mesgalleries' ),
				),
			)
		);
	}

	/**
	 * Texte d'invite du titre.
	 *
	 * @param string   $text Texte.
	 * @param \WP_Post $post Article.
	 */
	public function title_placeholder( $text, $post ) {
		return ( $post && PostTypes::GALLERY === $post->post_type ) ? __( 'Titre de la galerie', 'mesgalleries' ) : $text;
	}

	/**
	 * Messages après enregistrement.
	 *
	 * @param array $messages Messages.
	 */
	public function messages( $messages ) {
		$saved                                 = __( 'Galerie enregistrée.', 'mesgalleries' );
		$messages[ PostTypes::GALLERY ]        = array_fill( 0, 11, $saved );
		$messages[ PostTypes::GALLERY ][0]     = '';
		$messages[ PostTypes::GALLERY ][6]     = __( 'Galerie publiée.', 'mesgalleries' );
		$messages[ PostTypes::GALLERY ][10]    = __( 'Brouillon de galerie enregistré.', 'mesgalleries' );
		return $messages;
	}

	/* ---------------------------------------------------------------------
	 * Boîtes
	 * ------------------------------------------------------------------ */

	/**
	 * Déclare les boîtes.
	 */
	public function meta_boxes() {
		add_meta_box( 'mg-layout', __( 'Mise en page', 'mesgalleries' ), array( $this, 'box_layout' ), null, 'normal', 'high' );
		add_meta_box( 'mg-items', __( 'Images de la galerie', 'mesgalleries' ), array( $this, 'box_items' ), null, 'normal', 'high' );
		add_meta_box( 'mg-settings', __( 'Réglages de la galerie', 'mesgalleries' ), array( $this, 'box_settings' ), null, 'normal', 'default' );
		add_meta_box( 'mg-css', __( 'CSS personnalisé', 'mesgalleries' ), array( $this, 'box_css' ), null, 'normal', 'low' );
		add_meta_box( 'mg-shortcode', __( 'Code court', 'mesgalleries' ), array( $this, 'box_shortcode' ), null, 'side', 'high' );
		add_meta_box( 'mg-sort', __( 'Tri des images', 'mesgalleries' ), array( $this, 'box_sort' ), null, 'side', 'default' );
		add_meta_box( 'mg-cache', __( 'Miniatures', 'mesgalleries' ), array( $this, 'box_cache' ), null, 'side', 'low' );
	}

	/**
	 * Choix de la mise en page.
	 *
	 * @param \WP_Post $post Galerie.
	 */
	public function box_layout( $post ) {
		wp_nonce_field( 'mesgalleries_save_' . $post->ID, 'mesgalleries_nonce' );
		$s = Settings::get( $post->ID );
		echo '<div class="mg-layouts" role="radiogroup" aria-label="' . esc_attr__( 'Mise en page', 'mesgalleries' ) . '">';
		foreach ( Settings::layouts() as $key => $layout ) {
			$svg = '<svg viewBox="0 0 40 32" width="40" height="32" aria-hidden="true" focusable="false">';
			foreach ( $layout['rects'] as $r ) {
				$svg .= sprintf( '<rect x="%d" y="%d" width="%d" height="%d" rx="1.5"/>', $r[0], $r[1], $r[2], $r[3] );
			}
			$svg .= '</svg>';
			printf(
				'<label class="mg-layout-tile"><input type="radio" name="mg_settings[layout]" value="%1$s"%2$s>%3$s<span>%4$s</span></label>',
				esc_attr( $key ),
				checked( $s['layout'], $key, false ),
				$svg, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG construit uniquement à partir d'entiers.
				esc_html( $layout['label'] )
			);
		}
		echo '</div>';
	}

	/**
	 * Images : sélection manuelle ou par mots-clés.
	 *
	 * @param \WP_Post $post Galerie.
	 */
	public function box_items( $post ) {
		$source     = Source::get( $post->ID );
		$items      = Source::items( $post->ID );
		$taxonomies = PostTypes::attachment_taxonomies();
		$tax_obj    = get_taxonomy( $source['taxonomy'] );
		?>
		<div class="mg-source-switch" role="radiogroup" aria-label="<?php esc_attr_e( 'Source des images', 'mesgalleries' ); ?>">
			<label><input type="radio" name="mg_source[mode]" value="manual" <?php checked( $source['mode'], 'manual' ); ?>> <span class="dashicons dashicons-images-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Sélection manuelle', 'mesgalleries' ); ?></label>
			<label><input type="radio" name="mg_source[mode]" value="tags" <?php checked( $source['mode'], 'tags' ); ?>> <span class="dashicons dashicons-tag" aria-hidden="true"></span> <?php esc_html_e( 'Par mots-clés ou dossier (automatique)', 'mesgalleries' ); ?></label>
		</div>

		<div class="mg-source-panel" data-mg-panel="manual">
			<ul id="mg-items-list" class="mg-items-list">
				<?php
				foreach ( $items as $id ) {
					$thumb = wp_get_attachment_image_url( $id, 'thumbnail' );
					if ( ! $thumb ) {
						continue;
					}
					printf(
						'<li class="mg-item-thumb" data-id="%1$d"><img src="%2$s" alt="%3$s"><input type="hidden" name="mg_items[]" value="%1$d"><button type="button" class="mg-remove" aria-label="%4$s">&times;</button></li>',
						(int) $id,
						esc_url( $thumb ),
						esc_attr( get_the_title( $id ) ),
						esc_attr__( 'Retirer de la galerie', 'mesgalleries' )
					);
				}
				?>
			</ul>
			<p id="mg-items-empty" class="mg-items-empty" <?php echo $items ? 'hidden' : ''; ?>><?php esc_html_e( 'Votre galerie est vide. Ajoutez des images pour la remplir.', 'mesgalleries' ); ?></p>
			<p class="mg-items-actions">
				<?php if ( Library::can() ) : ?>
					<button type="button" class="button button-primary" id="mg-pick-library"><span class="dashicons dashicons-images-alt2" aria-hidden="true"></span> <?php esc_html_e( 'Piocher dans la photothèque', 'mesgalleries' ); ?></button>
				<?php endif; ?>
				<button type="button" class="button" id="mg-add-media"><span class="dashicons dashicons-admin-media" aria-hidden="true"></span> <?php esc_html_e( 'Depuis la médiathèque', 'mesgalleries' ); ?></button>
				<button type="button" class="button-link button-link-delete" id="mg-clear-items"><?php esc_html_e( 'Tout retirer', 'mesgalleries' ); ?></button>
			</p>
			<p class="description"><?php esc_html_e( 'Glissez-déposez les vignettes pour changer l’ordre (tri « Par défaut »). Vous pouvez aussi téléverser de nouvelles images depuis la fenêtre de la médiathèque.', 'mesgalleries' ); ?></p>
		</div>

		<div class="mg-source-panel" data-mg-panel="tags">
			<?php if ( ! $taxonomies ) : ?>
				<p><?php esc_html_e( 'Aucune taxonomie de médias disponible.', 'mesgalleries' ); ?></p>
			<?php else : ?>
			<table class="form-table mg-fields" role="presentation">
				<tr>
					<th scope="row"><label for="mg-source-taxonomy"><?php esc_html_e( 'Taxonomie', 'mesgalleries' ); ?></label></th>
					<td>
						<select id="mg-source-taxonomy" name="mg_source[taxonomy]">
							<?php foreach ( $taxonomies as $name => $label ) : ?>
								<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $source['taxonomy'], $name ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php
							printf(
								/* translators: %s: lien vers la gestion des mots-clés */
								esc_html__( 'Ajoutez des mots-clés à vos photos depuis la fiche de chaque média (champ « Mots-clés photo ») ou gérez-les dans %s.', 'mesgalleries' ),
								'<a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=' . PostTypes::TAG . '&post_type=attachment' ) ) . '">' . esc_html__( 'Médias → Mots-clés photo', 'mesgalleries' ) . '</a>'
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Inclure les images ayant', 'mesgalleries' ); ?></th>
					<td>
						<fieldset class="mg-relation">
							<legend class="screen-reader-text"><?php esc_html_e( 'Logique', 'mesgalleries' ); ?></legend>
							<label><input type="radio" name="mg_source[relation]" value="any" <?php checked( $source['relation'], 'any' ); ?>> <?php esc_html_e( 'au moins un des mots-clés cochés', 'mesgalleries' ); ?></label>
							<label><input type="radio" name="mg_source[relation]" value="all" <?php checked( $source['relation'], 'all' ); ?>> <?php esc_html_e( 'tous les mots-clés cochés', 'mesgalleries' ); ?></label>
						</fieldset>
						<div class="mg-terms" id="mg-terms-include"><?php echo self::terms_checklist( $source['taxonomy'], $source['terms'], 'terms' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- échappé dans la méthode. ?></div>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Exclure les images ayant', 'mesgalleries' ); ?></th>
					<td>
						<div class="mg-terms mg-terms-exclude" id="mg-terms-exclude"><?php echo self::terms_checklist( $source['taxonomy'], $source['exclude'], 'exclude' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- échappé dans la méthode. ?></div>
					</td>
				</tr>
				<tr class="mg-children-row" <?php echo ( $tax_obj && $tax_obj->hierarchical ) ? '' : 'hidden'; ?>>
					<th scope="row"><?php esc_html_e( 'Sous-catégories', 'mesgalleries' ); ?></th>
					<td><label><input type="checkbox" name="mg_source[children]" value="1" <?php checked( $source['children'] ); ?>> <?php esc_html_e( 'Inclure les termes enfants', 'mesgalleries' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="mg-source-limit"><?php esc_html_e( 'Nombre maximum', 'mesgalleries' ); ?></label></th>
					<td>
						<input type="number" id="mg-source-limit" class="small-text" name="mg_source[limit]" min="0" max="<?php echo (int) Source::MAX_LIMIT; ?>" value="<?php echo (int) $source['limit']; ?>">
						<p class="description"><?php esc_html_e( '0 = jusqu’à 500 images. Les nouvelles photos portant ces mots-clés apparaissent automatiquement.', 'mesgalleries' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Aperçu', 'mesgalleries' ); ?></th>
					<td>
						<button type="button" class="button" id="mg-preview-btn"><?php esc_html_e( 'Voir les images correspondantes', 'mesgalleries' ); ?></button>
						<div id="mg-preview" class="mg-preview" aria-live="polite"></div>
					</td>
				</tr>
			</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Liste de cases à cocher des termes.
	 *
	 * @param string $taxonomy Taxonomie.
	 * @param int[]  $selected Termes cochés.
	 * @param string $field    terms|exclude.
	 */
	public static function terms_checklist( string $taxonomy, array $selected, string $field ): string {
		$field = 'exclude' === $field ? 'exclude' : 'terms';
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
				'number'     => 1000,
			)
		);
		if ( is_wp_error( $terms ) || ! $terms ) {
			return '<p class="mg-no-terms">' . esc_html__( 'Aucun mot-clé pour l’instant. Ajoutez-en à vos photos dans la médiathèque.', 'mesgalleries' ) . '</p>';
		}
		// Taxonomie hiérarchique (dossiers) : ordre de l'arborescence avec retrait.
		$depths = array();
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			$children = array();
			foreach ( $terms as $term ) {
				$children[ (int) $term->parent ][] = $term;
			}
			$ordered = array();
			$walk    = static function ( $parent, $depth ) use ( &$walk, &$ordered, &$depths, $children ) {
				foreach ( $children[ $parent ] ?? array() as $term ) {
					$ordered[]                         = $term;
					$depths[ (int) $term->term_id ] = $depth;
					$walk( (int) $term->term_id, $depth + 1 );
				}
			};
			$walk( 0, 0 );
			$terms = count( $ordered ) === count( $terms ) ? $ordered : $terms;
		}
		$html  = '<input type="search" class="mg-term-search" placeholder="' . esc_attr__( 'Filtrer la liste…', 'mesgalleries' ) . '" aria-label="' . esc_attr__( 'Filtrer la liste des mots-clés', 'mesgalleries' ) . '">';
		$html .= '<ul class="mg-term-list">';
		foreach ( $terms as $term ) {
			$html .= sprintf(
				'<li%6$s><label><input type="checkbox" name="mg_source[%1$s][]" value="%2$d"%3$s> %4$s <span class="count">(%5$d)</span></label></li>',
				esc_attr( $field ),
				(int) $term->term_id,
				checked( in_array( (int) $term->term_id, $selected, true ), true, false ),
				esc_html( $term->name ),
				(int) $term->count,
				! empty( $depths[ (int) $term->term_id ] ) ? ' style="padding-left:' . ( 16 * (int) $depths[ (int) $term->term_id ] ) . 'px"' : ''
			);
		}
		return $html . '</ul>';
	}

	/**
	 * Réglages en onglets verticaux.
	 *
	 * @param \WP_Post $post Galerie.
	 */
	public function box_settings( $post ) {
		$s     = Settings::get( $post->ID );
		$tabs  = array_filter(
			Settings::schema(),
			static function ( $tab ) {
				return empty( $tab['hidden'] );
			}
		);
		$first = true;
		echo '<div class="mg-settings"><div class="mg-tabs" role="tablist" aria-orientation="vertical">';
		foreach ( $tabs as $key => $tab ) {
			printf(
				'<button type="button" role="tab" class="mg-tab" id="mg-tab-%1$s" aria-controls="mg-panel-%1$s" aria-selected="%2$s" tabindex="%3$s"><span class="dashicons %4$s" aria-hidden="true"></span>%5$s</button>',
				esc_attr( $key ),
				$first ? 'true' : 'false',
				$first ? '0' : '-1',
				esc_attr( $tab['icon'] ),
				esc_html( $tab['label'] )
			);
			$first = false;
		}
		echo '</div><div class="mg-tab-panels">';
		$first = true;
		foreach ( $tabs as $key => $tab ) {
			printf( '<div class="mg-tab-panel" role="tabpanel" id="mg-panel-%1$s" aria-labelledby="mg-tab-%1$s"%2$s>', esc_attr( $key ), $first ? '' : ' hidden' );
			echo '<table class="form-table mg-fields" role="presentation">';
			foreach ( $tab['fields'] as $name => $field ) {
				$this->field_row( $name, $field, $s[ $name ] );
			}
			echo '</table></div>';
			$first = false;
		}
		echo '</div></div>';
	}

	/**
	 * Ligne de réglage.
	 *
	 * @param string $name  Clé.
	 * @param array  $field Définition.
	 * @param mixed  $value Valeur.
	 */
	private function field_row( string $name, array $field, $value ) {
		$id    = 'mg-field-' . $name;
		$input = 'mg_settings[' . $name . ']';
		$rows  = isset( $field['layouts'] ) ? ' data-mg-layouts="' . esc_attr( implode( ' ', $field['layouts'] ) ) . '"' : '';

		echo '<tr' . $rows . '><th scope="row">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- échappé ci-dessus.
		if ( in_array( $field['type'], array( 'number', 'text', 'select' ), true ) ) {
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
		} else {
			echo esc_html( $field['label'] );
		}
		echo '</th><td>';

		switch ( $field['type'] ) {
			case 'radio':
				echo '<fieldset class="mg-radios"><legend class="screen-reader-text">' . esc_html( $field['label'] ) . '</legend>';
				foreach ( Settings::options( $field ) as $opt => $label ) {
					printf(
						'<label><input type="radio" name="%1$s" value="%2$s"%3$s> %4$s</label>',
						esc_attr( $input ),
						esc_attr( (string) $opt ),
						checked( (string) $value, (string) $opt, false ),
						esc_html( $label )
					);
				}
				echo '</fieldset>';
				break;

			case 'select':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '">';
				foreach ( Settings::options( $field ) as $opt => $label ) {
					printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $opt ), selected( (string) $value, (string) $opt, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;

			case 'number':
				printf(
					'<input type="number" id="%1$s" name="%2$s" class="small-text" value="%3$d" min="%4$d" max="%5$d" step="1"> %6$s',
					esc_attr( $id ),
					esc_attr( $input ),
					(int) $value,
					(int) ( $field['min'] ?? 0 ),
					(int) ( $field['max'] ?? 9999 ),
					esc_html( $field['unit'] ?? '' )
				);
				break;

			case 'color':
				printf(
					'<input type="text" id="%1$s" name="%2$s" class="mg-color" value="%3$s" data-default-color="" maxlength="7" placeholder="#B5342B">',
					esc_attr( $id ),
					esc_attr( $input ),
					esc_attr( (string) $value )
				);
				break;

			case 'checkbox':
				printf(
					'<label><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s> %4$s</label>',
					esc_attr( $id ),
					esc_attr( $input ),
					checked( (bool) $value, true, false ),
					esc_html( $field['checkbox_label'] ?? $field['label'] )
				);
				break;

			default:
				printf( '<input type="text" id="%1$s" name="%2$s" class="regular-text" value="%3$s">', esc_attr( $id ), esc_attr( $input ), esc_attr( (string) $value ) );
		}

		if ( ! empty( $field['desc'] ) ) {
			echo '<p class="description">' . esc_html( $field['desc'] ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * CSS personnalisé.
	 *
	 * @param \WP_Post $post Galerie.
	 */
	public function box_css( $post ) {
		$css     = (string) get_post_meta( $post->ID, Settings::META_CSS, true );
		$can_css = current_user_can( 'unfiltered_html' );
		echo '<p>' . esc_html__( 'CSS appliqué à cette galerie uniquement. Exemple :', 'mesgalleries' ) . ' <code>.mesgallery-' . (int) $post->ID . ' .mg-item { }</code></p>';
		printf(
			'<textarea id="mg-custom-css" name="mg_custom_css" rows="8" class="large-text code" spellcheck="false"%1$s>%2$s</textarea>',
			$can_css ? '' : ' readonly',
			esc_textarea( $css )
		);
		if ( ! $can_css ) {
			echo '<p class="description">' . esc_html__( 'Seuls les utilisateurs autorisés à publier du code (administrateurs) peuvent modifier ce CSS.', 'mesgalleries' ) . '</p>';
		}
	}

	/**
	 * Code court.
	 *
	 * @param \WP_Post $post Galerie.
	 */
	public function box_shortcode( $post ) {
		$code = '[mesgallery id="' . (int) $post->ID . '"]';
		?>
		<div class="mg-shortcode">
			<input type="text" readonly class="widefat code" id="mg-shortcode-input" value="<?php echo esc_attr( $code ); ?>" aria-label="<?php esc_attr_e( 'Code court', 'mesgalleries' ); ?>">
			<button type="button" class="button" id="mg-copy-shortcode"><?php esc_html_e( 'Copier', 'mesgalleries' ); ?></button>
		</div>
		<p class="description"><?php esc_html_e( 'Collez ce code dans une page ou un article, ou utilisez le bloc « MesGalleries » de l’éditeur.', 'mesgalleries' ); ?></p>
		<?php
	}

	/**
	 * Tri.
	 *
	 * @param \WP_Post $post Galerie.
	 */
	public function box_sort( $post ) {
		$s     = Settings::get( $post->ID );
		$field = Settings::schema()['_hidden']['fields']['sort'];
		echo '<fieldset class="mg-sort"><legend class="screen-reader-text">' . esc_html__( 'Tri des images', 'mesgalleries' ) . '</legend>';
		foreach ( $field['options'] as $key => $label ) {
			printf(
				'<label><input type="radio" name="mg_settings[sort]" value="%1$s"%2$s> %3$s</label>',
				esc_attr( $key ),
				checked( $s['sort'], $key, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';
	}

	/**
	 * Cache des miniatures.
	 *
	 * @param \WP_Post $post Galerie.
	 */
	public function box_cache( $post ) {
		echo '<p>' . esc_html__( 'Les miniatures sont créées aux dimensions choisies. Préparez-les après avoir ajouté des photos ou changé la mise en page : les visiteurs n’attendront pas leur création.', 'mesgalleries' ) . '</p>';
		printf(
			'<p><button type="button" class="button button-primary" id="mg-warm-cache" data-gallery="%1$d">%2$s</button></p><progress id="mg-warm-progress" max="100" value="0" hidden style="width:100%%"></progress><p class="mg-warm-status" aria-live="polite"></p>',
			(int) $post->ID,
			esc_html__( 'Préparer les miniatures', 'mesgalleries' )
		);
		echo '<p class="description">' . esc_html__( 'Enregistrez d’abord la galerie. Après avoir retouché des images :', 'mesgalleries' ) . '</p>';
		printf(
			'<button type="button" class="button" id="mg-clear-cache" data-gallery="%1$d">%2$s</button> <span class="mg-cache-status" aria-live="polite"></span>',
			(int) $post->ID,
			esc_html__( 'Effacer le cache des miniatures', 'mesgalleries' )
		);
	}

	/* ---------------------------------------------------------------------
	 * Enregistrement
	 * ------------------------------------------------------------------ */

	/**
	 * Enregistre les réglages.
	 *
	 * @param int      $post_id Galerie.
	 * @param \WP_Post $post    Article.
	 */
	public function save( $post_id, $post ) {
		if ( ! isset( $_POST['mesgalleries_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['mesgalleries_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'mesgalleries_save_' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nettoyé par les méthodes sanitize().
		$settings = Settings::sanitize( isset( $_POST['mg_settings'] ) ? wp_unslash( $_POST['mg_settings'] ) : array() );
		$source   = Source::sanitize( isset( $_POST['mg_source'] ) ? wp_unslash( $_POST['mg_source'] ) : array() );
		$items    = Source::sanitize_items( isset( $_POST['mg_items'] ) ? wp_unslash( $_POST['mg_items'] ) : array() );
		// phpcs:enable

		update_post_meta( $post_id, Settings::META, wp_slash( $settings ) );
		update_post_meta( $post_id, Source::META, wp_slash( $source ) );
		update_post_meta( $post_id, Source::META_ITEMS, $items );
		delete_post_meta( $post_id, '_mg_warm_runs' );
		Warmup::schedule( (int) $post_id, 10 );

		if ( current_user_can( 'unfiltered_html' ) && isset( $_POST['mg_custom_css'] ) ) {
			$css = Settings::sanitize_css( wp_unslash( $_POST['mg_custom_css'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nettoyé par sanitize_css().
			if ( '' === $css ) {
				delete_post_meta( $post_id, Settings::META_CSS );
			} else {
				update_post_meta( $post_id, Settings::META_CSS, wp_slash( $css ) );
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Liste des galeries
	 * ------------------------------------------------------------------ */

	/**
	 * Colonnes.
	 *
	 * @param array $cols Colonnes.
	 */
	public function columns( $cols ) {
		$out = array();
		foreach ( $cols as $key => $label ) {
			if ( 'title' === $key ) {
				$out['mg_preview'] = '<span class="screen-reader-text">' . esc_html__( 'Aperçu', 'mesgalleries' ) . '</span>';
			}
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['mg_source']    = __( 'Source', 'mesgalleries' );
				$out['mg_count']     = __( 'Images', 'mesgalleries' );
				$out['mg_shortcode'] = __( 'Code court', 'mesgalleries' );
			}
		}
		return $out;
	}

	/**
	 * Contenu des colonnes.
	 *
	 * @param string $col     Colonne.
	 * @param int    $post_id Galerie.
	 */
	public function column( $col, $post_id ) {
		static $cache = array();
		if ( ! isset( $cache[ $post_id ] ) && in_array( $col, array( 'mg_preview', 'mg_count' ), true ) ) {
			$cache[ $post_id ] = Query::attachment_ids( (int) $post_id, Settings::get( (int) $post_id ) );
		}

		switch ( $col ) {
			case 'mg_preview':
				$thumb_id = get_post_thumbnail_id( $post_id );
				$thumb_id = $thumb_id ? $thumb_id : ( $cache[ $post_id ][0] ?? 0 );
				if ( $thumb_id ) {
					echo wp_get_attachment_image( $thumb_id, array( 60, 60 ), false, array( 'class' => 'mg-col-thumb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML échappé par WordPress.
				}
				break;

			case 'mg_count':
				echo (int) count( $cache[ $post_id ] );
				break;

			case 'mg_source':
				$source = Source::get( (int) $post_id );
				if ( 'tags' !== $source['mode'] ) {
					esc_html_e( 'Manuelle', 'mesgalleries' );
					break;
				}
				$names = array();
				foreach ( $source['terms'] as $tid ) {
					$term = get_term( (int) $tid, $source['taxonomy'] );
					if ( $term && ! is_wp_error( $term ) ) {
						$names[] = $term->name;
					}
				}
				echo '<span class="dashicons dashicons-tag" aria-hidden="true"></span> ' . esc_html( implode( 'all' === $source['relation'] ? ' + ' : ', ', $names ) );
				break;

			case 'mg_shortcode':
				echo '<code>[mesgallery id="' . (int) $post_id . '"]</code>';
				break;
		}
	}

	/* ---------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------ */

	/**
	 * Vérifie le jeton et les droits communs.
	 */
	private function check_ajax() {
		check_ajax_referer( self::NONCE_AJAX, 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) || ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'Action non autorisée.', 'mesgalleries' ) ), 403 );
		}
	}

	/**
	 * Termes d'une taxonomie (après changement de taxonomie).
	 */
	public function ajax_terms() {
		$this->check_ajax();
		$tax = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		if ( ! array_key_exists( $tax, PostTypes::attachment_taxonomies() ) ) {
			wp_send_json_error( array( 'message' => __( 'Taxonomie invalide.', 'mesgalleries' ) ), 400 );
		}
		wp_send_json_success(
			array(
				'include'      => self::terms_checklist( $tax, array(), 'terms' ),
				'exclude'      => self::terms_checklist( $tax, array(), 'exclude' ),
				'hierarchical' => is_taxonomy_hierarchical( $tax ),
			)
		);
	}

	/**
	 * Aperçu des images correspondant aux mots-clés.
	 */
	public function ajax_preview() {
		$this->check_ajax();
		$source         = Source::sanitize( isset( $_POST['mg_source'] ) ? wp_unslash( $_POST['mg_source'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nettoyé par Source::sanitize().
		$source['mode'] = 'tags';
		$settings       = Settings::defaults();
		$ids            = Query::attachment_ids( 0, $settings, $source, array() );
		$thumbs         = array();
		foreach ( array_slice( $ids, 0, 24 ) as $id ) {
			$url = wp_get_attachment_image_url( $id, 'thumbnail' );
			if ( $url ) {
				$thumbs[] = array(
					'url' => $url,
					'alt' => get_the_title( $id ),
				);
			}
		}
		wp_send_json_success(
			array(
				'count'  => count( $ids ),
				'thumbs' => $thumbs,
			)
		);
	}

	/**
	 * Prépare les miniatures d'une galerie, par petits lots.
	 */
	public function ajax_warm_cache() {
		$this->check_ajax();
		$id     = isset( $_POST['gallery'] ) ? absint( $_POST['gallery'] ) : 0;
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		if ( ! $id || PostTypes::GALLERY !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Action non autorisée.', 'mesgalleries' ) ), 403 );
		}
		$s     = Settings::get( $id );
		$ids   = Query::attachment_ids( $id, $s );
		$specs = Renderer::thumb_specs( $s );
		$total = count( $ids );
		Thumbnails::$warming = true;
		while ( $offset < $total && $specs && Thumbnails::within_budget() ) {
			foreach ( $specs as $spec ) {
				try {
					Thumbnails::get( (int) $ids[ $offset ], $spec[0], $spec[1], $spec[2] );
				} catch ( \Throwable $e ) {
					continue;
				}
			}
			++$offset;
		}
		if ( ! $specs ) {
			$offset = $total;
		}
		wp_send_json_success(
			array(
				'offset' => $offset,
				'total'  => $total,
				'done'   => $offset >= $total,
			)
		);
	}

	/**
	 * Efface les miniatures générées pour une galerie.
	 */
	public function ajax_clear_cache() {
		$this->check_ajax();
		$id = isset( $_POST['gallery'] ) ? absint( $_POST['gallery'] ) : 0;
		if ( ! $id || PostTypes::GALLERY !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Action non autorisée.', 'mesgalleries' ) ), 403 );
		}
		$files = 0;
		foreach ( Query::attachment_ids( $id, Settings::get( $id ) ) as $aid ) {
			$files += Thumbnails::purge_attachment( $aid );
		}
		wp_send_json_success(
			array(
				/* translators: %d: nombre de fichiers */
				'message' => sprintf( _n( '%d fichier supprimé.', '%d fichiers supprimés.', $files, 'mesgalleries' ), $files ),
			)
		);
	}
}
