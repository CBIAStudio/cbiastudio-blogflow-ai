<?php
// File: includes/integrations/yoast-legacy.php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * CBIA - YOAST (v9+ combinado)
 *
 * Incluye:
 * - Hook cbia_after_post_created: completa metas vacías, reindexa el indexable e informa del análisis de Yoast
 * - Mantenimiento desde la pestaña Yoast (lote/offset o IDs explícitos):
 *   (1) Recalcular metas
 *   (2) Reindexar y comprobar el análisis de Yoast (SEO/Legibilidad)
 *   (3) Ambos
 * - Marcar posts antiguos como CBIA (_cbia_created=1) con filtros opcionales
 * - Log propio (no confundir con cbia_activity_log)
 *
 * Nota:
 * - Yoast calcula _yoast_wpseo_linkdex (SEO) y _yoast_wpseo_content_score (Legibilidad) en el editor
 *   y los guarda al guardar la entrada. BlogFlow nunca escribe estimaciones en esos campos: una entrada
 *   creada o editada fuera del editor (MCP, REST, conectores) queda «Análisis pendiente en Yoast» o
 *   «desactualizado» hasta que se abre y se guarda en el editor.
 */

/* =========================================================
   ============================ LOG =========================
   ========================================================= */

if (!function_exists('cbia_yoast_log_key')) {
	function cbia_yoast_log_key() { return 'cbia_yoast_log'; }
}

if (!function_exists('cbia_yoast_log')) {
	function cbia_yoast_log($msg) {
		if (function_exists('cbia_log')) {
			cbia_log((string)$msg, 'INFO');
			return;
		}
		$log = (string)get_option(cbia_yoast_log_key(), '');
		$ts  = current_time('mysql');
		$log .= "[{$ts}] {$msg}\n";
		if (strlen($log) > 250000) $log = substr($log, -250000);
		update_option(cbia_yoast_log_key(), $log, false);

		if (function_exists('error_log')) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Optional debug mirror for Yoast sync traces.
			error_log('[CBIA-YOAST] ' . $msg);
		}
	}
}

if (!function_exists('cbia_yoast_log_get')) {
	function cbia_yoast_log_get() {
		if (function_exists('cbia_get_log')) {
			$payload = cbia_get_log();
			return is_array($payload) ? (string)($payload['log'] ?? '') : (string)$payload;
		}
		return (string)get_option(cbia_yoast_log_key(), '');
	}
}

if (!function_exists('cbia_yoast_log_clear')) {
	function cbia_yoast_log_clear() {
		if (function_exists('cbia_clear_log')) {
			cbia_clear_log();
			return;
		}
		delete_option(cbia_yoast_log_key());
	}
}

/* =========================================================
   ====================== HELPERS (safe) ====================
   ========================================================= */

if (!function_exists('cbia_yoast_first_paragraph_text')) {
	function cbia_yoast_first_paragraph_text($html) {
		if (preg_match('/<p[^>]*>(.*?)<\/p>/is', (string)$html, $m)) return wp_strip_all_tags($m[1]);
		return wp_strip_all_tags((string)$html);
	}
}

if (!function_exists('cbia_yoast_generate_focus_keyphrase')) {
	function cbia_yoast_generate_focus_keyphrase($title, $content) {
		if (function_exists('cbia_generate_focus_keyphrase')) return cbia_generate_focus_keyphrase($title, $content);
		$words = preg_split('/\s+/', wp_strip_all_tags((string)$title));
		$words = array_values(array_filter(array_map('trim', (array)$words)));
		return trim(implode(' ', array_slice($words, 0, 4)));
	}
}

if (!function_exists('cbia_yoast_generate_meta_description')) {
	function cbia_yoast_generate_meta_description($title, $content) {
		if (function_exists('cbia_generate_meta_description')) return cbia_generate_meta_description($title, $content);

		$base = cbia_yoast_first_paragraph_text((string)$content);
		$t = trim(wp_strip_all_tags((string)$title));
		if ($t !== '') {
			$pattern = '/^' . preg_quote($t, '/') . '\s*[:\-–—]?\s*/iu';
			$base = preg_replace($pattern, '', $base);
		}
		$desc = trim(mb_substr((string)$base, 0, 155));
		if ($desc !== '' && !preg_match('/[.!?]$/u', $desc)) $desc .= '...';
		return $desc;
	}
}

if (!function_exists('cbia_yoast_word_count')) {
	function cbia_yoast_word_count($html) {
		$txt = wp_strip_all_tags((string)$html);
		$txt = preg_replace('/\s+/', ' ', $txt);
		$txt = trim($txt);
		if ($txt === '') return 0;
		return count(preg_split('/\s+/', $txt));
	}
}

