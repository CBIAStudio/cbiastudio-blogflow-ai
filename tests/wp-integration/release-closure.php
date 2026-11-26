<?php
if ( wp_get_environment_type() !== 'local' || wp_parse_url( home_url(), PHP_URL_HOST ) !== '127.0.0.1' ) {
    throw new RuntimeException( 'An isolated loopback WordPress installation is required.' );
}

function cbia_closure_pass( $pass, string $label ): void {
    if ( ! $pass ) {
        WP_CLI::error( $label );
    }
    WP_CLI::log( 'PASS ' . $label );
}

function cbia_closure_upload(): int {
    $image = imagecreatetruecolor( 960, 540 );
    mt_srand( 7 );
    for ( $y = 0; $y < 540; ++$y ) {
        for ( $x = 0; $x < 960; ++$x ) {
            $n = mt_rand( 0, 47 );
            imagesetpixel( $image, $x, $y, ( ( $x % 125 + $n ) << 16 ) | ( ( $y % 125 + $n ) << 8 ) | ( 78 + $n ) );
        }
    }
    ob_start();
    imagepng( $image );
    list( $id ) = cbia_upload_image_to_media( ob_get_clean(), 'Synthetic release closure', 'fixture', 'Original caption', array( 'mime' => 'image/png' ) );
    return (int) $id;
}

$administrator = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $administrator->ID );
// Yoast disables persistent indexables by default on local and staging environments.
add_filter( 'Yoast\WP\SEO\should_index_indexables', '__return_true' );
$calls = 0;
add_filter( 'pre_http_request', static function ( $value, $parameters, $url ) use ( &$calls ) {
    if ( preg_match( '~api\.openai|generativelanguage\.googleapis|api\.anthropic|api\.deepseek~i', $url ) ) {
        ++$calls;
    }
    return new WP_Error( 'cbia_lab_no_external_http', 'Outbound HTTP blocked in the fixture.' );
}, PHP_INT_MAX, 3 );

if ( ( $args[0] ?? '' ) === 'publish-agent-fixtures' ) {
    global $wpdb;
    $jobs = json_decode( file_get_contents( $args[1] ), true, 8, JSON_THROW_ON_ERROR );
    foreach ( $jobs as $job ) {
        $id = (int) $job['post_id'];
        $post = get_post( $id );
        cbia_closure_pass( $post && $post->post_title === $job['title'] && $post->post_status === 'future' && wp_next_scheduled( 'publish_future_post', array( $id ) ), 'Confirmed the real publication event for ' . $job['channel'] . '.' );
        $due = gmdate( 'Y-m-d H:i:s', time() - 120 );
        $wpdb->update( $wpdb->posts, array( 'post_date' => get_date_from_gmt( $due ), 'post_date_gmt' => $due ), array( 'ID' => $id ) );
        clean_post_cache( $id );
        do_action( 'publish_future_post', $id );
        cbia_closure_pass( get_post_status( $id ) === 'publish' && get_post_thumbnail_id( $id ) === $job['media_id'] && get_post_meta( $id, '_yoast_wpseo_title', true ) === $job['seo_title'], 'Cron preserved media and the independent SEO title for ' . $job['channel'] . '.' );
        if ( ! empty( $job['plan_uuid'] ) ) {
            $plan = CBIA_Editorial_Plan::get( $job['plan_uuid'] );
            cbia_closure_pass( (int) ( $plan['post_id'] ?? 0 ) === $id && $plan['status'] === 'published', 'Cron synchronized the Editorial plan for ' . $job['channel'] . '.' );
        }
    }
    cbia_closure_pass( $calls === 0, 'Scheduled publication made zero requests to AI providers.' );
    return;
}

