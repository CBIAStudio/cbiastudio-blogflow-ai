<?php
/**
 * Editorial information tab for the base edition.
 *
 * Shown only when the editorial capability is not available (base edition alone). It describes the Pro features and
 * links to the upgrade page; it exposes no controls that pretend to work. With Pro active (also in add-on mode) the
 * real Editorial tab replaces it.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

if (!function_exists('cbia_editorial_upsell_tab')) {
    function cbia_editorial_upsell_tab($tabs) {
        if (!is_array($tabs) || isset($tabs['editorial'])) return $tabs;
        if (!function_exists('cbia_cap_enabled') || cbia_cap_enabled('editorial')) return $tabs;
        if (!current_user_can('manage_options')) return $tabs;
        $tabs['editorial'] = array(
            'label' => __('Editorial', 'cbiastudio-blogflow-ai'),
            'callback' => 'cbia_render_editorial_upsell',
            'priority' => 25,
        );
        return $tabs;
    }
    add_filter('cbia_admin_tabs', 'cbia_editorial_upsell_tab', 20);
}

if (!function_exists('cbia_render_editorial_upsell')) {
    function cbia_render_editorial_upsell() {
        $upgrade_url_default = defined('CBIA_PRO_UPGRADE_URL_DEFAULT')
            ? (string) CBIA_PRO_UPGRADE_URL_DEFAULT
            : 'https://cbia-studio.lemonsqueezy.com/checkout';
        $upgrade_url = apply_filters('cbia_pro_upgrade_url', $upgrade_url_default);
        echo '<section class="cbia-usage-pro-cta-card cbia-editorial-pro-cta-card">';
        echo '<div class="cbia-usage-pro-cta-head">';
        echo '<h3>' . esc_html__('Editorial planning', 'cbiastudio-blogflow-ai') . '</h3>';
        echo '<a class="cbia-badge-pro cbia-badge-pro-link cbia-pro-upgrade-link" href="' . esc_url($upgrade_url) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr__('Upgrade to Pro', 'cbiastudio-blogflow-ai') . '">' . esc_html__('PRO', 'cbiastudio-blogflow-ai') . '</a>';
        echo '</div>';
        echo '<p>'
            . esc_html__('Pro adds an editorial assistant that knows your business, checks what is already published and proposes drafts and changes for you to review.', 'cbiastudio-blogflow-ai')
            . ' '
            . esc_html__('Article generation in this plugin keeps working exactly as it does now.', 'cbiastudio-blogflow-ai')
            . '</p>';
        echo '<div class="cbia-usage-pro-cta-grid">';
        echo '<div class="cbia-usage-pro-pill">' . esc_html__('Site memory with approved facts', 'cbiastudio-blogflow-ai') . '</div>';
        echo '<div class="cbia-usage-pro-pill">' . esc_html__('Content inventory and overlap checks', 'cbiastudio-blogflow-ai') . '</div>';
        echo '<div class="cbia-usage-pro-pill">' . esc_html__('Explainable quality review before applying', 'cbiastudio-blogflow-ai') . '</div>';
        echo '<div class="cbia-usage-pro-pill">' . esc_html__('Persistent editorial plan without repeated titles', 'cbiastudio-blogflow-ai') . '</div>';
        echo '<div class="cbia-usage-pro-pill">' . esc_html__('Reviewable internal links and partial updates', 'cbiastudio-blogflow-ai') . '</div>';
        echo '<div class="cbia-usage-pro-pill">' . esc_html__('Budget control per job and per month', 'cbiastudio-blogflow-ai') . '</div>';
        echo '</div>';
        echo '<div class="cbia-usage-pro-cta-actions">';
        echo '<a class="button button-primary cbia-pro-upgrade-link" href="' . esc_url($upgrade_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Upgrade to Pro', 'cbiastudio-blogflow-ai') . '</a>';
        echo '</div>';
        echo '</section>';
    }
}
