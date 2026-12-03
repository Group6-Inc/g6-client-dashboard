<?php
/**
 * Client configuration — default values and option retrieval.
 *
 * @package G6\Dashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function g6_get_client_config(): array {
	$stored = get_option( 'g6_client_config' );
	if ( $stored && is_array( $stored ) ) {
		return wp_parse_args( $stored, g6_default_config() );
	}
	return g6_default_config();
}

/** Set once a site's saved text has been through g6_config_repair_slashes(). */
const G6_SLASHES_REPAIRED_OPTION = 'g6_config_slashes_repaired';

/**
 * Strip the backslashes earlier versions saved in front of quotes.
 *
 * The settings save never unslashed what WordPress slashes, so We're
 * "good" was stored as We\'re \"good\" — and every later save of the
 * same form added another layer. Peeled until no escaped quote is left,
 * however many layers there are. A string with no escaped quote in it is
 * left exactly as it is, so a backslash typed on purpose survives.
 */
function g6_unslash_saved_text( mixed $value ): mixed {
	if ( is_array( $value ) ) {
		return array_map( 'g6_unslash_saved_text', $value );
	}

	if ( ! is_string( $value ) ) {
		return $value;
	}

	while ( preg_match( '/\\\\[\'"]/', $value ) ) {
		$peeled = stripslashes( $value );
		if ( $peeled === $value ) {
			break;
		}
		$value = $peeled;
	}

	return $value;
}

/** Runs once per site, on the first request after updating. */
function g6_config_repair_slashes(): void {
	if ( get_option( G6_SLASHES_REPAIRED_OPTION ) ) {
		return;
	}

	$stored = get_option( 'g6_client_config' );
	if ( $stored && is_array( $stored ) ) {
		$repaired = g6_unslash_saved_text( $stored );
		if ( $repaired !== $stored ) {
			update_option( 'g6_client_config', $repaired );
		}
	}

	update_option( G6_SLASHES_REPAIRED_OPTION, 1 );
}

/**
 * The widgets to render, in the order this site has put them in.
 *
 * Derived from the saved order rather than trusted: anything saved that
 * is not a real widget is dropped, and any widget the code has that the
 * saved list has never heard of is appended. So adding a widget to the
 * plugin cannot make it invisible on a site whose order was saved
 * before it existed — which is exactly what a stored list of keys does
 * if you let it.
 *
 * @return array<int, string>
 */
function g6_widget_order( array $cfg ): array {
	$known = array_keys( g6_default_config()['widgets'] );
	$saved = array_values( array_intersect( (array) ( $cfg['widget_order'] ?? [] ), $known ) );

	return array_values( array_unique( array_merge( $saved, $known ) ) );
}

/**
 * A colour that is safe to print inside a CSS declaration, or $fallback.
 *
 * Not hex-only on purpose: the settings take var(--brand) and rgb()/hsl()
 * as well. What it refuses is anything that could end the declaration or
 * the <style> block (; { } < > quotes backslash colon) or load something
 * (url(), image-set(), expression()). Every value printed into the login
 * CSS passes through here, on save and again on output, so a value stored
 * by an older version or pushed from elsewhere is held to the same rule.
 */
