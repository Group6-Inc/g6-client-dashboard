<?php
/**
 * Checks for the login customizer's colour handling — run with:
 *
 *     php tests/test-login-colors.php
 *
 * What it protects: colours from the Login tab are printed straight into a
 * <style> block on wp-login.php, the one page every visitor can load. A
 * value that ends the declaration or the block is CSS (or HTML) injection
 * there. The settings deliberately accept var(--x) and rgb()/hsl() as well
 * as hex, so "hex only" is not the rule; this pins down what is.
 *
 * And that an empty Button Text picks whichever of white / near-black is
 * readable on the button colour, the same way in PHP as in the settings JS.
 */

define('ABSPATH', '/tmp');

set_error_handler(function (int $no, string $msg, string $file, int $line) {
    fwrite(STDERR, sprintf("PHP diagnostic: %s (%s:%d)\n", $msg, basename($file), $line));
    $GLOBALS['php_diagnostics'] = ($GLOBALS['php_diagnostics'] ?? 0) + 1;
    return true;
});
$GLOBALS['php_diagnostics'] = 0;

$GLOBALS['filters'] = [];
function add_action(...$a) {}
function add_filter($hook, $cb) { $GLOBALS['filters'][$hook] = $cb; }
function get_bloginfo($what = '') { return 'Acme & Sons <Test>'; }
function esc_url($u) { return $u; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function absint($n) { return abs((int) $n); }
function home_url($path = '') { return 'https://example.test' . $path; }
function admin_url($path = '') { return 'https://example.test/wp-admin/' . $path; }
function current_time($f) { return '2026-12-03 12:00:00'; }

require __DIR__ . '/../includes/config.php';
require __DIR__ . '/../includes/login-customizer.php';

$failures = 0;
function check(string $label, bool $ok): void {
    global $failures;
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$ok) $failures++;
}

// ── g6_sanitize_css_color: accepted ─────────────────────────────────────
foreach (['#fff', '#FF6E61', '#ff6e6180', '#abcd', 'rgb(255, 110, 97)', 'rgba(0 0 0 / 50%)',
          'hsl(5 100% 69%)', 'var(--brand)', 'var(--brand-primary_2)', 'transparent', 'rebeccapurple',
          '  #111111  '] as $v) {
    check("accepts " . var_export($v, true), g6_sanitize_css_color($v, 'FALLBACK') === trim($v));
}

// ── g6_sanitize_css_color: refused ──────────────────────────────────────
foreach (['red; } body { display:none', '#fff;}</style><script>alert(1)</script>',
          'url(https://evil.test/x.png)', 'URL (//evil.test)', '-webkit-image-set(x)', 'expression(alert(1))',
          '#ggg', '#12345', "red\\;", 'red"', "red'", 'a:b', str_repeat('a', 101), '', '   ', null, 42, ['#fff']] as $v) {
    check("refuses " . var_export(is_array($v) ? 'array' : $v, true), g6_sanitize_css_color($v, 'FALLBACK') === 'FALLBACK');
}

// ── contrast ────────────────────────────────────────────────────────────
check('black on white is 21:1', abs(g6_contrast_ratio('#000', '#ffffff') - 21) < 0.01);
check('same colour is 1:1', abs(g6_contrast_ratio('#ff6e61', '#FF6E61') - 1) < 0.01);
check('default coral + white is below 4.5', g6_contrast_ratio('#ff6e61', '#ffffff') < 4.5);
check('non-hex has no ratio', g6_contrast_ratio('var(--x)', '#fff') === null);

check('auto text on default coral is dark', g6_readable_text_on('#ff6e61') === '#111111');
check('auto text on navy is white', g6_readable_text_on('#0b3d91') === '#ffffff');
check('auto text on var() keeps white', g6_readable_text_on('var(--brand)') === '#ffffff');

// ── rendered CSS ────────────────────────────────────────────────────────
function render(array $cfg): string {
    $c = new G6_Login_Customizer(array_merge(g6_default_config()['login'], $cfg));
    ob_start();
    $c->output_css();
    return ob_get_clean();
}

$css = render([]);
check('default: button text is auto dark', str_contains($css, '--g6-button-text: #111111;'));
check('default: accent variable set', str_contains($css, '--g6-accent: #ff6e61;'));
check('admin theme colour follows the accent', str_contains($css, '--wp-admin-theme-color: var(--g6-accent);'));
check('default: rgb triplet for hex accent', str_contains($css, '--wp-admin-theme-color--rgb: 255, 110, 97;'));
check('buttons read the variables', (bool) preg_match('/#wp-submit \{[^}]*color: var\(--g6-button-text\);/', $css));
check('rules print no setting directly', !preg_match('/#ff6e61|#111111/', substr($css, strpos($css, "}\n") + 2)));

$css = render(['button_text_color' => '#ffffff']);
check('explicit button text wins over auto', str_contains($css, '--g6-button-text: #ffffff;'));

$css = render(['accent_color' => 'var(--brand)']);
check('var() accent passes through', str_contains($css, '--g6-accent: var(--brand);'));
check('var() accent: no rgb triplet', !str_contains($css, '--wp-admin-theme-color--rgb'));

$css = render(['logo_url' => '', 'hero_image_url' => '', 'logo_height' => 80]);
check('no logo: WordPress logo', str_contains($css, "--g6-logo: url('https://example.test/wp-admin/images/wordpress-logo.svg');"));
check('no hero: none', str_contains($css, '--g6-hero: none;'));
check('logo height variable', str_contains($css, '--g6-logo-h: 80px;'));

$css = render([
    'bg_color'          => '#000;}</style><script>x</script>',
    'accent_color'      => 'red;}body{display:none',
    'link_color'        => 'url(//evil.test)',
    'button_text_color' => '"><img src=x>',
]);
check('injected values never reach the CSS', !preg_match('/<script|<img|display:none|evil\.test/', $css));
check('injected values fall back to defaults',
    str_contains($css, '--g6-bg: #111111;') && str_contains($css, '--g6-accent: #ff6e61;'));
check('exactly one </style>', substr_count($css, '</style>') === 1);

// ── header text ─────────────────────────────────────────────────────────
check('login_headertext is hooked', isset($GLOBALS['filters']['login_headertext']));
check('header text is the escaped site name',
    call_user_func($GLOBALS['filters']['login_headertext']) === 'Acme &amp; Sons &lt;Test&gt;');

echo "\n";
if ($GLOBALS['php_diagnostics'] > 0) {
    echo $GLOBALS['php_diagnostics'] . " PHP diagnostic(s)\n";
    exit(1);
}
echo $failures ? "$failures failure(s)\n" : "all passed\n";
exit($failures ? 1 : 0);