$requests = array();
$source_result = CBIA_Source_Check::check( array(
    'https://public.example/ok?secret=test',
    'https://public.example/redirect',
    'https://public.example/missing',
    'https://public.example/limited',
    'https://public.example/timeout',
    'https://private.example/',
    'https://shared.example/',
    'https://user:password@public.example/',
    'https://public.example:8443/',
), static function ( $host ) {
    return match ( $host ) {
        'public.example' => array( '1.1.1.1' ),
        'shared.example' => array( '100.64.0.1' ),
        default => array( '127.0.0.1', '1.1.1.1' ),
    };
}, static function ( $url, $host, $ip ) use ( &$requests ) {
    $requests[] = array( $url, $host, $ip );
    return array( '/ok' => 200, '/redirect' => 302, '/missing' => 404, '/limited' => 429 )[ wp_parse_url( $url, PHP_URL_PATH ) ] ?? 0;
} );
cbia_closure_pass( array_column( $source_result, 'status' ) === array( 'reachable', 'redirect_requires_review', 'missing', 'verification_unavailable', 'transport_error', 'blocked_destination', 'blocked_destination', 'invalid_url', 'invalid_url' ), 'Public HTTPS checks classify failures, reject invalid and nonpublic destinations, and never follow redirects.' );
cbia_closure_pass( count( $requests ) === 5 && $requests[0] === array( 'https://public.example/ok', 'public.example', '1.1.1.1' ), 'The checker strips the query and pins the validated IP.' );

$original = cbia_closure_upload();
$before = CBIA_Image_Repair::optimize( $original, true );
$result = CBIA_Image_Repair::optimize( $original, false );
$copy = (int) ( $result['optimized_id'] ?? 0 );
cbia_closure_pass( $copy && $before['saved_bytes'] > 0 && $result['saved_bytes'] === $before['saved_bytes'] && get_post_mime_type( $copy ) === 'image/webp', 'Actual WebP copy matches the optimization estimate.' );
$old_url = wp_get_attachment_url( $original );
$new_url = wp_get_attachment_url( $copy );
$posts = array();
for ( $i = 1; $i <= 15; ++$i ) {
    $label = 'Historical fixture ' . $i . ' ' . wp_generate_uuid4();
    $markup = '<p>Keep this independent paragraph.</p><img src="' . esc_url( $old_url ) . '" alt="Lab illustration" class="wp-image-' . $original . '">';
    $id = wp_insert_post( wp_slash( array( 'post_title' => $label, 'post_status' => 'publish', 'post_content' => $markup ) ), true );
    if ( is_wp_error( $id ) ) {
        WP_CLI::error( $id->get_error_message() );
    }
    set_post_thumbnail( $id, $original );
    $posts[] = $id;
}
foreach ( $posts as $id ) {
    $audit = CBIA_Image_Repair::audit( $id );
    $swap = CBIA_Image_Repair::swap_optimized_copy( $id, $original, false );
    if ( is_wp_error( $audit ) || is_wp_error( $swap ) || ! $swap['changed'] || get_post_thumbnail_id( $id ) !== $copy || ! str_contains( get_post_field( 'post_content', $id, 'raw' ), $new_url ) ) {
        WP_CLI::error( 'Unexpected result for historical article.' );
    }
}
cbia_closure_pass( is_file( get_attached_file( $original ) ) && is_file( get_attached_file( $copy ) ), 'Fifteen audited articles switched to the verified shared copy while both files survived.' );
wp_update_post( wp_slash( array( 'ID' => $posts[0], 'post_content' => get_post_field( 'post_content', $posts[0], 'raw' ) . '<p>New manual edit.</p>' ) ) );
foreach ( $posts as $id ) {
    $swap = CBIA_Image_Repair::swap_optimized_copy( $id, $original, true );
    if ( is_wp_error( $swap ) || ! $swap['changed'] || get_post_thumbnail_id( $id ) !== $original ) {
        WP_CLI::error( 'Unexpected rollback on historical article.' );
    }
}
cbia_closure_pass( str_contains( get_post_field( 'post_content', $posts[0], 'raw' ), 'New manual edit.' ) && is_file( get_attached_file( $copy ) ), 'Individual and batch rollback preserve newer manual content and the optimized file.' );

