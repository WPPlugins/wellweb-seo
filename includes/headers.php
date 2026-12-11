<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
/*
 * Add seo headers to the page
 */

add_action( 'init', 'wellweb_seoheaders_init' );
function wellweb_seoheaders_init(){
  $isOn = (bool) get_option( 'wellweb-seo-toggle', true );

  if( !$isOn ) return;

  if( !empty($_SERVER['HTTP_X_DISABLE_WELLWEB_SEO']) ) {
    return;
  }

  add_action( 'wp_head', 'wellweb_seoheaders_print', 10, 2 );
  add_action( 'wp_head', 'wellweb_seoheaders_print_term_canonical', 10 );

  add_filter( 'wp_title', 'wellweb_seoheaders_title', 10, 1 );

  add_filter( 'pre_get_document_title', 'wellweb_seoheaders_title', 10, 1 );

  add_filter( 'language_attributes', 'wellweb_seoheaders_add_namespace', 10, 2 );
}

/**
 * Get first image from post content as fallback for OG image
 * Checks: WooCommerce product gallery, post content images
 *
 * @param WP_Post $post
 * @return array|null Array with url, width, height, alt or null if not found
 */
function wellweb_get_first_content_image( $post ) {
  if ( ! $post instanceof WP_Post ) {
    return null;
  }

  $image_id = null;
  $image_url = null;

  // Check WooCommerce product gallery first
  if ( $post->post_type === 'product' && function_exists( 'wc_get_product' ) ) {
    $product = wc_get_product( $post->ID );
    if ( $product ) {
      // Try main product image
      $image_id = $product->get_image_id();
      if ( ! $image_id ) {
        // Try gallery images
        $gallery_ids = $product->get_gallery_image_ids();
        if ( ! empty( $gallery_ids ) ) {
          $image_id = $gallery_ids[0];
        }
      }
    }
  }

  // If no WooCommerce image, try to find image in post content
  if ( ! $image_id ) {
    $content = $post->post_content;

    // Try to find wp-image-{id} class (WordPress media library images)
    if ( preg_match( '/wp-image-(\d+)/', $content, $matches ) ) {
      $image_id = intval( $matches[1] );
    }
    // Try to find data-id attribute (Gutenberg)
    elseif ( preg_match( '/data-id=["\'](\d+)["\']/', $content, $matches ) ) {
      $image_id = intval( $matches[1] );
    }
    // Try to extract first img src
    elseif ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/', $content, $matches ) ) {
      $image_url = $matches[1];
      // Try to get attachment ID from URL
      $image_id = attachment_url_to_postid( $image_url );
    }
  }

  // If we have an attachment ID, get full details
  if ( $image_id ) {
    $image_url = wp_get_attachment_image_url( $image_id, 'large' );
    if ( ! $image_url ) {
      return null;
    }

    $image_meta = wp_get_attachment_metadata( $image_id );
    $width = '';
    $height = '';

    if ( $image_meta && isset( $image_meta['sizes']['large'] ) ) {
      $width = $image_meta['sizes']['large']['width'];
      $height = $image_meta['sizes']['large']['height'];
    } elseif ( $image_meta && isset( $image_meta['width'], $image_meta['height'] ) ) {
      $width = $image_meta['width'];
      $height = $image_meta['height'];
    }

    $alt = get_post_meta( $image_id, '_wp_attachment_image_alt', true );

    return array(
      'url'    => $image_url,
      'width'  => $width,
      'height' => $height,
      'alt'    => $alt,
      'source' => 'content'
    );
  }

  // If we only have a URL (external image), return with limited info
  if ( $image_url ) {
    return array(
      'url'    => $image_url,
      'width'  => '',
      'height' => '',
      'alt'    => '',
      'source' => 'external'
    );
  }

  return null;
}

