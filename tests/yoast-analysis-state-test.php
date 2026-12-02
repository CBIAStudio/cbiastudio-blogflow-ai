<?php
/**
 * Yoast SEO and readability scores are computed by Yoast in the post editor. BlogFlow only reads them:
 * posts created or edited outside the editor are reported as pending/outdated, never filled with estimates.
 */
define('ABSPATH', __DIR__ . '/');
define('WPSEO_VERSION', '28.9');

$GLOBALS['posts'] = array();
$GLOBALS['meta'] = array();
$GLOBALS['actions'] = array();
$GLOBALS['log'] = array();
$GLOBALS['reindexed'] = array();
$GLOBALS['yoast_options'] = array('keyword_analysis_active' => true, 'content_analysis_active' => true);

final class WPSEO_Options {
    public static function get($key, $default = null) { return $GLOBALS['yoast_options'][$key] ?? $default; }
}
final class CBIA_Test_Yoast_Services {
    public function get($class) {
        return new class($class) {
            public function __construct(private string $class) {}
            public function build_indexable($id) { $GLOBALS['reindexed'][] = (int) $id; }
            public function find_by_id_and_type($id, $type, $auto_create) { return (object) array('object_id' => $id); }
        };
    }
}
function YoastSEO() { return (object) array('classes' => new CBIA_Test_Yoast_Services()); }

final class WP_Query {
    public array $posts = array();
    public function __construct(array $args) {
        $rows = array_values($GLOBALS['posts']);
        $rows = array_filter($rows, static fn($p) => $p->post_type === $args['post_type'] && in_array($p->post_status, $args['post_status'], true));
        if (isset($args['post__in'])) {
            $rows = array_filter($rows, static fn($p) => in_array($p->ID, $args['post__in'], true));
            usort($rows, static fn($a, $b) => array_search($a->ID, $args['post__in'], true) <=> array_search($b->ID, $args['post__in'], true));
        } else {
            usort($rows, static fn($a, $b) => strcmp($b->post_date, $a->post_date));
        }
        foreach ((array) ($args['meta_query'] ?? array()) as $clause) {
            $rows = array_filter($rows, static fn($p) => (string) get_post_meta($p->ID, $clause['key'], true) === (string) $clause['value']);
        }
        $rows = array_slice(array_values($rows), (int) ($args['offset'] ?? 0), (int) $args['posts_per_page']);
        $this->posts = array_map(static fn($p) => $p->ID, $rows);
    }
}

function add_action($hook, $callback, $priority = 10, $args = 1) { $GLOBALS['actions'][$hook][] = $callback; }
function __($text, $domain = '') { return $text; }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_html__($text, $domain = '') { return esc_html($text); }
function esc_url($url) { return htmlspecialchars((string) $url, ENT_QUOTES); }
function absint($value) { return abs((int) $value); }
function sanitize_text_field($text) { return trim(strip_tags((string) $text)); }
function wp_unslash($value) { return $value; }
function wp_strip_all_tags($text) { return trim(strip_tags((string) $text)); }
function is_admin() { return true; }
function current_user_can($cap) { return true; }
function check_admin_referer($action, $name) { return true; }
function current_time($type, $gmt = false) { return '2026-12-02 10:00:00'; }
function cbia_log($message, $level = 'INFO') { $GLOBALS['log'][] = (string) $message; }
function get_post($id) { return $GLOBALS['posts'][(int) $id] ?? null; }
function get_the_title($id) { return $GLOBALS['posts'][(int) $id]->post_title ?? ''; }
function get_edit_post_link($id, $context = 'display') { return 'http://127.0.0.1/wp-admin/post.php?post=' . (int) $id . '&action=edit'; }
function wp_is_post_revision($id) { return false; }
function metadata_exists($type, $id, $key) { return array_key_exists($key, $GLOBALS['meta'][(int) $id] ?? array()); }
function get_post_meta($id, $key, $single = false) { return $GLOBALS['meta'][(int) $id][$key] ?? ''; }
function update_post_meta($id, $key, $value) { $GLOBALS['meta'][(int) $id][$key] = $value; return true; }
function delete_post_meta($id, $key) { unset($GLOBALS['meta'][(int) $id][$key]); return true; }

function add_test_post(int $id, string $title, string $status, array $meta, string $date): void {
    $GLOBALS['posts'][$id] = (object) array('ID' => $id, 'post_type' => 'post', 'post_status' => $status, 'post_title' => $title,
        'post_content' => '<p>' . $title . ' – contenido de prueba con varias frases. Otra frase.</p>', 'post_name' => 'p-' . $id, 'post_date' => $date);
    $GLOBALS['meta'][$id] = $meta;
}

require __DIR__ . '/../includes/integrations/yoast-legacy.php';

$count = 0;
function check(bool $condition, string $label): void {
    global $count;
    $count++;
    if (!$condition) {
        fwrite(STDERR, "FAIL {$label}\n");
        exit(1);
    }
}

