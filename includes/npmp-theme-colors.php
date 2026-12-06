<?php
/**
 * File path: includes/npmp-theme-colors.php
 *
 * The block theme's ground and text colors for the calendar, event cards, and
 * archive cards (handoff decision 194e, since the release after 2026.12.4).
 *
 * The stylesheets read --npmp-theme-ground and --npmp-theme-ink after
 * Perdita's tokens. We print the pair only when the theme's palette names both
 * a `base` and a `contrast` color, so a page never gets one theme color beside
 * one of our light fallbacks (a dark base with #1f2937 text read about 1.1:1).
 *
 * When the base is darker than the contrast color, we add body class
 * npmp-theme-dark, and the stylesheets lift accent text on that dark ground.
 * Perdita needs neither: its own tokens and its perdita-dark-ready class cover
 * it.
 *
 * Unit tests/test-theme-colors.php.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'npmp_theme_colors_pick' ) ) {
	/**
	 * The theme's base and contrast colors from a merged palette, or null
	 * when either is missing.
	 *
	 * @param mixed $palette wp_get_global_settings( array( 'color', 'palette' ) ):
	 *                       origin => list of array( slug, color ), or one flat list.
	 * @return array|null array( 'ground' => color, 'ink' => color ) or null.
	 */
	function npmp_theme_colors_pick( $palette ) {
		if ( ! is_array( $palette ) ) {
			return null;
		}
		// WordPress prints default, then theme, then custom presets, so a later
		// origin wins for the same slug.
		$lists = array();
		if ( isset( $palette[0] ) ) {
			$lists[] = $palette;
		} else {
			foreach ( array( 'default', 'theme', 'custom' ) as $origin ) {
				if ( isset( $palette[ $origin ] ) && is_array( $palette[ $origin ] ) ) {
					$lists[] = $palette[ $origin ];
				}
			}
		}
		$found = array();
		foreach ( $lists as $list ) {
			foreach ( $list as $entry ) {
				if ( is_array( $entry ) && isset( $entry['slug'], $entry['color'] ) && in_array( $entry['slug'], array( 'base', 'contrast' ), true ) && is_string( $entry['color'] ) && '' !== trim( $entry['color'] ) ) {
					$found[ $entry['slug'] ] = trim( $entry['color'] );
				}
			}
		}
		if ( ! isset( $found['base'], $found['contrast'] ) ) {
			return null;
		}
		return array(
			'ground' => $found['base'],
			'ink'    => $found['contrast'],
		);
	}
}

if ( ! function_exists( 'npmp_theme_colors_luminance' ) ) {
	/**
	 * WCAG relative luminance of a hex color, or null for anything else.
	 *
	 * @param string $color #rgb, #rgba, #rrggbb, or #rrggbbaa.
	 * @return float|null
	 */
	function npmp_theme_colors_luminance( $color ) {
		$hex = ltrim( strtolower( trim( (string) $color ) ), '#' );
		if ( ! preg_match( '/^([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $hex ) ) {
			return null;
		}
		if ( strlen( $hex ) <= 4 ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$lum = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$v    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$v    = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
			$lum += $weight * $v;
		}
		return $lum;
	}
}

if ( ! function_exists( 'npmp_theme_colors_is_dark' ) ) {
	/**
	 * Whether the pair puts light text on a dark ground. False when either
	 * color isn't hex, since we can't measure it.
	 *
	 * @param array|null $pair npmp_theme_colors_pick().
	 * @return bool
	 */
	function npmp_theme_colors_is_dark( $pair ) {
		if ( ! is_array( $pair ) ) {
			return false;
		}
		$ground = npmp_theme_colors_luminance( $pair['ground'] );
		$ink    = npmp_theme_colors_luminance( $pair['ink'] );
		return null !== $ground && null !== $ink && $ground < $ink;
	}
}

if ( ! function_exists( 'npmp_theme_colors_pair' ) ) {
	/**
	 * The active theme's pair, once per request.
	 *
	 * @return array|null
	 */
	function npmp_theme_colors_pair() {
		static $pair = false;
		if ( false === $pair ) {
			$pair = function_exists( 'wp_get_global_settings' ) ? npmp_theme_colors_pick( wp_get_global_settings( array( 'color', 'palette' ) ) ) : null;
		}
		return $pair;
	}
}

if ( ! function_exists( 'npmp_theme_colors_css' ) ) {
	/**
	 * The CSS that hands the stylesheets the theme's pair, or ''.
	 *
	 * We point at WordPress's own preset variables, which WordPress prints for
	 * every palette color, so a user's style variation reaches us too.
	 *
	 * @param array|null $pair npmp_theme_colors_pick().
	 * @return string
	 */
	function npmp_theme_colors_css( $pair ) {
		if ( ! is_array( $pair ) ) {
			return '';
		}
		return ':root{--npmp-theme-ground:var(--wp--preset--color--base);--npmp-theme-ink:var(--wp--preset--color--contrast);}';
	}
}

if ( ! function_exists( 'npmp_theme_colors_attach' ) ) {
	/**
	 * Add the pair after each of our front-end stylesheets that's registered,
	 * once per handle.
	 *
	 * @return void
	 */
	function npmp_theme_colors_attach() {
		static $done = array();
		$css         = npmp_theme_colors_css( npmp_theme_colors_pair() );
		if ( '' === $css ) {
			return;
		}
		foreach ( array( 'npmp-calendar', 'npmp-newsletter-archive' ) as $handle ) {
			if ( empty( $done[ $handle ] ) && wp_style_is( $handle, 'registered' ) ) {
				wp_add_inline_style( $handle, $css );
				$done[ $handle ] = true;
			}
		}
	}
}

if ( ! function_exists( 'npmp_theme_colors_body_class' ) ) {
	/**
	 * Mark a page whose block theme puts light text on a dark ground.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	function npmp_theme_colors_body_class( $classes ) {
		if ( npmp_theme_colors_is_dark( npmp_theme_colors_pair() ) ) {
			$classes[] = 'npmp-theme-dark';
		}
		return $classes;
	}
}

if ( function_exists( 'add_action' ) ) {
	// The calendar registers its stylesheet at init. The archive registers its
	// own while the page renders, so we try again before late styles print.
	add_action( 'wp_enqueue_scripts', 'npmp_theme_colors_attach', 100 );
	add_action( 'wp_footer', 'npmp_theme_colors_attach', 1 );
	add_filter( 'body_class', 'npmp_theme_colors_body_class' );
}
