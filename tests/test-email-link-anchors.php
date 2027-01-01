<?php
/**
 * A link tag in an event email's running text becomes a link
 * (npmp_scheduled_emails_fill() and npmp_scheduled_emails_swap_html()).
 * Thunderbird on Android leaves a bare address unclickable, so a bare
 * [join_link] was a dead line there. Inside a tag or a link we keep the plain
 * address, so nothing nests or breaks.
 *
 * Run: php tests/test-email-link-anchors.php
 */

require_once __DIR__ . '/bootstrap.php';

function add_action() {}
function add_filter() {}
function wp_strip_all_tags( $text ) {
	return trim( strip_tags( (string) $text ) );
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $url ) {
	return preg_match( '#^https?://#', (string) $url ) ? str_replace( '&', '&#038;', (string) $url ) : '';
}

require_once dirname( __DIR__ ) . '/includes/npmp-scheduled-emails.php';

$url = 'https://zoom.example/j/1';
$ev  = 'https://example.org/events/a/';
$map = array( '[join_link]' => $url, '[event_url]' => $ev, '[event_title]' => 'Art' );
$a   = '<a href="' . $url . '">' . $url . '</a>';
$e   = '<a href="' . $ev . '">' . $ev . '</a>';
$f   = static function ( $in ) use ( $map ) {
	return npmp_scheduled_emails_fill( $in, $map );
};

echo "Running text\n";
check( 'a bare tag', "<p>Join: $a</p>", $f( '<p>Join: [join_link]</p>' ) );
check( 'a tag alone, no HTML', $a, $f( '[join_link]' ) );
check( 'the link box prefix', "<p>$a</p>", $f( '<p>http://[join_link]</p>' ) );
check( 'https prefix', "<p>$a</p>", $f( '<p>https://[join_link]</p>' ) );
check( 'two in one paragraph, with punctuation', "<p>Join $a or see $e. Art</p>", $f( '<p>Join [join_link] or see [event_url]. [event_title]</p>' ) );
check( 'a question mark after the tag', "<p>Saved $a?</p>", $f( '<p>Saved [join_link]?</p>' ) );
check( 'after a line break and a non-breaking space', "<p>x<br>&nbsp;$a&nbsp;</p>", $f( '<p>x<br>&nbsp;[join_link]&nbsp;</p>' ) );
check( 'uppercase HTML', '<P><A HREF="x">y</A> ' . $a . '</P>', $f( '<P><A HREF="x">y</A> [join_link]</P>' ) );
check( 'a query string is escaped in both places', '<p><a href="https://z.example/?a=1&#038;b=2">https://z.example/?a=1&#038;b=2</a></p>', npmp_scheduled_emails_fill( '<p>[join_link]</p>', array( '[join_link]' => 'https://z.example/?a=1&b=2' ) ) );
check( 'a "<" that starts no tag', "<p>1 < 2 $a</p>", $f( '<p>1 < 2 [join_link]</p>' ) );

echo "Inside a tag\n";
check( 'href', "<a href=\"$url\">Join</a>", $f( '<a href="[join_link]">Join</a>' ) );
check( 'prefixed href', "<a href='$url'>Join</a>", $f( "<a href='http://[join_link]'>Join</a>" ) );
check( 'an attribute after a ">" in another', '<span title="a>b" data-u="' . $url . '">x</span>', $f( '<span title="a>b" data-u="[join_link]">x</span>' ) );
check( 'a block comment', "<!-- wp:button {\"url\":\"$url\"} -->", $f( '<!-- wp:button {"url":"[join_link]"} -->' ) );
check( 'an image alt', "<img alt=\"$url\" src=\"x\">", $f( '<img alt="[join_link]" src="x">' ) );

echo "Inside a link or a button\n";
check( 'link text', "<a href=\"$url\">$url</a> $a", $f( '<a href="[join_link]">[join_link]</a> [join_link]' ) );
check( 'deeper in a link', "<a class=\"b\"><strong>$url</strong></a>", $f( '<a class="b"><strong>[join_link]</strong></a>' ) );
check( 'uppercase link', "<A HREF=\"x\">$url</A>", $f( '<A HREF="x">[join_link]</A>' ) );
check( 'button', "<button>$url</button>", $f( '<button>[join_link]</button>' ) );
check( 'style, then text again', "<style>/* $url */</style><p>$a</p>", $f( '<style>/* [join_link] */</style><p>[join_link]</p>' ) );

echo "Part of something else\n";
check( 'a shortcode attribute', "[button url=\"$url\"]", $f( '[button url="[join_link]"]' ) );
check( 'inside a longer address', "<p>https://x.example/?u=$url</p>", $f( '<p>https://x.example/?u=[join_link]</p>' ) );
check( 'with a path after it', "<p>{$url}/a</p>", $f( '<p>[join_link]/a</p>' ) );
check( 'with a fragment after it', "<p>{$url}#top</p>", $f( '<p>[join_link]#top</p>' ) );

