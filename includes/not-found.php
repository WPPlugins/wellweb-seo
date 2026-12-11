<?php
/**
 * 404 Listener bootstrap
 *
 * Loads the not-found manager + logger + cron classes and wires them in.
 * Capture runs silently in Phase 1; admin UI lands in Phase 2; one-click
 * redirect creation in Phase 3; settings + retention in Phase 4.
 *
 * See docs/plans/not-found-listener.md for the full plan.
 */

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

require_once __DIR__ . '/not-found/class-not-found-manager.php';
require_once __DIR__ . '/not-found/class-not-found-logger.php';
require_once __DIR__ . '/not-found/class-not-found-cron.php';

WellWeb_SEO_NotFound_Manager::get_instance()->init();
WellWeb_SEO_NotFound_Logger::init();
WellWeb_SEO_NotFound_Cron::init();

if ( is_admin() ) {
  require_once __DIR__ . '/options-not-found.php';
}

/**
 * Settings store for the 404 listener — single option, default-on so an
 * upgrade keeps Phase 1's behaviour. Phase 4 surfaces these in the UI.
 *
 * @return array{enabled:bool, filter_bots:bool, retention_days:int, ignore_patterns:string}
 */
function wellweb_seo_not_found_get_settings() {
  $defaults = array(
    'enabled'         => true,
    'filter_bots'     => true,
    'retention_days'  => 90,
    'ignore_patterns' => '',
  );
  $stored = get_option( 'wellweb_seo_not_found_settings', array() );
  if ( ! is_array( $stored ) ) {
    $stored = array();
  }
  $merged = array_merge( $defaults, $stored );
  $merged['enabled']        = ! empty( $merged['enabled'] );
  $merged['filter_bots']    = ! empty( $merged['filter_bots'] );
  $merged['retention_days'] = max( 1, min( 3650, (int) $merged['retention_days'] ) );
  $merged['ignore_patterns'] = is_string( $merged['ignore_patterns'] ) ? $merged['ignore_patterns'] : '';
  return $merged;
}

/**
 * Match a path against the user-supplied ignore patterns (newline-separated
 * shell globs — `fnmatch` semantics). Returns true on first match. Empty
 * pattern list returns false.
 */
function wellweb_seo_not_found_path_matches_ignore( $path, $patterns_text ) {
  $patterns_text = trim( (string) $patterns_text );
  if ( $patterns_text === '' ) {
    return false;
  }
  $lines = preg_split( '/\r\n|\r|\n/', $patterns_text );
  foreach ( (array) $lines as $line ) {
    $pat = trim( $line );
    if ( $pat === '' || $pat[0] === '#' ) {
      continue;
    }
    if ( function_exists( 'fnmatch' ) ) {
      if ( fnmatch( $pat, $path ) ) {
        return true;
      }
    } else {
      // fnmatch missing on some Windows PHP builds — fall back to a simple
      // wildcard match.
      $regex = '#^' . str_replace(
        array( '\*', '\?' ),
        array( '.*', '.' ),
        preg_quote( $pat, '#' )
      ) . '$#';
      if ( preg_match( $regex, $path ) ) {
        return true;
      }
    }
  }
  return false;
}

/**
 * Classify a 404 by path shape: a vulnerability probe, or a URL worth fixing.
 *
 * The old approach filtered on user agent, and scanners send a browser UA —
 * on the site this was measured on, eleven of twelve logged rows were probes
 * and "Filter bots and crawlers" caught none of them. The path is the honest
 * signal (docs/plans/the-redesign.md §4).
 *
 * Probes are classified FIRST and a probe match always wins: scanners send
 * referrers too, so a same-site referrer is a signal only after the probe
 * check, never an override. Classified, not discarded — a spike in probes is
 * worth seeing; twelve rows of them is not.
 *
 * @param string $path     Request path, leading slash, no query string.
 * @param string $referrer The referrer header, may be ''.
 * @return string 'probe' | 'worth'
 */
function wellweb_seo_not_found_classify( $path, $referrer = '' ) {
  $path  = (string) $path;
  $lower = strtolower( $path );

  // Traversal, encoded or plain.
  if ( strpos( $lower, '../' ) !== false || strpos( $lower, '..\\' ) !== false
    || strpos( $lower, '%2e%2e' ) !== false ) {
    return 'probe';
  }

  // Executable and backup extensions. Static-asset extensions never reach the
  // log at all (WellWeb_SEO_NotFound_Logger::SKIP_EXTENSIONS); what arrives
  // with one of THESE is someone looking for a shell or a leftover dump.
  $ext = strtolower( (string) pathinfo( $lower, PATHINFO_EXTENSION ) );
  $probe_extensions = array(
    'php', 'php5', 'php7', 'phtml', 'asp', 'aspx', 'jsp', 'cgi', 'pl', 'sh',
    'sql', 'bak', 'old', 'orig', 'save', 'swp', 'env', 'ini', 'log',
    'rar', '7z', 'tar', 'tgz',
  );
  if ( $ext !== '' && in_array( $ext, $probe_extensions, true ) ) {
    return 'probe';
  }

  // Known probe segments: config files, admin panels, VCS and env leftovers.
  // Plugin, theme and core directories carry no content routes — a 404 under
  // one is a scanner fingerprinting for a vulnerable version.
  $probe_segments = array(
    'phpinfo', 'phpmyadmin', 'adminer', '.git', '.svn', '.env', '.aws', '.ssh',
    'wp-config', '/vendor/', '/cgi-bin/', 'xmlrpc', 'wlwmanifest', '.ds_store',
    'wp-content/debug', 'eval-stdin',
    '/wp-content/plugins/', '/wp-content/themes/', '/wp-includes/',
    '/.vscode', '/.idea', 'sftp-config', '/actuator', '/autodiscover',
    '/owa/', '/boaform', '/hnap1', '/telescope', '/_ignition', '/.well-known/',
  );
  foreach ( $probe_segments as $segment ) {
    if ( strpos( $lower, $segment ) !== false ) {
      return 'probe';
    }
  }

  // Survived the probe check. Content-shaped — extensionless, /-terminated or
  // .html — is a plausible route; a same-site referrer means a genuinely
  // broken link even when the shape is odd.
  if ( $ext === '' || 'html' === $ext || 'htm' === $ext || substr( $lower, -1 ) === '/' ) {
    return 'worth';
  }

  if ( $referrer !== '' ) {
    $ref_host  = strtolower( (string) wp_parse_url( (string) $referrer, PHP_URL_HOST ) );
    $site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    if ( $ref_host !== '' && $ref_host === $site_host ) {
      return 'worth';
    }
  }

  // An extension the log accepts but no content route uses, arriving from
  // nowhere: noise. It rides with the probes line rather than the work list —
  // two buckets on screen, because a third would need its own explanation.
  return 'probe';
}