// Fixtures: 2302 scheduled MCP post with SEO fields and no Yoast scores, 2083 without the CBIA mark,
// 3000 analyzed by Yoast in the editor, 3001 analyzed without a focus keyphrase (readability only).
add_test_post(2302, 'Programada por MCP', 'future', array('_cbia_created' => '1', '_yoast_wpseo_focuskw' => 'frase', '_yoast_wpseo_metadesc' => 'Descripción.'), '2026-12-10 09:00:00');
add_test_post(2083, 'Sin marca', 'publish', array('_yoast_wpseo_focuskw' => 'otra'), '2026-11-20 09:00:00');
add_test_post(3000, 'Analizada', 'publish', array('_cbia_created' => '1', '_yoast_wpseo_focuskw' => 'clave', '_yoast_wpseo_linkdex' => '72', '_yoast_wpseo_content_score' => '30'), '2026-11-01 09:00:00');
add_test_post(3001, 'Solo legibilidad', 'draft', array('_cbia_created' => '1', '_yoast_wpseo_content_score' => '90'), '2026-10-01 09:00:00');
$scores = static fn(int $id) => array($GLOBALS['meta'][$id]['_yoast_wpseo_linkdex'] ?? null, $GLOBALS['meta'][$id]['_yoast_wpseo_content_score'] ?? null);

$pending = cbia_yoast_analysis_state(2302);
check($pending['status'] === 'pending' && $pending['seo_score'] === null && $pending['readability_score'] === null, 'a post without Yoast scores is pending');
check(str_contains($pending['edit_url'], 'post=2302&action=edit') && $pending['focus_keyphrase'], 'pending state links to the post editor');
$summary = cbia_yoast_analysis_summary(2302);
check($summary['analysis'] === 'pending' && $summary['requires_editor_save'] === true, 'connector summary says the editor must save the post');
$analyzed = cbia_yoast_analysis_state(3000);
check($analyzed['status'] === 'analyzed' && $analyzed['seo_score'] === 72 && $analyzed['readability_score'] === 30, 'scores saved by Yoast are read as they are');
$readability = cbia_yoast_analysis_state(3001);
check($readability['status'] === 'analyzed' && $readability['seo_score'] === null && $readability['readability_score'] === 90, 'readability without keyphrase is a valid analysis');
check(cbia_yoast_analysis_summary(3000)['requires_editor_save'] === false, 'analyzed posts need no editor save');

// Default batch keeps the _cbia_created filter, never writes scores and refreshes each index once.
list($processed, $metas, $scores_changed, $reindex_ok, $report) = cbia_yoast_run_batch('semaphore', 50, true, true, 0);
check($processed === 3 && $scores_changed === 0 && $reindex_ok === 3,'default batch reviews the three marked posts and changes no score');
check(!in_array(2083, $GLOBALS['reindexed'], true), 'default batch still skips posts without _cbia_created');
check(count($GLOBALS['reindexed']) === 3 && count(array_unique($GLOBALS['reindexed'])) === 3, 'each post is reindexed once');
check($report['pending'] === 1 && $report['analyzed'] === 2 && $report['outdated'] === 0, 'report counts pending and analyzed posts');
check(count($report['items']) === 1 && $report['items'][0]['id'] === 2302 && str_contains($report['items'][0]['edit_url'], 'post=2302'), 'report lists the pending post with its editor link');
check($scores(2302) === array(null, null) && $scores(3000) === array('72', '30') && $scores(3001) === array(null, '90'), 'force never writes or overwrites Yoast scores');

// Explicit review of a post without the CBIA mark, without marking it.
$GLOBALS['reindexed'] = array();
list($processed, , , , $report) = cbia_yoast_run_batch('semaphore', 50, false, true, 0, cbia_yoast_parse_post_ids('2083; 2083, 999999 abc'));
check($processed === 1 && $GLOBALS['reindexed'] === array(2083) && $report['explicit'], 'explicit IDs include an unmarked MCP post');
check(!isset($GLOBALS['meta'][2083]['_cbia_created']) && $report['not_found'] === array(999999), 'explicit review does not mark the post and reports missing IDs');
check(cbia_yoast_parse_post_ids(implode(',', range(1, 80))) === range(1, 50), 'explicit IDs are capped at 50');

