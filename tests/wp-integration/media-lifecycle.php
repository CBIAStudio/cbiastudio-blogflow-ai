<?php
/**
 * Run with wp eval-file on an isolated loopback WordPress installation.
 * Uses synthetic PNGs only and blocks outgoing requests.
 */

if ( wp_get_environment_type() !== 'local' || wp_parse_url( home_url(), PHP_URL_HOST ) !== '127.0.0.1' ) {
    throw new RuntimeException( 'Disposable local WordPress required.' );
}

function cbia_media_test_assert( $condition, string $message ): void {
    if ( ! $condition ) {
        WP_CLI::error( $message );
    }
    WP_CLI::log( 'PASS ' . $message );
}

function cbia_media_test_upload( bool $register = true ): array {
    $bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jpKcAAAAASUVORK5CYII=' );
    $file = wp_upload_bits( 'synthetic-blogflow-' . wp_generate_uuid4() . '.png', null, $bytes );
    if ( $file['error'] ) {
        WP_CLI::error( $file['error'] );
    }
    $file['id'] = $register ? wp_insert_attachment( array(
        'post_title' => wp_basename( $file['file'] ),
        'post_mime_type' => 'image/png',
        'guid' => $file['url'],
    ), $file['file'], 0, true ) : 0;
    return $file;
}

function cbia_media_test_post( string $html, string $type = 'post', string $status = 'draft' ): int {
    $id = wp_insert_post( wp_slash( array( 'post_title' => 'Synthetic BlogFlow ' . wp_generate_uuid4(), 'post_content' => $html, 'post_type' => $type, 'post_status' => $status ) ), true );
    if ( is_wp_error( $id ) ) {
        WP_CLI::error( $id->get_error_message() );
    }
    return $id;
}

$users = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
$admin = (int) $users[0]->ID;
wp_set_current_user( $admin );
$provider_calls = 0;
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( &$provider_calls ) {
    if ( in_array( wp_parse_url( $url, PHP_URL_HOST ), array( 'api.openai.com', 'api.deepseek.com', 'api.anthropic.com', 'generativelanguage.googleapis.com' ), true ) ) {
        ++$provider_calls;
    }
    return new WP_Error( 'cbia_lab_http_only', 'Outgoing HTTP is blocked in this test.' );
}, 0, 3 );

$service = new CBIA_Article_Preview_Service();
$preview_call = static function ( string $method, ...$args ) use ( $service ) {
    return ( new ReflectionMethod( $service, $method ) )->invoke( $service, ...$args );
};
$image_tag = static function ( array $image ): string {
    return sprintf( '<img src="%s" class="wp-image-%d cbia-banner" alt="Synthetic">', esc_url( $image['url'] ), $image['id'] );
};

foreach ( array( 'draft', 'publish', 'future' ) as $status ) {
    $featured = cbia_media_test_upload();
    $inline = cbia_media_test_upload();
    $unused = cbia_media_test_upload();
    $html = '<p>Article text.</p>' . $image_tag( $inline );
    $post_id = cbia_media_test_post( $html );
    update_post_meta( $post_id, '_cbia_preview_draft', '1' );
    $preview_call( 'remember_preview_media', $admin, array( $featured['id'], $inline['id'], $unused['id'] ) );
    $token = $preview_call( 'store_preview_payload', $admin, array(
        'post_id' => $post_id, 'title' => get_the_title( $post_id ), 'html' => $html, 'featured_attach_id' => $featured['id'],
    ) );
    update_post_meta( $post_id, '_cbia_preview_token', $token );
    $result = $service->create_post_from_token( $token, array( 'post_status' => $status, 'post_date_local' => wp_date( 'Y-m-d H:i', time() + DAY_IN_SECONDS ) ) );
    cbia_media_test_assert( ! is_wp_error( $result ) && $result['post_id'] === $post_id && get_post_status( $post_id ) === $status, "Preview saves as {$status}" );
    // This is the first media operation of generate(), before any provider request.
    $preview_call( 'cleanup_previous_preview_media', $admin );
    $preview_call( 'remember_preview_media', $admin, array( cbia_media_test_upload()['id'] ) );
    cbia_media_test_assert( get_post_thumbnail_id( $post_id ) === $featured['id'] && is_file( $featured['file'] ) && is_file( $inline['file'] ), "Next preview preserves featured and inline files after {$status}" );
    cbia_media_test_assert( wp_get_post_parent_id( $featured['id'] ) === $post_id && wp_get_post_parent_id( $inline['id'] ) === $post_id
        && get_post_meta( $inline['id'], '_cbia_keep_preview_media', true ) === '1', "Preview promotes both referenced attachments for {$status}" );
    cbia_media_test_assert( is_file( $unused['file'] ) && ! wp_get_post_parent_id( $unused['id'] ), 'Unused temporary file stays in the library without being attached to the article' );
}

