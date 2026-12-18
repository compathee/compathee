<?php
/**
 * The rehearsal site .htaccess in git is the live ruleset, and the
 * cPanel PHP INI block stays out of git but is prepended at deploy.
 *
 * Run: php choir-rehearsal/tests/rehearsal-htaccess-test.php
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

$root = dirname(__DIR__, 2);
$ht_path = $root . '/choir-rehearsal/docs/deploy/.htaccess';
$raw = (string) file_get_contents($ht_path);
$allow = ' # // pragma: allowlist secret';
$ht = str_replace($allow, '', $raw);
$workflow = (string) file_get_contents($root . '/.github/workflows/deploy-rehearsal-site.yml');
$script = $root . '/scripts/preserve-cpanel-htaccess.py';

check('cPanel PHP INI block is not in git', !str_contains($ht, 'cPanel-generated') && !str_contains($ht, 'php_value error_log') && !str_contains($ht, '/home/'));
check('allowlist comments are stripped before the hash', $raw !== $ht && !str_contains($ht, 'pragma: allowlist secret'));
check(
	'exact live site rules',
	hash('sha256', $ht) === '02357a2c8aecdb16c8ce8dd19d8eba24a305c7f684ba15220fb22bf70976fec6'
);

$rules = array(
	'# --- rehearsal site rules (from dist/.htaccess) ---',
	'DirectoryIndex index.html index.htm',
	'Options -Indexes +FollowSymLinks',
	'RewriteEngine On',
	'RewriteCond %{HTTPS} !=on',
	'RewriteCond %{HTTP:X-Forwarded-Proto} !=https',
	'RewriteRule ^ https://rehearsal.compath.ee%{REQUEST_URI} [R=308,L]', // pragma: allowlist secret
	'RewriteRule ^api/ - [L]',
	'RewriteCond %{QUERY_STRING} (?:^|&)lang=(?:en|eng)(?:&|$) [NC]',
	'RewriteRule ^ /? [R=301,L,CO=choir-rehearsal-lang:en:rehearsal.compath.ee:525600:/]', // pragma: allowlist secret
	'RewriteCond %{QUERY_STRING} (?:^|&)lang=(?:et|est)(?:&|$) [NC]',
	'RewriteRule ^ /et/? [R=301,L,CO=choir-rehearsal-lang:et:rehearsal.compath.ee:525600:/]', // pragma: allowlist secret
	'RewriteCond %{QUERY_STRING} (?:^|&)lang=(?:ru|rus)(?:&|$) [NC]',
	'RewriteRule ^ /ru/? [R=301,L,CO=choir-rehearsal-lang:ru:rehearsal.compath.ee:525600:/]', // pragma: allowlist secret
	'RewriteCond %{QUERY_STRING} (?:^|&)lang=(?:de|deu|ger)(?:&|$) [NC]',
	'RewriteRule ^ /de/? [R=301,L,CO=choir-rehearsal-lang:de:rehearsal.compath.ee:525600:/]', // pragma: allowlist secret
	'RewriteCond %{QUERY_STRING} (?:^|&)lang=(?:fr|fra|fre)(?:&|$) [NC]',
	'RewriteRule ^ /fr/? [R=301,L,CO=choir-rehearsal-lang:fr:rehearsal.compath.ee:525600:/]', // pragma: allowlist secret
	'RewriteCond %{QUERY_STRING} (?:^|&)lang=(?:it|ita)(?:&|$) [NC]',
	'RewriteRule ^ /it/? [R=301,L,CO=choir-rehearsal-lang:it:rehearsal.compath.ee:525600:/]', // pragma: allowlist secret
	'RewriteCond %{QUERY_STRING} (?:^|&)lang=(?:es|esp|spa)(?:&|$) [NC]',
	'RewriteRule ^ /es/? [R=301,L,CO=choir-rehearsal-lang:es:rehearsal.compath.ee:525600:/]', // pragma: allowlist secret
	'RewriteCond %{QUERY_STRING} (?:^|&)lang=(?:sv|swe)(?:&|$) [NC]',
	'RewriteRule ^ /sv/? [R=301,L,CO=choir-rehearsal-lang:sv:rehearsal.compath.ee:525600:/]', // pragma: allowlist secret
	'RewriteCond %{QUERY_STRING} (?:^|&)lang=(?:fi|fin)(?:&|$) [NC]',
	'RewriteRule ^ /fi/? [R=301,L,CO=choir-rehearsal-lang:fi:rehearsal.compath.ee:525600:/]', // pragma: allowlist secret
	'Require all granted',
	'Order allow,deny',
	'Allow from all',
	'AddType image/svg+xml .svg',
	'AddType application/manifest+json .webmanifest',
	'AddType image/x-icon .ico',
	'Header always set Strict-Transport-Security "max-age=300"',
	'Header always set Content-Security-Policy "default-src \'self\'; script-src \'self\' \'unsafe-inline\'; style-src \'self\' \'unsafe-inline\'; img-src \'self\' data:; font-src \'self\'; connect-src \'self\' https://cdn.jsdelivr.net; manifest-src \'self\'; media-src \'self\'; object-src \'none\'; base-uri \'self\'; form-action \'self\'; frame-ancestors \'self\'; upgrade-insecure-requests"',
	'Header always set X-Content-Type-Options "nosniff"',
	'Header always set Referrer-Policy "strict-origin-when-cross-origin"',
	'Header always set X-Frame-Options "SAMEORIGIN"',
);
$cursor = 0;
$in_order = true;
foreach ($rules as $rule) {
	$at = strpos($ht, $rule, $cursor);
	if ($at === false) {
		$in_order = false;
		echo "MISSING $rule\n";
		break;
	}
	$cursor = $at + strlen($rule);
}
check('site rules in live order', $in_order);
check('nine language redirects', substr_count($ht, 'R=301,L,CO=choir-rehearsal-lang:') === 9);
check('api passthrough before language redirects', strpos($ht, 'RewriteRule ^api/ - [L]') < strpos($ht, 'lang=(?:en|eng)'));
check(
	'HSTS header is max-age=300',
	preg_match_all('/^\tHeader always set Strict-Transport-Security "max-age=300"$/m', $ht) === 1
);

$copy_at = strpos($workflow, 'cp choir-rehearsal/docs/deploy/.htaccess deploy/.htaccess');
$script_hits = array();
$offset = 0;
while (false !== ($at = strpos($workflow, 'scripts/preserve-cpanel-htaccess.py', $offset))) {
	$script_hits[] = $at;
	$offset = $at + 1;
}
$upload_at = strpos($workflow, 'SamKirkland/FTP-Deploy-Action');
check(
	'deploy strips allowlist comments, then prepends the live cPanel block',
	$copy_at !== false
	&& count($script_hits) === 3
	&& $upload_at !== false
	&& $copy_at < $script_hits[0]
	&& $script_hits[0] < $script_hits[1]
	&& $script_hits[2] < $upload_at
	&& str_contains($workflow, '--strip-allowlist')
	&& str_contains($workflow, '--classify-fetch')
	&& str_contains($workflow, 'refusing to upload a copy that would drop the cPanel PHP INI block')
);
$acquire_at = strpos($workflow, 'rehearsal-deploy-lock.sh acquire');
$release_at = strpos($workflow, 'rehearsal-deploy-lock.sh release');
check(
	'deploys wait on an ftp lock instead of a one-slot queue',
	!preg_match('/^concurrency:/m', $workflow)
	&& $acquire_at !== false
	&& $release_at !== false
	&& $acquire_at < $copy_at
	&& $upload_at < $release_at
	&& str_contains($workflow, "if: always()\n")
	&& str_contains($workflow, 'command -v lftp')
);
$lock_script = $root . '/scripts/rehearsal-deploy-lock.sh';
$defaults = array();
exec('bash ' . escapeshellarg($lock_script) . ' defaults 2>&1', $defaults, $defaults_code);
$default_parts = preg_split('/\s+/', trim($defaults[0] ?? ''));
check(
	'a waiter outlasts a stale lock',
	$defaults_code === 0
	&& count($default_parts) === 2
	&& (int) $default_parts[0] > (int) $default_parts[1]
);
$lock_body = (string) file_get_contents($lock_script);
check(
	'a steal renames the observed stamp before deleting it',
	str_contains($lock_body, 'mv .deploy-lock/stamp')
	&& str_contains($lock_body, 'stamp changed')
);
check(
	'a transfer error does not count as an empty lock',
	str_contains($lock_body, 'return 10')
	&& str_contains($lock_body, 'return 2')
	&& str_contains($lock_body, 'empty_since=""')
);
check(
	'claim downloads replace the previous local stamp',
	str_contains($lock_body, 'set xfer:clobber on')
	&& str_contains($lock_body, 'rm -f "$local_path"')
	&& str_contains($lock_body, 'glob rm .deploy-lock/stamp.claim.*')
	&& str_contains($lock_body, 'return 11')
	&& !str_contains($lock_body, "rm .deploy-lock/stamp\n")
);
$classify = $root . '/scripts/preserve-cpanel-htaccess.py';
$log_dir = sys_get_temp_dir() . '/rehearsal-lftp-' . getmypid();
mkdir($log_dir);

function classify_log(string $script, string $dir, string $name, string $body): int {
	$path = $dir . '/' . $name;
	file_put_contents($path, $body);
	exec('python3 ' . escapeshellarg($script) . ' --classify-fetch ' . escapeshellarg($path) . ' 2>&1', $out, $code);
	return $code;
}

check(
	'get of a missing htaccess is absent',
	classify_log($classify, $log_dir, 'missing.log', "get: Access failed: 550 .htaccess: No such file or directory\n") === 0
);
check(
	'a missing remote directory is not a missing htaccess',
	classify_log($classify, $log_dir, 'cd.log', "cd: Access failed: 550 /domains/example/public_html: No such file or directory\n") === 1
);
check(
	'an unreadable htaccess is not treated as absent',
	classify_log($classify, $log_dir, 'denied.log', "get: Access failed: 550 .htaccess: Permission denied\n") === 1
);
exec('rm -rf ' . escapeshellarg($log_dir));

$block = implode("\n", array(
	'# BEGIN cPanel-generated php ini directives, do not edit',
	'# Manual editing of this file may result in unexpected behavior.',
	'<IfModule php8_module>',
	'   php_value error_log "/home/example/logs/php.error.log"',
	'   php_flag log_errors On',
	'</IfModule>',
	'# END cPanel-generated php ini directives, do not edit',
	'',
));
$tmp = sys_get_temp_dir() . '/rehearsal-htaccess-' . getmypid();
mkdir($tmp);
$remote = $tmp . '/remote.htaccess';
$site = $tmp . '/site.htaccess';

function run_merge(string $script, string $remote, string $site): int {
	$cmd = 'python3 ' . escapeshellarg($script) . ' ' . escapeshellarg($remote) . ' ' . escapeshellarg($site) . ' 2>&1';
	exec($cmd, $out, $code);
	return $code;
}

file_put_contents($remote, $block . "DirectoryIndex old.html\n");
file_put_contents($site, $ht);
check('merge exits 0', run_merge($script, $remote, $site) === 0);
$merged = (string) file_get_contents($site);
check('merge keeps the cPanel block', str_starts_with($merged, "# BEGIN cPanel-generated php ini directives, do not edit\n"));
check('merge separates the block with one blank line', str_contains($merged, "# END cPanel-generated php ini directives, do not edit\n\n# --- rehearsal site rules"));
check('merge replaces old site rules', str_ends_with($merged, $ht) && !str_contains($merged, 'DirectoryIndex old.html'));
check('merged file has no second cPanel block', substr_count($merged, '# BEGIN cPanel-generated') === 1);

file_put_contents($site, $ht);
$missing = $tmp . '/missing.htaccess';
check('missing remote leaves site rules', run_merge($script, $missing, $site) === 0 && file_get_contents($site) === $ht);

file_put_contents($remote, "DirectoryIndex index.html\n");
file_put_contents($site, $ht);
check('remote without the block leaves site rules', run_merge($script, $remote, $site) === 0 && file_get_contents($site) === $ht);

$crlf = str_replace("\n", "\r\n", rtrim($block)) . "\r\n";
file_put_contents($remote, $crlf . "OLD\r\n");
file_put_contents($site, $ht);
check('crlf block merge exits 0', run_merge($script, $remote, $site) === 0);
$crlf_merged = (string) file_get_contents($site);
check(
	'crlf block stays intact ahead of site rules',
	str_starts_with($crlf_merged, str_replace("\n", "\r\n", rtrim($block)) . "\r\n\r\n")
	&& str_ends_with($crlf_merged, $ht)
	&& !str_contains($crlf_merged, 'OLD')
);

file_put_contents($site, "# BEGIN cPanel-generated php ini directives, do not edit\n" . $ht);
$before = (string) file_get_contents($site);
check('site source that already has the block is rejected', run_merge($script, $remote, $site) === 1 && file_get_contents($site) === $before);

$live = $block . "\n" . $ht;
file_put_contents($remote, $live);
file_put_contents($site, $ht);
check('merge of a live-shaped file exits 0', run_merge($script, $remote, $site) === 0);
check('live-shaped merge is byte-identical', file_get_contents($site) === $live);

exec('rm -rf ' . escapeshellarg($tmp));

exit($fail > 0 ? 1 : 0);
