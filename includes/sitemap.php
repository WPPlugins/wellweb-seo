<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function wellweb_seoheaders_sitemap_disabled(){

  $sitemap = get_option('wellweb-seo-sitemap', wellweb_seo_settings_sitemap_default() );
  $is_active = isset( $sitemap['state'] ) ? (bool) $sitemap['state'] : true;

  return $is_active;

} // wellweb_seoheaders_sitemap_disabled


function wellweb_seoheaders_sitemap_exclude_providers( $provider, $name ){
  if( is_admin() ) {
    return $provider;
  }

  // Always allow our self-served sitemap providers. Both register under fixed
  // names and manage their own index entries (rewritten to a self-served URL);
  // they are not part of the user-configurable provider allowlist below, so
  // without this bypass they get filtered out of /wp-sitemap.xml.
  if ( $name === 'wellweb-custom' || $name === 'wellweb-commerce7' ) {
    return $provider;
  }

  $sitemap = get_option( 'wellweb-seo-sitemap', array() );

  // No saved provider preference → allow every provider. We must NOT derive a
  // default from wp_get_sitemap_providers() here: this filter fires while WP
  // core is still registering its providers, so the registry is empty and the
  // computed default would wrongly exclude posts/taxonomies/users (the empty
  // result cascades — rejected providers never enter the registry). Individual
  // providers are opt-out only after the user saves a selection; the whole
  // sitemap is turned off via the separate 'state' toggle.
  if ( empty( $sitemap['providers'] ) || ! is_array( $sitemap['providers'] ) ) {
    return $provider;
  }

  if( !in_array( $name, $sitemap['providers'], true ) ) {
    return false;
  }

  return $provider;
} // wellweb_seoheaders_sitemap_exclude_providers



function wellweb_seoheaders_sitemap_exclude_taxonomies( $taxonomies ) {

  $defaults = wellweb_seo_settings_sitemap_default();
  $sitemap = get_option('wellweb-seo-sitemap', $defaults );

  // Use defaults if taxonomies not set or empty
  $active = ! empty( $sitemap['taxonomies'] ) ? $sitemap['taxonomies'] : $defaults['taxonomies'];

  foreach( $taxonomies as $name => $tax ) {
    if( !in_array( $name, $active ) ) {
      unset( $taxonomies[ $name ] );
    }
  }

  return $taxonomies;
} // wellweb_seoheaders_sitemap_exclude_taxonomies


function wellweb_seoheaders_sitemap_exclude_post_types( $post_types ) {

  $defaults = wellweb_seo_settings_sitemap_default();
  $sitemap = get_option('wellweb-seo-sitemap', $defaults );

  // Use defaults if post-types not set or empty
  $active = ! empty( $sitemap['post-types'] ) ? $sitemap['post-types'] : $defaults['post-types'];

  foreach( $post_types as $name => $pt ) {
    if( !in_array( $name, $active ) ) {
      unset( $post_types[ $name ] );
    }
  }

  return $post_types;
} // wellweb_seoheaders_sitemap_exclude_post_types


// Excluding noindex content from the sitemap means filtering on post meta —
// there is no other way to ask "which posts are marked noindex". Doing it in
// PHP after the query instead would break core's sitemap pagination, which
// counts rows before this filter could run.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a meta filter is the only way to exclude noindex posts; post-filtering would break core's pagination.
function wellweb_seoheaders_sitemap_exclude_noindex( $args, $post_type ){
  if( !isset( $args['meta_query'] ) ) {
    $args['meta_query'] = array();
  }

  if( isset( $args['meta_query']['relation'] ) && $args['meta_query']['relation'] != 'AND' ) {
    $args['meta_query'] = array(
      'relation' => 'AND',
      array(
        $args['meta_query']
      )
    );
  }

  $args['meta_query'][] = array(
    'relation' => 'OR',
    array(
      'key'     => 'wellweb-seo-fields',
      'value'   => 's:6:"robots";s:[[:digit:]]+:"[^"]*noindex[^"]*"',
      'compare' => 'NOT REGEXP'
    ),
    array(
      'key'     => 'wellweb-seo-fields',
      'compare' => 'NOT EXISTS'
    )
  );

  return $args;
} // wellweb_seoheaders_sitemap_exclude_noindex
// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query


/**
 * Keep the shop's cart, checkout and account pages out of the page sitemap.
 *
 * WooCommerce marks them noindex itself, through wp_robots — which the filter
 * above cannot see, because it reads this plugin's own setting. A sitemap that
 * lists a page while the page says "do not index me" sends Google two answers.
 *
 * @param array  $args
 * @param string $post_type
 * @return array
 */
function wellweb_seoheaders_sitemap_exclude_shop_pages( $args, $post_type ){
  if( $post_type !== 'page' || ! function_exists( 'wc_get_page_id' ) ) {
    return $args;
  }

  $ids = array();
  foreach( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
    $id = (int) wc_get_page_id( $page );
    if( $id > 0 ) {
      $ids[] = $id;
    }
  }

  /**
   * Filter the page IDs left out of the sitemap because the shop marks them noindex.
   *
   * @param int[] $ids
   */
  $ids = array_filter( array_map( 'intval', (array) apply_filters( 'wellweb_seo_sitemap_excluded_shop_pages', $ids ) ) );

  if( $ids ) {
    $existing             = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
    // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- three known page IDs at most, on the sitemap query only; there is no inclusive way to say "every page but these".
    $args['post__not_in'] = array_values( array_unique( array_merge( $existing, $ids ) ) );
  }

  return $args;
} // wellweb_seoheaders_sitemap_exclude_shop_pages


function wellweb_seoheaders_sitemap_add_lastmod( $entry, $post ){

  $entry['lastmod'] = gmdate( DATE_W3C, strtotime( $post->post_modified_gmt ) );

  return $entry;
}




add_filter( 'wp_sitemaps_add_provider',     'wellweb_seoheaders_sitemap_exclude_providers',   10, 2 );
add_filter( 'wp_sitemaps_taxonomies',       'wellweb_seoheaders_sitemap_exclude_taxonomies',  10, 1 );
add_filter( 'wp_sitemaps_post_types',       'wellweb_seoheaders_sitemap_exclude_post_types',  10, 1 );
add_filter( 'wp_sitemaps_posts_query_args', 'wellweb_seoheaders_sitemap_exclude_noindex',     10, 2 );
add_filter( 'wp_sitemaps_posts_query_args', 'wellweb_seoheaders_sitemap_exclude_shop_pages',  10, 2 );
add_filter( 'wp_sitemaps_posts_entry',      'wellweb_seoheaders_sitemap_add_lastmod',         10, 2 );

add_filter( 'wp_sitemaps_enabled', 'wellweb_seoheaders_sitemap_disabled' );