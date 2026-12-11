<?php
/**
 * wellweb-multilang integration.
 *
 * When wellweb-multilang (>= 1.7.0) is active, wellweb-seo takes ownership
 * of hreflang output, makes canonical URLs language-aware, and pulls
 * translated post fields into JSON-LD.
 *
 * Contract:
 *   wellweb-multilang, docs/seo-integration.md
 *
 * All public helpers in this file are no-ops when multilang isn't loaded —
 * callers elsewhere in the plugin can rely on them without guarding.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Is wellweb-multilang loaded with the public integration surface?
 * The surface is contractually stable from 1.7.0 onwards.
 */
function wellweb_seo_multilang_active() {
  if ( ! defined( 'WELLWEB_MULTILANG_VERSION' ) ) {
    return false;
  }
  return version_compare( WELLWEB_MULTILANG_VERSION, '1.7.0', '>=' )
    && class_exists( 'WellWeb_Lang' );
}

/**
 * Take ownership of hreflang on init. Multilang will skip its own emitter
 * when this filter returns false.
 */
add_action( 'init', 'wellweb_seo_multilang_register', 1 );
function wellweb_seo_multilang_register() {
  if ( ! wellweb_seo_multilang_active() ) {
    return;
  }

  add_filter( 'wellweb_multilang_emit_hreflang', '__return_false' );
}

/**
 * Emit <link rel="alternate" hreflang="..."> tags on front-end requests.
 * Priority 1 so we land near the top of <head>, like multilang did.
 */
add_action( 'wp_head', 'wellweb_seo_multilang_print_hreflang', 1 );
function wellweb_seo_multilang_print_hreflang() {
  if ( ! wellweb_seo_multilang_active() ) {
    return;
  }
  if ( is_admin() || is_feed() || is_robots() || is_preview() || is_404() ) {
    return;
  }

  $links = WellWeb_Lang::translation_urls();
  if ( ! is_array( $links ) || empty( $links ) ) {
    return;
  }

  foreach ( $links as $lang => $url ) {
    if ( empty( $lang ) || empty( $url ) ) {
      continue;
    }
    printf(
      '<link rel="alternate" hreflang="%s" href="%s" />' . "\n",
      esc_attr( $lang ),
      esc_url( $url )
    );
  }
}

/**
 * Return a WP_Post whose post_title / post_content / post_excerpt / post_name
 * reflect the current language. In `meta` translation mode this overlays the
 * source post; in `separate` mode the queried post already IS the
 * language-specific post, so this returns it unchanged.
 *
 * When multilang isn't active or the post isn't translatable, returns the
 * original $post unchanged. ID is preserved so meta lookups keep working.
 */
function wellweb_seo_multilang_overlay_post( $post ) {
  if ( ! ( $post instanceof WP_Post ) ) {
    return $post;
  }
  if ( ! wellweb_seo_multilang_active() ) {
    return $post;
  }

  $mode = WellWeb_Lang::translation_mode_for( $post->ID );
  if ( 'meta' !== $mode ) {
    return $post;
  }

  $lang = WellWeb_Lang::current_language();
  if ( empty( $lang ) ) {
    return $post;
  }

  $translated = WellWeb_Lang::translated_post( $post->ID, $lang );
  if ( $translated instanceof WP_Post ) {
    return $translated;
  }

  return $post;
}

/**
 * Locale string ("de_DE") for the current request language, or null when
 * multilang isn't active.
 */
function wellweb_seo_multilang_current_locale() {
  if ( ! wellweb_seo_multilang_active() ) {
    return null;
  }
  $lang = WellWeb_Lang::current_language();
  if ( empty( $lang ) ) {
    return null;
  }
  return WellWeb_Lang::locale_for_lang( $lang );
}

/**
 * The language a post is written in, as a BCP 47 tag ("de-DE"): its multilang
 * language when that plugin is active, else the site's locale. The editor
 * used the admin screen's <html lang> instead, so a German translation was
 * generated with "inLanguage": "en".
 */
function wellweb_seo_post_language_tag( $post_id ) {
  $locale = '';
  if ( wellweb_seo_multilang_active() && $post_id && method_exists( 'WellWeb_Lang', 'get_post_lang' ) ) {
    $lang = WellWeb_Lang::get_post_lang( (int) $post_id );
    if ( $lang ) {
      $locale = (string) WellWeb_Lang::locale_for_lang( $lang );
    }
  }
  if ( $locale === '' ) {
    $locale = (string) get_locale();
  }
  return str_replace( '_', '-', $locale );
}

/**
 * Canonical URL for a meta-mode translated post in the current language,
 * or null when multilang isn't active / the post isn't meta-mode / no
 * translation URL is available. `separate`-mode posts already have a
 * language-specific permalink, so this returns null for them.
 */
function wellweb_seo_multilang_canonical_for( $post_id ) {
  if ( ! wellweb_seo_multilang_active() ) {
    return null;
  }
  $post_id = (int) $post_id;
  if ( $post_id <= 0 ) {
    return null;
  }

  $mode = WellWeb_Lang::translation_mode_for( $post_id );
  if ( 'meta' !== $mode ) {
    return null;
  }

  $lang  = WellWeb_Lang::current_language();
  $links = WellWeb_Lang::translation_urls( $post_id );
  if ( ! is_array( $links ) || empty( $lang ) || empty( $links[ $lang ] ) ) {
    return null;
  }

  return $links[ $lang ];
}

/**
 * Return the hreflang link set for a public URL (e.g. a sitemap entry's
 * <loc>). Returns an empty array when multilang isn't active or the URL
 * doesn't resolve to a known post. `x-default` is stripped — sitemap
 * consumers (Google) don't expect it inside xhtml:link siblings.
 */
function wellweb_seo_multilang_hreflang_for_url( $url ) {
  if ( ! wellweb_seo_multilang_active() ) {
    return array();
  }
  if ( empty( $url ) ) {
    return array();
  }

  $post_id = (int) url_to_postid( $url );
  if ( $post_id <= 0 ) {
    return array();
  }

  $links = WellWeb_Lang::translation_urls( $post_id );
  if ( ! is_array( $links ) ) {
    return array();
  }
  unset( $links['x-default'] );

  return $links;
}