if (!function_exists('cbia_yoast_sentence_count')) {
	function cbia_yoast_sentence_count($html) {
		$txt = wp_strip_all_tags((string)$html);
		$txt = trim($txt);
		if ($txt === '') return 0;
		$parts = preg_split('/[.!?]+/u', $txt);
		$parts = array_filter(array_map('trim', (array)$parts));
		return count($parts);
	}
}

if (!function_exists('cbia_yoast_has_h2')) {
	function cbia_yoast_has_h2($html) {
		return (bool)preg_match('/<h2\b/i', (string)$html);
	}
}

if (!function_exists('cbia_yoast_has_lists')) {
	function cbia_yoast_has_lists($html) {
		return (bool)preg_match('/<(ul|ol)\b/i', (string)$html);
	}
}

/* =========================================================
   ============ YOAST: REINDEX best-effort ==================
   ========================================================= */

if (!function_exists('cbia_yoast_try_reindex_post')) {
	function cbia_yoast_try_reindex_post($post_id) {
		$post_id = (int)$post_id;
		if ($post_id <= 0 || !function_exists('YoastSEO')) return false;

		try {
			$services = YoastSEO()->classes;
			$watcher = $services->get(\Yoast\WP\SEO\Integrations\Watchers\Indexable_Post_Watcher::class);
			$watcher->build_indexable($post_id);
			$repository = $services->get(\Yoast\WP\SEO\Repositories\Indexable_Repository::class);
			return (bool)$repository->find_by_id_and_type($post_id, 'post', false);
		} catch (Throwable $error) {
			cbia_yoast_log(sprintf('Yoast could not reindex post %d.', $post_id));
			return false;
		}
	}
}

/* =========================================================
   ====== ANÁLISIS DE YOAST: estado (solo lectura) ==========
   ========================================================= */

if (!function_exists('cbia_yoast_is_active')) {
	function cbia_yoast_is_active() {
		return defined('WPSEO_VERSION') || class_exists('WPSEO_Options');
	}
}

if (!function_exists('cbia_yoast_outdated_meta_key')) {
	function cbia_yoast_outdated_meta_key() { return '_cbia_yoast_outdated'; }
}

if (!function_exists('cbia_yoast_analysis_state')) {
	/**
	 * Lee el análisis que Yoast guardó en el editor. Nunca escribe puntuaciones.
	 * status: unavailable (Yoast inactivo) | disabled (análisis desactivados en Yoast) | pending (sin analizar)
	 *         | outdated (contenido o metas SEO cambiados fuera del editor) | analyzed
	 */
	function cbia_yoast_analysis_state($post_id) {
		$post_id = (int)$post_id;
		$state = array('status' => 'unavailable', 'seo_score' => null, 'readability_score' => null, 'focus_keyphrase' => false, 'edit_url' => '');
		if ($post_id <= 0 || !get_post($post_id)) return $state;
		$edit_url = get_edit_post_link($post_id, 'raw');
		$state['edit_url'] = is_string($edit_url) ? $edit_url : '';
		$state['focus_keyphrase'] = trim((string)get_post_meta($post_id, '_yoast_wpseo_focuskw', true)) !== '';
		if (!cbia_yoast_is_active()) return $state;

		$present = false;
		foreach (array('seo_score' => '_yoast_wpseo_linkdex', 'readability_score' => '_yoast_wpseo_content_score') as $field => $meta_key) {
			if (!metadata_exists('post', $post_id, $meta_key)) continue;
			$present = true;
			$raw = get_post_meta($post_id, $meta_key, true);
			if (is_numeric($raw)) $state[$field] = max(0, min(100, (int)$raw));
		}
		if ($present) {
			$state['status'] = get_post_meta($post_id, cbia_yoast_outdated_meta_key(), true) !== '' ? 'outdated' : 'analyzed';
		} elseif (class_exists('WPSEO_Options') && method_exists('WPSEO_Options', 'get')
			&& !WPSEO_Options::get('keyword_analysis_active', true) && !WPSEO_Options::get('content_analysis_active', true)) {
			$state['status'] = 'disabled';
		} else {
			$state['status'] = 'pending';
		}
		return $state;
	}
}

if (!function_exists('cbia_yoast_analysis_summary')) {
	/** Resumen para conectores (MCP/REST): estado, puntuaciones guardadas por Yoast y enlace al editor. */
	function cbia_yoast_analysis_summary($post_id) {
		$state = cbia_yoast_analysis_state($post_id);
		return array(
			'analysis' => $state['status'],
			'seo_score' => $state['seo_score'],
			'readability_score' => $state['readability_score'],
			'requires_editor_save' => in_array($state['status'], array('pending', 'outdated'), true),
			'edit_url' => $state['edit_url'],
		);
	}
}

