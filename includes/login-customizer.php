<?php
/**
 * Login Screen Customizer.
 * Outputs branded CSS on the WP login page and overrides the header link URL.
 * Uses a class so there are no global function names that could conflict with
 * existing WPCodeBox snippets.
 *
 * Loaded conditionally from g6-client-dashboard.php when login.enabled is true.
 *
 * @package G6\Dashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class G6_Login_Customizer {

	private array $cfg;

	public function __construct( array $cfg ) {
		$this->cfg = $cfg;
		add_action( 'login_enqueue_scripts', [ $this, 'output_css' ] );
		add_filter( 'login_headerurl',       [ $this, 'header_url' ] );
		add_filter( 'login_headertext',      [ $this, 'header_text' ] );
		if ( ! empty( $cfg['login_error_message'] ) ) {
			add_filter( 'login_errors', [ $this, 'custom_errors' ] );
		}
	}

	public function custom_errors(): string {
		return '<strong>' . esc_html( $this->cfg['login_error_message'] ) . '</strong>';
	}

	public function header_url(): string {
		return home_url();
	}

	/** The logo's hidden link text — what a screen reader announces instead of "Powered by WordPress". */
	public function header_text(): string {
		return esc_html( get_bloginfo( 'name' ) );
	}

	public function output_css(): void {
		$c           = $this->cfg;
		$logo_url    = esc_url( $c['logo_url']       ?? '' );
		$logo_height = absint( $c['logo_height']     ?? 65 );
		$bg_color    = g6_sanitize_css_color( $c['bg_color']     ?? '', '#111111' );
		$hero_url    = esc_url( $c['hero_image_url'] ?? '' );
		$accent      = g6_sanitize_css_color( $c['accent_color'] ?? '', '#ff6e61' );
		$link_color  = g6_sanitize_css_color( $c['link_color']   ?? '', '#ffffff' );
		$button_text = g6_sanitize_css_color( $c['button_text_color'] ?? '', g6_readable_text_on( $accent ) );
		$accent_rgb  = g6_hex_to_rgb( $accent );
		?>
<style id="g6-login-customizer">
body.login {
	background-color: <?php echo $bg_color; ?>;
	min-height: 100vh;
	min-height: 100dvh;
}
/*
 * Core's focus rings, checkboxes and the show-password eye all read the admin
 * colour scheme's variables. Pointing them at the accent re-themes all of it.
 * Two classes, because this <style> prints before the scheme's stylesheet.
 */
body.login.wp-core-ui {
	--wp-admin-theme-color: <?php echo $accent; ?>;
	--wp-admin-theme-color-darker-10: color-mix(in srgb, <?php echo $accent; ?>, #000 10%);
	--wp-admin-theme-color-darker-20: color-mix(in srgb, <?php echo $accent; ?>, #000 20%);
<?php if ( $accent_rgb ) : ?>
	--wp-admin-theme-color--rgb: <?php echo implode( ', ', $accent_rgb ); ?>;
<?php endif; ?>
}
<?php if ( $logo_url ) : ?>
body.login div#login h1 a {
	background-image: url('<?php echo $logo_url; ?>');
	padding-bottom: 0;
	background-size: contain;
	width: 100%;
	height: <?php echo $logo_height; ?>px;
}
<?php endif; ?>
<?php if ( $hero_url ) : ?>
/* Fixed, so it stays put when a tall form (Turnstile, errors) makes the page scroll. */
body.login::before {
	content: "";
	position: fixed;
	top: 0; right: 0; bottom: 0;
	width: 50vw;
	background: url('<?php echo $hero_url; ?>') center / cover no-repeat;
}
<?php endif; ?>
/*
 * The panel takes at LEAST the viewport height, never exactly it: with a fixed
 * height the flex column shrank the form, and core's overflow:hidden on the
 * form then clipped Turnstile and the submit button.
 */
body.login #login {
	position: relative;
	z-index: 1;
	box-sizing: border-box;
	display: flex;
	flex-direction: column;
	justify-content: center;
	width: 50vw;
	min-width: 500px;
	max-width: none;
	min-height: 100vh;
	min-height: 100dvh;
	margin: 0;
	/* Side padding centres a column of --g6-col width; it never squeezes the form below that. */
	--g6-col: 420px;
	padding: 40px max(24px, (max(50vw, 500px) - var(--g6-col)) / 2);
	background: <?php echo $bg_color; ?>;
}
body.login.login-action-confirm_admin_email #login {
	--g6-col: 520px;
}
body.login #login > * {
	flex-shrink: 0;
}
/* flow-root still contains the floated "Remember me" / submit, without clipping a widget wider than the form. */
body.login #login form {
	border-radius: 12px;
	overflow: visible;
	display: flow-root;
}
body.login .language-switcher {
	position: relative;
	z-index: 1;
}
body.login #backtoblog a,
body.login #backtoblog a:focus,
body.login #nav a,
body.login #nav a:focus,
body.login .privacy-policy-page-link a,
body.login h1 a:focus {
	color: <?php echo $link_color; ?>;
}
body.login #backtoblog a:hover,
body.login #nav a:hover,
body.login .privacy-policy-page-link a:hover,
body.login h1 a:hover {
	color: <?php echo $link_color; ?>;
	opacity: 0.8;
}
/* Every primary button, not just #wp-submit: lost/reset password, register and admin-email screens use it too. */
body.login .button-primary,
body.login #login #wp-submit {
	background: <?php echo $accent; ?>;
	border-color: <?php echo $accent; ?>;
	color: <?php echo $button_text; ?>;
	text-shadow: none;
	transition: opacity 0.2s ease;
}
body.login .button-primary:hover,
body.login .button-primary:focus,
body.login #login #wp-submit:hover {
	background: <?php echo $accent; ?>;
	border-color: <?php echo $accent; ?>;
	color: <?php echo $button_text; ?>;
	opacity: 0.85;
}
body.login .button-primary:focus {
	box-shadow: 0 0 0 1px #fff, 0 0 0 3px <?php echo $accent; ?>;
}

