<?php
/**
 * Dépendances du script de bloc (pas d'étape de compilation nécessaire).
 *
 * @package MesGalleries
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-data', 'wp-core-data', 'wp-server-side-render', 'wp-i18n', 'wp-url' ),
	'version'      => '1.12.0',
);