if (!function_exists('cbia_yoast_analysis_label')) {
	function cbia_yoast_analysis_label($status) {
		switch ((string)$status) {
			case 'pending':
				return __('Yoast analysis pending', 'cbiastudio-blogflow-ai');
			case 'outdated':
				return __('Yoast analysis outdated', 'cbiastudio-blogflow-ai');
			case 'analyzed':
				return __('Analyzed by Yoast', 'cbiastudio-blogflow-ai');
			case 'disabled':
				return __('Yoast analysis disabled', 'cbiastudio-blogflow-ai');
			default:
				return __('Yoast is not active', 'cbiastudio-blogflow-ai');
		}
	}
}

if (!function_exists('cbia_yoast_analysis_log_message')) {
	/** Línea de registro que describe el análisis de Yoast sin modificarlo. */
	function cbia_yoast_analysis_log_message($post_id, array $state) {
		$post_id = (int)$post_id;
		$edit_url = (string)($state['edit_url'] ?? '');
		switch ((string)($state['status'] ?? '')) {
			case 'analyzed':
				$seo = isset($state['seo_score']) ? (string)$state['seo_score'] : '-';
				$read = isset($state['readability_score']) ? (string)$state['readability_score'] : '-';
				/* translators: 1: post ID, 2: SEO score saved by Yoast or a dash, 3: readability score saved by Yoast or a dash. */
				return sprintf(__('[OK] Yoast analysis kept on post %1$d | SEO=%2$s | READ=%3$s', 'cbiastudio-blogflow-ai'), $post_id, $seo, $read);
			case 'pending':
				/* translators: 1: post ID, 2: post editor URL. */
				return sprintf(__('[PENDING] Yoast analysis pending on post %1$d: open it in the editor and save it so Yoast calculates SEO and readability. %2$s', 'cbiastudio-blogflow-ai'), $post_id, $edit_url);
			case 'outdated':
				/* translators: 1: post ID, 2: post editor URL. */
				return sprintf(__('[PENDING] Yoast analysis outdated on post %1$d: the content or SEO fields changed after Yoast analyzed it. Open it in the editor and save it. %2$s', 'cbiastudio-blogflow-ai'), $post_id, $edit_url);
			case 'disabled':
				/* translators: %d is the post ID. */
				return sprintf(__('[SKIP] Yoast SEO and readability analyses are disabled; post %d has no Yoast scores.', 'cbiastudio-blogflow-ai'), $post_id);
			default:
				/* translators: %d is the post ID. */
				return sprintf(__('[SKIP] Yoast is not active; post %d has no Yoast analysis.', 'cbiastudio-blogflow-ai'), $post_id);
		}
	}
}

/* =========================================================
   ===== ANÁLISIS DE YOAST: desactualizado fuera del editor ==
   ========================================================= */

if (!function_exists('cbia_yoast_mark_outdated')) {
	/** Las puntuaciones guardadas ya no corresponden al contenido. Solo afecta a entradas que Yoast analizó. */
	function cbia_yoast_mark_outdated($post_id) {
		$post_id = (int)$post_id;
		if ($post_id <= 0 || !cbia_yoast_is_active()) return;
		if (!metadata_exists('post', $post_id, '_yoast_wpseo_linkdex') && !metadata_exists('post', $post_id, '_yoast_wpseo_content_score')) return;
		update_post_meta($post_id, cbia_yoast_outdated_meta_key(), current_time('mysql', true));
	}
}

if (!function_exists('cbia_yoast_on_post_updated')) {
	function cbia_yoast_on_post_updated($post_id, $post_after, $post_before) {
		if (!is_object($post_after) || !is_object($post_before) || wp_is_post_revision((int)$post_id)) return;
		foreach (array('post_title', 'post_content', 'post_name') as $field) {
			if ((string)($post_after->$field ?? '') !== (string)($post_before->$field ?? '')) {
				cbia_yoast_mark_outdated($post_id);
				return;
			}
		}
	}
}

if (!function_exists('cbia_yoast_on_seo_meta_changed')) {
	function cbia_yoast_on_seo_meta_changed($meta_id, $post_id, $meta_key) {
		if (in_array((string)$meta_key, array('_yoast_wpseo_focuskw', '_yoast_wpseo_metadesc', '_yoast_wpseo_title'), true)) {
			cbia_yoast_mark_outdated($post_id);
		}
	}
}

