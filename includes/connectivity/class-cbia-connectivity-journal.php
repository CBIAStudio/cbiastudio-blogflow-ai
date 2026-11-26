<?php
/**
 * Site-local audit and idempotency journal. It stores metadata only.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CBIA_Connectivity_Journal {
    public static function table(): string {
        global $wpdb;
        return $wpdb->prefix . 'cbia_connectivity_log';
    }

    public static function install(): bool {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = self::table();
        $collation = $wpdb->get_charset_collate();
        dbDelta( "CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            request_hash char(64) NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            channel varchar(16) NOT NULL,
            operation varchar(64) NOT NULL,
            status varchar(16) NOT NULL,
            recorded_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY request_hash (request_hash),
            KEY recorded_at (recorded_at)
        ) $collation;" );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify schema installation.
        return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
    }

    public static function start( string $channel, string $name, string $scope, ?string $key ) {
        global $wpdb;
        $user = get_current_user_id();
        $hash = hash( 'sha256', $user . '|' . $scope . '|' . ( $key ?? wp_generate_uuid4() ) );
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A unique index atomically claims each request across processes and transports.
        $inserted = $wpdb->query( $wpdb->prepare(
            'INSERT IGNORE INTO %i (request_hash, user_id, channel, operation, status, recorded_at) VALUES (%s, %d, %s, %s, %s, %s)',
            $table, $hash, $user, $channel, $name, 'started', gmdate( 'Y-m-d H:i:s' )
        ) );
        if ( 1 === $inserted ) {
            return (int) $wpdb->insert_id;
        }
        if ( 0 === $inserted ) {
            return CBIA_Connectivity::error( 'duplicate_request', 409 );
        }
        return CBIA_Connectivity::error( 'journal_unavailable', 503 );
    }

    public static function finish( int $id, string $status ): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Update this request's journal entry.
        $wpdb->update( self::table(), array( 'status' => $status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
        // Keep unresolved requests and recent metadata. Expire resolved entries in bounded batches.
        if ( 0 === $id % 100 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bound audit retention and cleanup cost.
            $wpdb->query( $wpdb->prepare(
                'DELETE FROM %i WHERE recorded_at < %s AND status IN (%s, %s) ORDER BY id LIMIT 1000',
                self::table(), gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ), 'completed', 'failed'
            ) );
        }
    }

    public static function recent( string $channel = '', string $status = '' ): array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read only the latest audit metadata.
        return (array) $wpdb->get_results( $wpdb->prepare(
            'SELECT user_id, channel, operation, status, recorded_at FROM %i WHERE (%s = \'\' OR channel = %s) AND (%s = \'\' OR status = %s) ORDER BY id DESC LIMIT 50',
            self::table(), $channel, $channel, $status, $status
        ), ARRAY_A );
    }
}
