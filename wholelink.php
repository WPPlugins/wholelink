<?php
/**
 * Plugin bootstrap.
 *
 * @package Wholelink
 */

/**
 * Plugin Name:       Wholelink - Make Group, Column and Cover Blocks Clickable
 * Plugin URI:        https://measuredcode.com/work/wholelink/
 * Description:       Turns a whole Group, Row, Column, Cover or Media & Text block into one link, including post cards in a Query Loop, without JavaScript on the front end.
 * Version:           1.2.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Mykyta Dudariev
 * Author URI:        https://measuredcode.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wholelink
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WHOLELINK_VERSION', '1.2.0' );
define( 'WHOLELINK_PLUGIN_FILE', __FILE__ );
define( 'WHOLELINK_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WHOLELINK_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WHOLELINK_MINIMUM_WP', '6.5' );
define( 'WHOLELINK_MINIMUM_PHP', '7.4' );

require_once WHOLELINK_PLUGIN_DIR . 'includes/class-wholelink-compatibility.php';

/**
 * Boots the plugin once compatibility is confirmed.
 *
 * @return void
 */
function wholelink_bootstrap() {
	if ( ! Wholelink_Compatibility::meets_requirements() ) {
		Wholelink_Compatibility::register_incompatibility_notice();
		return;
	}

	require_once WHOLELINK_PLUGIN_DIR . 'includes/class-wholelink-renderer.php';
	require_once WHOLELINK_PLUGIN_DIR . 'includes/class-wholelink-editor.php';

	Wholelink_Renderer::init();
	Wholelink_Editor::init();
}
add_action( 'plugins_loaded', 'wholelink_bootstrap' );

register_activation_hook( WHOLELINK_PLUGIN_FILE, array( 'Wholelink_Compatibility', 'on_activation' ) );
