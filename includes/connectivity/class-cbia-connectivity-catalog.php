<?php
/** Operation classifications shared by the authorization policy and the admin catalog. */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CBIA_Connectivity_Catalog {
    private const PAID = array(
        'generation-preview', 'composer-generate', 'composer-regenerate-image', 'image-regenerate',
        'image-fill-pending', 'queue-start', 'queue-resume', 'oldposts-optimize-title',
        'oldposts-refresh-seo', 'editorial-title-intent', 'editorial-propose-titles', 'editorial-draft',
        'editorial-review', 'editorial-research', 'editorial-generate-images', 'editorial-refresh',
        'provider-test',
    );

    public static function extra_modes( string $name, ?array $input = null ): array {
        $publishing = in_array( $name, array( 'queue-start', 'queue-resume' ), true )
            || ( in_array( $name, array( 'preview-create-post', 'post-update', 'external-article-save' ), true ) && ( null === $input || in_array( $input['post_status'] ?? '', array( 'publish', 'future' ), true ) ) );
        $paid = in_array( $name, self::PAID, true )
            || ( 'editorial-job-control' === $name && ( null === $input || 'cancel' !== ( $input['action'] ?? '' ) ) )
            || ( 'schedule-set' === $name && ( null === $input || ! empty( $input['image_fill'] ) ) );
        return array_keys( array_filter( array( 'publish' => $publishing, 'paid' => $paid ) ) );
    }

    public static function channel_allows( array $config, string $channel, string $name, array $operation, ?array $input = null ): bool {
        if ( empty( $config['channels'][ $channel ] ) ) {
            return false;
        }
        if ( $operation['read'] ) {
            return true;
        }
        if ( false !== ( $config['readonly'][ $channel ] ?? true ) ) {
            return false;
        }
        // Actions with safe variants remain discoverable. Check the chosen variant before running it.
        if ( null === $input && in_array( $name, array( 'preview-create-post', 'post-update', 'external-article-save', 'editorial-job-control', 'schedule-set' ), true ) ) {
            return true;
        }
        foreach ( self::extra_modes( $name, $input ) as $mode ) {
            if ( empty( $config[ $mode ][ $channel ] ) ) {
                return false;
            }
        }
        return true;
    }

    public static function groups(): array {
        return array(
            'diagnostics' => __( 'Diagnostics', 'cbiastudio-blogflow-ai' ),
            'articles' => __( 'Articles', 'cbiastudio-blogflow-ai' ),
            'seo' => __( 'SEO', 'cbiastudio-blogflow-ai' ),
            'links' => __( 'Internal linking', 'cbiastudio-blogflow-ai' ),
            'images' => __( 'Images', 'cbiastudio-blogflow-ai' ),
            'planning' => __( 'Planning', 'cbiastudio-blogflow-ai' ),
            'oldposts' => __( 'Older content', 'cbiastudio-blogflow-ai' ),
            'providers' => __( 'Providers and spend', 'cbiastudio-blogflow-ai' ),
            'settings' => __( 'Configuration', 'cbiastudio-blogflow-ai' ),
        );
    }

    public static function group( string $name ): string {
        if ( 'diagnostics' === $name ) {
            return 'diagnostics';
        }
        foreach ( array(
            'links' => array( 'editorial-links', 'editorial-link-' ),
            'images' => array( 'image-', 'editorial-image', 'editorial-generate-images', 'composer-regenerate-image' ),
            'seo' => array( 'seo-', 'composer-apply-seo', 'editorial-quality', 'editorial-review', 'editorial-search-console' ),
            'planning' => array( 'queue-', 'schedule-', 'editorial-plan', 'editorial-opportunit', 'editorial-inventory', 'editorial-job', 'editorial-propose-titles', 'editorial-title-intent' ),
            'oldposts' => array( 'oldposts-', 'editorial-refresh' ),
            'providers' => array( 'provider-', 'editorial-budget', 'usage-' ),
            'settings' => array( 'prompt-', 'editorial-memory', 'editorial-settings', 'editorial-profile', 'editorial-fact' ),
        ) as $group => $prefixes ) {
            foreach ( $prefixes as $prefix ) {
                if ( str_starts_with( $name, $prefix ) ) {
                    return $group;
                }
            }
        }
        return 'articles';
    }
}
