<?php
/**
 * Custom Sitemaps — serve XML sitemaps from status code URLs
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Intercept requests to /wellweb-sitemap-{slug}.xml — early, before WP 404 logic
add_action( 'parse_request', 'wellweb_seo_custom_sitemap_serve', 1 );
function wellweb_seo_custom_sitemap_serve( $wp ) {
  $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

  // Strip query string for matching
  $path = strtok( $request_uri, '?' );

  // Match /wellweb-sitemap-{slug}.xml
  if ( ! preg_match( '#/wellweb-sitemap-([a-z0-9-]+)\.xml$#', $path, $matches ) ) {
    return;
  }

  $slug = $matches[1];
  $sitemaps = (array) get_option( 'wellweb-seo-custom-sitemaps', array() );

  // Find the sitemap by slug
  $sitemap = null;
  foreach ( $sitemaps as $s ) {
    if ( isset( $s['slug'] ) && $s['slug'] === $slug ) {
      $sitemap = $s;
      break;
    }
  }

  if ( ! $sitemap ) {
    return; // Let WP handle as 404
  }

  if ( empty( $sitemap['active'] ) ) {
    status_header( 404 );
    header( 'Content-Type: application/xml; charset=UTF-8' );
    nocache_headers();
    echo '<?xml version="1.0" encoding="UTF-8"?>';
    echo '<error>This sitemap is inactive.</error>';
    exit;
  }

  // Get URLs based on source and filter
  $urls = wellweb_seo_custom_sitemap_get_urls( $sitemap );

  // Serve XML with 200 status
  status_header( 200 );
  header( 'Content-Type: application/xml; charset=UTF-8' );
  header( 'X-Robots-Tag: noindex' );
  nocache_headers();

  echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
  echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";

  foreach ( $urls as $url_entry ) {
    echo "  <url>\n";
    echo "    <loc>" . esc_url( $url_entry['loc'] ) . "</loc>\n";
    if ( ! empty( $url_entry['lastmod'] ) ) {
      echo "    <lastmod>" . esc_html( $url_entry['lastmod'] ) . "</lastmod>\n";
    }

    // Multilang: emit <xhtml:link> siblings when the URL resolves to a
    // post that has translations. No-op for status-code URLs that don't
    // map to posts, and when multilang isn't active.
    if ( function_exists( 'wellweb_seo_multilang_hreflang_for_url' ) ) {
      $hreflang_links = wellweb_seo_multilang_hreflang_for_url( $url_entry['loc'] );
      foreach ( $hreflang_links as $lang => $href ) {
        printf(
          "    <xhtml:link rel=\"alternate\" hreflang=\"%s\" href=\"%s\" />\n",
          esc_attr( $lang ),
          esc_url( $href )
        );
      }
    }

    echo "  </url>\n";
  }

  echo '</urlset>' . "\n";
  exit;
}

/**
 * Get URLs for a custom sitemap based on its source/filter
 */
function wellweb_seo_custom_sitemap_get_urls( $sitemap ) {
  $urls = array();

  if ( $sitemap['source'] !== 'status-code' ) {
    return $urls;
  }

  $entries = (array) get_option( 'wellweb-seo-status-codes', array() );
  $filter = isset( $sitemap['filter'] ) ? $sitemap['filter'] : 'all';

  foreach ( $entries as $entry ) {
    if ( empty( $entry['url'] ) || empty( $entry['code'] ) ) {
      continue;
    }

    // Apply filter
    if ( $filter !== 'all' && (string) $entry['code'] !== (string) $filter ) {
      continue;
    }

    $full_url = home_url( $entry['url'] );
    $lastmod = '';
    if ( ! empty( $entry['modified'] ) ) {
      // Convert to W3C date format (YYYY-MM-DD)
      $timestamp = strtotime( $entry['modified'] );
      if ( $timestamp ) {
        $lastmod = gmdate( 'Y-m-d', $timestamp );
      }
    }

    $urls[] = array(
      'loc'     => $full_url,
      'lastmod' => $lastmod,
    );
  }

  return $urls;
}

/**
 * Register custom sitemaps provider with WP's native sitemap system.
 * This makes our custom sitemaps appear in /wp-sitemap.xml.
 * Priority 11 — after WP core sitemaps init (priority 0).
 */
