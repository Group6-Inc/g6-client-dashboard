<?php
/**
 * Login Screen Customizer.
 * Outputs branded CSS on the WP login page and overrides the header link URL.
 * Uses a class so there are no global function names that could conflict with
 * existing WPCodeBox snippets.
 *
 * Loaded conditionally from g6-client-dashboard.php when login.enabled is true,
 * and by the settings page's live preview (render_preview) whether or not it is.
 *
 * Every setting reaches the CSS as one custom property on body.login (see
 * css_vars()); the rules only ever read var(--g6-*). That is what lets the
 * preview restyle itself as fields change by setting those properties, with
 * no second copy of the CSS in JavaScript.
 *
 * @package G6\Dashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class G6_Login_Customizer {

	private array $cfg;

	public function __construct( array $cfg, bool $hook = true ) {
		$this->cfg = $cfg;
		if ( ! $hook ) {
			return;
		}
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

	/** Logo shown when none is set: WordPress's own, as before the logo rule always printed. */
	public static function default_logo_url(): string {
		return admin_url( 'images/wordpress-logo.svg' );
	}

	/**
	 * The settings as custom properties, name => CSS value. Colours go through
	 * g6_sanitize_css_color(); image URLs through esc_url() and are quoted.
	 *
	 * @return array<string, string>
	 */
	public function css_vars(): array {
		$c        = $this->cfg;
		$logo_url = esc_url( $c['logo_url'] ?? '' ) ?: esc_url( self::default_logo_url() );
		$hero_url = esc_url( $c['hero_image_url'] ?? '' );
		$accent   = g6_sanitize_css_color( $c['accent_color'] ?? '', '#ff6e61' );
		$rgb      = g6_hex_to_rgb( $accent );

		$vars = [
			'--g6-bg'          => g6_sanitize_css_color( $c['bg_color'] ?? '', '#111111' ),
			'--g6-accent'      => $accent,
			'--g6-button-text' => g6_sanitize_css_color( $c['button_text_color'] ?? '', g6_readable_text_on( $accent ) ),
			'--g6-link'        => g6_sanitize_css_color( $c['link_color'] ?? '', '#ffffff' ),
			'--g6-logo'        => "url('" . $logo_url . "')",
			'--g6-logo-h'      => absint( $c['logo_height'] ?? 65 ) . 'px',
			'--g6-hero'        => $hero_url ? "url('" . $hero_url . "')" : 'none',
		];
		if ( $rgb ) {
			$vars['--wp-admin-theme-color--rgb'] = implode( ', ', $rgb );
		}
		return $vars;
	}

	public function output_css(): void {
		echo "<style id=\"g6-login-customizer\">\nbody.login.wp-core-ui {\n";
		foreach ( $this->css_vars() as $name => $value ) {
			echo "\t" . $name . ': ' . $value . ";\n";
		}
		echo "}\n" . self::RULES . "</style>\n";
	}

	/**
	 * The rules. Static text: every setting arrives through a var(--g6-*).
	 * body.login.wp-core-ui on the variable block is two classes on purpose —
	 * this <style> prints before the admin colour scheme's stylesheet, which
	 * sets --wp-admin-theme-color too.
	 */
	private const RULES = <<<'CSS'
