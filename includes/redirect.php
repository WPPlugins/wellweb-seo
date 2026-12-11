<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * A path as the redirect and status-code rules compare it: with a leading
 * slash, without a trailing one (the root stays "/"), in lower case.
 *
 * Rules used to match on the exact string, so a rule saved as /blog/ did
 * nothing for a visitor who typed /blog — the redirect existed and the site
 * still answered 404. Whether an address ends in a slash is not something a
 * visitor, or a link someone else wrote, can be expected to get right.
 *
 * @param string $path
 * @return string
 */
function wellweb_seo_redirect_path_key( $path ) {
  $path = '/' . trim( (string) $path, '/' );
  return function_exists( 'mb_strtolower' ) ? mb_strtolower( $path, 'UTF-8' ) : strtolower( $path );
}

/**
 * The form a rule's source address is stored in: a path on this site, without
 * the domain and without a trailing slash, its query string kept. Case is kept
 * as typed; matching ignores it. A source on another host is left alone.
 *
 * @param string $from
 * @return string
 */
function wellweb_seo_normalize_redirect_from( $from ) {
  $from = trim( (string) $from );
  if ( $from === '' ) {
    return '';
  }

  $parts = wp_parse_url( $from );
  if ( ! is_array( $parts ) ) {
    return $from;
  }
  $path = isset( $parts['path'] ) ? $parts['path'] : '';
  if ( ! empty( $parts['host'] ) && wellweb_seo_redirect_from_is_foreign( $from ) ) {
    // "blog-post/" typed without its leading slash used to be saved as
    // "http://blog-post/": a host no site can have (no dot), so it is the
    // first segment of a path here. A real host is left alone.
    if ( false !== strpos( $parts['host'], '.' ) ) {
      return $from;
    }
    $path = $parts['host'] . '/' . ltrim( $path, '/' );
  }

  $path = '/' . trim( $path, '/' );

  return $path . ( isset( $parts['query'] ) && $parts['query'] !== '' ? '?' . $parts['query'] : '' );
}

/**
 * Whether a rule's source names a host other than this site's. Requests only
 * ever arrive for this site, so such a rule can never apply; read by its path
 * alone, "https://other.test/" would claim this site's home page.
 *
 * @param string $from
 * @return bool
 */
