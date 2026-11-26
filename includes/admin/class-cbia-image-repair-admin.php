<?php
/**
 * Image audit and selective repair in Update older posts.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CBIA_Image_Repair_Admin {
    public static function render(): void {
        $post_id = 0;
        $result = null;
        $repaired = false;
        $optimization = null;
        if ( isset( $_POST['cbia_image_audit_nonce'] ) ) {
            check_admin_referer( 'cbia_image_audit', 'cbia_image_audit_nonce' );
            $post_id = isset( $_POST['cbia_image_post_id'] ) ? absint( $_POST['cbia_image_post_id'] ) : 0;
            $slot = isset( $_POST['cbia_image_slot'] ) ? sanitize_text_field( wp_unslash( $_POST['cbia_image_slot'] ) ) : '';
            if ( $slot !== '' ) {
                $replacement = ! isset( $_POST['cbia_image_restore'] ) && isset( $_POST['cbia_replacement_id'] ) ? absint( $_POST['cbia_replacement_id'] ) : 0;
                $result = CBIA_Image_Repair::repair( $post_id, $slot, $replacement );
                $repaired = ! is_wp_error( $result );
            }
            if ( ! is_wp_error( $result ) ) {
                $result = CBIA_Image_Repair::audit( $post_id );
                $media_id = isset( $_POST['cbia_optimize_attachment'] ) ? absint( $_POST['cbia_optimize_attachment'] ) : 0;
                if ( $media_id && ! is_wp_error( $result ) && in_array( $media_id, array_column( $result['local_media'], 'attachment_id' ), true ) ) {
                    if ( isset( $_POST['cbia_apply_optimized_copy'] ) || isset( $_POST['cbia_restore_optimized_copy'] ) ) {
                        $restore = isset( $_POST['cbia_restore_optimized_copy'] );
                        $original = $restore ? (int) get_post_meta( $media_id, '_cbia_optimized_from', true ) : $media_id;
                        $result = CBIA_Image_Repair::swap_optimized_copy( $post_id, $original, $restore );
                        $repaired = ! is_wp_error( $result ) && $result['changed'];
                        if ( ! is_wp_error( $result ) ) {
                            $result = CBIA_Image_Repair::audit( $post_id );
                        }
                    } else {
                        $optimization = CBIA_Image_Repair::optimize( $media_id, ! isset( $_POST['cbia_save_optimized_copy'] ) );
                    }
                }
            }
        }
        $labels = array(
            'featured' => __( 'Featured image', 'cbiastudio-blogflow-ai' ),
            'image' => __( 'Inline image', 'cbiastudio-blogflow-ai' ),
            'block' => __( 'Image block', 'cbiastudio-blogflow-ai' ),
            'gallery' => __( 'Gallery image', 'cbiastudio-blogflow-ai' ),
            'metadata' => __( 'Image metadata', 'cbiastudio-blogflow-ai' ),
            'attachment_missing' => __( 'Attachment missing', 'cbiastudio-blogflow-ai' ),
            'file_missing' => __( 'File missing or unreadable', 'cbiastudio-blogflow-ai' ),
            'reference_without_attachment' => __( 'Local file without an attachment', 'cbiastudio-blogflow-ai' ),
        );
        ?>
        <div class="card">
            <h2><?php esc_html_e( 'Image audit and repair', 'cbiastudio-blogflow-ai' ); ?></h2>
            <p><?php esc_html_e( 'Find broken images in a post or page. Recover a surviving original file or replace an individual reference with an image from the Media Library.', 'cbiastudio-blogflow-ai' ); ?></p>
            <form method="post">
                <?php wp_nonce_field( 'cbia_image_audit', 'cbia_image_audit_nonce' ); ?>
                <label for="cbia-image-post-id"><?php esc_html_e( 'Post or page ID', 'cbiastudio-blogflow-ai' ); ?></label>
                <input type="number" min="1" required name="cbia_image_post_id" id="cbia-image-post-id" value="<?php echo $post_id ? esc_attr( $post_id ) : ''; ?>">
                <button type="submit" class="button"><?php esc_html_e( 'Audit images', 'cbiastudio-blogflow-ai' ); ?></button>
            </form>
            <?php if ( $repaired ) : ?>
                <p role="status"><?php esc_html_e( 'Image reference repaired.', 'cbiastudio-blogflow-ai' ); ?></p>
            <?php endif; ?>
            <?php if ( is_wp_error( $result ) ) : ?>
                <p role="alert"><?php echo esc_html( $result->get_error_message() ); ?></p>
            <?php elseif ( is_array( $result ) ) : ?>
                <?php if ( is_wp_error( $optimization ) ) : ?>
                    <p role="alert"><?php echo esc_html( $optimization->get_error_message() ); ?></p>
                <?php elseif ( is_array( $optimization ) ) : ?>
                    <p role="status">
                        <?php
                        /* translators: %s: reduction in bytes. */
                        echo esc_html( sprintf( __( 'Estimated reduction: %s.', 'cbiastudio-blogflow-ai' ), size_format( $optimization['saved_bytes'], 1 ) ) );
                        if ( $optimization['optimized_id'] ) {
                            /* translators: %d: new media attachment ID. */
                            echo ' ' . esc_html( sprintf( __( 'Optimized copy: attachment %d.', 'cbiastudio-blogflow-ai' ), $optimization['optimized_id'] ) );
                        }
                        ?>
                    </p>
                <?php endif; ?>
                <?php if ( ! empty( $result['local_media'] ) ) : ?>
                    <h3><?php esc_html_e( 'Local image optimization', 'cbiastudio-blogflow-ai' ); ?></h3>
                    <ul>
                        <?php foreach ( $result['local_media'] as $media ) : ?>
                            <li>
                                <?php echo esc_html( sprintf( '#%d · %s · %d × %d · %s', $media['attachment_id'], $media['mime'], $media['width'], $media['height'], size_format( $media['bytes'], 1 ) ) ); ?>
                                <?php if ( current_user_can( 'upload_files' ) && current_user_can( 'edit_post', $media['attachment_id'] ) ) : ?>
                                    <form method="post">
                                        <?php wp_nonce_field( 'cbia_image_audit', 'cbia_image_audit_nonce', false ); ?>
                                        <input type="hidden" name="cbia_image_post_id" value="<?php echo esc_attr( $post_id ); ?>">
                                        <input type="hidden" name="cbia_optimize_attachment" value="<?php echo esc_attr( $media['attachment_id'] ); ?>">
                                        <?php if ( $media['original_id'] ) : ?>
                                            <button type="submit" name="cbia_restore_optimized_copy" value="1" class="button"><?php esc_html_e( 'Restore original image in this post', 'cbiastudio-blogflow-ai' ); ?></button>
                                        <?php elseif ( $media['optimized_id'] ) : ?>
                                            <button type="submit" name="cbia_apply_optimized_copy" value="1" class="button"><?php esc_html_e( 'Use optimized copy in this post', 'cbiastudio-blogflow-ai' ); ?></button>
                                        <?php else : ?>
                                            <button type="submit" class="button"><?php esc_html_e( 'Estimate savings', 'cbiastudio-blogflow-ai' ); ?></button>
                                            <button type="submit" name="cbia_save_optimized_copy" value="1" class="button"><?php esc_html_e( 'Save optimized copy', 'cbiastudio-blogflow-ai' ); ?></button>
                                        <?php endif; ?>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ( ! empty( $result['external_unverified'] ) ) : ?>
                    <p><?php esc_html_e( 'The audit did not check external image URLs.', 'cbiastudio-blogflow-ai' ); ?></p>
                <?php endif; ?>
                <?php if ( empty( $result['findings'] ) ) : ?>
                    <p role="status"><?php esc_html_e( 'No broken local image references found.', 'cbiastudio-blogflow-ai' ); ?></p>
                <?php endif; ?>
                <ul>
                    <?php foreach ( $result['findings'] as $finding ) : ?>
                        <li>
                            <strong><?php echo esc_html( $labels[ $finding['location'] ] ); ?></strong>
                            <?php echo esc_html( $labels[ $finding['status'] ] ); ?>
                            <?php if ( $finding['url'] !== '' || $finding['attachment_id'] ) : ?>
                                <br><code><?php echo esc_html( $finding['url'] ?: '#' . $finding['attachment_id'] ); ?></code>
                            <?php endif; ?>
                            <?php if ( current_user_can( 'upload_files' ) ) : ?>
                                <form method="post">
                                    <?php wp_nonce_field( 'cbia_image_audit', 'cbia_image_audit_nonce', false ); ?>
                                    <input type="hidden" name="cbia_image_post_id" value="<?php echo esc_attr( $post_id ); ?>">
                                    <input type="hidden" name="cbia_image_slot" value="<?php echo esc_attr( $finding['slot_hash'] ); ?>">
                                    <label>
                                        <?php esc_html_e( 'Replacement media ID', 'cbiastudio-blogflow-ai' ); ?>
                                        <input type="number" name="cbia_replacement_id" min="1" required>
                                    </label>
                                    <button type="submit" class="button"><?php esc_html_e( 'Repair this image', 'cbiastudio-blogflow-ai' ); ?></button>
                                    <?php if ( $finding['url'] !== '' ) : ?>
                                        <button type="submit" class="button" name="cbia_image_restore" value="1" formnovalidate><?php esc_html_e( 'Recover original', 'cbiastudio-blogflow-ai' ); ?></button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php
    }
}