/* ── Administration email verification ───────────────────────────── */
body.login .admin-email__heading {
	font-size: 22px;
	line-height: 1.3;
	overflow-wrap: break-word;
}
body.login .admin-email__details strong {
	overflow-wrap: anywhere;
}
body.login .admin-email-confirm-form a:not(.button) {
	color: #1d2327;
}
body.login .admin-email__actions-primary {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}
body.login .admin-email__actions .button {
	flex: 1 1 auto;
	justify-content: center;
	margin: 0;
	white-space: normal;
}
body.login .admin-email__actions .button:not(.button-primary) {
	color: #1d2327;
	border-color: #8c8f94;
	background: #fff;
}

/* ── Session-expired modal (wp-auth-check iframe, 380 × ~385px) ─── */
body.login.interim-login {
	min-height: 0;
}
body.login.interim-login::before {
	content: none;
}
body.login.interim-login #login {
	display: block;
	width: auto;
	min-width: 0;
	min-height: 0;
	padding: 16px;
}
body.login.interim-login div#login h1 a {
	height: <?php echo min( $logo_height, 40 ); ?>px;
	margin-bottom: 16px;
}
/* 380 − 2×16 panel − 2×1 border − 2×20 padding = 306px: room for Turnstile's 300px widget. */
body.login.interim-login #login form {
	margin: 0;
	padding: 20px;
}

/* ── Single column below WP's own breakpoint ─────────────────────── */
@media (max-width: 782px) {
	body.login::before {
		content: none;
	}
	body.login #login {
		width: 100%;
		min-width: 0;
		padding: 32px max(24px, (100vw - var(--g6-col)) / 2);
	}
}
@media (max-width: 400px) {
	body.login #login {
		padding: 24px 16px;
	}
	body.login #login form {
		padding: 20px 16px;
	}
}
</style>
		<?php
	}
}