/**
 * Site-wide social-image fallback, used when a page (and its featured/content
 * images) yield no og:image. Prefers an explicit "default social share image"
 * (ideally 1200×630) and falls back to the brand logo as a last resort so a
 * page never shares with a blank preview. Dimensions/alt are resolved from the
 * media library when the URL maps to an attachment.
 *
 * @return array{url:string,width:(int|string),height:(int|string),alt:string,source:string}|null
 */
function wellweb_seo_default_social_image() {
  $candidates = array();

  $default = trim( (string) get_option( 'wellweb-seo-social-image', '' ) );
  if ( $default !== '' ) {
    $candidates[] = array( 'url' => $default, 'source' => 'default' );
  }

  // Logo as last resort (often square/transparent — not ideal, but better than
  // nothing). Person vs Organization stores it in different options.
  if ( get_option( 'wellweb-seo-schema-is-person', false ) ) {
    $person = (array) get_option( 'wellweb-seo-person', array() );
    if ( ! empty( $person['image_url'] ) ) {
      $candidates[] = array( 'url' => $person['image_url'], 'source' => 'logo' );
    }
  } else {
    $company = (array) get_option( 'wellweb-seo-company', array() );
    if ( ! empty( $company['logo'] ) ) {
      $candidates[] = array( 'url' => $company['logo'], 'source' => 'logo' );
    }
  }

  foreach ( $candidates as $c ) {
    $width = $height = '';
    $alt   = '';
    $att_id = attachment_url_to_postid( $c['url'] );
    if ( $att_id ) {
      $im = wp_get_attachment_metadata( $att_id );
      if ( $im && isset( $im['width'], $im['height'] ) ) {
        $width  = $im['width'];
        $height = $im['height'];
      }
      $alt = (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true );
    }
    return array(
      'url'    => $c['url'],
      'width'  => $width,
      'height' => $height,
      'alt'    => $alt,
      'source' => $c['source'],
    );
  }

  return null;
}

/**
 * Single source of truth for "which image represents this post". Used by the
 * og:image cascade below and by the bulk schema generator, so a page can never
 * end up sharing one image socially while claiming another in its JSON-LD.
 *
 * Resolution order — first hit wins:
 *   1. featured image        (source: 'featured')
 *   2. first in-content image / Woo gallery (source: 'content')
 *   3. site-wide default social image, then brand logo (source: 'default'|'logo')
 *
 * A `null` $post skips straight to step 3, which is what non-singular requests
 * (terms, archives) want.
 *
 * @param WP_Post|null $post
 * @return array{url:string,width:(int|string),height:(int|string),alt:string,source:string}|null
 */
function wellweb_seo_resolve_schema_image( $post = null ) {
  if ( $post instanceof WP_Post ) {
    if ( has_post_thumbnail( $post->ID ) ) {
      $thumbnail_id = get_post_thumbnail_id( $post->ID );
      $url          = wp_get_attachment_image_url( $thumbnail_id, 'large' );

      // A featured-image ID pointing at a deleted attachment yields no URL —
      // fall through to the content image rather than returning a blank hit.
      if ( $url ) {
        $width = $height = '';
        $image_meta = wp_get_attachment_metadata( $thumbnail_id );
        if( $image_meta && isset($image_meta['sizes']['large']) ) {
          $width  = $image_meta['sizes']['large']['width'];
          $height = $image_meta['sizes']['large']['height'];
        } elseif( $image_meta && isset($image_meta['width'], $image_meta['height']) ) {
          $width  = $image_meta['width'];
          $height = $image_meta['height'];
        }

        return array(
          'url'    => $url,
          'width'  => $width,
          'height' => $height,
          'alt'    => (string) get_post_meta( $thumbnail_id, '_wp_attachment_image_alt', true ),
          'source' => 'featured',
        );
      }
    }

    $content_image = wellweb_get_first_content_image( $post );
    if ( $content_image ) {
      return array(
        'url'    => $content_image['url'],
        'width'  => $content_image['width'],
        'height' => $content_image['height'],
        'alt'    => (string) $content_image['alt'],
        'source' => 'content',
      );
    }
  }

  return wellweb_seo_default_social_image();
}

