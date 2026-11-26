<?php
if ( wp_get_environment_type() !== 'local' || wp_parse_url( home_url(), PHP_URL_HOST ) !== '127.0.0.1' ) {
    throw new RuntimeException( 'An isolated WordPress installation is required.' );
}

function r1_pass( $condition, string $message ): void {
    if ( ! $condition ) {
        WP_CLI::error( $message );
    }
    WP_CLI::log( 'PASS ' . $message );
}

$network = 0;
add_filter( 'pre_http_request', static function ( $out, $args, $url ) use ( &$network ) {
    if ( preg_match( '~api\.openai|generativelanguage\.googleapis|api\.anthropic|api\.deepseek~i', $url ) ) {
        ++$network;
    }
    return new WP_Error( 'lab_network_disabled', 'External HTTP disabled in this test.' );
}, PHP_INT_MAX, 3 );
$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
$user = (int) $admins[0]->ID;
wp_set_current_user( $user );
CBIA_Connectivity_Journal::install();
$config = CBIA_Connectivity::config();
$config['channels'] = array_fill_keys( CBIA_Connectivity::CHANNELS, true );
$config['readonly'] = array_fill_keys( CBIA_Connectivity::CHANNELS, false );
$config['paid'] = array_fill_keys( CBIA_Connectivity::CHANNELS, false );
$config['publish'] = array_fill_keys( CBIA_Connectivity::CHANNELS, false );
foreach ( array( 'external-article-context', 'external-article-validate', 'external-article-save', 'image-optimize-preview', 'image-optimize', 'image-reconcile' ) as $name ) {
    $config['grants'][$name] = array( $user );
}
update_option( CBIA_Connectivity::OPTION, $config, false );

$context = CBIA_Connectivity::invoke( 'rest', 'external-article-context', array() );
r1_pass( ! is_wp_error( $context ) && isset( $context['length'], $context['time_zone'], $context['categories'] ), 'External author can read editorial context with spending disabled.' );
$html = '<h2>Independent article</h2><p>The body contains enough detail to support the conclusion.</p><table><tr><td>Full details.</td></tr></table><ul><li>First step.</li></ul><p>Contact our team for assistance.</p>';
$article = array(
    'title' => 'External article ' . wp_generate_uuid4(),
    'content_html' => $html,
    'seo_title' => 'Independent search title',
    'focus_keyphrase' => 'search intent',
    'meta_description' => 'A purpose-specific editorial description.',
    'excerpt' => 'An independently supplied excerpt.',
    'sources' => array( 'https://example.invalid/source' ),
);
$validated = CBIA_Connectivity::invoke( 'rest', 'external-article-validate', $article );
r1_pass( ! is_wp_error( $validated ) && $validated['quality']['valid'] && $validated['content_html'] === $html, 'External preview keeps the table, list and conclusion.' );
$request = $article + array( 'confirmed' => true, 'idempotency_key' => wp_generate_uuid4() );
$forbidden = CBIA_Connectivity::invoke( 'rest', 'external-article-save', $request + array( 'post_status' => 'publish' ) );
r1_pass( is_wp_error( $forbidden ) && $forbidden->get_error_code() === 'cbia_connectivity_operation_forbidden', 'A draft grant does not grant publication.' );
$saved = CBIA_Connectivity::invoke( 'rest', 'external-article-save', $request );
if ( is_wp_error( $saved ) ) {
    WP_CLI::log( $saved->get_error_message() );
}
r1_pass( ! is_wp_error( $saved ) && $saved['post_status'] === 'draft', 'External content becomes a real WordPress draft.' );
$id = $saved['post_id'];
r1_pass( get_post_field( 'post_content', $id, 'raw' ) === $html && get_post_field( 'post_excerpt', $id, 'raw' ) === $article['excerpt'] && get_post_meta( $id, '_yoast_wpseo_title', true ) === $article['seo_title'], 'External body, independent SEO title and excerpt persist.' );
$duplicate = CBIA_Connectivity::invoke( 'royal', 'external-article-save', $request );
r1_pass( is_wp_error( $duplicate ) && $duplicate->get_error_code() === 'cbia_connectivity_duplicate_request', 'A replay cannot create a second article in another transport.' );
$next = array_replace( $request, array( 'title' => 'Updated ' . $article['title'], 'post_id' => $id, 'expected_revision' => $saved['revision'], 'idempotency_key' => wp_generate_uuid4() ) );
wp_update_post( array( 'ID' => $id, 'post_title' => 'Manual concurrent update ' . wp_generate_uuid4() ) );
$stale = CBIA_Connectivity::invoke( 'rest', 'external-article-save', $next );
r1_pass( is_wp_error( $stale ) && $stale->get_error_code() === 'cbia_connectivity_article_revision_changed' && get_the_title( $id ) !== $next['title'], 'An outdated revision cannot overwrite a human edit.' );
$config['publish']['rest'] = true;
update_option( CBIA_Connectivity::OPTION, $config, false );
$bad = CBIA_Connectivity::invoke( 'rest', 'external-article-save', array_replace( $request, array(
    'idempotency_key' => wp_generate_uuid4(),
    'title' => 'Incomplete fixture ' . wp_generate_uuid4(), 'post_status' => 'publish', 'content_html' => '<p>An interrupted statement...</p>',
) ) );
r1_pass( ! is_wp_error( $bad ) && $bad['post_status'] === 'draft' && ! $bad['quality']['valid'], 'An incomplete article is preserved as a draft with diagnostics.' );

