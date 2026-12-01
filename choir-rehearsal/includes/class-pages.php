<?php
/**
 * WordPress page integration for the rehearsal library URL.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Choir_Rehearsal_Pages {

	public const OPTION_PAGE_ID = 'choir_rehearsal_page_id';
	public const OPTION_VERSION = 'choir_rehearsal_installed_version';

	/** Canonical public path segment for the songs library (never localized). */
	public const LIBRARY_SLUG = 'rehearsal';

	public static function register(): void {
		add_action( 'admin_post_choir_rehearsal_flush_rewrites', array( self::class, 'handle_flush_rewrites' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'force_library_page_slug_on_save' ), 20, 2 );
		add_action( 'save_post_page', array( self::class, 'ensure_library_page_slug_after_save' ), 20, 2 );
	}

	public static function register_settings(): void {
		register_setting(
			'choir_rehearsal_settings',
			self::OPTION_PAGE_ID,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( self::class, 'sanitize_page_id' ),
				'default'           => 0,
			)
		);
	}

	public static function sanitize_page_id( $value ): int {
		return absint( $value );
	}

	public static function maybe_upgrade(): void {
		if ( ! function_exists( 'wp_insert_post' ) ) {
			return;
		}

		$stored = (string) get_option( self::OPTION_VERSION, '' );
		if ( version_compare( $stored, CHOIR_REHEARSAL_VERSION, '>=' ) ) {
			return;
		}

		$page_id = self::ensure_library_page();
		if ( $page_id > 0 ) {
			self::normalize_page_content( $page_id );
			self::ensure_library_page_slug( $page_id );
		}

		if ( version_compare( $stored, '0.4.18', '<' ) ) {
			Choir_Rehearsal_Slugs::migrate_existing_song_slugs();
		}

		if ( function_exists( 'flush_rewrite_rules' ) ) {
			flush_rewrite_rules( false );
		}

		update_option( self::OPTION_VERSION, CHOIR_REHEARSAL_VERSION );
	}

	public static function ensure_library_page(): int {
		$page_id = self::get_page_id();
		if ( $page_id > 0 && 'trash' !== get_post_status( $page_id ) ) {
			self::ensure_page_has_shortcode( $page_id );
			self::ensure_library_page_slug( $page_id );
			return $page_id;
		}

		$existing = get_page_by_path( self::LIBRARY_SLUG );
		if ( $existing instanceof WP_Post && 'trash' !== $existing->post_status ) {
			update_option( self::OPTION_PAGE_ID, (int) $existing->ID );
			self::ensure_page_has_shortcode( (int) $existing->ID );
			self::ensure_library_page_slug( (int) $existing->ID );
			return (int) $existing->ID;
		}

		$new_id = wp_insert_post(
			array(
				// Title may be localized; slug must stay English for stable URLs.
				'post_title'   => __( 'Rehearsal Library', 'compath-choir-rehearsal' ),
				'post_name'    => self::LIBRARY_SLUG,
				'post_content' => '[choir_rehearsal]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_author'  => self::get_setup_user_id(),
			),
			true
		);

		if ( is_wp_error( $new_id ) || ! $new_id ) {
			return 0;
		}

		$page_id = (int) $new_id;
		update_option( self::OPTION_PAGE_ID, $page_id );
		self::ensure_library_page_slug( $page_id );
		return $page_id;
	}

	/**
	 * Keep the library page permalink at /rehearsal/ even when the title is translated.
	 */
	public static function ensure_library_page_slug( int $page_id = 0 ): void {
		if ( $page_id <= 0 ) {
			$page_id = self::get_page_id();
		}
		if ( $page_id <= 0 ) {
			return;
		}

		$post = get_post( $page_id );
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type ) {
			return;
		}
		if ( 'trash' === $post->post_status ) {
			return;
		}
		if ( self::LIBRARY_SLUG === (string) $post->post_name ) {
			return;
		}

		remove_action( 'save_post_page', array( self::class, 'ensure_library_page_slug_after_save' ), 20 );
		// idor-guard: library page id from the plugin option; post type page verified above.
		wp_update_post(
			array(
				'ID'        => $page_id,
				'post_name' => self::LIBRARY_SLUG,
			)
		);
		add_action( 'save_post_page', array( self::class, 'ensure_library_page_slug_after_save' ), 20, 2 );
	}

	/**
	 * @param array<string, mixed> $data
	 * @param array<string, mixed> $postarr
	 * @return array<string, mixed>
	 */
	public static function force_library_page_slug_on_save( array $data, array $postarr ): array {
		$post_type = (string) ( $data['post_type'] ?? '' );
		if ( 'page' !== $post_type ) {
			return $data;
		}

		$post_id = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		$library = self::get_page_id();
		$is_library = ( $library > 0 && $post_id === $library );

		if ( ! $is_library ) {
			$content = (string) ( $data['post_content'] ?? '' );
			// New/unknown page that hosts the shortcode should still use /rehearsal/.
			if ( ! self::page_has_shortcode( $content ) ) {
				return $data;
			}
			// Avoid stealing slug from unrelated pages that happen to mention the shortcode in drafts.
			if ( $post_id > 0 && $library > 0 && $post_id !== $library ) {
				return $data;
			}
		}

		$data['post_name'] = self::LIBRARY_SLUG;
		return $data;
	}

	public static function ensure_library_page_slug_after_save( int $post_id, WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'page' !== $post->post_type ) {
			return;
		}

		$library = self::get_page_id();
		if ( $library > 0 && (int) $post_id === $library ) {
			self::ensure_library_page_slug( $post_id );
			return;
		}

		if ( $library <= 0 && self::page_has_shortcode( (string) $post->post_content ) ) {
			update_option( self::OPTION_PAGE_ID, $post_id );
			self::ensure_library_page_slug( $post_id );
		}
	}

	private static function get_setup_user_id(): int {
		$users = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);

		if ( ! empty( $users ) ) {
			$first = $users[0];
			if ( is_object( $first ) && isset( $first->ID ) ) {
				return (int) $first->ID;
			}
			if ( is_numeric( $first ) ) {
				return (int) $first;
			}
		}

		$current = get_current_user_id();
		return $current > 0 ? $current : 1;
	}

	private static function ensure_page_has_shortcode( int $page_id ): void {
		self::normalize_page_content( $page_id );
	}

	public static function page_has_shortcode( string $content ): bool {
		if ( has_shortcode( $content, 'choir_rehearsal' ) ) {
			return true;
		}

		return false !== stripos( $content, '[choir_rehearsal' );
	}

	public static function normalize_page_content( int $page_id ): void {
		$post = get_post( $page_id );
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type ) {
			return;
		}

		$content     = (string) $post->post_content;
		$shortcodes  = self::count_shortcodes( $content );
		$has_one     = 1 === $shortcodes && self::page_has_shortcode( $content );
		$only_markup = '' === trim( wp_strip_all_tags( $content ) ) && self::page_has_shortcode( $content );

		if ( $has_one || ( $only_markup && $shortcodes >= 1 ) ) {
			return;
		}

		// idor-guard: stored library page; post type page verified above.
		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => "[choir_rehearsal]\n",
			)
		);
	}

	private static function count_shortcodes( string $content ): int {
		if ( ! preg_match_all( '/\[choir_rehearsal(?:\s|\]|\/)/i', $content, $matches ) ) {
			return 0;
		}

		return count( $matches[0] );
	}

	public static function get_page_id(): int {
		return (int) get_option( self::OPTION_PAGE_ID, 0 );
	}

	public static function is_library_page(): bool {
		$page_id = self::get_page_id();
		return $page_id > 0 && is_page( $page_id );
	}

	public static function get_library_url(): string {
		$page_id = self::get_page_id();
		if ( $page_id > 0 ) {
			$url = get_permalink( $page_id );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}

		$page = get_page_by_path( self::LIBRARY_SLUG );
		if ( $page instanceof WP_Post ) {
			$url = get_permalink( $page );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}

		return home_url( '/' . self::LIBRARY_SLUG . '/' );
	}

	public static function get_flush_rewrites_url(): string {
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=choir_rehearsal_flush_rewrites' ),
			'choir_rehearsal_flush_rewrites'
		);
	}

	public static function handle_flush_rewrites(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage options.', 'compath-choir-rehearsal' ) );
		}

		check_admin_referer( 'choir_rehearsal_flush_rewrites' );

		self::ensure_library_page();
		$page_id = self::get_page_id();
		if ( $page_id > 0 ) {
			self::normalize_page_content( $page_id );
		}
		flush_rewrite_rules( false );

		wp_safe_redirect( admin_url( 'edit.php?post_type=choir_song&page=choir-rehearsal-settings&choir_rewrites_flushed=1' ) );
		exit;
	}
}
