<?php
/**
 * Not-Found Logger
 *
 * Captures front-end 404s on template_redirect (priority 11 — runs after the
 * plugin's own status-code/redirect handlers at 9 and 10 so we don't log URLs
 * the plugin itself rewrote). Skips admin / AJAX / REST / cron contexts,
 * static-asset extensions, system paths, and bot user-agents.
 *
 * Caveat: full-page caching plugins (W3TC, WP Rocket) and edge caches
 * (Cloudflare) may serve cached 404 HTML without WordPress ever running this
 * hook. Those misses won't be captured.
 */

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

class WellWeb_SEO_NotFound_Logger {

  /**
   * Static-asset extensions we never log — a missing CSS/font/image is a
   * theme/plugin bug, not an inbound-link recovery candidate.
   */
  const SKIP_EXTENSIONS = array(
    'css', 'js', 'map',
    'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'webp', 'avif',
    'woff', 'woff2', 'ttf', 'eot', 'otf',
    'txt', 'xml', 'pdf',
    'mp3', 'mp4', 'webm', 'ogg', 'wav',
    'zip', 'gz',
  );

  /**
   * Path prefixes we never log — admin, auth, REST, cron, XML-RPC are all
   * either non-user-facing or expected to produce 404s for legitimate
   * reasons (e.g. probing scrapers hitting /xmlrpc.php).
   */
  const SKIP_PATH_PREFIXES = array(
    '/wp-admin/',
    '/wp-login.php',
    '/wp-json/',
    '/wp-cron.php',
    '/xmlrpc.php',
  );

  /**
   * User-agent regex that flags crawlers/bots/automation. Second line: AI
   * crawlers and agents whose UA carries no "bot"; third: HTTP libraries and
   * scanners, which never browse — a person does not arrive via python-requests.
   */
  const BOT_UA_REGEX = '/bot|crawl|spider|fetch|index|preview|archive|monitor|headless|phantom|wget|curl|libwww|slurp|baidu|yandex|duckduck'
    . '|gpt|chatgpt|claude|anthropic|perplexity|bytespider|ccbot|meta-external|google-extended|cohere|facebookexternalhit|whatsapp|telegram'
    . '|python|go-http-client|axios|node-fetch|undici|okhttp|java\/|scrapy|httpclient|guzzle|zgrab|masscan|nuclei|nmap|sqlmap|nikto|wpscan/i';

  public static function init() {
    add_action( 'template_redirect', array( __CLASS__, 'maybe_log' ), 11 );
  }

  public static function maybe_log() {
    if ( ! is_404() ) {
      return;
    }

    if ( is_admin() ) {
      return;
    }
    if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
      return;
    }
    if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
      return;
    }
    if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
      return;
    }

    $settings = wellweb_seo_not_found_get_settings();
    if ( ! $settings['enabled'] ) {
      return;
    }

    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
    if ( $request_uri === '' ) {
      return;
    }

    // Normalize: keep path only — strip query string and fragment. UTM tags
    // on broken inbound links would otherwise mint thousands of near-
    // duplicate rows.
    $path = wp_parse_url( $request_uri, PHP_URL_PATH );
    if ( ! is_string( $path ) || $path === '' ) {
      return;
    }
    if ( $path[0] !== '/' ) {
      $path = '/' . $path;
    }

    // Skip system paths.
    foreach ( self::SKIP_PATH_PREFIXES as $prefix ) {
      if ( strpos( $path, $prefix ) === 0 ) {
        return;
      }
    }

    // Skip static assets by extension.
    $ext = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
    if ( $ext !== '' && in_array( $ext, self::SKIP_EXTENSIONS, true ) ) {
      return;
    }

    // User-supplied ignore globs.
    if ( wellweb_seo_not_found_path_matches_ignore( $path, $settings['ignore_patterns'] ) ) {
      return;
    }

    $ua        = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '';
    // No user agent at all is a script: every browser sends one.
    $is_bot    = ( $ua === '' || preg_match( self::BOT_UA_REGEX, $ua ) );
    if ( $is_bot && $settings['filter_bots'] ) {
      return;
    }
    $ua_bucket = $is_bot ? 'bot' : 'browser';

    // Referrer is the value-add — it tells the user where the broken link
    // lives so they can prioritize the fix.
    $referrer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) ) : '';
    $referrer = self::truncate( $referrer, 2048 );
    // /x and /x/ are one broken address, and one redirect answers both
    // (wellweb_seo_redirect_path_key()), so they are one row in the log.
    if ( strlen( $path ) > 1 ) {
      $path = '/' . trim( $path, '/' );
    }
    $path     = self::truncate( $path, 2048 );

    WellWeb_SEO_NotFound_Manager::record_hit( $path, $referrer, $ua_bucket );
  }

  private static function truncate( $value, $max ) {
    if ( ! is_string( $value ) ) {
      return '';
    }
    if ( strlen( $value ) <= $max ) {
      return $value;
    }
    return substr( $value, 0, $max );
  }
}
