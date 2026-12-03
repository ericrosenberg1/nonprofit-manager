<?php
/**
 * The push gate itself: scripts/check-lockstep.sh, .githooks/infra-leak-guard.sh,
 * the hooks path, and the rigs' NEEDS stops.
 *
 * Until 2026-12-02 a push from a worktree under ~/Code/npm-wt/ skipped the Pro
 * and site lockstep checks with a "skip:" line and exit 0, a missing leak guard
 * let every push through, and rigs reported a missing theme as a FAIL in the
 * code under test. This builds throwaway repo layouts under the system temp
 * folder and runs the real scripts against them.
 *
 * Run: php tests/test-push-gate.php
 */

$pass = 0;
$fail = 0;
function check( $label, $expected, $actual ) {
	global $pass, $fail;
	if ( $expected === $actual ) {
		$pass++;
		echo "  PASS  $label\n";
	} else {
		$fail++;
		echo "  FAIL  $label: expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . "\n";
	}
}

$root = dirname( __DIR__ );
$tmp  = sys_get_temp_dir() . '/npmp-push-gate-' . getmypid();
mkdir( $tmp . '/home', 0700, true );

/**
 * Runs a command with extra env, returns [exit code, output].
 */
function run( $cmd, $env = array() ) {
	$base = array( 'PATH' => getenv( 'PATH' ), 'HOME' => $GLOBALS['tmp'] . '/home' );
	$p    = proc_open( $cmd, array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes, null, array_merge( $base, $env ) );
	$out  = stream_get_contents( $pipes[1] ) . stream_get_contents( $pipes[2] );
	return array( proc_close( $p ), $out );
}

function fake_free( $dir, $ver ) {
	mkdir( $dir, 0700, true );
	file_put_contents( "$dir/nonprofit-manager.php", "<?php\n/**\n * Plugin Name: Nonprofit Manager\n * Version: $ver\n */\n" );
	file_put_contents( "$dir/readme.txt", "=== Nonprofit Manager ===\nStable tag: $ver\n" );
	mkdir( "$dir/scripts" );
	copy( $GLOBALS['root'] . '/scripts/check-lockstep.sh', "$dir/scripts/check-lockstep.sh" );
	chmod( "$dir/scripts/check-lockstep.sh", 0755 );
}

function fake_pro( $dir, $ver ) {
	mkdir( $dir, 0700, true );
	file_put_contents( "$dir/nonprofit-manager-pro.php", "<?php\n/**\n * Plugin Name: Nonprofit Manager Pro\n * Version: $ver\n */\ndefine( 'NPMP_PRO_VERSION', '$ver' );\ndefine( 'NPMP_PRO_MIN_FREE_VERSION', '2026.1.1' );\n" );
}

$lockstep = 'scripts/check-lockstep.sh';

echo "Lockstep: every repo found\n";
fake_free( "$tmp/a/nonprofit-manager", '2026.12.1' );
fake_pro( "$tmp/a/nonprofit-manager-pro", '2026.12.1' );
list( $code, $out ) = run( "$tmp/a/nonprofit-manager/$lockstep", array( 'NPM_ALLOW_MISSING_REPOS' => '1' ) );
check( 'Pro beside free is found with no PRO_DIR', true, false !== strpos( $out, "using Pro   $tmp/a/nonprofit-manager-pro" ) || false !== strpos( $out, 'using Pro   ' . realpath( "$tmp/a/nonprofit-manager-pro" ) ) );
check( 'matching versions pass', true, false !== strpos( $out, 'free and Pro are in lockstep (2026.12.1)' ) );

echo "Lockstep: a missing repo fails\n";
fake_free( "$tmp/b/nonprofit-manager", '2026.12.1' );
list( $code, $out ) = run( "$tmp/b/nonprofit-manager/$lockstep" );
check( 'exit 1 with no Pro and no site', 1, $code );
check( 'names PRO_DIR as the fix', true, false !== strpos( $out, 'FAIL  Pro plugin not found. Set PRO_DIR' ) );
check( 'names SITE_DIR as the fix', true, false !== strpos( $out, 'Set SITE_DIR' ) );
check( 'never a bare skip line', false, false !== strpos( $out, '  skip:' ) );
list( $code, $out ) = run( "$tmp/b/nonprofit-manager/$lockstep", array( 'NPM_ALLOW_MISSING_REPOS' => '1' ) );
check( 'NPM_ALLOW_MISSING_REPOS=1 turns it into a named skip, exit 0', array( 0, true ), array( $code, false !== strpos( $out, 'skip: Pro plugin not found (NPM_ALLOW_MISSING_REPOS=1)' ) ) );

