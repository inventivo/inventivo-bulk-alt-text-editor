<?php
/**
 * Plugin Name: inventivo Bulk Alt Text Editor
 * Plugin URI: https://www.inventivo.de/wordpress-agentur/wordpress-plugins
 * Description: Find images without alt text and edit alt texts directly in a filterable list. No file handling, no AI, no external services.
 * Version: 1.0.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: inventivo
 * Author URI: https://www.inventivo.de/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: inventivo-bulk-alt-text-editor
 * Domain Path: /languages
 *
 * @package BulkAltTextEditor
 */

defined( 'ABSPATH' ) || exit;

define( 'BULK_ALT_TEXT_EDITOR_VERSION', '1.0.1' );
define( 'BULK_ALT_TEXT_EDITOR_FILE', __FILE__ );

require_once dirname( __FILE__ ) . '/includes/class-usage-lookup.php';
require_once dirname( __FILE__ ) . '/includes/class-alt-text-rest.php';
require_once dirname( __FILE__ ) . '/includes/class-bulk-alt-text-editor.php';

/**
 * Startet das Plugin.
 *
 * @return Bulk_Alt_Text_Editor
 */
function bulk_alt_text_editor() {
	return Bulk_Alt_Text_Editor::get_instance();
}

bulk_alt_text_editor();
