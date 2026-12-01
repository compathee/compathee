<?php
/**
 * Custom post types for songs and tracks.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Choir_Rehearsal_Post_Types {

	public const SONG  = 'choir_song';
	public const TRACK = 'choir_track';

	public static function register(): void {
		add_action( 'init', array( self::class, 'register_post_types' ) );
		add_action( 'init', array( self::class, 'register_meta' ) );
		// Attachment GUIDs/siteurl may stay http:// while admin is served over HTTPS.
		add_filter( 'wp_get_attachment_url', array( self::class, 'align_attachment_url_scheme' ) );
	}

	/**
	 * Force HTTPS attachment URLs on SSL requests so PDF.js / audio are not mixed-content blocked.
	 *
	 * @param string|false $url Attachment URL.
	 * @return string|false
	 */
	public static function align_attachment_url_scheme( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return $url;
		}

		if ( is_ssl() ) {
			return set_url_scheme( $url, 'https' );
		}

		return $url;
	}

	public static function register_post_types(): void {
		register_post_type(
			self::SONG,
			array(
				'labels'              => array(
					'name'               => __( 'Songs', 'compath-choir-rehearsal' ),
					'singular_name'      => __( 'Song', 'compath-choir-rehearsal' ),
					'add_new'            => __( 'Add Song', 'compath-choir-rehearsal' ),
					'add_new_item'       => __( 'Add New Song', 'compath-choir-rehearsal' ),
					'edit_item'          => __( 'Edit Song', 'compath-choir-rehearsal' ),
					'new_item'           => __( 'New Song', 'compath-choir-rehearsal' ),
					'view_item'          => __( 'View Song', 'compath-choir-rehearsal' ),
					'search_items'       => __( 'Search Songs', 'compath-choir-rehearsal' ),
					'not_found'          => __( 'No songs found.', 'compath-choir-rehearsal' ),
					'not_found_in_trash' => __( 'No songs found in Trash.', 'compath-choir-rehearsal' ),
					'menu_name'          => __( 'Choir Rehearsal', 'compath-choir-rehearsal' ),
				),
				'public'              => true,
				'publicly_queryable'  => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'menu_icon'           => 'dashicons-format-audio',
				'menu_position'       => 26,
				'show_in_rest'        => true,
				'has_archive'         => false,
				'rewrite'             => array(
					'slug'       => 'rehearsal',
					'with_front' => false,
				),
				'supports'            => array( 'title' ),
				'capability_type'     => array( 'choir_song', 'choir_songs' ),
				'map_meta_cap'        => true,
				'exclude_from_search' => true,
			)
		);

		register_post_type(
			self::TRACK,
			array(
				'labels'              => array(
					'name'          => __( 'Tracks', 'compath-choir-rehearsal' ),
					'singular_name' => __( 'Track', 'compath-choir-rehearsal' ),
				),
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => true,
				'hierarchical'        => true,
				'supports'            => array( 'title', 'author', 'page-attributes' ),
				'capability_type'     => array( 'choir_song', 'choir_songs' ),
				'map_meta_cap'        => true,
				'exclude_from_search' => true,
			)
		);
	}

	public static function register_meta(): void {
		$can_edit_meta = static fn() => current_user_can( 'edit_choir_songs' ) || current_user_can( 'manage_options' );

		register_post_meta(
			self::TRACK,
			'_choir_audio_id',
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'auth_callback'     => $can_edit_meta,
				'sanitize_callback' => array( self::class, 'sanitize_linked_audio_id' ),
			)
		);

		register_post_meta(
			self::SONG,
			'_choir_score_pdf_id',
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'auth_callback'     => $can_edit_meta,
				'sanitize_callback' => array( self::class, 'sanitize_linked_pdf_id' ),
			)
		);

		register_post_meta(
			self::SONG,
			'_choir_is_public',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'show_in_rest'      => true,
				'auth_callback'     => $can_edit_meta,
				'sanitize_callback' => static fn( $value ) => (bool) $value,
				'default'           => false,
			)
		);

		register_post_meta(
			self::TRACK,
			'_choir_voice_slug',
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'auth_callback'     => $can_edit_meta,
				'sanitize_callback' => 'sanitize_key',
			)
		);

		register_post_meta(
			self::TRACK,
			'_choir_source',
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'auth_callback'     => $can_edit_meta,
				'sanitize_callback' => array( self::class, 'sanitize_track_source' ),
				'default'           => 'audio',
			)
		);

		register_post_meta(
			self::TRACK,
			'_choir_youtube_url',
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'auth_callback'     => $can_edit_meta,
				'sanitize_callback' => array( self::class, 'sanitize_youtube_url' ),
				'default'           => '',
			)
		);
	}

	public static function is_public( int $song_id ): bool {
		if ( $song_id <= 0 ) {
			return false;
		}

		return (bool) get_post_meta( $song_id, '_choir_is_public', true );
	}

	public static function set_public( int $song_id, bool $is_public ): void {
		if ( $song_id <= 0 ) {
			return;
		}

		if ( $is_public ) {
			update_post_meta( $song_id, '_choir_is_public', 1 );
			return;
		}

		delete_post_meta( $song_id, '_choir_is_public' );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function public_songs_meta_query(): array {
		return array(
			array(
				'key'     => '_choir_is_public',
				'value'   => '1',
				'compare' => '=',
			),
		);
	}

	/**
	 * @return WP_Post[]
	 */
	public static function get_tracks_for_song( int $song_id ): array {
		$tracks = get_posts(
			array(
				'post_type'      => self::TRACK,
				'post_parent'    => $song_id,
				'posts_per_page' => -1,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				'post_status'    => 'publish',
			)
		);

		return is_array( $tracks ) ? $tracks : array();
	}

	public static function get_audio_url( int $track_id ): string {
		$attachment_id = (int) get_post_meta( $track_id, '_choir_audio_id', true );
		if ( $attachment_id <= 0 ) {
			return '';
		}

		$url = wp_get_attachment_url( $attachment_id );
		return is_string( $url ) ? self::align_attachment_url_scheme( $url ) : '';
	}

	public static function get_score_pdf_id( int $song_id ): int {
		return (int) get_post_meta( $song_id, '_choir_score_pdf_id', true );
	}

	public static function get_score_pdf_url( int $song_id ): string {
		$attachment_id = self::get_score_pdf_id( $song_id );
		if ( $attachment_id <= 0 ) {
			return '';
		}

		$mime = get_post_mime_type( $attachment_id );
		if ( 'application/pdf' !== $mime ) {
			return '';
		}

		$url = wp_get_attachment_url( $attachment_id );
		return is_string( $url ) ? self::align_attachment_url_scheme( $url ) : '';
	}

	/**
	 * Stored watch/share URL for a YouTube track source.
	 */
	public static function get_track_youtube_url( int $track_id ): string {
		if ( $track_id <= 0 ) {
			return '';
		}

		return self::sanitize_youtube_url( (string) get_post_meta( $track_id, '_choir_youtube_url', true ) );
	}

	/**
	 * Track media source: audio (default) or youtube.
	 */
	public static function get_track_source( int $track_id ): string {
		if ( $track_id <= 0 ) {
			return 'audio';
		}

		return self::sanitize_track_source( (string) get_post_meta( $track_id, '_choir_source', true ) );
	}

	public static function sanitize_track_source( mixed $value ): string {
		$source = is_string( $value ) ? sanitize_key( $value ) : 'audio';
		return 'youtube' === $source ? 'youtube' : 'audio';
	}

	/**
	 * 11-character YouTube video id for a track, or empty.
	 */
	public static function get_track_youtube_video_id( int $track_id ): string {
		return self::parse_youtube_video_id( self::get_track_youtube_url( $track_id ) );
	}

	/**
	 * Official embed URL for a YouTube track (https://www.youtube.com/embed/…).
	 */
	public static function get_track_youtube_embed_url( int $track_id ): string {
		$id = self::get_track_youtube_video_id( $track_id );
		if ( '' === $id ) {
			return '';
		}

		return 'https://www.youtube.com/embed/' . rawurlencode( $id );
	}

	/**
	 * Whether the song has at least one playable YouTube track.
	 */
	public static function song_has_youtube_track( int $song_id ): bool {
		foreach ( self::get_tracks_for_song( $song_id ) as $track ) {
			$track_id = (int) $track->ID;
			if ( 'youtube' === self::get_track_source( $track_id ) && '' !== self::get_track_youtube_video_id( $track_id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Keep only recognisable YouTube watch/share URLs.
	 */
	public static function sanitize_youtube_url( mixed $value ): string {
		$url = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $url ) {
			return '';
		}

		$url = esc_url_raw( $url );
		if ( '' === $url || '' === self::parse_youtube_video_id( $url ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Extract a YouTube video id from common URL shapes.
	 */
	public static function parse_youtube_video_id( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}

		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}

		$host = strtolower( (string) $parts['host'] );
		$host = preg_replace( '/^www\./', '', $host ) ?? $host;
		$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';

		if ( 'youtu.be' === $host ) {
			$segment = trim( $path, '/' );
			$segment = explode( '/', $segment )[0] ?? '';
			return self::is_youtube_video_id( $segment ) ? $segment : '';
		}

		if ( ! in_array( $host, array( 'youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com' ), true ) ) {
			return '';
		}

		if ( preg_match( '#/(?:embed|shorts|live|v)/([A-Za-z0-9_-]{11})#', $path, $matches ) ) {
			return $matches[1];
		}

		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( (string) $parts['query'], $query );
		}

		if ( isset( $query['v'] ) && is_string( $query['v'] ) && self::is_youtube_video_id( $query['v'] ) ) {
			return $query['v'];
		}

		return '';
	}

	private static function is_youtube_video_id( string $id ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9_-]{11}$/', $id );
	}

	public static function get_voice_label( int $track_id ): string {
		$slug = (string) get_post_meta( $track_id, '_choir_voice_slug', true );
		if ( '' === $slug ) {
			return __( 'Other', 'compath-choir-rehearsal' );
		}

		return Choir_Rehearsal_Voice_Types::get_label( $slug );
	}

	/**
	 * Whether a submitted track row belongs to this song and the user may change it.
	 *
	 * Callers pass the loaded row so the rule can be tested without WordPress.
	 * `allowed` is the result of current_user_can() for edit_post or delete_post.
	 *
	 * @param array{exists?:bool,post_type?:string,post_parent?:int,allowed?:bool} $track
	 */
	public static function submitted_track_belongs_to_song( int $track_id, int $song_id, array $track ): bool {
		if ( $track_id <= 0 || $song_id <= 0 || empty( $track['exists'] ) || empty( $track['allowed'] ) ) {
			return false;
		}

		if ( self::TRACK !== (string) ( $track['post_type'] ?? '' ) ) {
			return false;
		}

		return (int) ( $track['post_parent'] ?? 0 ) === $song_id;
	}

	/**
	 * Whether a submitted attachment may be stored on a song or track.
	 *
	 * A new file must be an attachment of the expected kind. Editors pass edit_post.
	 * Voice Leaders do not have edit_posts, so an attachment they uploaded is
	 * accepted when they have upload_files and they are its author.
	 * A file already linked to a song the user can edit may stay linked on save.
	 *
	 * @param array{exists?:bool,post_type?:string,mime?:string,can_edit?:bool,owns_upload?:bool} $attachment
	 */
	public static function submitted_attachment_may_be_linked( array $attachment, string $kind, bool $already_linked ): bool {
		if ( empty( $attachment['exists'] ) || 'attachment' !== (string) ( $attachment['post_type'] ?? '' ) ) {
			return false;
		}

		$mime = (string) ( $attachment['mime'] ?? '' );
		if ( 'pdf' === $kind ) {
			$mime_ok = 'application/pdf' === $mime;
		} elseif ( 'audio' === $kind ) {
			$mime_ok = str_starts_with( $mime, 'audio/' ) || 'video/webm' === $mime;
		} else {
			return false;
		}

		if ( ! $mime_ok ) {
			return false;
		}

		return ! empty( $attachment['can_edit'] ) || ! empty( $attachment['owns_upload'] ) || $already_linked;
	}

	public static function user_may_update_track( int $track_id, int $song_id ): bool {
		return self::user_may_change_track( $track_id, $song_id, 'edit_post' );
	}

	public static function user_may_delete_track( int $track_id, int $song_id ): bool {
		return self::user_may_change_track( $track_id, $song_id, 'delete_post' );
	}

	public static function sanitize_linked_audio_id( $value ): int {
		$audio_id = absint( $value );
		if ( $audio_id <= 0 || ! self::user_may_link_audio( $audio_id ) ) {
			return 0;
		}

		return $audio_id;
	}

	public static function sanitize_linked_pdf_id( $value ): int {
		$pdf_id = absint( $value );
		if ( $pdf_id <= 0 || ! self::user_may_link_pdf( $pdf_id ) ) {
			return 0;
		}

		return $pdf_id;
	}

	public static function user_may_link_audio( int $audio_id, int $song_id = 0, int $track_id = 0 ): bool {
		if ( $audio_id <= 0 ) {
			return false;
		}

		$already = false;
		if ( $track_id > 0 && $song_id > 0 && self::user_may_update_track( $track_id, $song_id ) ) {
			$already = (int) get_post_meta( $track_id, '_choir_audio_id', true ) === $audio_id;
		}
		if ( ! $already ) {
			$already = self::attachment_is_on_editable_song( $audio_id, '_choir_audio_id', self::TRACK );
		}

		return self::submitted_attachment_may_be_linked( self::attachment_snapshot( $audio_id ), 'audio', $already );
	}

	public static function user_may_link_pdf( int $pdf_id, int $song_id = 0 ): bool {
		if ( $pdf_id <= 0 ) {
			return false;
		}

		$already = false;
		if ( $song_id > 0 && current_user_can( 'edit_post', $song_id ) && self::get_score_pdf_id( $song_id ) === $pdf_id ) {
			$song = get_post( $song_id );
			$already = $song instanceof WP_Post && self::SONG === $song->post_type;
		}
		if ( ! $already ) {
			$already = self::attachment_is_on_editable_song( $pdf_id, '_choir_score_pdf_id', self::SONG );
		}

		return self::submitted_attachment_may_be_linked( self::attachment_snapshot( $pdf_id ), 'pdf', $already );
	}

	private static function user_may_change_track( int $track_id, int $song_id, string $cap ): bool {
		$track = get_post( $track_id );

		return self::submitted_track_belongs_to_song(
			$track_id,
			$song_id,
			array(
				'exists'      => $track instanceof WP_Post,
				'post_type'   => $track instanceof WP_Post ? (string) $track->post_type : '',
				'post_parent' => $track instanceof WP_Post ? (int) $track->post_parent : 0,
				'allowed'     => $track instanceof WP_Post && current_user_can( $cap, $track_id ),
			)
		);
	}

	/**
	 * @return array{exists:bool,post_type:string,mime:string,can_edit:bool,owns_upload:bool}
	 */
	private static function attachment_snapshot( int $attachment_id ): array {
		$post    = get_post( $attachment_id );
		$mime    = $post instanceof WP_Post ? get_post_mime_type( $post ) : '';
		$user_id = get_current_user_id();

		return array(
			'exists'      => $post instanceof WP_Post,
			'post_type'   => $post instanceof WP_Post ? (string) $post->post_type : '',
			'mime'        => is_string( $mime ) ? $mime : '',
			'can_edit'    => $post instanceof WP_Post && current_user_can( 'edit_post', $attachment_id ),
			'owns_upload' => $post instanceof WP_Post
				&& $user_id > 0
				&& (int) $post->post_author === $user_id
				&& current_user_can( 'upload_files' ),
		);
	}

	/**
	 * True when this attachment is already the score or track audio of a song the user can edit.
	 */
	private static function attachment_is_on_editable_song( int $attachment_id, string $meta_key, string $owner_type ): bool {
		if ( $attachment_id <= 0 ) {
			return false;
		}

		$owner_ids = get_posts(
			array(
				'post_type'              => $owner_type,
				'post_status'            => 'any',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					array(
						'key'     => $meta_key,
						'value'   => $attachment_id,
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		if ( ! is_array( $owner_ids ) ) {
			return false;
		}

		foreach ( $owner_ids as $owner_id ) {
			$owner_id = (int) $owner_id;
			if ( self::TRACK === $owner_type ) {
				$song_id = (int) wp_get_post_parent_id( $owner_id );
				$song    = $song_id > 0 ? get_post( $song_id ) : null;
				if ( $song instanceof WP_Post && self::SONG === $song->post_type && current_user_can( 'edit_post', $song_id ) ) {
					return true;
				}
				continue;
			}

			$song = get_post( $owner_id );
			if ( $song instanceof WP_Post && self::SONG === $song->post_type && current_user_can( 'edit_post', $owner_id ) ) {
				return true;
			}
		}

		return false;
	}
}
