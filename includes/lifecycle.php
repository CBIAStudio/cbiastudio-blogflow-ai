<?php
/**
 * Lightweight plugin lifecycle helpers.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('CBIA_Lifecycle')) {
    final class CBIA_Lifecycle
    {
        /**
         * Return every WP-Cron hook owned by the base runtime.
         *
         * All current producers schedule these hooks without arguments.
         *
         * @return string[]
         */
        public static function scheduled_event_hooks(): array
        {
            return array(
                'cbia_pending_fill_event',
                'cbia_generation_event',
                'cbia_oldposts_process_background_run',
            );
        }

        /**
         * Whether CBIAStudio BlogFlow Pro is still installed on this WordPress (active or not). Pro shares this
         * plugin's settings, API keys, Usage and logs, so they must survive while Pro remains installed.
         */
        public static function pro_plugin_installed(): bool
        {
            if (!function_exists('get_plugins') && defined('ABSPATH') && is_readable(ABSPATH . 'wp-admin/includes/plugin.php')) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            if (function_exists('get_plugins')) {
                foreach (array_keys((array)get_plugins()) as $plugin_file) {
                    if (basename((string)$plugin_file) === 'ai-blog-builder-pro.php') {
                        return true;
                    }
                }
                return false;
            }
            return defined('WP_PLUGIN_DIR') && is_readable(WP_PLUGIN_DIR . '/cbiastudio-blogflow-ai-pro/ai-blog-builder-pro.php');
        }

        /**
         * Clear all pending instances of the plugin's known WP-Cron hooks.
         */
        public static function clear_scheduled_events(): void
        {
            if (!function_exists('wp_clear_scheduled_hook')) {
                return;
            }

            foreach (self::scheduled_event_hooks() as $hook) {
                wp_clear_scheduled_hook($hook);
            }
        }
    }
}