function wellweb_seoheaders_add_namespace( $input, $doctype ){

  $output = $input;

  preg_match( '/prefix=[\"\']([^\"\']+)[\"\']/', $output, $hasPrefix );

  $prefixes = [];
  if( !empty( $hasPrefix ) ) {
    preg_match_all( '/(\w+?)\:\s*([^\s]+)/', $hasPrefix, $matched, PREG_SET_ORDER );
    
    foreach( $matched as $foundNS ) {

      $prefixes[ $foundNS[1] ] = $foundNS[2];

    }

  }

  $namespaces = wellweb_seoheaders_namespaces();

  $xPost = wellweb_seoheader_get_post();

  $meta = (array) ( $xPost ? wellweb_seoheader_get_meta( $xPost, 'wellweb-seo-fields', true ) : array() );

  $list = array();
  foreach( $meta as $key => $values ) {
    if( preg_match( '/^(\w+):/', $key, $matched ) ) {
      $ns = $matched[1];
      if( !in_array( $ns, $list ) ) {
        $list[] = $ns;

        if( isset($namespaces[ $ns ]) && !isset($prefixes[ $ns ]) ) {
          $prefixes[ $ns ] = $namespaces[ $ns ];
        }
      }
    }
  }

  if( !isset($prefixes['og']) ) {
    $prefixes['og'] = $namespaces[ 'og' ];
  }

  if( is_single() && !is_attachment() ) {
    if( !in_array( 'article', $list ) && isset($namespaces[ 'article' ]) ) {
      $prefixes[ 'article' ] = $namespaces[ 'article' ]; 
    }
  }

  if( is_author() ) {
    if( !in_array( 'profile', $list ) && isset($namespaces[ 'profile' ]) ) {
      $prefixes[ 'profile' ] = $namespaces[ 'profile' ]; 
    }
  }


  if( !empty($prefixes) ) {
    $prefix_strings  = [];
    foreach( $prefixes as $p => $u ){
      $prefix_strings[] = "{$p}: $u";
    }
    
    $prefix = 'prefix="' . implode( ' ', $prefix_strings ) . '"';
    
    if( !empty( $hasPrefix ) ) {
      $output = str_replace( $hasPrefix[0], $prefix, $output );
    }
    else {
      $output .= ' ' . $prefix;
    }
  }

  return $output;
}

function wellweb_seoheaders_namespaces(){
  return array(
    'og'      => 'http://ogp.me/ns#',
    'music'   => 'http://ogp.me/ns/music#',
    'video'   => 'http://ogp.me/ns/video#',
    'article' => 'http://ogp.me/ns/article#',
    'book'    => 'http://ogp.me/ns/book#',
    'profile' => 'http://ogp.me/ns/profile#',
    'website' => 'http://ogp.me/ns/website#',
  );
}

function wellweb_seoheader_get_post(){
  // A page an add-on serves without a WP_Post (one catch-all page answering
  // for many URLs) can stand in a synthetic object carrying its SEO in ->seo,
  // so the head/schema pipeline keys off that instead of the generic page.
  /** This filter is documented in includes/hooks.php */
  $virtual = apply_filters( 'wellweb_seo_virtual_object', null );
  if( wellweb_seo_is_virtual_object( $virtual ) ) {
    return $virtual;
  }

  $xPost = null;

  if( is_home() ) {
    $id = get_option('page_for_posts');
    $xPost = get_post( $id );
  }
  else if ( is_front_page() ) {
    $id = get_option('page_on_front');
    $xPost = get_post( $id );
  }
  else if( is_singular() ) {
    global $post;
    $xPost = $post;
  }
  else if( function_exists( 'is_shop' ) && is_shop() && function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) > 0 ) {
    // WooCommerce's shop is an archive drawn over a page. That page is where
    // its SEO title and description are written, so it speaks for the archive.
    $xPost = get_post( wc_get_page_id( 'shop' ) );
  }
  else if( is_category() || is_tag() || is_tax() ) {
    // Any term archive: blog categories and tags, and custom taxonomies such
    // as WooCommerce's product categories, tags and attributes.
    $term = get_queried_object();
    $xPost = $term instanceof WP_Term ? $term : null;
  }
  
  return $xPost;
} // wellweb_seoheader_get_post

