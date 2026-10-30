<?php
// Classic Blog inbound link ("You may also like") and the status of the new post: drafts and scheduled posts never
// change a published post nor receive a public link; a published post keeps its legitimate inbound link; a scheduled
// post gets it when WordPress publishes it.
define('ABSPATH', __DIR__ . '/');

$GLOBALS['inb_posts'] = array();
$GLOBALS['inb_meta'] = array();
$GLOBALS['inb_updates'] = array();
$GLOBALS['inb_actions'] = array();
$GLOBALS['inb_queries'] = array();

function inb_post($id, $status, $content = '<p>Body.</p>') {
    $GLOBALS['inb_posts'][$id] = (object) array('ID' => $id, 'post_type' => 'post', 'post_status' => $status, 'post_content' => $content, 'post_title' => "Post {$id}");
}
function get_post($id) { return $GLOBALS['inb_posts'][(int) $id] ?? null; }
function get_post_status($id) { return isset($GLOBALS['inb_posts'][(int) $id]) ? $GLOBALS['inb_posts'][(int) $id]->post_status : false; }
function get_permalink($id) { return 'https://example.test/?p=' . (int) $id; }
function get_the_title($id) { return 'Post ' . (int) $id; }
function wp_get_post_categories($id, $args = array()) { return array(3); }
function get_posts($args) {
    $GLOBALS['inb_queries'][] = $args;
    $ids = array();
    foreach ($GLOBALS['inb_posts'] as $p) {
        if ($p->post_status === $args['post_status'] && !in_array($p->ID, (array) $args['post__not_in'], true)) $ids[] = $p->ID;
    }
    rsort($ids);
    return array_slice($ids, 0, 1);
}
function wp_update_post($postarr, $wp_error = false) {
    $GLOBALS['inb_updates'][] = $postarr;
    $GLOBALS['inb_posts'][(int) $postarr['ID']]->post_content = $postarr['post_content'];
    return (int) $postarr['ID'];
}
function is_wp_error($value) { return false; }
function clean_post_cache($id) {}
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_url($s) { return (string) $s; }
function cbia_log($message, $level = 'INFO') {}
function cbia_get_settings() { return array('post_language' => 'English'); }
function get_post_meta($id, $key, $single = false) { return $GLOBALS['inb_meta'][(int) $id][$key] ?? ''; }
function update_post_meta($id, $key, $value) { $GLOBALS['inb_meta'][(int) $id][$key] = (string) $value; return true; }
function delete_post_meta($id, $key) { unset($GLOBALS['inb_meta'][(int) $id][$key]); return true; }
function add_action($hook, $callback, $priority = 10, $args = 1) { $GLOBALS['inb_actions'][] = array($hook, $callback, $priority); return true; }

class Inb_WPDB {
    public $posts = 'wp_posts';
    public function esc_like($s) { return addcslashes((string) $s, '_%\\'); }
    public function prepare($query, ...$args) { return $query; }
    public function get_var($query) { return 0; }
}
$GLOBALS['wpdb'] = new Inb_WPDB();

require dirname(__DIR__) . '/includes/engine/posts.php';

$count = 0;
function inb_check($condition, $message) {
    global $count;
    $count++;
    if (!$condition) throw new RuntimeException("Case {$count} failed: {$message}");
}
function inb_reset() { $GLOBALS['inb_updates'] = array(); $GLOBALS['inb_queries'] = array(); }

inb_post(10, 'publish');

// 1. A draft created by the engine: no published post is modified and no link to the draft exists.
inb_post(20, 'draft');
inb_reset();
$r = cbia_add_inbound_link_for_new_post(20);
inb_check($r === false && !$GLOBALS['inb_updates'] && strpos(get_post(10)->post_content, '?p=20') === false, 'a draft never adds a link to a published post');
inb_check(get_post_meta(20, '_cbia_inbound_link_pending') === '', 'a draft is not queued for a later link');