if (!function_exists('cbia_yoast_saving_post')) {
	/** Entrada que Yoast guarda desde el editor: wpseo_save_compare_data la recibe y wpseo_saved_postdata no. */
	function cbia_yoast_saving_post($post = null, $reset = false) {
		static $post_id = 0;
		if (is_object($post) && isset($post->ID)) $post_id = (int)$post->ID;
		$current = $post_id;
		if ($reset) $post_id = 0;
		return $current;
	}
}

if (!function_exists('cbia_yoast_on_saved_postdata')) {
	/** Yoast acaba de guardar el análisis del editor: vuelve a valer lo que calculó Yoast. */
	function cbia_yoast_on_saved_postdata() {
		$post_id = cbia_yoast_saving_post(null, true);
		if ($post_id > 0) delete_post_meta($post_id, cbia_yoast_outdated_meta_key());
	}
}

add_action('post_updated', 'cbia_yoast_on_post_updated', 10, 3);
add_action('added_post_meta', 'cbia_yoast_on_seo_meta_changed', 10, 3);
add_action('updated_post_meta', 'cbia_yoast_on_seo_meta_changed', 10, 3);
add_action('wpseo_save_compare_data', 'cbia_yoast_saving_post', 10, 1);
add_action('wpseo_saved_postdata', 'cbia_yoast_on_saved_postdata', 10, 0);

/* =========================================================
   ===== Heurística legada: nunca se escribe en Yoast =======
   ========================================================= */

if (!function_exists('cbia_yoast_compute_scores_heuristic')) {
	function cbia_yoast_compute_scores_heuristic($post_id) {
		$post = get_post((int)$post_id);
		if (!$post) return array(null, null);

		$content = (string)$post->post_content;
		$title   = get_the_title((int)$post_id);

		$wc = cbia_yoast_word_count($content);
		$sc = cbia_yoast_sentence_count($content);
		$has_h2    = cbia_yoast_has_h2($content);
		$has_lists = cbia_yoast_has_lists($content);

		$focus = (string)get_post_meta((int)$post_id, '_yoast_wpseo_focuskw', true);
		$metad = (string)get_post_meta((int)$post_id, '_yoast_wpseo_metadesc', true);

		// SEO score 0..100 (aprox)
		$seo = 10;

		if ($wc >= 900) $seo += 25;
		elseif ($wc >= 600) $seo += 18;
		elseif ($wc >= 350) $seo += 10;

		if ($has_h2) $seo += 15;
		if ($has_lists) $seo += 8;

		$md_len = mb_strlen(trim($metad));
		if ($md_len >= 110 && $md_len <= 170) $seo += 12;
		elseif ($md_len >= 70) $seo += 6;

		if (trim($focus) !== '') $seo += 15;

		// focus dentro de contenido (simple)
		if (trim($focus) !== '') {
			$needle = mb_strtolower(trim($focus));
			$hay = mb_strtolower(wp_strip_all_tags($content));
			if ($needle !== '' && mb_strpos($hay, $needle) !== false) $seo += 10;
		}

		$seo = max(0, min(100, (int)$seo));

		// Legibilidad 0..100 (aprox)
		$read = 10;

		if ($wc >= 900) $read += 10;
		if ($has_h2) $read += 15;
		if ($has_lists) $read += 10;

		$avg = ($sc > 0) ? ($wc / $sc) : 0;
		if ($avg > 0 && $avg <= 18) $read += 25;
		elseif ($avg > 0 && $avg <= 24) $read += 15;
		elseif ($avg > 0 && $avg <= 30) $read += 8;

		$p_count = preg_match_all('/<p\b/i', $content, $mm);
		if ($p_count >= 6) $read += 10;
		elseif ($p_count >= 3) $read += 5;

		$read = max(0, min(100, (int)$read));

		return array($seo, $read);
	}
}

if (!function_exists('cbia_yoast_update_semaphore_scores')) {
	/**
	 * Compatibilidad: devuelve las puntuaciones que guardó Yoast y nunca las escribe.
	 * Con $force solo reindexa el indexable. Para saber si faltan, usa cbia_yoast_analysis_state().
	 *
	 * Retorna: [did(bool, siempre false), seo(int|null), read(int|null)]
	 */
	function cbia_yoast_update_semaphore_scores($post_id, $force = false) {
		$post_id = (int)$post_id;
		if ($post_id <= 0) return array(false, null, null);

		// Yoast computes its analysis in the editor. Reindexing refreshes the indexable only.
		$linkdex = get_post_meta($post_id, '_yoast_wpseo_linkdex', true);
		$readsc = get_post_meta($post_id, '_yoast_wpseo_content_score', true);
		if ($force) cbia_yoast_try_reindex_post($post_id);
		return array(false, is_numeric($linkdex) ? (int)$linkdex : null, is_numeric($readsc) ? (int)$readsc : null);
	}
}