/**
 * Is this a synthetic page object from `wellweb_seo_virtual_object` — not a
 * post or term, with its SEO in an `->seo` array?
 *
 * @param mixed $object
 * @return bool
 */
function wellweb_seo_is_virtual_object( $object ){
  return is_object( $object )
    && ! ( $object instanceof WP_Post )
    && ! ( $object instanceof WP_Term )
    && isset( $object->seo ) && is_array( $object->seo );
}

function wellweb_seoheader_get_meta( $object, $key, $single = false ){

  // Virtual objects carry no WP meta; their SEO lives in ->seo.
  if( wellweb_seo_is_virtual_object( $object ) ) {
    return $single ? '' : array();
  }

  if( $object instanceof WP_Post ) {
    return get_post_meta( $object->ID, $key, $single );
  }
  else if( $object instanceof WP_Term ) {
    return get_term_meta( $object->term_id, $key, $single );
  }

  return;
}

function wellweb_seoheader_get_object_title( $object ){
  if( $object instanceof WP_Post ) {
    return get_the_title( $object->ID );
  }
  elseif( $object instanceof WP_Term ) {
    switch( $object->taxonomy ) {
      // These three are WordPress core's own filters, the ones core runs in
      // single_term_title(). Applying them here is the point: a theme or plugin
      // that already rewrites a term title should see that rewrite reflected in
      // the SEO title too, rather than the two disagreeing. They are not hooks
      // this plugin invents, so the prefix rule does not apply.
      // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, applied deliberately.
      case "category": return apply_filters( 'single_cat_title', $object->name );
      // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, applied deliberately.
      case "tag": return apply_filters( 'single_tag_title', $object->name );
      // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter, applied deliberately.
      case "term": return apply_filters( 'single_term_title', $object->name );
    }
  }  

  return;
}


function wellweb_seoheaders_title( $title ){

  $xPost = wellweb_seoheader_get_post();

  if( !$xPost ) return $title;

  // Virtual page — use its own SEO title.
  if( wellweb_seo_is_virtual_object( $xPost ) ) {
    return !empty( $xPost->seo['title'] ) ? $xPost->seo['title'] : $title;
  }

  $meta = (array) wellweb_seoheader_get_meta( $xPost, 'wellweb-seo-fields', true );

  // Manual override always wins
  $manual_title = !empty($meta['title']) ? ( (array) $meta['title'] )[0] : '';
  if( $manual_title !== '' ) {
    return $manual_title;
  }

  // Otherwise resolve from the configured per-post-type formula
  $resolved = function_exists('wellweb_seo_resolve_title') ? wellweb_seo_resolve_title( $xPost ) : '';
  if( $resolved !== '' ) {
    return $resolved;
  }

  return $title;
}



function wellweb_seoheaders_print() {

  $xPost = wellweb_seoheader_get_post();

  $headers = wellweb_seoheaders_build( $xPost );
  
  foreach( $headers as $header ) {
    echo '<meta ' . esc_attr( $header['field'] ) . '="' . esc_attr( $header['value'] ) . '" content="' . esc_attr( $header['content'] ) . '" />', "\r\n";
  }
}

/**
 * The description of a page nobody has written one for.
 *
 * A post has its excerpt. A term archive has the term's own Description field.
 * Anything else — an author or date archive, a search — has none, and gets no
 * description rather than a wrong one: get_the_excerpt( null ) reads the global
 * post, which on an archive is the first item in the list, so every product
 * category used to describe itself with the text of one of its products.
 *
 * @param mixed $object WP_Post, WP_Term or null.
 * @return string
 */