$shared = cbia_media_test_upload();
$holder = cbia_media_test_post( $image_tag( $shared ) );
$page = cbia_media_test_post( '<div class="cbia-related-card">' . $image_tag( $shared ) . '</div>', 'page' );
$block = cbia_media_test_post( '<!-- wp:image ' . wp_json_encode( array( 'id' => $shared['id'] ) ) . ' /-->', 'wp_block' );
set_post_thumbnail( $page, $shared['id'] );
update_post_meta( $page, '_yoast_wpseo_opengraph-image', $shared['url'] );
update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( array( 'background_image' => array( 'id' => $shared['id'], 'url' => $shared['url'] ) ) ) ) );
wp_update_post( array( 'ID' => $shared['id'], 'post_parent' => $holder ) );
update_post_meta( $holder, '_cbia_preview_draft', '1' );
$preview_call( 'remember_preview_media', $admin, array( $shared['id'] ) );
$token = $preview_call( 'store_preview_payload', $admin, array( 'post_id' => $holder ) );
update_post_meta( $holder, '_cbia_preview_token', $token );
$service->cancel_preview( $token );
$preview_call( 'cleanup_previous_preview_media', $admin );
cbia_media_test_assert( is_file( $shared['file'] ) && get_post( $shared['id'] ) && get_post_thumbnail_id( $page ) === $shared['id'] && get_post( $block ), 'Cancelling a preview preserves related-card, featured, page, synced-block and metadata references' );

$composer_image = cbia_media_test_upload();
$preview_call( 'remember_preview_media', $admin, array( $composer_image['id'] ) );
$composer = cbia_ai_composer_apply_full_post( array(
    'title' => 'Synthetic Composer ' . wp_generate_uuid4(),
    'content_html' => '<p>Composer body.</p>',
    'featured_attach_id' => $composer_image['id'],
), false );
cbia_media_test_assert( ! is_wp_error( $composer ) && ! empty( $composer['post_id'] ), 'Composer saves an article' );
$preview_call( 'cleanup_previous_preview_media', $admin );
cbia_media_test_assert( is_file( $composer_image['file'] ) && wp_get_post_parent_id( $composer_image['id'] ) === $composer['post_id'], 'Composer image survives preview cleanup and has the article as its parent' );

$bad = cbia_media_test_upload();
$missing_url = preg_replace( '/\.png$/', '-missing.png', $bad['url'] );
$bad_id = 2147483647;
$bad_markup = '<!-- wp:image ' . wp_json_encode( array( 'id' => $bad_id, 'sizeSlug' => 'large' ) ) . ' -->'
    . '<figure class="wp-block-image size-large"><img src="' . esc_url( $missing_url ) . '" alt="Keep caption" class="wp-image-' . $bad_id . '"/><figcaption>Caption intact.</figcaption></figure><!-- /wp:image -->';