/* =========================================================
   ==================== METAS: metadesc/focus ===============
   ========================================================= */

if (!function_exists('cbia_yoast_recalc_metas')) {
	/**
	 * Retorna bool didChange
	 */
	function cbia_yoast_recalc_metas($post_id, $force = false) {
		$post_id = (int)$post_id;
		$post = get_post($post_id);
		if (!$post) return false;

		$title   = get_the_title($post_id);
		$content = (string)$post->post_content;

		$metadesc = get_post_meta($post_id, '_yoast_wpseo_metadesc', true);
		$focuskw  = get_post_meta($post_id, '_yoast_wpseo_focuskw', true);

		$did = false;

		if ($force || $metadesc === '' || $metadesc === null) {
			$md = cbia_yoast_generate_meta_description($title, $content);
			update_post_meta($post_id, '_yoast_wpseo_metadesc', $md);
			$did = true;
		}

		if ($force || $focuskw === '' || $focuskw === null) {
			$fk = cbia_yoast_generate_focus_keyphrase($title, $content);
			update_post_meta($post_id, '_yoast_wpseo_focuskw', $fk);
			$did = true;
		}

		return $did;
	}
}

/* =========================================================
   =================== QUERY POSTS (batch) ==================
   ========================================================= */

if (!function_exists('cbia_yoast_parse_post_ids')) {
	/** IDs escritos a mano (coma, espacio o punto y coma), sin repetidos y con un máximo por revisión. */
	function cbia_yoast_parse_post_ids($raw, $max = 50) {
		$ids = array();
		foreach ((array)preg_split('/[\s,;]+/', (string)$raw) as $part) {
			$id = absint($part);
			if ($id > 0) $ids[$id] = $id;
		}
		return array_slice(array_values($ids), 0, max(1, (int)$max));
	}
}

if (!function_exists('cbia_yoast_query_posts')) {
	function cbia_yoast_query_posts($batch, $only_cbia = true, $offset = 0, $post_ids = array()) {
		$batch  = max(1, min(500, (int)$batch));
		$offset = max(0, (int)$offset);

		$args = array(
			'post_type'      => 'post',
			'posts_per_page' => $batch,
			'post_status'    => array('publish','future','draft','pending','private'),
			'orderby'        => 'date',
			'order'          => 'DESC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'offset'         => $offset,
		);

		$post_ids = array_values(array_filter(array_map('absint', (array)$post_ids)));
		if (!empty($post_ids)) {
			// Revisión explícita: solo estas entradas, con o sin _cbia_created, y sin marcarlas.
			$args['post__in'] = $post_ids;
			$args['orderby'] = 'post__in';
			$args['posts_per_page'] = count($post_ids);
			unset($args['offset']);
		} elseif ($only_cbia) {
			$args['meta_query'] = array(
				array('key' => '_cbia_created', 'value' => '1', 'compare' => '=')
			);
		}

		$q = new WP_Query($args);
		return !empty($q->posts) ? $q->posts : array();
	}
}

/* =========================================================
   ============== MARCAR ANTIGUOS COMO CBIA =================
   ========================================================= */

if (!function_exists('cbia_yoast_mark_legacy_cbia')) {
	/**
	 * Retorna [marked, checked]
	 */
	function cbia_yoast_mark_legacy_cbia($batch = 200, $from = '', $to = '', $only_signals = false, $offset = 0) {
		$batch  = max(1, min(500, (int)$batch));
		$offset = max(0, (int)$offset);

		$args = array(
			'post_type'      => 'post',
			'posts_per_page' => $batch,
			'post_status'    => array('publish','future','draft','pending','private'),
			'orderby'        => 'date',
			'order'          => 'DESC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'offset'         => $offset,
			'meta_query'     => array(
				array('key' => '_cbia_created', 'compare' => 'NOT EXISTS'),
			),
		);

		$date_query = array();
		if ($from !== '') $date_query[] = array('after' => $from, 'inclusive' => true);
		if ($to   !== '') $date_query[] = array('before'=> $to,   'inclusive' => true);
		if (!empty($date_query)) $args['date_query'] = $date_query;

		$q = new WP_Query($args);
		$ids = !empty($q->posts) ? $q->posts : array();
		if (empty($ids)) return array(0, 0);

		$marked = 0; $checked = 0;

		foreach ($ids as $post_id) {
			$checked++;
			$post_id = (int)$post_id;

			if ($only_signals) {
				$has = false;

				$faq  = get_post_meta($post_id, '_cbia_faq_json_ld', true);
				$pend = get_post_meta($post_id, '_cbia_pending_images', true);
				if ($faq !== '' || (int)$pend > 0) $has = true;

				if (!$has) {
					$p = get_post($post_id);
					if ($p && is_string($p->post_content)) {
						if (
							stripos($p->post_content, '[IMAGE') !== false
							|| stripos($p->post_content, '[IMAGE_PENDING') !== false
							|| stripos($p->post_content, '[IMAGEN') !== false
							|| stripos($p->post_content, '[IMAGEN_PENDIENTE') !== false
						) $has = true;
					}
				}

				if (!$has) continue;
			}

			update_post_meta($post_id, '_cbia_created', '1');
			$marked++;
		}

		return array($marked, $checked);
	}
}

