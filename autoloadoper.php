<?php
/**
 * Plugin Name:       AutoLoadoper
 * Plugin URI:        https://webiloper.ir
 * Description:       Audit, identify, and safely manage WordPress autoloaded options with plugin ownership detection, bulk actions, and change history.
 * Version:           1.2.0
 * Author:            Webiloper.ir
 * Author URI:        https://webiloper.ir
 * Text Domain:       autoloadoper
 * Domain Path:       /languages
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package AutoLoadoper
 */

defined( 'ABSPATH' ) || exit;

define( 'ALO_VERSION', '1.2.0' );
define( 'ALO_FILE', __FILE__ );
define( 'ALO_PATH', plugin_dir_path( __FILE__ ) );
define( 'ALO_URL', plugin_dir_url( __FILE__ ) );
define( 'ALO_BASENAME', plugin_basename( __FILE__ ) );

require_once ALO_PATH . 'includes/class-autoloader.php';
AutoLoadoper\Autoloader::register();

/**
 * Load translations (with fa_IR PHP fallback for broader WP compatibility).
 */
function alo_load_textdomain() {
	load_plugin_textdomain( 'autoloadoper', false, dirname( ALO_BASENAME ) . '/languages' );

	$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
	if ( 0 !== strpos( (string) $locale, 'fa' ) ) {
		return;
	}

	$file = ALO_PATH . 'languages/autoloadoper-fa_IR.l10n.php';
	if ( ! file_exists( $file ) ) {
		return;
	}

	$data = include $file;
	if ( empty( $data['messages'] ) || ! is_array( $data['messages'] ) ) {
		return;
	}

	$GLOBALS['alo_fa_messages'] = $data['messages'];

	add_filter(
		'gettext',
		static function ( $translation, $text, $domain ) {
			if ( 'autoloadoper' !== $domain ) {
				return $translation;
			}
			if ( isset( $GLOBALS['alo_fa_messages'][ $text ] ) ) {
				return $GLOBALS['alo_fa_messages'][ $text ];
			}
			return $translation;
		},
		10,
		3
	);

	add_filter(
		'ngettext',
		static function ( $translation, $single, $plural, $number, $domain ) {
			if ( 'autoloadoper' !== $domain ) {
				return $translation;
			}
			$key = $single . "\0" . $plural;
			if ( isset( $GLOBALS['alo_fa_messages'][ $key ] ) && is_array( $GLOBALS['alo_fa_messages'][ $key ] ) ) {
				$forms = $GLOBALS['alo_fa_messages'][ $key ];
				return ( 1 === (int) $number && isset( $forms[0] ) ) ? $forms[0] : ( isset( $forms[1] ) ? $forms[1] : $translation );
			}
			return $translation;
		},
		10,
		5
	);
}
add_action( 'plugins_loaded', 'alo_load_textdomain', 1 );

/**
 * Bootstrap plugin.
 */
function alo_init() {
	AutoLoadoper\Plugin::instance()->init();
}
add_action( 'plugins_loaded', 'alo_init', 10 );

register_activation_hook( __FILE__, array( 'AutoLoadoper\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AutoLoadoper\\Installer', 'deactivate' ) );
