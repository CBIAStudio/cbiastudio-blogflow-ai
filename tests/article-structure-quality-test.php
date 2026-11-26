<?php
define( 'ABSPATH', __DIR__ . '/' );
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
require dirname( __DIR__ ) . '/includes/engine/posts.php';
require dirname( __DIR__ ) . '/includes/engine/seo.php';

function quality_check( $pass, $label ): void {
    if ( ! $pass ) {
        throw new RuntimeException( $label );
    }
}

$article = '<h2>Introducción</h2><p>' . str_repeat( 'Tema ', 85 ) . '<a href="/servicio/">Servicio</a> disponible.</p><table><tr><th>Servicio</th><td>Disponible</td></tr></table><ol><li><strong>Paso completo.</strong></li></ol><h2>Conclusión</h2><p>Contacta con nuestro equipo.</p><h2>Preguntas frecuentes</h2><p>Consulta las condiciones.</p>';
quality_check( cbia_enforce_length_ceiling_html( $article, 45, true ) === $article, 'Length targets preserve the complete article byte for byte.' );
$report = CBIA_Article_Quality::assess( $article, array( 'nominal_max_words' => 45, 'tolerance_percent' => 20 ) );
quality_check( $report['valid'] && in_array( 'above_length_target', $report['recommendations'], true ), 'Complete overlong content is advisory.' );
quality_check( CBIA_Article_Quality::assess( '<h2>Heading</h2><p>Incomplete clause...</p>' )['issues'] === array( 'abrupt_ending' ), 'Reject the historical ellipsis artifact.' );
quality_check( in_array( 'invalid_html', CBIA_Article_Quality::assess( '<table><tr><td>One.</tr></td></table>' )['issues'], true ), 'Reject crossed table markup.' );
quality_check( in_array( 'empty_final_heading', CBIA_Article_Quality::assess( '<p>Complete.</p><h2>Next</h2>' )['issues'], true ), 'Reject an orphan final heading.' );
quality_check( ! CBIA_Article_Quality::assess( '<p>Complete. (enlace interno)</p>' )['valid'], 'Block unresolved link placeholders.' );
$block = '<!-- wp:heading --><h2>Heading</h2><!-- /wp:heading --><!-- wp:paragraph --><p>Complete sentence.</p><!-- /wp:paragraph -->';
quality_check( CBIA_Article_Quality::assess( $block )['valid'], 'Preserve complete Gutenberg blocks.' );
quality_check( CBIA_Article_Quality::assess( '<p>Complete.</p>[IMAGE: Example.]', array(), false )['valid'], 'Permit image preparation markers in intermediate content.' );
quality_check( ! CBIA_Article_Quality::assess( '<p>Complete.</p>[IMAGE_PENDING: Example.]' )['valid'], 'Block pending markers at publication.' );
quality_check( CBIA_Article_Quality::continuation_prefix( $article . '<p>Unfinished tail and' ) === $article, 'Continuation preserves all complete sections and excludes only the partial tail.' );
quality_check( ! CBIA_Article_Quality::retains_structure( $article, '<p>Replacement paragraph.</p>' ), 'Discard a corrective response that removes structured content.' );

$html = '<p>Article remains intact.</p><!-- CBIA_SEO {"seo_title":"Independent title","focus_keyphrase":"search intent","meta_description":"A complete summary for the reader.","excerpt":"A summary."} -->';
$seo = cbia_extract_editorial_seo( $html );
quality_check( $html === '<p>Article remains intact.</p>' && $seo['seo_title'] === 'Independent title', 'Extract structured SEO from the existing generation response.' );
quality_check( cbia_editorial_seo_meta_fields( $seo )['_yoast_wpseo_title'] === 'Independent title', 'Keep SEO title independent of the article heading.' );
$description = cbia_generate_meta_description( 'How to grow basil', '<p>A generic introduction is a phrase without a final punctuation mark</p><p>Basil needs warm weather and a sunny location for continuous harvesting.</p>' );
quality_check( $description === 'Basil needs warm weather and a sunny location for continuous harvesting.', 'Use a complete description sentence without truncation.' );
quality_check( cbia_generate_focus_keyphrase( 'How to grow basil', '<p>Grow basil in a sunny spot. Grow basil in containers.</p>' ) === 'grow basil', 'Prefer the specific focus over introductory title words.' );

echo "editorial-quality: 15/15 OK\n";
