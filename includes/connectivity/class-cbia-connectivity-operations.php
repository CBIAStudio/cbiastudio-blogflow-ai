<?php
/**
 * BlogFlow operations shared by the three transports.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CBIA_Connectivity_Operations {
    public static function tool( string $label, string $description, string $cap, bool $read, array $properties, array $required, callable $run, array $flags = array() ): array {
        $run = Closure::fromCallable( $run );
        return compact( 'label', 'description', 'cap', 'read', 'properties', 'required', 'run' ) + $flags + array(
            'external' => false, 'destructive' => false,
        );
    }

    public static function text( int $max, string $description = '' ): array {
        return array( 'type' => 'string', 'minLength' => 1, 'maxLength' => $max, 'description' => $description );
    }

    public static function integer( int $min, int $max, ?int $default = null ): array {
        $schema = array( 'type' => 'integer', 'minimum' => $min, 'maximum' => $max );
        return null === $default ? $schema : $schema + array( 'default' => $default );
    }

    public static function choice( array $values, string $default = '' ): array {
        $schema = array( 'type' => 'string', 'enum' => $values );
        return '' === $default ? $schema : $schema + array( 'default' => $default );
    }

    public static function items( array $schema, int $max ): array {
        return array( 'type' => 'array', 'items' => $schema, 'minItems' => 1, 'maxItems' => $max );
    }

    public static function post_access( int $id, bool $write ) {
        $post = get_post( $id );
        if ( ! $post || 'post' !== $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
            return CBIA_Connectivity::error( 'post_not_found', 404 );
        }
        if ( ! current_user_can( $write ? 'edit_post' : 'read_post', $id ) || ( $write && in_array( $post->post_status, array( 'publish', 'future' ), true ) && ! current_user_can( 'publish_posts' ) ) ) {
            return CBIA_Connectivity::error( 'operation_forbidden', 403 );
        }
        return true;
    }

    public static function all(): array {
        $admin = 'manage_options';
        $post = array( 'post_id' => self::integer( 1, PHP_INT_MAX ) + array( 'description' => __( 'WordPress post ID.', 'cbiastudio-blogflow-ai' ) ) );
        $read_post = array( 'guard' => static fn( $p ) => self::post_access( $p['post_id'], false ) );
        $edit_post = array( 'guard' => static fn( $p ) => self::post_access( $p['post_id'], true ) );
        $paid = array( 'external' => true );
        $pro = array( 'available' => static fn() => cbia_cap_enabled( 'oldposts' ) );
        $preview = array( 'preview_token' => self::text( 128, __( 'Token returned by generation-preview for this user.', 'cbiastudio-blogflow-ai' ) ) );
        $provider = array( 'provider' => self::choice( array( 'openai', 'google', 'anthropic', 'deepseek' ) ) );
        $image = $post + array( 'type' => self::choice( array( 'featured', 'internal' ) ), 'index' => self::integer( 1, 4, 1 ) );
        $write_image = array( 'guard' => static function ( $p ) {
            $access = self::post_access( $p['post_id'], true );
            if ( true !== $access ) {
                return $access;
            }
            return ( 'internal' !== $p['type'] || cbia_cap_enabled( 'internal_images' ) )
                ? true : CBIA_Connectivity::error( 'operation_forbidden', 403 );
        } );
        $queue_guard = array( 'guard' => array( self::class, 'queue_access' ) );
        $confirmed = array( 'confirmed' => array( 'type' => 'boolean', 'enum' => array( true ) ) );
        $publishing = $paid + $queue_guard + array( 'destructive' => true );
        $local_date = array( 'type' => 'string', 'maxLength' => 16, 'pattern' => '^(?:\d{4}-\d{2}-\d{2}T\d{2}:\d{2})?$', 'description' => __( 'YYYY-MM-DDTHH:MM in the site time zone.', 'cbiastudio-blogflow-ai' ) );

        return array(
            'diagnostics' => self::tool( __( 'Connectivity diagnostics', 'cbiastudio-blogflow-ai' ), __( 'Report edition and connector status.', 'cbiastudio-blogflow-ai' ), 'read', true, array(), array(), static fn() => array(
                'edition' => cbia_cap_enabled( 'oldposts' ) ? 'pro' : 'base',
                'version' => CBIA_VERSION,
                'abilities_api' => function_exists( 'wp_register_ability' ),
                'integrations' => array_intersect_key( CBIA_Connectivity::config()['channels'] ?? array(), array_flip( CBIA_Connectivity::CHANNELS ) ),
            ) ),
            'post-find' => self::tool(
                __( 'Find editable posts', 'cbiastudio-blogflow-ai' ),
                __( 'Search WordPress posts by title and status. Results contain only posts you can edit.', 'cbiastudio-blogflow-ai' ),
                'edit_posts', true, array(
                    'query' => self::text( 160 ),
                    'status' => self::choice( array( 'draft', 'pending', 'publish', 'future', 'private' ), 'draft' ),
                    'page' => self::integer( 1, 100, 1 ),
                ), array(), array( self::class, 'find_posts' )
            ),
            'post-read' => self::tool(
                __( 'Read an editable post', 'cbiastudio-blogflow-ai' ),
                __( 'Read the current post content, status and revision for editing.', 'cbiastudio-blogflow-ai' ),
                'edit_posts', true, $post, array( 'post_id' ), static function ( $input ) {
                    $post = get_post( $input['post_id'] );
                    return self::post_summary( $post ) + array( 'html' => (string) $post->post_content, 'excerpt' => (string) $post->post_excerpt );
                }, $edit_post
            ),
            'post-update' => self::tool(
                __( 'Edit, publish or schedule a post', 'cbiastudio-blogflow-ai' ),
                __( 'Apply selected content fields to a post you can edit. Include the current revision and confirm the update.', 'cbiastudio-blogflow-ai' ),
                'edit_posts', false, $post + $confirmed + array(
                    'revision' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$', 'maxLength' => 64 ),
                    'title' => self::text( 250 ),
                    'html' => array( 'type' => 'string', 'maxLength' => 50000 ),
                    'excerpt' => array( 'type' => 'string', 'maxLength' => 1000 ),
                    'post_status' => self::choice( array( 'publish', 'future' ) ),
                    'post_date_local' => $local_date,
                ), array( 'post_id', 'revision', 'confirmed' ), array( self::class, 'update_post' ), $edit_post
            ),
            'usage-summary' => self::tool(
                __( 'Read AI usage totals', 'cbiastudio-blogflow-ai' ),
                __( 'Read aggregate provider usage. Detailed cost totals are available in Pro.', 'cbiastudio-blogflow-ai' ),
                $admin, true, array( 'days' => self::integer( 1, 90, 30 ) ), array(), static function ( $p ) {
                    $usage = cbia_get_usage_dashboard_payload_fast( $p['days'] );
                    $summary = $usage['summariesByModel']['__all__'] ?? array();
                    $keys = array( 'totalCalls', 'uniquePosts', 'totalTokens', 'typeCounts' );
                    if ( cbia_cap_enabled( 'costs_advanced' ) ) {
                        $keys = array_merge( $keys, array( 'totalCost', 'knownCostEvents', 'unknownCostEvents', 'costCoveragePercent' ) );
                    }
                    return array( 'days' => $p['days'], 'summary' => array_intersect_key( $summary, array_flip( $keys ) ) );
                }
            ),
            'title-parse-csv' => self::tool( __( 'Parse CSV titles', 'cbiastudio-blogflow-ai' ), __( 'Parse the first column of inline CSV with an optional header.', 'cbiastudio-blogflow-ai' ), $admin, true,
                array( 'csv' => self::text( 20000 ) ), array( 'csv' ), static fn( $p ) => array(
                    'titles' => array_slice( array_values( array_filter( array_map( 'sanitize_text_field', cbia_ajax_parse_csv_titles( $p['csv'] ) ) ) ), 0, cbia_cap_enabled( 'runtime_advanced' ) ? 100 : 1 ),
                )
            ),
            'title-check' => self::tool( __( 'Check a title', 'cbiastudio-blogflow-ai' ), __( 'Check whether a title exists and resolve its current prompt profile.', 'cbiastudio-blogflow-ai' ), $admin, true, array( 'title' => self::text( 250 ) ), array( 'title' ), static function ( $p ) {
                $title = sanitize_text_field( $p['title'] );
                return array( 'exists' => (bool) cbia_post_exists_by_title( $title ), 'profile' => cbia_get_prompt_profile( cbia_get_settings(), $title ) );
            } ),
            'prompt-profiles' => self::tool( __( 'List prompt profiles', 'cbiastudio-blogflow-ai' ), __( 'Return available profiles and the current prompt mode.', 'cbiastudio-blogflow-ai' ), $admin, true, array(), array(), static function () {
                $settings = cbia_get_settings();
                return array( 'profiles' => cbia_prompt_get_profile_options(), 'mode' => cbia_prompt_get_mode( $settings ), 'profile' => (string) ( $settings['blog_prompt_profile'] ?? '' ) );
            } ),
            'prompt-settings' => self::tool( __( 'Update prompt settings', 'cbiastudio-blogflow-ai' ), __( 'Set the default profile and custom instructions. Empty instructions clear them.', 'cbiastudio-blogflow-ai' ), $admin, false, array(
                'profile' => self::text( 64, __( 'Profile key from prompt-profiles.', 'cbiastudio-blogflow-ai' ) ),
                'instructions' => array( 'type' => 'string', 'maxLength' => 6000 ),
            ), array( 'profile', 'instructions' ), static function ( $p ) {
                if ( ! array_key_exists( $p['profile'], cbia_prompt_get_profile_options() ) ) {
                    return CBIA_Connectivity::error( 'invalid_profile', 400 );
                }
                cbia_update_settings_merge( array(
                    'blog_prompt_profile' => $p['profile'],
                    'blog_prompt_custom_instructions' => cbia_prompt_sanitize_custom_instructions( $p['instructions'] ),
                ) );
                return array( 'profile' => $p['profile'] );
            } ),
            'generation-preview' => self::tool( __( 'Generate article preview', 'cbiastudio-blogflow-ai' ), __( 'Generate article HTML and SEO fields with a user-scoped token. May incur provider costs.', 'cbiastudio-blogflow-ai' ), $admin, false, array(
                'title' => self::text( 250 ),
                'post_language' => self::text( 60 ),
                'post_length_variant' => self::choice( array( 'short', 'medium', 'long' ) ),
                'blog_prompt_profile' => self::text( 64, __( 'Profile key from prompt-profiles.', 'cbiastudio-blogflow-ai' ) ),
                'blog_prompt_custom_instructions' => self::text( 6000 ),
                'include_faq' => array( 'type' => 'boolean' ),
                'include_practical_examples' => array( 'type' => 'boolean' ),
                'skip_images' => array( 'type' => 'boolean', 'default' => true ),
                'images_limit' => self::integer( 1, 4 ),
            ), array( 'title' ), array( self::class, 'preview' ), $paid ),
            'preview-create-post' => self::tool( __( 'Save, publish or schedule a preview', 'cbiastudio-blogflow-ai' ), __( 'Consume a preview token and save a post. Defaults to draft.', 'cbiastudio-blogflow-ai' ), $admin, false, $preview + array(
                'title' => self::text( 250, __( 'Optional edited title.', 'cbiastudio-blogflow-ai' ) ),
                'html' => self::text( 50000, __( 'Optional edited HTML.', 'cbiastudio-blogflow-ai' ) ),
                'post_status' => self::choice( array( 'draft', 'publish', 'future' ), 'draft' ),
                'confirmed' => array( 'type' => 'boolean', 'default' => false, 'description' => __( 'Required when publishing or scheduling a post.', 'cbiastudio-blogflow-ai' ) ),
                'post_date_local' => $local_date,
            ), array( 'preview_token' ), array( self::class, 'save_preview' ), array( 'guard' => array( self::class, 'preview_access' ) ) ),
            'preview-cancel' => self::tool( __( 'Cancel preview', 'cbiastudio-blogflow-ai' ), __( 'Discard this user’s preview and retain its media.', 'cbiastudio-blogflow-ai' ), $admin, false, $preview, array( 'preview_token' ), static function ( $p ) {
                $result = cbia_container()->get( 'article_preview_service' )->cancel_preview( $p['preview_token'] );
                return is_wp_error( $result ) ? $result : (array) $result;
            }, array( 'destructive' => true ) ),
            'queue-status' => self::tool( __( 'Read generation queue', 'cbiastudio-blogflow-ai' ), __( 'Read checkpoint counts and the next generation event.', 'cbiastudio-blogflow-ai' ), $admin, true, array(), array(), array( self::class, 'queue_status' ) ),
            'queue-start' => self::tool( __( 'Start generation batch', 'cbiastudio-blogflow-ai' ), __( 'Start generation for explicit titles using the site’s Blog settings. May publish posts and incur costs.', 'cbiastudio-blogflow-ai' ), $admin, false,
                $confirmed + array( 'titles' => self::items( self::text( 250 ), 50 ) ), array( 'titles', 'confirmed' ), static fn( $p ) => self::run_queue( array_map( 'sanitize_text_field', $p['titles'] ) ), $publishing
            ),
            'queue-resume' => self::tool( __( 'Resume generation batch', 'cbiastudio-blogflow-ai' ), __( 'Resume an existing checkpoint. May publish posts and incur costs.', 'cbiastudio-blogflow-ai' ), $admin, false, $confirmed, array( 'confirmed' ), static fn() => self::run_queue( null ), $publishing ),
            'queue-stop' => self::tool( __( 'Pause generation', 'cbiastudio-blogflow-ai' ), __( 'Pause active runs and clear pending generation events. In-flight requests may finish.', 'cbiastudio-blogflow-ai' ), $admin, false, array(), array(), static function () {
                cbia_set_generation_paused( true );
                return self::queue_status();
            } ),
            'schedule-get' => self::tool( __( 'Read publication schedule', 'cbiastudio-blogflow-ai' ), __( 'Read scheduling and image-fill settings.', 'cbiastudio-blogflow-ai' ), $admin, true, array(), array(), array( self::class, 'schedule' ) ),
            'schedule-set' => self::tool( __( 'Update publication schedule', 'cbiastudio-blogflow-ai' ), __( 'Set interval, first publication time and automatic pending image fill.', 'cbiastudio-blogflow-ai' ), $admin, false, array(
                'interval_days' => self::integer( 1, 365 ),
                'first_local' => $local_date,
                'image_fill' => array( 'type' => 'boolean' ),
            ), array( 'interval_days' ), array( self::class, 'update_schedule' ), $queue_guard ),
            'image-audit' => self::tool( __( 'Audit image references', 'cbiastudio-blogflow-ai' ), __( 'Find broken local images in a post or page without calling external services.', 'cbiastudio-blogflow-ai' ), 'edit_posts', true, $post, array( 'post_id' ), static fn( $p ) => CBIA_Image_Repair::audit( $p['post_id'] ) ),
            'image-optimize-preview' => self::tool( __( 'Estimate image optimization', 'cbiastudio-blogflow-ai' ), __( 'Estimate image savings with a local conversion without altering attachments.', 'cbiastudio-blogflow-ai' ), 'upload_files', true, array( 'attachment_id' => self::integer( 1, PHP_INT_MAX ) ), array( 'attachment_id' ), static fn( $p ) => CBIA_Image_Repair::optimize( $p['attachment_id'], true ) ),
            'image-optimize' => self::tool( __( 'Create optimized image copies', 'cbiastudio-blogflow-ai' ), __( 'Save up to ten optimized copies and preserve the original attachments.', 'cbiastudio-blogflow-ai' ), 'upload_files', false, $confirmed + array( 'attachment_ids' => self::items( self::integer( 1, PHP_INT_MAX ), 10 ) ), array( 'attachment_ids', 'confirmed' ), static function ( $p ) {
                $results = array();
                foreach ( array_unique( $p['attachment_ids'] ) as $id ) {
                    $result = CBIA_Image_Repair::optimize( $id, false );
                    $results[] = is_wp_error( $result ) ? array( 'attachment_id' => $id, 'error' => $result->get_error_code() ) : $result;
                }
                return array( 'images' => $results );
            } ),
            'image-reconcile' => self::tool( __( 'Reconcile image references', 'cbiastudio-blogflow-ai' ), __( 'Synchronize BlogFlow image identifiers with their stored image URLs.', 'cbiastudio-blogflow-ai' ), 'upload_files', false, $post + $confirmed, array( 'post_id', 'confirmed' ), static fn( $p ) => CBIA_Image_Repair::reconcile( $p['post_id'] ) ),
            'image-copy-swap' => self::tool( __( 'Apply or restore an optimized image', 'cbiastudio-blogflow-ai' ), __( 'Switch matching inline and featured image references in selected posts without deleting attachments.', 'cbiastudio-blogflow-ai' ), 'upload_files', false, $confirmed + array(
                'original_id' => self::integer( 1, PHP_INT_MAX ),
                'post_ids' => self::items( self::integer( 1, PHP_INT_MAX ), 15 ),
                'restore' => array( 'type' => 'boolean', 'default' => false ),
            ), array( 'original_id', 'post_ids', 'confirmed' ), static function ( $p ) {
                $results = array();
                foreach ( array_unique( $p['post_ids'] ) as $id ) {
                    $result = CBIA_Image_Repair::swap_optimized_copy( $id, $p['original_id'], $p['restore'] );
                    $results[] = is_wp_error( $result ) ? array( 'post_id' => $id, 'error' => $result->get_error_code() ) : $result;
                }
                return array( 'posts' => $results );
            } ),
            'image-repair' => self::tool( __( 'Repair an image reference', 'cbiastudio-blogflow-ai' ), __( 'Recover an original local image or replace one audited broken image with a Media Library attachment.', 'cbiastudio-blogflow-ai' ), 'upload_files', false, $post + $confirmed + array(
                'slot_hash' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$', 'minLength' => 64, 'maxLength' => 64 ),
                'replacement_id' => self::integer( 0, PHP_INT_MAX, 0 ),
            ), array( 'post_id', 'slot_hash', 'confirmed' ), static fn( $p ) => CBIA_Image_Repair::repair( $p['post_id'], $p['slot_hash'], $p['replacement_id'] ) ),
            'image-prompt-get' => self::tool( __( 'Read image prompt', 'cbiastudio-blogflow-ai' ), __( 'Return a post image override and the configured template.', 'cbiastudio-blogflow-ai' ), $admin, true, $image, array( 'post_id', 'type' ), static fn( $p ) => array(
                'template' => cbia_get_image_prompt_template( $p['type'], $p['index'] ),
                'override' => cbia_get_img_prompt_override( $p['post_id'], $p['type'], $p['index'] ),
            ), $read_post ),
            'image-prompt-set' => self::tool( __( 'Update image prompt', 'cbiastudio-blogflow-ai' ), __( 'Set or clear a specific post image override.', 'cbiastudio-blogflow-ai' ), $admin, false, $image + array( 'prompt' => array( 'type' => 'string', 'maxLength' => 6000 ) ), array( 'post_id', 'type', 'prompt' ), static function ( $p ) {
                cbia_set_img_prompt_override( $p['post_id'], $p['type'], $p['index'], sanitize_textarea_field( $p['prompt'] ) );
                return array( 'updated' => true );
            }, $write_image ),
            'image-regenerate' => self::tool( __( 'Regenerate post image', 'cbiastudio-blogflow-ai' ), __( 'Replace an existing post image slot. May incur costs.', 'cbiastudio-blogflow-ai' ), $admin, false, $image, array( 'post_id', 'type' ), static function ( $p ) {
                return current_user_can( 'upload_files' )
                    ? cbia_regenerate_post_image( $p['post_id'], $p['type'], $p['index'] )
                    : CBIA_Connectivity::error( 'operation_forbidden', 403 );
            }, $write_image + $paid ),
            'image-fill-pending' => self::tool( __( 'Fill pending images', 'cbiastudio-blogflow-ai' ), __( 'Fill pending image slots on a Pro post. May incur costs.', 'cbiastudio-blogflow-ai' ), $admin, false, $post + array(
                'limit' => self::integer( 1, 4, 1 ),
            ), array( 'post_id' ), static function ( $p ) {
                if ( ! current_user_can( 'upload_files' ) ) {
                    return CBIA_Connectivity::error( 'operation_forbidden', 403 );
                }
                return array( 'filled' => cbia_fill_pending_images_for_post( $p['post_id'], $p['limit'] ) );
            }, $edit_post + $paid + array( 'available' => static fn() => cbia_cap_enabled( 'internal_images' ) ) ),
            'seo-preview' => self::tool( __( 'Preview SEO metadata', 'cbiastudio-blogflow-ai' ), __( 'Compute focus keyphrase and meta description locally.', 'cbiastudio-blogflow-ai' ), 'edit_posts', true, $post, array( 'post_id' ), static function ( $p ) {
                $post = get_post( $p['post_id'] );
                return array(
                    'focus_keyphrase' => cbia_generate_focus_keyphrase( $post->post_title, $post->post_content ),
                    'meta_description' => cbia_generate_meta_description( $post->post_title, $post->post_content ),
                );
            }, $read_post ),
            'seo-reindex' => self::tool( __( 'Reindex post in Yoast', 'cbiastudio-blogflow-ai' ), __( 'Refresh Yoast’s index for one post and report whether Yoast’s SEO and readability analysis is pending in the editor.', 'cbiastudio-blogflow-ai' ), $admin, false, $post, array( 'post_id' ), static fn( $p ) => array(
                'reindexed' => (bool) cbia_container()->get( 'yoast_service' )->reindex_post( $p['post_id'] ),
            ) + ( function_exists( 'cbia_yoast_analysis_summary' ) ? array( 'yoast' => cbia_yoast_analysis_summary( $p['post_id'] ) ) : array() ), $edit_post ),
            'provider-status' => self::tool( __( 'Read provider status', 'cbiastudio-blogflow-ai' ), __( 'Read configuration status and model IDs for one provider.', 'cbiastudio-blogflow-ai' ), $admin, true, $provider, array( 'provider' ), array( self::class, 'provider_status' ) ),
            'provider-models' => self::tool( __( 'List provider models', 'cbiastudio-blogflow-ai' ), __( 'Read up to 100 model IDs per capability from the local catalog.', 'cbiastudio-blogflow-ai' ), $admin, true, $provider, array( 'provider' ), static fn( $p ) => array(
                'text' => array_slice( array_values( cbia_providers_get_text_model_list( $p['provider'] ) ), 0, 100 ),
                'image' => array_slice( array_values( cbia_providers_get_image_model_list( $p['provider'] ) ), 0, 100 ),
            ) ),
            'provider-select' => self::tool( __( 'Select provider and model', 'cbiastudio-blogflow-ai' ), __( 'Set the active text or image provider using an ID from provider-models.', 'cbiastudio-blogflow-ai' ), $admin, false, $provider + array(
                'model' => self::text( 160 ),
                'kind' => self::choice( array( 'text', 'image' ), 'text' ),
            ), array( 'provider', 'model' ), static function ( $p ) {
                $models = 'image' === $p['kind'] ? cbia_providers_get_image_model_list( $p['provider'] ) : cbia_providers_get_text_model_list( $p['provider'] );
                if ( ! in_array( $p['model'], $models, true ) ) {
                    return CBIA_Connectivity::error( 'invalid_model', 400 );
                }
                cbia_update_settings_merge( array(
                    $p['kind'] . '_provider' => $p['provider'],
                    $p['kind'] . '_model' => $p['model'],
                ) );
                return self::provider_status( $p );
            } ),
            'provider-test' => self::tool( __( 'Test provider connection', 'cbiastudio-blogflow-ai' ), __( 'Test the saved provider connection and return its public state.', 'cbiastudio-blogflow-ai' ), $admin, false, $provider, array( 'provider' ), static function ( $p ) {
                $result = cbia_check_and_record_provider_connection( $p['provider'] );
                return self::provider_status( $p ) + array( 'verified' => ! empty( $result['ok'] ) );
            }, $paid ),
            'provider-sync-models' => self::tool( __( 'Refresh provider models', 'cbiastudio-blogflow-ai' ), __( 'Refresh the model list from BlogFlow’s local catalog.', 'cbiastudio-blogflow-ai' ), $admin, false, $provider, array( 'provider' ), static function ( $p ) {
                $result = cbia_providers_sync_models( $p['provider'] );
                return empty( $result['ok'] ) ? CBIA_Connectivity::error( 'provider_sync_failed', 422 ) : array( 'status' => 'synced', 'count' => (int) $result['count'] );
            } ),
            'oldposts-refresh-seo' => self::tool( __( 'Update SEO of an older post', 'cbiastudio-blogflow-ai' ), __( 'Refresh SEO fields on an existing post using Pro Oldposts.', 'cbiastudio-blogflow-ai' ), $admin, false,
                $post + array( 'overwrite' => array( 'type' => 'boolean', 'default' => false ) ), array( 'post_id' ), static function ( $p ) {
                    cbia_oldposts_recalc_yoast_fields( $p['post_id'], true, true, true, $p['overwrite'] );
                    return array( 'post_id' => $p['post_id'] );
                }, $pro + $edit_post
            ),
            'oldposts-status' => self::tool( __( 'Read Oldposts progress', 'cbiastudio-blogflow-ai' ), __( 'Read aggregate progress for the current Oldposts run.', 'cbiastudio-blogflow-ai' ), $admin, true, array(), array(), static function () {
                $state = cbia_oldposts_get_active_run_state();
                return array(
                    'status' => (string) ( $state['status'] ?? 'idle' ),
                    'processed' => (int) ( $state['processed'] ?? 0 ),
                    'total' => (int) ( $state['total'] ?? 0 ),
                    'failed' => (int) ( $state['fail'] ?? 0 ),
                );
            }, $pro ),
            'oldposts-optimize-title' => self::tool( __( 'Optimize an older post title', 'cbiastudio-blogflow-ai' ), __( 'Use the Pro Oldposts title optimizer on an edited post. May incur costs.', 'cbiastudio-blogflow-ai' ), $admin, false, $post, array( 'post_id' ), static function ( $p ) {
                $result = cbia_oldposts_ai_optimize_title( $p['post_id'] );
                return false === $result ? CBIA_Connectivity::error( 'title_optimization_failed', 422 ) : array( 'updated' => true === $result );
            }, $pro + $edit_post + $paid ),
        );
    }

    private static function post_summary( WP_Post $post ): array {
        return array(
            'post_id' => $post->ID,
            'title' => $post->post_title,
            'status' => $post->post_status,
            'revision' => hash( 'sha256', serialize( array( $post->post_title, $post->post_content, $post->post_excerpt, $post->post_status, $post->post_date ) ) ),
        );
    }

    private static function find_posts( array $input ): array {
        $query = array( 'post_type' => 'post', 'post_status' => $input['status'], 'posts_per_page' => 25, 'paged' => $input['page'], 'no_found_rows' => true );
        if ( isset( $input['query'] ) ) {
            $query['s'] = sanitize_text_field( $input['query'] );
            $query['search_columns'] = array( 'post_title' );
        }
        if ( ! current_user_can( 'edit_others_posts' ) ) {
            $query['author'] = get_current_user_id();
        }
        $posts = array();
        foreach ( ( new WP_Query( $query ) )->posts as $post ) {
            if ( true === self::post_access( $post->ID, true ) ) {
                $posts[] = self::post_summary( $post );
            }
        }
        return array( 'posts' => $posts );
    }

    private static function update_post( array $input ) {
        $post = get_post( $input['post_id'] );
        if ( ! hash_equals( self::post_summary( $post )['revision'], $input['revision'] ) ) {
            return CBIA_Connectivity::error( 'change_conflict', 409 );
        }
        $data = array( 'ID' => $post->ID );
        foreach ( array( 'title' => 'post_title', 'html' => 'post_content', 'excerpt' => 'post_excerpt' ) as $field => $target ) {
            if ( isset( $input[ $field ] ) ) {
                $data[ $target ] = 'html' === $field ? wp_kses_post( $input[ $field ] ) : sanitize_text_field( $input[ $field ] );
            }
        }
        if ( isset( $input['post_status'] ) ) {
            if ( ! current_user_can( 'publish_posts' ) || ! empty( $post->post_password ) ) {
                return CBIA_Connectivity::error( 'operation_forbidden', 403 );
            }
            $date = 'future' === $input['post_status'] ? self::future_date( $input['post_date_local'] ?? '' ) : current_datetime();
            if ( ! $date ) {
                return CBIA_Connectivity::error( 'invalid_schedule_date', 400 );
            }
            $data['post_status'] = $input['post_status'];
            $data['post_date'] = $date->format( 'Y-m-d H:i:s' );
            $data['post_date_gmt'] = get_gmt_from_date( $data['post_date'] );
            $data['edit_date'] = true;
        }
        if ( count( $data ) === 1 || ( isset( $data['post_content'] ) && ! empty( get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) ) ) {
            return CBIA_Connectivity::error( 'invalid_parameters', 400 );
        }
        if ( isset( $data['post_content'] ) || isset( $data['post_status'] ) ) {
            $quality = CBIA_Article_Quality::publish_report( $data['post_content'] ?? $post->post_content, array(), 0, $post->ID );
            $status = $data['post_status'] ?? $post->post_status;
            if ( ! $quality['valid'] && in_array( $status, array( 'publish', 'future' ), true ) ) {
                return CBIA_Connectivity::error( 'article_review_required', 409 );
            }
            $data['meta_input'][ CBIA_Article_Quality::META ] = $quality;
        }
        $result = wp_update_post( wp_slash( $data ), true );
        return is_wp_error( $result ) ? $result : self::post_summary( get_post( $result ) );
    }

    public static function preview( array $input ) {
        $input['title'] = sanitize_text_field( $input['title'] );
        if ( isset( $input['blog_prompt_profile'] ) && ! array_key_exists( $input['blog_prompt_profile'], cbia_prompt_get_profile_options() ) ) {
            return CBIA_Connectivity::error( 'invalid_profile', 400 );
        }
        if ( ! current_user_can( 'edit_posts' ) || ( ! $input['skip_images'] && ! current_user_can( 'upload_files' ) ) ) {
            return CBIA_Connectivity::error( 'operation_forbidden', 403 );
        }
        $result = cbia_container()->get( 'article_preview_service' )->generate( cbia_enforce_internal_images_cap_on_payload( $input ) );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return array_intersect_key( $result, array_flip( array(
            'title', 'raw_html', 'excerpt', 'meta_description', 'focus_keyphrase', 'tags', 'category_ids', 'tag_ids',
            'featured_attach_id', 'preview_token', 'post_id', 'word_count', 'text_model', 'quality',
        ) ) );
    }

    public static function preview_access( array $input ) {
        if ( ! current_user_can( 'edit_posts' ) || ! current_user_can( 'edit_others_posts' ) || ( 'draft' !== $input['post_status'] && ! current_user_can( 'publish_posts' ) ) ) {
            return CBIA_Connectivity::error( 'operation_forbidden', 403 );
        }
        if ( 'draft' !== $input['post_status'] && empty( $input['confirmed'] ) ) {
            return CBIA_Connectivity::error( 'confirmation_required', 400 );
        }
        if ( 'future' === $input['post_status'] && ! self::future_date( $input['post_date_local'] ?? '' ) ) {
            return CBIA_Connectivity::error( 'invalid_schedule_date', 400 );
        }
        return true;
    }

    public static function save_preview( array $input ) {
        $token = $input['preview_token'];
        unset( $input['preview_token'] );
        if ( isset( $input['title'] ) ) {
            $input['title'] = sanitize_text_field( $input['title'] );
        }
        if ( isset( $input['html'] ) ) {
            $input['html'] = wp_kses_post( $input['html'] );
        }
        $result = cbia_container()->get( 'article_preview_service' )->create_post_from_token( $token, $input );
        return is_wp_error( $result ) ? $result : array( 'post_id' => (int) $result['post_id'] );
    }

    public static function queue_access() {
        return current_user_can( 'publish_posts' ) && current_user_can( 'edit_others_posts' ) && current_user_can( 'upload_files' )
            ? true : CBIA_Connectivity::error( 'operation_forbidden', 403 );
    }

    private static function run_queue( ?array $titles ) {
        if ( null !== $titles && ( in_array( '', $titles, true ) || ( count( $titles ) > 1 && ! cbia_cap_enabled( 'runtime_advanced' ) ) ) ) {
            return CBIA_Connectivity::error( 'invalid_titles', 400 );
        }
        $result = cbia_run_generate_blogs( 1, $titles, true );
        if ( ! empty( $result['locked'] ) || ! empty( $result['blocked'] ) ) {
            return CBIA_Connectivity::error( 'queue_unavailable', 409 );
        }
        return array( 'processed' => (int) ( $result['processed'] ?? 0 ) ) + self::queue_status();
    }

    private static function queue_status(): array {
        $checkpoint = cbia_checkpoint_get();
        return array(
            'running' => ! empty( $checkpoint['running'] ),
            'stopped' => (bool) cbia_check_stop_flag(),
            'paused_on_error' => ! empty( $checkpoint['paused_error'] ),
            'processed_total' => (int) ( $checkpoint['idx'] ?? 0 ),
            'total' => count( (array) ( $checkpoint['queue'] ?? array() ) ),
            'next_event' => (int) wp_next_scheduled( 'cbia_generation_event' ),
        );
    }

    private static function schedule(): array {
        $settings = cbia_get_settings();
        return array(
            'first_local' => (string) ( $settings['first_publication_datetime'] ?? '' ),
            'interval_days' => (int) ( $settings['publication_interval'] ?? 5 ),
            'image_fill' => ! empty( $settings['enable_cron_fill'] ),
            'timezone' => wp_timezone_string(),
        );
    }

    private static function future_date( string $value ): ?DateTimeImmutable {
        $date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, wp_timezone() );
        return $date && $value === $date->format( 'Y-m-d\TH:i' ) && $date > current_datetime()->modify( '+1 minute' ) ? $date : null;
    }

    private static function update_schedule( array $input ) {
        $changes = array( 'publication_interval' => $input['interval_days'] );
        if ( isset( $input['first_local'] ) ) {
            $date = self::future_date( $input['first_local'] );
            if ( '' !== $input['first_local'] && ! $date ) {
                return CBIA_Connectivity::error( 'invalid_schedule_date', 400 );
            }
            $changes['first_publication_datetime'] = $date ? $date->format( 'Y-m-d H:i:s' ) : '';
        }
        if ( isset( $input['image_fill'] ) ) {
            $changes['enable_cron_fill'] = (int) $input['image_fill'];
        }
        cbia_update_settings_merge( $changes );
        return self::schedule();
    }

    private static function provider_status( array $input ): array {
        $provider = $input['provider'];
        $status = cbia_provider_connection_public_state( $provider );
        return array_intersect_key( $status, array_flip( array( 'provider', 'configured', 'status', 'lastSuccess', 'modelsCount' ) ) ) + array(
            'active_text_provider' => cbia_get_text_provider(),
            'active_image_provider' => cbia_get_image_provider(),
            'text_model' => cbia_get_text_model_for_provider( $provider ),
            'image_model' => cbia_get_image_model_for_provider( $provider ),
        );
    }
}