$healthy = cbia_media_test_upload();
$standalone = cbia_media_test_upload( false );
$good_markup = $image_tag( $healthy );
$no_record_markup = '<img src="' . esc_url( $standalone['url'] ) . '">';
$missing_file_markup = '<img src="' . esc_url( $missing_url ) . '">';
$external_markup = '<img src="https://example.invalid/photo.png?secret=fixture">';
$content = '<p>Keep every paragraph.</p>' . $bad_markup . $good_markup . $no_record_markup . $missing_file_markup . $external_markup;
$post_id = cbia_media_test_post( $content, 'page' );
update_post_meta( $post_id, '_thumbnail_id', $bad_id );
update_post_meta( $post_id, '_yoast_wpseo_twitter-image', $missing_url );
$audit = CBIA_Image_Repair::audit( $post_id );
cbia_media_test_assert( ! is_wp_error( $audit ) && $audit['external_unverified'] === 1 && count( $audit['findings'] ) === 5, 'Audits block and HTML as one slot, plus featured, SEO metadata, missing file and file without attachment' );
$broken = $audit['findings'][0];
cbia_media_test_assert( $broken['status'] === 'attachment_missing' && $broken['attachment_id'] === $bad_id, 'Audit reports dangling attachment ID' );
$result = CBIA_Image_Repair::repair( $post_id, $broken['slot_hash'], $healthy['id'] );
cbia_media_test_assert( ! is_wp_error( $result ), 'Repairs selected image from existing Media Library' );
$repaired = get_post_field( 'post_content', $post_id, 'raw' );
$blocks = parse_blocks( $repaired );
cbia_media_test_assert( $blocks[1]['attrs']['id'] === $healthy['id'] && $blocks[1]['attrs']['sizeSlug'] === 'large'
    && substr_count( $repaired, esc_url( $healthy['url'] ) ) === 2 && str_contains( $repaired, 'Caption intact.' )
    && str_contains( $repaired, '<p>Keep every paragraph.</p>' ) && str_contains( $repaired, $good_markup . $no_record_markup . $missing_file_markup . $external_markup ),
    'Updates Gutenberg ID and markup while preserving other slots, caption, block options and article text' );
$retry = CBIA_Image_Repair::repair( $post_id, $broken['slot_hash'], $healthy['id'] );
cbia_media_test_assert( is_wp_error( $retry ) && $retry->get_error_code() === 'cbia_image_reference_changed', 'Rejects stale slot without editing the article twice' );

$audit = CBIA_Image_Repair::audit( $post_id );
$record = array_values( array_filter( $audit['findings'], static fn( $row ) => $row['status'] === 'reference_without_attachment' ) )[0];
$restored = CBIA_Image_Repair::repair( $post_id, $record['slot_hash'], 0 );
if ( is_wp_error( $restored ) ) {
    WP_CLI::log( $restored->get_error_code() . ' ' . $restored->get_error_message() );
}
cbia_media_test_assert( ! is_wp_error( $restored ) && wp_attachment_is_image( $restored['replacement_id'] ) && is_file( $standalone['file'] )
    && attachment_url_to_postid( $standalone['url'] ) === $restored['replacement_id'], 'Recovers a surviving original by recreating its missing attachment' );
$audit = CBIA_Image_Repair::audit( $post_id );
$meta = array_values( array_filter( $audit['findings'], static fn( $row ) => $row['location'] === 'metadata' ) )[0];
$before_meta = get_post_field( 'post_content', $post_id, 'raw' );
$result = CBIA_Image_Repair::repair( $post_id, $meta['slot_hash'], $healthy['id'] );
cbia_media_test_assert( ! is_wp_error( $result ) && get_post_meta( $post_id, '_yoast_wpseo_twitter-image', true ) === $healthy['url']
    && get_post_field( 'post_content', $post_id, 'raw' ) === $before_meta, 'Repairs a single metadata reference without rewriting post content' );

CBIA_Connectivity_Journal::install();
$config = CBIA_Connectivity::config();
$config['channels'] = array_fill_keys( CBIA_Connectivity::CHANNELS, true );
$config['readonly'] = array_fill_keys( CBIA_Connectivity::CHANNELS, true );
$config['grants']['image-audit'] = array( $admin );
$config['grants']['image-repair'] = array( $admin );
update_option( CBIA_Connectivity::OPTION, $config, false );
$request = array( 'post_id' => $post_id );
$transport = CBIA_Connectivity::invoke( 'rest', 'image-audit', $request );
cbia_media_test_assert( ! is_wp_error( $transport ) && count( $transport['findings'] ) === 2, 'Read-only Connectivity can discover and run the image audit' );
$featured = array_values( array_filter( $transport['findings'], static fn( $row ) => $row['location'] === 'featured' ) )[0];
$request += array( 'slot_hash' => $featured['slot_hash'], 'replacement_id' => $healthy['id'], 'confirmed' => true, 'idempotency_key' => wp_generate_uuid4() );
cbia_media_test_assert( is_wp_error( CBIA_Connectivity::invoke( 'rest', 'image-repair', $request ) ), 'Read-only Connectivity refuses repairs' );
$config['readonly'] = array_fill_keys( CBIA_Connectivity::CHANNELS, false );
update_option( CBIA_Connectivity::OPTION, $config, false );
$result = CBIA_Connectivity::invoke( 'rest', 'image-repair', $request );
cbia_media_test_assert( ! is_wp_error( $result ) && get_post_thumbnail_id( $post_id ) === $healthy['id'], 'Authorized and confirmed Connectivity repairs the featured image' );
$retry = CBIA_Connectivity::invoke( 'royal', 'image-repair', $request );
cbia_media_test_assert( is_wp_error( $retry ) && $retry->get_error_code() === 'cbia_connectivity_duplicate_request', 'Duplicate repair is blocked across transports' );
wp_set_current_user( 0 );
cbia_media_test_assert( is_wp_error( CBIA_Image_Repair::repair( $post_id, $broken['slot_hash'], $healthy['id'] ) ), 'Unauthenticated user cannot repair a post' );
wp_set_current_user( $admin );