echo "Broken HTML keeps plain values\n";
check( 'an unclosed quote', "<a href=\"$url>Join</a> <p>$url</p>", $f( '<a href="[join_link]>Join</a> <p>[join_link]</p>' ) );
check( 'text before an unclosed tag still links', "<p>$a</p><span $url", $f( '<p>[join_link]</p><span [join_link]' ) );

echo "No address, no link\n";
check( 'an empty value', '<p></p>', npmp_scheduled_emails_fill( '<p>[join_link]</p>', array( '[join_link]' => '' ) ) );
check( 'a javascript address', '<p></p>', npmp_scheduled_emails_fill( '<p>[join_link]</p>', array( '[join_link]' => 'javascript:alert(1)' ) ) );
check( 'a subject stays plain', "Join $url", npmp_scheduled_emails_fill( 'Join [join_link]', $map, false ) );

echo "Click tracking\n";
class NPMP_Newsletter_Tracker {
	public static function get_instance() {
		return new self();
	}
	public function create_tracked_url( $url, $newsletter_id, $user_id ) {
		return 'https://example.org/?npmp_track=' . md5( $url );
	}
}
function get_post_meta( $id, $key, $single = false ) {
	return 5 === $id && '_npmp_newsletter_scheduled_event' === $key ? '12' : '';
}
require_once dirname( __DIR__ ) . '/includes/email-newsletter/class-newsletter-manager.php';
$tracked = 'https://example.org/?npmp_track=' . md5( $url );
$body    = "<p>$a and <a href=\"$url\">Join us</a></p>";
check( 'an event email keeps the direct address behind a plain link', "<p>$a and <a href=\"$tracked\">Join us</a></p>", NPMP_Newsletter_Manager::track_links( $body, 5, 1 ) );
check( 'with only plain links the body stays the same', "<p>$a $e</p>", NPMP_Newsletter_Manager::track_links( "<p>$a $e</p>", 5, 1 ) );
check( 'a newsletter someone wrote tracks as before', "<p><a href=\"$tracked\">$url</a> and <a href=\"$tracked\">Join us</a></p>", NPMP_Newsletter_Manager::track_links( $body, 6, 1 ) );
$amp = 'https://zoom.example/j/1?a=1&#038;b=2';
check( 'an address with an ampersand', "<p><a href=\"$amp\">$amp</a></p>", NPMP_Newsletter_Manager::track_links( "<p><a href=\"$amp\">$amp</a></p>", 5, 1 ) );


echo "Click tracking, every way to write an ampersand\n";
function home_url( $path = '' ) {
	return 'https://example.org' . $path;
}
function admin_url( $path = '' ) {
	return 'https://example.org/wp-admin/' . $path;
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}
$q = 'https://shop.example/?a=1&b=2&c=3';
$t = 'https://example.org/?npmp_track=' . md5( $q );
foreach ( array( '&', '&amp;', '&#038;', '&#38;', '&#x26;' ) as $amp_form ) {
	check( "a link written with $amp_form", "<p><a href=\"$t\">Shop</a></p>", NPMP_Newsletter_Manager::track_links( '<p><a href="' . str_replace( '&', $amp_form, $q ) . '">Shop</a></p>', 6, 1 ) );
}
check( 'two forms in one link', "<p><a href=\"$t\">Shop</a></p>", NPMP_Newsletter_Manager::track_links( '<p><a href="https://shop.example/?a=1&amp;b=2&#038;c=3">Shop</a></p>', 6, 1 ) );
foreach ( array( 'wp-admin/admin-post.php?action=npmp_leave_group&email=a%40b.test&group=3&expires=9&token=abc', 'wp-admin/admin-post.php?action=npmp_one_click_unsubscribe&email=a%40b.test&token=abc', 'prefs/?email=a%40b.test&token=abc', 'unsubscribe/?npmp_email=a%40b.test&npmp_token=abc' ) as $signed ) {
	foreach ( array( '&amp;', '&#038;' ) as $amp_form ) {
		$link = '<a href="https://example.org/' . str_replace( '&', $amp_form, $signed ) . '">x</a>';
		check( "a signed link stays direct ($amp_form): " . strtok( $signed, '&' ), $link, NPMP_Newsletter_Manager::track_links( $link, 6, 1 ) );
	}
}
$other = 'https://tickets.example/?token=5';
check( 'a token on another site still counts', '<a href="https://example.org/?npmp_track=' . md5( $other ) . '">x</a>', NPMP_Newsletter_Manager::track_links( '<a href="' . $other . '">x</a>', 6, 1 ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
