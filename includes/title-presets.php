<?php
/**
 * Title formula presets + active-formula resolver.
 *
 * The active formula for a post type is read from option `wellweb-seo-title-formulas`
 * (an associative array keyed by post type, with `_default` as the fallback).
 *
 * Resolution order at render time:
 *   1. Per-post manual override field (post meta wellweb-seo-fields[title])
 *   2. Per-post-type formula
 *   3. _default formula
 *   4. (caller falls back to WordPress' own title)
 *
 * Migration: the legacy single option `wellweb-seo-title-formula-default` is
 * lazily migrated into `_default` the first time the new resolver runs.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const WELLWEB_SEO_TITLE_FORMULAS_OPTION = 'wellweb-seo-title-formulas';
const WELLWEB_SEO_TITLE_FORMULAS_LEGACY = 'wellweb-seo-title-formula-default';

/**
 * Hard-coded preset library, keyed by post-type group.
 * Returns presets relevant to the requested post type, plus a generic set.
 */
function wellweb_seo_get_title_presets( $post_type = '' ) {
  $generic = array(
    '{title} | {brand}',
    '{title} — {tagline}',
    '{title} | {brand} — {tagline}',
  );

  $by_type = array(
    'post' => array(
      '{title} | {brand}',
      '{title} by {author} | {brand}',
      '{title} — {date} | {brand}',
    ),
    'page' => array(
      '{title} | {brand}',
      '{title} — {tagline}',
      '{title} | {brand} — {tagline}',
    ),
    'product' => array(
      '{title} | {brand}',
      'Buy {title} — {price} | {brand}',
      '{title} {vendor} | {brand}',
    ),
    'category' => array(
      '{title} | {brand}',
      '{title} archive | {brand}',
      '{title} — {post_type} | {brand}',
    ),
    'post_tag' => array(
      '{title} | {brand}',
      '{title} archive | {brand}',
      '{title} — {post_type} | {brand}',
    ),
  );

  $set = isset( $by_type[ $post_type ] ) ? $by_type[ $post_type ] : $generic;
  return array_values( array_unique( array_merge( $set, $generic ) ) );
}

/**
 * Read the saved per-post-type formula map, applying the legacy migration.
 *
 * @return array<string,string>
 */
function wellweb_seo_get_title_formulas() {
  $formulas = get_option( WELLWEB_SEO_TITLE_FORMULAS_OPTION, array() );
  if ( ! is_array( $formulas ) ) {
    $formulas = array();
  }

  // Lazy migration: copy legacy default into _default once
  if ( ! array_key_exists( '_default', $formulas ) ) {
    $legacy = (string) get_option( WELLWEB_SEO_TITLE_FORMULAS_LEGACY, '' );
    if ( $legacy !== '' ) {
      $formulas['_default'] = $legacy;
      update_option( WELLWEB_SEO_TITLE_FORMULAS_OPTION, $formulas );
    }
  }

  return $formulas;
}

/**
 * Pick the active formula for the given post type, with fallback to _default.
 */
function wellweb_seo_get_active_formula( $post_type = '' ) {
  $formulas = wellweb_seo_get_title_formulas();

  if ( $post_type !== '' && ! empty( $formulas[ $post_type ] ) ) {
    return (string) $formulas[ $post_type ];
  }

  if ( ! empty( $formulas['_default'] ) ) {
    return (string) $formulas['_default'];
  }

  return '';
}

/**
 * Resolve the SEO title for an object (WP_Post / WP_Term) using the formula chain.
 * Returns empty string when no formula is set and there's no manual override.
 */
function wellweb_seo_resolve_title( $object ) {
  if ( ! $object ) {
    return '';
  }

  $post_type = '';
  if ( $object instanceof WP_Post ) {
    $post_type = $object->post_type;
  } elseif ( $object instanceof WP_Term ) {
    $post_type = $object->taxonomy;
  }

  $formula = wellweb_seo_get_active_formula( $post_type );
  if ( $formula === '' ) {
    return '';
  }

  return wellweb_seo_expand_title_formula( $formula, $object );
}

/**
 * List the post types and taxonomies that the SEO Templates page should expose.
 * We use the same selection the user has activated via wellweb-seo-post-types/terms.
 */
function wellweb_seo_get_template_targets() {
  $targets = array( '_default' => __( 'Default (fallback)', 'wellweb-seo' ) );

  $post_types = wellweb_seo_enabled_slugs( 'wellweb-seo-post-types' );
  foreach ( $post_types as $slug ) {
    $obj = get_post_type_object( $slug );
    if ( $obj ) {
      $targets[ $slug ] = $obj->labels->name;
    }
  }

  $terms = wellweb_seo_enabled_slugs( 'wellweb-seo-terms' );
  foreach ( $terms as $slug ) {
    $obj = get_taxonomy( $slug );
    if ( $obj ) {
      $targets[ $slug ] = $obj->labels->name;
    }
  }

  // Ensure common defaults exist even if user hasn't toggled them
  foreach ( array( 'post' => 'Posts', 'page' => 'Pages' ) as $slug => $label ) {
    if ( ! isset( $targets[ $slug ] ) ) {
      $obj = get_post_type_object( $slug );
      if ( $obj ) $targets[ $slug ] = $obj->labels->name;
    }
  }

  return $targets;
}
