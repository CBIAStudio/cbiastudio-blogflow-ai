<?php
/**
 * Core extension points used by the Pro editorial module. Without listeners every flow must behave exactly as before:
 * same prompt, same Auto by title result, same system prompt and the historical DeepSeek fallback.
 * No WordPress and no network.
 */
define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__);

$GLOBALS['ep_filters'] = array();
function add_filter($hook, $callback, $priority = 10, $args = 1) { $GLOBALS['ep_filters'][$hook][] = $callback; return true; }
function remove_all_filters($hook) { unset($GLOBALS['ep_filters'][$hook]); }
function apply_filters($hook, $value, ...$args) {
    foreach ($GLOBALS['ep_filters'][$hook] ?? array() as $callback) $value = $callback($value, ...$args);
    return $value;
}
function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$value)); }
function sanitize_text_field($value) { return trim(strip_tags((string)$value)); }
function get_option($name, $default = false) { return $name === 'cbia_settings' ? array('blog_prompt_profile' => 'auto_by_title') : $default; }
function cbia_cap_enabled($cap) { return true; }
function __($text, $domain = null) { return (string)$text; }
function wp_generate_uuid4() { return '00000000-0000-4000-8000-000000000000'; }
function cbia_try_unlimited_runtime() {}
function cbia_log($message, $level = 'INFO') { $GLOBALS['ep_log'][] = $level . ' ' . $message; }
function cbia_get_settings() { return array('responses_max_output_tokens' => 2000); }
function cbia_openai_consent_ok() { return true; }
function cbia_pick_model() { return 'gpt-5.6-luna'; }
function cbia_get_text_provider() { return (string)$GLOBALS['ep_text_provider']; }
function cbia_get_text_model_for_provider($provider, $fallback = '') { return $provider . '-model'; }
function cbia_openai_text_attempt_chain($model) { return array($model); }
function cbia_usage_empty() { return array('input_tokens' => 0, 'output_tokens' => 0, 'total_tokens' => 0); }
function cbia_get_provider_api_key($provider) { return (string)($GLOBALS['ep_keys'][$provider] ?? ''); }
function cbia_google_generate_content_call($prompt, $system = '', $tries = 2, $max = 0, $context = array()) {
    $GLOBALS['ep_calls'][] = array('google', $system);
    return array(false, '', cbia_usage_empty(), 'gemini-x', 'HTTP 500', array());
}
function cbia_deepseek_chat_call($prompt, $system = '', $tries = 2, $max = 0, $context = array()) {
    $GLOBALS['ep_calls'][] = array('deepseek', $system);
    return array(false, '', cbia_usage_empty(), 'deepseek-flash', 'HTTP 503', array());
}
function cbia_anthropic_messages_call($prompt, $system = '', $tries = 2, $max = 0, $context = array()) {
    $GLOBALS['ep_calls'][] = array('anthropic', $system);
    return array(true, '{"ok":true}', cbia_usage_empty(), 'claude-x', '', array());
}

require $root . '/includes/engine/prompt.php';
require $root . '/includes/engine/openai.php';

$count = 0;
function ep_case($condition, $name) {
    global $count;
    $count++;
    if (!$condition) {
        fwrite(STDERR, "Case {$count} failed: {$name}" . PHP_EOL);
        exit(1);
    }
}

// 1. Auto by title: identical results without listeners (inherited expectations).
$baseline = array(
    'How to choose a wedding photographer' => 'how_to',
    'What is RAW format and when should you use it' => 'seo_balanced',
    'Why intimate weddings are changing photography' => 'discover_editorial',
    'Cómo elegir fotógrafo para una boda' => 'how_to',
    'Qué hace que una fotografía despierte emociones' => 'seo_balanced',
    'Why common mistakes cost more than expected' => 'how_to',
    'Cómo influye la iluminación en la calidad' => 'how_to',
    'Canon vs Nikon for weddings' => 'seo_balanced',
    '' => 'discover_editorial',
);
foreach ($baseline as $title => $expected) {
    ep_case(cbia_detect_prompt_profile_from_title($title) === $expected, 'baseline detection for "' . $title . '"');
}

// 2. The pre-detection filter can replace the result only with a supported profile.
add_filter('cbia_pre_detect_prompt_profile', function ($pre, $title) { return $title === 'Why intimate weddings are changing photography' ? 'how_to' : $pre; });
ep_case(cbia_detect_prompt_profile_from_title('Why intimate weddings are changing photography') === 'how_to', 'listener can return a supported profile');
ep_case(cbia_detect_prompt_profile_from_title('How to choose a wedding photographer') === 'how_to', 'listener returning null keeps the baseline');
remove_all_filters('cbia_pre_detect_prompt_profile');
add_filter('cbia_pre_detect_prompt_profile', function () { return 'invented_profile'; });
ep_case(cbia_detect_prompt_profile_from_title('Why intimate weddings are changing photography') === 'discover_editorial', 'unsupported profile from a listener is ignored');
remove_all_filters('cbia_pre_detect_prompt_profile');

