<?php
/**
 * Known popular plugin option patterns.
 *
 * @package AutoLoadoper
 */

namespace AutoLoadoper;

defined( 'ABSPATH' ) || exit;

/**
 * Hand-curated ownership hints for popular plugins.
 */
class Known_Map {

	/**
	 * Map of option prefix/exact => plugin folder slug hints.
	 *
	 * Values are arrays of possible plugin directory names (lowercase).
	 *
	 * @return array<string, string[]>
	 */
	public static function patterns() {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}

		$map = array(
			// Exact / strong prefixes => candidate plugin dirs.
			'woocommerce_'           => array( 'woocommerce' ),
			'wc_'                    => array( 'woocommerce' ),
			'shop_'                  => array( 'woocommerce' ),
			'_transient_wc_'         => array( 'woocommerce' ),
			'_transient_timeout_wc_' => array( 'woocommerce' ),
			'elementor_'             => array( 'elementor', 'elementor-pro' ),
			'_elementor_'            => array( 'elementor', 'elementor-pro' ),
			'yoast_'                 => array( 'wordpress-seo', 'wordpress-seo-premium' ),
			'wpseo_'                 => array( 'wordpress-seo', 'wordpress-seo-premium' ),
			'rank_math_'             => array( 'seo-by-rank-math', 'seo-by-rank-math-pro' ),
			'rank-math-'             => array( 'seo-by-rank-math', 'seo-by-rank-math-pro' ),
			'wordfence_'             => array( 'wordfence' ),
			'wfls_'                  => array( 'wordfence' ),
			'jetpack_'               => array( 'jetpack' ),
			'akismet_'               => array( 'akismet' ),
			'wp_mail_smtp_'          => array( 'wp-mail-smtp', 'wp-mail-smtp-pro' ),
			'mailpoet_'              => array( 'mailpoet' ),
			'redirection_'           => array( 'redirection' ),
			'w3tc_'                  => array( 'w3-total-cache' ),
			'litespeed_'             => array( 'litespeed-cache' ),
			'wp_rocket_'             => array( 'wp-rocket' ),
			'rocket_'                => array( 'wp-rocket' ),
			'autoptimize_'           => array( 'autoptimize' ),
			'updraft_'               => array( 'updraftplus' ),
			'updraftplus_'           => array( 'updraftplus' ),
			'backupbuddy_'           => array( 'backupbuddy' ),
			'duplicator_'            => array( 'duplicator', 'duplicator-pro' ),
			'ai1wm_'                 => array( 'all-in-one-wp-migration' ),
			'wps_'                   => array( 'wp-super-cache' ),
			'wp-super-cache'         => array( 'wp-super-cache' ),
			'contact_form_7'         => array( 'contact-form-7' ),
			'wpcf7'                  => array( 'contact-form-7' ),
			'flamingo_'              => array( 'flamingo' ),
			'gravityforms_'          => array( 'gravityforms' ),
			'gf_'                    => array( 'gravityforms' ),
			'rg_'                    => array( 'gravityforms' ),
			'ninja_forms_'           => array( 'ninja-forms' ),
			'nf_'                    => array( 'ninja-forms' ),
			'wpforms_'               => array( 'wpforms-lite', 'wpforms' ),
			'formidable_'            => array( 'formidable' ),
			'frm_'                   => array( 'formidable' ),
			'acf_'                   => array( 'advanced-custom-fields', 'advanced-custom-fields-pro' ),
			'options_acf_'           => array( 'advanced-custom-fields', 'advanced-custom-fields-pro' ),
			'really_simple_ssl_'     => array( 'really-simple-ssl' ),
			'rsssl_'                 => array( 'really-simple-ssl' ),
			'all_in_one_seo_'        => array( 'all-in-one-seo-pack' ),
			'aioseo_'                => array( 'all-in-one-seo-pack' ),
			'sucuri_'                => array( 'sucuri-scanner' ),
			'ithemes-security'       => array( 'better-wp-security', 'ithemes-security-pro' ),
			'itsec_'                 => array( 'better-wp-security', 'ithemes-security-pro' ),
			'sg_security_'           => array( 'sg-security' ),
			'sg_cachepress_'         => array( 'sg-cachepress' ),
			'wp_smush_'              => array( 'wp-smushit', 'wp-smush-pro' ),
			'wp-smush-'              => array( 'wp-smushit', 'wp-smush-pro' ),
			'ewww_'                  => array( 'ewww-image-optimizer' ),
			'shortpixel_'            => array( 'shortpixel-image-optimiser' ),
			'imagify_'               => array( 'imagify' ),
			'revslider_'             => array( 'revslider' ),
			'rs_'                    => array( 'revslider' ),
			'js_composer_'           => array( 'js_composer' ),
			'wpb_'                   => array( 'js_composer' ),
			'vc_'                    => array( 'js_composer' ),
			'oxygen_'                => array( 'oxygen' ),
			'bricks_'                => array( 'bricks' ),
			'woodmart_'              => array( 'woodmart-core', 'woodmart' ),
			'yith_'                  => array( 'yith-woocommerce-wishlist', 'yith-woocommerce-ajax-navigation' ),
			'dokan_'                 => array( 'dokan-lite', 'dokan-pro' ),
			'wcfm_'                  => array( 'wc-multivendor-marketplace' ),
			'buddypress_'            => array( 'buddypress' ),
			'bp-'                    => array( 'buddypress' ),
			'bbpress_'               => array( 'bbpress' ),
			'_bbp_'                  => array( 'bbpress' ),
			'memberpress_'           => array( 'memberpress' ),
			'mepr_'                  => array( 'memberpress' ),
			'learndash_'             => array( 'sfwd-lms' ),
			'ld_'                    => array( 'sfwd-lms' ),
			'tutor_'                 => array( 'tutor' ),
			'edd_'                   => array( 'easy-digital-downloads' ),
			'easy_digital_downloads' => array( 'easy-digital-downloads' ),
			'give_'                  => array( 'give' ),
			'polylang_'              => array( 'polylang', 'polylang-pro' ),
			'pll_'                   => array( 'polylang', 'polylang-pro' ),
			'wpml_'                  => array( 'sitepress-multilingual-cms' ),
			'icl_'                   => array( 'sitepress-multilingual-cms' ),
			'sitepress_'             => array( 'sitepress-multilingual-cms' ),
			'translatepress_'        => array( 'translatepress-multilingual' ),
			'trp_'                   => array( 'translatepress-multilingual' ),
			'complianz_'             => array( 'complianz-gdpr' ),
			'cookie_notice_'         => array( 'cookie-notice' ),
			'monsterinsights_'       => array( 'google-analytics-for-wordpress', 'google-analytics-premium' ),
			'exactmetrics_'          => array( 'google-analytics-dashboard-for-wp' ),
			'google_analytics_'      => array( 'google-analytics-for-wordpress' ),
			'ga_'                    => array( 'google-analytics-for-wordpress' ),
			'gtm4wp_'                => array( 'duracelltomi-google-tag-manager' ),
			'wordfenceActivated'     => array( 'wordfence' ),
			'action_scheduler_'      => array( 'woocommerce', 'action-scheduler' ),
			'schema-'                => array( 'schema-premium', 'schema' ),
			'wpcode_'                => array( 'insert-headers-and-footers' ),
			'ihaf_'                  => array( 'insert-headers-and-footers' ),
			'code_snippets_'         => array( 'code-snippets' ),
			'classic-editor'         => array( 'classic-editor' ),
			'classic_editor'         => array( 'classic-editor' ),
			'alo_'                   => array( 'autoloadoper' ),
			'wccr_'                  => array( 'webigateway' ),
			'webigateway_'           => array( 'webigateway' ),
			'botshield_'             => array( 'botshield' ),
			'kahroba_'               => array( 'kahroba-core', 'kahroba core', 'kahroba panel', 'kahroba-vc-connect' ),
		);

