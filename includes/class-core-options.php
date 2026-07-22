<?php
/**
 * WordPress core option names.
 *
 * @package AutoLoadoper
 */

namespace AutoLoadoper;

defined( 'ABSPATH' ) || exit;

/**
 * Core options whitelist.
 */
class Core_Options {

	/**
	 * Known core option names (exact match).
	 *
	 * @return string[]
	 */
	public static function exact() {
		static $list = null;
		if ( null !== $list ) {
			return $list;
		}

		$list = array(
			'siteurl',
			'home',
			'blogname',
			'blogdescription',
			'users_can_register',
			'admin_email',
			'start_of_week',
			'use_balanceTags',
			'use_smilies',
			'require_name_email',
			'comments_notify',
			'posts_per_rss',
			'rss_use_excerpt',
			'mailserver_url',
			'mailserver_login',
			'mailserver_pass',
			'mailserver_port',
			'default_category',
			'default_comment_status',
			'default_ping_status',
			'default_pingback_flag',
			'posts_per_page',
			'date_format',
			'time_format',
			'links_updated_date_format',
			'comment_moderation',
			'moderation_notify',
			'permalink_structure',
			'rewrite_rules',
			'hack_file',
			'blog_charset',
			'moderation_keys',
			'active_plugins',
			'category_base',
			'ping_sites',
			'comment_max_links',
			'gmt_offset',
			'default_email_category',
			'recently_edited',
			'template',
			'stylesheet',
			'comment_registration',
			'html_type',
			'use_trackback',
			'default_role',
			'db_version',
			'uploads_use_yearmonth_folders',
			'upload_path',
			'blog_public',
			'default_link_category',
			'show_on_front',
			'tag_base',
			'show_avatars',
			'avatar_rating',
			'upload_url_path',
			'thumbnail_size_w',
			'thumbnail_size_h',
			'thumbnail_crop',
			'medium_size_w',
			'medium_size_h',
			'avatar_default',
			'large_size_w',
			'large_size_h',
			'image_default_link_type',
			'image_default_size',
			'image_default_align',
			'close_comments_for_old_posts',
			'close_comments_days_old',
			'thread_comments',
			'thread_comments_depth',
			'page_comments',
			'comments_per_page',
			'default_comments_page',
			'comment_order',
			'sticky_posts',
			'widget_categories',
			'widget_text',
			'widget_rss',
			'uninstall_plugins',
			'timezone_string',
			'page_for_posts',
			'page_on_front',
			'default_post_format',
			'link_manager_enabled',
			'finished_splitting_shared_terms',
			'site_icon',
			'medium_large_size_w',
			'medium_large_size_h',
			'wp_page_for_privacy_policy',
			'show_comments_cookies_opt_in',
			'admin_email_lifespan',
			'disallowed_keys',
			'comment_previously_approved',
			'auto_plugin_theme_update_emails',
			'auto_update_core_dev',
			'auto_update_core_minor',
			'auto_update_core_major',
			'wp_force_deactivated_plugins',
			'wp_attachment_pages_enabled',
			'wp_strict_comment_cookies',
			'initial_db_version',
			'wp_user_roles',
			'cron',
			'recovery_keys',
			'recovery_mode_email_last_sent',
			'https_detection_errors',
			'can_compress_scripts',
			'recently_activated',
			'finished_updating_comment_type',
			'db_upgraded',
			'fresh_site',
			'WPLANG',
			'new_admin_email',
			'nav_menu_options',
			'sidebars_widgets',
			'widget_search',
			'widget_recent-posts',
			'widget_recent-comments',
			'widget_archives',
			'widget_meta',
			'widget_calendar',
			'widget_pages',
			'widget_tag_cloud',
			'widget_nav_menu',
			'widget_custom_html',
			'widget_media_audio',
			'widget_media_image',
			'widget_media_gallery',
			'widget_media_video',
			'widget_block',
			'current_theme',
			'theme_switched',
			'theme_switched_via_customizer',
			'stylesheet_root',
			'template_root',
			'banned_email_domains',
			'adminhash',
			'nonce_key',
			'nonce_salt',
			'auth_key',
			'auth_salt',
			'logged_in_key',
			'logged_in_salt',
			'secure_auth_key',
			'secure_auth_salt',
			'secret_key',
			'secret_salt',
			'category_children',
			'wp_mail_smtp_mail_debug',
			'auto_core_update_notified',
			'auto_updater.lock',
			'core_updater.lock',
			'auth_secure_salt',
			'user_count',
			'initial_db_version',
			'wp_temp_dir',
			'upload_space_check_disabled',
			'blog_upload_space',
			'fileupload_maxk',
			'ms_files_rewriting',
			'upload_filetypes',
			'site_admins',
			'allowedthemes',
			'allowed_themes',
			'wpmu_upgrade_site',
			'wpmu_sitewide_plugins',
			'active_sitewide_plugins',
			'dashboard_widget_options',
			'ftp_credentials',
			'wp_theme_files_hash',
		);

		/**
		 * Filter exact core option names.
		 *
		 * @param string[] $list Option names.
		 */
		$list = apply_filters( 'alo_core_option_names', $list );

		return array_values( array_unique( $list ) );
	}

	/**
	 * Prefixes that belong to WordPress core.
	 *
	 * @return string[]
	 */
	public static function prefixes() {
		return array(
			'theme_mods_',
			'widget_',
			'_transient_',
			'_site_transient_',
			'_transient_timeout_',
			'_site_transient_timeout_',
		);
	}

	/**
	 * Check if option is core.
	 *
	 * @param string $option_name Option name.
	 * @return bool
	 */
	public static function is_core( $option_name ) {
		$option_name = (string) $option_name;

		if ( in_array( $option_name, self::exact(), true ) ) {
			return true;
		}

		foreach ( self::prefixes() as $prefix ) {
			if ( 0 === strpos( $option_name, $prefix ) ) {
				return true;
			}
		}

		// Soft-deprecated / known core patterns.
		if ( preg_match( '/^(rss_|dashboard_|uninstall_)/', $option_name ) ) {
			return true;
		}

		return false;
	}
}
