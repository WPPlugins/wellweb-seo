<?php
/**
 * Title formula expander.
 *
 * Tokens are written as {variable_name}. Unknown tokens are removed and any
 * resulting double-space / trailing separators are tidied up.
 *
 * Supported tokens:
 *   {title}            — post/page title
 *   {site_name}        — get_bloginfo('name')
 *   {brand}            — alias of {site_name} (matches Shopify app)
 *   {tagline}          — get_bloginfo('description')
 *   {post_type}        — singular post type label
 *   {author}           — display name
 *   {category}         — first category name (posts) or first taxonomy term
 *   {primary_category} — Yoast/Rank Math primary category if set, else {category}
 *   {tags}             — comma-joined tag list
 *   {date}             — 4-digit publish year
 *   {price}            — WooCommerce product price
 *   {vendor}           — WooCommerce product type
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function wellweb_seo_expand_title_formula( $formula, $post = null ) {
  $formula = (string) $formula;
  if ( $formula === '' ) {
    return '';
  }

  if ( !$post && function_exists( 'wellweb_seoheader_get_post' ) ) {
    $post = wellweb_seoheader_get_post();
  }
  if ( is_numeric( $post ) ) {
    $post = get_post( $post );
  }

  $context = wellweb_seo_build_formula_context( $post );

  return wellweb_seo_apply_formula_tokens( $formula, $context );
}

function wellweb_seo_apply_formula_tokens( $formula, array $context ) {
  $output = preg_replace_callback( '/\{([a-z0-9_]+)\}/i', function( $m ) use ( $context ) {
    $key = strtolower( $m[1] );
    return isset( $context[ $key ] ) ? $context[ $key ] : '';
  }, $formula );

  // Tidy: collapse double spaces, trim leading/trailing separators
  $output = preg_replace( '/\s+/u', ' ', $output );
  $output = trim( $output, " \t\n\r\0\x0B|-–—·•" );
  return trim( $output );
}

function wellweb_seo_build_formula_context( $post ) {
  $context = array(
    'site_name' => get_bloginfo( 'name' ),
    'brand'     => get_bloginfo( 'name' ),
    'tagline'   => get_bloginfo( 'description' ),
    'date'      => wp_date( 'Y' ),
  );

  if ( !$post ) {
    return $context;
  }

  if ( $post instanceof WP_Term ) {
    $context['title']    = $post->name;
    $context['category'] = $post->name;
    $context['primary_category'] = $post->name;
    return $context;
  }

  if ( !( $post instanceof WP_Post ) ) {
    return $context;
  }

  $context['title']     = get_the_title( $post );
  $context['post_type'] = wellweb_seo_get_post_type_label( $post );

  // Attachments: add filename + parent context so alt-text formulas can reference them
  if ( $post->post_type === 'attachment' ) {
    $file = get_attached_file( $post->ID );
    if ( $file ) {
      $context['filename'] = pathinfo( $file, PATHINFO_FILENAME );
    }
    if ( $post->post_parent ) {
      $parent = get_post( $post->post_parent );
      if ( $parent ) {
        $context['parent_title']     = $parent->post_title;
        $context['parent_post_type'] = wellweb_seo_get_post_type_label( $parent );
      }
    }
    $context['caption']     = $post->post_excerpt;
    $context['description'] = $post->post_content;
  }

  $author = $post->post_author ? get_userdata( $post->post_author ) : null;
  if ( $author ) {
    $context['author'] = $author->display_name;
  }

  if ( $post->post_date ) {
    $context['date'] = mysql2date( 'Y', $post->post_date );
  }

  // Categories / tags
  $categories = get_the_terms( $post, 'category' );
  if ( $categories && !is_wp_error( $categories ) ) {
    $first = reset( $categories );
    $context['category'] = $first ? $first->name : '';
  }

  $primary = wellweb_seo_get_primary_category_name( $post );
  $context['primary_category'] = $primary ? $primary : ( !empty( $context['category'] ) ? $context['category'] : '' );

  $tags = get_the_terms( $post, 'post_tag' );
  if ( $tags && !is_wp_error( $tags ) ) {
    $context['tags'] = implode( ', ', wp_list_pluck( $tags, 'name' ) );
  }

  // WooCommerce product fields
  if ( $post->post_type === 'product' && function_exists( 'wc_get_product' ) ) {
    $product = wc_get_product( $post );
    if ( $product ) {
      $price = $product->get_price();
      if ( $price !== '' ) {
        $context['price'] = function_exists( 'wc_price' )
          ? wp_strip_all_tags( wc_price( $price ) )
          : (string) $price;
      }
      $type_terms = get_the_terms( $post, 'product_type' );
      if ( $type_terms && !is_wp_error( $type_terms ) ) {
        $context['vendor'] = reset( $type_terms )->name;
      }
    }
  }

  return $context;
}

function wellweb_seo_get_post_type_label( $post ) {
  $type = get_post_type_object( $post->post_type );
  if ( !$type ) {
    return '';
  }
  return !empty( $type->labels->singular_name ) ? $type->labels->singular_name : $type->label;
}

/**
 * Read the primary category if Yoast or Rank Math has set one.
 */
function wellweb_seo_get_primary_category_name( $post ) {
  // Yoast SEO
  $yoast = get_post_meta( $post->ID, '_yoast_wpseo_primary_category', true );
  if ( $yoast ) {
    $term = get_term( (int) $yoast, 'category' );
    if ( $term && !is_wp_error( $term ) ) {
      return $term->name;
    }
  }
  // Rank Math
  $rank = get_post_meta( $post->ID, 'rank_math_primary_category', true );
  if ( $rank ) {
    $term = get_term( (int) $rank, 'category' );
    if ( $term && !is_wp_error( $term ) ) {
      return $term->name;
    }
  }
  return '';
}
