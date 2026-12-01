<?php
/**
 * Song save must not update or delete a post ID that is not this song's track.
 *
 * Run: php choir-rehearsal/tests/track-id-guard-test.php
 */

declare(strict_types=1);

define('ABSPATH', __DIR__);

require dirname(__DIR__) . '/includes/class-post-types.php';

$fail = 0;

function check(string $name, bool $ok): void {
	global $fail;
	echo ($ok ? 'PASS' : 'FAIL') . " $name\n";
	if (!$ok) {
		$fail++;
	}
}

$song_id = 50;
$track = array(
	'exists' => true,
	'post_type' => Choir_Rehearsal_Post_Types::TRACK,
	'post_parent' => $song_id,
	'allowed' => true,
);

check(
	'owned track may be updated',
	Choir_Rehearsal_Post_Types::submitted_track_belongs_to_song(10, $song_id, $track)
);

check(
	'missing track is rejected',
	!Choir_Rehearsal_Post_Types::submitted_track_belongs_to_song(10, $song_id, array('exists' => false, 'post_type' => 'choir_track', 'post_parent' => $song_id, 'allowed' => true))
);

check(
	'page id is rejected',
	!Choir_Rehearsal_Post_Types::submitted_track_belongs_to_song(10, $song_id, array('exists' => true, 'post_type' => 'page', 'post_parent' => 0, 'allowed' => false))
);

check(
	'page id is rejected even if a cap check was skipped',
	!Choir_Rehearsal_Post_Types::submitted_track_belongs_to_song(10, $song_id, array('exists' => true, 'post_type' => 'page', 'post_parent' => $song_id, 'allowed' => true))
);

check(
	'another songs track is rejected',
	!Choir_Rehearsal_Post_Types::submitted_track_belongs_to_song(10, $song_id, array('exists' => true, 'post_type' => 'choir_track', 'post_parent' => 99, 'allowed' => true))
);

check(
	'track without edit or delete cap is rejected',
	!Choir_Rehearsal_Post_Types::submitted_track_belongs_to_song(10, $song_id, array('exists' => true, 'post_type' => 'choir_track', 'post_parent' => $song_id, 'allowed' => false))
);

check(
	'zero id is rejected',
	!Choir_Rehearsal_Post_Types::submitted_track_belongs_to_song(0, $song_id, $track)
);

$own_audio = array(
	'exists' => true,
	'post_type' => 'attachment',
	'mime' => 'audio/mpeg',
	'can_edit' => true,
);
check('editable audio attachment may be linked', Choir_Rehearsal_Post_Types::submitted_attachment_may_be_linked($own_audio, 'audio', false));
check(
	'private audio already on an editable song may stay',
	Choir_Rehearsal_Post_Types::submitted_attachment_may_be_linked(array('exists' => true, 'post_type' => 'attachment', 'mime' => 'audio/wav', 'can_edit' => false), 'audio', true)
);
check(
	'uploader without edit_posts may link their own audio',
	Choir_Rehearsal_Post_Types::submitted_attachment_may_be_linked(array('exists' => true, 'post_type' => 'attachment', 'mime' => 'audio/mpeg', 'can_edit' => false, 'owns_upload' => true), 'audio', false)
);
check(
	'uploader without edit_posts may link their own pdf',
	Choir_Rehearsal_Post_Types::submitted_attachment_may_be_linked(array('exists' => true, 'post_type' => 'attachment', 'mime' => 'application/pdf', 'can_edit' => false, 'owns_upload' => true), 'pdf', false)
);
check(
	'foreign audio attachment is rejected',
	!Choir_Rehearsal_Post_Types::submitted_attachment_may_be_linked(array('exists' => true, 'post_type' => 'attachment', 'mime' => 'audio/mpeg', 'can_edit' => false, 'owns_upload' => false), 'audio', false)
);
check(
	'non-audio attachment is rejected',
	!Choir_Rehearsal_Post_Types::submitted_attachment_may_be_linked(array('exists' => true, 'post_type' => 'attachment', 'mime' => 'image/jpeg', 'can_edit' => true), 'audio', false)
);
check(
	'a page is not an audio attachment',
	!Choir_Rehearsal_Post_Types::submitted_attachment_may_be_linked(array('exists' => true, 'post_type' => 'page', 'mime' => 'audio/mpeg', 'can_edit' => true), 'audio', true)
);
check(
	'editable pdf attachment may be linked',
	Choir_Rehearsal_Post_Types::submitted_attachment_may_be_linked(array('exists' => true, 'post_type' => 'attachment', 'mime' => 'application/pdf', 'can_edit' => true), 'pdf', false)
);
check(
	'foreign pdf attachment is rejected',
	!Choir_Rehearsal_Post_Types::submitted_attachment_may_be_linked(array('exists' => true, 'post_type' => 'attachment', 'mime' => 'application/pdf', 'can_edit' => false), 'pdf', false)
);
check(
	'existing pdf on an editable song may stay',
	Choir_Rehearsal_Post_Types::submitted_attachment_may_be_linked(array('exists' => true, 'post_type' => 'attachment', 'mime' => 'application/pdf', 'can_edit' => false), 'pdf', true)
);