// Edits made outside the editor make an existing analysis outdated; Yoast's editor save clears it.
$before = clone $GLOBALS['posts'][3000];
$GLOBALS['posts'][3000]->post_content .= '<p>Párrafo añadido por MCP.</p>';
cbia_yoast_on_post_updated(3000, $GLOBALS['posts'][3000], $before);
check(cbia_yoast_analysis_state(3000)['status'] === 'outdated' && $scores(3000) === array('72', '30'), 'content changed outside the editor marks the analysis outdated and keeps the scores');
check(str_contains(cbia_yoast_analysis_log_message(3000, cbia_yoast_analysis_state(3000)), 'outdated on post 3000'), 'old posts log explains the outdated analysis');
cbia_yoast_saving_post($GLOBALS['posts'][3000]);
cbia_yoast_on_saved_postdata();
check(cbia_yoast_analysis_state(3000)['status'] === 'analyzed' && cbia_yoast_saving_post() === 0, 'saving in the editor restores the Yoast state');
cbia_yoast_on_seo_meta_changed(1, 3000, '_yoast_wpseo_focuskw');
check(cbia_yoast_analysis_state(3000)['status'] === 'outdated', 'changing the focus keyphrase outside the editor marks it outdated');
cbia_yoast_on_seo_meta_changed(1, 3001, '_cbia_unrelated');
check(cbia_yoast_analysis_state(3001)['status'] === 'analyzed', 'unrelated metadata does not invalidate the analysis');
$before = clone $GLOBALS['posts'][2302];
$GLOBALS['posts'][2302]->post_title .= ' editada';
cbia_yoast_on_post_updated(2302, $GLOBALS['posts'][2302], $before);
check(!isset($GLOBALS['meta'][2302]['_cbia_yoast_outdated']) && cbia_yoast_analysis_state(2302)['status'] === 'pending', 'a pending post stays pending without extra metadata');
foreach (array('post_updated', 'added_post_meta', 'updated_post_meta', 'wpseo_save_compare_data', 'wpseo_saved_postdata', 'cbia_after_post_created') as $hook) {
    check(!empty($GLOBALS['actions'][$hook]), "hook {$hook} registered");
}

// Creation hook: fills empty SEO metas, reindexes once and leaves the analysis pending.
add_test_post(4000, 'Nueva por external-article-save', 'draft', array(), '2026-12-02 09:00:00');
$GLOBALS['reindexed'] = array();
cbia_yoast_on_post_created(4000);
check($GLOBALS['reindexed'] === array(4000) && $scores(4000) === array(null, null), 'post creation reindexes once and writes no score');
check(($GLOBALS['meta'][4000]['_yoast_wpseo_metadesc'] ?? '') !== '' && cbia_yoast_analysis_state(4000)['status'] === 'pending', 'post creation fills metas and reports the pending analysis');
check(str_contains(end($GLOBALS['log']), 'yoast_analysis=pending'), 'creation log reports the pending analysis');

// Disabled analyses and inactive Yoast are reported as such.
$GLOBALS['yoast_options'] = array('keyword_analysis_active' => false, 'content_analysis_active' => false);
check(cbia_yoast_analysis_state(4000)['status'] === 'disabled', 'disabled Yoast analyses are not reported as pending');
$GLOBALS['yoast_options'] = array('keyword_analysis_active' => true, 'content_analysis_active' => true);

// Admin form: explicit IDs reach the batch and the result describes what happened.
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array('cbia_yoast_action' => 'semaphore', 'cbia_yoast_batch' => '10', 'cbia_yoast_offset' => '0', 'cbia_yoast_post_ids' => '2083, 2302', 'cbia_yoast_nonce' => 'x');
$result = cbia_yoast_handle_post(50, 0, false, true);
check(count($result) === 6 && $result[5] === '2083, 2302' && $result[4]['processed'] === 2, 'form returns the report and the reviewed IDs');
$html = cbia_yoast_render_batch_report($result[4]);
check(str_contains($html, 'Analysis pending: 2') && str_contains($html, 'Open in editor') && str_contains($html, 'post=2083&amp;action=edit'), 'report shows pending posts with editor links');
check(str_contains($html, 'does not write SEO or readability scores') && !str_contains(strtolower($html), 'traffic'), 'report says scores are not written');
check(cbia_yoast_render_batch_report(null) === '', 'no report before running a batch');
$_POST = array();

// Meta description fallback strips a leading "Title – " again (UTF-8 dashes).
check(cbia_yoast_generate_meta_description('Guía', '<p>Guía – Texto de prueba.</p>') === 'Texto de prueba.', 'meta description fallback strips the title with an en dash');

// Wiring in the other files of the same edition.
$root = dirname(__DIR__);
$legacy = (string) file_get_contents($root . '/includes/integrations/yoast-legacy.php');
$config = (string) file_get_contents($root . '/includes/admin/views/config.php');
$oldposts = (string) file_get_contents($root . '/includes/engine/oldposts.php');
$external = (string) file_get_contents($root . '/includes/services/class-cbia-external-article.php');
$operations = (string) file_get_contents($root . '/includes/connectivity/class-cbia-connectivity-operations.php');
check(!preg_match('/update_post_meta\([^;]*_yoast_wpseo_(linkdex|content_score)/', $legacy . $oldposts . $external . $operations), 'no code path writes Yoast score fields');
check(!preg_match('/Ã|â€/u', $legacy), 'Yoast integration has no mojibake');
check(str_contains($config, 'cbia_yoast_post_ids') && str_contains($config, 'cbia_yoast_render_batch_report') && !str_contains($config, 'Refresh traffic lights'), 'settings card offers explicit IDs and the result report');
check(!str_contains($oldposts, 'cbia_yoast_update_semaphore_scores(') && substr_count($oldposts, 'cbia_yoast_analysis_log_message(') === 2, 'old posts reports the Yoast analysis instead of claiming updated traffic lights');
check(str_contains($external, "\$result['yoast'] = cbia_yoast_analysis_summary(") && str_contains($operations, "array( 'yoast' => cbia_yoast_analysis_summary("), 'connector responses include the Yoast analysis state');

echo "yoast-analysis-state: {$count}/{$count} OK\n";
