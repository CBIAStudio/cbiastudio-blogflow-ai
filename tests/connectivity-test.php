<?php
/**
 * Standalone tests for connector-independent authorization and request validation.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'CBIA_VERSION', '3.0.0' );

final class WP_Error {
    public function __construct( private string $code, string $message, array $data ) {}
    public function get_error_code(): string { return $this->code; }
}
function __( $message, $domain = "" ): string { return $message; }
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function get_option( $key, $default ) { return $GLOBALS['test_config'] ?? $default; }
function is_user_logged_in(): bool { return get_current_user_id() > 0; }
function get_current_user_id(): int { return $GLOBALS['test_user']; }
function current_user_can( $cap ): bool { return in_array( $cap, $GLOBALS['test_caps'], true ); }
function rest_validate_value_from_schema( $value, $schema, $param ) {
    return array_diff( $schema['required'], array_keys( $value ) ) ? new WP_Error( 'required', '', array() ) : true;
}
function cbia_cap_enabled( $name ): bool { return false; }
function cbia_get_settings(): array { return array(); }
function wp_timezone_string(): string { return 'UTC'; }
function wp_timezone(): DateTimeZone { return new DateTimeZone( 'UTC' ); }
function current_datetime(): DateTimeImmutable { return new DateTimeImmutable( '2026-01-01T12:00:00Z' ); }
function cbia_update_settings_merge( $input ): void { $GLOBALS['updated_settings'] = $input; }

final class CBIA_Connectivity_Journal {
    private static array $claims = array();
    public static function start( $channel, $name, $scope, $key ) {
        $claim = get_current_user_id() . '|' . $scope . '|' . $key;
        if ( null !== $key && isset( self::$claims[$claim] ) ) {
            return CBIA_Connectivity::error( 'duplicate_request', 409 );
        }
        self::$claims[$claim] = true;
        return 1;
    }
    public static function finish( int $id, string $status ): void {}
}

require __DIR__ . '/../includes/connectivity/class-cbia-connectivity-operations.php';
require __DIR__ . '/../includes/connectivity/class-cbia-connectivity.php';
require __DIR__ . '/../includes/connectivity/class-cbia-connectivity-adapters.php';

function check( bool $condition, string $label ): void {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL $label\n" );
        exit( 1 );
    }
    echo "PASS $label\n";
}
function has_error( $result, string $code ): bool {
    return is_wp_error( $result ) && 'cbia_connectivity_' . $code === $result->get_error_code();
}

$GLOBALS['test_user'] = 0;
$GLOBALS['test_caps'] = array( 'read', 'manage_options', 'publish_posts', 'edit_others_posts', 'upload_files' );
check( array() === CBIA_Connectivity::exposed( 'rest' ), 'off by default' );
check( has_error( CBIA_Connectivity::invoke( 'rest', 'diagnostics', array() ), 'authentication_required' ), 'anonymous blocked' );
$GLOBALS['test_user'] = 17;
$GLOBALS['test_config'] = array(
    'channels' => array( 'rest' => true, 'royal' => true ),
    'readonly' => array( 'royal' => false ),
    'grants' => array( 'diagnostics' => array( 17 ), 'schedule-set' => array( 17 ), 'oldposts-refresh-seo' => array( 17 ) ),
);
check( 'base' === CBIA_Connectivity::invoke( 'rest', 'diagnostics', array() )['edition'], 'granted read' );
check( has_error( CBIA_Connectivity::invoke( 'abilities', 'diagnostics', array() ), 'operation_forbidden' ), 'independent transport switches' );
check( has_error( CBIA_Connectivity::invoke( 'rest', 'schedule-set', array() ), 'operation_forbidden' ), 'read-only defaults to on' );
check( ! isset( CBIA_Connectivity::exposed( 'royal' )['oldposts-refresh-seo'] ), 'Base excludes Oldposts tools' );
check( has_error( CBIA_Connectivity::invoke( 'rest', 'diagnostics', array( 'unknown' => 1 ) ), 'invalid_parameters' ), 'additional fields denied' );
$GLOBALS['test_config']['readonly']['rest'] = false;
$input = array( 'interval_days' => 7, 'idempotency_key' => 'r1-test-7-schedule' );
check( has_error( CBIA_Connectivity::invoke( 'rest', 'schedule-set', array( 'interval_days' => 7 ) ), 'invalid_parameters' ), 'key required for writes' );
check( has_error( CBIA_Connectivity::invoke( 'rest', 'schedule-set', array( 'interval_days' => '7' ) + $input ), 'invalid_parameters' ), 'string to integer coercion denied' );
check( has_error( CBIA_Connectivity::invoke( 'rest', 'schedule-set', array( 'first_local' => '2026-02-30T12:30' ) + $input ), 'invalid_schedule_date' ), 'impossible date denied' );
$input['idempotency_key'] = 'r1-test-7-schedule-2';
check( is_array( CBIA_Connectivity::invoke( 'rest', 'schedule-set', $input ) ) && 7 === $GLOBALS['updated_settings']['publication_interval'], 'valid write reuses settings service' );
check( has_error( CBIA_Connectivity_Adapters::royal_execute( null, 'cbia_schedule_set', $input ), 'duplicate_request' ), 'duplicate across connectors' );
check( 'original' === CBIA_Connectivity_Adapters::royal_execute( 'original', 'cbia_schedule_set', $input ), 'Royal adapter preserves prior result' );
$GLOBALS['test_config']['grants']['generation-preview'] = array( 17 );
check( ! isset( CBIA_Connectivity::exposed( 'rest' )['generation-preview'] ), 'upgraded write grant does not enable paid generation' );
$GLOBALS['test_config']['paid']['rest'] = true;
check( isset( CBIA_Connectivity::exposed( 'rest' )['generation-preview'] ), 'explicit paid mode enables granted generation' );
check( ! isset( CBIA_Connectivity::exposed( 'royal' )['generation-preview'] ), 'paid permission is scoped to the connector' );
check( array() === CBIA_Connectivity_Catalog::extra_modes( 'post-update', array( 'title' => 'Draft update' ) ), 'ordinary content edits do not require publication' );
check( array( 'publish' ) === CBIA_Connectivity_Catalog::extra_modes( 'post-update', array( 'post_status' => 'future' ) ), 'scheduling needs a separate publish permission' );
check( array( 'paid' ) === CBIA_Connectivity_Catalog::extra_modes( 'schedule-set', array( 'image_fill' => true ) ), 'automated image fill requires the paid mode' );
$GLOBALS['test_caps'] = array( 'read' );
check( has_error( CBIA_Connectivity::invoke( 'rest', 'schedule-set', $input ), 'operation_forbidden' ), 'tool grant cannot elevate WordPress capability' );
$GLOBALS['test_user'] = 18;
check( has_error( CBIA_Connectivity::invoke( 'rest', 'diagnostics', array() ), 'operation_forbidden' ), 'per-user grants' );
