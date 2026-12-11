<?php
/**
 * Shared Google service-account JWT helper.
 *
 * Any Google API the service account calls (core: the GSC URL Inspection API,
 * scope webmasters.readonly) signs the same RS256 JWT against the same
 * encrypted service-account credentials. This module centralizes that logic
 * so we don't have two copies drifting apart.
 *
 * Token cache key includes the scope hash, so each scope gets its own cached
 * access token. 50-minute TTL (token actually lives 60).
 *
 * Public API:
 *   wellweb_seo_get_google_access_token( $scope ) → string|WP_Error
 *   wellweb_seo_get_service_account_json()        → array|null
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once __DIR__ . '/functions.php';

/**
 * Read + decode the encrypted service-account JSON from options.
 * Returns null when not configured.
 */
function wellweb_seo_get_service_account_json() {
  $raw = wellweb_seo_get_api_key( 'wellweb-seo-gsc-service-account' );
  if ( empty( $raw ) ) {
    return null;
  }
  $sa = json_decode( $raw, true );
  if ( ! is_array( $sa ) || empty( $sa['client_email'] ) || empty( $sa['private_key'] ) || empty( $sa['token_uri'] ) ) {
    return null;
  }
  return $sa;
}


/**
 * Google's token endpoint. Fixed here rather than read from the uploaded key
 * file: the file's `token_uri` is whatever the file says, and the signed
 * assertion must only ever be sent to Google.
 */
if ( ! defined( 'WELLWEB_SEO_GOOGLE_TOKEN_URI' ) ) {
  define( 'WELLWEB_SEO_GOOGLE_TOKEN_URI', 'https://oauth2.googleapis.com/token' );
}

/**
 * Get a cached access token for the given OAuth2 scope, minting a new one
 * via JWT-bearer flow if needed.
 *
 * @param string $scope Full OAuth scope URL (e.g. "https://www.googleapis.com/auth/webmasters.readonly").
 * @return string|WP_Error
 */
function wellweb_seo_get_google_access_token( $scope ) {
  $sa = wellweb_seo_get_service_account_json();
  if ( ! $sa ) {
    return new WP_Error(
      'gsc_not_configured',
      __( 'Google service account not configured.', 'wellweb-seo' )
    );
  }

  $cache_key = 'wellweb_google_token_' . substr( md5( $scope ), 0, 12 );
  $cached = get_transient( $cache_key );
  if ( $cached ) {
    return $cached;
  }

  $jwt = wellweb_seo_build_google_jwt( $sa, $scope );
  if ( is_wp_error( $jwt ) ) {
    return $jwt;
  }

  $response = wp_remote_post( WELLWEB_SEO_GOOGLE_TOKEN_URI, array(
    'body'    => array(
      'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
      'assertion'  => $jwt,
    ),
    'timeout' => 30,
  ) );

  if ( is_wp_error( $response ) ) {
    return $response;
  }

  $body = json_decode( wp_remote_retrieve_body( $response ), true );

  if ( empty( $body['access_token'] ) ) {
    return new WP_Error(
      'token_error',
      isset( $body['error_description'] ) ? $body['error_description'] : __( 'Failed to obtain access token.', 'wellweb-seo' )
    );
  }

  // Cache for 50 minutes — token actually lives 60.
  set_transient( $cache_key, $body['access_token'], 50 * MINUTE_IN_SECONDS );

  return $body['access_token'];
}


function wellweb_seo_build_google_jwt( $sa, $scope ) {
  if ( ! function_exists( 'openssl_sign' ) ) {
    return new WP_Error( 'no_openssl', __( 'OpenSSL is not available.', 'wellweb-seo' ) );
  }

  $now = time();
  $header = array( 'alg' => 'RS256', 'typ' => 'JWT' );
  $claims = array(
    'iss'   => $sa['client_email'],
    'scope' => $scope,
    'aud'   => WELLWEB_SEO_GOOGLE_TOKEN_URI,
    'iat'   => $now,
    'exp'   => $now + 3600,
  );

  $header_b64 = wellweb_seo_base64url_encode( wp_json_encode( $header ) );
  $claims_b64 = wellweb_seo_base64url_encode( wp_json_encode( $claims ) );
  $signing_input = $header_b64 . '.' . $claims_b64;

  $signature = '';
  $ok = openssl_sign( $signing_input, $signature, $sa['private_key'], OPENSSL_ALGO_SHA256 );
  if ( ! $ok ) {
    return new WP_Error( 'jwt_sign_failed', __( 'Failed to sign JWT.', 'wellweb-seo' ) );
  }

  return $signing_input . '.' . wellweb_seo_base64url_encode( $signature );
}


function wellweb_seo_base64url_encode( $data ) {
  return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
}