$for_deletion = cbia_media_test_upload();
wp_delete_attachment( $for_deletion['id'], true );
$log = wp_json_encode( get_option( 'cbia_activity_log' ) );
cbia_media_test_assert( str_contains( $log, 'attachment_deleted attachment_id=' . $for_deletion['id'] . ' reason=wordpress_attachment_deletion utc=' ), 'Native deletion of a disposable image is audited with reason, ID and UTC timestamp' );
cbia_media_test_assert( $provider_calls === 0, 'Image operations made no requests to AI providers' );

// Re-enter the real preview entry point with the saved images in the legacy ledger.
$legacy = cbia_media_test_upload();
$legacy_html = '<p>Saved fixture.</p>' . $image_tag( $legacy );
$original_id = cbia_media_test_post( $legacy_html );
set_post_thumbnail( $original_id, $legacy['id'] );
update_user_meta( $admin, CBIA_Media_Lifecycle::LEDGER, array( $legacy['id'] ) );
$GLOBALS['cbia_runtime_settings_overrides'] = array( 'text_provider' => 'openai' );
cbia_save_provider_api_key( 'openai', 'sk-proj-' . str_repeat( 'MediaLabFixture', 8 ) );
$mock_html = '';
for ( $section = 1; $section <= 7; ++$section ) {
    $sentence = 'A media reference in WordPress identifies an image stored in the media library. Shared attachments can appear in unrelated articles, pages, synced blocks, and social metadata. Editors can safely repair an individual image reference by choosing a replacement.';
    $mock_html .= '<h2>Preserve media ' . $section . '</h2><p>' . str_repeat( $sentence . ' ', 4 ) . '</p>';
}
add_filter( 'pre_http_request', static function ( $response, $request, $url ) use ( $mock_html ) {
    if ( wp_parse_url( $url, PHP_URL_HOST ) !== 'api.openai.com' ) {
        return $response;
    }
    $body = array(
        'id' => 'synthetic-preview', 'object' => 'response', 'status' => 'completed', 'model' => 'gpt-5.6-luna',
        'output' => array( array( 'type' => 'message', 'role' => 'assistant', 'content' => array( array( 'type' => 'output_text', 'text' => $mock_html ) ) ) ),
        'usage' => array( 'input_tokens' => 10, 'output_tokens' => 20, 'total_tokens' => 30 ),
        'data' => array( array( 'id' => 'gpt-5.6-luna' ) ),
    );
    return array( 'headers' => array( 'content-type' => 'application/json' ), 'body' => wp_json_encode( $body ), 'response' => array( 'code' => 200 ), 'cookies' => array() );
}, 20, 3 );
$next = $service->generate( array( 'title' => 'Synthetic subsequent preview ' . wp_generate_uuid4(), 'post_length_variant' => 'short', 'skip_images' => true, 'ignore_stop' => true ) );
if ( is_wp_error( $next ) ) {
    WP_CLI::log( $next->get_error_code() . ' ' . $next->get_error_message() );
}
cbia_media_test_assert( ! is_wp_error( $next ) && ! empty( $next['preview_token'] ) && $provider_calls > 0, 'The real generation entry point completes with a simulated provider' );
cbia_media_test_assert( is_file( $legacy['file'] ) && get_post_thumbnail_id( $original_id ) === $legacy['id'] && get_post_field( 'post_content', $original_id, 'raw' ) === $legacy_html, 'Generating another preview preserves a previously saved article and every image reference' );