function wellweb_seo_redirect_from_is_foreign( $from ) {
  $host = (string) wp_parse_url( trim( (string) $from ), PHP_URL_HOST );
  if ( '' === $host ) {
    return false;
  }
  return strtolower( $host ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
}

/**
 * What two rules must share to be rules for the same address: the compared
 * path plus the query string, if the rule names one.
 *
 * @param string $from
 * @return string
 */
function wellweb_seo_redirect_from_key( $from ) {
  $from  = wellweb_seo_normalize_redirect_from( $from );
  $query = strpos( $from, '?' );

  return false === $query
    ? wellweb_seo_redirect_path_key( $from )
    : wellweb_seo_redirect_path_key( substr( $from, 0, $query ) ) . substr( $from, $query );
}

/**
 * Rules that claim the same address and send it to different places. Only the
 * first of each can ever fire, so the screen lists them for a person to settle.
 *
 * @param array $redirects
 * @return array[] Each { from, targets[] }.
 */
function wellweb_seo_redirect_conflicts( $redirects ) {
  $seen = array();
  foreach ( (array) $redirects as $redirect ) {
    if ( empty( $redirect['from'] ) || empty( $redirect['to'] ) ) {
      continue;
    }
    $key = wellweb_seo_redirect_from_key( $redirect['from'] );
    $seen[ $key ]['from']      = isset( $seen[ $key ]['from'] ) ? $seen[ $key ]['from'] : (string) $redirect['from'];
    $seen[ $key ]['targets'][] = (string) $redirect['to'];
  }

  $conflicts = array();
  foreach ( $seen as $entry ) {
    $targets = array_values( array_unique( $entry['targets'] ) );
    if ( count( $targets ) > 1 ) {
      $conflicts[] = array( 'from' => $entry['from'], 'targets' => $targets );
    }
  }

  return $conflicts;
}

// HTTP Status Codes (404, 410, 451, 503) — runs before redirects.
//
// Priority 0 and, for the redirect table below, 1: both ahead of WordPress's
// own redirect_canonical() at 10. A rule for /old must answer /old in one
// hop; left to run after core, a request core can correct first (/old to
// /old/) reached the rule on its second hop.
add_action('template_redirect', 'wellweb_seo_status_codes', 0 );
function wellweb_seo_status_codes(){
  $entries = (array) get_option('wellweb-seo-status-codes', array());

  if ( empty($entries) ) {
    return;
  }

  $current_uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
  $current_path = (string) wp_parse_url( $current_uri, PHP_URL_PATH );
  if ( '' === $current_path ) {
    $current_path = '/';
  }
  $current_key   = wellweb_seo_redirect_path_key( $current_path );
  $current_query = (string) wp_parse_url( $current_uri, PHP_URL_QUERY );

  // Same two passes as the redirect matcher: an entry that names a query
  // string matches only that exact address; one without matches the path, so
  // /old/?utm_source=chatgpt.com still gets the 410 set for /old/.
  $match = null;
  foreach ( array( 'exact', 'path' ) as $pass ) {
    foreach ( $entries as $entry ) {
      if ( empty($entry['url']) || empty($entry['code']) ) {
        continue;
      }

      // Only allow supported status codes
      if ( ! in_array( intval($entry['code']), array(404, 410, 451, 503), true ) ) {
        continue;
      }

      $url = $entry['url'];

      // Ensure leading slash
      if ( strpos($url, '/') !== 0 ) {
        $url = '/' . $url;
      }

      $url_query = (string) wp_parse_url( $url, PHP_URL_QUERY );
      $same_path = wellweb_seo_redirect_path_key( (string) wp_parse_url( $url, PHP_URL_PATH ) ) === $current_key;

      if ( 'exact' === $pass ) {
        if ( ! $same_path || $url_query !== $current_query ) {
          continue;
        }
      } elseif ( '' !== $url_query || ! $same_path ) {
        continue;
      }

      $match = $entry;
      break 2;
    }
  }

  if ( null === $match ) {
    return;
  }

  $code = intval($match['code']);

  status_header($code);

  if ( $code === 404 || $code === 410 ) {
    global $wp_query;
    $wp_query->set_404();

    // Try to load theme 404 template
    $template = get_404_template();
    if ( $template ) {
      include $template;
    } else {
      // Fallback
      nocache_headers();
      echo '<html><body><h1>' . (int) $code . '</h1>';
      echo $code === 404 ? '<p>Not Found</p>' : '<p>Gone</p>';
      echo '</body></html>';
    }
  } elseif ( $code === 451 ) {
    nocache_headers();
    echo '<html><body>';
    echo '<h1>451 Unavailable For Legal Reasons</h1>';
    echo '<p>This content has been removed due to a legal request.</p>';
    echo '</body></html>';
  } elseif ( $code === 503 ) {
    header('Retry-After: 3600');
    nocache_headers();
    echo '<html><body>';
    echo '<h1>503 Service Unavailable</h1>';
    echo '<p>This page is temporarily unavailable. Please try again later.</p>';
    echo '</body></html>';
  }

  exit;
}

// This block handles redirect of individual post / pages
add_action('template_redirect', 'wellweb_seo_redirect', 10 );
function wellweb_seo_redirect(){

  if( !is_singular() ) {
    return;
  }

  $item = get_post();

  $meta = get_post_meta( $item->ID, 'wellweb-seo-redirect', true );

  if( empty($meta) || empty($meta['to']) ) {
    return;
  }

  $code = !empty($meta['code']) ? intval($meta['code']) : 301;
  
  // Valid redirect codes only
  if ($code < 300 || $code > 399) {
    $code = 301; // fallback to 301 if invalid
  }

  if( preg_match( '/^\d+$/', $meta['to'] ) ) {
    // we try to redirect to a post 
    $to = get_post( $meta['to'] );
    if( !$to ) {
      return;
    }
    
    // Prevent redirect loops
    if ($to->ID === $item->ID) {
      return;
    }

    $url = get_the_permalink( $to );

    // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- $url is a permalink from this site; kept consistent with the off-site branch below.
    wp_redirect( $url, $code, 'Well Web SEO Plugin' );
    exit;
  }
  else {
    // Prevent redirect loops
    $current_url = get_the_permalink($item);
    $target_url = $meta['to'];
    
    // Normalize URLs for comparison
    $current_path = wp_parse_url($current_url, PHP_URL_PATH);
    $target_path = wp_parse_url($target_url, PHP_URL_PATH);
    
    if ($current_path === $target_path) {
      return; // prevent loop
    }
    
    // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- a redirect manager must be able to send visitors off-site; wp_safe_redirect() would rewrite any external target to the home page. The target is admin-configured and sanitised on save.
    wp_redirect( $meta['to'], $code, 'Well Web SEO Plugin' );
    exit;
  }

} // wellweb_seo_redirect


add_action('template_redirect', 'wellweb_seo_redirect_static', 1 );
function wellweb_seo_redirect_static(){

  $redirects = (array) get_option('wellweb-seo-redirects', array());

  // Skip processing if no redirects
  if (empty($redirects)) {
    return;
  }

  // Get the current request URI for comparison
  $current_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

  // Rules match on the path, so tracking parameters (?utm_source=chatgpt.com,
  // ?fbclid=…) that AI assistants and ad platforms append don't break them.
  $current_path  = (string) wp_parse_url( $current_uri, PHP_URL_PATH );
  $current_query = (string) wp_parse_url( $current_uri, PHP_URL_QUERY );
  if ( '' === $current_path ) {
    $current_path = '/';
  }
  // Paths are compared without their trailing slash and without regard to
  // case — see wellweb_seo_redirect_path_key().
  $current_key = wellweb_seo_redirect_path_key( $current_path );

  // Two passes: 1) exact match including the query string, so a rule that
  // names a query (/promo/?src=x) wins; 2) path-only match for rules without one.
  $match      = null;
  $match_path = '';
  $path_only  = false;

  foreach ( array( 'exact', 'path' ) as $pass ) {
    foreach ( $redirects as $redirect ) {
      // Skip incomplete redirects
      if (empty($redirect['from']) || empty($redirect['to'])) {
        continue;
      }

      // Rules saved before sources were normalised are read the same way as
      // new ones; a source on another host can never be this request.
      $from = wellweb_seo_normalize_redirect_from( $redirect['from'] );
      if ( wellweb_seo_redirect_from_is_foreign( $from ) ) {
        continue;
      }

      // Parse URL to ensure proper comparison
      $parts = wp_parse_url( $from );

      // Skip malformed URLs
      if ($parts === false || !isset($parts['path'])) {
        continue;
      }

      $from_path = $parts['path'];

      // Ensure path starts with a slash
      if (strpos($from_path, '/') !== 0) {
        $from_path = '/' . $from_path;
      }

      $from_query = isset( $parts['query'] ) ? (string) $parts['query'] : '';
      $from_full  = $from_path . ( '' !== $from_query ? '?' . $from_query : '' );
      $same_path  = wellweb_seo_redirect_path_key( $from_path ) === $current_key;

      if ( 'exact' === $pass ) {
        if ( ! $same_path || $from_query !== $current_query ) {
          continue;
        }
        $from_key = $from_full;
      } else {
        // Rules that name a query string only ever match exactly.
        if ( '' !== $from_query || ! $same_path ) {
          continue;
        }
        $from_key = $from_path;
      }

      // Skip if 'to' and 'from' are the same (loop)
      if ( $redirect['from'] === $redirect['to'] || $from_key === $redirect['to'] ) {
        continue;
      }

      $match      = $redirect;
      $match_path = $from_path;
      $path_only  = ( 'path' === $pass );
      break 2;
    }
  }

  if ( null === $match ) {
    return;
  }

  $to = $match['to'];

  // Set default redirect code if missing
  $code = !empty($match['code']) ? intval($match['code']) : 301;

  // Valid redirect codes only
  if ($code < 300 || $code > 399) {
    $code = 301; // fallback to 301 if invalid
  }

  // Handle post ID redirects
  if (preg_match('/^\d+$/', $to)) {
    $toPost = get_post(intval($to));

    if (!$toPost) {
      return;
    }

    $url = get_the_permalink($toPost);

    // Skip if URL couldn't be generated
    if (empty($url)) {
      return;
    }

    // Final URL normalization
    $parsed = wp_parse_url($url);
    $target = isset($parsed['path']) ? $parsed['path'] : '/';

    if (!empty($parsed['query'])) {
      $target .= "?" . $parsed['query'];
    }

    $to_url = home_url($target);
  }
  else {
    $to_url = $to;
  }

  // Carry the visitor's query string to the target, merged with the target's
  // own parameters (the target's values win).
  if ( $path_only && '' !== $current_query ) {
    $to_url = wellweb_seo_merge_query( $to_url, $current_query );
  }

  // Prevent self-redirects. A path-only match carries the query along, so it
  // compares paths — otherwise /loop/?y=2 → /loop/?x=1&y=2 would repeat
  // forever. An exact match compares path + query, so /page/?old=1 → /page/
  // still works.
  $to_host  = wp_parse_url( $to_url, PHP_URL_HOST );
  $is_local = empty( $to_host ) || $to_host === wp_parse_url( home_url(), PHP_URL_HOST );
  if ( $is_local ) {
    $to_path  = (string) wp_parse_url( $to_url, PHP_URL_PATH );
    $to_path  = '' === $to_path ? '/' : $to_path;
    $to_query = (string) wp_parse_url( $to_url, PHP_URL_QUERY );
    $same_target = wellweb_seo_redirect_path_key( $to_path ) === $current_key;
    if ( $path_only ? $same_target : ( $same_target && $to_query === $current_query ) ) {
      return;
    }
  }

  // Phase 3 of the 404 listener — if a log row exists for this path, bump
  // its caught_count so the user can see how many 404s the redirect has
  // resolved since they created it. No-op if no log row matches. The log
  // keys rows on the path alone.
  if ( class_exists( 'WellWeb_SEO_NotFound_Manager' ) ) {
    WellWeb_SEO_NotFound_Manager::increment_caught( $match_path );
  }

  // Perform redirect
  // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- as above: off-site redirect targets are the point of the feature, and are admin-configured.
  wp_redirect($to_url, $code, 'Well Web SEO Plugin');
  exit;
}

/**
 * Append a request query string to a redirect target, keeping the target's
 * own parameters (they win on conflict) and any #fragment.
 */
function wellweb_seo_merge_query( $url, $request_query ) {
  $fragment = '';
  $hash     = strpos( $url, '#' );
  if ( false !== $hash ) {
    $fragment = substr( $url, $hash );
    $url      = substr( $url, 0, $hash );
  }

  $base         = $url;
  $target_query = '';
  $q            = strpos( $url, '?' );
  if ( false !== $q ) {
    $base         = substr( $url, 0, $q );
    $target_query = substr( $url, $q + 1 );
  }

  $target_args  = array();
  $request_args = array();
  if ( '' !== $target_query ) {
    wp_parse_str( $target_query, $target_args );
  }
  wp_parse_str( $request_query, $request_args );

  $merged = $target_args + $request_args;
  if ( empty( $merged ) ) {
    return $url . $fragment;
  }

  return $base . '?' . http_build_query( $merged, '', '&', PHP_QUERY_RFC3986 ) . $fragment;
}


// Add a validation/sanitization function for redirects
add_filter('pre_update_option_wellweb-seo-redirects', 'wellweb_seo_validate_redirects', 10, 2);
function wellweb_seo_validate_redirects($new_value, $old_value) {
  // If empty array, return it (allows clearing all redirects)
  if (empty($new_value) || !is_array($new_value)) {
    return array();
  }
  
  $validated = array();
  $site_url = home_url();
  $seen_pairs = array();
  
  foreach ($new_value as $redirect) {
    // Skip incomplete redirects
    if (empty($redirect['from']) || empty($redirect['to'])) {
      continue;
    }
    
    // Sanitize inputs
    $from = sanitize_text_field($redirect['from']);
    $to = sanitize_text_field($redirect['to']);
    $code = !empty($redirect['code']) ? intval($redirect['code']) : 301;
    
    // One stored form per address: a path on this site, no domain, no
    // trailing slash. /blog and /blog/ are the same rule.
    $from = wellweb_seo_normalize_redirect_from( $from );
    
    // Skip potential loops
    if ($from === $to) {
      continue;
    }
    
    // Normalize and compare URLs to prevent loops
    $from_path = wp_parse_url($from, PHP_URL_PATH);
    $to_path = wp_parse_url($to, PHP_URL_PATH);
    $to_host = wp_parse_url($to, PHP_URL_HOST);
    $to_local = empty($to_host) || strtolower($to_host) === strtolower((string) wp_parse_url($site_url, PHP_URL_HOST));

    if ($from_path && $to_path && $from_path === $to_path) {
      continue;
    }

    // The same path with only the slash or the case changed, and no query on
    // either side, is WordPress's own job (/about to /about/) and would loop here.
    if ($to_local && $from_path && $to_path && false === strpos($from, '?') && false === strpos($to, '?')
        && wellweb_seo_redirect_path_key($from_path) === wellweb_seo_redirect_path_key($to_path)) {
      continue;
    }

    // A second rule for the same address going to the same place is a
    // duplicate and is dropped. One going somewhere else is kept: which of
    // the two is right is a person's call (wellweb_seo_redirect_conflicts()).
    $pair = wellweb_seo_redirect_from_key($from) . "\n" . $to;
    if (isset($seen_pairs[$pair])) {
      continue;
    }
    $seen_pairs[$pair] = true;
    
    // Ensure valid redirect code
    if ($code < 300 || $code > 399) {
      $code = 301;
    }
    
    // Build clean redirect entry
    $clean_redirect = array(
      'from' => $from,
      'to' => $to,
      'code' => $code
    );
    
    // When the rule was last edited — the redirect screen shows it.
    if (!empty($redirect['modified'])) {
      $clean_redirect['modified'] = sanitize_text_field($redirect['modified']);
    }

    // Preserve usage information if available
    if (!empty($redirect['used'])) {
      $clean_redirect['used'] = sanitize_text_field($redirect['used']);
    }
    
    // Preserve label if available
    if (!empty($redirect['label'])) {
      $clean_redirect['label'] = wp_kses_post($redirect['label']);
    }
    
    $validated[] = $clean_redirect;
  }
  
  return $validated;
}


// Validation/sanitization for status codes
add_filter('pre_update_option_wellweb-seo-status-codes', 'wellweb_seo_validate_status_codes', 10, 2);
function wellweb_seo_validate_status_codes($new_value, $old_value) {
  if (empty($new_value) || !is_array($new_value)) {
    return array();
  }

  $validated = array();
  $valid_codes = array(404, 410, 451, 503);

  foreach ($new_value as $entry) {
    if (empty($entry['url']) || empty($entry['code'])) {
      continue;
    }

    $url = sanitize_text_field($entry['url']);
    $code = intval($entry['code']);

    // Ensure leading slash
    if (strpos($url, '/') !== 0) {
      $url = '/' . $url;
    }

    if (!in_array($code, $valid_codes, true)) {
      continue;
    }

    $validated[] = array(
      'url'      => $url,
      'code'     => $code,
      'modified' => isset($entry['modified']) ? sanitize_text_field($entry['modified']) : null,
      'note'     => isset($entry['note']) ? sanitize_text_field($entry['note']) : '',
    );
  }

  return $validated;
}


/**
 * One pass over the redirects saved before 2.33.5, to put every source address
 * in the stored form (see wellweb_seo_normalize_redirect_from()) and drop the
 * slash-only duplicates people added to work around exact matching. Saving the
 * option is enough: wellweb_seo_validate_redirects() does the work.
 */
add_action( 'admin_init', 'wellweb_seo_migrate_redirect_sources' );
function wellweb_seo_migrate_redirect_sources() {
  if ( get_option( 'wellweb_seo_redirects_normalized' ) ) {
    return;
  }
  update_option( 'wellweb_seo_redirects_normalized', 1, false );

  $redirects = get_option( 'wellweb-seo-redirects', array() );
  if ( is_array( $redirects ) && $redirects ) {
    update_option( 'wellweb-seo-redirects', $redirects );
  }
}
