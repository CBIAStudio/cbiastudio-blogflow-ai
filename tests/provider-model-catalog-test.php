<?php
define('ABSPATH', __DIR__ . '/');
function apply_filters($hook, $value) { return $value; }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$value)); }

require dirname(__DIR__) . '/includes/support/provider-model-catalog.php';

$cases = 0;
function catalog_check($condition, $message) {
    global $cases;
    $cases++;
    if (!$condition) throw new RuntimeException("Case {$cases} failed: {$message}");
}

$audit_day = '2026-10-28 12:00:00 UTC';

catalog_check(cbia_provider_model_catalog_version() === 'providers-2026-10-28-v1', 'catalog version');
catalog_check(cbia_provider_catalog_recommended_model('openai', 'text') === 'gpt-5.6-luna', 'OpenAI recommendation');
catalog_check(cbia_provider_catalog_get('openai')['default_text_model'] === 'gpt-5.6-luna', 'OpenAI default');
foreach (array('gpt-5.6-sol', 'gpt-5.6-terra', 'gpt-5.6-luna', 'gpt-6-luna', 'gpt-6.1-terra', 'gpt-6.1-sol', 'gpt-6-astra') as $current_model) {
    catalog_check(in_array($current_model, cbia_provider_catalog_model_ids('openai', 'text', false, false, $audit_day), true), "{$current_model} missing");
}
catalog_check(cbia_provider_catalog_price_period('openai', 'gpt-5.6-sol', '2026-11-01')['input_price_micro_usd_per_mtok'] === 4000000, 'Sol promotional input price');
catalog_check(cbia_provider_catalog_price_period('openai', 'gpt-5.6-sol', '2026-11-22')['output_price_micro_usd_per_mtok'] === 30000000, 'Sol price after the promotion');
catalog_check(cbia_provider_catalog_price_period('openai', 'gpt-5.6-terra')['output_price_micro_usd_per_mtok'] === 12000000, 'Terra output price');
catalog_check(cbia_provider_catalog_price_period('openai', 'gpt-5.6-luna')['cached_input_price_micro_usd_per_mtok'] === 20000, 'Luna cached price');
catalog_check(cbia_provider_catalog_price_period('openai', 'gpt-6-luna')['output_price_micro_usd_per_mtok'] === 500000, 'GPT-6 Luna output price');
catalog_check(cbia_provider_catalog_model('openai', 'gpt-5.6')['display_name'] === 'GPT-5.6 Sol', 'OpenAI alias');
catalog_check(cbia_provider_catalog_price_period('openai', 'gpt-5-mini')['output_price_micro_usd_per_mtok'] === 2000000, 'deprecated GPT-5 Mini keeps its price for history');
catalog_check(in_array('gemini-3.8-flash', cbia_provider_catalog_model_ids('google', 'text', false, false, $audit_day), true), 'Gemini 3.8 missing');
catalog_check(cbia_provider_catalog_recommended_model('google', 'text') === 'gemini-3.8-flash', 'Google text recommendation');
catalog_check(cbia_provider_catalog_get('google')['default_text_model'] === 'gemini-3.5-flash-lite', 'Google text default keeps the 2.5 Flash price level');
catalog_check(cbia_provider_catalog_price_period('google', 'gemini-3.6-flash', '2026-11-01')['cached_input_price_micro_usd_per_mtok'] === 75000, 'Gemini time-limited cache price');
catalog_check(cbia_provider_catalog_price_period('google', 'gemini-3.6-flash', '2027-01-15')['cached_input_price_micro_usd_per_mtok'] === 150000, 'Gemini cache price from 2027');
catalog_check(cbia_provider_catalog_image_price_micro_usd('google', 'gemini-3.1-flash-image', 'standard', '1024x1024') === 67000, 'Nano Banana 2 price');
catalog_check(cbia_provider_catalog_get('google')['default_image_model'] === 'gemini-3.1-flash-image', 'Google image default must not be Imagen');
catalog_check(!in_array('imagen-3.0-generate-002', cbia_provider_catalog_model_ids('google', 'image'), true), 'retired Imagen 3 must not be selectable');
catalog_check(in_array('imagen-3.0-generate-002', cbia_provider_catalog_model_ids('google', 'image', true, true), true), 'retired Imagen 3 stays in the catalog for history');
catalog_check(cbia_provider_catalog_model('google', 'imagen-3.0-generate-002')['status'] === 'retired', 'Imagen 3 status');
catalog_check(cbia_provider_catalog_model('google', 'imagen-4.0-generate-001')['status'] === 'retired', 'Imagen 4 status');
catalog_check(cbia_provider_catalog_get('deepseek')['default_text_model'] === 'deepseek-flash', 'DeepSeek default');
catalog_check(cbia_provider_catalog_model('deepseek', 'deepseek-v4-flash')['display_name'] === 'DeepSeek Flash', 'DeepSeek legacy alias');
catalog_check(cbia_provider_catalog_recommended_model('anthropic', 'text') === 'claude-sonnet-5-5', 'Anthropic recommendation');
catalog_check(cbia_provider_catalog_get('anthropic')['capabilities'] === array('text'), 'Anthropic must be text-only');
catalog_check(cbia_provider_catalog_price_period('anthropic', 'claude-sonnet-5', '2026-08-15')['input_price_micro_usd_per_mtok'] === 2000000, 'Sonnet 5 price before September');
catalog_check(cbia_provider_catalog_price_period('anthropic', 'claude-sonnet-5', '2026-09-01')['input_price_micro_usd_per_mtok'] === 2000000, 'Sonnet 5 increase was cancelled');
catalog_check(cbia_provider_catalog_price_period('anthropic', 'claude-sonnet-5-5')['cached_input_price_micro_usd_per_mtok'] === 100000, 'Sonnet 5.5 cache read price');

// Every default and recommendation is an active model of its own provider and capability.
foreach (cbia_provider_model_catalog() as $provider => $provider_data) {
    foreach (array('text', 'image') as $capability) {
        foreach (array('default', 'recommended') as $role) {
            $model_id = (string)($provider_data[$role . '_' . $capability . '_model'] ?? '');
            if ($model_id === '') continue;
            $definition = cbia_provider_catalog_model($provider, $model_id);
            catalog_check(in_array($capability, (array)($definition['capabilities'] ?? array()), true), "{$provider} {$role} {$capability} model {$model_id} has the capability");
            catalog_check(($definition['status'] ?? '') === 'stable', "{$provider} {$role} {$capability} model {$model_id} is stable");
            catalog_check(cbia_provider_catalog_model_status($provider, $model_id, '2027-12-31') === 'stable', "{$provider} {$role} {$capability} model {$model_id} has no scheduled shutdown");
        }
    }
}

echo "provider-model-catalog: {$cases}/{$cases} OK\n";