/* =========================================================
   ======================= RUN BATCH =======================
   actions: metas | semaphore | both
   ========================================================= */

if (!function_exists('cbia_yoast_run_batch')) {
	/**
	 * Retorna [processed, metas_changed, scores_changed (siempre 0), reindex_ok, report]
	 * El análisis de SEO/Legibilidad solo se comprueba: Yoast lo calcula al guardar en el editor.
	 */
	function cbia_yoast_run_batch($action, $batch = 50, $force = false, $only_cbia = true, $offset = 0, $post_ids = array()) {
		$post_ids = array_values(array_filter(array_map('absint', (array)$post_ids)));
		$ids = cbia_yoast_query_posts($batch, $only_cbia, $offset, $post_ids);
		$check = ($action === 'semaphore' || $action === 'both');
		$report = array(
			'action' => (string)$action, 'explicit' => !empty($post_ids), 'processed' => 0, 'metas_changed' => 0, 'reindex_ok' => 0,
			'analyzed' => 0, 'pending' => 0, 'outdated' => 0, 'disabled' => 0, 'unavailable' => 0, 'items' => array(),
			'not_found' => array_values(array_diff($post_ids, array_map('intval', $ids))),
		);

		if (empty($ids)) {
			cbia_yoast_log("No posts to process (action={$action}, only_cbia=" . ($only_cbia ? 'yes' : 'no') . ", offset={$offset}, ids=" . (empty($post_ids) ? '(batch)' : implode(',', $post_ids)) . ").");
			return array(0, 0, 0, 0, $report);
		}

		foreach ($ids as $post_id) {
			$report['processed']++;
			$post_id = (int)$post_id;
			$title = get_the_title($post_id);

			if ($action === 'metas' || $action === 'both') {
				cbia_yoast_log("METAS: post {$post_id} '{$title}' (force=" . ($force ? 'yes' : 'no') . ")");
				$did = cbia_yoast_recalc_metas($post_id, $force);
				if ($did) $report['metas_changed']++;
			}

			if ($check) {
				if (cbia_yoast_try_reindex_post($post_id)) $report['reindex_ok']++;
				$state = cbia_yoast_analysis_state($post_id);
				$report[$state['status']]++;
				cbia_yoast_log("YOAST ANALYSIS: post {$post_id} '{$title}' status={$state['status']} seo=" . ($state['seo_score'] ?? '-') . ' readability=' . ($state['readability_score'] ?? '-') . ' (scores are never written by BlogFlow)');
				if (in_array($state['status'], array('pending', 'outdated'), true) && count($report['items']) < 50) {
					$report['items'][] = array('id' => $post_id, 'title' => (string)$title, 'status' => $state['status'], 'edit_url' => $state['edit_url']);
				}
			}

			update_post_meta($post_id, '_cbia_yoast_refreshed', current_time('mysql'));
		}

		cbia_yoast_log("END BATCH: action={$action} processed={$report['processed']} metas_changed={$report['metas_changed']} reindex_ok={$report['reindex_ok']}"
			. ($check ? " analyzed={$report['analyzed']} pending={$report['pending']} outdated={$report['outdated']}" : ''));
		return array($report['processed'], $report['metas_changed'], 0, $report['reindex_ok'], $report);
	}
}

