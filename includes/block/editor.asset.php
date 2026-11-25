<?php
/**
 * Dependencies and version of editor.js, required by WordPress to register the script
 *
 * @package jw-player-7-for-wp/includes/block
 */

return array(
	'dependencies' => array( 'wp-api-fetch', 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-data', 'wp-element', 'wp-i18n' ),
	'version'      => (string) filemtime( __DIR__ . '/editor.js' ),
);
