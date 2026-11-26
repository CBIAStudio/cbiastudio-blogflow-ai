<?php
/**
 * Inspect and repair image references without calling an AI provider.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CBIA_Image_Repair {
    private const IMAGE_ATTRIBUTES = array( 'src', 'data-src', 'data-lazy-src', 'data-original' );
    private const SRCSETS = array( 'srcset', 'data-srcset', 'data-lazy-srcset' );
    private const IMAGE_META = array(
        '_thumbnail_id' => 'id',
        '_yoast_wpseo_opengraph-image-id' => 'id',
        '_yoast_wpseo_twitter-image-id' => 'id',
        '_yoast_wpseo_opengraph-image' => 'url',
        '_yoast_wpseo_twitter-image' => 'url',
        'rank_math_facebook_image_id' => 'id',
        'rank_math_twitter_image_id' => 'id',
        'rank_math_facebook_image' => 'url',
        'rank_math_twitter_image' => 'url',
    );
    private const BLOCK_ATTRIBUTES = array(
        'image' => array( 'id', 'url' ),
        'cover' => array( 'id', 'url' ),
        'media-text' => array( 'mediaId', 'mediaUrl' ),
        'gallery' => array( 'ids', '' ),
        'site-logo' => array( 'id', 'url' ),
    );
    private const BLOCK_PATTERN = '~^\s*(/?)wp:([\w/-]+)(?:\s+(\{.*\}))?\s*(/?)\s*$~s';
    private const GALLERY_PATTERN = '~(?<!\[)\[gallery\b[^\]]*\]~i';
    private const IDS_PATTERN = '~\b(ids|include)\s*=\s*(["\x27])([\d,\s]+)\2~i';

    public static function attachment_ids( WP_Post $post ): array {
        $ids = array();
        foreach ( self::references( $post ) as $reference ) {
            if ( $reference['id'] ) {
                $ids[] = $reference['id'];
            }
            foreach ( $reference['urls'] as $url ) {
                $id = self::resolve_attachment( $url );
                if ( $id ) {
                    $ids[] = $id;
                }
            }
        }
        return array_values( array_unique( $ids ) );
    }

    public static function validate_article( WP_Post $post, int $featured = 0 ): array {
        $issues = array();
        $ids = array();
        $references = self::references( $post );
        if ( $featured ) {
            $references = array_filter( $references, static fn( $ref ) => $ref['key'] !== '_thumbnail_id' );
            $references[] = self::reference( 'meta', 'featured', 0, $featured, array(), '_thumbnail_id' );
        }
        foreach ( $references as $ref ) {
            $status = self::status( $ref );
            if ( $status !== 'ok' && $status !== 'external_unverified' ) {
                $issues[] = 'image_' . $status;
            }
            if ( $ref['id'] ) {
                $ids[] = $ref['id'];
            }
            foreach ( $ref['urls'] as $url ) {
                $id = self::resolve_attachment( $url );
                if ( $id ) {
                    $ids[] = $id;
                }
            }
        }
        return array( 'issues' => array_values( array_unique( $issues ) ), 'ids' => array_values( array_unique( $ids ) ) );
    }

    public static function audit( int $post_id ) {
        $post = self::editable_post( $post_id );
        if ( is_wp_error( $post ) ) {
            return $post;
        }
        $findings = array();
        $external = 0;
        foreach ( self::references( $post ) as $reference ) {
            $status = self::status( $reference );
            if ( $status === 'external_unverified' ) {
                ++$external;
            } elseif ( $status !== 'ok' ) {
                $url = $reference['urls'][0] ?? '';
                $findings[] = array(
                    'slot_hash' => self::slot( $post, $reference ),
                    'location' => $reference['location'],
                    'attachment_id' => $reference['id'],
                    'url' => self::local_relative_path( $url ) !== '' ? self::clean_url( $url ) : '',
                    'status' => $status,
                );
            }
        }
        $media = array();
        foreach ( self::attachment_ids( $post ) as $id ) {
            $item = self::optimization_info( $id );
            if ( ! is_wp_error( $item ) ) {
                $media[] = $item;
            }
        }
        return array( 'post_id' => $post_id, 'findings' => $findings, 'external_unverified' => $external, 'local_media' => $media );
    }

    public static function optimization_info( int $id ) {
        $url = wp_get_attachment_url( $id );
        $path = self::local_relative_path( $url ?: '' );
        $file = $path !== '' ? self::local_file( $path ) : false;
        if ( ! $file || ! wp_attachment_is_image( $id ) || ! current_user_can( 'read_post', $id ) ) {
            return new WP_Error( 'cbia_image_not_local', __( 'A readable local image is required.', 'cbiastudio-blogflow-ai' ), array( 'status' => 404 ) );
        }
        $size = wp_getimagesize( $file );
        if ( ! $size ) {
            return new WP_Error( 'cbia_image_invalid_original', __( 'The original file is not a supported image.', 'cbiastudio-blogflow-ai' ), array( 'status' => 400 ) );
        }
        $copy = get_post_meta( $id, '_cbia_optimized_media', true );
        return array( 'attachment_id' => $id, 'bytes' => (int) filesize( $file ), 'mime' => $size['mime'], 'width' => $size[0], 'height' => $size[1], 'optimized_id' => (int) ( $copy['attachment_id'] ?? 0 ), 'original_id' => (int) get_post_meta( $id, '_cbia_optimized_from', true ) );
    }

    public static function optimize( int $id, bool $dry_run ) {
        if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $id ) ) {
            return new WP_Error( 'cbia_image_forbidden', __( 'You cannot use that media item.', 'cbiastudio-blogflow-ai' ), array( 'status' => 403 ) );
        }
        $info = self::optimization_info( $id );
        if ( is_wp_error( $info ) ) {
            return $info;
        }
        $lock = 'cbia_media_optimize_' . $id;
        if ( ! $dry_run && ! add_option( $lock, 1, '', false ) ) {
            return new WP_Error( 'cbia_image_optimization_in_progress', __( 'This attachment is already being optimized.', 'cbiastudio-blogflow-ai' ), array( 'status' => 409 ) );
        }
        try {
            return self::prepare_optimization( $info, $dry_run );
        } finally {
            if ( ! $dry_run ) {
                delete_option( $lock );
            }
        }
    }

    private static function prepare_optimization( array $info, bool $dry_run ) {
        $id = $info['attachment_id'];
        $path = self::local_relative_path( wp_get_attachment_url( $id ) );
        $file = self::local_file( $path );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Source is a verified local upload, never a remote URL.
        $bytes = $file && $info['bytes'] <= 24 * 1024 * 1024 ? file_get_contents( $file ) : false;
        if ( ! is_string( $bytes ) ) {
            return new WP_Error( 'cbia_image_invalid_original', __( 'The original file is not a supported image.', 'cbiastudio-blogflow-ai' ), array( 'status' => 400 ) );
        }
        $encoded = cbia_optimize_image_bytes( $bytes, 'internal' );
        if ( is_wp_error( $encoded ) ) {
            return $encoded;
        }
        $encoded_size = strlen( $encoded['bytes'] );
        $result = array_merge( $info, array( 'optimized_bytes' => $encoded_size, 'saved_bytes' => max( 0, strlen( $bytes ) - $encoded_size ), 'optimized_mime' => $encoded['mime'], 'dry_run' => $dry_run, 'optimized_id' => 0 ) );
        if ( $dry_run || $result['saved_bytes'] === 0 ) {
            return $result;
        }
        $hash = hash( 'sha256', $encoded['bytes'] );
        $previous = (array) get_post_meta( $id, '_cbia_optimized_media', true );
        $verified = ! empty( $previous['attachment_id'] ) && ( $previous['hash'] ?? '' ) === $hash
            ? self::optimization_info( (int) $previous['attachment_id'] ) : null;
        if ( is_array( $verified ) && $verified['bytes'] === $encoded_size ) {
            add_post_meta( $verified['attachment_id'], '_cbia_optimized_from', $id, true );
            $result['optimized_id'] = $verified['attachment_id'];
            return $result;
        }
        list( $new_id ) = cbia_upload_image_to_media( $encoded['bytes'], get_the_title( $id ), 'optimized', get_post_meta( $id, '_wp_attachment_image_alt', true ), array( 'mime' => $encoded['mime'], 'target_bytes' => $encoded_size ) );
        if ( ! $new_id ) {
            return new WP_Error( 'cbia_image_optimization_failed', __( 'The optimized attachment could not be saved.', 'cbiastudio-blogflow-ai' ), array( 'status' => 500 ) );
        }
        update_post_meta( $id, '_cbia_optimized_media', array( 'attachment_id' => (int) $new_id, 'hash' => $hash ) );
        add_post_meta( (int) $new_id, '_cbia_optimized_from', $id, true );
        CBIA_Media_Lifecycle::log( 'attachment_optimized', (int) $new_id, 'source_' . $id );
        $result['optimized_id'] = (int) $new_id;
        return $result;
    }

    public static function swap_optimized_copy( int $post_id, int $original_id, bool $restore ) {
        $post = self::editable_post( $post_id );
        if ( is_wp_error( $post ) ) {
            return $post;
        }
        if ( ! current_user_can( 'upload_files' ) ) {
            return new WP_Error( 'cbia_image_forbidden', __( 'You cannot use that media item.', 'cbiastudio-blogflow-ai' ), array( 'status' => 403 ) );
        }
        $copy_id = (int) ( get_post_meta( $original_id, '_cbia_optimized_media', true )['attachment_id'] ?? 0 );
        $old = $restore ? $copy_id : $original_id;
        $new = $restore ? $original_id : $copy_id;
        if ( ! $old || ! $new || is_wp_error( self::optimization_info( $new ) ) || ! current_user_can( 'edit_post', $new ) ) {
            return self::stale();
        }
        $mapping = array( $old => $new );
        list( $html, $changes ) = self::reconcile_markup( $post->post_content, $mapping );
        if ( $changes && get_post_field( 'post_content', $post_id, 'raw' ) !== $post->post_content ) {
            return self::stale();
        }
        if ( $html !== $post->post_content ) {
            $saved = wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_content' => $html ) ), true );
            if ( is_wp_error( $saved ) || ! $saved || get_post_field( 'post_content', $post_id, 'raw' ) !== $html ) {
                return is_wp_error( $saved ) ? $saved : self::stale();
            }
        }
        $old_thumb = (int) get_post_thumbnail_id( $post_id );
        $featured = $old_thumb === $old && update_post_meta( $post_id, '_thumbnail_id', $new, $old );
        if ( $changes || $featured ) {
            self::reconcile_state( $post_id, $post->post_content, $html, $mapping, $featured ? array( $old, $new ) : array() );
            CBIA_Media_Lifecycle::log( 'reference_swapped', $new, 'post_' . $post_id );
        }
        return array( 'post_id' => $post_id, 'changed' => (bool) ( $changes || $featured ), 'attachment_id' => $new );
    }

    public static function reconcile( int $post_id ) {
        $post = self::editable_post( $post_id );
        if ( is_wp_error( $post ) ) {
            return $post;
        }
        if ( ! current_user_can( 'upload_files' ) ) {
            return new WP_Error( 'cbia_image_forbidden', __( 'You cannot use that media item.', 'cbiastudio-blogflow-ai' ), array( 'status' => 403 ) );
        }
        $original_html = $post->post_content;
        list( $html, $changes ) = self::reconcile_markup( $original_html );
        if ( $changes ) {
            if ( get_post_field( 'post_content', $post_id, 'raw' ) !== $original_html ) {
                return self::stale();
            }
            $saved = wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_content' => $html ) ), true );
            if ( is_wp_error( $saved ) || get_post_field( 'post_content', $post_id, 'raw' ) !== $html ) {
                return is_wp_error( $saved ) ? $saved : self::stale();
            }
        }
        $mapping = array();
        foreach ( $changes as $change ) {
            $mapping[ $change['from_id'] ][ $change['to_id'] ] = $change['to_id'];
            CBIA_Media_Lifecycle::log( 'reference_reconciled', $change['to_id'], 'post_' . $post_id );
        }
        $active_ids = array_column( self::markup_references( 'post_content', $html ), 'id' );
        $resolved = array();
        foreach ( $mapping as $old => $options ) {
            if ( count( $options ) === 1 && ! in_array( $old, $active_ids, true ) ) {
                $resolved[ $old ] = reset( $options );
            }
        }
        $thumb = (int) get_post_thumbnail_id( $post_id );
        $descs = cbia_get_post_image_descs( $post_id );
        $old_thumb = (int) ( $descs['featured']['attach_id'] ?? 0 );
        $thumb_changed = $old_thumb && $thumb && $old_thumb !== $thumb && ! is_wp_error( self::optimization_info( $thumb ) );
        self::reconcile_state( $post_id, $original_html, $html, $resolved, $thumb_changed ? array( $old_thumb, $thumb ) : array() );
        return array( 'post_id' => $post_id, 'changes' => $changes, 'featured_reconciled' => (bool) $thumb_changed );
    }

    private static function reconcile_markup( string $html, array $mapping = array() ): array {
        $references = array_column( array_filter( self::markup_references( 'post_content', $html ), static fn( $r ) => $r['location'] === 'image' ), null, 'index' );
        $processor = new WP_HTML_Tag_Processor( $html );
        $changes = $blocks = array();
        $index = 0;
        while ( $processor->next_tag( 'IMG' ) ) {
            $ref = $references[ ++$index ] ?? null;
            $src = $processor->get_attribute( 'src' );
            $current = is_string( $src ) ? self::resolve_attachment( $src ) : 0;
            $old = $ref['id'] ?? 0;
            if ( ! $old && isset( $mapping[ $current ] ) ) {
                $old = $current;
            }
            if ( $current === $old && isset( $mapping[ $old ] ) ) {
                $new = $mapping[ $old ];
                $new_src = wp_get_attachment_url( $new );
                if ( ! $new_src || is_wp_error( self::optimization_info( $new ) ) ) {
                    continue;
                }
                $current = $new;
                $src = $new_src;
                $processor->set_attribute( 'src', $src );
            }
            if ( ! $old || ! $current || is_wp_error( self::optimization_info( $current ) ) ) {
                continue;
            }
            $block = $ref['block'] ?? null;
            if ( $current === $old && ( ! $block || $block['id'] === $current ) ) {
                continue;
            }
            foreach ( array( 'data-cbia-attach', 'data-attachment-id' ) as $attribute ) {
                if ( $processor->get_attribute( $attribute ) !== null ) {
                    $processor->set_attribute( $attribute, (string) $current );
                }
            }
            $processor->remove_class( 'wp-image-' . $old );
            $processor->add_class( 'wp-image-' . $current );
            foreach ( array_slice( self::IMAGE_ATTRIBUTES, 1 ) as $attribute ) {
                $value = $processor->get_attribute( $attribute );
                if ( is_string( $value ) && self::resolve_attachment( $value ) === $old ) {
                    $processor->set_attribute( $attribute, $src );
                }
            }
            foreach ( self::SRCSETS as $attribute ) {
                $value = $processor->get_attribute( $attribute );
                $old_url = wp_get_attachment_url( $old );
                if ( is_string( $value ) && $old_url && array_filter( explode( ',', $value ), static function ( $entry ) use ( $old ) {
                    $url = preg_split( '/\s+/', trim( $entry ), 2 )[0];
                    return self::resolve_attachment( $url ) === $old;
                } ) ) {
                    $processor->remove_attribute( $attribute );
                }
            }
            if ( $block ) {
                $blocks[] = array( $block, $current, $src );
            }
            $changes[] = array( 'from_id' => $old === $current ? $block['id'] : $old, 'to_id' => $current );
        }
        $updated = $processor->get_updated_html();
        foreach ( $blocks as list( $block, $current, $src ) ) {
            $updated = self::replace_block( $updated, $block, $current, $src ) ?? $updated;
        }
        return array( $updated, $changes );
    }

    private static function reconcile_state( int $post_id, string $before, string $html, array $mapping, array $featured ): void {
        $descs = cbia_get_post_image_descs( $post_id );
        $original_descs = $descs;
        foreach ( $descs['internal'] as &$row ) {
            $row['attach_id'] = $mapping[ $row['attach_id'] ] ?? $row['attach_id'];
        }
        unset( $row );
        if ( $featured ) {
            list( $old, $current ) = $featured;
            $descs['featured']['attach_id'] = $current;
            foreach ( self::IMAGE_META as $key => $kind ) {
                if ( $key === '_thumbnail_id' ) {
                    continue;
                }
                $previous = get_post_meta( $post_id, $key, true );
                if ( $previous && ( $kind === 'id' ? (int) $previous : self::resolve_attachment( (string) $previous ) ) === $old ) {
                    update_post_meta( $post_id, $key, $kind === 'id' ? (string) $current : wp_get_attachment_url( $current ), $previous );
                }
            }
        }
        if ( $original_descs !== $descs ) {
            cbia_set_post_image_descs( $post_id, $descs );
        }

        $snapshot = get_post_meta( $post_id, '_cbia_ai_composer_snapshot', true );
        if ( is_array( $snapshot ) ) {
            $original_snapshot = $snapshot;
            foreach ( array( 'final_html', 'preview_html' ) as $field ) {
                if ( ( $snapshot[ $field ] ?? '' ) === $before ) {
                    $snapshot[ $field ] = $html;
                } elseif ( ! empty( $snapshot[ $field ] ) ) {
                    list( $snapshot[ $field ] ) = self::reconcile_markup( $snapshot[ $field ], $mapping );
                }
            }
            if ( $featured && (int) ( $snapshot['featured_attach_id'] ?? 0 ) === $featured[0] ) {
                $snapshot['featured_attach_id'] = $featured[1];
                $snapshot['featured']['attach_id'] = $featured[1];
                $snapshot['featured']['url'] = wp_get_attachment_url( $featured[1] );
            }
            foreach ( $snapshot['internal_images'] ?? array() as $index => $row ) {
                $id = $mapping[ $row['attach_id'] ?? 0 ] ?? 0;
                if ( $id ) {
                    $snapshot['internal_images'][ $index ]['attach_id'] = $id;
                    $snapshot['internal_images'][ $index ]['url'] = wp_get_attachment_url( $id );
                }
            }
            if ( $snapshot !== $original_snapshot ) {
                update_post_meta( $post_id, '_cbia_ai_composer_snapshot', wp_slash( $snapshot ), $original_snapshot );
            }
        }

        $pending = cbia_extract_pending_markers( $html );
        $known = array_count_values( array_map( static fn( $mark ) => cbia_sanitize_alt_from_desc( $mark['desc'] ), $pending ) );
        $stored = get_post_meta( $post_id, '_cbia_pending_images_list', true );
        $list = is_string( $stored ) ? json_decode( $stored, true ) : null;
        if ( is_array( $list ) ) {
            foreach ( $list as &$row ) {
                $desc = (string) ( $row['desc'] ?? '' );
                if ( ( $row['status'] ?? '' ) === 'pending' && empty( $known[ $desc ] ) ) {
                    $row['status'] = 'superseded';
                } elseif ( ( $row['status'] ?? '' ) === 'pending' ) {
                    --$known[ $desc ];
                }
                if ( isset( $mapping[ (int) ( $row['attach_id'] ?? 0 ) ] ) ) {
                    $row['attach_id'] = $mapping[ $row['attach_id'] ];
                }
            }
            unset( $row );
            update_post_meta( $post_id, '_cbia_pending_images_list', wp_slash( wp_json_encode( $list ) ), $stored );
        }
        if ( $pending || metadata_exists( 'post', $post_id, '_cbia_pending_images' ) ) {
            update_post_meta( $post_id, '_cbia_pending_images', (string) count( $pending ) );
        }
        if ( ( $mapping || $featured ) && function_exists( 'cbia_yoast_try_reindex_post' ) ) {
            cbia_yoast_try_reindex_post( $post_id );
        }
    }

    public static function repair( int $post_id, string $slot, int $replacement_id ) {
        $post = self::editable_post( $post_id );
        if ( is_wp_error( $post ) ) {
            return $post;
        }
        if ( ! current_user_can( 'upload_files' ) ) {
            return new WP_Error( 'cbia_image_forbidden', __( 'You cannot use that media item.', 'cbiastudio-blogflow-ai' ), array( 'status' => 403 ) );
        }
        foreach ( self::references( $post ) as $reference ) {
            if ( ! hash_equals( self::slot( $post, $reference ), $slot ) ) {
                continue;
            }
            if ( in_array( self::status( $reference ), array( 'ok', 'external_unverified' ), true ) ) {
                break;
            }
            $recover_original = ( $replacement_id === 0 );
            if ( $recover_original ) {
                $replacement_id = self::restore_attachment( $reference );
                if ( is_wp_error( $replacement_id ) ) {
                    return $replacement_id;
                }
            }
            if ( ! current_user_can( 'edit_post', $replacement_id ) ) {
                return new WP_Error( 'cbia_image_forbidden', __( 'You cannot use that media item.', 'cbiastudio-blogflow-ai' ), array( 'status' => 403 ) );
            }
            $replacement_url = wp_get_attachment_url( $replacement_id );
            if ( ! $replacement_url || self::status( array( 'id' => $replacement_id, 'urls' => array( $replacement_url ) ) ) !== 'ok' ) {
                return new WP_Error( 'cbia_image_invalid_replacement', __( 'Choose a readable image from the local Media Library.', 'cbiastudio-blogflow-ai' ), array( 'status' => 400 ) );
            }
            $result = $recover_original && self::status( $reference ) === 'ok'
                ? true
                : self::replace( $post, $reference, $slot, $replacement_id, $replacement_url );
            if ( is_wp_error( $result ) ) {
                return $result;
            }
            CBIA_Media_Lifecycle::promote( $replacement_id, $post_id );
            self::sync_descriptions( $post_id, $reference, $replacement_id );
            CBIA_Media_Lifecycle::log( 'reference_repaired', $replacement_id, 'post_' . $post_id . '_' . $reference['location'] );
            return array( 'post_id' => $post_id, 'replacement_id' => $replacement_id, 'repaired' => true );
        }
        return self::stale();
    }

    private static function sync_descriptions( int $post_id, array $reference, int $replacement_id ): void {
        if ( ! function_exists( 'cbia_get_post_image_descs' ) || in_array( $reference['location'], array( 'metadata', 'gallery' ), true ) ) {
            return;
        }
        $original = $reference['id'];
        if ( ! $original && ! empty( $reference['urls'][0] ) ) {
            $original = self::resolve_attachment( $reference['urls'][0] );
        }
        $descs = cbia_get_post_image_descs( $post_id );
        $changed = false;
        if ( $reference['location'] === 'featured' && ! empty( $descs['featured'] ) && (int)$descs['featured']['attach_id'] === $original ) {
            $descs['featured']['attach_id'] = $replacement_id;
            $changed = true;
        } elseif ( $original ) {
            foreach ( $descs['internal'] as &$desc ) {
                if ( (int)$desc['attach_id'] === $original ) {
                    $desc['attach_id'] = $replacement_id;
                    $changed = true;
                    break;
                }
            }
            unset( $desc );
        }
        if ( $changed ) {
            cbia_set_post_image_descs( $post_id, $descs );
        }
    }

    private static function restore_attachment( array $reference ) {
        // Only restore the primary image URL. A surviving thumbnail is not the original.
        $url = $reference['urls'][0] ?? '';
        $relative = self::local_relative_path( $url );
        $file = $relative !== '' ? self::local_file( $relative ) : false;
        if ( ! $file ) {
            return new WP_Error( 'cbia_image_original_unavailable', __( 'The original file is unavailable. Upload a backup or choose a replacement from the Media Library.', 'cbiastudio-blogflow-ai' ), array( 'status' => 409 ) );
        }
        $existing = self::resolve_attachment( $url );
        if ( $existing ) {
            return $existing;
        }
        $lock = 'cbia_image_restore_' . md5( $relative );
        if ( ! add_option( $lock, 1, '', false ) ) {
            return new WP_Error( 'cbia_image_restore_in_progress', __( 'Another request is recovering this image. Run the audit again.', 'cbiastudio-blogflow-ai' ), array( 'status' => 409 ) );
        }
        try {
            return self::register_original( $url, $file, $relative );
        } finally {
            delete_option( $lock );
        }
    }

    private static function register_original( string $url, string $file, string $relative ) {
        $existing = self::resolve_attachment( $url );
        if ( $existing ) {
            return $existing;
        }
        $type = wp_check_filetype_and_ext( $file, wp_basename( $file ) );
        if ( empty( $type['type'] ) || strpos( $type['type'], 'image/' ) !== 0 || ! wp_get_image_mime( $file ) ) {
            return new WP_Error( 'cbia_image_invalid_original', __( 'The original file is not a supported image.', 'cbiastudio-blogflow-ai' ), array( 'status' => 400 ) );
        }
        $id = wp_insert_attachment( array(
            'post_title' => sanitize_text_field( pathinfo( $file, PATHINFO_FILENAME ) ),
            'post_mime_type' => $type['type'],
            'guid' => esc_url_raw( trailingslashit( wp_get_upload_dir()['baseurl'] ) . $relative ),
        ), $file, 0, true );
        if ( ! is_wp_error( $id ) ) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
        }
        return $id;
    }

    private static function editable_post( int $post_id ) {
        $post = get_post( $post_id );
        if ( ! $post || in_array( $post->post_type, array( 'attachment', 'revision' ), true ) ) {
            return new WP_Error( 'cbia_image_post_missing', __( 'Content not found.', 'cbiastudio-blogflow-ai' ), array( 'status' => 404 ) );
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return new WP_Error( 'cbia_image_forbidden', __( 'You cannot edit this content.', 'cbiastudio-blogflow-ai' ), array( 'status' => 403 ) );
        }
        return $post;
    }

    private static function stale(): WP_Error {
        return new WP_Error( 'cbia_image_reference_changed', __( 'This image reference changed. Run the audit again.', 'cbiastudio-blogflow-ai' ), array( 'status' => 409 ) );
    }

    private static function reference( string $field, string $location, int $index, int $id, array $urls, string $key = '', int $item = 0 ): array {
        return array( 'field' => $field, 'location' => $location, 'index' => $index, 'id' => $id, 'urls' => array_values( array_unique( $urls ) ), 'key' => $key, 'item' => $item );
    }

    private static function references( WP_Post $post ): array {
        $references = array();
        foreach ( array( 'post_content', 'post_excerpt' ) as $field ) {
            $references = array_merge( $references, self::markup_references( $field, $post->$field ) );
            preg_match_all( self::GALLERY_PATTERN, $post->$field, $galleries );
            foreach ( $galleries[0] as $index => $gallery ) {
                if ( preg_match( self::IDS_PATTERN, $gallery, $args ) ) {
                    foreach ( explode( ',', $args[3] ) as $item => $id ) {
                        if ( absint( $id ) ) {
                            $references[] = self::reference( $field, 'gallery', $index, absint( $id ), array(), $args[1], $item );
                        }
                    }
                }
            }
        }
        foreach ( self::IMAGE_META as $key => $kind ) {
            $value = get_post_meta( $post->ID, $key, true );
            if ( is_scalar( $value ) && $value ) {
                $references[] = self::reference( 'meta', $key === '_thumbnail_id' ? 'featured' : 'metadata', 0, $kind === 'id' ? absint( $value ) : 0, $kind === 'url' ? array( (string) $value ) : array(), $key );
            }
        }
        return $references;
    }

    private static function markup_references( string $field, string $html ): array {
        $tags = new WP_HTML_Tag_Processor( $html );
        $references = array();
        $stack = array();
        $comment = 0;
        $image = 0;
        while ( $tags->next_token() ) {
            if ( $tags->get_token_type() === '#comment' ) {
                ++$comment;
                if ( ! preg_match( self::BLOCK_PATTERN, $tags->get_modifiable_text(), $match ) ) {
                    continue;
                }
                if ( $match[1] === '/' ) {
                    if ( $stack && end( $stack )['name'] === $match[2] ) {
                        array_pop( $stack );
                    }
                    continue;
                }
                $block = array( 'name' => $match[2], 'single' => null );
                $attributes = json_decode( $match[3] ?? '', true );
                if ( isset( self::BLOCK_ATTRIBUTES[ $match[2] ] ) && is_array( $attributes )
                    && ( $match[2] !== 'media-text' || ( $attributes['mediaType'] ?? 'image' ) === 'image' ) ) {
                    list( $id_key, $url_key ) = self::BLOCK_ATTRIBUTES[ $match[2] ];
                    $url = is_string( $attributes[ $url_key ] ?? null ) ? $attributes[ $url_key ] : '';
                    foreach ( array_values( (array) ( $attributes[ $id_key ] ?? 0 ) ) as $item => $id ) {
                        $id = is_scalar( $id ) ? absint( $id ) : 0;
                        if ( $id || $url !== '' ) {
                            $references[] = self::reference( $field, 'block', $comment, $id, $url !== '' ? array( $url ) : array(), $id_key, $item );
                            if ( $id_key !== 'ids' ) {
                                $block['single'] = array_key_last( $references );
                            }
                        }
                    }
                }
                if ( ( $match[4] ?? '' ) !== '/' ) {
                    $stack[] = $block;
                }
                continue;
            }
            if ( $tags->get_tag() !== 'IMG' || $tags->is_tag_closer() ) {
                continue;
            }
            ++$image;
            $urls = self::tag_urls( $tags );
            $id = absint( $tags->get_attribute( 'data-cbia-attach' ) ) ?: absint( $tags->get_attribute( 'data-attachment-id' ) );
            if ( ! $id && preg_match( '~(?:^|\s)wp-image-(\d+)(?=\s|$)~', (string) $tags->get_attribute( 'class' ), $match ) ) {
                $id = (int) $match[1];
            }
            $block = $stack ? end( $stack )['single'] : null;
            $linked = $block !== null ? ( $references[ $block ] ?? null ) : null;
            if ( $linked && ( ( $id && $id === $linked['id'] ) || array_intersect( $urls, $linked['urls'] ) || ( $stack && end( $stack )['name'] === 'image' ) ) ) {
                $reference = self::reference( $field, 'image', $image, $id ?: $linked['id'], array_merge( $urls, $linked['urls'] ) );
                $reference['block'] = $linked;
                $references[ $block ] = $reference;
            } elseif ( $id || $urls ) {
                $references[] = self::reference( $field, 'image', $image, $id, $urls );
            }
        }
        return $references;
    }

    private static function tag_urls( WP_HTML_Tag_Processor $tag ): array {
        $urls = array();
        foreach ( self::IMAGE_ATTRIBUTES as $attribute ) {
            $value = $tag->get_attribute( $attribute );
            if ( is_string( $value ) && trim( $value ) !== '' && ! preg_match( '~^(data|blob):~i', $value ) ) {
                $urls[] = trim( $value );
            }
        }
        foreach ( self::SRCSETS as $attribute ) {
            $value = $tag->get_attribute( $attribute );
            if ( ! is_string( $value ) || preg_match( '~(?:^|\s)data:~i', $value ) ) {
                continue;
            }
            foreach ( explode( ',', $value ) as $candidate ) {
                $url = preg_split( '/\s+/', trim( $candidate ), 2 )[0];
                if ( $url !== '' ) {
                    $urls[] = $url;
                }
            }
        }
        return $urls;
    }

    private static function slot( WP_Post $post, array $reference ): string {
        $revision = $reference['field'] === 'meta' ? get_post_meta( $post->ID, $reference['key'], true ) : $post->{$reference['field']};
        return hash( 'sha256', wp_json_encode( array( $post->ID, $revision, $reference ) ) );
    }

    private static function status( array $reference ): string {
        $id = $reference['id'];
        if ( $id && ! wp_attachment_is_image( $id ) ) {
            return 'attachment_missing';
        }
        $urls = $reference['urls'];
        $attachment_url = $id ? wp_get_attachment_url( $id ) : '';
        if ( $id && ! $attachment_url ) {
            return 'file_missing';
        }
        if ( $attachment_url ) {
            $urls[] = $attachment_url;
        }
        $external = false;
        $missing_attachment = false;
        foreach ( array_unique( $urls ) as $url ) {
            $relative = self::local_relative_path( $url );
            if ( $relative === '' ) {
                $external = true;
                continue;
            }
            if ( ! self::local_file( $relative ) ) {
                return 'file_missing';
            }
            $missing_attachment = $missing_attachment || ( ! $id && ! self::resolve_attachment( $url ) );
        }
        if ( $missing_attachment ) {
            return 'reference_without_attachment';
        }
        return $external ? 'external_unverified' : 'ok';
    }

    private static function local_file( string $relative ) {
        $base = realpath( wp_get_upload_dir()['basedir'] );
        $file = $base ? realpath( $base . DIRECTORY_SEPARATOR . $relative ) : false;
        if ( ! $file || strpos( wp_normalize_path( $file ), trailingslashit( wp_normalize_path( $base ) ) ) !== 0 || ! is_file( $file ) || ! is_readable( $file ) ) {
            return false;
        }
        return wp_normalize_path( $file );
    }

    private static function clean_url( string $url ): string {
        return preg_split( '~[?#]~', trim( $url ), 2 )[0];
    }

    private static function local_relative_path( string $url ): string {
        $base = wp_parse_url( wp_get_upload_dir()['baseurl'] );
        $target = wp_parse_url( self::clean_url( $url ) );
        if ( ! is_array( $target ) || empty( $target['path'] ) || empty( $base['host'] ) ||
            ( isset( $target['host'] ) && ( strcasecmp( $target['host'], $base['host'] ) !== 0 || ( $target['port'] ?? null ) !== ( $base['port'] ?? null ) ) ) ||
            ( isset( $target['scheme'] ) && ! in_array( strtolower( $target['scheme'] ), array( 'http', 'https' ), true ) ) ) {
            return '';
        }
        $prefix = trailingslashit( rawurldecode( $base['path'] ?? '/' ) );
        $path = rawurldecode( $target['path'] );
        if ( strpos( $path, $prefix ) !== 0 ) {
            return '';
        }
        $relative = substr( $path, strlen( $prefix ) );
        return preg_match( '~(?:^|/)\.{1,2}(?:/|$)|[\\\\\x00-\x1f]~', $relative ) ? '' : $relative;
    }

    private static function resolve_attachment( string $url ): int {
        $relative = self::local_relative_path( $url );
        if ( $relative === '' ) {
            return 0;
        }
        $base = trailingslashit( wp_get_upload_dir()['baseurl'] );
        $id = (int) attachment_url_to_postid( $base . $relative );
        if ( $id ) {
            return $id;
        }
        $original = preg_replace( '~\-\d+x\d+(?=\.[^.]+$)~', '', $relative );
        if ( $original === $relative ) {
            return 0;
        }
        foreach ( array( $original, preg_replace( '~(?=\.[^.]+$)~', '-scaled', $original, 1 ) ) as $candidate ) {
            $id = (int) attachment_url_to_postid( $base . $candidate );
            if ( $id ) {
                $sizes = (array) ( wp_get_attachment_metadata( $id )['sizes'] ?? array() );
                if ( in_array( wp_basename( $relative ), array_column( $sizes, 'file' ), true ) ) {
                    return $id;
                }
            }
        }
        return 0;
    }

    private static function replace( WP_Post $post, array $reference, string $slot, int $id, string $url ) {
        $field = $reference['field'];
        if ( $field === 'meta' ) {
            $key = $reference['key'];
            $old = get_post_meta( $post->ID, $key, true );
            $value = self::IMAGE_META[ $key ] === 'id' ? $id : $url;
            if ( ! hash_equals( $slot, hash( 'sha256', wp_json_encode( array( $post->ID, $old, $reference ) ) ) ) ||
                ! update_post_meta( $post->ID, $key, $value, $old ) ) {
                return self::stale();
            }
            return true;
        }
        $html = $post->$field;
        if ( $reference['location'] === 'image' ) {
            $tags = new WP_HTML_Tag_Processor( $html );
            $index = 0;
            while ( $tags->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
                if ( ++$index !== $reference['index'] ) {
                    continue;
                }
                $tags->set_attribute( 'src', $url );
                foreach ( array_slice( self::IMAGE_ATTRIBUTES, 1 ) as $attribute ) {
                    if ( $tags->get_attribute( $attribute ) !== null ) {
                        $tags->set_attribute( $attribute, $url );
                    }
                }
                foreach ( self::SRCSETS as $attribute ) {
                    $tags->remove_attribute( $attribute );
                }
                if ( $tags->get_attribute( 'data-attachment-id' ) !== null ) {
                    $tags->set_attribute( 'data-attachment-id', (string) $id );
                }
                if ( $tags->get_attribute( 'data-cbia-attach' ) !== null ) {
                    $tags->set_attribute( 'data-cbia-attach', (string) $id );
                }
                $classes = (string) $tags->get_attribute( 'class' );
                $classes = preg_replace( '~(?:^|(?<=\s))wp-image-\d+(?=\s|$)~', 'wp-image-' . $id, $classes );
                if ( $classes !== (string) $tags->get_attribute( 'class' ) ) {
                    $tags->set_attribute( 'class', $classes );
                }
                break;
            }
            $html = $tags->get_updated_html();
            if ( isset( $reference['block'] ) ) {
                $html = self::replace_block( $html, $reference['block'], $id, $url );
            }
        } elseif ( $reference['location'] === 'block' ) {
            $html = self::replace_block( $html, $reference, $id, $url );
        } else {
            $index = 0;
            $html = preg_replace_callback( self::GALLERY_PATTERN, static function ( $match ) use ( &$index, $reference, $id ) {
                if ( $index++ !== $reference['index'] ) {
                    return $match[0];
                }
                return preg_replace_callback( self::IDS_PATTERN, static function ( $args ) use ( $reference, $id ) {
                    $ids = explode( ',', $args[3] );
                    $ids[ $reference['item'] ] = $id;
                    return $args[1] . '=' . $args[2] . implode( ',', $ids ) . $args[2];
                }, $match[0], 1 );
            }, $html );
        }
        if ( $html === null || $html === $post->$field || get_post_field( $field, $post->ID, 'raw' ) !== $post->$field ) {
            return self::stale();
        }
        return wp_update_post( wp_slash( array( 'ID' => $post->ID, $field => $html ) ), true );
    }

    private static function replace_block( string $html, array $reference, int $id, string $url ): ?string {
        $tags = new WP_HTML_Tag_Processor( $html );
        $index = 0;
        while ( $tags->next_token() ) {
            if ( $tags->get_token_type() !== '#comment' || ++$index !== $reference['index'] ) {
                continue;
            }
            $comment = $tags->get_modifiable_text();
            if ( ! preg_match( self::BLOCK_PATTERN, $comment, $match ) ) {
                return null;
            }
            $attributes = json_decode( $match[3], true );
            list( $id_key, $url_key ) = self::BLOCK_ATTRIBUTES[ $match[2] ];
            if ( is_array( $attributes[ $id_key ] ?? null ) ) {
                $attributes[ $id_key ][ $reference['item'] ] = $id;
            } else {
                $attributes[ $id_key ] = $id;
            }
            if ( $url_key !== '' && isset( $attributes[ $url_key ] ) ) {
                $attributes[ $url_key ] = $url;
            }
            $updated = str_replace( $match[3], serialize_block_attributes( $attributes ), $comment );
            return $tags->set_modifiable_text( $updated ) ? $tags->get_updated_html() : null;
        }
        return null;
    }
}