add_action( 'init', 'wellweb_seo_custom_sitemap_register_provider', 11 );
function wellweb_seo_custom_sitemap_register_provider() {
  // Check if any custom sitemaps should appear in the index
  $sitemaps = (array) get_option( 'wellweb-seo-custom-sitemaps', array() );

  foreach ( $sitemaps as $sitemap ) {
    if ( ! empty( $sitemap['active'] ) && ! empty( $sitemap['slug'] ) && ! empty( $sitemap['in_index'] ) ) {
      wp_register_sitemap_provider( 'wellweb-custom', new WellWeb_SEO_Custom_Sitemaps_Provider() );
      return;
    }
  }
}

/**
 * Custom Sitemaps Provider for WP Core Sitemaps
 */
class WellWeb_SEO_Custom_Sitemaps_Provider extends WP_Sitemaps_Provider {

  public function __construct() {
    $this->name        = 'wellweb-custom';
    $this->object_type = 'wellweb-custom';
  }

  /**
   * Return the list of sitemap subtypes (one per custom sitemap that's active + in_index).
   */
  public function get_object_subtypes() {
    $subtypes = array();
    $sitemaps = (array) get_option( 'wellweb-seo-custom-sitemaps', array() );

    foreach ( $sitemaps as $sitemap ) {
      if ( empty( $sitemap['active'] ) || empty( $sitemap['slug'] ) || empty( $sitemap['in_index'] ) ) {
        continue;
      }
      $subtypes[ $sitemap['slug'] ] = (object) array(
        'name'  => $sitemap['slug'],
        'label' => ! empty( $sitemap['name'] ) ? $sitemap['name'] : $sitemap['slug'],
      );
    }

    return $subtypes;
  }

  /**
   * Return URL list for a given subtype/page. WP core calls this to build the
   * individual sitemap pages (wp-sitemap-wellweb-custom-{slug}-1.xml).
   * We return an empty list because our actual sitemaps are served at our own URLs.
   */
  public function get_url_list( $page_num, $object_subtype = '' ) {
    // We serve actual content from our own URLs (/wellweb-sitemap-{slug}.xml)
    // But we still need to return URLs here so WP generates the index entry.
    if ( empty( $object_subtype ) ) {
      return array();
    }

    $sitemaps = (array) get_option( 'wellweb-seo-custom-sitemaps', array() );
    $target = null;

    foreach ( $sitemaps as $s ) {
      if ( isset( $s['slug'] ) && $s['slug'] === $object_subtype ) {
        $target = $s;
        break;
      }
    }

    if ( ! $target || empty( $target['active'] ) ) {
      return array();
    }

    return wellweb_seo_custom_sitemap_get_urls( $target );
  }

  /**
   * Max number of pages per sitemap subtype.
   */
  public function get_max_num_pages( $object_subtype = '' ) {
    $urls = $this->get_url_list( 1, $object_subtype );
    return empty( $urls ) ? 0 : 1;
  }
}

/**
 * Override the WP-generated sitemap URL so the index points to our custom URL
 * instead of wp-sitemap-wellweb-custom-{slug}-1.xml
 */
add_filter( 'wp_sitemaps_index_entry', 'wellweb_seo_custom_sitemap_rewrite_index_entry', 10, 4 );
function wellweb_seo_custom_sitemap_rewrite_index_entry( $entry, $sitemap_type, $sitemap_subtype, $page_num ) {
  if ( $sitemap_type !== 'wellweb-custom' ) {
    return $entry;
  }

  // Point to our custom URL instead of the WP-generated one
  $entry['loc'] = home_url( '/wellweb-sitemap-' . $sitemap_subtype . '.xml' );

  // Add lastmod from sitemap config
  $sitemaps = (array) get_option( 'wellweb-seo-custom-sitemaps', array() );
  foreach ( $sitemaps as $sitemap ) {
    if ( isset( $sitemap['slug'] ) && $sitemap['slug'] === $sitemap_subtype && ! empty( $sitemap['modified'] ) ) {
      $timestamp = strtotime( $sitemap['modified'] );
      if ( $timestamp ) {
        $entry['lastmod'] = wp_date( 'Y-m-d\TH:i:s+00:00', $timestamp );
      }
      break;
    }
  }

  return $entry;
}
