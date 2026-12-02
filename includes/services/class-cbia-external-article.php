<?php
/**
 * Author-supplied articles, using the existing Connectivity authorization and journal.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CBIA_External_Article {
    public static function operations(): array {
        $ops = CBIA_Connectivity_Operations::class;
        $positive = $ops::integer( 1, PHP_INT_MAX );
        $article = array(
            'title' => $ops::text( 250 ),
            'content_html' => $ops::text( 50000 ),
            'post_id' => $ops::integer( 0, PHP_INT_MAX, 0 ),
            'featured_attach_id' => $ops::integer( 0, PHP_INT_MAX, 0 ),
            'excerpt' => $ops::text( 600 ),
            'seo_title' => $ops::text( 120 ),
            'focus_keyphrase' => $ops::text( 120 ),
            'meta_description' => $ops::text( 160 ),
            'category_ids' => $ops::items( $positive, 8 ),
            'primary_category_id' => $positive,
            'tag_ids' => $ops::items( $positive, 20 ),
            'sources' => $ops::items( $ops::text( 700 ), 20 ),
        );
        return array(
            'external-source-check' => $ops::tool( __( 'Check public sources', 'cbiastudio-blogflow-ai' ), __( 'Check the HTTPS status of up to six public citations without sending article content.', 'cbiastudio-blogflow-ai' ), 'manage_options', true, array( 'sources' => $ops::items( $ops::text( 700 ), 6 ) ), array( 'sources' ), static fn( $p ) => array( 'sources' => CBIA_Source_Check::check( $p['sources'] ) ) ),
            'external-article-context' => $ops::tool( __( 'Read external article context', 'cbiastudio-blogflow-ai' ), __( 'Return editorial instructions and eligible taxonomies without an AI provider.', 'cbiastudio-blogflow-ai' ), 'edit_posts', true, array( 'title' => $ops::text( 250 ) ), array(), array( self::class, 'context' ) ),
            'external-article-validate' => $ops::tool( __( 'Validate an external article', 'cbiastudio-blogflow-ai' ), __( 'Preview author-supplied HTML and its editorial checks without saving or using an AI provider.', 'cbiastudio-blogflow-ai' ), 'edit_posts', true, $article, array( 'title', 'content_html' ), array( self::class, 'preview' ) ),
            'external-article-save' => $ops::tool( __( 'Save an external article', 'cbiastudio-blogflow-ai' ), __( 'Create or update a WordPress article using supplied content and existing media.', 'cbiastudio-blogflow-ai' ), 'edit_posts', false, $article + array(
                'post_status' => $ops::choice( array( 'draft', 'publish', 'future' ), 'draft' ),
                'post_date_local' => array( 'type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$', 'maxLength' => 16 ),
                'expected_revision' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$', 'maxLength' => 64 ),
                'slug' => $ops::text( 180 ),
                'plan_item_uuid' => array( 'type' => 'string', 'pattern' => '^[a-f0-9-]{36}$', 'maxLength' => 36 ),
                'confirmed' => array( 'type' => 'boolean', 'enum' => array( true ) ),
            ), array( 'title', 'content_html', 'confirmed' ), array( self::class, 'save' ) ),
        );
    }

    public static function context( array $input = array() ): array {
        $settings = cbia_get_settings();
        $title = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '';
        $profile = (string)( $settings['blog_prompt_profile'] ?? 'seo_balanced' );
        if ( $profile === 'auto_by_title' && $title !== '' ) {
            $profile = cbia_detect_prompt_profile_from_title( $title );
        }
        $lists = array();
        foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
            $terms = get_terms( array( 'taxonomy' => $taxonomy, 'number' => 100, 'hide_empty' => false ) );
            $lists[ $taxonomy ] = is_array( $terms ) ? array_map( static fn( $term ) => array( 'id' => $term->term_id, 'name' => $term->name ), $terms ) : array();
        }
        $context = array(
            'language' => (string)( $settings['post_language'] ?? '' ),
            'prompt_profile' => $profile,
            'content_instructions' => cbia_build_prompt_profile_block( $profile, $settings, (string)( $settings['post_language'] ?? '' ) ),
            'length' => cbia_get_length_policy( $settings['post_length_variant'] ?? 'medium', $settings ),
            'image_prompts' => array( 'featured' => cbia_get_image_prompt_template( 'featured' ), 'internal' => cbia_get_image_prompt_template( 'internal', 1 ) ),
            'categories' => $lists['category'],
            'tags' => $lists['post_tag'],
            'time_zone' => wp_timezone_string(),
            'publication_interval_days' => (int) ( $settings['publication_interval'] ?? 0 ),
            'published_pages' => array_map( static fn( $post ) => array( 'id' => $post->ID, 'title' => get_the_title( $post ), 'url' => get_permalink( $post ) ),
                get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 20, 'has_password' => false ) ) ),
        );
        if ( class_exists( 'CBIA_Editorial_Access' ) && class_exists( 'CBIA_Editorial_Memory' ) && CBIA_Editorial_Access::can( 'configure' ) ) {
            $context['approved_editorial_memory'] = CBIA_Editorial_Memory::prompt_block( $title, 1200 );
            if ( $title !== '' && CBIA_Editorial_Settings::module_active( 'inventory' ) ) {
                $context['topic_overlap'] = self::overlap( $title );
            }
        }
        if ( $title !== '' ) {
            $context['title_exists'] = cbia_post_exists_by_title( $title );
        }
        return $context;
    }

    private static function overlap( string $title ): array {
        $matches = CBIA_Editorial_Inventory::find_similar( $title, array( 'limit' => 8, 'min_score' => 0.4, 'skip_plan' => true ) );
        return array_values( array_filter( $matches, static function ( $row ) {
            $post = get_post( (int) $row['id'] );
            return $post && ( $post->post_status === 'publish' && $post->post_password === '' || current_user_can( 'edit_post', $post->ID ) );
        } ) );
    }

    public static function preview( array $input ) {
        $id = (int)( $input['post_id'] ?? 0 );
        if ( $id ) {
            $access = CBIA_Connectivity_Operations::post_access( $id, true );
            if ( is_wp_error( $access ) ) {
                return $access;
            }
        }
        $draft = cbia_sanitize_ai_post_data( array( 'post_title' => $input['title'], 'post_content' => $input['content_html'] ) );
        $report = CBIA_Article_Quality::assess( $input['content_html'] );
        $after = CBIA_Article_Quality::assess( $draft['post_content'] );
        foreach ( $after['issues'] as $issue ) {
            $report = CBIA_Article_Quality::note( $report, $issue );
        }
        if ( $draft['post_title'] === '' ) {
            return CBIA_Connectivity::error( 'invalid_parameters', 400 );
        }
        if ( ! $id && cbia_post_exists_by_title( $draft['post_title'] ) ) {
            $report = CBIA_Article_Quality::note( $report, 'duplicate_title' );
        }
        $media = self::media( $id, $draft['post_content'], isset( $input['featured_attach_id'] ) ? (int)$input['featured_attach_id'] : 0 );
        foreach ( $media['issues'] as $issue ) {
            $report = CBIA_Article_Quality::note( $report, $issue );
        }
        foreach ( array( 'seo_title', 'focus_keyphrase', 'meta_description', 'excerpt' ) as $field ) {
            if ( empty( $input[$field] ) ) {
                $report['recommendations'][] = $field . '_missing';
            }
        }
        $report['recommendations'][] = empty( $input['sources'] ) ? 'review_sources' : 'verify_supplied_sources';
        $targets = self::local_links( $draft['post_content'] );
        if ( $targets['unpublished'] ) {
            $report = CBIA_Article_Quality::note( $report, 'unpublished_link_target' );
        }
        if ( $targets['unverified'] ) {
            $report['recommendations'][] = 'review_unverified_links';
        }
        return array( 'title' => $draft['post_title'], 'content_html' => $draft['post_content'], 'quality' => $report, 'revision' => $id ? self::revision( get_post( $id ) ) : '', 'attachment_ids' => $media['ids'] );
    }

    public static function save( array $input ) {
        $id = (int)( $input['post_id'] ?? 0 );
        $status = $input['post_status'] ?? 'draft';
        if ( ! in_array( $status, array( 'draft', 'publish', 'future' ), true ) || empty( $input['confirmed'] ) ) {
            return CBIA_Connectivity::error( 'invalid_parameters', 400 );
        }
        if ( $status !== 'draft' && ! current_user_can( 'publish_posts' ) ) {
            return CBIA_Connectivity::error( 'operation_forbidden', 403 );
        }
        $lock = 'cbia_external_article_' . md5( $id ? 'id:' . $id : 'title:' . sanitize_title( $input['title'] ) );
        if ( ! add_option( $lock, 1, '', false ) ) {
            return CBIA_Connectivity::error( 'article_in_progress', 409 );
        }
        try {
            return self::persist( $input, $id, $status );
        } finally {
            delete_option( $lock );
        }
    }

    private static function persist( array $input, int $id, string $status ) {
        $preview = self::preview( $input );
        if ( is_wp_error( $preview ) ) {
            return $preview;
        }
        $existing = $id ? get_post( $id ) : null;
        if ( $id && ( ! $existing || ! hash_equals( $preview['revision'], $input['expected_revision'] ?? '' ) ) ) {
            return CBIA_Connectivity::error( 'article_revision_changed', 409 );
        }
        if ( $id && ( ! empty( $existing->post_password ) || get_post_meta( $id, '_elementor_edit_mode', true ) ||
            ( function_exists( 'wp_check_post_lock' ) && wp_check_post_lock( $id ) ) ) ) {
            return CBIA_Connectivity::error( 'article_managed_by_editor', 409 );
        }
        $plan_uuid = $input['plan_item_uuid'] ?? '';
        if ( $plan_uuid !== '' ) {
            if ( ! class_exists( 'CBIA_Editorial_Plan' ) || ! CBIA_Editorial_Settings::module_active( 'plan' ) || ! CBIA_Editorial_Access::can( 'configure' ) ) {
                return CBIA_Connectivity::error( 'operation_forbidden', 403 );
            }
            $plan_item = CBIA_Editorial_Plan::get( $plan_uuid );
            if ( ! $plan_item || ! in_array( (int) $plan_item['post_id'], array( 0, $id ), true ) ||
                ( $id && get_post_meta( $id, '_cbia_ed_plan_item', true ) && get_post_meta( $id, '_cbia_ed_plan_item', true ) !== $plan_uuid ) ) {
                return CBIA_Connectivity::error( 'article_plan_conflict', 409 );
            }
        }
        if ( in_array( 'duplicate_title', $preview['quality']['issues'], true ) ||
            ( $existing && in_array( $existing->post_status, array( 'publish', 'future' ), true ) && ( $status === 'draft' || ! $preview['quality']['valid'] ) ) ) {
            return CBIA_Connectivity::error( 'article_review_required', 409 );
        }
        if ( ! $preview['quality']['valid'] ) {
            $status = 'draft';
        }
        $post = array( 'post_type' => 'post', 'post_title' => $preview['title'], 'post_content' => $preview['content_html'], 'post_status' => $status );
        if ( $id ) {
            $post['ID'] = $id;
        } elseif ( isset( $input['slug'] ) ) {
            $post['post_name'] = sanitize_title( $input['slug'] );
        }
        if ( isset( $input['excerpt'] ) ) {
            $post['post_excerpt'] = sanitize_text_field( $input['excerpt'] );
        }
        if ( $status === 'future' ) {
            $date_text = $input['post_date_local'] ?? '';
            $date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $date_text, wp_timezone() );
            if ( ! $date || $date->format( 'Y-m-d\TH:i' ) !== $date_text || $date->getTimestamp() <= time() + MINUTE_IN_SECONDS ) {
                return CBIA_Connectivity::error( 'invalid_schedule_date', 400 );
            }
            $post['post_date'] = $date->format( 'Y-m-d H:i:s' );
            $post['post_date_gmt'] = get_gmt_from_date( $post['post_date'] );
            $post['edit_date'] = true;
        } elseif ( $status === 'publish' && $existing && $existing->post_status === 'future' ) {
            $post['post_date'] = current_time( 'mysql' );
            $post['post_date_gmt'] = get_gmt_from_date( $post['post_date'] );
            $post['edit_date'] = true;
        }
        $meta = array( CBIA_Article_Quality::META => $preview['quality'] );
        foreach ( array( 'category_ids' => 'category', 'tag_ids' => 'post_tag' ) as $field => $taxonomy ) {
            if ( ! isset( $input[ $field ] ) ) {
                continue;
            }
            $object = get_taxonomy( $taxonomy );
            if ( ! $object || ! current_user_can( $object->cap->assign_terms ) ) {
                return CBIA_Connectivity::error( 'operation_forbidden', 403 );
            }
            foreach ( $input[ $field ] as $term_id ) {
                if ( ! term_exists( $term_id, $taxonomy ) ) {
                    return CBIA_Connectivity::error( 'invalid_parameters', 400 );
                }
            }
            $post['tax_input'][ $taxonomy ] = $input[ $field ];
        }
        if ( isset( $input['primary_category_id'] ) ) {
            $eligible = $input['category_ids'] ?? ( $id ? wp_get_post_categories( $id ) : array() );
            if ( ! in_array( $input['primary_category_id'], $eligible, true ) ) {
                return CBIA_Connectivity::error( 'invalid_parameters', 400 );
            }
            $meta['_yoast_wpseo_primary_category'] = $input['primary_category_id'];
            if ( defined( 'RANK_MATH_VERSION' ) ) {
                $meta['rank_math_primary_category'] = $input['primary_category_id'];
            }
        }
        $featured = (int)( $input['featured_attach_id'] ?? 0 );
        if ( $featured ) {
            if ( ! wp_attachment_is_image( $featured ) || ! current_user_can( 'edit_post', $featured ) ) {
                return CBIA_Connectivity::error( 'operation_forbidden', 403 );
            }
            $meta['_thumbnail_id'] = $featured;
        }
        if ( isset( $input['sources'] ) ) {
            $sources = array();
            foreach ( $input['sources'] as $url ) {
                $sanitized = esc_url_raw( $url, array( 'http', 'https' ) );
                $parts = wp_parse_url( $sanitized );
                if ( empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) ) {
                    return CBIA_Connectivity::error( 'invalid_parameters', 400 );
                }
                $sources[] = $sanitized;
            }
            $meta['_cbia_external_sources'] = array_values( array_unique( $sources ) );
        }
        $meta += cbia_editorial_seo_meta_fields( $input );
        $post['meta_input'] = $meta;
        if ( $id && ! hash_equals( $preview['revision'], self::revision( get_post( $id ) ) ) ) {
            return CBIA_Connectivity::error( 'article_revision_changed', 409 );
        }
        $saved = $id ? wp_update_post( wp_slash( $post ), true ) : wp_insert_post( wp_slash( $post ), true );
        if ( is_wp_error( $saved ) || ! $saved ) {
            return CBIA_Connectivity::error( 'article_save_failed', 500 );
        }
        CBIA_Media_Lifecycle::promote_post( (int)$saved );
        $linked_to_plan = $plan_uuid !== '' && CBIA_Editorial_Plan::link_post( $plan_uuid, (int) $saved );
        if ( ! $id ) {
            do_action( 'cbia_after_post_created', (int)$saved );
        }
        if ( function_exists( 'cbia_yoast_try_reindex_post' ) ) {
            cbia_yoast_try_reindex_post( (int)$saved );
        }
        $result = array( 'post_id' => (int)$saved, 'post_status' => get_post_status( $saved ), 'quality' => $preview['quality'], 'revision' => self::revision( get_post( $saved ) ), 'linked_to_plan' => $linked_to_plan );
        if ( function_exists( 'cbia_yoast_is_active' ) && cbia_yoast_is_active() ) {
            // Yoast scores SEO and readability when the post is saved in the editor; report that state instead of estimating it.
            $result['yoast'] = cbia_yoast_analysis_summary( (int)$saved );
        }
        return $result;
    }

    private static function revision( ?WP_Post $post ): string {
        return $post ? hash( 'sha256', wp_json_encode( array( $post->ID, $post->post_title, $post->post_content, $post->post_excerpt, $post->post_status, $post->post_date_gmt, get_post_thumbnail_id( $post ), wp_get_post_categories( $post->ID ), wp_get_post_tags( $post->ID, array( 'fields' => 'ids' ) ) ) ) ) : '';
    }

    private static function media( int $id, string $html, int $featured ): array {
        $post = new WP_Post( (object) array( 'ID' => $id, 'post_content' => $html, 'post_excerpt' => '' ) );
        return CBIA_Image_Repair::validate_article( $post, $featured );
    }

    private static function local_links( string $html ): array {
        $report = array( 'unpublished' => false, 'unverified' => false );
        $host = wp_parse_url( home_url(), PHP_URL_HOST );
        $reader = new WP_HTML_Tag_Processor( $html );
        while ( $reader->next_tag( 'A' ) ) {
            $href = $reader->get_attribute( 'href' );
            if ( ! is_string( $href ) || $href === '' || str_starts_with( $href, '#' ) ) {
                continue;
            }
            $parts = wp_parse_url( $href );
            if ( ! is_array( $parts ) || isset( $parts['scheme'] ) && ! in_array( $parts['scheme'], array( 'http', 'https' ), true ) ) {
                continue;
            }
            if ( isset( $parts['host'] ) && strcasecmp( $host, $parts['host'] ) !== 0 ) {
                $report['unverified'] = true;
                continue;
            }
            $target = url_to_postid( isset( $parts['host'] ) ? $href : home_url( $href ) );
            if ( $target ) {
                $report['unpublished'] = $report['unpublished'] || get_post_status( $target ) !== 'publish';
            } else {
                $report['unverified'] = true;
            }
        }
        return $report;
    }
}