// 3. System prompt: default kept; explicit system_prompt replaces it for every routed provider.
$GLOBALS['ep_text_provider'] = 'anthropic';
$GLOBALS['ep_calls'] = array();
cbia_openai_responses_call('Prompt', 'Title', 1, 0, array());
ep_case(strpos((string)$GLOBALS['ep_calls'][0][1], 'Eres un redactor editorial') === 0, 'default system prompt unchanged');
$GLOBALS['ep_calls'] = array();
cbia_openai_responses_call('Prompt', 'Title', 1, 0, array('system_prompt' => 'Return only JSON.'));
ep_case($GLOBALS['ep_calls'][0][1] === 'Return only JSON.', 'system_prompt replaces the default');
$GLOBALS['ep_calls'] = array();
cbia_openai_responses_call('Prompt', 'Title', 1, 0, array('system_prompt' => '   '));
ep_case(strpos((string)$GLOBALS['ep_calls'][0][1], 'Eres un redactor editorial') === 0, 'blank system_prompt is ignored');
$GLOBALS['ep_calls'] = array();
cbia_openai_responses_call('Prompt', 'Title', 1, 0, array('phase' => 'configuration_test'));
ep_case($GLOBALS['ep_calls'][0][1] === '', 'configuration test keeps an empty system prompt');

// 4. DeepSeek cross-provider fallback: historical default kept, explicit opt-out honoured.
$GLOBALS['ep_text_provider'] = 'deepseek';
$GLOBALS['ep_keys'] = array('google' => 'g-key');
$GLOBALS['ep_calls'] = array();
cbia_openai_responses_call('Prompt', 'Title', 1, 0, array());
ep_case(array_column($GLOBALS['ep_calls'], 0) === array('deepseek', 'google'), 'default still falls back from DeepSeek to Google');
$GLOBALS['ep_calls'] = array();
cbia_openai_responses_call('Prompt', 'Title', 1, 0, array('allow_fallback' => false));
ep_case(array_column($GLOBALS['ep_calls'], 0) === array('deepseek'), 'allow_fallback=false keeps DeepSeek only');
add_filter('cbia_text_provider_fallback_enabled', function ($enabled, $provider) { return $provider === 'deepseek' ? false : $enabled; });
$GLOBALS['ep_calls'] = array();
$result = cbia_openai_responses_call('Prompt', 'Title', 1, 0, array());
ep_case(array_column($GLOBALS['ep_calls'], 0) === array('deepseek') && $result[0] === false && $result[4] === 'HTTP 503', 'filter opt-out returns the DeepSeek result without switching provider');
remove_all_filters('cbia_text_provider_fallback_enabled');
unset($GLOBALS['cbia_force_text_provider']);

// 5. Blog and Preview prompts pass through the same filter; without listeners the value is returned unchanged.
$posts = file_get_contents($root . '/includes/engine/posts.php');
$preview = file_get_contents($root . '/includes/services/article-preview-service.php');
$blog_build = strpos($posts, '$prompt = cbia_build_prompt_for_title($title);');
$blog_filter = strpos($posts, "\$prompt = (string)apply_filters('cbia_blog_text_prompt', \$prompt, \$title, array('flow' => 'blog'));");
$blog_record = strpos($posts, '$text_prompt = $prompt;');
ep_case($blog_build !== false && $blog_filter > $blog_build && $blog_record > $blog_filter, 'Blog filter runs after the prompt is built and before it is recorded for Usage');
ep_case(substr_count($posts, "apply_filters('cbia_blog_text_prompt'") === 1, 'Blog filter applied exactly once');
ep_case(strpos($preview, "return (string)apply_filters('cbia_blog_text_prompt', (string)\$template, (string)\$title, array('flow' => 'preview'));") !== false, 'Preview prompt passes through the same filter');
ep_case(apply_filters('cbia_blog_text_prompt', 'Original prompt', 'Title', array('flow' => 'blog')) === 'Original prompt', 'no listener means the same prompt');
$oldposts = file_get_contents($root . '/includes/engine/oldposts.php');
ep_case(strpos($oldposts, 'cbia_blog_text_prompt') === false, 'Update old posts does not use the editorial prompt filter');

echo "editorial-extension-points-test: {$count}/{$count} OK" . PHP_EOL;
