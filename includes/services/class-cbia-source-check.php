<?php
/**
 * Check public citations on demand without sending article contents or credentials.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CBIA_Source_Check {
    public static function check( array $urls, ?callable $resolver = null, ?callable $transport = null ): array {
        $results = array();
        foreach ( array_values( array_unique( $urls ) ) as $url ) {
            $results[] = self::inspect( $url, $resolver, $transport );
        }
        return $results;
    }

    private static function inspect( string $url, ?callable $resolver, ?callable $transport ): array {
        $parts = wp_parse_url( $url );
        $host = strtolower( $parts['host'] ?? '' );
        // Restrict the check to DNS names and ordinary HTTPS endpoints.
        if ( ( $parts['scheme'] ?? '' ) !== 'https' || isset( $parts['user'] ) || isset( $parts['pass'] )
            || isset( $parts['port'] ) && $parts['port'] !== 443
            || ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/D', $host )
            || preg_match( '/[\\\\\x00-\x20\x7f]/', $url ) || strlen( $url ) > 700 ) {
            return array( 'status' => 'invalid_url' );
        }
        // Query strings and fragments can contain signed tokens. Check the public resource path.
        $public_url = 'https://' . $host . ( $parts['path'] ?? '/' );
        if ( $transport === null ) {
            $proxy = new WP_HTTP_Proxy();
            if ( _wp_http_get_object()->block_request( $public_url )
                || ( $proxy->is_enabled() && $proxy->send_through_proxy( $public_url ) ) ) {
                return array( 'status' => 'blocked_by_site_policy' );
            }
        }
        $ips = cbia_provider_resolve_host_ips( $host, $resolver );
        $ipv4 = array_values( array_filter( $ips, static fn( $record ) => filter_var( $record, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) );
        foreach ( $ipv4 as $record ) {
            if ( ! self::public_ipv4( $record ) ) {
                return array( 'status' => 'blocked_destination' );
            }
        }
        if ( ! $ipv4 ) {
            return array( 'status' => 'public_ipv4_unavailable' );
        }
        $probe = $transport ?? array( self::class, 'head' );
        $code = $probe( $public_url, $host, $ipv4[0] );
        if ( $code === 0 ) {
            return array( 'status' => 'transport_error' );
        }
        if ( $code >= 200 && $code < 300 ) {
            $status = 'reachable';
        } elseif ( $code >= 300 && $code < 400 ) {
            $status = 'redirect_requires_review';
        } elseif ( in_array( $code, array( 401, 403, 405, 429, 503 ), true ) ) {
            $status = 'verification_unavailable';
        } elseif ( $code === 404 || $code === 410 ) {
            $status = 'missing';
        } else {
            $status = 'http_error';
        }
        return array( 'status' => $status, 'http_status' => $code, 'checked_path_only' => isset( $parts['query'] ) );
    }

    private static function public_ipv4( string $ip ): bool {
        if ( ! cbia_provider_ip_is_public( $ip ) ) {
            return false;
        }
        $address = ip2long( $ip );
        foreach ( array( '100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4' ) as $range ) {
            list( $network, $prefix ) = explode( '/', $range );
            $mask = -1 << ( 32 - (int) $prefix );
            if ( ( $address & $mask ) === ( ip2long( $network ) & $mask ) ) {
                return false;
            }
        }
        return true;
    }

    private static function head( string $url, string $host, string $ip ): int {
        if ( ! function_exists( 'curl_init' ) ) {
            return 0;
        }
        // The WordPress HTTP API can select a transport that re-resolves the hostname. This check requires a pinned IP and TLS hostname verification.
        $handle = curl_init( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_init
        if ( ! $handle ) {
            return 0;
        }
        $configured = curl_setopt_array( $handle, array( // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt_array
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
            CURLOPT_NETRC => CURL_NETRC_IGNORED,
            CURLOPT_RESOLVE => array( $host . ':443:' . $ip ),
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CAINFO => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
            CURLOPT_USERAGENT => 'BlogFlow Source Check',
        ) );
        if ( ! $configured ) {
            return 0;
        }
        $response = curl_exec( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_exec
        return $response === false ? 0 : (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo
    }
}