function g6_sanitize_css_color( mixed $value, string $fallback = '' ): string {
	$value = is_string( $value ) ? trim( $value ) : '';

	if ( '' === $value || strlen( $value ) > 100 ) {
		return $fallback;
	}
	if ( ! preg_match( '/^[#a-zA-Z0-9(),.%\s\/_-]+$/', $value ) ) {
		return $fallback;
	}
	if ( preg_match( '/(url|image-set|expression|image)\s*\(/i', $value ) ) {
		return $fallback;
	}
	if ( '#' === $value[0] && ! preg_match( '/^#(?:[0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $value ) ) {
		return $fallback;
	}

	return $value;
}

/**
 * [r, g, b] for a #rgb / #rrggbb (alpha ignored) colour, null for anything
 * else — a var() or rgb() cannot be resolved on the server.
 *
 * @return array{0:int,1:int,2:int}|null
 */
function g6_hex_to_rgb( string $hex ): ?array {
	if ( ! preg_match( '/^#([0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $hex, $m ) ) {
		return null;
	}
	$h = $m[1];
	if ( strlen( $h ) <= 4 ) {
		$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
	}
	return [ hexdec( substr( $h, 0, 2 ) ), hexdec( substr( $h, 2, 2 ) ), hexdec( substr( $h, 4, 2 ) ) ];
}

/** WCAG contrast ratio between two hex colours, or null if either is not hex. */
function g6_contrast_ratio( string $a, string $b ): ?float {
	$lum = static function ( ?array $rgb ): ?float {
		if ( null === $rgb ) {
			return null;
		}
		$c = array_map(
			static function ( int $v ): float {
				$s = $v / 255;
				return $s <= 0.03928 ? $s / 12.92 : ( ( $s + 0.055 ) / 1.055 ) ** 2.4;
			},
			$rgb
		);
		return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
	};
	$la = $lum( g6_hex_to_rgb( $a ) );
	$lb = $lum( g6_hex_to_rgb( $b ) );
	if ( null === $la || null === $lb ) {
		return null;
	}
	return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
}

/**
 * Text colour for a button of $bg when none was chosen: whichever of white
 * and near-black reads better. White when $bg is not a hex value, since
 * that is what the button had before this existed.
 */
function g6_readable_text_on( string $bg ): string {
	$white = g6_contrast_ratio( $bg, '#ffffff' );
	$dark  = g6_contrast_ratio( $bg, '#111111' );
	if ( null === $white || null === $dark ) {
		return '#ffffff';
	}
	return $dark > $white ? '#111111' : '#ffffff';
}

function g6_default_config(): array {
	return [
		'client_name'      => get_bloginfo( 'name' ),
		'agency_rep_name'  => 'Nate Fineberg',
		'agency_rep_email' => 'nate@group6inc.com',
		'agency_rep_phone' => '(802) 342-4656',
		'agency_rep_photo' => 'https://group6inc.com/wp-content/uploads/2024/11/nate-fineberg-cta-block-pic.png.webp',

		// SEO Keywords
		'keywords' => [
			[
				'term'     => 'financial advisor near me',
				'position' => 3,
				'change'   => 2,
				'volume'   => 2400,
			],
			[
				'term'     => 'wealth management [city]',
				'position' => 7,
				'change'   => -1,
				'volume'   => 1300,
			],
			[
				'term'     => 'retirement planning services',
				'position' => 12,
				'change'   => 5,
				'volume'   => 3100,
			],
			[
				'term'     => 'fiduciary financial planner',
				'position' => 18,
				'change'   => 0,
				'volume'   => 880,
			],
			[
				'term'     => '401k rollover advisor',
				'position' => 24,
				'change'   => 3,
				'volume'   => 1600,
			],
		],

		// Reviews snapshot
		'reviews' => [
			'google_rating' => 4.8,
			'google_count'  => 127,
			'avg_rating'    => 4.7,
			'total_reviews' => 189,
			'recent'        => [
				[
					'author' => 'Michael R.',
					'rating' => 5,
					'text'   => 'Outstanding service from start to finish. They really understand our business goals.',
					'source' => 'Google',
					'date'   => '2 weeks ago',
				],
				[
					'author' => 'Sarah T.',
					'rating' => 5,
					'text'   => 'Professional, responsive, and results-driven. Highly recommend.',
					'source' => 'Google',
					'date'   => '1 month ago',
				],
				[
					'author' => 'James K.',
					'rating' => 4,
					'text'   => 'Great team. Helped us improve our online presence significantly.',
					'source' => 'Yelp',
					'date'   => '1 month ago',
				],
			],
		],

		// Services available for upsell
		'services' => [
			[
				'name'        => 'Local SEO',
				'description' => 'Rank higher in local search results and Google Maps for your target areas.',
				'icon'        => 'map-pin',
				'cta_label'   => 'Learn More',
				'cta_url'     => 'https://group6inc.com/service/local-seo/',
				'highlight'   => true,
			],
			[
				'name'        => 'Reputation Management',
				'description' => 'Monitor, respond to, and grow your online reviews across all platforms.',
				'icon'        => 'star',
				'cta_label'   => 'Learn More',
				'cta_url'     => 'https://group6inc.com/service/online-reputation-management/',
				'highlight'   => false,
			],
			[
				'name'        => 'Brand Identity Design',
				'description' => 'Distinctive, stand-out logos and brand identities crafted from scratch by expert designers.',
				'icon'        => 'zap',
				'cta_label'   => 'Learn More',
				'cta_url'     => 'https://group6inc.com/expertise/brand-identity-design/',
				'highlight'   => false,
			],
		],

		// How-to guides
		'guides' => [
			[
				'title'       => 'How to Update a Page in WordPress',
				'description' => 'Step-by-step instructions for editing pages using Bricks Builder.',
				'icon'        => 'edit',
				'url'         => '#',
			],
			[
				'title'       => 'Adding a New Blog Post',
				'description' => 'Create and publish blog content with proper formatting and SEO.',
				'icon'        => 'plus-circle',
				'url'         => '#',
			],
			[
				'title'       => 'Updating Your Contact Info',
				'description' => 'Change phone numbers, addresses, and hours across your site.',
				'icon'        => 'phone',
				'url'         => '#',
			],
			[
				'title'       => 'Understanding Your SEO Report',
				'description' => 'What the keyword rankings below mean and how to read them.',
				'icon'        => 'bar-chart',
				'url'         => '#',
			],
			[
				'title'       => 'Managing Form Submissions',
				'description' => 'View, export, and respond to leads from your website forms.',
				'icon'        => 'inbox',
				'url'         => '#',
			],
			[
				'title'       => 'Requesting Changes from Group6',
				'description' => 'How to submit a support ticket for design or content updates.',
				'icon'        => 'message-circle',
				'url'         => '#',
			],
		],

		// Widget visibility
		'widgets' => [
			'guides'   => true,
			'keywords' => true,
			'reviews'  => true,
			'services' => true,
			'contact'  => true,
			'video'    => false,
			// Off until somebody turns it on. Project status is
			// maintained by hand, and a stale progress bar on a client's
			// dashboard is worse than no progress bar.
			'projects' => false,
		],

		// The order widgets appear in on the dashboard. Guides first
		// because it is what a client reads once and never again, and
		// Get in Touch last because it is where they end up. A widget
		// missing from this list still renders — at the end — so adding
		// one to the code cannot make it disappear.
		'widget_order' => [
			'guides', 'projects', 'video', 'keywords', 'reviews', 'services', 'contact',
		],

		// Featured video
		'video_url'   => '',
		'video_title' => 'How to Use Your WordPress Site',

		// Tracking & analytics script IDs.
		'tracking' => [
			'gtm_id'            => '',
			'ga_measurement_id' => '',
			'google_ads_id'     => '',
			'facebook_pixel_id' => '',
			'x_pixel_id'        => '',
			'clarity_project_id'=> '',
		],

		// Login screen customizer.
		'login' => [
			'enabled'        => true,
			'layout'         => 'split-screen',
			'logo_url'       => '/wp-content/uploads/2026/01/g6-icon.svg',
			'logo_height'    => 65,
			'bg_color'       => '#111111',
			'hero_image_url' => 'https://group6inc.com/wp-content/uploads/2024/07/project-hero-rr-d.jpg',
			'accent_color'        => '#ff6e61',
			'button_text_color'   => '',   // Empty = automatic (white or near-black, whichever reads better).
			'link_color'          => '#ffffff',
			'login_error_message' => '',
		],

		// Google My Business integration.
		'reviews_locations'    => [],   // [ ['place_id' => '', 'label' => ''], … ]
		'reviews_competitors'  => [],   // [ ['place_id' => '', 'label' => ''], … ]
		'reviews_display_mode' => 'combined',
		'reviews_cta_text'     => '',
		'reviews_api_key'      => '',

		// Support Hours balance in the dashboard sidebar, read from the
		// Group6 client portal with the token below.
		'support_hours_enabled' => false,

		// Where the Get in Touch form files a request.
		'tickets_destination' => 'portal', // 'portal' | 'email'

		// The Group6 portal connection. One credential, shared by every
		// feature that reads from or writes to the portal — it is not a
		// support-hours setting, which is why it does not live with them.
		'portal_token' => '',
		'portal_url'   => '', // blank = the production portal

		// Developer tools.
		'asset_manager_enabled'    => false,
		'disable_attachment_slugs' => false,

		// Update channel.
		'beta_updates_enabled'  => false,

		'use_search_console' => false,
		'use_gbp_api'        => false,
		'last_updated'       => current_time( 'mysql' ),
	];
}