$html = '<!-- wp:image {"id":' . $original . '} --><figure><img src="' . esc_url( $new_url ) . '" data-src="' . esc_url( $old_url ) . '" data-cbia-attach="' . $original . '" class="wp-image-' . $original . '" alt="Externally improved ALT"><figcaption>Retain the caption.</figcaption></figure><!-- /wp:image --><p>New manual content.</p>';
$scheduled = wp_insert_post( wp_slash( array( 'post_title' => 'Scheduled closure ' . wp_generate_uuid4(), 'post_content' => $html, 'post_status' => 'draft' ) ), true );
set_post_thumbnail( $scheduled, $copy );
cbia_set_post_image_descs( $scheduled, array( 'featured' => array( 'attach_id' => $original, 'desc' => 'Original editorial brief' ), 'internal' => array( array( 'attach_id' => $original, 'desc' => 'Keep this prompt' ) ) ) );
update_post_meta( $scheduled, '_yoast_wpseo_opengraph-image-id', (string) $original );
update_post_meta( $scheduled, '_yoast_wpseo_opengraph-image', $old_url );
update_post_meta( $scheduled, 'rank_math_facebook_image_id', $original );
update_post_meta( $scheduled, '_yoast_wpseo_twitter-image-id', (string) $copy );
update_post_meta( $scheduled, '_cbia_pending_images', '1' );
update_post_meta( $scheduled, '_cbia_pending_images_list', wp_json_encode( array( array( 'desc' => 'Externally filled', 'status' => 'pending' ) ) ) );
update_post_meta( $scheduled, '_cbia_created', '1' );
update_post_meta( $scheduled, '_cbia_ai_composer_snapshot', array( 'final_html' => str_replace( $new_url, $old_url, $html ), 'featured_attach_id' => $original, 'featured' => array( 'attach_id' => $original, 'url' => $old_url ), 'internal_images' => array( array( 'attach_id' => $original, 'url' => $old_url, 'prompt' => 'Keep this prompt' ) ) ) );
$reconciled = CBIA_Image_Repair::reconcile( $scheduled );
$final = get_post_field( 'post_content', $scheduled, 'raw' );
$blocks = parse_blocks( $final );
$stored = cbia_get_post_image_descs( $scheduled );
$snapshot = get_post_meta( $scheduled, '_cbia_ai_composer_snapshot', true );
cbia_closure_pass( ! is_wp_error( $reconciled ) && $blocks[0]['attrs']['id'] === $copy && str_contains( $final, 'data-cbia-attach="' . $copy . '"' ) && str_contains( $final, 'Externally improved ALT' ) && str_contains( $final, 'Retain the caption.' ), 'External edit reconciles Gutenberg and HTML while preserving manual ALT and caption.' );
cbia_closure_pass( $stored['internal'][0]['attach_id'] === $copy && $stored['internal'][0]['desc'] === 'Keep this prompt' && $snapshot['featured_attach_id'] === $copy && str_contains( $snapshot['final_html'], $new_url ), 'Composer and image descriptions reconcile without losing instructions.' );
cbia_closure_pass( (int) get_post_meta( $scheduled, '_yoast_wpseo_opengraph-image-id', true ) === $copy && (int) get_post_meta( $scheduled, 'rank_math_facebook_image_id', true ) === $copy && (int) get_post_meta( $scheduled, '_yoast_wpseo_twitter-image-id', true ) === $copy, 'Stale shared social images are synchronized and an already-correct override survives.' );
cbia_closure_pass( get_post_meta( $scheduled, '_cbia_pending_images', true ) === '0' && cbia_fill_pending_images_for_post( $scheduled ) === 0 && $calls === 0, 'Pending-image processing does not regenerate externally repaired slots.' );