function wellweb_seoheaders_default_description( $object ) {
  if( $object instanceof WP_Post ) {
    return trim( wp_strip_all_tags( get_the_excerpt( $object ) ) );
  }

  if( $object instanceof WP_Term ) {
    $text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $object->description ) ) );
    // Term descriptions run to paragraphs; a meta description is a sentence or two.
    if( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > 160 ) {
      $text = rtrim( mb_substr( $text, 0, 157 ) );
      $cut  = mb_strrpos( $text, ' ' );
      $text = rtrim( $cut > 100 ? mb_substr( $text, 0, $cut ) : $text, " ,;:.-" ) . '…';
    }
    return $text;
  }

  return '';
}

/**
 * The canonical address of a term archive or the shop, or '' on any other page.
 *
 * WordPress prints rel="canonical" for single posts and pages only, so a
 * product category reached as /product-category/kits/?filter_style=x had
 * nothing to tell Google it is the same page as /product-category/kits/.
 * Page 2 and beyond point at themselves: they list different items.
 *
 * @return string
 */
function wellweb_seoheaders_term_canonical() {
  $term = null;

  if( is_category() || is_tag() || is_tax() ) {
    $term = get_queried_object();
    if( ! $term instanceof WP_Term ) {
      return '';
    }

    $meta = (array) wellweb_seoheader_get_meta( $term, 'wellweb-seo-fields', true );
    if( ! empty( $meta['canonical'] ) ) {
      return (string) ( (array) $meta['canonical'] )[0];
    }

    $url = get_term_link( $term );
  }
  elseif( function_exists( 'is_shop' ) && is_shop() ) {
    // The shop is an archive too, and has the same gap: /shop/?orderby=price
    // is the shop, and nothing said so. The Shop page's saved canonical wins.
    $page = function_exists( 'wc_get_page_id' ) ? get_post( wc_get_page_id( 'shop' ) ) : null;
    $meta = $page ? (array) wellweb_seoheader_get_meta( $page, 'wellweb-seo-fields', true ) : array();
    if( ! empty( $meta['canonical'] ) ) {
      return (string) ( (array) $meta['canonical'] )[0];
    }

    $url = get_post_type_archive_link( 'product' );
  }
  else {
    return '';
  }

  if( is_wp_error( $url ) || ! $url ) {
    return '';
  }

  $paged = (int) get_query_var( 'paged' );
  if( $paged > 1 ) {
    global $wp_rewrite;
    $url = $wp_rewrite && $wp_rewrite->using_permalinks()
      ? user_trailingslashit( trailingslashit( $url ) . $wp_rewrite->pagination_base . '/' . $paged, 'paged' )
      : add_query_arg( 'paged', $paged, $url );
  }

  /**
   * Filter the canonical address printed on a term archive. Return '' to print none.
   *
   * @param string  $url
   * @param WP_Term $term
   */
  return (string) apply_filters( 'wellweb_seo_term_canonical', $url, $term );
}

function wellweb_seoheaders_print_term_canonical() {
  $url = wellweb_seoheaders_term_canonical();
  if( $url !== '' ) {
    echo '<link rel="canonical" href="' . esc_url( $url ) . '" />', "\r\n";
  }
}

