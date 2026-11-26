<?php
/**
 * Shared editorial checks for generated and imported article HTML.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CBIA_Article_Quality {
    public const META = '_cbia_article_quality';

    /**
     * Assess source HTML before a sanitizer can hide incomplete markup.
     * Internal image markers are permitted only while preparing the draft.
     */
    public static function assess( string $html, array $policy = array(), bool $final = true ): array {
        $issues = array();
        $recommendations = array();
        $html = trim( $html );
        $plain = self::plain( $html );
        if ( $plain === '' ) {
            $issues[] = 'empty_content';
        }
        if ( preg_match( '~\{\{[^}]*$|\[\[(?!cbia)[^\]]*$|\[(?:TODO|PLACEHOLDER|CONTINUE|INCOMPLETE)\b|\(\s*(?:enlace (?:interno|externo)|(?:internal|external) link)\s*\)~iu', $plain ) ) {
            $issues[] = 'unresolved_placeholder';
        }
        if ( $final && preg_match( '~\[(?:IMAGE|IMAGEN)(?:_PENDING)?\s*:~iu', $plain ) ) {
            $issues[] = 'pending_image';
        }

        $tracked = 'h[1-6]|p|ul|ol|li|table|caption|thead|tbody|tfoot|tr|td|th|a|strong|em|blockquote|figure|figcaption|pre|div';
        $stack = array();
        preg_match_all( '~<!--[\s\S]*?-->|<(/?)([a-z][a-z0-9:-]*)\b(?:[^>"\x27]|"[^"]*"|\x27[^\x27]*\x27)*>~i', $html, $tokens, PREG_SET_ORDER );
        foreach ( $tokens as $token ) {
            if ( ! isset( $token[2] ) ) {
                continue;
            }
            $name = strtolower( $token[2] );
            if ( ! preg_match( '~^(?:' . $tracked . ')$~', $name ) ) {
                continue;
            }
            if ( $token[1] === '' ) {
                $stack[] = $name;
            } elseif ( array_pop( $stack ) !== $name ) {
                $issues[] = 'invalid_html';
                break;
            }
        }
        if ( $stack ) {
            $issues[] = 'invalid_html';
        }
        if ( preg_match( '~</h[1-6]>\s*(?:(?:</(?:div|section|article)>|<!--[^<]*?-->)\s*)*$~iu', $html ) ) {
            $issues[] = 'empty_final_heading';
        }
        if ( preg_match( '~(?:\b(?:and|or|but|because|that|with|y|o|pero|porque|que|con)|[,:\-–—]|\.{3}|…)\s*["\x27”’»)]*\s*$~iu', $plain ) ) {
            $issues[] = 'abrupt_ending';
        }
        $words = cbia_count_visible_words( $html );
        $min = (int) ( $policy['critical_min_words'] ?? 0 );
        $preferred_min = (int) ( $policy['effective_min_words'] ?? 0 );
        $target_max = (int) ( $policy['nominal_max_words'] ?? 0 );
        $tolerance = max( 0, (int) ( $policy['tolerance_percent'] ?? 20 ) );
        if ( $min && $words < $min ) {
            $issues[] = 'below_critical_length';
        } elseif ( $preferred_min && $words < $preferred_min ) {
            $recommendations[] = 'below_length_target';
        }
        if ( $target_max && $words > $target_max * ( 1 + $tolerance / 100 ) ) {
            $recommendations[] = 'above_length_target';
        }
        return array(
            'valid' => empty( $issues ),
            'issues' => array_values( array_unique( $issues ) ),
            'recommendations' => $recommendations,
            'word_count' => $words,
        );
    }

    public static function plain( string $html ): string {
        $html = preg_replace( '~</(?:p|h[1-6]|li|td|th|div|blockquote|caption)>|<br\s*/?>~i', '$0 ', $html );
        return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ?? '' );
    }

    public static function continuation_prefix( string $html ): string {
        $words = cbia_count_visible_words( $html );
        if ( $words < 80 ) {
            return '';
        }
        if ( self::assess( $html, array(), false )['valid'] ) {
            return rtrim( $html );
        }
        preg_match_all( '~</(?:p|ul|ol|table|blockquote|figure|div|section)>~i', $html, $ends, PREG_OFFSET_CAPTURE );
        foreach ( array_reverse( array_slice( $ends[0], -8 ) ) as $end ) {
            $prefix = substr( $html, 0, $end[1] + strlen( $end[0] ) );
            if ( cbia_count_visible_words( $prefix ) >= 0.65 * $words && self::assess( $prefix, array(), false )['valid'] ) {
                return $prefix;
            }
        }
        return '';
    }

    public static function publish_report( string $html, array $policy, int $featured = 0, int $post_id = 0 ): array {
        $report = self::assess( $html, $policy );
        if ( class_exists( 'CBIA_Image_Repair' ) ) {
            $post = new WP_Post( (object) array( 'ID' => $post_id, 'post_content' => $html, 'post_excerpt' => '' ) );
            $media = CBIA_Image_Repair::validate_article( $post, $featured );
            foreach ( $media['issues'] as $issue ) {
                $report = self::note( $report, $issue );
            }
        }
        return $report;
    }

    public static function retains_structure( string $previous, string $revised ): bool {
        foreach ( array( 'table', 'ul', 'ol', 'strong', 'blockquote', 'figure' ) as $tag ) {
            $pattern = '~<' . $tag . '\b~i';
            if ( preg_match_all( $pattern, $previous ) > preg_match_all( $pattern, $revised ) ) {
                return false;
            }
        }
        $links = '~<a\b[^>]*\bhref=([\x27"])(.*?)\1~i';
        preg_match_all( $links, $previous, $old );
        preg_match_all( $links, $revised, $new );
        return ! array_diff( $old[2], $new[2] );
    }

    public static function note( array $report, string $issue ): array {
        $report['valid'] = false;
        $report['issues'][] = $issue;
        $report['issues'] = array_values( array_unique( $report['issues'] ) );
        return $report;
    }

    public static function save( int $post_id, array $report ): void {
        if ( $post_id > 0 ) {
            update_post_meta( $post_id, self::META, $report );
        }
    }
}