if (!function_exists('cbia_yoast_render_batch_report')) {
	/** Resumen del último lote para la tarjeta Yoast: qué se hizo y qué entradas necesitan el editor. */
	function cbia_yoast_render_batch_report($report) {
		if (!is_array($report) || empty($report['action'])) return '';
		$check = in_array($report['action'], array('semaphore', 'both'), true);
		$lines = array();
		/* translators: %d is the number of posts reviewed. */
		$lines[] = sprintf(__('Posts reviewed: %d.', 'cbiastudio-blogflow-ai'), (int)$report['processed']);
		if ($report['action'] === 'metas' || $report['action'] === 'both') {
			/* translators: %d is the number of posts whose empty meta description or focus keyphrase was filled. */
			$lines[] = sprintf(__('Meta description or focus keyphrase completed: %d.', 'cbiastudio-blogflow-ai'), (int)$report['metas_changed']);
		}
		if ($check) {
			/* translators: %d is the number of posts whose Yoast index was refreshed. */
			$lines[] = sprintf(__('Yoast index refreshed: %d.', 'cbiastudio-blogflow-ai'), (int)$report['reindex_ok']);
			/* translators: 1: posts analyzed by Yoast, 2: posts with the Yoast analysis pending, 3: posts with an outdated Yoast analysis. */
			$lines[] = sprintf(__('Analyzed by Yoast: %1$d. Analysis pending: %2$d. Analysis outdated: %3$d.', 'cbiastudio-blogflow-ai'), (int)$report['analyzed'], (int)$report['pending'], (int)$report['outdated']);
		}
		$html = '<div class="notice notice-info inline cbia-yoast-report"><p><strong>' . esc_html__('Last Yoast run', 'cbiastudio-blogflow-ai') . '</strong> ' . esc_html(implode(' ', $lines)) . '</p>';
		if ($check) {
			$html .= '<p>' . esc_html__('BlogFlow does not write SEO or readability scores. Yoast calculates them in the post editor and saves them with the post: open each post, wait for the Yoast analysis and save it.', 'cbiastudio-blogflow-ai') . '</p>';
			if (!empty($report['disabled']) || !empty($report['unavailable'])) {
				$html .= '<p>' . esc_html__('Some posts cannot be analyzed because Yoast is inactive or its SEO and readability analyses are disabled.', 'cbiastudio-blogflow-ai') . '</p>';
			}
		}
		if (!empty($report['items'])) {
			$html .= '<ul class="cbia-yoast-report-list">';
			foreach ($report['items'] as $item) {
				$label = cbia_yoast_analysis_label($item['status']);
				$name = $item['title'] !== '' ? $item['title'] : '#' . (int)$item['id'];
				$html .= '<li><strong>' . esc_html($label) . '</strong> · ' . esc_html($name) . ' (#' . (int)$item['id'] . ')';
				if ($item['edit_url'] !== '') {
					$html .= ' · <a href="' . esc_url($item['edit_url']) . '" target="_blank" rel="noopener">' . esc_html__('Open in editor', 'cbiastudio-blogflow-ai') . '</a>';
				}
				$html .= '</li>';
			}
			$html .= '</ul>';
		}
		if (!empty($report['not_found'])) {
			/* translators: %s is a comma-separated list of post IDs. */
			$html .= '<p>' . esc_html(sprintf(__('These IDs were not reviewed because they are not posts or do not exist: %s.', 'cbiastudio-blogflow-ai'), implode(', ', array_map('intval', $report['not_found'])))) . '</p>';
		}
		return $html . '</div>';
	}
}

/* =========================================================
   ================= HOOK: POST CREADO ======================
   ========================================================= */

if (!function_exists('cbia_yoast_on_post_created')) {
	function cbia_yoast_on_post_created($post_id, $title = '', $content_html = '', $usage = array(), $model_used = '') {
		$post_id = (int)$post_id;
		if ($post_id <= 0) return;

		// Al crear: completar metas vacías, reindexar e informar del estado del análisis de Yoast.
		cbia_yoast_log("HOOK: post created {$post_id}. Filling empty metas and refreshing the Yoast index...");

		$did_metas = cbia_yoast_recalc_metas($post_id, false);
		$re = cbia_yoast_try_reindex_post($post_id);
		$state = cbia_yoast_analysis_state($post_id);

		cbia_yoast_log("HOOK: post {$post_id} metas=" . ($did_metas ? 'updated' : 'ok') .
			" | reindex=" . ($re ? 'ok' : 'skipped') .
			" | yoast_analysis=" . $state['status'] . ($state['status'] === 'pending' ? ' (Yoast scores it when the post is saved in the editor)' : ''));
	}
}

add_action('cbia_after_post_created', 'cbia_yoast_on_post_created', 20, 5);

/* =========================================================
   ======================= TAB YOAST UI =====================
   ========================================================= */