function wellweb_seoheaders_build( $object ) {

  $headers = array();

  // Virtual page — its provider builds a focused head from the ->seo array,
  // before any WP_Post-specific logic (which would otherwise mis-handle the
  // excerpt/article/thumbnail paths).
  if( wellweb_seo_is_virtual_object( $object ) ) {
    /** This filter is documented in includes/hooks.php */
    $virtual_headers = apply_filters( 'wellweb_seo_virtual_object_headers', null, $object );
    return is_array( $virtual_headers ) ? $virtual_headers : array();
  }

  $xPost = $object;

  $meta = (array) ( $xPost ? wellweb_seoheader_get_meta( $xPost, 'wellweb-seo-fields', true ) : array() );

  if( !empty($meta['title']) ) {
    $meta_title = ( (array) $meta['title'] )[0];
  }
  else if( $xPost instanceof WP_Post && ! wellweb_seoheader_get_post() ) {
    // Built for a post outside its own request (a preview, a list screen).
    $meta_title = get_the_title( $xPost );
  }
  else {
    // The page's own title. Never get_the_title( null ): on an archive that
    // is the title of the first post in the list.
    $meta_title = wp_get_document_title();
  }

  $meta_og_title       = !empty($meta['og:title']) ? ( (array) $meta['og:title'] )[0] : $meta_title;

  $meta_description    = !empty($meta['description'])     ? ( (array) $meta['description'] )[0] : wellweb_seoheaders_default_description( $xPost );
  $meta_og_description = !empty($meta['og:description'])  ? ( (array) $meta['og:description'] )[0] : $meta_description;

  $meta_robots         = !empty($meta['robots'])  ? ( (array) $meta['robots'] )[0] : false;

  $meta_og_type        = !empty($meta['og:type']) ? ( (array) $meta['og:type'] )[0] : false;

  
  if( $meta_robots
      && ( !has_action( 'wp_head', 'noindex' ) || get_option( 'blog_public' ) )
      && !has_action( 'wp_head', 'wp_no_robots' )
      && !has_action( 'wp_head', 'wp_sensitive_page_meta' ) ) {

    $headers[] = array( 'field' => 'name', 'value' => 'robots', 'content' => $meta_robots );
  }

  if( $meta_description ) {   
    $headers[] = array( 'field' => 'name', 'value' => 'description', 'content' => $meta_description );
  }

  // === OpenGraph Tags ===
  if( $meta_og_title ) {
    $headers[] = array( 'field' => 'property', 'value' => 'og:title', 'content' => $meta_og_title );
  }

  if( $meta_og_type ) {
    $headers[] = array( 'field' => 'property', 'value' => 'og:type', 'content' => $meta_og_type );
  }
  else {
    // detect og_type
    $og_type = 'website';
    if( is_single() ) $og_type = "article";
    if( is_author() ) $og_type = "profile";

    $headers[] = array( 'field' => 'property', 'value' => 'og:type', 'content' => $og_type );
  }

  if( $meta_og_description ) {   
    $headers[] = array( 'field' => 'property', 'value' => 'og:description', 'content' => $meta_og_description );
  }

  // og:url default to current object URL
  $current_url = '';
  if( $xPost instanceof WP_Post ) {
    $current_url = get_permalink( $xPost );
  }
  else if ( $xPost instanceof WP_Term ) {
    $tlink = get_term_link( $xPost );
    if( !is_wp_error( $tlink ) ) $current_url = $tlink;
  }
  else {
    $current_url = home_url( add_query_arg( array(), isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' ) );
  }

  $meta_og_url = !empty($meta['og:url']) ? ( (array) $meta['og:url'] )[0] : $current_url;
  if( $meta_og_url ) {
    $headers[] = array( 'field' => 'property', 'value' => 'og:url', 'content' => $meta_og_url );
  }

  // og:site_name default to site name
  $site_name = get_bloginfo( 'name' );
  $meta_og_site_name = !empty($meta['og:site_name']) ? ( (array) $meta['og:site_name'] )[0] : $site_name;
  if( $meta_og_site_name ) {
    $headers[] = array( 'field' => 'property', 'value' => 'og:site_name', 'content' => $meta_og_site_name );
  }

  // OG Image tags
  $og_image         = !empty($meta['og:image'])        ? ( (array) $meta['og:image'] )[0]        : '';
  $og_image_width   = !empty($meta['og:image:width'])  ? ( (array) $meta['og:image:width'] )[0]  : '';
  $og_image_height  = !empty($meta['og:image:height']) ? ( (array) $meta['og:image:height'] )[0] : '';
  $og_image_alt     = !empty($meta['og:image:alt'])    ? ( (array) $meta['og:image:alt'] )[0]    : '';

  // Fallbacks: featured image → first in-content image → site-wide default
  // social image → brand logo, so a page with no image of its own still shares
  // with a branded card instead of a blank preview. The cascade itself lives in
  // wellweb_seo_resolve_schema_image() because the schema generator needs the
  // identical answer.
  if( empty($og_image) ) {
    $resolved = wellweb_seo_resolve_schema_image( $xPost instanceof WP_Post ? $xPost : null );
    if( $resolved ) {
      $og_image        = $resolved['url'];
      $og_image_width  = $resolved['width'];
      $og_image_height = $resolved['height'];

      // A page-specific image (featured / in-content) carries its own alt and
      // takes precedence; the site-wide fallbacks only fill a blank.
      if( $resolved['source'] === 'featured' || $resolved['source'] === 'content' ) {
        $og_image_alt = $resolved['alt'];
      } elseif( empty($og_image_alt) && $resolved['alt'] !== '' ) {
        $og_image_alt = $resolved['alt'];
      }
    }
  }

  if( $og_image ) {
    $headers[] = array( 'field' => 'property', 'value' => 'og:image', 'content' => $og_image );
    // secure_url helps platforms that prefer the explicit https URL.
    if( stripos( $og_image, 'https://' ) === 0 ) {
      $headers[] = array( 'field' => 'property', 'value' => 'og:image:secure_url', 'content' => $og_image );
    }
    if( $og_image_width )  $headers[] = array( 'field' => 'property', 'value' => 'og:image:width', 'content' => $og_image_width );
    if( $og_image_height ) $headers[] = array( 'field' => 'property', 'value' => 'og:image:height', 'content' => $og_image_height );
    if( $og_image_alt )    $headers[] = array( 'field' => 'property', 'value' => 'og:image:alt', 'content' => $og_image_alt );
  }

  // === Twitter Tags ===
  $meta_twitter_title = !empty($meta['twitter:title']) ? ( (array) $meta['twitter:title'] )[0] : $meta_og_title;
  if( $meta_twitter_title ) {
    $headers[] = array( 'field' => 'name', 'value' => 'twitter:title', 'content' => $meta_twitter_title );
    // Some integrations read twitter:text:title; output as alias for robustness
    $headers[] = array( 'field' => 'name', 'value' => 'twitter:text:title', 'content' => $meta_twitter_title );
  }

  $meta_twitter_description = !empty($meta['twitter:description']) ? ( (array) $meta['twitter:description'] )[0] : $meta_og_description;
  if( $meta_twitter_description ) {
    $headers[] = array( 'field' => 'name', 'value' => 'twitter:description', 'content' => $meta_twitter_description );
  }

  $twitter_card = !empty($meta['twitter:card']) ? ( (array) $meta['twitter:card'] )[0] : 'summary_large_image';
  if( $twitter_card ) {
    $headers[] = array( 'field' => 'name', 'value' => 'twitter:card', 'content' => $twitter_card );
  }

  // Twitter Image tags
  if( $og_image ) {
    $headers[] = array( 'field' => 'name', 'value' => 'twitter:image', 'content' => $og_image );
    if( $og_image_alt )    $headers[] = array( 'field' => 'name', 'value' => 'twitter:image:alt', 'content' => $og_image_alt );
  }

  // Process remaining meta fields (excluding already handled ones)
  foreach( $meta as $key => $values ) {
    if( in_array( $key, array( 'title', 'description', 'robots', 'canonical', 'chatgpt_schema', 'og:title', 'og:type', 'og:description', 'og:url', 'og:site_name', 'og:image', 'og:image:width', 'og:image:height', 'og:image:alt', 'og:image:id', 'twitter:title', 'twitter:description', 'twitter:card' ) ) ) continue;

    $field = preg_match( '/:/', $key ) && !preg_match('/^twitter/', $key ) ? 'property' : 'name';
    
    foreach( (array) $values as $value ) {
      $headers[] = array( 'field' => $field, 'value' => $key, 'content' => $value );
    }
  }
  
  if( is_single() ) {

    if( empty($meta['article:published_time']) ) {
      $headers[] = array( 'field' => 'property', 'value' => 'article:published_time', 'content' => get_the_date( 'c', $xPost ) );
    }

    // Assigned on their own lines: `$c = A && $m = B` binds as `$c = (A && …)`,
    // which left $c === true and the tag never printed.
    if( empty($meta['article:modified_time']) ) {
      $c = get_the_date( 'c', $xPost );
      $m = get_the_modified_date( 'c', $xPost );
      if( $c && $m && $c !== $m ) {
        $headers[] = array( 'field' => 'property', 'value' => 'article:modified_time', 'content' => $m );
      }
    }

    if( empty($meta['article:expiration_time']) 
        && $meta_robots 
        && preg_match( '/unavailable_after:([\d\s\-\:]+)/', $meta_robots, $matched ) 
        ) {
      $headers[] = array( 'field' => 'property', 'value' => 'article:expiration_time', 'content' => $matched[1] );
    }
  
    if( empty($meta['article:author']) ) {
      $headers[] = array( 'field' => 'property', 'value' => 'article:author', 'content' => get_author_posts_url( $xPost->post_author ) );
    }

    if( empty($meta['article:section']) && $xPost->ID && $c = get_the_category( $xPost->ID ) ) {
      $headers[] = array( 'field' => 'property', 'value' => 'article:section', 'content' => $c[0]->name );
    }

    if( empty($meta['article:tag']) && $xPost->ID && $tags = get_the_tags( $xPost->ID ) ) {
      foreach( $tags as $tag ) {
        $headers[] = array( 'field' => 'property', 'value' => 'article:tag', 'content' => $tag->name );
      }
    }    
    
  }

  if( is_author() ) {
    if( empty($meta['profile:first_name']) && $n = get_the_author_meta( 'first_name' ) ) {
      $headers[] = array( 'field' => 'property', 'value' => 'profile:first_name', 'content' => $n );
    }

    if( empty($meta['profile:last_name']) && $n = get_the_author_meta( 'last_name' ) ) {
      $headers[] = array( 'field' => 'property', 'value' => 'profile:last_name', 'content' => $n );
    }

    if( empty($meta['profile:username']) && $n = get_the_author_meta( 'nickname' ) ) {
      $headers[] = array( 'field' => 'property', 'value' => 'profile:username', 'content' => $n );
    }
  }

  return $headers;
} // wellweb_seoheaders_build


add_filter( 'get_canonical_url', 'wellweb_seoheaders_get_canonical_url', 10, 2 );
function wellweb_seoheaders_get_canonical_url( $canonical_url, $object ) {
  if( is_admin() ) {
    return $canonical_url;
  }

  $meta = (array) wellweb_seoheader_get_meta( $object, 'wellweb-seo-fields', true );

  if( !empty( $meta ) && !empty( $meta['canonical'] ) ) {
    return $meta['canonical'];
  }

  // Multilang: in meta translation mode, get_permalink() returns the
  // master post URL, but a /de/ request should canonicalize to /de/. Only
  // override when a translation URL exists; separate-mode posts are
  // already language-specific.
  if ( $object instanceof WP_Post && function_exists( 'wellweb_seo_multilang_canonical_for' ) ) {
    $ml_canonical = wellweb_seo_multilang_canonical_for( $object->ID );
    if ( $ml_canonical ) {
      return $ml_canonical;
    }
  }

  return $canonical_url;
} // wellweb_seoheaders_get_canonical_url