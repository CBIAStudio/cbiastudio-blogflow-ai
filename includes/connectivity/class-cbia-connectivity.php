<?php
/**
 * Shared operation registry and authorization policy for AI Connectivity.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-cbia-connectivity-catalog.php';

final class CBIA_Connectivity {
    public const OPTION = 'cbia_connectivity';
    public const CHANNELS = array( 'rest', 'abilities', 'royal' );

    public static function config(): array {
        $option = get_option( self::OPTION, array() );
        return is_array( $option ) ? $option : array();
    }

    public static function enabled( string $channel ): bool {
        return in_array( $channel, self::CHANNELS, true ) && ! empty( self::config()['channels'][ $channel ] );
    }

    public static function operations(): array {
        static $operations;
        if ( null === $operations ) {
            $operations = CBIA_Connectivity_Operations::all();
            if ( class_exists( 'CBIA_External_Article' ) ) {
                $operations += CBIA_External_Article::operations();
            }
            if ( class_exists( 'CBIA_Connectivity_Composer' ) ) {
                $operations += CBIA_Connectivity_Composer::all();
            }
            if ( class_exists( 'CBIA_Editorial_Connectivity' ) ) {
                $operations += CBIA_Editorial_Connectivity::all();
                if ( class_exists( 'CBIA_Editorial_Connectivity_Links' ) ) {
                    $operations += CBIA_Editorial_Connectivity_Links::all();
                }
                if ( class_exists( 'CBIA_Editorial_Connectivity_Settings' ) ) {
                    $operations += CBIA_Editorial_Connectivity_Settings::all();
                }
            }
        }
        return $operations;
    }

    public static function exposed( string $channel ): array {
        if ( ! self::enabled( $channel ) ) {
            return array();
        }
        $config = self::config();
        return array_filter(
            self::operations(),
            static function ( $operation, $name ) use ( $config, $channel ) {
                return ! empty( $config['grants'][ $name ] )
                    && CBIA_Connectivity_Catalog::channel_allows( $config, $channel, $name, $operation )
                    && ( empty( $operation['available'] ) || ( $operation['available'] )() );
            },
            ARRAY_FILTER_USE_BOTH
        );
    }

    public static function allowed( array $operation, string $name ): bool {
        return is_user_logged_in()
            && in_array( get_current_user_id(), self::config()['grants'][ $name ] ?? array(), true )
            && current_user_can( $operation['cap'] );
    }

    public static function schema( array $operation ): array {
        $properties = $operation['properties'];
        $required = $operation['required'];
        if ( ! $operation['read'] ) {
            $properties['idempotency_key'] = array(
                'type' => 'string',
                'minLength' => 16,
                'maxLength' => 64,
                'pattern' => '^[a-zA-Z0-9_-]{16,64}$',
                'description' => __( 'Unique key for this action. Reuse the same key on retries.', 'cbiastudio-blogflow-ai' ),
            );
            $required[] = 'idempotency_key';
        }
        return array(
            'type' => 'object',
            'properties' => $properties ?: new stdClass(),
            'required' => $required,
            'additionalProperties' => false,
        );
    }

    public static function authorize( string $channel, string $name ) {
        if ( ! is_user_logged_in() ) {
            return self::error( 'authentication_required', 401 );
        }
        $operation = self::exposed( $channel )[ $name ] ?? null;
        if ( ! $operation || ! self::allowed( $operation, $name ) ) {
            return self::error( 'operation_forbidden', 403 );
        }
        return true;
    }

    public static function invoke( string $channel, string $name, $input ) {
        $access = self::authorize( $channel, $name );
        if ( is_wp_error( $access ) ) {
            return $access;
        }
        $operation = self::operations()[ $name ];
        $input = $input ?? array();
        if ( ! is_array( $input ) && ! $input instanceof stdClass ) {
            return self::error( 'invalid_parameters', 400 );
        }
        $input = (array) $input;
        $schema = self::schema( $operation );
        $schema['properties'] = (array) $schema['properties'];
        $schema['required'] = array_values( $schema['required'] );
        if ( self::validate( $input, $schema ) === false || is_wp_error( rest_validate_value_from_schema( $input, $schema, 'input' ) ) ) {
            return self::error( 'invalid_parameters', 400 );
        }
        foreach ( $schema['properties'] as $field => $definition ) {
            if ( ! array_key_exists( $field, $input ) && array_key_exists( 'default', $definition ) ) {
                $input[ $field ] = $definition['default'];
            }
        }
        if ( ! CBIA_Connectivity_Catalog::channel_allows( self::config(), $channel, $name, $operation, $input ) ) {
            return self::error( 'operation_forbidden', 403 );
        }
        $key = $input['idempotency_key'] ?? null;
        unset( $input['idempotency_key'] );
        if ( isset( $operation['guard'] ) ) {
            $access = ( $operation['guard'] )( $input );
            if ( true !== $access ) {
                return $access;
            }
        }
        // A preview token represents one consumable resource, regardless of client retries.
        if ( in_array( $name, array( 'preview-create-post', 'preview-cancel' ), true ) ) {
            $key = 'preview:' . $input['preview_token'];
        }
        $scope = str_starts_with( $key ?? '', 'preview:' ) ? 'preview' : $name;
        $id = CBIA_Connectivity_Journal::start( $channel, $name, $scope, $key );
        if ( is_wp_error( $id ) ) {
            return $id;
        }
        try {
            $result = ( $operation['run'] )( $input );
        } catch ( Throwable $exception ) {
            CBIA_Connectivity_Journal::finish( $id, 'uncertain' );
            return self::error( 'result_uncertain', 500 );
        }
        $ok = ! is_wp_error( $result );
        CBIA_Connectivity_Journal::finish( $id, $ok ? 'completed' : 'failed' );
        return $ok ? $result : self::public_error( $result );
    }

    private static function validate( $value, array $schema ): bool {
        // WordPress accepts some coercions. All transports enforce the same JSON types.
        switch ( $schema['type'] ) {
            case 'object':
                if ( ! is_array( $value ) || ( $value && array_is_list( $value ) ) ) {
                    return false;
                }
                foreach ( $value as $key => $item ) {
                    if ( ! isset( $schema['properties'][ $key ] ) || ! self::validate( $item, $schema['properties'][ $key ] ) ) {
                        return false;
                    }
                }
                return true;
            case 'array':
                if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > ( $schema['maxItems'] ?? 100 ) ) {
                    return false;
                }
                foreach ( $value as $item ) {
                    if ( ! self::validate( $item, $schema['items'] ) ) {
                        return false;
                    }
                }
                return true;
            case 'string':
                return is_string( $value ) && strlen( $value ) <= 4 * ( $schema['maxLength'] ?? 1000 )
                    && ! preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value );
            case 'integer':
                return is_int( $value );
            case 'number':
                return ( is_int( $value ) || is_float( $value ) ) && is_finite( (float) $value );
            case 'boolean':
                return is_bool( $value );
        }
        return false;
    }

    private static function public_error( WP_Error $error ): WP_Error {
        $code = $error->get_error_code();
        if ( str_starts_with( $code, 'cbia_connectivity_' ) ) {
            return $error;
        }
        $safe = array(
            'duplicate_title' => 409,
            'invalid_preview_token' => 404,
            'preview_in_progress' => 409,
            'missing_title' => 400,
        );
        return isset( $safe[ $code ] ) ? self::error( $code, $safe[ $code ] ) : self::error( 'operation_failed', 422 );
    }

    public static function error( string $code, int $status ): WP_Error {
        $message = match ( $code ) {
            'authentication_required' => __( 'Sign in to WordPress before calling this tool.', 'cbiastudio-blogflow-ai' ),
            'operation_forbidden', 'attachment_forbidden', 'taxonomy_forbidden' => __( 'This user or connector is not allowed to perform the requested action.', 'cbiastudio-blogflow-ai' ),
            'invalid_parameters' => __( 'Check the parameters against the tool schema.', 'cbiastudio-blogflow-ai' ),
            'confirmation_required', 'acknowledge_cost_required' => __( 'Confirm the action before running this tool.', 'cbiastudio-blogflow-ai' ),
            'invalid_schedule_date' => __( 'Choose a valid future date in the site time zone.', 'cbiastudio-blogflow-ai' ),
            'change_conflict', 'editorial_revision_conflict' => __( 'The post changed or the proposal is no longer applicable.', 'cbiastudio-blogflow-ai' ),
            'duplicate_request' => __( 'This request was already recorded. Check the audit before retrying.', 'cbiastudio-blogflow-ai' ),
            'result_uncertain' => __( 'The result is uncertain. Check the audit before retrying.', 'cbiastudio-blogflow-ai' ),
            'post_not_found', 'change_not_found', 'job_not_found', 'fact_not_found' => __( 'The requested item was not found.', 'cbiastudio-blogflow-ai' ),
            default => __( 'BlogFlow could not complete this action.', 'cbiastudio-blogflow-ai' ),
        };
        return new WP_Error( 'cbia_connectivity_' . $code, $message, array( 'status' => $status ) );
    }
}