		/**
		 * Filter known ownership patterns.
		 *
		 * @param array<string, string[]> $map Patterns.
		 */
		return apply_filters( 'alo_known_ownership_map', $map );
	}

	/**
	 * Resolve a known-map match for an option.
	 *
	 * @param string               $option_name Option name.
	 * @param array<string, array> $plugins     Indexed plugins by folder.
	 * @return array|null
	 */
	public static function match( $option_name, $plugins ) {
		$option_name = (string) $option_name;
		$best        = null;
		$best_len    = 0;

		foreach ( self::patterns() as $pattern => $dirs ) {
			$pattern = trim( $pattern );
			if ( '' === $pattern ) {
				continue;
			}

			$matched = false;
			if ( $option_name === $pattern ) {
				$matched = true;
			} elseif ( 0 === strpos( $option_name, $pattern ) ) {
				$matched = true;
			}

			if ( ! $matched ) {
				continue;
			}

			$len = strlen( $pattern );
			if ( $len <= $best_len ) {
				continue;
			}

			$plugin = self::resolve_plugin_from_dirs( $dirs, $plugins );
			if ( ! $plugin ) {
				// Keep as orphaned hint if pattern matched but plugin missing.
				$best_len = $len;
				$best     = array(
					'plugin_file'  => '',
					'plugin_slug'  => $dirs[0],
					'plugin_name'  => $dirs[0],
					'status'       => 'missing',
					'confidence'   => 'high',
					'method'       => 'known_map',
					'owner_type'   => 'plugin',
				);
				continue;
			}

			$best_len = $len;
			$best     = array(
				'plugin_file' => $plugin['file'],
				'plugin_slug' => $plugin['slug'],
				'plugin_name' => $plugin['name'],
				'status'      => $plugin['status'],
				'confidence'  => 'high',
				'method'      => 'known_map',
				'owner_type'  => 'plugin',
			);
		}

		return $best;
	}

	/**
	 * Pick best installed plugin from candidate dirs.
	 *
	 * @param string[]             $dirs    Candidate directories.
	 * @param array<string, array> $plugins Plugins indexed by folder.
	 * @return array|null
	 */
	private static function resolve_plugin_from_dirs( $dirs, $plugins ) {
		$fallback = null;

		foreach ( $dirs as $dir ) {
			$key = strtolower( $dir );
			if ( ! isset( $plugins[ $key ] ) ) {
				continue;
			}
			$p = $plugins[ $key ];
			if ( 'active' === $p['status'] ) {
				return $p;
			}
			if ( null === $fallback ) {
				$fallback = $p;
			}
		}

		return $fallback;
	}
}