body.login.wp-core-ui {
	/*
	 * Core's focus rings, checkboxes and the show-password eye all read the
	 * admin colour scheme's variables. Pointing them at the accent re-themes all of it.
	 */
	--wp-admin-theme-color: var(--g6-accent);
	--wp-admin-theme-color-darker-10: color-mix(in srgb, var(--g6-accent), #000 10%);
	--wp-admin-theme-color-darker-20: color-mix(in srgb, var(--g6-accent), #000 20%);
}
body.login {
	background-color: var(--g6-bg);
	min-height: 100vh;
	min-height: 100dvh;
}
body.login div#login h1 a {
	background-image: var(--g6-logo);
	padding-bottom: 0;
	background-size: contain;
	width: 100%;
	height: var(--g6-logo-h);
}
/* Fixed, so it stays put when a tall form (Turnstile, errors) makes the page scroll. */
body.login::before {
	content: "";
	position: fixed;
	top: 0; right: 0; bottom: 0;
	width: 50vw;
	background: var(--g6-hero) center / cover no-repeat;
}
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
	background: var(--g6-bg);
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
	color: var(--g6-link);
}
body.login #backtoblog a:hover,
body.login #nav a:hover,
body.login .privacy-policy-page-link a:hover,
body.login h1 a:hover {
	color: var(--g6-link);
	opacity: 0.8;
}
/* Every primary button, not just #wp-submit: lost/reset password, register and admin-email screens use it too. */
body.login .button-primary,
body.login #login #wp-submit {
	background: var(--g6-accent);
	border-color: var(--g6-accent);
	color: var(--g6-button-text);
	text-shadow: none;
	transition: opacity 0.2s ease;
}
body.login .button-primary:hover,
body.login .button-primary:focus,
body.login #login #wp-submit:hover {
	background: var(--g6-accent);
	border-color: var(--g6-accent);
	color: var(--g6-button-text);
	opacity: 0.85;
}
body.login .button-primary:focus {
	box-shadow: 0 0 0 1px #fff, 0 0 0 3px var(--g6-accent);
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
	height: min(var(--g6-logo-h), 40px);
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

CSS;

	// ── Settings preview ─────────────────────────────────────────────────

	/** The screens the preview can show. */
	public const PREVIEW_SCREENS = [ 'login', 'lostpassword', 'confirm_admin_email', 'interim' ];

	/**
	 * A stand-alone page that looks like wp-login.php: core's own login
	 * stylesheets, core's markup and class names, and this customizer's CSS.
	 *
	 * Why not frame wp-login.php itself: for a logged-in admin it signs them
	 * straight in from the cookie and redirects to the dashboard, and the way
	 * around that (reauth=1) logs them out. Nothing here is a working form:
	 * no action, and a script stops every link, button and submit.
	 */
	public function render_preview( string $screen ): void {
		if ( ! in_array( $screen, self::PREVIEW_SCREENS, true ) ) {
			$screen = 'login';
		}
		$interim = 'interim' === $screen;
		$action  = $interim ? 'login' : $screen;
		$site    = get_bloginfo( 'name' );

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$turnstile = is_plugin_active( 'simple-cloudflare-turnstile/simple-cloudflare-turnstile.php' );

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html__( 'Log In' ) . ' &lsaquo; ' . esc_html( $site ); ?></title>
<?php
		wp_print_styles( [ 'login' ] );
		$this->output_css();
		?>
<style>
/* Preview only: a placeholder the size of the Turnstile widget (300 × 65). */
.g6-preview-turnstile {
	box-sizing: border-box;
	width: 300px;
	max-width: 100%;
	height: 65px;
	margin: 0 0 16px;
	display: flex;
	align-items: center;
	padding: 0 14px;
	border: 1px solid #e0e0e0;
	background: #fafafa;
	color: #50575e;
	font-size: 13px;
}
</style>
</head>
<body class="login no-js login-action-<?php echo esc_attr( $action ); ?> wp-core-ui<?php echo $interim ? ' interim-login' : ''; ?> locale-<?php echo esc_attr( sanitize_html_class( strtolower( str_replace( '_', '-', get_locale() ) ) ) ); ?>">
<script>
document.body.className = document.body.className.replace('no-js', 'js');
// A preview to look at and click into (focus colours, scrolling the popup), never to use: no link or button goes anywhere.
document.addEventListener('click', function (e) {
	if (e.target.closest('a, button, input[type="submit"]')) e.preventDefault();
}, true);
document.addEventListener('submit', function (e) { e.preventDefault(); }, true);
</script>
<div id="login">
	<h1 class="wp-login-logo"><a href="#"><?php echo esc_html( $site ); ?></a></h1>
<?php if ( 'confirm_admin_email' === $screen ) : ?>
	<form class="admin-email-confirm-form" name="admin-email-confirm-form" action="#" onsubmit="return false">
		<h1 class="admin-email__heading"><?php esc_html_e( 'Administration email verification' ); ?></h1>
		<p class="admin-email__details"><?php
			echo wp_kses(
				__( 'Please verify that the <strong>administration email</strong> for this website is still correct.' ),
				[ 'strong' => [] ]
			);
		?> <a href="#"><?php esc_html_e( 'Why is this important?' ); ?></a></p>
		<p class="admin-email__details"><?php esc_html_e( 'Current administration email:' ); ?> <strong><?php echo esc_html( get_option( 'admin_email' ) ); ?></strong></p>
		<p class="admin-email__details"><?php esc_html_e( 'This email may be different from your personal email address.' ); ?></p>
		<div class="admin-email__actions">
			<div class="admin-email__actions-primary">
				<a class="button button-large" href="#"><?php esc_html_e( 'Update' ); ?></a>
				<input type="submit" class="button button-primary button-large" value="<?php esc_attr_e( 'The email is correct' ); ?>">
			</div>
			<div class="admin-email__actions-secondary"><a href="#"><?php esc_html_e( 'Remind me later' ); ?></a></div>
		</div>
	</form>
<?php elseif ( 'lostpassword' === $screen ) : ?>
	<div id="login-message" class="notice notice-info message"><p><?php esc_html_e( 'Please enter your username or email address. You will receive an email message with instructions on how to reset your password.' ); ?></p></div>
	<form name="lostpasswordform" id="lostpasswordform" action="#" onsubmit="return false">
		<p>
			<label for="user_login"><?php esc_html_e( 'Username or Email Address' ); ?></label>
			<input type="text" id="user_login" class="input" size="20" autocomplete="off">
		</p>
<?php if ( $turnstile ) : ?>
		<div class="g6-preview-turnstile">Cloudflare Turnstile</div>
<?php endif; ?>
		<p class="submit"><input type="submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Get New Password' ); ?>"></p>
	</form>
	<p id="nav"><a class="wp-login-log-in" href="#"><?php esc_html_e( 'Log in' ); ?></a></p>
<?php else : ?>
<?php if ( $interim ) : ?>
	<div class="notice notice-info message"><p><?php esc_html_e( 'Your session has expired. Please log in to continue where you left off.' ); ?></p></div>
<?php endif; ?>
	<form name="loginform" id="loginform" action="#" onsubmit="return false">
		<p>
			<label for="user_login"><?php esc_html_e( 'Username or Email Address' ); ?></label>
			<input type="text" id="user_login" class="input" size="20" autocomplete="off">
		</p>
		<div class="user-pass-wrap">
			<label for="user_pass"><?php esc_html_e( 'Password' ); ?></label>
			<div class="wp-pwd">
				<input type="password" id="user_pass" class="input password-input" size="20" autocomplete="off">
				<button type="button" class="button button-secondary wp-hide-pw hide-if-no-js" aria-label="<?php esc_attr_e( 'Show password' ); ?>"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button>
			</div>
		</div>
<?php if ( $turnstile ) : ?>
		<div class="g6-preview-turnstile">Cloudflare Turnstile</div>
<?php endif; ?>
		<p class="forgetmenot"><input name="rememberme" type="checkbox" id="rememberme" checked> <label for="rememberme"><?php esc_html_e( 'Remember Me' ); ?></label></p>
		<p class="submit"><input type="submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Log In' ); ?>"></p>
	</form>
<?php if ( ! $interim ) : ?>
	<p id="nav"><a class="wp-login-lost-password" href="#"><?php esc_html_e( 'Lost your password?' ); ?></a></p>
<?php endif; ?>
<?php endif; ?>
<?php if ( ! $interim ) : ?>
	<p id="backtoblog"><a href="#">&larr; <?php echo esc_html( sprintf( _x( 'Go to %s', 'site' ), $site ) ); ?></a></p>
	<?php the_privacy_policy_link( '<div class="privacy-policy-page-link">', '</div>' ); ?>
<?php endif; ?>
</div>
</body>
</html>
		<?php
	}
}