$date = wp_date( 'Y-m-d\TH:i', time() + 2 * DAY_IN_SECONDS );
$future = CBIA_Connectivity::invoke( 'rest', 'external-article-save', array_replace( $request, array(
    'idempotency_key' => wp_generate_uuid4(),
    'title' => 'Scheduled fixture ' . wp_generate_uuid4(), 'post_status' => 'future', 'post_date_local' => $date,
) ) );
r1_pass( ! is_wp_error( $future ) && $future['post_status'] === 'future', 'A confirmed valid article can be scheduled in the site timezone.' );

$image = imagecreatetruecolor( 1200, 675 );
mt_srand( 642 );
for ( $y = 0; $y < 675; ++$y ) {
    for ( $x = 0; $x < 1200; ++$x ) {
        $noise = mt_rand( 0, 63 );
        imagesetpixel( $image, $x, $y, ( ( $x % 128 + $noise ) << 16 ) | ( ( $y % 128 + $noise ) << 8 ) | ( 120 + $noise ) );
    }
}
ob_start();
imagepng( $image );
$png = ob_get_clean();
$upload = wp_upload_bits( 'editorial-original-' . wp_generate_uuid4() . '.png', null, $png );
$media_id = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'Synthetic fixture', 'guid' => $upload['url'] ), $upload['file'], 0, true );
r1_pass( ! is_wp_error( $media_id ) && is_file( $upload['file'] ), 'A disposable original exists for media optimization.' );
$estimate = CBIA_Image_Repair::optimize( $media_id, true );
r1_pass( ! is_wp_error( $estimate ) && $estimate['dry_run'] && ! $estimate['optimized_id'], 'Optimization dry run creates no attachment.' );
$copy = CBIA_Image_Repair::optimize( $media_id, false );
r1_pass( ! is_wp_error( $copy ) && is_readable( $upload['file'] ), 'Optimization retains the original.' );
if ( wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
    r1_pass( $copy['optimized_id'] && $copy['saved_bytes'] > 0, 'The textured image is actually converted to a smaller WebP attachment.' );
    $mime = get_post_mime_type( $copy['optimized_id'] );
    $details = wp_get_attachment_metadata( $copy['optimized_id'] );
    r1_pass( $mime === 'image/webp' && $details['width'] === 1200 && $details['height'] === 675 && is_readable( get_attached_file( $copy['optimized_id'] ) ), 'WebP copy preserves dimensions, metadata and the source.' );
    $repeat = CBIA_Image_Repair::optimize( $media_id, false );
    r1_pass( ! is_wp_error( $repeat ) && $repeat['optimized_id'] === $copy['optimized_id'], 'Repeated optimization reuses the verified copy.' );
}
r1_pass( $network === 0, 'External content and local media triggered zero provider calls.' );
