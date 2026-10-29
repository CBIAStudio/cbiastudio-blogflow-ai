<?php
/**
 * H-03: the Oldposts run profile (template, text provider and model, image provider and model) must reach the engine,
 * survive a resumed background run, never fall back to another provider without opt-in and be validated before any
 * request. Loads the cbia_get_settings() of the main plugin file first, as WordPress does, so the core copy in
 * includes/engine/base.php is skipped exactly like in production.
 */
define('ABSPATH', __DIR__ . '/');
define('CBIA_OPTION_SETTINGS', 'cbia_settings');

$GLOBALS['test_options'] = array();
$GLOBALS['test_filters'] = array();
$GLOBALS['test_http'] = array();
$GLOBALS['test_http_queue'] = array();
$GLOBALS['test_batches'] = array();
$GLOBALS['test_scheduled'] = array();

class WP_Error {
    private $message;
    public function __construct($code = '', $message = '') { $this->message = (string) $message; }
    public function get_error_message() { return $this->message; }
}
function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value)); }
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function absint($value) { return abs((int) $value); }
function __($text, $domain = '') { return $text; }
function esc_html__($text, $domain = '') { return $text; }
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function add_action() { return true; }
function has_action() { return false; }
function add_filter($tag, $callback, $priority = 10, $args = 1) { $GLOBALS['test_filters'][$tag][] = $callback; return true; }
function apply_filters($tag, $value, ...$args) {
    foreach ($GLOBALS['test_filters'][$tag] ?? array() as $callback) $value = $callback($value, ...$args);
    return $value;
}
function get_option($key, $default = false) { return array_key_exists($key, $GLOBALS['test_options']) ? $GLOBALS['test_options'][$key] : $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['test_options'][$key] = $value; return true; }
function add_option($key, $value, $deprecated = '', $autoload = null) { if (array_key_exists($key, $GLOBALS['test_options'])) return false; $GLOBALS['test_options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['test_options'][$key]); return true; }
function current_time($type) { return $type === 'mysql' ? '2026-10-29 21:00:00' : time(); }
function wp_generate_uuid4() { return '00000000-0000-4000-8000-0000000000h3'; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function wp_next_scheduled($hook) { return $GLOBALS['test_scheduled'][$hook] ?? false; }
function wp_schedule_single_event($ts, $hook) { $GLOBALS['test_scheduled'][$hook] = $ts; return true; }
function wp_clear_scheduled_hook($hook) { unset($GLOBALS['test_scheduled'][$hook]); return true; }
function spawn_cron() { return true; }
function cbia_cap_enabled($cap) { return true; }
function cbia_log($message, $level = 'INFO') {}
function cbia_oldposts_log_message($message) { $GLOBALS['test_log'][] = (string) $message; }
function cbia_check_stop_flag() { return false; }
function wp_remote_retrieve_response_code($response) { return (int) ($response['response']['code'] ?? 0); }
function wp_remote_retrieve_body($response) { return (string) ($response['body'] ?? ''); }
function wp_remote_retrieve_header($response, $name) { return (string) ($response['headers'][strtolower($name)] ?? ''); }
function wp_remote_retrieve_headers($response) { return (array) ($response['headers'] ?? array()); }
function wp_safe_remote_request($url, $args = array()) {
    $host = (string) parse_url($url, PHP_URL_HOST);
    $GLOBALS['test_http'][] = array('host' => $host, 'url' => $url, 'body' => json_decode((string) ($args['body'] ?? ''), true));
    $next = array_shift($GLOBALS['test_http_queue']);
    return $next ?: test_ok_response($host);
}

// Simulated provider answers (no network).
function test_ok_response($host) {
    $text = 'Choosing a Road Bike for Long Rides: A Practical Guide';
    if ($host === 'api.deepseek.com') $body = array('id' => 'ds', 'model' => 'deepseek-flash', 'choices' => array(array('index' => 0, 'message' => array('role' => 'assistant', 'content' => $text), 'finish_reason' => 'stop')), 'usage' => array('prompt_tokens' => 50, 'completion_tokens' => 12, 'total_tokens' => 62));
    elseif ($host === 'generativelanguage.googleapis.com') $body = array('candidates' => array(array('content' => array('parts' => array(array('text' => $text))), 'finishReason' => 'STOP')), 'usageMetadata' => array('promptTokenCount' => 50, 'candidatesTokenCount' => 12, 'totalTokenCount' => 62));
    elseif ($host === 'api.anthropic.com') $body = array('id' => 'msg', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5', 'content' => array(array('type' => 'text', 'text' => $text)), 'stop_reason' => 'end_turn', 'usage' => array('input_tokens' => 50, 'output_tokens' => 12));
    else $body = array('id' => 'resp', 'object' => 'response', 'status' => 'completed', 'model' => 'gpt-5.6-luna', 'output' => array(array('type' => 'message', 'role' => 'assistant', 'content' => array(array('type' => 'output_text', 'text' => $text)))), 'usage' => array('input_tokens' => 50, 'output_tokens' => 12, 'total_tokens' => 62));
    return array('response' => array('code' => 200), 'headers' => array(), 'body' => json_encode($body));
}
function test_error_response($code) {
    return array('response' => array('code' => $code), 'headers' => array(), 'body' => json_encode(array('error' => array('message' => 'Simulated failure ' . $code))));
}

$root = dirname(__DIR__);
$main = is_file($root . '/ai-blog-builder-pro.php') ? $root . '/ai-blog-builder-pro.php' : $root . '/cbiastudio-blogflow-ai.php';

/** Source of one `if (!function_exists('name')) { ... }` block, up to the next block of the same kind. */
function h03_block($file, $name) {
    $src = file_get_contents($file);
    $start = strpos($src, "if (!function_exists('{$name}'))");
    if ($start === false) throw new RuntimeException("Block {$name} not found in " . basename($file));
    $next = strpos($src, "\nif (!function_exists(", $start + 10);
    return $next === false ? substr($src, $start) : substr($src, $start, $next - $start);
}

// Same order as WordPress: the main plugin file defines its settings getter before the core files load.
eval(h03_block($main, 'cbia_get_default_settings'));
eval(h03_block($main, 'cbia_get_settings'));
// Batch engine stub: records the settings the engine would see and makes one real text call.
function cbia_oldposts_run_batch_v3($opts = array()) {
    $settings = cbia_get_settings();
    $provider = cbia_get_current_provider_key();
    $result = cbia_openai_responses_call('Optimize this title', 'OLDPOSTS_TITLE', 2);
    $GLOBALS['test_batches'][] = array(
        'provider' => $provider,
        'model' => cbia_get_text_model_for_provider($provider, cbia_pick_model()),
        'template' => (string) ($settings['post_length_variant'] ?? ''),
        'image_provider' => cbia_get_image_provider(),
        'image_model' => cbia_get_image_model_for_provider(cbia_get_image_provider(), ''),
        'model_used' => (string) ($result[3] ?? ''),
        'ok' => !empty($result[0]),
        'model_fallback_disabled' => !empty($GLOBALS['cbia_disable_text_model_fallback']),
    );
    return array(count((array) ($opts['post_ids'] ?? array())), 1, 0, 0);
}

require $root . '/includes/support/runtime.php';
require $root . '/includes/support/provider-model-catalog.php';
require $root . '/includes/support/provider-http-security.php';
require $root . '/includes/support/deepseek-v4.php';
require $root . '/includes/integrations/providers.php';
require $root . '/includes/engine/base.php';
require $root . '/includes/engine/models.php';
require $root . '/includes/engine/usage.php';
require $root . '/includes/engine/anthropic.php';
require $root . '/includes/engine/openai.php';
require $root . '/includes/engine/oldposts.php';

$hooks = $root . '/includes/core/hooks.php';
foreach (array('cbia_oldposts_build_run_args_from_request', 'cbia_oldposts_active_run_key', 'cbia_oldposts_get_active_run_state', 'cbia_oldposts_save_active_run_state', 'cbia_oldposts_background_lock_key', 'cbia_oldposts_acquire_background_lock', 'cbia_oldposts_release_background_lock', 'cbia_oldposts_is_state_active', 'cbia_oldposts_schedule_background_run', 'cbia_oldposts_process_background_run') as $block) {
    eval(h03_block($hooks, $block));
}

$cases = 0;
function h03_check($condition, $message) {
    global $cases;
    $cases++;
    if (!$condition) throw new RuntimeException("Case {$cases} failed: {$message}");
}
function h03_hosts() { return array_values(array_unique(array_column($GLOBALS['test_http'], 'host'))); }
function h03_reset($global) {
    $GLOBALS['test_options']['cbia_settings'] = array_merge(array('openai_model' => 'gpt-5.6-luna', 'responses_max_output_tokens' => 1500, 'post_length_variant' => 'long', 'image_provider' => 'openai', 'image_model' => 'gpt-image-2'), $global);
    $GLOBALS['test_options']['cbia_provider_api_keys'] = array('openai' => 'sk-proj-' . str_repeat('A', 48), 'deepseek' => 'sk-' . str_repeat('d', 32), 'google' => 'AIza' . str_repeat('G', 35));
    $GLOBALS['test_http'] = array();
    $GLOBALS['test_http_queue'] = array();
    $GLOBALS['test_batches'] = array();
    unset($GLOBALS['cbia_runtime_settings_overrides'], $GLOBALS['cbia_disable_text_model_fallback']);
}
// PRO registers this filter: the classic DeepSeek -> Google -> OpenAI fallback stays off unless opted in.
$GLOBALS['test_fallback_opt_in'] = false;
add_filter('cbia_text_provider_fallback_enabled', static function ($enabled) { return $enabled && $GLOBALS['test_fallback_opt_in']; });

// ---- The settings getter of the main plugin file applies per-run selections.
h03_reset(array('text_provider' => 'openai', 'text_model' => 'gpt-5.6-luna'));
$GLOBALS['cbia_runtime_settings_overrides'] = array('text_provider' => 'deepseek', 'text_model' => 'deepseek-flash', 'post_length_variant' => 'short');
$s = cbia_get_settings();
h03_check(($s['text_provider'] ?? '') === 'deepseek' && ($s['text_model'] ?? '') === 'deepseek-flash' && ($s['post_length_variant'] ?? '') === 'short', 'main-file cbia_get_settings() applies the run profile');
unset($GLOBALS['cbia_runtime_settings_overrides']);
h03_check(cbia_get_settings()['text_provider'] === 'openai', 'without a run profile the stored settings are used');

// ---- Global OpenAI, batch DeepSeek: the request goes to DeepSeek with the batch model and template.
h03_reset(array('text_provider' => 'openai', 'text_model' => 'gpt-5.6-luna'));
$r = cbia_oldposts_run_batch_with_overrides(array('post_ids' => array(11), 'run_post_length_variant' => 'short', 'run_text_provider' => 'deepseek', 'run_text_model' => 'deepseek-flash'));
$b = $GLOBALS['test_batches'][0] ?? array();
h03_check(($b['provider'] ?? '') === 'deepseek' && ($b['model'] ?? '') === 'deepseek-flash', 'global OpenAI, batch DeepSeek: engine sees DeepSeek and its model');
h03_check(h03_hosts() === array('api.deepseek.com') && ($GLOBALS['test_http'][0]['body']['model'] ?? '') === 'deepseek-flash', 'global OpenAI, batch DeepSeek: request sent to DeepSeek with deepseek-flash');
h03_check(($b['template'] ?? '') === 'short', 'batch template differs from the global one and is used');
h03_check(($b['model_used'] ?? '') === 'deepseek-flash' && !empty($b['ok']), 'effective model reported for Usage is the batch model');
h03_check(!empty($b['model_fallback_disabled']), 'model fallback chain is disabled during the batch');
h03_check(empty($GLOBALS['cbia_runtime_settings_overrides']) && empty($GLOBALS['cbia_disable_text_model_fallback']), 'run profile removed after the batch');
h03_check(cbia_get_current_provider_key() === 'openai', 'stored provider untouched after the batch');

// ---- Global DeepSeek, batch OpenAI.
h03_reset(array('text_provider' => 'deepseek', 'text_model' => 'deepseek-flash'));
cbia_oldposts_run_batch_with_overrides(array('post_ids' => array(12), 'run_text_provider' => 'openai', 'run_text_model' => 'gpt-5.6-luna'));
h03_check(h03_hosts() === array('api.openai.com') && ($GLOBALS['test_http'][0]['body']['model'] ?? '') === 'gpt-5.6-luna', 'global DeepSeek, batch OpenAI: request sent to OpenAI');

// ---- Batch model different from the global model of the same provider.
h03_reset(array('text_provider' => 'openai', 'text_model' => 'gpt-5.6-luna'));
cbia_oldposts_run_batch_with_overrides(array('post_ids' => array(13), 'run_text_provider' => 'openai', 'run_text_model' => 'gpt-5.1'));
h03_check(($GLOBALS['test_batches'][0]['model'] ?? '') === 'gpt-5.1' && ($GLOBALS['test_http'][0]['body']['model'] ?? '') === 'gpt-5.1', 'batch model is used instead of the global model');

// ---- A provider chosen without a model gets that provider's model, never the global model of another provider.
h03_reset(array('text_provider' => 'openai', 'text_model' => 'gpt-5.6-luna'));
cbia_oldposts_run_batch_with_overrides(array('post_ids' => array(14), 'run_text_provider' => 'deepseek', 'run_text_model' => ''));
h03_check(h03_hosts() === array('api.deepseek.com') && ($GLOBALS['test_http'][0]['body']['model'] ?? '') === 'deepseek-flash', 'provider without model resolves to the provider recommended model');

// ---- Image provider and model of the batch.
h03_reset(array('text_provider' => 'openai', 'text_model' => 'gpt-5.6-luna', 'image_provider' => 'openai', 'image_model' => 'gpt-image-2'));
cbia_oldposts_run_batch_with_overrides(array('post_ids' => array(15), 'run_image_provider' => 'google', 'run_image_model' => ''));
$b = $GLOBALS['test_batches'][0] ?? array();
h03_check(($b['image_provider'] ?? '') === 'google' && ($b['image_model'] ?? '') !== '' && ($b['image_model'] ?? '') !== 'gpt-image-2', 'batch image provider gets its own image model');

// ---- Two batches in a row: no contamination.
h03_reset(array('text_provider' => 'openai', 'text_model' => 'gpt-5.6-luna'));
cbia_oldposts_run_batch_with_overrides(array('post_ids' => array(16), 'run_text_provider' => 'deepseek', 'run_text_model' => 'deepseek-flash', 'run_post_length_variant' => 'short'));
cbia_oldposts_run_batch_with_overrides(array('post_ids' => array(17), 'run_text_provider' => 'openai', 'run_text_model' => 'gpt-5.6-luna', 'run_post_length_variant' => 'medium'));
h03_check(array_column($GLOBALS['test_batches'], 'provider') === array('deepseek', 'openai') && array_column($GLOBALS['test_batches'], 'template') === array('short', 'medium'), 'two batches keep their own profile');
h03_check(array_column($GLOBALS['test_http'], 'host') === array('api.deepseek.com', 'api.openai.com'), 'two batches call their own provider');

// ---- Old batch without the new fields: global settings, as before.
h03_reset(array('text_provider' => 'google', 'text_model' => 'gemini-3.8-flash'));
cbia_oldposts_run_batch_with_overrides(array('post_ids' => array(18)));
h03_check(($GLOBALS['test_batches'][0]['provider'] ?? '') === 'google' && h03_hosts() === array('generativelanguage.googleapis.com') && ($GLOBALS['test_batches'][0]['template'] ?? '') === 'long', 'old batch without profile keeps the global provider and template');

// ---- DeepSeek fails without opt-in: no request to Google or OpenAI. With opt-in the classic fallback still works.
h03_reset(array('text_provider' => 'openai', 'text_model' => 'gpt-5.6-luna'));
$GLOBALS['test_http_queue'] = array(test_error_response(500), test_error_response(500), test_error_response(500), test_error_response(500));
cbia_oldposts_run_batch_with_overrides(array('post_ids' => array(19), 'run_text_provider' => 'deepseek', 'run_text_model' => 'deepseek-flash'));
h03_check(h03_hosts() === array('api.deepseek.com') && empty($GLOBALS['test_batches'][0]['ok']), 'DeepSeek failure without opt-in sends nothing to Google or OpenAI');
h03_reset(array('text_provider' => 'openai', 'text_model' => 'gpt-5.6-luna'));
$GLOBALS['test_fallback_opt_in'] = true;
$GLOBALS['test_http_queue'] = array(test_error_response(500), test_error_response(500));
cbia_oldposts_run_batch_with_overrides(array('post_ids' => array(20), 'run_text_provider' => 'deepseek', 'run_text_model' => 'deepseek-flash'));
$GLOBALS['test_fallback_opt_in'] = false;
h03_check(in_array('generativelanguage.googleapis.com', h03_hosts(), true), 'explicit opt-in keeps the classic fallback available');

// ---- Validation before any request.
h03_reset(array('text_provider' => 'openai', 'text_model' => 'gpt-5.6-luna'));
h03_check(cbia_oldposts_validate_run_profile(array('do_title' => 1, 'run_text_provider' => 'deepseek', 'run_text_model' => 'deepseek-flash')) === '', 'valid profile accepted');
h03_check(cbia_oldposts_validate_run_profile(array('do_title' => 1)) === '', 'no profile (global settings) accepted');
h03_check(cbia_oldposts_validate_run_profile(array('do_title' => 1, 'run_text_provider' => 'deepseek', 'run_text_model' => 'gpt-5.6-luna')) !== '', 'model of another provider rejected');
h03_check(cbia_oldposts_validate_run_profile(array('do_title' => 1, 'run_text_provider' => 'openai', 'run_text_model' => 'gpt-unknown-9')) !== '', 'unknown model rejected');
h03_check(cbia_oldposts_validate_run_profile(array('do_title' => 1, 'run_text_provider' => 'acme')) !== '', 'unsupported provider rejected');
h03_check(cbia_oldposts_validate_run_profile(array('do_title' => 1, 'run_text_provider' => 'anthropic', 'run_text_model' => 'claude-haiku-5-5')) !== '', 'provider without credentials rejected when the batch uses AI text');
h03_check(cbia_oldposts_validate_run_profile(array('do_yoast_reindex' => 1, 'run_text_provider' => 'anthropic', 'run_text_model' => 'claude-haiku-5-5')) === '', 'credentials not required when the batch makes no AI text call');
h03_check(cbia_oldposts_validate_run_profile(array('do_title' => 1, 'run_post_length_variant' => 'huge')) !== '', 'invalid template rejected');
h03_check(cbia_oldposts_validate_run_profile(array('do_featured_only' => 1, 'run_image_provider' => 'deepseek')) !== '', 'provider without image support rejected for image actions');
h03_check(count($GLOBALS['test_http']) === 0, 'validation sends no request');

// ---- Request handling: only an explicit selection overrides the global settings.
h03_reset(array('text_provider' => 'openai', 'text_model' => 'gpt-5.6-luna'));
$GLOBALS['test_options']['cbia_oldposts_settings'] = array('run_text_provider' => 'google', 'run_text_model' => 'gemini-3.8-flash', 'run_post_length_variant' => 'short');
$run = cbia_oldposts_build_run_args_from_request(array('cbia_action' => 'run_oldposts'));
h03_check($run['run_text_provider'] === '' && $run['run_text_model'] === '' && $run['run_post_length_variant'] === '', 'request without selection uses the global settings, not the last saved run');
$run = cbia_oldposts_build_run_args_from_request(array('cbia_action' => 'run_oldposts', 'run_text_provider' => 'deepseek', 'run_text_model' => '', 'run_post_length_variant' => 'medium'));
h03_check($run['run_text_provider'] === 'deepseek' && $run['run_text_model'] === 'deepseek-flash' && $run['run_post_length_variant'] === 'medium', 'explicit selection stored in the run with a resolved model');
h03_check(($GLOBALS['test_options']['cbia_settings']['text_provider'] ?? '') === 'openai', 'global settings never overwritten by a run');

// ---- Interrupted and resumed background batch keeps its profile even if the global settings change.
h03_reset(array('text_provider' => 'openai', 'text_model' => 'gpt-5.6-luna'));
$run = cbia_oldposts_build_run_args_from_request(array('cbia_action' => 'run_oldposts', 'run_custom_actions' => 1, 'run_do_title' => 1, 'run_text_provider' => 'deepseek', 'run_text_model' => 'deepseek-flash', 'run_post_length_variant' => 'short'));
$GLOBALS['test_options']['cbia_oldposts_active_run_state'] = array('run_id' => 'r1', 'status' => 'queued', 'queue_ids' => array(31, 32), 'offset' => 0, 'chunk_size' => 1, 'processed' => 0, 'run' => $run, 'ui_state' => array());
cbia_oldposts_process_background_run();
$GLOBALS['test_options']['cbia_settings']['text_provider'] = 'google';
$GLOBALS['test_options']['cbia_settings']['text_model'] = 'gemini-3.8-flash';
$GLOBALS['test_options']['cbia_settings']['post_length_variant'] = 'long';
cbia_oldposts_process_background_run();
$state = $GLOBALS['test_options']['cbia_oldposts_active_run_state'];
h03_check(array_column($GLOBALS['test_batches'], 'provider') === array('deepseek', 'deepseek') && array_column($GLOBALS['test_batches'], 'template') === array('short', 'short'), 'resumed batch keeps provider and template after the global settings change');
h03_check(array_column($GLOBALS['test_batches'], 'model') === array('deepseek-flash', 'deepseek-flash') && h03_hosts() === array('api.deepseek.com'), 'resumed batch keeps its model and provider');
h03_check(($state['status'] ?? '') === 'completed' && (int) ($state['offset'] ?? 0) === 2, 'resumed batch completes');

// ---- A resumed batch whose provider lost its key stops with a clear error, keeps its queue and sends nothing.
h03_reset(array('text_provider' => 'openai', 'text_model' => 'gpt-5.6-luna'));
$run = cbia_oldposts_build_run_args_from_request(array('cbia_action' => 'run_oldposts', 'run_custom_actions' => 1, 'run_do_title' => 1, 'run_text_provider' => 'deepseek', 'run_text_model' => 'deepseek-flash'));
unset($GLOBALS['test_options']['cbia_provider_api_keys']['deepseek']);
$GLOBALS['test_options']['cbia_oldposts_active_run_state'] = array('run_id' => 'r2', 'status' => 'queued', 'queue_ids' => array(41, 42), 'offset' => 1, 'chunk_size' => 1, 'processed' => 1, 'run' => $run, 'ui_state' => array('run_post_ids' => '42'));
cbia_oldposts_process_background_run();
$state = $GLOBALS['test_options']['cbia_oldposts_active_run_state'];
h03_check(($state['status'] ?? '') === 'error' && strpos((string) ($state['message'] ?? ''), 'DeepSeek') !== false, 'resumed batch without credentials stops with a clear error');
h03_check(count($GLOBALS['test_http']) === 0 && empty($GLOBALS['test_batches']), 'no request to any provider');
h03_check((int) $state['offset'] === 1 && $state['queue_ids'] === array(41, 42) && ($state['run']['run_text_provider'] ?? '') === 'deepseek', 'queue, offset and profile kept to recover the batch');

// ---- Entry points validate the profile and keep their permission and nonce checks.
$src = file_get_contents($hooks);
foreach (array('cbia_ajax_oldposts_prepare_run', 'cbia_ajax_oldposts_run_chunk') as $handler) {
    $code = h03_block($hooks, $handler);
    h03_check(strpos($code, "check_ajax_referer('cbia_ajax_nonce')") !== false && strpos($code, "current_user_can('manage_options')") !== false, "{$handler} keeps nonce and capability checks");
    h03_check(strpos($code, 'cbia_oldposts_validate_run_profile(') !== false, "{$handler} validates the run profile before running");
}
foreach (array('cbia_ajax_oldposts_get_run_state', 'cbia_ajax_oldposts_tick_run') as $handler) {
    $code = h03_block($hooks, $handler);
    h03_check(strpos($code, "check_ajax_referer('cbia_ajax_nonce')") !== false && strpos($code, "current_user_can('manage_options')") !== false, "{$handler} keeps nonce and capability checks");
}
$service = file_get_contents($root . '/includes/services/oldposts-service.php');
h03_check(strpos($service, 'cbia_oldposts_run_batch_v3($run);') === false && substr_count($service, '$this->run_with_profile($run, $u)') === 2, 'form fallback without JavaScript also applies the run profile');

echo "oldposts-run-profile: {$cases}/{$cases} OK\n";
