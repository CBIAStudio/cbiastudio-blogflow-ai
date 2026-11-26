<?php
/**
 * SEO helpers.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

if (!function_exists('cbia_strip_document_wrappers')) {
	function cbia_strip_document_wrappers($html) {
		$html = (string)$html;
		if (preg_match('/<body[^>]*>(.*?)<\/body>/is', $html, $m)) $html = $m[1];
		$html = preg_replace('/<!DOCTYPE.*?>/is', '', $html);
		$html = preg_replace('/<\/?(html|head|body|meta|title|script|style)[^>]*>/is', '', $html);
		return trim($html);
	}
}

if (!function_exists('cbia_strip_h1_to_h2')) {
	function cbia_strip_h1_to_h2($html) {
		$html = preg_replace('/<h1\b([^>]*)>/i', '<h2$1>', (string)$html);
		$html = preg_replace('/<\/h1>/i', '</h2>', (string)$html);
		return $html;
	}
}

if (!function_exists('cbia_first_paragraph_text')) {
	function cbia_first_paragraph_text($html) {
		$html = (string)$html;
		if (preg_match('/<p[^>]*>(.*?)<\/p>/is', $html, $m)) return wp_strip_all_tags($m[1]);
		return wp_strip_all_tags($html);
	}
}

if (!function_exists('cbia_generate_focus_keyphrase')) {
    function cbia_generate_focus_keyphrase($title, $content) {
        $title = trim(wp_strip_all_tags((string)$title));
        $title = preg_replace('/^(?:cómo|qué es|qué son|guía (?:práctica |completa )?(?:de|sobre)|todo sobre|how to|what (?:is|are)|a guide to)\s+/iu', '', $title);
        preg_match_all('/[\p{L}\p{N}]+/u', $title, $tokens);
        $words = $tokens[0];
        $ignored = array('de','del','la','las','el','los','y','en','para','por','con','a','un','una','of','the','and','to','for','with','in','a','an');
        $body = mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_substr(wp_strip_all_tags((string)$content), 0, 10000))));
        $best = '';
        $best_score = -1;
        foreach ($words as $start => $word) {
            if (in_array(mb_strtolower($word), $ignored, true)) continue;
            for ($length = 1; $length <= 5 && $start + $length <= count($words); ++$length) {
                $tail = $words[$start + $length - 1];
                if (in_array(mb_strtolower($tail), $ignored, true)) continue;
                $phrase = implode(' ', array_slice($words, $start, $length));
                $matches = preg_match_all('/(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($phrase), '/') . '(?![\p{L}\p{N}])/u', $body);
                $score = min(3, $matches) * 3 + ($length === 1 ? 0 : 2 + min(3, $length)) - $start / 10;
                if ($score > $best_score) {
                    $best = $phrase;
                    $best_score = $score;
                }
            }
        }
        return $best;
    }
}

if (!function_exists('cbia_generate_meta_description')) {
    function cbia_generate_meta_description($title, $content) {
        $keyphrase = cbia_generate_focus_keyphrase($title, $content);
        $description = '';
        $best_score = 0;
        preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', mb_substr((string)$content, 0, 20000), $paragraphs);
        $segments = $paragraphs[1] ?: array($content);
        foreach ($segments as $paragraph) {
            preg_match_all('/(?:^|\s)\K[^.!?…]+[.!?](?=\s|$)/u', html_entity_decode(wp_strip_all_tags($paragraph), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $sentences);
            foreach ($sentences[0] as $sentence) {
                $sentence = trim(preg_replace('/\s+/u', ' ', $sentence));
                $length = mb_strlen($sentence);
                if ($length < 35 || $length > 155 || preg_match('/\[(?:IMAGE|IMAGEN)[^\]]*\]/i', $sentence)) continue;
                $score = $length + ($keyphrase !== '' && mb_stripos($sentence, $keyphrase) !== false ? 70 : 0);
                if ($score > $best_score) {
                    $best_score = $score;
                    $description = $sentence;
                }
            }
        }
        return $description;
    }
}

if (!function_exists('cbia_editorial_seo_meta_fields')) {
    function cbia_editorial_seo_meta_fields(array $profile): array {
        $result = array();
        $limits = array('seo_title' => 120, 'focus_keyphrase' => 120, 'meta_description' => 160);
        $key_map = array(
            'seo_title' => array('_yoast_wpseo_title', '_yoast_wpseo_opengraph-title', '_yoast_wpseo_twitter-title'),
            'focus_keyphrase' => array('_yoast_wpseo_focuskw', '_yoast_wpseo_focuskw_text_input'),
            'meta_description' => array('_yoast_wpseo_metadesc', '_yoast_wpseo_opengraph-description', '_yoast_wpseo_twitter-description'),
        );
        if (defined('RANK_MATH_VERSION')) {
            $key_map['seo_title'] = array_merge($key_map['seo_title'], array('rank_math_title', 'rank_math_facebook_title', 'rank_math_twitter_title'));
            $key_map['focus_keyphrase'][] = 'rank_math_focus_keyword';
            $key_map['meta_description'] = array_merge($key_map['meta_description'], array('rank_math_description', 'rank_math_facebook_description', 'rank_math_twitter_description'));
        }
        foreach ($limits as $field => $limit) {
            if (!isset($profile[$field]) || !is_string($profile[$field])) continue;
            $value = sanitize_text_field($profile[$field]);
            if ($value === '' || mb_strlen($value) > $limit) continue;
            foreach ($key_map[$field] as $key) {
                $result[$key] = $value;
            }
        }
        return $result;
    }
}

if (!function_exists('cbia_editorial_seo_prompt')) {
    function cbia_editorial_seo_prompt(): string {
        return "\nAfter the complete HTML article, add exactly one HTML comment of the form <!-- CBIA_SEO {\"seo_title\":\"...\",\"focus_keyphrase\":\"...\",\"meta_description\":\"...\",\"excerpt\":\"...\"} -->. Use the article's language. Match the primary search intent, write a distinct SEO title and a complete original description under 160 characters. Do not invent facts, sources, professional credentials or testimonials. Identify hypothetical examples. Preserve the full conclusion and check that all HTML is closed. Never leave internal-link or external-link placeholders.";
    }
}

if (!function_exists('cbia_extract_editorial_seo')) {
    function cbia_extract_editorial_seo(string &$html): array {
        $pattern = '~\s*<!--\s*CBIA_SEO\s+(\{[^<]*?\})\s*-->\s*$~i';
        if (!preg_match($pattern, $html, $match)) return array();
        $html = rtrim(substr($html, 0, -strlen($match[0])));
        if (strlen($match[1]) > 3000) return array();
        $data = json_decode(trim($match[1]), true, 8);
        if (!is_array($data)) return array();
        $result = array();
        foreach (array('seo_title' => 120, 'focus_keyphrase' => 120, 'meta_description' => 160, 'excerpt' => 600) as $key => $limit) {
            if (!isset($data[$key]) || !is_string($data[$key])) continue;
            $value = sanitize_text_field($data[$key]);
            if ($value !== '' && mb_strlen($value) <= $limit && !preg_match('/(?:\.{3}|…)$/u', $value)) $result[$key] = $value;
        }
        return $result;
    }
}
