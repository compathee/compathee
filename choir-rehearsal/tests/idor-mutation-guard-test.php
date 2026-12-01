<?php
/**
 * Every post update, permanent delete, and choir attachment-meta write must
 * say why that ID is safe. A new call without an idor-guard comment fails CI.
 *
 * Run: php choir-rehearsal/tests/idor-mutation-guard-test.php
 */

declare(strict_types=1);

$fail = 0;

function check(string $name, bool $ok): void {
	global $fail;
	echo ($ok ? 'PASS' : 'FAIL') . " $name\n";
	if (!$ok) {
		$fail++;
	}
}

/**
 * @return list<int> 1-based line numbers missing an idor-guard note.
 */
function unguarded_mutation_lines(string $source): array {
	$lines = preg_split("/\r\n|\n|\r/", $source);
	if (!is_array($lines)) {
		return array();
	}

	$hits = array();
	$count = count($lines);
	for ($i = 0; $i < $count; $i++) {
		$line = $lines[$i];
		$trimmed = ltrim($line);
		if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '#') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*')) {
			continue;
		}

		$needs = false;
		if (preg_match('/\bwp_(?:update_post|delete_post|delete_attachment)\s*\(/', $line)) {
			$needs = true;
		} elseif (preg_match('/\bupdate_post_meta\s*\(/', $line)) {
			$statement = $line;
			for ($j = $i + 1; $j < $count && $j < $i + 6 && !str_contains($statement, ');'); $j++) {
				$statement .= "\n" . $lines[$j];
			}
			if (preg_match("/'_choir_(?:audio_id|score_pdf_id)'/", $statement)) {
				$needs = true;
			}
		}
		if (!$needs) {
			continue;
		}

		$start = max(0, $i - 8);
		$window = implode("\n", array_slice($lines, $start, $i - $start + 1));
		if (!str_contains($window, 'idor-guard:')) {
			$hits[] = $i + 1;
		}
	}

	return $hits;
}

$bare = "wp_update_post( array( 'ID' => \$id ) );";
check('bare wp_update_post is flagged', array(1) === unguarded_mutation_lines($bare));

$noted = "// idor-guard: choir_track of this song, edit_post checked.\nwp_delete_post( \$id, true );";
check('idor-guard note satisfies the check', array() === unguarded_mutation_lines($noted));

$meta = "update_post_meta( \$id, '_choir_score_pdf_id', \$pdf );";
check('score meta write is flagged', array(1) === unguarded_mutation_lines($meta));

$roots = array(
	dirname(__DIR__) . '/includes',
	dirname(__DIR__) . '/uninstall.php',
	dirname(__DIR__, 2) . '/choir-rehearsal-pro/includes',
);

$files = array();
foreach ($roots as $root) {
	if (is_file($root)) {
		$files[] = $root;
		continue;
	}
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
	foreach ($iterator as $file) {
		if ($file instanceof SplFileInfo && $file->isFile() && str_ends_with($file->getFilename(), '.php')) {
			$files[] = $file->getPathname();
		}
	}
}

sort($files);
$unguarded = array();
foreach ($files as $file) {
	$source = file_get_contents($file);
	if (!is_string($source)) {
		$unguarded[] = $file . ' unreadable';
		continue;
	}
	foreach (unguarded_mutation_lines($source) as $line) {
		$unguarded[] = $file . ':' . $line;
	}
}

check(
	'every mutation names its idor-guard',
	array() === $unguarded
);
if ($unguarded !== array()) {
	foreach ($unguarded as $hit) {
		echo "  $hit\n";
	}
}

exit($fail > 0 ? 1 : 0);