echo "Lockstep: the variables win, and a wrong one fails\n";
fake_pro( "$tmp/b/elsewhere-pro", '2026.12.2' );
list( $code, $out ) = run( "$tmp/b/nonprofit-manager/$lockstep", array( 'PRO_DIR' => "$tmp/b/elsewhere-pro", 'NPM_ALLOW_MISSING_REPOS' => '1' ) );
check( 'PRO_DIR picks the Pro checkout', true, false !== strpos( $out, 'NOT in lockstep' ) && false !== strpos( $out, '2026.12.2' ) );
check( 'and a mismatch fails', 1, $code );
list( $code, $out ) = run( "$tmp/b/nonprofit-manager/$lockstep", array( 'PRO_DIR' => "$tmp/b/nowhere", 'NPM_ALLOW_MISSING_REPOS' => '1' ) );
check( 'PRO_DIR naming no repo fails even with the skip variable', array( 1, true ), array( $code, false !== strpos( $out, "PRO_DIR=$tmp/b/nowhere holds no nonprofit-manager-pro.php" ) ) );

echo "Lockstep: a worktree finds Pro beside its main checkout\n";
$git = 'git -c user.name=t -c user.email=t@example.org -c init.defaultBranch=main';
fake_free( "$tmp/c/main/nonprofit-manager", '2026.12.1' );
fake_pro( "$tmp/c/main/nonprofit-manager-pro", '2026.12.1' );
run( "cd $tmp/c/main/nonprofit-manager && $git init -q && $git add -A && $git commit -qm init && $git worktree add -q $tmp/c/wt/x" );
list( $code, $out ) = run( "$tmp/c/wt/x/$lockstep", array( 'NPM_ALLOW_MISSING_REPOS' => '1' ) );
check( 'Pro found through git common dir', true, 1 === preg_match( '#using Pro   \S*c/main/nonprofit-manager-pro#', $out ) );
check( 'and the worktree passes', 0, $code );

echo "Lockstep: a hook's GIT_DIR never answers for the other repos\n";
// git exports GIT_DIR to a pre-push hook. Until 2026-12-02 every `git -C <repo>` in the
// script then read the pushing repo, so the "using" lines named its branch for all three.
run( "cd $tmp/c/main/nonprofit-manager-pro && $git init -q -b probranch && $git add -A && $git commit -qm init" );
mkdir( "$tmp/c/other" );
run( "cd $tmp/c/other && $git init -q -b otherbranch && $git commit -q --allow-empty -m init" );
list( $code, $out ) = run( "cd $tmp/c/wt/x && $lockstep", array( 'NPM_ALLOW_MISSING_REPOS' => '1', 'GIT_DIR' => "$tmp/c/other/.git" ) );
check( 'Pro still found through the worktree common dir', 0, $code );
check( "Pro's line names Pro's own branch", true, 1 === preg_match( '#using Pro   \S*c/main/nonprofit-manager-pro \(probranch #', $out ) );
check( "no line names the hook repo's branch", false, false !== strpos( $out, 'otherbranch' ) );

echo "Lockstep: an unreadable version fails\n";
fake_free( "$tmp/d/nonprofit-manager", '2026.12.1' );
fake_pro( "$tmp/d/nonprofit-manager-pro", '2026.12.1' );
file_put_contents( "$tmp/d/nonprofit-manager/nonprofit-manager.php", "<?php\n" );
file_put_contents( "$tmp/d/nonprofit-manager/readme.txt", "\n" );
list( $code, $out ) = run( "$tmp/d/nonprofit-manager/$lockstep", array( 'NPM_ALLOW_MISSING_REPOS' => '1' ) );
check( 'empty free Version: line fails', array( 1, true ), array( $code, false !== strpos( $out, "can't read the Version: line" ) ) );

echo "Leak guard\n";
list( $code, $out ) = run( "$root/.githooks/infra-leak-guard.sh --pre-push", array( 'INFRA_LEAK_GUARD' => "$tmp/none" ) );
check( 'a missing guard blocks the push', 1, $code );
list( $code, $out ) = run( "$root/.githooks/infra-leak-guard.sh --pre-push", array( 'INFRA_LEAK_GUARD' => "$tmp/none", 'NPM_SKIP_LEAK_GUARD' => '1' ) );
check( 'NPM_SKIP_LEAK_GUARD=1 lets it through', 0, $code );

echo "Hooks path\n";
list( $code, $hooks ) = run( 'cd ' . escapeshellarg( $root ) . ' && git rev-parse --git-path hooks' );
$hooks = trim( $hooks );
$hooks = '/' === substr( $hooks, 0, 1 ) ? $hooks : $root . '/' . $hooks;
check( "git runs this checkout's .githooks (git config core.hooksPath .githooks)", realpath( $root . '/.githooks' ), realpath( $hooks ) );

echo "Rigs stop on a missing theme or plugin\n";
foreach ( array( 'newsletter-archive', 'event-sources', 'gift-sources', 'newsletter-importer', 'pmpro-importer', 'ultimate-member-importer', 'fluentcrm-importer', 'more-event-sources', 'email-image-formats' ) as $rig ) {
	$src = (string) file_get_contents( "$root/tests/rig/$rig.php" );
	check( "$rig.php prints NEEDS and exits 2", true, false !== strpos( $src, 'NEEDS' ) && false !== strpos( $src, 'exit( 2 )' ) );
	check( "$rig.php no longer checks its dependency as a PASS/FAIL line", 0, preg_match( "/\\\$ok\\( '[^']*(is active|theme to test with)/", $src ) );
}

run( 'rm -rf ' . escapeshellarg( $tmp ) );
printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
