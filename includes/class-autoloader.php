<?php
/**
 * Autoloader.
 *
 * @package AutoLoadoper
 */

namespace AutoLoadoper;

defined( 'ABSPATH' ) || exit;

/**
 * PSR-4-ish class loader.
 */
class Autoloader {

	/**
	 * Register autoloader.
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load class file.
	 *
	 * @param string $class Class name.
	 */
	public static function load( $class ) {
		if ( strpos( $class, __NAMESPACE__ . '\\' ) !== 0 ) {
			return;
		}

		$relative = substr( $class, strlen( __NAMESPACE__ . '\\' ) );
		$relative = str_replace( '\\', '/', $relative );

		$parts = explode( '/', $relative );
		$file  = array_pop( $parts );
		$dir   = $parts ? implode( '/', $parts ) . '/' : '';

		$kebab = strtolower( preg_replace( '/([a-z])([A-Z])/', '$1-$2', $file ) );
		$kebab = str_replace( '_', '-', $kebab );
		$path  = ALO_PATH . 'includes/' . $dir . 'class-' . $kebab . '.php';

		if ( file_exists( $path ) ) {
			require_once $path;
			return;
		}

		$path_alt = ALO_PATH . 'includes/' . strtolower( $dir ) . 'class-' . $kebab . '.php';
		if ( file_exists( $path_alt ) ) {
			require_once $path_alt;
		}
	}
}
