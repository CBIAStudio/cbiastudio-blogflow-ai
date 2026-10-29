<?php
/**
 * Model lifecycle: retired models are never selectable nor sent to an API, deprecated and retired models keep
 * their prices for Usage history, and runtime replacements stay inside the same provider. No network calls.
 */
define('ABSPATH', __DIR__ . '/');
$GLOBALS['opts'] = array();
$GLOBALS['meta'] = array();
$GLOBALS['logs'] = array();
$GLOBALS['http'] = array();
$GLOBALS['http_queue'] = array();
$GLOBALS['saved_text'] = array();
$GLOBALS['saved_image'] = array();
$GLOBALS['image_provider'] = 'openai';
$GLOBALS['settings'] = array('image_quality' => 'low', 'image_failover' => 'continue', 'openai_temperature' => 0.7, 'responses_max_output_tokens' => 6000);

class WP_Error { public function get_error_message() { return 'error'; } }
function add_action() {}
function do_action() {}
function apply_filters($tag, $value) { return $value; }
function __($text, $domain = '') { return $text; }
function _x($text, $context = '', $domain = '') { return $text; }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$value)); }
function sanitize_text_field($value) { return trim(strip_tags((string)$value)); }
function current_time($type) { return $type === 'mysql' ? '2026-10-28 12:00:00' : time(); }
function wp_generate_uuid4() { return '00000000-0000-4000-8000-000000000001'; }
function wp_json_encode($value) { return json_encode($value); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function get_option($key, $default = false) { return $GLOBALS['opts'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['opts'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['opts'][$key]); return true; }
function get_post_meta($post_id, $key, $single = false) { return $GLOBALS['meta'][$post_id][$key] ?? ($single ? '' : array()); }
function update_post_meta($post_id, $key, $value) { $GLOBALS['meta'][$post_id][$key] = $value; return true; }
function delete_post_meta($post_id, $key) { unset($GLOBALS['meta'][$post_id][$key]); return true; }
function wp_remote_retrieve_response_code($response) { return (int)($response['response']['code'] ?? 0); }
function wp_remote_retrieve_body($response) { return (string)($response['body'] ?? ''); }
function wp_remote_retrieve_header($response, $name) { return (string)($response['headers'][strtolower($name)] ?? ''); }
function cbia_get_settings() { return $GLOBALS['settings']; }
function cbia_log($message, $level = 'INFO') { $GLOBALS['logs'][] = array($level, (string)$message); }
function cbia_mask_sensitive_log_text($text) { return (string)$text; }
function cbia_try_unlimited_runtime() {}
function cbia_is_stop_requested() { return false; }
function cbia_get_provider_api_key($provider) { return 'test-key-' . $provider; }
function cbia_get_text_model_for_provider($provider, $fallback = '') { return (string)($GLOBALS['saved_text'][$provider] ?? $fallback); }
function cbia_get_image_model_for_provider($provider, $fallback = '') { return (string)($GLOBALS['saved_image'][$provider] ?? $fallback); }
function cbia_get_image_provider() { return (string)$GLOBALS['image_provider']; }
function cbia_get_image_request_delay() { return 0; }
function cbia_build_image_prompt($desc, $section, $title) { return 'Image: ' . $desc; }
function cbia_image_size_for_section($section, $idx = 0) { return '1536x1024'; }
function cbia_build_img_alt($title, $section, $summary) { return 'alt'; }
function cbia_upload_image_to_media($bytes, $title, $section, $alt) { return array(321, ''); }
function cbia_provider_safe_remote_post($provider, $url, $args, $api_key) {
    $GLOBALS['http'][] = array('provider' => $provider, 'url' => $url, 'body' => json_decode((string)($args['body'] ?? ''), true));
    return array_shift($GLOBALS['http_queue']);
}
function cbia_provider_safe_remote_get($provider, $url, $args, $api_key) {
    $GLOBALS['http'][] = array('provider' => $provider, 'url' => $url, 'body' => null);
    return array_shift($GLOBALS['http_queue']);
}
function mock_json($code, $data) { return array('response' => array('code' => $code), 'body' => json_encode($data), 'headers' => array()); }

$root = dirname(__DIR__);
require $root . '/includes/support/provider-model-catalog.php';
require $root . '/includes/support/provider-http-security.php';
require $root . '/includes/integrations/providers.php';
require $root . '/includes/support/config-catalog.php';
require $root . '/includes/support/image-pricing.php';
require $root . '/includes/support/deepseek-v4.php';
require $root . '/includes/engine/base.php';
require $root . '/includes/engine/models.php';
require $root . '/includes/engine/usage.php';
require $root . '/includes/engine/images.php';
require $root . '/includes/domain/costs.php';
require $root . '/includes/engine/anthropic.php';
require $root . '/includes/engine/openai.php';

$count = 0;
function lifecycle_case($condition, $name) {
    global $count;
    $count++;
    if (!$condition) throw new RuntimeException("Case {$count} failed: {$name}");
}
function guard_logged($model) {
    foreach ($GLOBALS['logs'] as $log) {
        if ($log[0] === 'WARN' && strpos($log[1], 'Model guard:') === 0 && strpos($log[1], 'model=' . $model . ' ') !== false) return true;
    }
    return false;
}

// 1. A retired model is not offered as a new selection.
lifecycle_case(!in_array('gpt-image-1', cbia_providers_get_image_model_list('openai'), true), 'retired GPT Image 1 hidden from the selector');
lifecycle_case(!in_array('gpt-4.1-nano', cbia_get_allowed_models_for_ui(), true), 'retired GPT-4.1 Nano hidden from the selector');
lifecycle_case(!in_array('gpt-5-chat-latest', cbia_providers_get_text_model_list('openai'), true), 'retired GPT-5 Chat Latest hidden from the selector');
lifecycle_case(array_values(array_filter(cbia_providers_get_image_model_list('google'), static fn($id) => strpos($id, 'imagen-') === 0)) === array(), 'retired Imagen models hidden from the selector');
lifecycle_case(cbia_config_safe_model('gpt-4.1-nano') === 'gpt-5.6-luna', 'saving a retired OpenAI text model falls back to the recommended model');
lifecycle_case(CBIA_Image_Pricing_Service::validate_model('gpt-image-1') === 'gpt-image-2', 'saving a retired OpenAI image model falls back to GPT Image 2');
lifecycle_case(in_array('gpt-5-mini', cbia_provider_catalog_model_ids('openai', 'text', false, false, '2026-12-10 23:00:00 UTC'), true), 'deprecated GPT-5 Mini stays selectable before its shutdown');
lifecycle_case(!in_array('gpt-5-mini', cbia_provider_catalog_model_ids('openai', 'text', false, false, '2026-12-11 00:00:00 UTC'), true), 'GPT-5 Mini leaves the selector on its shutdown date');
lifecycle_case(!in_array('gpt-image-1-mini', cbia_provider_catalog_model_ids('openai', 'image', false, false, '2026-12-01 00:00:00 UTC'), true), 'GPT Image 1 Mini leaves the selector on its shutdown date');

// 2. A retired model is never sent to its API (end to end with mocked HTTP).
$GLOBALS['saved_text']['openai'] = 'gpt-4.1-nano';
$GLOBALS['http'] = array();
$GLOBALS['http_queue'] = array(mock_json(200, array('status' => 'completed', 'output' => array(array('type' => 'message', 'content' => array(array('type' => 'output_text', 'text' => '<p>Article</p>')))), 'usage' => array('input_tokens' => 10, 'output_tokens' => 5, 'total_tokens' => 15))));
$text_result = cbia_openai_responses_call('Prompt', 'Lifecycle', 1, 0, array('provider' => 'openai', 'defer_usage_recording' => true));
lifecycle_case(count($GLOBALS['http']) === 1 && $GLOBALS['http'][0]['url'] === 'https://api.openai.com/v1/responses', 'OpenAI text uses one Responses request');
lifecycle_case(($GLOBALS['http'][0]['body']['model'] ?? '') === 'gpt-5.6-luna', 'retired OpenAI text model replaced before sending');
lifecycle_case($text_result[0] === true && $text_result[3] === 'gpt-5.6-luna', 'OpenAI text result reports the effective model');
lifecycle_case(guard_logged('gpt-4.1-nano'), 'OpenAI text replacement logged with the saved model');

$GLOBALS['image_provider'] = 'google';
$GLOBALS['saved_image']['google'] = 'imagen-3.0-generate-002';
$GLOBALS['http'] = array();
$GLOBALS['http_queue'] = array(mock_json(200, array('candidates' => array(array('content' => array('parts' => array(array('inlineData' => array('mimeType' => 'image/png', 'data' => base64_encode('png-bytes'))))))))));
$google_image = cbia_google_generate_image_with_prompt('Prompt', 'featured', 'Title');
lifecycle_case($google_image[0] === true && $google_image[2] === 'gemini-3.1-flash-image', 'retired Imagen setting generates with Nano Banana 2');
lifecycle_case(count($GLOBALS['http']) === 1, 'no request is spent on the retired Imagen model');
lifecycle_case(substr($GLOBALS['http'][0]['url'], -strlen('/models/gemini-3.1-flash-image:generateContent')) === '/models/gemini-3.1-flash-image:generateContent', 'Gemini image uses the generateContent endpoint');
lifecycle_case(strpos($GLOBALS['http'][0]['url'], ':predict') === false && strpos($GLOBALS['http'][0]['url'], 'imagen-') === false, 'Imagen :predict endpoint is never called');
lifecycle_case(($GLOBALS['http'][0]['body']['generationConfig']['responseModalities'] ?? array()) === array('TEXT', 'IMAGE'), 'Gemini image payload requests image output');
lifecycle_case(guard_logged('imagen-3.0-generate-002'), 'Imagen replacement logged');

$GLOBALS['image_provider'] = 'openai';
$GLOBALS['saved_image']['openai'] = 'gpt-image-1';
$GLOBALS['http'] = array();
$GLOBALS['http_queue'] = array(mock_json(200, array('data' => array(array('b64_json' => base64_encode('png-bytes'))))));
$openai_image = cbia_generate_image_openai('Desc', 'featured', 'Title');
lifecycle_case($openai_image[0] === true && $openai_image[2] === 'gpt-image-2', 'retired GPT Image 1 setting generates with GPT Image 2');
lifecycle_case(count($GLOBALS['http']) === 1 && $GLOBALS['http'][0]['url'] === 'https://api.openai.com/v1/images/generations', 'OpenAI image uses the Images endpoint once');
lifecycle_case(($GLOBALS['http'][0]['body']['model'] ?? '') === 'gpt-image-2', 'retired GPT Image 1 never reaches the payload');
lifecycle_case(CBIA_Image_Pricing_Service::prepare_api_payload('gpt-image-1', 'p', '1536x1024', 'low')['payload']['model'] === 'gpt-image-2', 'image payload builder never emits a retired model');

// 3. Deprecated and retired models keep their prices for Usage history.
$retired_text_cost = cbia_costes_calculate_row(array('type' => 'text', 'model' => 'gpt-4.1-nano', 'in' => 1000, 'out' => 1000, 'cached_tokens_reported' => 1));
lifecycle_case($retired_text_cost['cost_micro_usd'] === 500 && $retired_text_cost['cost_status'] === 'exact', 'retired GPT-4.1 Nano history cost');
$deprecated_text_cost = cbia_costes_calculate_row(array('type' => 'text', 'model' => 'gpt-5-mini', 'in' => 1000, 'out' => 1000, 'cached_tokens_reported' => 1));
lifecycle_case($deprecated_text_cost['cost_micro_usd'] === 2250, 'deprecated GPT-5 Mini history cost');
lifecycle_case(CBIA_Image_Pricing_Service::get_price_micro_usd('gpt-image-1', 'high', '1536x1024') === 250000, 'retired GPT Image 1 keeps its own price, not GPT Image 2');
lifecycle_case(abs(cbia_costes_image_flat_price_usd('gpt-image-1', array(), 'high', '1536x1024') - 0.25) < 1e-9, 'flat image price of a retired model uses its catalog rule');
lifecycle_case(abs(cbia_costes_image_flat_price_usd('gpt-image-1', array()) - 0.016) < 1e-9, 'flat image price of a retired model without explicit quality uses its own catalog price');
lifecycle_case(isset(cbia_costes_price_table_usd_per_million()['gpt-5-chat-latest']), 'retired GPT-5 Chat Latest stays in the text price table');
lifecycle_case(cbia_costes_calculate_row(array('type' => 'text', 'provider' => 'anthropic', 'model' => 'claude-haiku-5-5', 'in' => 150000, 'out' => 10))['cost_reason'] === 'prompt_price_tier_not_modeled', 'Haiku 5.5 long-prompt tier is not priced as the short tier');
lifecycle_case(cbia_costes_calculate_row(array('type' => 'text', 'provider' => 'anthropic', 'model' => 'claude-haiku-5-5', 'in' => 1000, 'out' => 1000))['cost_micro_usd'] === 600, 'Haiku 5.5 short-prompt cost');

// 4. Defaults point to current, verified models.
foreach (cbia_providers_defaults()['providers'] as $provider => $defaults) {
    foreach (array('model' => 'text', 'image_model' => 'image') as $key => $capability) {
        $model_id = (string)($defaults[$key] ?? '');
        if ($model_id === '') continue;
        lifecycle_case(cbia_provider_catalog_model_status($provider, $model_id, '2027-12-31') === 'stable', "{$provider} default {$capability} model {$model_id} is current");
    }
}

// 5. Old settings never cause a fatal error.
lifecycle_case(cbia_providers_get_model_display('google', 'imagen-3.0-generate-002')['status'] === 'retired', 'retired model display data');
lifecycle_case(cbia_providers_get_model_display('openai', 'gpt-3.5-turbo')['label'] === 'gpt-3.5-turbo', 'unknown saved model is displayed as is');
lifecycle_case(cbia_provider_catalog_runtime_model('openai', 'text', 'gpt-3.5-turbo')['status'] === 'unknown', 'unknown model is not marked as retired');
lifecycle_case(cbia_provider_catalog_runtime_model('openai', 'text', '')['model'] === '', 'empty model resolves to empty');
lifecycle_case(cbia_runtime_model_guard('google', 'image', 'imagen-2') === 'gemini-3.1-flash-image', 'legacy Imagen alias resolves to the current image model');
$GLOBALS['http'] = array();
$GLOBALS['http_queue'] = array(mock_json(200, array('object' => 'list', 'data' => array(array('id' => 'deepseek-flash'), array('id' => 'deepseek-v4-pro')))));
$deepseek_connection = cbia_deepseek_test_models_connection('deepseek-v4-flash');
lifecycle_case(!empty($deepseek_connection['ok']) && !empty($deepseek_connection['model_available']), 'saved deepseek-v4-flash is available when /models lists deepseek-flash');
lifecycle_case(cbia_deepseek_normalize_runtime_config('deepseek-v4-flash')['model_effective'] === 'deepseek-flash', 'legacy DeepSeek name is sent as deepseek-flash');

// 6. An unknown provider fails safely.
lifecycle_case(cbia_provider_catalog_model_ids('nonexistent', 'text') === array(), 'unknown provider has no models');
lifecycle_case(cbia_runtime_model_guard('nonexistent', 'text', 'model-x') === 'model-x', 'unknown provider model passes through unchanged');
lifecycle_case(cbia_providers_supports_image('nonexistent') === false, 'unknown provider cannot generate images');

// 7. Models that reject temperature never receive it.
$GLOBALS['saved_text']['openai'] = 'gpt-5.6-luna';
$GLOBALS['http'] = array();
$GLOBALS['http_queue'] = array(mock_json(200, array('status' => 'completed', 'output' => array(array('type' => 'message', 'content' => array(array('type' => 'output_text', 'text' => 'ok')))), 'usage' => array('input_tokens' => 1, 'output_tokens' => 1))));
cbia_openai_responses_call('Prompt', 'Temperature', 1, 0, array('provider' => 'openai', 'defer_usage_recording' => true));
lifecycle_case(!array_key_exists('temperature', $GLOBALS['http'][0]['body']), 'GPT-5.6 Luna receives no temperature');
lifecycle_case(($GLOBALS['http'][0]['body']['reasoning']['effort'] ?? '') === 'none', 'GPT-5.6 Luna uses the lowest reasoning effort');
lifecycle_case(cbia_openai_model_supports_temperature('gpt-4.1') === true && cbia_openai_model_supports_temperature('gpt-6-luna') === false, 'temperature support comes from the catalog');
lifecycle_case(cbia_openai_text_model_capabilities('gpt-6.1-sol')['reasoning_effort'] === 'low', 'models without none/minimal use low effort');
lifecycle_case(cbia_is_responses_model('gpt-6-astra') && cbia_is_responses_model('gpt-6.1-terra'), 'GPT-6 models use the Responses API');
$GLOBALS['http'] = array();
$GLOBALS['http_queue'] = array(mock_json(200, array('content' => array(array('type' => 'text', 'text' => 'ok')), 'model' => 'claude-sonnet-5-5', 'stop_reason' => 'end_turn', 'usage' => array('input_tokens' => 1, 'output_tokens' => 1))));
cbia_anthropic_messages_call('Prompt', 'System', 1, 64, array('model' => 'claude-sonnet-5-5'));
$anthropic_body = $GLOBALS['http'][0]['body'];
lifecycle_case(!isset($anthropic_body['temperature']) && !isset($anthropic_body['top_p']) && !isset($anthropic_body['top_k']), 'Anthropic payload has no sampling parameters');
lifecycle_case($anthropic_body['model'] === 'claude-sonnet-5-5', 'active Anthropic model sent unchanged');

// 8. Fallbacks never change provider and never move to a more expensive model.
foreach (cbia_provider_model_catalog() as $provider => $provider_data) {
    foreach ((array)$provider_data['models'] as $model_id => $definition) {
        $capability = in_array('image', (array)$definition['capabilities'], true) ? 'image' : 'text';
        $resolved = cbia_provider_catalog_runtime_model($provider, $capability, $model_id, '2030-01-01');
        if ($resolved['status'] !== 'retired') continue;
        $replacement = cbia_provider_catalog_model($provider, $resolved['model']);
        lifecycle_case($resolved['model'] !== '' && !empty($replacement), "{$provider}/{$model_id} has a same-provider replacement");
        lifecycle_case(in_array($capability, (array)$replacement['capabilities'], true), "{$provider}/{$model_id} replacement keeps the capability");
        lifecycle_case(cbia_provider_catalog_model_status($provider, $resolved['model'], '2030-01-01') !== 'retired', "{$provider}/{$model_id} replacement is not retired");
    }
}
lifecycle_case(cbia_openai_text_attempt_chain('gpt-5.6-luna') === array('gpt-5.6-luna', 'gpt-6-luna'), 'default model falls back to a cheaper current model');
lifecycle_case(cbia_openai_text_attempt_chain('gpt-6-luna') === array('gpt-6-luna'), 'no fallback when every candidate is more expensive');
lifecycle_case(cbia_openai_text_attempt_chain('gpt-5-nano') === array('gpt-5-nano'), 'GPT-5 Nano no longer falls back to a pricier model');
lifecycle_case(cbia_openai_text_attempt_chain('gpt-5.5') === array('gpt-5.5', 'gpt-5.6-luna'), 'expensive model falls back to the default');
lifecycle_case(!array_diff(cbia_model_fallback_chain(''), cbia_provider_catalog_model_ids('openai', 'text', false, false, '2027-12-31')), 'static fallback chain only lists models without a scheduled shutdown');

// 10. Model-not-found errors are understandable and the hint is not repeated.
$not_found = cbia_sanitize_provider_error('openai', 'The model `gpt-x` does not exist or you do not have access to it.', 404);
lifecycle_case(strpos($not_found, 'The selected model is not available for this OpenAI API key (HTTP 404).') === 0, '404 message explains the next step');
lifecycle_case(cbia_sanitize_provider_error('openai', 'HTTP 404 | ' . $not_found, 404) === 'HTTP 404 | ' . $not_found, 'hint is not added twice');
lifecycle_case(strpos(cbia_provider_model_unavailable_hint('deepseek', 'Model Not Exist', 400), 'DeepSeek API key (HTTP 400)') !== false, '400 unknown model is explained');
lifecycle_case(cbia_provider_model_unavailable_hint('openai', "Unsupported parameter: 'temperature' is not supported with this model.", 400) === "Unsupported parameter: 'temperature' is not supported with this model.", 'parameter errors are not mistaken for missing models');
lifecycle_case(cbia_sanitize_provider_error('anthropic', 'model: claude-x', 401) === 'The Anthropic API key was rejected. Save it again in Settings.', 'authentication errors keep their message');
$GLOBALS['http'] = array();
$GLOBALS['http_queue'] = array(mock_json(404, array('type' => 'error', 'error' => array('type' => 'not_found_error', 'message' => 'model: claude-x'))));
$anthropic_404 = cbia_anthropic_messages_call('Prompt', '', 2, 64, array('model' => 'claude-x'));
lifecycle_case($anthropic_404[0] === false && count($GLOBALS['http']) === 1 && strpos($anthropic_404[4], 'Anthropic API key (HTTP 404)') !== false, 'Anthropic 404 is explained and not retried');

// 11. The Costs estimator labels retired and deprecated models but keeps them and their prices for historical estimates.
$estimate_day = '2026-10-29 12:00:00 UTC';
lifecycle_case(cbia_costes_model_lifecycle_suffix('gpt-image-2', $estimate_day) === '', 'current image model has no estimator label');
lifecycle_case(cbia_costes_model_lifecycle_suffix('gpt-image-1', $estimate_day) === ' — retired', 'retired GPT Image 1 is labelled in the estimator');
lifecycle_case(cbia_costes_model_lifecycle_suffix('imagen-3.0-generate-002', $estimate_day) === ' — retired' && cbia_costes_model_lifecycle_suffix('imagen-4.0-generate-001', $estimate_day) === ' — retired', 'retired Imagen models are labelled in the estimator');
lifecycle_case(cbia_costes_model_lifecycle_suffix('gpt-image-1-mini', $estimate_day) === ' — retires 2026-12-01', 'deprecated GPT Image 1 Mini shows its shutdown date');
lifecycle_case(cbia_costes_model_lifecycle_suffix('gpt-image-1-mini', '2026-12-01 00:00:00 UTC') === ' — retired', 'GPT Image 1 Mini label turns retired on its shutdown date');
lifecycle_case(cbia_costes_model_lifecycle_suffix('gpt-5-mini', $estimate_day) === ' — retires 2026-12-11' && cbia_costes_model_lifecycle_suffix('gpt-4.1-nano', $estimate_day) === ' — retired', 'SEO estimator text models are labelled');
lifecycle_case(cbia_costes_model_lifecycle_suffix('gpt-5.6-luna', $estimate_day) === '' && cbia_costes_model_lifecycle_suffix('deepseek-v4-flash', $estimate_day) === '', 'current models and their aliases stay unlabelled');
lifecycle_case(cbia_costes_model_lifecycle_suffix('custom-model-x', $estimate_day) === '', 'unknown models are never labelled retired');
$estimator_table = cbia_costes_price_table_usd_per_million($estimate_day);
lifecycle_case(isset($estimator_table['gpt-4.1-nano'], $estimator_table['gpt-5-codex'], $estimator_table['gpt-5-mini']), 'estimator price table keeps retired and deprecated text models');
lifecycle_case(isset(cbia_costes_image_token_prices_usd_per_million()['gpt-image-1']), 'estimator keeps GPT Image 1 token prices');

echo "model-catalog-lifecycle: {$count}/{$count} OK\n";