$admin = (string) file_get_contents(dirname(__DIR__) . '/includes/class-admin.php');
$types = (string) file_get_contents(dirname(__DIR__) . '/includes/class-post-types.php');
$recording = (string) file_get_contents(dirname(__DIR__) . '/includes/class-recording.php');
$readme = (string) file_get_contents(dirname(__DIR__) . '/readme.txt');

$update_at = strpos($admin, 'wp_update_post( $track_data, true )');
$guard_at = strpos($admin, 'Choir_Rehearsal_Post_Types::user_may_update_track( $track_id, $post_id )');
$delete_at = strpos($admin, 'wp_delete_post( $existing_id, true )');
$delete_guard_at = strpos($admin, 'Choir_Rehearsal_Post_Types::user_may_delete_track( $existing_id, $post_id )');

check('track update is guarded before wp_update_post', is_int($update_at) && is_int($guard_at) && $guard_at < $update_at);
check('track delete is guarded before wp_delete_post', is_int($delete_at) && is_int($delete_guard_at) && $delete_guard_at < $delete_at);
check(
	'wp_update_post sits inside the ownership check',
	(bool) preg_match(
		'/if \( \$track_id > 0 && Choir_Rehearsal_Post_Types::user_may_update_track\( \$track_id, \$post_id \) \) \{\s*\$track_data\[\'ID\'\] = \$track_id;\s*(?:\/\/[^\n]*\n\s*)?\$new_id\s+= wp_update_post\( \$track_data, true \);/s',
		$admin
	)
);
check('pdf ids are checked before they are stored', str_contains($admin, 'Choir_Rehearsal_Post_Types::user_may_link_pdf( $pdf_id, $post_id )'));
check('audio ids are checked before they are stored', str_contains($admin, 'Choir_Rehearsal_Post_Types::user_may_link_audio( $audio_id, $post_id, $track_id )'));
check('rest audio meta is not a bare absint', str_contains($types, "'sanitize_callback' => array( self::class, 'sanitize_linked_audio_id' )"));
check('rest pdf meta is not a bare absint', str_contains($types, "'sanitize_callback' => array( self::class, 'sanitize_linked_pdf_id' )"));
check('recording upload requires a song', str_contains($recording, 'Choir_Rehearsal_Post_Types::SONG !== $song->post_type') && str_contains($recording, "current_user_can( 'edit_post', \$post_id )"));
check('readme credits the reporter', str_contains($readme, 'Thanks to Naoki Kawahigashi.'));
check('readme stable tag is 0.4.76', str_contains($readme, 'Stable tag: 0.4.76'));

exit($fail > 0 ? 1 : 0);
