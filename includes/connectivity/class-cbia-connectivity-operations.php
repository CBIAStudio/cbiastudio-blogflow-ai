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
        $post = array( 'post_id' => self::integer( 1, PHP_INT_MAX ) + array( 'description' => 'WordPress post ID.' ) );
        $read_post = array( 'guard' => static fn( $p ) => self::post_access( $p['post_id'], false ) );
        $edit_post = array( 'guard' => static fn( $p ) => self::post_access( $p['post_id'], true ) );
        $paid = array( 'external' => true );
        $pro = array( 'available' => static fn() => cbia_cap_enabled( 'oldposts' ) );
        $preview = array( 'preview_token' => self::text( 128, 'Token returned by generation-preview for this user.' ) );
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
        $local_date = array( 'type' => 'string', 'maxLength' => 16, 'pattern' => '^(?:\d{4}-\d{2}-\d{2}T\d{2}:\d{2})?$', 'description' => 'YYYY-MM-DDTHH:MM in the site time zone.' );

        return array(
            'diagnostics' => self::tool( 'Connectivity diagnostics', 'Report edition and connector status.', 'read', true, array(), array(), static fn() => array(
                'edition' => cbia_cap_enabled( 'oldposts' ) ? 'pro' : 'base',
                'version' => CBIA_VERSION,
                'abilities_api' => function_exists( 'wp_register_ability' ),
                'integrations' => array_intersect_key( CBIA_Connectivity::config()['channels'] ?? array(), array_flip( CBIA_Connectivity::CHANNELS ) ),
            ) ),
            'title-parse-csv' => self::tool( 'Parse CSV titles', 'Parse the first column of inline CSV with an optional header.', $admin, true,
                array( 'csv' => self::text( 20000 ) ), array( 'csv' ), static fn( $p ) => array(
                    'titles' => array_slice( array_values( array_filter( array_map( 'sanitize_text_field', cbia_ajax_parse_csv_titles( $p['csv'] ) ) ) ), 0, cbia_cap_enabled( 'runtime_advanced' ) ? 100 : 1 ),
                )
            ),
            'title-check' => self::tool( 'Check a title', 'Check whether a title exists and resolve its current prompt profile.', $admin, true, array( 'title' => self::text( 250 ) ), array( 'title' ), static function ( $p ) {
                $title = sanitize_text_field( $p['title'] );
                return array( 'exists' => (bool) cbia_post_exists_by_title( $title ), 'profile' => cbia_get_prompt_profile( cbia_get_settings(), $title ) );
            } ),
            'prompt-profiles' => self::tool( 'List prompt profiles', 'Return available profiles and the current prompt mode.', $admin, true, array(), array(), static function () {
                $settings = cbia_get_settings();
                return array( 'profiles' => cbia_prompt_get_profile_options(), 'mode' => cbia_prompt_get_mode( $settings ), 'profile' => (string) ( $settings['blog_prompt_profile'] ?? '' ) );
            } ),
            'prompt-settings' => self::tool( 'Update prompt settings', 'Set the default profile and custom instructions. Empty instructions clear them.', $admin, false, array(
                'profile' => self::text( 64, 'Profile key from prompt-profiles.' ),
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
            'generation-preview' => self::tool( 'Generate article preview', 'Generate article HTML and SEO fields with a user-scoped token. May incur provider costs.', $admin, false, array(
                'title' => self::text( 250 ),
                'post_language' => self::text( 60 ),
                'post_length_variant' => self::choice( array( 'short', 'medium', 'long' ) ),
                'blog_prompt_profile' => self::text( 64, 'Profile key from prompt-profiles.' ),
                'blog_prompt_custom_instructions' => self::text( 6000 ),
                'include_faq' => array( 'type' => 'boolean' ),
                'include_practical_examples' => array( 'type' => 'boolean' ),
                'skip_images' => array( 'type' => 'boolean', 'default' => true ),
                'images_limit' => self::integer( 1, 4 ),
            ), array( 'title' ), array( self::class, 'preview' ), $paid ),
            'preview-create-post' => self::tool( 'Save, publish or schedule a preview', 'Consume a preview token and save a post. Defaults to draft.', $admin, false, $preview + array(
                'title' => self::text( 250, 'Optional edited title.' ),
                'html' => self::text( 50000, 'Optional edited HTML.' ),
                'post_status' => self::choice( array( 'draft', 'publish', 'future' ), 'draft' ),
                'confirmed' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Required when publishing or scheduling a post.' ),
                'post_date_local' => $local_date,
            ), array( 'preview_token' ), array( self::class, 'save_preview' ), array( 'guard' => array( self::class, 'preview_access' ) ) ),
            'preview-cancel' => self::tool( 'Cancel preview', 'Discard this user’s preview and its temporary media.', $admin, false, $preview, array( 'preview_token' ), static function ( $p ) {
                $result = cbia_container()->get( 'article_preview_service' )->cancel_preview( $p['preview_token'] );
                return is_wp_error( $result ) ? $result : (array) $result;
            }, array( 'destructive' => true ) ),
            'queue-status' => self::tool( 'Read generation queue', 'Read checkpoint counts and the next generation event.', $admin, true, array(), array(), array( self::class, 'queue_status' ) ),
            'queue-start' => self::tool( 'Start generation batch', 'Start generation for explicit titles using the site’s Blog settings. May publish posts and incur costs.', $admin, false,
                $confirmed + array( 'titles' => self::items( self::text( 250 ), 50 ) ), array( 'titles', 'confirmed' ), static fn( $p ) => self::run_queue( array_map( 'sanitize_text_field', $p['titles'] ) ), $publishing
            ),
            'queue-resume' => self::tool( 'Resume generation batch', 'Resume an existing checkpoint. May publish posts and incur costs.', $admin, false, $confirmed, array( 'confirmed' ), static fn() => self::run_queue( null ), $publishing ),
            'queue-stop' => self::tool( 'Pause generation', 'Pause active runs and clear pending generation events. In-flight requests may finish.', $admin, false, array(), array(), static function () {
                cbia_set_generation_paused( true );
                return self::queue_status();
            } ),
            'schedule-get' => self::tool( 'Read publication schedule', 'Read scheduling and image-fill settings.', $admin, true, array(), array(), array( self::class, 'schedule' ) ),
            'schedule-set' => self::tool( 'Update publication schedule', 'Set interval, first publication time and automatic pending image fill.', $admin, false, array(
                'interval_days' => self::integer( 1, 365 ),
                'first_local' => $local_date,
                'image_fill' => array( 'type' => 'boolean' ),
            ), array( 'interval_days' ), array( self::class, 'update_schedule' ), $queue_guard ),
            'image-prompt-get' => self::tool( 'Read image prompt', 'Return a post image override and the configured template.', $admin, true, $image, array( 'post_id', 'type' ), static fn( $p ) => array(
                'template' => cbia_get_image_prompt_template( $p['type'], $p['index'] ),
                'override' => cbia_get_img_prompt_override( $p['post_id'], $p['type'], $p['index'] ),
            ), $read_post ),
            'image-prompt-set' => self::tool( 'Update image prompt', 'Set or clear a specific post image override.', $admin, false, $image + array( 'prompt' => array( 'type' => 'string', 'maxLength' => 6000 ) ), array( 'post_id', 'type', 'prompt' ), static function ( $p ) {
                cbia_set_img_prompt_override( $p['post_id'], $p['type'], $p['index'], sanitize_textarea_field( $p['prompt'] ) );
                return array( 'updated' => true );
            }, $write_image ),
            'image-regenerate' => self::tool( 'Regenerate post image', 'Replace an existing post image slot. May incur costs.', $admin, false, $image, array( 'post_id', 'type' ), static function ( $p ) {
                return current_user_can( 'upload_files' )
                    ? cbia_regenerate_post_image( $p['post_id'], $p['type'], $p['index'] )
                    : CBIA_Connectivity::error( 'operation_forbidden', 403 );
            }, $write_image + $paid ),
            'image-fill-pending' => self::tool( 'Fill pending images', 'Fill pending image slots on a Pro post. May incur costs.', $admin, false, $post + array(
                'limit' => self::integer( 1, 4, 1 ),
            ), array( 'post_id' ), static function ( $p ) {
                if ( ! current_user_can( 'upload_files' ) ) {
                    return CBIA_Connectivity::error( 'operation_forbidden', 403 );
                }
                return array( 'filled' => cbia_fill_pending_images_for_post( $p['post_id'], $p['limit'] ) );
            }, $edit_post + $paid + array( 'available' => static fn() => cbia_cap_enabled( 'internal_images' ) ) ),
            'seo-preview' => self::tool( 'Preview SEO metadata', 'Compute focus keyphrase and meta description locally.', 'edit_posts', true, $post, array( 'post_id' ), static function ( $p ) {
                $post = get_post( $p['post_id'] );
                return array(
                    'focus_keyphrase' => cbia_generate_focus_keyphrase( $post->post_title, $post->post_content ),
                    'meta_description' => cbia_generate_meta_description( $post->post_title, $post->post_content ),
                );
            }, $read_post ),
            'seo-reindex' => self::tool( 'Reindex post in Yoast', 'Refresh Yoast’s index for one post.', $admin, false, $post, array( 'post_id' ), static fn( $p ) => array(
                'reindexed' => (bool) cbia_container()->get( 'yoast_service' )->reindex_post( $p['post_id'] ),
            ), $edit_post ),
            'provider-status' => self::tool( 'Read provider status', 'Read configuration status and model IDs for one provider.', $admin, true, $provider, array( 'provider' ), array( self::class, 'provider_status' ) ),
            'provider-models' => self::tool( 'List provider models', 'Read up to 100 model IDs per capability from the local catalog.', $admin, true, $provider, array( 'provider' ), static fn( $p ) => array(
                'text' => array_slice( array_values( cbia_providers_get_text_model_list( $p['provider'] ) ), 0, 100 ),
                'image' => array_slice( array_values( cbia_providers_get_image_model_list( $p['provider'] ) ), 0, 100 ),
            ) ),
            'provider-select' => self::tool( 'Select provider and model', 'Set the active text or image provider using an ID from provider-models.', $admin, false, $provider + array(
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
            'provider-test' => self::tool( 'Test provider connection', 'Test the saved provider connection and return its public state.', $admin, false, $provider, array( 'provider' ), static function ( $p ) {
                $result = cbia_check_and_record_provider_connection( $p['provider'] );
                return self::provider_status( $p ) + array( 'verified' => ! empty( $result['ok'] ) );
            }, $paid ),
            'provider-sync-models' => self::tool( 'Refresh provider models', 'Refresh the model list from BlogFlow’s local catalog.', $admin, false, $provider, array( 'provider' ), static function ( $p ) {
                $result = cbia_providers_sync_models( $p['provider'] );
                return empty( $result['ok'] ) ? CBIA_Connectivity::error( 'provider_sync_failed', 422 ) : array( 'status' => 'synced', 'count' => (int) $result['count'] );
            } ),
            'oldposts-refresh-seo' => self::tool( 'Update SEO of an older post', 'Refresh SEO fields on an existing post using Pro Oldposts.', $admin, false,
                $post + array( 'overwrite' => array( 'type' => 'boolean', 'default' => false ) ), array( 'post_id' ), static function ( $p ) {
                    cbia_oldposts_recalc_yoast_fields( $p['post_id'], true, true, true, $p['overwrite'] );
                    return array( 'post_id' => $p['post_id'] );
                }, $pro + $edit_post
            ),
            'oldposts-status' => self::tool( 'Read Oldposts progress', 'Read aggregate progress for the current Oldposts run.', $admin, true, array(), array(), static function () {
                $state = cbia_oldposts_get_active_run_state();
                return array(
                    'status' => (string) ( $state['status'] ?? 'idle' ),
                    'processed' => (int) ( $state['processed'] ?? 0 ),
                    'total' => (int) ( $state['total'] ?? 0 ),
                    'failed' => (int) ( $state['fail'] ?? 0 ),
                );
            }, $pro ),
            'oldposts-optimize-title' => self::tool( 'Optimize an older post title', 'Use the Pro Oldposts title optimizer on an edited post. May incur costs.', $admin, false, $post, array( 'post_id' ), static function ( $p ) {
                $result = cbia_oldposts_ai_optimize_title( $p['post_id'] );
                return false === $result ? CBIA_Connectivity::error( 'title_optimization_failed', 422 ) : array( 'updated' => true === $result );
            }, $pro + $edit_post + $paid ),
        );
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
            'featured_attach_id', 'preview_token', 'post_id', 'word_count', 'text_model',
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