$future = gmdate( 'Y-m-d H:i:s', time() + 300 );
wp_update_post( array( 'ID' => $scheduled, 'post_status' => 'future', 'post_date' => get_date_from_gmt( $future ), 'post_date_gmt' => $future, 'edit_date' => true ) );
cbia_closure_pass( get_post_status( $scheduled ) === 'future' && wp_next_scheduled( 'publish_future_post', array( $scheduled ) ), 'WordPress schedules the article and registers the publication event.' );
// Move only this temporary fixture to a due date so the real cron callback can run immediately.
global $wpdb;
$due = gmdate( 'Y-m-d H:i:s', time() - 120 );
$wpdb->update( $wpdb->posts, array( 'post_date' => get_date_from_gmt( $due ), 'post_date_gmt' => $due ), array( 'ID' => $scheduled ) );
clean_post_cache( $scheduled );
do_action( 'publish_future_post', $scheduled );
cbia_closure_pass( get_post_status( $scheduled ) === 'publish' && get_post_thumbnail_id( $scheduled ) === $copy && get_post_field( 'post_content', $scheduled, 'raw' ) === $final && $calls === 0, 'The scheduled cron callback publishes without changing the media or calling providers.' );
if ( function_exists( 'YoastSEO' ) ) {
    $seo_title = 'Closure search title';
    update_post_meta( $scheduled, '_yoast_wpseo_title', $seo_title );
    cbia_closure_pass( cbia_yoast_try_reindex_post( $scheduled ), 'Yoast reindexes the selected article.' );
    $repository = YoastSEO()->classes->get( \Yoast\WP\SEO\Repositories\Indexable_Repository::class );
    $index = $repository->find_by_id_and_type( $scheduled, 'post', false );
    cbia_closure_pass( $index && $index->title === $seo_title, 'The Yoast indexable uses the independent title after publication.' );
}
$fixture = array( 'published' => $scheduled, 'articles' => $posts, 'original' => $original, 'optimized' => $copy, 'original_url' => $old_url, 'optimized_url' => $new_url, 'saved_bytes' => $result['saved_bytes'] );
echo 'FIXTURE ' . wp_json_encode( $fixture ) . PHP_EOL;

