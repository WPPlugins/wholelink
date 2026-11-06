<?php
/**
 * Block editor controls.
 *
 * @package Wholelink
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the script that adds the link setting to the supported blocks in the editor.
 */
class Wholelink_Editor {

	const SCRIPT_HANDLE = 'wholelink-editor';

	/**
	 * Hooks the editor script.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Enqueues the editor script with the supported blocks and its translations.
	 *
	 * @return void
	 */
	public static function enqueue() {
		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			WHOLELINK_PLUGIN_URL . 'assets/js/editor.js',
			array( 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-data', 'wp-element', 'wp-hooks', 'wp-i18n' ),
			WHOLELINK_VERSION,
			true
		);
		wp_localize_script(
			self::SCRIPT_HANDLE,
			'wholelinkEditor',
			array( 'blocks' => Wholelink_Renderer::get_supported_blocks() )
		);
		wp_set_script_translations( self::SCRIPT_HANDLE, 'wholelink' );
	}
}
