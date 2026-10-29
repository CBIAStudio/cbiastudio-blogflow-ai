<?php
/**
 * Base edition: the Editorial tab is only an information card with an upgrade link (no controls that pretend to
 * work), hidden when Pro provides the real module or when the user cannot manage options.
 * No WordPress and no network.
 */
define('ABSPATH', __DIR__ . '/');
define('CBIA_PRO_UPGRADE_URL_DEFAULT', 'https://cbia-studio.lemonsqueezy.com/checkout');
$root = dirname(__DIR__);
$pro_root = dirname($root) . '/cbiastudio-blogflow-ai-pro';

$GLOBALS['up_filters'] = array();
$GLOBALS['up_caps'] = array('editorial' => false);
$GLOBALS['up_manage'] = true;
function add_filter($hook, $cb, $priority = 10, $args = 1) { $GLOBALS['up_filters'][$hook][$priority][] = $cb; return true; }
function apply_filters($hook, $value, ...$args) {
    $lists = $GLOBALS['up_filters'][$hook] ?? array();
    ksort($lists);
    foreach ($lists as $list) foreach ($list as $cb) $value = $cb($value, ...$args);
    return $value;
}
function cbia_cap_enabled($cap) { return !empty($GLOBALS['up_caps'][$cap]); }
function current_user_can($cap) { return $cap === 'manage_options' ? $GLOBALS['up_manage'] : false; }
function __($t, $d = null) { return $t; }
function esc_html__($t, $d = null) { return htmlspecialchars($t, ENT_QUOTES); }
function esc_attr__($t, $d = null) { return htmlspecialchars($t, ENT_QUOTES); }
function esc_url($u) { return htmlspecialchars((string) $u, ENT_QUOTES); }

require $root . '/includes/admin/editorial-upsell-admin.php';

$count = 0;
function up_case($c, $name) { global $count; $count++; if (!$c) { fwrite(STDERR, "Case {$count} failed: {$name}\n"); exit(1); } }

$tabs = apply_filters('cbia_admin_tabs', array('blog' => array('label' => 'Blog', 'priority' => 20)));
up_case(isset($tabs['editorial']) && $tabs['editorial']['priority'] === 25 && $tabs['editorial']['callback'] === 'cbia_render_editorial_upsell', 'base edition alone shows the Editorial information tab');
ob_start();
cbia_render_editorial_upsell();
$html = ob_get_clean();
up_case(strpos($html, 'href="https://cbia-studio.lemonsqueezy.com/checkout"') !== false && substr_count($html, 'rel="noopener noreferrer"') === 2, 'card links to the upgrade page safely');
up_case(!preg_match('/<(input|select|textarea|button|form)\b/i', $html), 'no controls that pretend to work');
up_case(strpos($html, 'keeps working exactly as it does now') !== false, 'states that classic generation is unchanged');
up_case(stripos($html, 'ranking') === false && stripos($html, 'traffic') === false, 'no promises about rankings or traffic');

$GLOBALS['up_caps']['editorial'] = true;
up_case(!isset(apply_filters('cbia_admin_tabs', array())['editorial']), 'hidden when Pro provides the editorial capability (also in add-on mode)');
$GLOBALS['up_caps']['editorial'] = false;
$real = array('editorial' => array('label' => 'Editorial', 'callback' => 'real_module', 'priority' => 25));
up_case(apply_filters('cbia_admin_tabs', $real)['editorial']['callback'] === 'real_module', 'never replaces a real Editorial tab');
$GLOBALS['up_manage'] = false;
up_case(!isset(apply_filters('cbia_admin_tabs', array())['editorial']), 'hidden for users who cannot manage options');

$line = "CBIA_INCLUDES_DIR . 'admin/editorial-upsell-admin.php',";
up_case(strpos(file_get_contents($root . '/includes/core/bootstrap.php'), $line) !== false, 'base bootstrap loads the file');
if (is_dir($pro_root)) {
    up_case(strpos(file_get_contents($pro_root . '/includes/core/bootstrap.php'), $line) !== false, 'Pro bootstrap keeps the same list (core stays identical)');
    up_case(!file_exists($pro_root . '/includes/admin/editorial-upsell-admin.php'), 'the information tab is not shipped inside Pro');
    up_case(strpos(file_get_contents($pro_root . '/includes/admin/admin-router.php'), "'editorial' => 'dashicons-welcome-write-blog'") !== false, 'Pro router has the Editorial icon');
}
up_case(strpos(file_get_contents($root . '/includes/admin/admin-router.php'), "'editorial' => 'dashicons-welcome-write-blog'") !== false, 'base router has the Editorial icon');

echo "editorial-upsell-test: {$count}/{$count} OK\n";
