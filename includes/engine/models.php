<?php
/**
 * Model selection helpers.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

if (!function_exists('cbia_model_fallback_chain')) {
    function cbia_model_fallback_chain($preferred) {
        $chain = [
            'gpt-5.6-luna',
            'gpt-6-luna',
            'gpt-5.4-mini',
            'gpt-6.1-terra',
            'gpt-5.6-terra',
            'gpt-5.4',
            'gpt-5.2',
            'gpt-5.5',
        ];

        $preferred = trim((string)$preferred);
        if ($preferred !== '') {
            if (!in_array($preferred, $chain, true)) {
                array_unshift($chain, $preferred);
            } else {
                $chain = array_values(array_unique(array_merge([$preferred], $chain)));
            }
        }

        return $chain;
    }
}

if (!function_exists('cbia_openai_text_attempt_chain')) {
    /**
     * OpenAI text hotfix: at most the selected model plus one safe fallback.
     * The fallback is never retired and never has a higher output price than the selected model.
     */
    function cbia_openai_text_attempt_chain($preferred) {
        $preferred = trim((string)$preferred);
        if ($preferred === '') $preferred = 'gpt-5.6-luna';

        $fallbacks = apply_filters('cbia_openai_text_safe_fallbacks', array(
            'gpt-5.6-luna',
            'gpt-6-luna',
            'gpt-5.4-mini',
        ), $preferred);
        $preferred_price = function_exists('cbia_provider_catalog_output_price') ? cbia_provider_catalog_output_price('openai', $preferred) : null;
        $chain = array($preferred);
        foreach ((array)$fallbacks as $candidate) {
            $candidate = trim((string)$candidate);
            if ($candidate === '' || $candidate === $preferred || !cbia_is_responses_model($candidate)) continue;
            if (function_exists('cbia_provider_catalog_model_status') && cbia_provider_catalog_model_status('openai', $candidate) === 'retired') continue;
            $candidate_price = function_exists('cbia_provider_catalog_output_price') ? cbia_provider_catalog_output_price('openai', $candidate) : null;
            if ($preferred_price !== null && $candidate_price !== null && $candidate_price > $preferred_price) continue;
            $chain[] = $candidate;
            break;
        }
        return array_slice(array_values(array_unique($chain)), 0, 2);
    }
}

if (!function_exists('cbia_openai_text_model_capabilities')) {
    function cbia_openai_text_model_capabilities($model) {
        $model = strtolower(trim((string)$model));
        if (function_exists('cbia_provider_catalog_model')) {
            $definition = cbia_provider_catalog_model('openai', $model);
            if (!empty($definition)) {
                $levels = (array)($definition['reasoning_levels'] ?? array());
                $effort = '';
                foreach (array('minimal', 'none', 'low') as $lowest_effort) {
                    if (in_array($lowest_effort, $levels, true)) {
                        $effort = $lowest_effort;
                        break;
                    }
                }
                return apply_filters('cbia_openai_text_model_capabilities', array(
                    'reasoning_effort_minimal' => $effort === 'minimal',
                    'reasoning_effort' => $effort,
                    'text_verbosity' => !empty($definition['supports_verbosity']),
                    'supports_temperature' => !empty($definition['supports_temperature']),
                ), $model);
            }
        }
        $supports_controls = (bool)preg_match('/^gpt-5(?:-(?:mini|nano))?(?:-|$)/', $model);
        return apply_filters('cbia_openai_text_model_capabilities', array(
            'reasoning_effort_minimal' => $supports_controls,
            'reasoning_effort' => $supports_controls ? 'minimal' : '',
            'text_verbosity' => $supports_controls,
            'supports_temperature' => !$supports_controls,
        ), $model);
    }
}

if (!function_exists('cbia_is_responses_model')) {
    function cbia_is_responses_model($m) {
        $m = strtolower(trim((string)$m));
        if ($m === '') return false;

        if (preg_match('/^gpt-[56](\.[0-9]+)?(\-|$)/', $m)) return true;
        if ($m === 'gpt-5-mini' || $m === 'gpt-5-nano') return true;

        if (strpos($m, 'gpt-4.1') === 0) return true;
        if ($m === 'gpt-4o-mini') return true;

        return false;
    }
}

if (!function_exists('cbia_pick_model')) {
    function cbia_pick_model() {
        $s = cbia_get_settings();
        $preferred = $s['openai_model'] ?? 'gpt-5.6-luna';

        $chain = cbia_model_fallback_chain($preferred);
        foreach ($chain as $m) {
            return $m;
        }
        // Si no hay candidatos, devolvemos preferido igualmente
        return $preferred ?: 'gpt-5.6-luna';
    }
}

if (!function_exists('cbia_runtime_model_guard')) {
    /**
     * Last check before a model ID is placed in a provider request: retired models are swapped for their
     * same-provider replacement and the swap is logged. The saved setting is not modified.
     */
    function cbia_runtime_model_guard(string $provider, string $capability, string $model): string {
        if (!function_exists('cbia_provider_catalog_runtime_model')) return $model;
        $resolved = cbia_provider_catalog_runtime_model($provider, $capability, $model);
        if (($resolved['status'] ?? '') !== 'retired') return (string)$resolved['model'];
        if (function_exists('cbia_log')) {
            cbia_log(sprintf(
                'Model guard: provider=%1$s capability=%2$s model=%3$s status=retired shutdown=%4$s replacement=%5$s request_sent_with_retired_model=no',
                $provider,
                $capability,
                (string)$resolved['requested'],
                $resolved['shutdown_date'] !== '' ? (string)$resolved['shutdown_date'] : 'n/a',
                $resolved['model'] !== '' ? (string)$resolved['model'] : 'none'
            ), 'WARN');
        }
        return (string)$resolved['model'];
    }
}
