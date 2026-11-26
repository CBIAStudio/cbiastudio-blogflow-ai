<?php
/** Admin settings, local connection checks and user selection for AI Connectivity. */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CBIA_Connectivity_Admin {
    public static function register(): void {
        add_filter( 'cbia_admin_tabs', array( self::class, 'tab' ) );
        add_action( 'admin_init', array( self::class, 'settings' ) );
        add_action( 'admin_menu', array( self::class, 'legacy_page' ), 30 );
        add_filter( 'submenu_file', array( self::class, 'highlight_tab' ) );
        add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
        add_action( 'wp_ajax_cbia_connectivity_users', array( self::class, 'users' ) );
        add_action( 'wp_ajax_cbia_connectivity_check', array( self::class, 'check' ) );
    }

    public static function tab( array $tabs ): array {
        $tabs['connectivity'] = array(
            'label' => __( 'AI Connectivity', 'cbiastudio-blogflow-ai' ),
            'callback' => array( self::class, 'render' ),
            'priority' => 60,
        );
        return $tabs;
    }

    public static function url(): string {
        return admin_url( 'admin.php?page=cbia&tab=connectivity' );
    }

    public static function legacy_page(): void {
        $label = __( 'AI Connectivity', 'cbiastudio-blogflow-ai' );
        $hook = add_submenu_page( '', $label, $label, 'manage_options', 'cbia-connectivity', array( self::class, 'render' ) );
        if ( $hook ) {
            add_action( 'load-' . $hook, array( self::class, 'redirect_legacy' ) );
        }
    }

    public static function redirect_legacy(): void {
        wp_safe_redirect( self::url() );
        exit;
    }

    public static function highlight_tab( $submenu ) {
        return 'cbia' === self::request_key( 'page' ) && 'connectivity' === self::request_key( 'tab' )
            ? 'cbia&tab=connectivity' : $submenu;
    }

    private static function request_key( string $key ): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab navigation only.
        return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : '';
    }

    public static function assets( string $hook ): void {
        if ( 'toplevel_page_cbia' !== $hook || 'connectivity' !== self::request_key( 'tab' ) ) {
            return;
        }
        wp_enqueue_style( 'cbia-connectivity', plugins_url( 'assets/css/connectivity.css', CBIA_PRO_PLUGIN_FILE ), array( 'abb-admin' ), CBIA_VERSION );
        wp_enqueue_script( 'cbia-connectivity', plugins_url( 'assets/js/connectivity.js', CBIA_PRO_PLUGIN_FILE ), array(), CBIA_VERSION, true );
        wp_localize_script( 'cbia-connectivity', 'cbiaConnectivity', array(
            'ajax' => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'cbia_connectivity_admin' ),
            'loading' => __( 'Checking…', 'cbiastudio-blogflow-ai' ),
            'requestError' => __( 'The request failed. Please try again.', 'cbiastudio-blogflow-ai' ),
            'emptyUsers' => __( 'No matching site users.', 'cbiastudio-blogflow-ai' ),
            'selectUser' => __( 'Select at least one user to edit permissions.', 'cbiastudio-blogflow-ai' ),
            'noPermissions' => __( 'This selection has no grants for these tools.', 'cbiastudio-blogflow-ai' ),
            'enabled' => __( 'Enabled', 'cbiastudio-blogflow-ai' ),
            'disabled' => __( 'Disabled', 'cbiastudio-blogflow-ai' ),
            'channelNames' => array_column( self::connectors(), 'name' ),
            'channels' => array_keys( self::connectors() ),
            /* translators: 1: number of users with a tool grant, 2: number of selected users. */
            'preview' => __( '%1$d of %2$d selected users', 'cbiastudio-blogflow-ai' ),
        ) );
    }

    public static function settings(): void {
        register_setting( CBIA_Connectivity::OPTION, CBIA_Connectivity::OPTION, array(
            'type' => 'array',
            'sanitize_callback' => array( self::class, 'sanitize' ),
            'show_in_rest' => false,
            'default' => array(),
        ) );
    }

    public static function sanitize( $input ): array {
        $previous = CBIA_Connectivity::config();
        if ( ! current_user_can( 'manage_options' ) || ! is_array( $input ) ) {
            return $previous;
        }
        $clean = $previous;
        foreach ( CBIA_Connectivity::CHANNELS as $channel ) {
            $clean['channels'][ $channel ] = in_array( $input['channels'][ $channel ] ?? false, array( true, '1' ), true );
            // The Settings API can sanitize a typed option twice on creation.
            $clean['readonly'][ $channel ] = isset( $input['readonly'][ $channel ] )
                ? false !== $input['readonly'][ $channel ]
                : '1' !== ( $input['writes'][ $channel ] ?? '' );
            foreach ( array( 'publish', 'paid' ) as $mode ) {
                $clean[ $mode ][ $channel ] = ! $clean['readonly'][ $channel ]
                    && in_array( $input[ $mode ][ $channel ] ?? false, array( true, '1' ), true );
            }
        }

        $raw_grants = $input['grants'] ?? array();
        if ( isset( $input['grants_json'] ) ) {
            $json = $input['grants_json'];
            $raw_grants = is_string( $json ) && strlen( $json ) <= 245760 ? json_decode( $json, true, 8 ) : null;
        }
        if ( ! is_array( $raw_grants ) ) {
            add_settings_error( CBIA_Connectivity::OPTION, 'invalid_grants', __( 'The permission changes could not be read.', 'cbiastudio-blogflow-ai' ) );
            return $previous;
        }

        $valid_users = array();
        foreach ( array_keys( CBIA_Connectivity::operations() ) as $name ) {
            $raw = $raw_grants[ $name ] ?? array();
            if ( is_string( $raw ) && strlen( $raw ) <= 700 && preg_match( '/^\s*[1-9][0-9]*(?:\s*,\s*[1-9][0-9]*)*\s*$/D', $raw ) ) {
                $raw = array_map( 'intval', explode( ',', $raw ) );
            } elseif ( is_string( $raw ) && '' === trim( $raw ) ) {
                $raw = array();
            }
            if ( ! is_array( $raw ) || ! array_is_list( $raw ) || count( $raw ) > 200 || $raw !== array_filter( $raw, 'is_int' ) ) {
                add_settings_error( CBIA_Connectivity::OPTION, 'invalid_users', __( 'Select up to 200 site users per tool.', 'cbiastudio-blogflow-ai' ) );
                return $previous;
            }
            $ids = array_values( array_unique( $raw ) );
            foreach ( $ids as $id ) {
                $valid_users[ $id ] ??= $id > 0 && get_userdata( $id ) && is_user_member_of_blog( $id );
                if ( ! $valid_users[ $id ] && ! in_array( $id, $previous['grants'][ $name ] ?? array(), true ) ) {
                    add_settings_error( CBIA_Connectivity::OPTION, 'unknown_user', __( 'Select users who belong to this site.', 'cbiastudio-blogflow-ai' ) );
                    return $previous;
                }
            }
            if ( $ids ) {
                $clean['grants'][ $name ] = $ids;
            } else {
                unset( $clean['grants'][ $name ] );
            }
        }

        if ( in_array( true, $clean['channels'], true ) && empty( $previous['journal_ready'] ) ) {
            if ( ! CBIA_Connectivity_Journal::install() ) {
                add_settings_error( CBIA_Connectivity::OPTION, 'journal_unavailable', __( 'The operation journal could not be created.', 'cbiastudio-blogflow-ai' ) );
                return $previous;
            }
        }
        $clean['journal_ready'] = ! empty( $previous['journal_ready'] ) || in_array( true, $clean['channels'], true );
        return $clean;
    }

    public static function connectors(): array {
        return array(
            'rest' => array(
                'name' => __( 'Authenticated REST API', 'cbiastudio-blogflow-ai' ),
                'icon' => 'dashicons-rest-api',
                'summary' => __( 'For applications and automations that make signed-in requests to WordPress.', 'cbiastudio-blogflow-ai' ),
                'help' => __( 'Use a WordPress application password over HTTPS. Authenticate as a user who has tool permissions below.', 'cbiastudio-blogflow-ai' ),
                'url' => rest_url( 'cbia/v1/tools' ),
            ),
            'abilities' => array(
                'name' => __( 'WordPress Abilities / MCP Adapter', 'cbiastudio-blogflow-ai' ),
                'icon' => 'dashicons-wordpress',
                'summary' => __( 'Let compatible MCP clients discover native WordPress tools.', 'cbiastudio-blogflow-ai' ),
                'help' => __( 'Activate MCP Adapter. Connect to its default server using a WordPress account with tool permissions below.', 'cbiastudio-blogflow-ai' ),
                'url' => rest_url( 'mcp/mcp-adapter-default-server' ),
            ),
            'royal' => array(
                'name' => 'Royal MCP',
                'icon' => 'dashicons-admin-links',
                'summary' => __( 'Connect an AI assistant such as ChatGPT or Claude through Royal MCP.', 'cbiastudio-blogflow-ai' ),
                'help' => __( 'Enable the integration in Royal MCP, copy its server URL and authorize the WordPress user that has the permissions below.', 'cbiastudio-blogflow-ai' ),
                'url' => rest_url( 'royal-mcp/v1/mcp' ),
            ),
        );
    }

    private static function readiness( string $channel ): string {
        if ( ! CBIA_Connectivity::enabled( $channel ) ) {
            return __( 'Disabled in BlogFlow.', 'cbiastudio-blogflow-ai' );
        }
        if ( 'abilities' === $channel ) {
            if ( ! function_exists( 'wp_register_ability' ) ) {
                return __( 'The WordPress Abilities API is unavailable on this site.', 'cbiastudio-blogflow-ai' );
            }
            if ( ! class_exists( 'WP\MCP\Plugin' ) ) {
                return __( 'WordPress abilities are available. Activate MCP Adapter for MCP clients.', 'cbiastudio-blogflow-ai' );
            }
        }
        if ( 'royal' === $channel && ( ! defined( 'ROYAL_MCP_VERSION' ) || empty( get_option( 'royal_mcp_settings', array() )['enabled'] ) ) ) {
            return __( 'Activate Royal MCP and enable its server in Royal MCP settings.', 'cbiastudio-blogflow-ai' );
        }
        return __( 'Local requirements passed. Verify external access in your client.', 'cbiastudio-blogflow-ai' );
    }

    public static function check(): void {
        check_ajax_referer( 'cbia_connectivity_admin', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( null, 403 );
        }
        $channel = isset( $_POST['channel'] ) && is_string( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : '';
        if ( ! in_array( $channel, CBIA_Connectivity::CHANNELS, true ) ) {
            wp_send_json_error( null, 400 );
        }
        wp_send_json_success( array( 'message' => self::readiness( $channel ) ) );
    }

    public static function users(): void {
        check_ajax_referer( 'cbia_connectivity_admin', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( null, 403 );
        }
        $search = isset( $_POST['search'] ) && is_string( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
        $role = isset( $_POST['role'] ) && is_string( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : '';
        $query = array( 'blog_id' => get_current_blog_id(), 'number' => 30, 'orderby' => 'display_name', 'count_total' => false );
        if ( '' !== trim( $search, '*' ) ) {
            $query['search'] = '*' . substr( trim( $search, '*' ), 0, 100 ) . '*';
            $query['search_columns'] = array( 'display_name', 'user_login' );
        }
        if ( wp_roles()->is_role( $role ) ) {
            $query['role'] = $role;
        }
        $capabilities = array_unique( array_column( CBIA_Connectivity::operations(), 'cap' ) );
        $users = array();
        foreach ( get_users( $query ) as $user ) {
            $roles = array_intersect_key( wp_roles()->get_names(), array_flip( $user->roles ) );
            $users[] = array(
                'id' => $user->ID,
                'name' => $user->display_name,
                'roles' => array_values( array_map( 'translate_user_role', $roles ) ),
                'caps' => array_values( array_filter( $capabilities, static fn( $cap ) => user_can( $user, $cap ) ) ),
            );
        }
        wp_send_json_success( $users );
    }

    public static function render(): void {
        if ( current_user_can( 'manage_options' ) ) {
            require __DIR__ . '/admin-view.php';
        }
    }
}
