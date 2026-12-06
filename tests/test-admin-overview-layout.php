<?php
/**
 * The Overview's two cards fit the screen (review of PR 130).
 *
 * The features card had flex 0 0 auto, so it never shrank, and the Quick
 * Links card took a third of the row plus its padding and border in
 * content-box. At 1280px the page ran to 1,467px wide. Both cards now count
 * padding and border inside their width, and the features card takes what the
 * sidebar leaves.
 *
 * Run: php tests/test-admin-overview-layout.php
 */

require_once __DIR__ . '/bootstrap.php';

$css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/npmp-admin.css' );

/**
 * Body of the first rule whose selector line matches exactly.
 *
 * @param string $css      Stylesheet.
 * @param string $selector Selector text before " {".
 * @return string
 */
function ol_rule( $css, $selector ) {
	$pos = strpos( $css, "\n" . $selector . ' {' );
	if ( false === $pos ) {
		return '';
	}
	$start = strpos( $css, '{', $pos );
	return substr( $css, $start + 1, strpos( $css, '}', $start ) - $start - 1 );
}

$features = ol_rule( $css, '.npmp-features-card' );
$sidebar  = ol_rule( $css, '.npmp-sidebar-card' );

echo "Wide screens:\n";
check( 'features card shrinks and grows', true, false !== strpos( $features, 'flex: 1 1 0;' ) );
check( 'features card can go below its content width', true, false !== strpos( $features, 'min-width: 0;' ) );
check( 'features card counts padding inside its width', true, false !== strpos( $features, 'box-sizing: border-box;' ) );
check( 'no fixed-size features card left', false, false !== strpos( $features, 'flex: 0 0 auto;' ) );
check( 'sidebar keeps a third of the row', true, false !== strpos( $sidebar, 'flex: 0 0 calc(33.333% - 10px);' ) );
check( 'sidebar counts padding inside its width', true, false !== strpos( $sidebar, 'box-sizing: border-box;' ) );
check( 'sidebar can shrink below its content', true, false !== strpos( $sidebar, 'min-width: 0;' ) );

echo "\n782px and below:\n";
$narrow = preg_match( '#@media screen and \(max-width: 782px\) \{\s*\.npmp-main-container \{[^}]*\}\s*\.npmp-features-card,\s*\.npmp-sidebar-card \{([^}]*)\}#', $css, $m ) ? $m[1] : '';
check( 'cards stack full width', true, false !== strpos( $narrow, 'width: 100%;' ) );
check( 'no 100% flex-basis in the column, which sets height there', false, false !== strpos( $narrow, 'flex: 0 0 100%;' ) );

echo "\nSummary cards (Recent members and donations):\n";
$summary = ol_rule( $css, '.npmp-summary-card' );
check( 'summary cards share the row and can shrink', true, false !== strpos( $summary, 'flex: 1 1 0;' ) && false !== strpos( $summary, 'min-width: 0;' ) );
check( 'summary cards count padding inside their width', true, false !== strpos( $summary, 'box-sizing: border-box;' ) );
check( 'summary cards stack at 782px and below (they ran 70px past a 375px screen)', true, (bool) preg_match( '#@media screen and \(max-width: 782px\) \{[^@]*\.npmp-summary-container \{\s*flex-direction: column;#', $css ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