if ( ! empty( $args[0] ) ) {
    if ( class_exists( 'CBIA_Editorial_Settings' ) && class_exists( 'CBIA_Pro_License_Store' ) ) {
        ( new CBIA_Pro_License_Store() )->update( array( 'license_key' => 'SYNTHETIC-CLOSURE-LAB', 'instance_id' => 'closure-local-only', 'license_status' => 'active', 'last_validated_at' => time() ) );
        CBIA_Editorial_Settings::update( array( 'enabled' => 1, 'module_mode' => 'recommended' ) );
        CBIA_Editorial_Settings::flush();
        cbia_closure_pass( CBIA_Editorial_Settings::module_active( 'plan' ) && ! CBIA_Editorial_Settings::license_blocked(), 'The plan is enabled with a synthetic local license.' );
        CBIA_Editorial_Schema::migrate();
    }
    $config = CBIA_Connectivity::config();
    foreach ( array( 'external-article-context', 'external-article-validate', 'external-article-save', 'external-source-check', 'post-find', 'post-read', 'title-check', 'schedule-get', 'image-audit', 'image-copy-swap', 'editorial-links', 'editorial-link-propose', 'editorial-link-apply', 'editorial-link-undo', 'editorial-plan', 'editorial-inventory-status' ) as $operation ) {
        $config['grants'][$operation] = array( (int) $administrator->ID );
    }
    $config['channels'] = $config['publish'] = array_fill_keys( CBIA_Connectivity::CHANNELS, true );
    $config['readonly'] = $config['paid'] = array_fill_keys( CBIA_Connectivity::CHANNELS, false );
    CBIA_Connectivity_Journal::install();
    update_option( CBIA_Connectivity::OPTION, $config, false );
    $category = wp_insert_term( 'Synthetic Editorial ' . wp_generate_uuid4(), 'category' );
    $service = wp_insert_post( array( 'post_title' => 'Staging photography service', 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '<p>Synthetic service for the release test.</p>' ), true );
    $fixture['category'] = (int) $category['term_id'];
    $fixture['service_url'] = get_permalink( $service );
    if ( class_exists( 'CBIA_Editorial_Inventory' ) ) {
        foreach ( array( 'REST' => 'Clean lenses', 'MCP Adapter' => 'Test camera batteries', 'Royal MCP' => 'Label memory cards' ) as $channel => $topic ) {
            $title = $topic . ' ' . str_replace( '-', ' ', wp_generate_uuid4() );
            $plan = CBIA_Editorial_Plan::add( array( 'title' => $title, 'lang' => 'en' ) );
            cbia_closure_pass( ! empty( $plan['item']['uuid'] ), 'Seeded a separate plan item for ' . $channel . ( ! empty( $plan['error'] ) ? ' (' . $plan['error'] . ')' : '' ) . '.' );
            $fixture['plan'][ $channel ] = array( 'uuid' => $plan['item']['uuid'], 'title' => $title );
        }
        $solar = '<h2>Residential solar energy</h2><p>The residential solar energy guide explains photovoltaic systems and panel installation. Residential solar energy can improve home energy efficiency.</p><h2>Solar installations</h2><p>Review photovoltaic systems and panel installation before selecting equipment.</p>';
        $target = wp_insert_post( array( 'post_title' => 'Residential solar energy', 'post_status' => 'publish', 'post_content' => $solar ), true );
        $first = $posts[0];
        wp_update_post( wp_slash( array( 'ID' => $first, 'post_title' => 'Residential solar energy walkthrough', 'post_content' => $solar ) ) );
        cbia_closure_pass( CBIA_Editorial_Inventory::index_post( $target ) && CBIA_Editorial_Inventory::index_post( $first ), 'Editorial inventory indexes the historical article and published destination.' );
        $similar = CBIA_Editorial_Inventory::find_similar( 'Residential solar energy guide', array( 'min_score' => 0.3, 'skip_plan' => true ) );
        cbia_closure_pass( in_array( $target, array_column( $similar, 'id' ), true ) && get_post_status( $first ) === 'publish', 'Local semantic overlap provides suggestions without modifying either article.' );
        $proposed = CBIA_Connectivity::invoke( 'rest', 'editorial-link-propose', array( 'post_ids' => array( $first ), 'target_id' => $target, 'format' => 'text', 'idempotency_key' => wp_generate_uuid4() ) );
        $change = $proposed['posts'][0]['proposal'] ?? array();
        cbia_closure_pass( ! is_wp_error( $proposed ) && ! empty( $change['items'] ) && (int) $change['items'][0]['target_id'] === $target, 'Historical content gets an incoming proposal for the selected published destination.' );
        $stored_before = get_post_field( 'post_content', $first, 'raw' );
        $item = $change['items'][0];
        $applied = CBIA_Connectivity::invoke( 'rest', 'editorial-link-apply', array( 'items' => array( array( 'uuid' => $change['uuid'], 'indexes' => array( $item['index'] ) ) ), 'confirmed' => true, 'idempotency_key' => wp_generate_uuid4() ) );
        cbia_closure_pass( ! is_wp_error( $applied ) && $applied['applied'] === 1 && str_contains( get_post_field( 'post_content', $first, 'raw' ), get_permalink( $target ) ), 'An approved inbound/outbound link changes only its contextual anchor.' );
        $undo = CBIA_Connectivity::invoke( 'rest', 'editorial-link-undo', array( 'uuid' => $change['uuid'], 'index' => $item['index'], 'confirmed' => true, 'idempotency_key' => wp_generate_uuid4() ) );
        cbia_closure_pass( ! is_wp_error( $undo ) && get_post_field( 'post_content', $first, 'raw' ) === $stored_before && $calls === 0, 'The link can be undone without using an AI provider.' );
    }
    file_put_contents( $args[0], wp_json_encode( $fixture ) );
}
