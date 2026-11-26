<?php
/**
 * AI Composer operations shared by the connectivity transports.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CBIA_Connectivity_Composer {
    public static function all(): array {
        $ops = CBIA_Connectivity_Operations::class;
        $id = $ops::integer( 1, PHP_INT_MAX );
        $post = array( 'post_id' => $id );
        $optional_post = array( 'post_id' => $ops::integer( 0, PHP_INT_MAX, 0 ) );
        $text = static fn( int $max ) => array( 'type' => 'string', 'maxLength' => $max );
        $seo = array(
            'focus_keyphrase' => $text( 250 ),
            'meta_description' => $text( 350 ),
        );
        $featured = array( 'featured_attach_id' => $ops::integer( 0, PHP_INT_MAX ) );
        $terms = array(
            'category_ids' => $ops::items( $id, 25 ),
            'tag_ids' => $ops::items( $id, 25 ),
            'tag_names' => $ops::items( $ops::text( 120 ), 25 ),
        );
        $confirmed = array( 'confirmed' => array( 'type' => 'boolean', 'enum' => array( true ) ) );
        $tool = static function ( $label, $description, $read, $fields, $required, $run, $flags = array() ) use ( $ops ) {
            return $ops::tool( $label, $description, 'edit_posts', $read, $fields, $required, $run, $flags + array(
                'available' => static fn() => cbia_cap_enabled( 'composer' ),
            ) );
        };
        $post_guard = array( 'guard' => static fn( $p ) => self::post_guard( $p['post_id'], false ) );
        $apply_guard = array( 'guard' => static fn( $p ) => self::apply_guard( $p, false ) );
        return array(
            'composer-snapshot' => $tool( __( 'Read Composer workspace', 'cbiastudio-blogflow-ai' ), __( 'Read the saved Composer snapshot for an editable post.', 'cbiastudio-blogflow-ai' ), true, $post, array( 'post_id' ), static function ( $p ) {
                $result = cbia_ai_composer_load_snapshot( $p, false );
                if ( ! is_wp_error( $result ) ) {
                    unset( $result['snapshot']['preview_token'] );
                }
                return $result;
            }, $post_guard ),
            'composer-save-snapshot' => $tool( __( 'Save Composer workspace', 'cbiastudio-blogflow-ai' ), __( 'Update supplied snapshot fields for an editable post. Keeps the post content and omitted snapshot fields.', 'cbiastudio-blogflow-ai' ), false, $post + array(
                'snapshot' => array(
                    'type' => 'object',
                    'properties' => $seo + array(
                        'title' => $text( 250 ),
                        'final_html' => $text( 50000 ),
                        'preview_html' => $text( 50000 ),
                        'controls' => array(
                            'type' => 'object',
                            'properties' => array(
                                'length' => $ops::choice( array( 'short', 'medium', 'long' ) ),
                                'language' => $ops::text( 60 ),
                                'internal_style' => $ops::choice( array( 'banner', 'normal' ) ),
                                'internal_images' => $ops::integer( 0, 3 ),
                                'prompt_profile' => $ops::text( 64 ),
                                'include_faq' => array( 'type' => 'boolean' ),
                                'include_practical_examples' => array( 'type' => 'boolean' ),
                            ),
                            'additionalProperties' => false,
                        ),
                    ),
                    'additionalProperties' => false,
                ),
            ), array( 'post_id', 'snapshot' ), array( self::class, 'save_snapshot' ), $post_guard ),
            'composer-generate' => $tool( __( 'Generate with Composer', 'cbiastudio-blogflow-ai' ), __( 'Generate a Composer preview with optional images. An existing post ID is used for duplicate-title checks.', 'cbiastudio-blogflow-ai' ), false,
                $optional_post + array(
                    'title' => $ops::text( 250 ),
                    'post_language' => $ops::text( 60 ),
                    'post_length_variant' => $ops::choice( array( 'short', 'medium', 'long' ) ),
                    'blog_prompt_profile' => $ops::text( 64 ),
                    'blog_prompt_custom_instructions' => $ops::text( 6000 ),
                    'skip_images' => array( 'type' => 'boolean', 'default' => true ),
                    'include_faq' => array( 'type' => 'boolean', 'default' => false ),
                    'include_practical_examples' => array( 'type' => 'boolean' ),
                    'images_limit' => $ops::integer( 1, 4 ),
                    'internal_image_style' => $ops::choice( array( 'banner', 'normal' ) ),
                ),
                array( 'title' ), static function ( $p ) {
                    $p['composer_mode'] = 1;
                    $p['current_post_id'] = $p['post_id'];
                    unset( $p['post_id'] );
                    return CBIA_Connectivity_Operations::preview( $p );
                },
                array( 'external' => true, 'guard' => static fn( $p ) => self::post_guard( $p['post_id'], true ) )
            ),
            'composer-regenerate-image' => $tool( __( 'Regenerate Composer image', 'cbiastudio-blogflow-ai' ), __( 'Generate a featured or internal slot image using a prompt. May incur provider charges.', 'cbiastudio-blogflow-ai' ), false,
                $optional_post + array(
                    'slot_type' => $ops::choice( array( 'featured', 'internal' ) ),
                    'slot_idx' => $ops::integer( 0, 3, 0 ),
                    'prompt' => $ops::text( 6000 ),
                    'title' => $text( 250 ),
                    'section' => $ops::choice( array( 'intro', 'body', 'faq', 'conclusion' ) ),
                    'internal_image_style' => $ops::choice( array( 'banner', 'normal' ) ),
                ),
                array( 'slot_type', 'prompt' ), 'cbia_ai_composer_regenerate_image_slot',
                array( 'external' => true, 'guard' => static function ( $p ) {
                    return current_user_can( 'upload_files' ) ? self::apply_guard( $p, false ) : CBIA_Connectivity::error( 'operation_forbidden', 403 );
                } )
            ),
            'composer-apply-seo' => $tool( __( 'Apply Composer SEO', 'cbiastudio-blogflow-ai' ), __( 'Apply Yoast metadata and optional featured image to the identified post after confirmation.', 'cbiastudio-blogflow-ai' ), false,
                $post + $seo + $featured + $confirmed + array(
                    'seo_title' => $text( 250 ), 'og_title' => $text( 250 ), 'og_description' => $text( 350 ),
                    'tw_title' => $text( 250 ), 'tw_description' => $text( 350 ), 'primary_category' => $id,
                ),
                array( 'post_id', 'confirmed' ), 'cbia_ai_composer_apply_yoast_meta', $apply_guard + array( 'destructive' => true )
            ),
            'composer-apply-terms' => $tool( __( 'Apply Composer categories and tags', 'cbiastudio-blogflow-ai' ), __( 'Set supplied taxonomies or featured image on an editable post after confirmation.', 'cbiastudio-blogflow-ai' ), false,
                $post + $terms + $featured + $confirmed,
                array( 'post_id', 'confirmed' ), 'cbia_ai_composer_apply_terms', $apply_guard + array( 'destructive' => true )
            ),
            'composer-apply-draft' => $tool( __( 'Apply Composer draft', 'cbiastudio-blogflow-ai' ), __( 'Create a draft or update an existing draft with reviewed HTML and optional SEO, media and taxonomies.', 'cbiastudio-blogflow-ai' ), false,
                $optional_post + $terms + $seo + $featured + $confirmed + array(
                    'title' => $ops::text( 250 ),
                    'content_html' => $ops::text( 50000 ),
                    'post_language' => $text( 60 ),
                    'include_faq' => array( 'type' => 'boolean' ),
                    'internal_image_style' => $ops::choice( array( 'banner', 'normal' ) ),
                ),
                array( 'title', 'content_html', 'confirmed' ), static fn( $p ) => cbia_ai_composer_apply_full_post( $p, false ),
                array( 'guard' => static fn( $p ) => self::apply_guard( $p, true ), 'destructive' => true )
            ),
        );
    }

    public static function save_snapshot( array $input ) {
        $result = cbia_ai_composer_load_snapshot( array( 'post_id' => $input['post_id'] ), false );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        $snapshot = array_replace_recursive( $result['snapshot'], $input['snapshot'] );
        $snapshot['updated_at'] = time();
        return cbia_ai_composer_save_snapshot( array(
            'post_id' => $input['post_id'],
            'snapshot' => wp_json_encode( $snapshot ),
        ) );
    }

    private static function post_guard( int $id, bool $allow_new ) {
        return ! $id && $allow_new ? true : CBIA_Connectivity_Operations::post_access( $id, true );
    }

    private static function apply_guard( array $input, bool $draft_only ) {
        $id = $input['post_id'];
        $access = self::post_guard( $id, true );
        if ( true !== $access ) {
            return $access;
        }
        if ( $draft_only && $id && 'draft' !== get_post_status( $id ) ) {
            return CBIA_Connectivity::error( 'draft_required', 409 );
        }
        $attachment_id = $input['featured_attach_id'] ?? 0;
        if ( $attachment_id ) {
            $attachment = get_post( $attachment_id );
            if ( ! $attachment || 'attachment' !== $attachment->post_type || ! wp_attachment_is_image( $attachment_id )
                || ! current_user_can( 'edit_post', $attachment_id )
                || ( $attachment->post_parent && (int) $attachment->post_parent !== $id )
            ) {
                return CBIA_Connectivity::error( 'attachment_forbidden', 403 );
            }
        }
        $taxonomies = array( 'category_ids' => 'category', 'primary_category' => 'category', 'tag_ids' => 'post_tag', 'tag_names' => 'post_tag' );
        foreach ( $taxonomies as $field => $name ) {
            if ( empty( $input[ $field ] ) ) {
                continue;
            }
            $taxonomy = get_taxonomy( $name );
            if ( ! $taxonomy || ! current_user_can( $taxonomy->cap->assign_terms ) || ( 'tag_names' === $field && ! current_user_can( $taxonomy->cap->edit_terms ) ) ) {
                return CBIA_Connectivity::error( 'taxonomy_forbidden', 403 );
            }
            if ( 'tag_names' !== $field ) {
                foreach ( (array) $input[ $field ] as $term_id ) {
                    if ( ! term_exists( $term_id, $name ) ) {
                        return CBIA_Connectivity::error( 'invalid_term', 400 );
                    }
                }
            }
        }
        return true;
    }
}