// 2. A scheduled post: nothing now (it is not public yet), queued for its publication.
inb_post(30, 'future');
inb_reset();
$r = cbia_add_inbound_link_for_new_post(30);
inb_check($r === false && !$GLOBALS['inb_updates'] && strpos(get_post(10)->post_content, '?p=30') === false, 'a scheduled post adds no public link before it is published');
inb_check(get_post_meta(30, '_cbia_inbound_link_pending') === '1', 'a scheduled post is queued for its publication');
inb_check(!$GLOBALS['inb_queries'], 'non-public posts return before any query');

// 3. Pending review and private posts are not public either.
foreach (array(40 => 'pending', 41 => 'private') as $id => $status) {
    inb_post($id, $status);
    inb_reset();
    inb_check(cbia_add_inbound_link_for_new_post($id) === false && !$GLOBALS['inb_updates'] && get_post_meta($id, '_cbia_inbound_link_pending') === '', "a {$status} post gets no link and is not queued");
}

// 4. A published post keeps the legitimate inbound link from the latest published post.
inb_post(50, 'publish');
inb_reset();
$r = cbia_add_inbound_link_for_new_post(50);
inb_check($r === true && count($GLOBALS['inb_updates']) === 1 && (int) $GLOBALS['inb_updates'][0]['ID'] === 10, 'a published post gets one inbound link from a published post');
inb_check(strpos(get_post(10)->post_content, '<!-- cbia-inbound-link:50 -->') !== false && strpos(get_post(10)->post_content, 'href="https://example.test/?p=50"') !== false, 'the link carries its marker and the permalink');
inb_check(($GLOBALS['inb_queries'][0]['post_status'] ?? '') === 'publish', 'the source is always a published post');
inb_reset();
inb_check(cbia_add_inbound_link_for_new_post(50) === false && !$GLOBALS['inb_updates'], 'the link is never added twice');

// 5. The scheduled post is published by WordPress (cron or by hand): it receives its link then, once.
$hooked = array_values(array_filter($GLOBALS['inb_actions'], static function ($a) { return $a[0] === 'future_to_publish'; }));
inb_check($hooked && $hooked[0][1] === 'cbia_add_inbound_link_on_scheduled_publish' && $hooked[0][2] === 20, 'future_to_publish is hooked after WordPress publishes the post');
$GLOBALS['inb_posts'][30]->post_status = 'publish';
inb_reset();
cbia_add_inbound_link_on_scheduled_publish(get_post(30));
inb_check(count($GLOBALS['inb_updates']) === 1 && strpos(get_post(50)->post_content, '<!-- cbia-inbound-link:30 -->') !== false, 'the published scheduled post gets its inbound link');
inb_check(get_post_meta(30, '_cbia_inbound_link_pending') === '', 'the queue mark is removed');
inb_reset();
cbia_add_inbound_link_on_scheduled_publish(get_post(30));
inb_check(!$GLOBALS['inb_updates'], 'publishing again adds nothing');

// 6. Any other scheduled post that WordPress publishes (not created by the engine) is left alone.
inb_post(60, 'publish');
inb_reset();
cbia_add_inbound_link_on_scheduled_publish(get_post(60));
inb_check(!$GLOBALS['inb_updates'] && !$GLOBALS['inb_queries'], 'posts without the queue mark are not touched');

// 7. A draft published by hand later does not trigger a hidden link either.
$GLOBALS['inb_posts'][20]->post_status = 'publish';
inb_reset();
cbia_add_inbound_link_on_scheduled_publish(get_post(20));
inb_check(!$GLOBALS['inb_updates'], 'a draft published by hand changes no other post');

// 8. The generation path still asks for the link right after creating the post.
$source = file_get_contents(dirname(__DIR__) . '/includes/engine/posts.php');
inb_check(substr_count($source, 'cbia_add_inbound_link_for_new_post((int)$post_id);') === 1, 'cbia_create_single_blog_post still requests the inbound link once');

echo "blog-inbound-link-status: {$count}/{$count} OK\n";
