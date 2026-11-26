<?php
/**
 * Authenticated transport adapters. Each delegates to the same policy and dispatcher.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CBIA_Connectivity_Adapters {
    public const REST_NAMESPACE = 'cbia/v1';
    public const ABILITY_NAMESPACE = 'cbia';
    public const ROYAL_PREFIX = 'cbia_';

    public static function register(): void {
        if ( CBIA_Connectivity::enabled( 'rest' ) ) {
            add_action( 'rest_api_init', array( self::class, 'rest' ) );
        }
        if ( CBIA_Connectivity::enabled( 'abilities' ) ) {
            add_action( 'wp_abilities_api_categories_init', array( self::class, 'category' ) );
            add_action( 'wp_abilities_api_init', array( self::class, 'abilities' ) );
        }
        if ( CBIA_Connectivity::enabled( 'royal' ) ) {
            add_filter( 'royal_mcp_tools', array( self::class, 'royal_tools' ) );
            add_filter( 'royal_mcp_execute_tool_external', array( self::class, 'royal_execute' ), 10, 3 );
        }
    }

    public static function rest(): void {
        register_rest_route( self::REST_NAMESPACE, '/tools', array(
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function () {
                return is_user_logged_in() ?: CBIA_Connectivity::error( 'authentication_required', 401 );
            },
            'callback' => static function () {
                $tools = array();
                foreach ( CBIA_Connectivity::exposed( 'rest' ) as $name => $operation ) {
                    if ( CBIA_Connectivity::allowed( $operation, $name ) ) {
                        $tools[] = self::definition( $name, $operation );
                    }
                }
                $response = rest_ensure_response( array( 'tools' => $tools ) );
                $response->header( 'Cache-Control', 'private, no-store' );
                return $response;
            },
        ) );
        register_rest_route( self::REST_NAMESPACE, '/tools/(?P<tool>[a-z][a-z0-9-]{0,63})', array(
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => static function ( WP_REST_Request $request ) {
                return CBIA_Connectivity::authorize( 'rest', $request->get_url_params()['tool'] );
            },
            'callback' => static function ( WP_REST_Request $request ) {
                $body = $request->get_body();
                if ( strlen( $body ) > 262144 || ! $request->is_json_content_type() || ! str_starts_with( ltrim( $body ), '{' ) ) {
                    return CBIA_Connectivity::error( 'invalid_parameters', 400 );
                }
                $result = CBIA_Connectivity::invoke( 'rest', $request->get_url_params()['tool'], $request->get_json_params() );
                if ( is_wp_error( $result ) ) {
                    return $result;
                }
                $response = rest_ensure_response( $result );
                $response->header( 'Cache-Control', 'private, no-store' );
                return $response;
            },
        ) );
    }

    public static function category(): void {
        wp_register_ability_category( self::ABILITY_NAMESPACE, array(
            'label' => 'CBIAStudio BlogFlow',
            'description' => __( 'CBIAStudio BlogFlow tools approved in AI Connectivity.', 'cbiastudio-blogflow-ai' ),
        ) );
    }

    public static function abilities(): void {
        foreach ( CBIA_Connectivity::exposed( 'abilities' ) as $name => $operation ) {
            wp_register_ability( self::ABILITY_NAMESPACE . '/' . $name, array(
                'label' => $operation['label'],
                'description' => $operation['description'],
                'category' => self::ABILITY_NAMESPACE,
                'input_schema' => CBIA_Connectivity::schema( $operation ),
                'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
                'permission_callback' => static function () use ( $name ) {
                    return CBIA_Connectivity::authorize( 'abilities', $name );
                },
                'execute_callback' => static function ( $input = null ) use ( $name ) {
                    return CBIA_Connectivity::invoke( 'abilities', $name, $input );
                },
                'meta' => array(
                    'show_in_rest' => true,
                    'mcp' => array( 'public' => true, 'type' => 'tool' ),
                    'annotations' => array(
                        'readonly' => $operation['read'],
                        'destructive' => $operation['destructive'],
                        'idempotent' => $operation['read'],
                    ),
                ),
            ) );
        }
    }

    public static function royal_tools( array $tools ): array {
        foreach ( CBIA_Connectivity::exposed( 'royal' ) as $name => $operation ) {
            if ( CBIA_Connectivity::allowed( $operation, $name ) ) {
                $tools[] = self::definition( self::ROYAL_PREFIX . str_replace( '-', '_', $name ), $operation );
            }
        }
        return $tools;
    }

    public static function royal_execute( $result, $name, $args ) {
        if ( null !== $result || ! is_string( $name ) || ! str_starts_with( $name, self::ROYAL_PREFIX ) ) {
            return $result;
        }
        $operation = str_replace( '_', '-', substr( $name, strlen( self::ROYAL_PREFIX ) ) );
        if ( ! isset( CBIA_Connectivity::operations()[ $operation ] ) ) {
            return $result;
        }
        return CBIA_Connectivity::invoke( 'royal', $operation, $args );
    }

    private static function definition( string $name, array $operation ): array {
        return array(
            'name' => $name,
            'description' => $operation['description'],
            'inputSchema' => CBIA_Connectivity::schema( $operation ),
            'annotations' => array(
                'readOnlyHint' => $operation['read'],
                'destructiveHint' => $operation['destructive'],
                'idempotentHint' => $operation['read'],
                'openWorldHint' => $operation['external'],
            ),
        );
    }
}
