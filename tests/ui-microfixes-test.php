<?php
/**
 * UI micro-fixes: the composer title keeps what the user types, the base edition shows an upgrade CTA instead of
 * dead Pro controls, and a Google image quota error is summarised with the raw detail kept secondary.
 * No WordPress and no network.
 */
define('ABSPATH', __DIR__ . '/');
$root = dirname(__DIR__);
$is_base = is_file($root . '/cbiastudio-blogflow-ai.php');

class UI_Fix_Test_Response extends RuntimeException {
    public $success;
    public $data;
    public $status;
    public function __construct($success, $data, $status) {
        parent::__construct('JSON response');
        $this->success = (bool)$success;
        $this->data = $data;
        $this->status = (int)$status;
    }
}
$GLOBALS['ui_fix_image_provider'] = 'google';
$GLOBALS['ui_fix_image_result'] = array(false, 0, '', '', null);
$GLOBALS['ui_fix_usage'] = array();
function absint($value) { return abs((int)$value); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$value)); }
function sanitize_text_field($value) { return trim(strip_tags((string)$value)); }
function sanitize_textarea_field($value) { return trim(strip_tags((string)$value)); }
function wp_unslash($value) { return $value; }
class WP_Error {
    public function __construct($code, $message, private array $data) {}
    public function get_error_data(): array { return $this->data; }
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function __($text, $domain = null) { return (string)$text; }
function check_ajax_referer($action) { return true; }
function current_user_can($capability) { return true; }
function cbia_cap_enabled($capability) { return true; }
function get_the_title($post_id) { return 'Post'; }
function cbia_get_image_provider() { return (string)$GLOBALS['ui_fix_image_provider']; }
function cbia_generate_image_openai_with_prompt($prompt, $section, $title, $alt = '', $idx = 0) { return $GLOBALS['ui_fix_image_result']; }
function cbia_costes_get_attempts_from_meta($meta) { return array(); }
function cbia_costes_record_usage($post_id, $row) { $GLOBALS['ui_fix_usage'][] = $row; return true; }
function wp_send_json_success($data = null, $status = null) { throw new UI_Fix_Test_Response(true, $data, $status ?: 200); }
function wp_send_json_error($data = null, $status = null) { throw new UI_Fix_Test_Response(false, $data, $status ?: 200); }

function ui_fix_extract_function($source, $target) {
    $tokens = token_get_all($source);
    $total = count($tokens);
    for ($i = 0; $i < $total; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) continue;
        $name = '';
        for ($j = $i + 1; $j < $total; $j++) {
            if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) { $name = $tokens[$j][1]; break; }
            if ($tokens[$j] === '(') break;
        }
        if ($name !== $target) continue;
        $output = '';
        $depth = 0;
        for ($j = $i; $j < $total; $j++) {
            $text = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
            $output .= $text;
            if ($text === '{' || (is_array($tokens[$j]) && in_array($tokens[$j][0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) $depth++;
            elseif ($text === '}' && $depth > 0 && --$depth === 0) return $output;
        }
    }
    throw new RuntimeException("Function {$target} not found");
}

$count = 0;
function ui_fix_case($condition, $name) {
    global $count;
    $count++;
    if (!$condition) throw new RuntimeException("Case {$count} failed: {$name}");
}
function ui_fix_regenerate($provider, $error) {
    $GLOBALS['ui_fix_image_provider'] = $provider;
    $GLOBALS['ui_fix_image_result'] = array(false, 0, 'model-x', $error, null);
    $GLOBALS['ui_fix_usage'] = array();
    $_POST = array('post_id' => '42', 'slot_type' => 'featured', 'prompt' => 'Editorial photo');
    try {
        cbia_ajax_ai_composer_regenerate_image_slot();
    } catch (UI_Fix_Test_Response $response) {
        return $response;
    }
    throw new RuntimeException('Handler did not answer');
}

$hooks = file_get_contents($root . '/includes/core/hooks.php');
eval(ui_fix_extract_function($hooks, 'cbia_ai_composer_image_quota_message') . ';');
eval(ui_fix_extract_function($hooks, 'cbia_ai_composer_operation_error') . ';');
eval(ui_fix_extract_function($hooks, 'cbia_ai_composer_regenerate_image_slot') . ';');
eval(ui_fix_extract_function($hooks, 'cbia_ajax_ai_composer_regenerate_image_slot') . ';');

// 1. Google image quota errors get a short, actionable message.
$google_quota = 'You exceeded your current quota, please check your plan and billing details. * Quota exceeded for metric: generativelanguage.googleapis.com/generate_content_free_tier_requests, limit: 0, model: gemini-3.1-flash-image';
$friendly = 'The Google Gemini image quota has been temporarily exhausted. Try again later or change the image provider or model in Settings.';
ui_fix_case(cbia_ai_composer_image_quota_message('google', $google_quota) === $friendly, 'Google quota error is summarised');
ui_fix_case(cbia_ai_composer_image_quota_message('gemini', 'Resource has been exhausted (e.g. check quota).') === $friendly, 'RESOURCE_EXHAUSTED wording is recognised');
ui_fix_case(cbia_ai_composer_image_quota_message('google', 'Rate limit reached for requests') === $friendly, 'rate limit wording is recognised');
ui_fix_case(cbia_ai_composer_image_quota_message('google', 'Unsupported image size') === '', 'other Google errors are not called quota errors');
ui_fix_case(cbia_ai_composer_image_quota_message('openai', 'You exceeded your current quota') === '', 'OpenAI errors keep their current handling');

$response = ui_fix_regenerate('google', $google_quota);
ui_fix_case(!$response->success && $response->status === 500, 'quota failure is still an error response');
ui_fix_case(($response->data['message'] ?? '') === $friendly, 'manual regeneration shows the summary as the main message');
ui_fix_case(($response->data['detail'] ?? '') === $google_quota && ($response->data['detail_label'] ?? '') === 'Technical details', 'raw provider error stays available as secondary detail');
ui_fix_case(($GLOBALS['ui_fix_usage'][0]['error'] ?? '') === $google_quota, 'Usage keeps the raw provider error');

$response = ui_fix_regenerate('google', 'Unsupported image size');
ui_fix_case(($response->data['message'] ?? '') === 'Unsupported image size' && !isset($response->data['detail']), 'other errors are shown as before');
$response = ui_fix_regenerate('openai', 'You exceeded your current quota');
ui_fix_case(($response->data['message'] ?? '') === 'You exceeded your current quota' && !isset($response->data['detail']), 'OpenAI image errors are shown as before');

// 2. The composer title is not rewritten while the user types.
$js = file_get_contents($root . '/assets/js/admin.js');
ui_fix_case(preg_match("/titleInput\\.addEventListener\\('input', function \\(\\) \\{\\s*syncEditorTitle\\(titleInput\\.value \\|\\| '', true\\);/", $js) === 1, 'typing syncs the editor title without touching the composer value');
ui_fix_case(strpos($js, 'function syncEditorTitle(title, keepComposerValue) {') !== false && strpos($js, 'if (titleInput && !keepComposerValue) titleInput.value = t;') !== false, 'syncEditorTitle only writes the composer title outside typing');
ui_fix_case(substr_count($js, 'if (titleInput) titleInput.value = t;') === 0, 'no unconditional trimmed write-back remains');

// 3. The image modal shows the summary and keeps the detail collapsed, rendered as text.
ui_fix_case(strpos($js, "failure.detail = (res && res.data && res.data.detail) ? String(res.data.detail) : '';") !== false, 'regeneration failure carries the provider detail');
ui_fix_case(strpos($js, "setImageModalStatus((err && err.message) ? err.message : 'Could not regenerate the image.', true, err && err.detail, err && err.detailLabel);") !== false, 'modal receives the detail');
$status_fn = substr($js, strpos($js, 'function setImageModalStatus('), 1400);
$status_fn = substr($status_fn, 0, strpos($status_fn, 'function openImageModal('));
ui_fix_case(strpos($status_fn, "createElement('details')") !== false && strpos($status_fn, 'detailText.textContent = String(detail);') !== false && strpos($status_fn, 'innerHTML') === false, 'detail is collapsed and rendered as plain text');

// 4. Pro controls: the base edition shows a CTA; Pro keeps its real controls.
$composer = ui_fix_extract_function($hooks, 'cbia_render_ai_composer_metabox');
if ($is_base) {
    $config = file_get_contents($root . '/includes/admin/views/config.php');
    ui_fix_case(strpos($config, "name=\"images_limit_ui\"' . (\$internal_images_enabled ? ' class=\"abb-select\"' : '') . ' style=\"width:220px;' . (\$internal_images_enabled ? '' : 'display:none;') . '\"") !== false, 'Settings hides the dead internal images selector and skips the custom dropdown in the base edition');
    ui_fix_case(preg_match("/if \\(!\\\$internal_images_enabled\\) \\{.*?class=\"button button-secondary cbia-pro-upgrade-link\" href=\"' \\. esc_url\\(\\\$pro_upgrade_url\\)/s", $config) === 1, 'Settings shows an Upgrade to Pro button for internal images');
    ui_fix_case(strpos($config, "esc_html__('0 internal images (featured only)', 'cbiastudio-blogflow-ai')") !== false, 'Settings states the fixed base value');
    ui_fix_case(strpos($composer, "apply_filters('cbia_pro_upgrade_url'") !== false && strpos($composer, 'class="button button-small cbia-pro-upgrade-link" href="<?php echo esc_url($pro_upgrade_url); ?>"') !== false, 'composer shows an Upgrade to Pro button');
    ui_fix_case(strpos($composer, '<select id="cbia-ai-images" <?php disabled(!$internal_images_enabled); ?><?php if (!$internal_images_enabled) : ?> style="display:none;"<?php endif; ?>>') !== false, 'composer keeps the images field for the script but hides it in the base edition');
    ui_fix_case(strpos($composer, '<p class="cbia-ai-col-style"<?php if (!$internal_images_enabled) : ?> style="display:none;"<?php endif; ?>>') !== false, 'composer hides the internal image style in the base edition');
} else {
    ui_fix_case(strpos($composer, '<select id="cbia-ai-images" <?php disabled(!$internal_images_enabled); ?>>') !== false, 'Pro composer keeps the internal images selector');
    ui_fix_case(strpos($composer, '<p class="cbia-ai-col-style">') !== false, 'Pro composer keeps the internal image style selector');
}

echo "ui-microfixes: {$count}/{$count} OK\n";
