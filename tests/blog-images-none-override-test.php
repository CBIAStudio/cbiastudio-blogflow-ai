<?php
// A draft generated without images (images_limit 0 as a runtime override, used by Editorial > Create) sends no image
// request at all, featured image included; saved settings keep their 1-4 range, so the classic Blog is unchanged.
$root = dirname(__DIR__);
$posts = file_get_contents($root . '/includes/engine/posts.php');
$config = file_get_contents($root . '/includes/admin/config.php');

$count = 0;
function img_check($condition, $message) {
    global $count;
    $count++;
    if (!$condition) throw new RuntimeException("Case {$count} failed: {$message}");
}

img_check(strpos($config, 'if ($images_limit < 1) $images_limit = 1;') !== false && strpos($config, 'if ($images_limit > 4) $images_limit = 4;') !== false, 'saved settings stay between 1 and 4 (0 cannot be saved)');
img_check(strpos($posts, '$no_images = isset($s[\'images_limit\']) && $images_limit <= 0;') !== false, 'images_limit 0 from a runtime override is recognised before the 1-4 clamp');
$flag = strpos($posts, '$no_images = isset(');
$clamp = strpos($posts, 'if ($images_limit < 1) $images_limit = 1;');
img_check($flag !== false && $clamp !== false && $flag < $clamp, 'the override is read before the clamp turns 0 into 1');
$guard = strpos($posts, 'if (!$no_images) {');
$featured = strpos($posts, 'cbia_generate_image_openai_with_prompt($prompt_featured');
$save = strpos($posts, 'cbia_create_post_in_wp_engine($title, $text_html, $featured_attach_id');
img_check($guard !== false && $featured !== false && $save !== false && $guard < $featured && $featured < $save, 'the featured image request only runs inside the guard, before the post is saved');
img_check(preg_match('/\$featured_attach_id = 0;.*if \(!\$no_images\) \{/s', $posts) === 1, 'without images the post is saved with no featured image (initialised to 0)');
img_check(strpos($posts, '$internal_limit = max(0, $images_limit - 1);') !== false, 'internal images keep using images_limit - 1 (0 for one image or for no images)');
$plan = $root . '/includes/editorial/class-cbia-editorial-plan.php';
if (is_file($plan)) {
    img_check(strpos((string) file_get_contents($plan), "if (\$no_images) \$override['images_limit'] = 0;") !== false, 'Editorial > Create without images passes images_limit 0 to the engine');
}

echo "blog-images-none-override: {$count}/{$count} OK\n";