if (!function_exists('cbia_yoast_handle_post')) {
    /**
     * Retorna [batch, offset, force, only_cbia, report|null, post_ids(string)].
     */
    function cbia_yoast_handle_post($batch, $offset, $force, $only_cbia) {
        $report = null;
        $post_ids_text = '';
        if (!is_admin() || !current_user_can('manage_options')) {
            return array($batch, $offset, $force, $only_cbia, $report, $post_ids_text);
        }

        $request_method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_METHOD']))) : '';
        if ($request_method === 'POST') {
            $post_unslashed = isset($_POST) && is_array($_POST) ? wp_unslash($_POST) : array();

            if (!empty($post_unslashed['cbia_yoast_action']) && check_admin_referer('cbia_yoast_nonce_action', 'cbia_yoast_nonce')) {
                $action = sanitize_text_field((string)$post_unslashed['cbia_yoast_action']);

                $batch  = isset($post_unslashed['cbia_yoast_batch']) ? (int)$post_unslashed['cbia_yoast_batch'] : 50;
                $batch  = max(1, min(500, $batch));

                $offset = isset($post_unslashed['cbia_yoast_offset']) ? (int)$post_unslashed['cbia_yoast_offset'] : 0;
                $offset = max(0, $offset);

                $force = !empty($post_unslashed['cbia_yoast_force']) ? true : false;
                $only_cbia = empty($post_unslashed['cbia_yoast_include_unmarked']) ? true : false;
                $post_ids = isset($post_unslashed['cbia_yoast_post_ids']) ? cbia_yoast_parse_post_ids(sanitize_text_field((string)$post_unslashed['cbia_yoast_post_ids'])) : array();
                $post_ids_text = implode(', ', $post_ids);

                if ($action === 'clear_log') {
                    cbia_yoast_log_clear();
                    cbia_yoast_log(__('Log cleared.', 'cbiastudio-blogflow-ai'));
                } elseif ($action === 'metas' || $action === 'semaphore' || $action === 'both') {
                    $result = cbia_yoast_run_batch($action, $batch, $force, $only_cbia, $offset, $post_ids);
                    $report = isset($result[4]) && is_array($result[4]) ? $result[4] : null;
                } elseif ($action === 'mark_legacy') {
                    $from = isset($post_unslashed['cbia_yoast_date_from']) ? sanitize_text_field((string)$post_unslashed['cbia_yoast_date_from']) : '';
                    $to   = isset($post_unslashed['cbia_yoast_date_to'])   ? sanitize_text_field((string)$post_unslashed['cbia_yoast_date_to'])   : '';
                    $sig  = !empty($post_unslashed['cbia_yoast_only_signals']) ? true : false;

                    if ($from !== '') { $from = str_replace('T',' ', $from); if (strlen($from) === 16) $from .= ':00'; }
                    if ($to   !== '') { $to   = str_replace('T',' ', $to);   if (strlen($to) === 16) $to   .= ':00'; }

                    cbia_yoast_log("MARK legacy: batch={$batch} offset={$offset} from=" . ($from ?: '(none)') . " to=" . ($to ?: '(none)') . " only_signals=" . ($sig ? 'yes' : 'no'));
                    list($marked, $checked) = cbia_yoast_mark_legacy_cbia($batch, $from, $to, $sig, $offset);
                    cbia_yoast_log("MARK legacy: marked={$marked} checked={$checked}");
                }
            }
        }

        return array($batch, $offset, $force, $only_cbia, $report, $post_ids_text);
    }
}

if (!function_exists('cbia_render_tab_yoast')) {
    function cbia_render_tab_yoast(){
        if (!current_user_can('manage_options')) return;

        $view = (defined('CBIA_INCLUDES_DIR') ? CBIA_INCLUDES_DIR . 'admin/views/yoast.php' : __DIR__ . '/../admin/views/yoast.php');
        if (file_exists($view)) {
            include $view;
            return;
        }

        echo '<p>' . esc_html__('Could not load Yoast.', 'cbiastudio-blogflow-ai') . '</p>';
    }
}

/* =========================================================
   ================== AJAX opcional (si quieres) ============
   ========================================================= */

// Si en algún punto quieres refresco tipo "log en vivo" por JS, puedes usar este endpoint:
add_action('wp_ajax_cbia_get_yoast_log', function () {
	if (!current_user_can('manage_options')) wp_send_json_error('forbidden', 403);
	check_ajax_referer('cbia_ajax_nonce');
	nocache_headers();
	if (function_exists('cbia_get_log')) {
		wp_send_json_success(cbia_get_log());
	}
	wp_send_json_success(cbia_yoast_log_get());
});
