<?php
/**
 * Promote generated preview media and preserve it when a preview is discarded.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'CBIA_Media_Lifecycle', false ) ) {
    final class CBIA_Media_Lifecycle {
        public const LEDGER = '_cbia_preview_temp_media_ids';
        private const TEMP = '_cbia_preview_media_owner';
        private const KEEP = '_cbia_keep_preview_media';

        public static function register(): void {
            add_filter( 'pre_delete_attachment', array( self::class, 'protect_legacy_cleanup' ), PHP_INT_MAX, 2 );
            add_action( 'deleted_post', array( self::class, 'record_deletion' ), 10, 2 );
        }

        public static function mark_temporary( int $id, int $user_id ): void {
            if ( $user_id && wp_attachment_is_image( $id ) && ! wp_get_post_parent_id( $id ) && ! get_post_meta( $id, self::KEEP, true ) ) {
                add_post_meta( $id, self::TEMP, $user_id, true );
            }
        }

        public static function promote_post( int $post_id, array $legacy_ids = array() ): void {
            $post = get_post( $post_id );
            if ( ! $post || ! class_exists( 'CBIA_Image_Repair' ) ) {
                return;
            }
            $legacy_ids = array_map( 'intval', $legacy_ids );
            foreach ( CBIA_Image_Repair::attachment_ids( $post ) as $id ) {
                if ( wp_attachment_is_image( $id ) && ( get_post_meta( $id, self::TEMP, true ) || in_array( $id, $legacy_ids, true ) ) ) {
                    self::promote( $id, $post_id );
                }
            }
        }

        public static function promote( int $id, int $post_id ): void {
            if ( ! wp_attachment_is_image( $id ) ) {
                return;
            }
            update_post_meta( $id, self::KEEP, '1' );
            delete_post_meta( $id, self::TEMP );
            if ( ! wp_get_post_parent_id( $id ) ) {
                wp_update_post( array( 'ID' => $id, 'post_parent' => $post_id ) );
            }
        }

        public static function discard_ledger( int $user_id ): void {
            $ids = get_user_meta( $user_id, self::LEDGER, true );
            if ( is_array( $ids ) && $ids ) {
                foreach ( $ids as $id ) {
                    self::mark_temporary( (int) $id, $user_id );
                }
                // Match the value so a concurrent preview's new ledger survives.
                delete_user_meta( $user_id, self::LEDGER, $ids );
            }
        }

        /**
         * Applies even when the other active edition still loads its old core.
         * WordPress and other plugins retain their own Media Library behavior.
         */
        public static function protect_legacy_cleanup( $decision, WP_Post $attachment ) {
            foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 12 ) as $frame ) {
                $class = $frame['class'] ?? '';
                $method = $frame['function'] ?? '';
                if ( ( $class === 'CBIA_Article_Preview_Service' && in_array( $method, array( 'cleanup_previous_preview_media', 'delete_preview_attachments' ), true ) )
                    || ( $class === 'CBIA_Editorial_Images' && $method === 'ajax_orphans' ) ) {
                    self::log( 'deletion_blocked', (int) $attachment->ID, 'legacy_' . $method );
                    return false;
                }
            }
            return $decision;
        }

        public static function record_deletion( int $id, WP_Post $post ): void {
            if ( $post->post_type === 'attachment' && strpos( $post->post_mime_type, 'image/' ) === 0 ) {
                self::log( 'attachment_deleted', $id, 'wordpress_attachment_deletion' );
            }
        }

        public static function log( string $event, int $id, string $reason ): void {
            if ( function_exists( 'cbia_log' ) ) {
                cbia_log( sprintf( 'media event=%s attachment_id=%d reason=%s utc=%s actor=%d', $event, $id, $reason, gmdate( 'c' ), get_current_user_id() ) );
            }
        }
    }
}
