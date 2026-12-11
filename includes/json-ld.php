<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WellWebJsonLd {

  const VAR_MODE   = 'wellweb-seo-json-ld-mode';
  const VAR_DATA   = 'wellweb-seo-json-ld';
  const VAR_SCHEMA = 'wellweb-seo-json-ld-schema';


  public function __construct(){

    add_action('init', array( $this, 'onWpInit') );

  }

  public static function init(){
    static $instance;

    if( !$instance ) {
      $instance = new WellWebJsonLd();
    }

    return $instance;
  }

  public function onWpInit(){

    add_action('wp_head', array( $this, 'print') );

    add_action('save_post', array( $this, 'save_meta'), 10, 3 );

    add_action( 'created_category', array( $this, 'save_taxonomy_meta'), 10, 2 );
    add_action( 'edited_category',  array( $this, 'save_taxonomy_meta'), 10, 2 );
    add_action( 'created_post_tag', array( $this, 'save_taxonomy_meta'), 10, 2 );
    add_action( 'edited_post_tag',  array( $this, 'save_taxonomy_meta'), 10, 2 );
        

    add_action('admin_enqueue_scripts', array( $this, 'admin_scripts') );
  }

  public function admin_scripts(){
    $screen = get_current_screen();

    /*
    if( $screen->base == 'post' ) {
      wp_enqueue_script(
        'wellweb-seo-json',
        plugins_url( "/blocks/json-ld/build/index.js", __DIR__ ),
        array('wp-element', 'wp-edit-post','wp-plugins','wp-components','wp-i18n'),
        filemtime( plugin_dir_path( __DIR__ ) . "/blocks/json-ld/build/index.js" ),
        true
      );
    }
    */

  } // admin_scripts


  public function print(){
    $object = wellweb_seoheader_get_post();

    $graph = array();

    // Site entity (Organization / Person) — graph node without @context
    $site_node = self::build_site_entity_node();
    $offices   = self::office_nodes( $site_node );
    if( $site_node ) {
      if( $offices['refs'] ) {
        $site_node['department'] = $offices['refs'];
      }
      $graph[] = $site_node;
    }

    // WebSite node — cheap, helps sitelinks searchbox
    $graph[] = self::build_website_node( $site_node );

    foreach( $offices['nodes'] as $office ) {
      $graph[] = $office;
    }

    // Page entity
    if( function_exists( 'wellweb_seo_is_virtual_object' ) && wellweb_seo_is_virtual_object( $object ) ) {
      // Virtual page — its provider supplies the page's nodes (for example a
      // Product or CollectionPage and its BreadcrumbList), replacing the WP
      // page node so exactly one JSON-LD block is emitted.
      /** This filter is documented in includes/hooks.php */
      $virtual_nodes = apply_filters( 'wellweb_seo_virtual_object_schema', array(), $object );
      foreach ( (array) $virtual_nodes as $virtual_node ) {
        if( is_array( $virtual_node ) && !empty( $virtual_node ) ) {
          unset( $virtual_node['@context'] );
          $graph[] = $virtual_node;
        }
      }
    }
    else if( !empty($object) ) {
      $mode    = wellweb_seoheader_get_meta( $object, self::VAR_MODE, true );
      $post_id = $object instanceof WP_Post ? $object->ID : ( $object instanceof WP_Term ? $object->term_id : 0 );

      $site_count = count( $graph );

      if( !empty($mode) && $mode != 'auto' ) {
        if( $manual = wellweb_seoheader_get_meta( $object, self::VAR_DATA, true ) ) {
          $merged = self::merge_manual_into_graph( $manual, $graph );
          if( $merged === false ) {
            self::flag_invalid_schema( $post_id, 'manual' );
          } else {
            $graph = $merged;
          }
        }
      }

      // AI-generated schema is folded into the SAME graph. If it can't be parsed,
      // we drop it silently (no second <script>) and flag the post for the editor.
      $meta = wellweb_seoheader_get_meta( $object, 'wellweb-seo-fields', true );
      if( !empty($meta['chatgpt_schema']) ) {
        $merged = self::merge_manual_into_graph( $meta['chatgpt_schema'], $graph );
        if( $merged === false ) {
          self::flag_invalid_schema( $post_id, 'chatgpt_schema' );
        } else {
          $graph = $merged;
          self::clear_invalid_schema_flag( $post_id );
        }
      }

      // The auto-built page node goes in only when nothing folded in above
      // already describes this page as the same type. It used to go in
      // unconditionally, so a product with generated schema carried two
      // Products — the generated one, and this one with no @id and no offers,
      // which is the Product Google reported as having no price.
      if( empty($mode) || $mode == 'auto' ) {
        $page_node = self::generate( $object );
        unset( $page_node['@context'] );
        if( ! self::graph_has_type( array_slice( $graph, $site_count ), $page_node['@type'] ?? '' ) ) {
          $graph[] = $page_node;
        }
      }

      // Stored schema can name the page by its shortlink — the editor used to
      // build the page URL as /?p=ID on the classic editor, which is where
      // WooCommerce products are edited. The page's canonical address wins.
      if( $object instanceof WP_Post ) {
        $graph = self::canonicalize_shortlinks( $graph, $object->ID );
        $graph = self::sync_modified_date( $graph, $object );
      }

      // A shop product: the price, stock and trail come from WooCommerce at
      // print time, whatever the stored schema says. See
      // wellweb_seo_commerce_apply_to_graph() for why this is not only done
      // when the schema is generated.
      if( $object instanceof WP_Post && $object->post_type === 'product'
          && function_exists( 'wellweb_seo_commerce_apply_to_graph' ) ) {
        $applied = wellweb_seo_commerce_apply_to_graph( $graph, $object->ID );
        $graph   = $applied['graph'];
        wellweb_seo_commerce_suppress_wc_markup( $applied['has_product'], $applied['has_breadcrumb'] );
        $priced_by_shop = true;
      }

      // The shop archive resolves to the Shop page, so that page's stored
      // schema is printed here. It is a listing, not something with a price.
      if( $object instanceof WP_Post && function_exists( 'wellweb_seo_commerce_is_shop_archive' )
          && wellweb_seo_commerce_is_shop_archive( $object ) ) {
        $graph = wellweb_seo_commerce_shop_archive_graph( $graph, $object );
      }

      // Everywhere the shop did not write the offer: one with no price is a
      // critical error in Search Console, and no offer is better than that.
      if( empty( $priced_by_shop ) ) {
        $graph = self::drop_unpriced_offers( $graph );
      }
    }

    if( $graph ) {
      $graph = self::dedupe_graph( $graph );
      $graph = self::drop_search_action( $graph );
      $graph = self::apply_page_language( $graph );
      $document = array(
        '@context' => 'https://schema.org',
        '@graph'   => array_values( $graph ),
      );
      echo "<script type=\"application/ld+json\">\n";
      // JSON_HEX_TAG|JSON_HEX_AMP: escape < > & so a string value containing
      // "</script>" (e.g. an untrusted product title) cannot break out of the
      // block. Semantically identical JSON-LD for consumers.
      echo wp_json_encode( $document, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP );
      echo "\n</script>\n";
    }
  } // print


  /**
   * Remove offers that state no price, and a Product left with nothing Google
   * accepts in their place.
   *
   * Generated schema sometimes describes a page as a Product with an Offer
   * that has availability and a URL and no price. Google reports that as
   * "Either price or priceSpecification should be specified" — critical, for
   * both Product snippets and Merchant listings. A price cannot be invented,
   * so the offer goes. A Product then needs a review or a rating to be valid;
   * without one the node goes too.
   *
   * @param array $graph
   * @return array
   */
  public static function drop_unpriced_offers( $graph ) {
    $out = array();
    foreach( (array) $graph as $node ) {
      if( ! is_array( $node ) ) {
        $out[] = $node;
        continue;
      }
      $had_offers = array_key_exists( 'offers', $node );
      $node       = self::strip_unpriced_offers( $node );

      if( self::is_product_node( $node ) && $had_offers && ! isset( $node['offers'] )
          && empty( $node['review'] ) && empty( $node['aggregateRating'] ) && empty( $node['hasVariant'] ) ) {
        continue;
      }
      $out[] = $node;
    }
    return $out;
  }


  protected static function is_product_node( $node ) {
    return is_array( $node )
      && (bool) array_intersect( (array) ( $node['@type'] ?? array() ), array( 'Product', 'ProductGroup', 'IndividualProduct' ) );
  }


  /**
   * Walk a node and remove every unpriced offer a Product carries, at any
   * depth. Only a Product's: a Service or an Event may state an offer with no
   * price, and Google does not object to those.
   */
  protected static function strip_unpriced_offers( $value ) {
    if( ! is_array( $value ) ) {
      return $value;
    }
    $on_product = self::is_product_node( $value );
    foreach( $value as $key => $child ) {
      if( $on_product && $key === 'offers' && is_array( $child ) ) {
        if( array_key_exists( 0, $child ) ) {
          $kept = array_values( array_filter( $child, array( __CLASS__, 'offer_is_priced' ) ) );
        } else {
          $kept = self::offer_is_priced( $child ) ? $child : array();
        }
        if( ! $kept ) {
          unset( $value[ $key ] );
          continue;
        }
        $child = $kept;
      }
      $value[ $key ] = self::strip_unpriced_offers( $child );
    }
    return $value;
  }


  /**
   * An Offer needs `price` or `priceSpecification`; an AggregateOffer needs
   * `lowPrice`. Zero is a price. A bare `@id` reference is left alone — the
   * offer it points at is judged where it is written out.
   */
  protected static function offer_is_priced( $offer ) {
    if( ! is_array( $offer ) || ! array_diff( array_keys( $offer ), array( '@id' ) ) ) {
      return true;
    }
    $stated = function( $key ) use ( $offer ) {
      return isset( $offer[ $key ] ) && $offer[ $key ] !== '' && $offer[ $key ] !== array();
    };
    if( $stated( 'price' ) || $stated( 'priceSpecification' ) ) {
      return true;
    }
    return in_array( 'AggregateOffer', (array) ( $offer['@type'] ?? array() ), true ) && $stated( 'lowPrice' );
  }


  /**
   * Remove the WebSite node's SearchAction.
   *
   * It existed for the sitelinks search box, which Google retired in 2024.
   * What it still does is hand Google `/?s={search_term_string}` as a URL to
   * crawl, which then shows up in Search Console as a page excluded by
   * noindex. Stored schema generated with the old prompt carries one, so it
   * is removed as the page is printed.
   *
   * @param array $graph
   * @return array
   */
  public static function drop_search_action( $graph ) {
    /**
     * Filter whether a WebSite node keeps its SearchAction.
     *
     * @param bool $keep Default false.
     */
    if( apply_filters( 'wellweb_seo_keep_search_action', false ) ) {
      return $graph;
    }
    foreach( (array) $graph as $i => $node ) {
      if( ! is_array( $node ) || ! isset( $node['potentialAction'] ) || ! in_array( 'WebSite', (array) ( $node['@type'] ?? array() ), true ) ) {
        continue;
      }
      $actions = $node['potentialAction'];
      $list    = ( is_array( $actions ) && array_key_exists( 0, $actions ) ) ? $actions : array( $actions );
      $kept    = array_values( array_filter( $list, function( $action ) {
        return ! ( is_array( $action ) && in_array( 'SearchAction', (array) ( $action['@type'] ?? array() ), true ) );
      } ) );
      if( ! $kept ) {
        unset( $graph[ $i ]['potentialAction'] );
      } else {
        $graph[ $i ]['potentialAction'] = count( $kept ) === 1 ? $kept[0] : $kept;
      }
    }
    return $graph;
  }


  /**
   * Does any node in this list carry the given @type?
   */
  protected static function graph_has_type( $nodes, $type ) {
    if( $type === '' || $type === null ) {
      return false;
    }
    foreach( (array) $nodes as $node ) {
      if( is_array( $node ) && isset( $node['@type'] ) && in_array( $type, (array) $node['@type'], true ) ) {
        return true;
      }
    }
    return false;
  }


  /**
   * Replace this post's shortlink (`/?p=ID`, `/?page_id=ID`, with any #fragment)
   * with its permalink, anywhere in the graph.
   *
   * Only exact matches for THIS post: a shortlink to another post is somebody
   * else's URL and is left for them.
   */
  protected static function canonicalize_shortlinks( $graph, $post_id ) {
    $permalink = get_permalink( $post_id );
    if( ! $permalink ) {
      return $graph;
    }
    $pattern = '#^https?://[^/?\#]+/?\?(?:p|page_id)=' . (int) $post_id . '(?=$|\#|&)(?:&[^\#]*)?(\#.*)?$#';

    $walk = function( $value ) use ( &$walk, $pattern, $permalink ) {
      if( is_array( $value ) ) {
        foreach( $value as $k => $v ) {
          $value[ $k ] = $walk( $v );
        }
        return $value;
      }
      if( is_string( $value ) && strpos( $value, '?' ) !== false && preg_match( $pattern, $value, $m ) ) {
        return $permalink . ( isset( $m[1] ) ? $m[1] : '' );
      }
      return $value;
    };

    return $walk( $graph );
  }


  /**
   * Put the post's real modified date on the nodes that describe this page.
   *
   * Stored schema (AI-generated or manual) carries the dateModified it was
   * generated with, so it froze on that day while the post kept changing.
   * Rewriting it at print time keeps it true without regenerating anything.
   * A node is "this page" when its @id or url is the permalink (with any
   * #fragment), or its mainEntityOfPage points there. Only nodes that already
   * have a dateModified are touched.
   */
  protected static function sync_modified_date( $graph, $post ) {
    $modified = get_post_modified_time( 'c', false, $post );
    $url      = get_permalink( $post );
    if( ! $modified || ! $url ) {
      return $graph;
    }
    $page = untrailingslashit( explode( '#', $url )[0] );

    $is_page = function( $value ) use ( $page ) {
      if( ! is_string( $value ) || $value === '' ) {
        return false;
      }
      return untrailingslashit( explode( '#', $value )[0] ) === $page;
    };

    foreach( $graph as $i => $node ) {
      if( ! is_array( $node ) || ! array_key_exists( 'dateModified', $node ) ) {
        continue;
      }
      $main = $node['mainEntityOfPage'] ?? '';
      $main = is_array( $main ) ? ( $main['@id'] ?? ( $main['url'] ?? '' ) ) : $main;
      if( $is_page( $node['@id'] ?? '' ) || $is_page( $node['url'] ?? '' ) || $is_page( $main ) ) {
        $graph[ $i ]['dateModified'] = $modified;
      }
    }
    return $graph;
  }


  /**
   * Collapse duplicates inside the @graph.
   *
   * - When two nodes share the same `@type` and (normalized) `@id`, keep the first.
   * - "Singleton" types (WebSite, Organization, LocalBusiness, Person, etc.)
   *   without an `@id` collapse to a single instance per type — common when
   *   AI-generated schema brings its own copy of the brand entity.
   *
   * Site-emitted nodes are placed first in the graph, so on a conflict ours
   * wins. A duplicate with the same @id (or a second, unnamed WebSite) is not
   * thrown away whole, though: the properties it has that the kept node lacks
   * are copied across. A generated `#organization`
   * carrying `legalName` or `foundingDate` used to lose them silently.
   * What was copied and what was overruled is left in self::$merge_report.
   *
   * Nodes with a `parentOrganization` are branches of the brand, not the
   * brand, so they sit outside the one-brand-per-page rule.
   */
  public static $merge_report = array( 'added' => array(), 'overruled' => array() );

  protected static function dedupe_graph( $graph ) {
    // "Brand" types are mutually exclusive — there's only one business behind a URL,
    // so LocalBusiness/Organization/Corporation collapse to the same singleton bucket.
    $brand_aliases = array(
      'Organization', 'LocalBusiness', 'Corporation', 'OnlineStore',
      'OnlineBusiness', 'NewsMediaOrganization', 'EducationalOrganization',
      'Restaurant', 'Store', 'Hotel', 'AutoDealer', 'Winery', 'ProfessionalService',
    );
    // Types that are valid only once per page.
    $other_singletons = array( 'WebSite', 'Person' );

    $out                       = array();
    $seen_ids                  = array(); // normalized @id → index in $out (cross-type)
    $seen_singleton_with_id    = array(); // bucket → index in $out
    $seen_singleton_without_id = array(); // bucket → index in $out
    self::$merge_report        = array( 'added' => array(), 'overruled' => array() );

    foreach ( $graph as $node ) {
      // `"@type": ""` is not a node Google can read, and it was the one that
      // made a page look like it carried a second, broken entity.
      if ( is_array( $node ) && array_key_exists( '@type', $node ) && ( $node['@type'] === '' || $node['@type'] === array() ) ) {
        continue;
      }
      if ( ! is_array( $node ) || empty( $node['@type'] ) ) {
        $out[] = $node;
        continue;
      }

      $type_raw = $node['@type'];
      $type     = is_array( $type_raw ) ? reset( $type_raw ) : (string) $type_raw;
      $bucket   = in_array( $type, $brand_aliases, true ) ? 'brand'
                : ( in_array( $type, $other_singletons, true ) ? $type : null );
      if( $bucket === 'brand' && isset( $node['parentOrganization'] ) ) {
        $bucket = null;
      }

      $id = isset( $node['@id'] ) ? strtolower( (string) $node['@id'] ) : '';
      if ( $id !== '' ) {
        $id = preg_replace( '@/{2,}@', '/', $id );
        $id = preg_replace( '@^(https?:)/@', '$1//', $id );
        $id = preg_replace( '@/(?=#)@', '', $id );
        $id = preg_replace( '@#{2,}@', '#', $id );
        $id = rtrim( $id, '/' );
      }

      // Cross-type @id match — first one wins (ours is built first).
      if ( $id !== '' && isset( $seen_ids[ $id ] ) ) {
        $out[ $seen_ids[ $id ] ] = self::merge_duplicate( $out[ $seen_ids[ $id ] ], $node );
        continue;
      }

      $position = count( $out );
      if ( $bucket !== null ) {
        if ( $id !== '' ) {
          if ( isset( $seen_singleton_with_id[ $bucket ] ) ) {
            // A second brand under another @id is some other organization —
            // a client, a partner. Dropped as before, never merged into ours.
            continue;
          }
          $seen_singleton_with_id[ $bucket ] = $position;
          $seen_singleton_without_id[ $bucket ] = $position;
        } else {
          if ( isset( $seen_singleton_with_id[ $bucket ] ) || isset( $seen_singleton_without_id[ $bucket ] ) ) {
            // There is one WebSite, so an unnamed one is ours. An unnamed brand
            // could be anyone's, and is dropped as before.
            if ( $bucket === 'WebSite' ) {
              $keep = $seen_singleton_with_id[ $bucket ] ?? $seen_singleton_without_id[ $bucket ];
              $out[ $keep ] = self::merge_duplicate( $out[ $keep ], $node );
            }
            continue;
          }
          $seen_singleton_without_id[ $bucket ] = $position;
        }
      }

      if ( $id !== '' ) {
        $seen_ids[ $id ] = $position;
      }

      $out[] = $node;
    }

    return $out;
  } // dedupe_graph


  /**
   * A stored `inLanguage` is whatever the editor said when it was generated —
   * the admin's language, so every translation of a page said "en". The page's
   * language is known at print time; it wins over the stored one.
   */
  protected static function apply_page_language( $graph ){
    $lang = self::page_language();
    if( !$lang ) {
      return $graph;
    }
    foreach( $graph as $i => $node ) {
      if( is_array( $node ) && array_key_exists( 'inLanguage', $node ) ) {
        $graph[ $i ]['inLanguage'] = $lang;
      }
    }
    return $graph;
  }


  /**
   * Copy the properties a dropped duplicate has and the kept node lacks.
   * The kept node's own values stand; the ones that differ are recorded.
   */
  protected static function merge_duplicate( $kept, $dropped ){
    if ( ! is_array( $kept ) || ! is_array( $dropped ) ) {
      return $kept;
    }
    $label = is_array( $kept['@type'] ?? '' ) ? reset( $kept['@type'] ) : (string) ( $kept['@type'] ?? '' );
    foreach ( $dropped as $key => $value ) {
      if ( $key === '@type' || $key === '@id' || $key === '@context' ) {
        continue;
      }
      if ( ! array_key_exists( $key, $kept ) || $kept[ $key ] === '' || $kept[ $key ] === array() ) {
        $kept[ $key ] = $value;
        self::$merge_report['added'][] = $label . '.' . $key;
      } elseif ( $kept[ $key ] != $value ) {
        self::$merge_report['overruled'][] = $label . '.' . $key;
      }
    }
    return $kept;
  }


  /**
   * Which properties of a page's stored schema would be overruled by the
   * site's own Organization / WebSite nodes — for the editor to say so instead
   * of the page silently printing something else.
   *
   * @param string $raw The stored schema.
   * @return string[]   e.g. array( 'Organization.name', 'WebSite.name' )
   */
  public static function overruled_properties( $raw ){
    $site_node = self::build_site_entity_node();
    $graph     = $site_node ? array( $site_node ) : array();
    $graph[]   = self::build_website_node( $site_node );
    $merged    = self::merge_manual_into_graph( (string) $raw, $graph );
    if ( $merged === false ) {
      return array();
    }
    self::dedupe_graph( $merged );
    return array_values( array_unique( self::$merge_report['overruled'] ) );
  }


  protected static function flag_invalid_schema( $post_id, $source ) {
    if ( $post_id ) {
      set_transient( 'wellweb_seo_invalid_schema_' . $post_id, $source, DAY_IN_SECONDS );
    }
    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
      // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only while WP_DEBUG is on; names the post and the source, never the schema.
      error_log( sprintf( '[wellweb-seo] Skipped malformed JSON-LD (%s) on post %d', $source, (int) $post_id ) );
    }
  }


  protected static function clear_invalid_schema_flag( $post_id ) {
    if ( $post_id ) {
      delete_transient( 'wellweb_seo_invalid_schema_' . $post_id );
    }
  }


  /**
   * Public flush — exposed so the save_post handler and the dismiss-notice
   * AJAX endpoint can clear the transient without going through a front-end
   * render. The transient is otherwise set lazily by ::print() and cleared
   * lazily by ::print(); without this hook a saved-then-fixed schema keeps
   * the editor banner up until someone visits the public page.
   */
  public static function clear_invalid_schema_flag_public( $post_id ) {
    self::clear_invalid_schema_flag( $post_id );
  }


  /**
   * Public tolerant decoder — exposed so the save-time schema validator can
   * share the SAME tolerance the front-end renderer applies. Without this,
   * the validator's plain json_decode flags inputs that would render
   * perfectly (markdown fences, HTML entities, <script> wrappers, trailing
   * commas, // and /* comments) as JSON_INVALID — false positives.
   *
   * Returns the same shape as merge_manual_into_graph's internal decode:
   * an array on success (either {@graph: [...]} envelope or a single typed
   * node), or null when nothing in the input parses.
   */
  public static function try_decode_json_public( $raw ) {
    $raw = trim( (string) $raw );
    if ( $raw === '' ) {
      return null;
    }
    // Same rule as the renderer: valid JSON is never rewritten.
    $strict = self::strict_decode( $raw );
    if ( $strict !== null ) {
      return $strict;
    }
    $raw = html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' );
    $raw = preg_replace( '/^```(?:json|html)?\s*/i', '', $raw );
    $raw = preg_replace( '/\s*```$/', '', $raw );
    $raw = trim( $raw );

    // Multiple <script type="application/ld+json"> payloads → merge them
    // into a single @graph envelope so the validator sees one document.
    if ( stripos( $raw, '<script' ) !== false ) {
      if ( preg_match_all( '/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $raw, $matches ) && ! empty( $matches[1] ) ) {
        $nodes = array();
        foreach ( $matches[1] as $payload ) {
          $decoded = self::try_decode_json( $payload );
          if ( ! is_array( $decoded ) ) continue;
          if ( isset( $decoded['@graph'] ) && is_array( $decoded['@graph'] ) ) {
            foreach ( $decoded['@graph'] as $node ) {
              if ( is_array( $node ) ) $nodes[] = $node;
            }
          } else {
            $nodes[] = $decoded;
          }
        }
        if ( empty( $nodes ) ) return null;
        return array( '@context' => 'https://schema.org', '@graph' => $nodes );
      }
    }

    return self::try_decode_json( $raw );
  }


  /**
   * Build a WebSite graph node. Optionally publisher-links to the site entity.
   */
  protected static function build_website_node( $site_node = null ){
    $home    = trailingslashit( home_url() );
    $website = (array) get_option( 'wellweb-seo-website', array() );

    // Google reads WebSite.name as the site name it shows in results, so it
    // is its own setting — the page-title suffix ("Custom Web & Mobile…")
    // is rarely the brand. Falls back to the brand entity, then the WP title.
    $name = self::plain_text( $website['name'] ?? '' );
    if( $name === '' && !empty($site_node['name']) ) {
      $name = self::plain_text( $site_node['name'] );
    }
    if( $name === '' ) {
      $name = self::plain_text( get_bloginfo( 'name' ) );
    }

    $node = array(
      '@type' => 'WebSite',
      '@id'   => $home . '#website',
      'url'   => $home,
      'name'  => $name,
    );
    $alternate = self::lines( $website['alternateName'] ?? '' );
    if( $alternate ) {
      $node['alternateName'] = count( $alternate ) === 1 ? $alternate[0] : $alternate;
    }
    $tagline = self::plain_text( get_bloginfo( 'description' ) );
    if( $tagline !== '' ) {
      $node['description'] = $tagline;
    }
    if( !empty($site_node['@id']) ) {
      $node['publisher'] = array( '@id' => $site_node['@id'] );
    }
    return $node;
  }


  /**
   * Try to merge a manual JSON-LD blob (stored in VAR_DATA) into the @graph.
   * Returns the new graph array, or false if the blob isn't parseable.
   */
  protected static function merge_manual_into_graph( $raw, $graph ){
    $raw = trim( (string) $raw );
    if( $raw === '' ) {
      return $graph;
    }

    // 0) Valid JSON goes in exactly as written. Every repair below rewrites
    //    characters, and the ones that touch quotes (entity decoding, curly →
    //    straight) break a string that legitimately contains them.
    $strict = self::strict_decode( $raw );
    if( $strict !== null ) {
      return self::fold_decoded_into_graph( $strict, $graph );
    }

    // 1) Decode entities & strip markdown code fences
    $raw = html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' );
    $raw = preg_replace('/^```(?:json|html)?\s*/i', '', $raw);
    $raw = preg_replace('/\s*```$/', '', $raw);
    $raw = trim( $raw );

    // 2) If the blob contains one or more <script type="application/ld+json"> tags,
    //    extract every payload and merge each independently — common when AI
    //    returns multiple linked entities as separate scripts.
    if( stripos( $raw, '<script' ) !== false ) {
      if( preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $raw, $matches) && !empty($matches[1]) ) {
        $progressed = false;
        foreach( $matches[1] as $payload ) {
          $next = self::merge_manual_into_graph( $payload, $graph );
          if( $next !== false ) {
            $graph = $next;
            $progressed = true;
          }
        }
        return $progressed ? $graph : false;
      }
    }

    // 3) Try to parse as-is; if that fails, run repairs and retry
    $decoded = self::try_decode_json( $raw );

    if( $decoded === null ) {
      return false;
    }

    return self::fold_decoded_into_graph( $decoded, $graph );
  }


  /**
   * Plain json_decode, with no repairs. Returns null unless the input decodes
   * to an object or array.
   */
  protected static function strict_decode( $raw ) {
    $decoded = json_decode( (string) $raw, true );
    return ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) ? $decoded : null;
  }


  /**
   * Append a decoded document — an @graph envelope or a single node — to the
   * graph. Returns false when it isn't something that can be folded in.
   */
  protected static function fold_decoded_into_graph( $decoded, $graph ){
    if( !is_array($decoded) ) {
      return false;
    }

    if( isset($decoded['@graph']) && is_array($decoded['@graph']) ) {
      foreach( $decoded['@graph'] as $node ) {
        if( is_array($node) ) {
          unset( $node['@context'] );
          $graph[] = $node;
        }
      }
      return $graph;
    }

    unset( $decoded['@context'] );
    $graph[] = $decoded;
    return $graph;
  }


  /**
   * Tolerant JSON decoder: tries the input as-is, then with common repairs.
   * Returns null when nothing works.
   */
  protected static function try_decode_json( $raw ) {
    $strict = self::strict_decode( $raw );
    if( $strict !== null ) {
      return $strict;
    }

    // Strip the four classes of invisible / quote-substitution junk that
    // routinely come in through clipboard, Word, Notion, Slack, browser
    // DevTools copy paths. Without this, json_decode silently fails on
    // valid-looking schemas and the validator emits a misleading
    // JSON_INVALID. Mirrors the schema-repair Tier 1 mechanical pipeline so
    // the validator + renderer + auto-fix all agree on what's parseable.
    $raw = self::pre_normalize_for_parse( $raw );

    $decoded = json_decode( $raw, true );
    if( json_last_error() === JSON_ERROR_NONE ) {
      return $decoded;
    }

    $repaired = $raw;

    // Strip /* … */ block comments
    $repaired = preg_replace('#/\*.*?\*/#s', '', $repaired);

    // Strip // line comments (only after whitespace or line start, to avoid breaking URLs like https://)
    $repaired = preg_replace('#(^|[\s,{\[])//[^\n\r]*#m', '$1', $repaired);

    // Strip <!-- HTML comments -->
    $repaired = preg_replace('/<!--.*?-->/s', '', $repaired);

    // Remove trailing commas before } or ]
    $repaired = preg_replace('/,\s*([}\]])/', '$1', $repaired);

    $decoded = json_decode( $repaired, true );
    if( json_last_error() === JSON_ERROR_NONE ) {
      return $decoded;
    }

    // An unescaped quote inside a string — `"size": "5.5" x 5.5""`, which is how
    // a model writes inches. The whole block used to be dropped for it. The
    // repair module's scanner escapes any quote that cannot be a string closer;
    // the output is re-encoded on print, so what reaches the page is valid.
    if( function_exists( 'wellweb_seo_schema_repair_escape_unterminated_string' ) ) {
      list( $escaped, $changed ) = wellweb_seo_schema_repair_escape_unterminated_string( $repaired );
      if( $changed ) {
        $decoded = json_decode( $escaped, true );
        if( json_last_error() === JSON_ERROR_NONE ) {
          return $decoded;
        }
      }
    }

    return null;
  }


  /**
   * Pre-parse normalisation shared by every entry into try_decode_json.
   *
   *   - BOM (U+FEFF) — head-of-file marker that clipboard apps love to
   *     introduce; json_decode rejects it as an unexpected token.
   *   - Zero-width chars (U+200B/200C/200D) — invisible separators inserted
   *     by Notion / Word / some chat windows; identical visual output but
   *     break the parser anywhere in the structure.
   *   - Non-breaking space (U+00A0) — Word / Notion replace regular spaces
   *     between tokens with NBSPs; JSON's whitespace grammar only allows
   *     U+0020/09/0A/0D, so NBSP breaks parsing the same way an arbitrary
   *     character would.
   *   - Smart / curly quotes — rich-text editors and wptexturize-style
   *     filters convert `"` and `'` into curly variants which aren't
   *     valid JSON string delimiters.
   *
   * Applied globally rather than only outside string content, which is why
   * it only ever runs on input that has already failed a strict parse.
   * Applied to valid JSON it turned `"text": "“What Is Strategy?”, …"` into
   * an unterminated string, and the page lost its whole schema block.
   */
  protected static function pre_normalize_for_parse( $raw ) {
    $raw = (string) $raw;
    // BOM + zero-width — strip entirely.
    $stripped = preg_replace( "/\xEF\xBB\xBF|\xE2\x80\x8B|\xE2\x80\x8C|\xE2\x80\x8D/u", '', $raw );
    if ( $stripped !== null ) {
      $raw = $stripped;
    }
    // NBSP → space (keep the whitespace, just make it parser-legal).
    $raw = str_replace( "\xC2\xA0", ' ', $raw );
    // Curly quotes → ASCII.
    $raw = strtr( $raw, array(
      "\xE2\x80\x9C" => '"',  // “ left double
      "\xE2\x80\x9D" => '"',  // ” right double
      "\xE2\x80\x9E" => '"',  // „ low-9 double
      "\xE2\x80\x98" => "'",  // ‘ left single
      "\xE2\x80\x99" => "'",  // ’ right single
      "\xE2\x80\xB9" => "'",  // ‹ single left guillemet
      "\xE2\x80\xBA" => "'",  // › single right guillemet
    ) );
    return $raw;
  }


  public static function build( $object ){

    if( empty($object) ) {
      return "empty object";
    }

    $xPost = $object;

    if( empty($xPost) ) {
      return "Object not found";
    }

    // get post meta for mode
    $mode = wellweb_seoheader_get_meta( $xPost, self::VAR_MODE, true );

    if( empty($mode) || $mode == 'auto' ) {
      $data = self::generate( $xPost );

      return wp_json_encode( $data, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP );
    }
    else if( $json_ld = wellweb_seoheader_get_meta( $xPost, self::VAR_DATA, true ) ) {
      return $json_ld;
    }

    return "";
  } // build

  public function print_auto_generated(){

    $data = self::generate();

    echo "<script type=\"application/ld+json\">\n";
    // JSON_HEX_TAG|JSON_HEX_AMP for the same reason as print(): a value
    // containing "</script>" must not be able to close the block.
    echo wp_json_encode( $data, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP );
    echo "</script>\n";
  } // print

  public static function generate( $object = null ){
    $title = wp_title( '|', false );
    $type = null;

    if( !$object ) {
      $object = wellweb_seoheader_get_post();
    }

    if( $object ) {
      $title = wp_title( '|', false );

      $type = wellweb_seoheader_get_meta( $object, self::VAR_SCHEMA, true );
    }
    
    $data = array(
      "@context" => "https://schema.org/",     
      'name' => $title
    );

    // Language will be added later in post_data() only for CreativeWork types

    if( $object ) {
      $object_data = self::post_data( $object, $type );

      $data = array_merge( $data, $object_data );
    }

    return $data;
  }

  /**
   * Site entity formatted as a graph node: no @context, has stable @id,
   * and is augmented with aggregateRating when the Reviews module returns one.
   */
  protected static function build_site_entity_node(){
    $entity = self::build_site_entity();
    if( !$entity ) {
      return null;
    }

    unset( $entity['@context'] );

    // Ensure stable @id (build_site_entity already sets one for Person; LocalBusiness path doesn't)
    if( empty($entity['@id']) ) {
      $entity['@id'] = trailingslashit( home_url() ) . '#organization';
    }

    if( function_exists('wellweb_seo_get_reviews_aggregate') ) {
      $rating = wellweb_seo_get_reviews_aggregate();
      if( !empty($rating['rating']) && !empty($rating['count']) ) {
        $entity['aggregateRating'] = array(
          '@type'       => 'AggregateRating',
          'ratingValue' => (string) $rating['rating'],
          'reviewCount' => (string) $rating['count'],
          'bestRating'  => (string) ( !empty($rating['best']) ? $rating['best'] : 5 ),
          'worstRating' => (string) ( !empty($rating['worst']) ? $rating['worst'] : 1 ),
        );
      }
    }

    return $entity;
  }


  /**
   * Parse a single settings field that may hold several URLs (separated by
   * newlines, commas, or spaces) into one-URL-per-element. Trims each, drops
   * empties and non-http entries, dedupes. Without this, a field storing the
   * URLs space-separated on one line would emit a single invalid sameAs element
   * containing all the URLs joined together.
   */
  protected static function parse_url_list( $raw ){
    $parts = preg_split( '/[\s,]+/', trim( (string) $raw ) );
    $urls  = array();
    foreach( (array) $parts as $u ){
      $u = trim( $u );
      if( $u !== '' && stripos( $u, 'http' ) === 0 ){
        $urls[] = $u;
      }
    }
    return array_values( array_unique( $urls ) );
  }


  /** ContactPoint objects from the Brand screen's repeatable rows. */
  protected static function contact_points( $rows ){
    $out = array();
    foreach( (array) $rows as $row ){
      if( !is_array( $row ) ) continue;
      $point = array( '@type' => 'ContactPoint' );
      if( !empty($row['contactType']) ) $point['contactType'] = self::plain_text( $row['contactType'] );
      if( !empty($row['telephone']) )   $point['telephone']   = trim( (string) $row['telephone'] );
      if( !empty($row['email']) )       $point['email']       = trim( (string) $row['email'] );
      $langs = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $row['availableLanguage'] ?? '' ) ) ) ) );
      if( $langs ) $point['availableLanguage'] = count( $langs ) === 1 ? $langs[0] : $langs;
      // A contact type with no way to reach anyone is not a contact point.
      if( isset( $point['telephone'] ) || isset( $point['email'] ) ) {
        $out[] = $point;
      }
    }
    return $out;
  }


  /**
   * Additional offices as nodes of their own, each a department of the brand
   * entity: { "@id": "#office-kharkiv", "parentOrganization": {"@id": "#organization"} }.
   * Returns array( 'nodes' => [...], 'refs' => [ {"@id": …}, … ] ).
   */
  protected static function office_nodes( $site_node ){
    $empty = array( 'nodes' => array(), 'refs' => array() );
    if( empty($site_node['@id']) || ( $site_node['@type'] ?? '' ) === 'Person' ) {
      return $empty;
    }
    $company = (array) get_option( 'wellweb-seo-company', array() );
    $home    = trailingslashit( home_url() );
    $type    = self::company_type( $company );
    $out     = $empty;
    $used    = array();

    foreach( (array) ( $company['offices'] ?? array() ) as $row ){
      if( !is_array( $row ) ) continue;
      $name    = self::plain_text( $row['name'] ?? '' );
      $address = self::postal_address( $row, '' );
      if( $name === '' && !$address ) continue;

      $label = $name !== '' ? $name : (string) ( $address['addressLocality'] ?? 'office' );
      $slug  = function_exists( 'sanitize_title' ) ? sanitize_title( $label ) : strtolower( preg_replace( '/[^a-z0-9]+/i', '-', $label ) );
      $slug  = $slug !== '' ? $slug : 'office';
      $base  = $slug;
      for( $n = 2; isset( $used[ $slug ] ); $n++ ) $slug = $base . '-' . $n;
      $used[ $slug ] = true;

      $node = array(
        '@type' => $type,
        '@id'   => $home . '#office-' . $slug,
        'name'  => $name !== '' ? $name : $site_node['name'],
      );
      if( $address ) $node['address'] = $address;
      if( !empty($row['telephone']) ) $node['telephone'] = trim( (string) $row['telephone'] );
      if( !empty($row['email']) )     $node['email']     = trim( (string) $row['email'] );
      if( !empty($site_node['url']) ) $node['url']       = $site_node['url'];
      $node['parentOrganization'] = array( '@id' => $site_node['@id'] );

      $out['nodes'][] = $node;
      $out['refs'][]  = array( '@id' => $node['@id'] );
    }
    return $out;
  }


  /**
   * WordPress stores the site title and tagline HTML-escaped ("Web &amp;
   * Mobile"), and json_encode() then escapes the ampersand again, so a
   * crawler read "&amp;amp;". Decode once, here, before anything is encoded.
   */
  protected static function plain_text( $text ){
    return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
  }


  /** A one-per-line settings field as a list of non-empty, decoded lines. */
  protected static function lines( $raw ){
    $out = array();
    foreach( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ){
      $line = self::plain_text( $line );
      if( $line !== '' ) $out[] = $line;
    }
    return array_values( array_unique( $out ) );
  }


  /** The PostalAddress for a set of address_* fields, or null when all are empty. */
  protected static function postal_address( $fields, $prefix = 'address_' ){
    $address = array( '@type' => 'PostalAddress' );
    foreach( array( 'streetAddress', 'addressLocality', 'addressRegion', 'postalCode', 'addressCountry' ) as $key ){
      if( !empty( $fields[ $prefix . $key ] ) ) {
        $address[ $key ] = self::plain_text( $fields[ $prefix . $key ] );
      }
    }
    return count( $address ) > 1 ? $address : null;
  }


  /**
   * The schema type the Brand screen chose for the company. Sites saved before
   * the choice existed have no `type` and keep printing LocalBusiness, which is
   * what they printed then.
   */
  public static function company_type( $company = null ){
    if( $company === null ) {
      $company = (array) get_option( 'wellweb-seo-company', array() );
    }
    $type = (string) ( $company['type'] ?? '' );
    if( !in_array( $type, self::company_types(), true ) ) {
      $type = 'LocalBusiness';
    }
    return $type;
  }


  /** The entity types the Brand screen offers for a company. */
  public static function company_types(){
    return array( 'Organization', 'ProfessionalService', 'LocalBusiness' );
  }


  /**
   * The page's language as a BCP 47 tag ("de-DE"): the multilang request
   * language when that plugin is active, else the document's lang attribute.
   * Null when neither says.
   */
  public static function page_language(){
    $lang = function_exists( 'wellweb_seo_multilang_current_locale' ) ? wellweb_seo_multilang_current_locale() : null;
    if( !$lang ) {
      $attr = function_exists( 'get_language_attributes' ) ? get_language_attributes() : '';
      if( preg_match( '/lang="(.*?)"/', $attr, $m ) ) {
        $lang = $m[1];
      }
    }
    return $lang ? str_replace( '_', '-', (string) $lang ) : null;
  }


  protected static function build_site_entity(){
    $is_person = (bool) get_option('wellweb-seo-schema-is-person', false );
    $person = (array) get_option('wellweb-seo-person', array());
    $company = (array) get_option('wellweb-seo-company', array());

    if( $is_person ) {
      // Require minimal fields to print
      if( empty($person['name']) ) return null;

      $schema = array(
        '@context' => 'https://schema.org',
        '@type'    => 'Person',
        '@id'      => !empty($person['id']) ? $person['id'] : trailingslashit( home_url() ) . '#person',
        'name'     => $person['name'],
      );

      if( !empty($person['alternateName']) ) $schema['alternateName'] = $person['alternateName'];
      if( !empty($person['url']) ) $schema['url'] = $person['url'];
      if( !empty($person['description']) ) $schema['description'] = $person['description'];
      if( !empty($person['jobTitle']) ) $schema['jobTitle'] = $person['jobTitle'];

      if( !empty($person['image_url']) ) {
        $image = array(
          '@type' => 'ImageObject',
          'url'   => $person['image_url']
        );
        if( !empty($person['image_width']) )  $image['width'] = (int) $person['image_width'];
        if( !empty($person['image_height']) ) $image['height'] = (int) $person['image_height'];
        $schema['image'] = $image;
      }

      if( !empty($person['worksFor_name']) || !empty($person['worksFor_url']) || !empty($person['worksFor_logo']) ){
        $org = array( '@type' => 'Organization' );
        if( !empty($person['worksFor_name']) ) $org['name'] = $person['worksFor_name'];
        if( !empty($person['worksFor_url']) )  $org['url']  = $person['worksFor_url'];
        if( !empty($person['worksFor_logo']) ) $org['logo'] = $person['worksFor_logo'];
        $schema['worksFor'] = $org;
      }

      if( !empty($person['workLocation_addressLocality']) || !empty($person['workLocation_addressCountry']) ){
        $schema['workLocation'] = array(
          '@type'  => 'Place',
          'address'=> array(
            '@type' => 'PostalAddress'
          )
        );
        if( !empty($person['workLocation_addressLocality']) ) $schema['workLocation']['address']['addressLocality'] = $person['workLocation_addressLocality'];
        if( !empty($person['workLocation_addressCountry']) )  $schema['workLocation']['address']['addressCountry'] = $person['workLocation_addressCountry'];
      }

      // Add direct email and telephone properties for Person (better for schema validation)
      if( !empty($person['email']) ) {
        $email = $person['email'];
        // Add mailto: prefix if not present
        if( strpos($email, 'mailto:') !== 0 ) {
          $email = 'mailto:' . $email;
        }
        $schema['email'] = $email;
      }
      
      if( !empty($person['telephone']) ) {
        $schema['telephone'] = $person['telephone'];
      }

      // Keep contactPoint for backward compatibility, but prefer direct properties above
      if( !empty($person['contactPoint_contactType']) || !empty($person['contactPoint_email']) || !empty($person['contactPoint_telephone']) || !empty($person['contactPoint_areaServed']) ){
        $schema['contactPoint'] = array(
          '@type' => 'ContactPoint'
        );
        if( !empty($person['contactPoint_contactType']) ) $schema['contactPoint']['contactType'] = $person['contactPoint_contactType'];
        if( !empty($person['contactPoint_email']) )       $schema['contactPoint']['email']       = $person['contactPoint_email'];
        if( !empty($person['contactPoint_telephone']) )   $schema['contactPoint']['telephone']   = $person['contactPoint_telephone'];
        if( !empty($person['contactPoint_areaServed']) )  $schema['contactPoint']['areaServed']  = $person['contactPoint_areaServed'];
      }

      if( !empty($person['knowsAbout']) ){
        $lines = preg_split('/\r?\n/', (string) $person['knowsAbout']);
        $topics = array_values( array_filter( array_map('trim', $lines) ) );
        if( $topics ) $schema['knowsAbout'] = $topics;
      }

      if( !empty($person['knowsLanguage']) ){
        $langs = array_values( array_filter( array_map('trim', explode(',', (string) $person['knowsLanguage'])) ) );
        // Note: Use ISO 639-1 language codes (e.g., 'en', 'uk', 'pl', 'de') for best schema validation
        if( $langs ) $schema['knowsLanguage'] = $langs;
      }

      if( !empty($person['alumniOf_name']) ){
        $schema['alumniOf'] = array(
          '@type' => 'CollegeOrUniversity',
          'name'  => $person['alumniOf_name']
        );
      }

      if( !empty($person['sameAs']) ){
        $urls = self::parse_url_list( $person['sameAs'] );
        if( $urls ) $schema['sameAs'] = $urls;
      }

      return $schema;
    }
    else {
      if( empty($company['name']) ) return null;
      $type = self::company_type( $company );
      $schema = array(
        '@context' => 'https://schema.org',
        '@type'    => apply_filters( 'wellweb_seo_business_type', $type ),
        'name'     => self::plain_text( $company['name'] ),
      );
      if( !empty($company['legalName']) ) $schema['legalName'] = self::plain_text( $company['legalName'] );
      $alternate = self::lines( $company['alternateName'] ?? '' );
      if( $alternate ) $schema['alternateName'] = count( $alternate ) === 1 ? $alternate[0] : $alternate;
      if( !empty($company['url']) )  $schema['url']  = $company['url'];
      if( !empty($company['logo']) ) $schema['logo'] = $company['logo'];
      if( !empty($company['description']) ) $schema['description'] = self::plain_text( $company['description'] );
      if( !empty($company['foundingDate']) ) $schema['foundingDate'] = trim( (string) $company['foundingDate'] );

      $address = self::postal_address( $company );
      if( $address ) $schema['address'] = $address;

      if( !empty($company['telephone']) ) $schema['telephone'] = $company['telephone'];
      if( !empty($company['email']) )     $schema['email']     = $company['email'];

      $contact_points = self::contact_points( $company['contact_points'] ?? array() );
      if( $contact_points ) $schema['contactPoint'] = $contact_points;

      if( !empty($company['sameAs']) ){
        $urls = self::parse_url_list( $company['sameAs'] );
        if( $urls ) $schema['sameAs'] = $urls;
      }

      // openingHours belongs to LocalBusiness (ProfessionalService is one);
      // on a plain Organization it is a property schema.org does not define.
      if( !empty($company['openingHours']) && $type !== 'Organization' ) $schema['openingHours'] = $company['openingHours'];

      return $schema;
    }
  }

  /**
   * Extract @type from the page's saved schema
   */
  protected static function extract_type_from_chatgpt_schema( $post ) {
    $meta = wellweb_seoheader_get_meta( $post, 'wellweb-seo-fields', true );
    $chatgpt_schema = !empty($meta['chatgpt_schema']) ? $meta['chatgpt_schema'] : '';
    
    if( empty($chatgpt_schema) ) {
      return null;
    }
    
    // Clean up the schema content
    $schema = trim( $chatgpt_schema );
    
    // Decode HTML entities that might have been encoded
    $schema = html_entity_decode( $schema, ENT_QUOTES, 'UTF-8' );
    
    // Remove any markdown code fences like ```json / ```html / ```
    $schema = preg_replace('/^```(?:json|html)?\s*/i', '', $schema);
    $schema = preg_replace('/\s*```$/', '', $schema);
    $schema = trim( $schema );
    
    // Extract JSON from script tag if wrapped
    if ( strpos( $schema, '<script' ) !== false ) {
      preg_match('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $schema, $matches);
      if( !empty($matches[1]) ) {
        $schema = trim( $matches[1] );
      }
    }
    
    // Try to parse JSON and extract @type
    try {
      $json_data = json_decode( $schema, true );
      if( json_last_error() === JSON_ERROR_NONE && is_array($json_data) ) {
        
        // Handle @graph structure
        if( isset($json_data['@graph']) && is_array($json_data['@graph']) ) {
          foreach( $json_data['@graph'] as $item ) {
            if( isset($item['@type']) && $item['@type'] !== 'FAQPage' ) {
              return $item['@type'];
            }
          }
        }
        
        // Handle single object
        if( isset($json_data['@type']) && $json_data['@type'] !== 'FAQPage' ) {
          return $json_data['@type'];
        }
      }
    } catch( Exception $e ) {
      // If JSON parsing fails, return null
      return null;
    }
    
    return null;
  }

  public static function post_data( $post, $type = 'WebPage' ){
    $data = array();

    // Multilang: in `meta` translation mode the source $post carries the
    // default-language title/content/excerpt but the request may be on a
    // /de/ URL. Overlay returns a clone with translated fields and the
    // original ID intact, so the meta lookup below still finds SEO fields.
    if ( function_exists( 'wellweb_seo_multilang_overlay_post' ) ) {
      $post = wellweb_seo_multilang_overlay_post( $post );
    }

    $meta = wellweb_seoheader_get_meta( $post, 'wellweb-seo-fields', true );
    
    // First, try to get @type from the page's saved schema
    $chatgpt_type = self::extract_type_from_chatgpt_schema( $post );
    if( $chatgpt_type ) {
      $type = $chatgpt_type;
    } else if( isset($meta['og:type']) ) {
      // Fallback to og:type mapping if the saved schema names no type
      switch( $meta['og:type'] ) {
        case "article":         $type = "Article"; break;
        case "profile":         $type = "Person"; break;
        case "website":         $type = "WebPage"; break;
        case "book":            $type = "Book"; break;
        case "video":           $type = "Movie"; break;
        case "video.movie":     $type = "Movie"; break;
        case "video.actor":     $type = "Person"; break;
        case "music":           $type = "MusicComposition"; break;
        case "music.song":      $type = "MusicRecording"; break;
        case "music.album":     $type = "MusicComposition"; break;
        case "music.playlist":  $type = "MusicPlaylist"; break;
      }
    }

    // No type from anywhere used to print `"@type": ""`, which is not a type.
    // A shop product is a Product; everything else is a page.
    if( empty( $type ) ) {
      $type = ( $post instanceof WP_Post && $post->post_type === 'product' ) ? 'Product' : 'WebPage';
    }

    $data['@type'] = $type;

    if( $type === 'Product' && $post instanceof WP_Post ) {
      $data['@id'] = get_permalink( $post ) . '#product';
      $data['url'] = get_permalink( $post );
    }

    // Add inLanguage only for CreativeWork types (WebPage, Article, FAQPage, etc.)
    $creative_work_types = array('WebPage', 'Article', 'BlogPosting', 'NewsArticle', 'FAQPage', 'Book', 'Movie', 'MusicComposition', 'MusicRecording', 'MusicPlaylist');
    if( in_array($type, $creative_work_types) ) {
      // Multilang: when active, prefer the locale of the current request
      // language over the document's lang attribute — they can disagree
      // briefly during template setup.
      $page_lang = self::page_language();
      if ( $page_lang ) {
        $data['inLanguage'] = $page_lang;
      }
    }

    // Name fallback prefers the overlaid post's title directly (the helper
    // re-fetches by ID, which would re-fetch the *source* title in meta mode).
    if ( ! empty( $meta['title'] ) ) {
      $data['name'] = ( (array) $meta['title'] )[0];
    } elseif ( $post instanceof WP_Post && ! empty( $post->post_title ) ) {
      $data['name'] = $post->post_title;
    } else {
      $data['name'] = wellweb_seoheader_get_object_title( $post );
    }
    
    // Add CreativeWork-specific properties only for appropriate types
    $creative_work_types = array('WebPage', 'Article', 'BlogPosting', 'NewsArticle', 'FAQPage', 'Book', 'Movie', 'MusicComposition', 'MusicRecording', 'MusicPlaylist');
    if( in_array($type, $creative_work_types) ) {
      
      $author = $post->post_author ? get_userdata( $post->post_author ) : null;
      switch( $type ) {
        case "WebPage": 
          $author_field = 'creator';
          break;
          
        default: 
          $author_field = 'author';
      }

      if( $author ) {
        $data[ $author_field ] = array(
          '@type' => "Person",
          "name" => $author->display_name
        );
        
        $url = get_author_posts_url( $author->ID );
        if( $url ) {
          $data[ $author_field ]['url'] = $url;
        }
        
        $description = get_user_meta( $author->ID, 'description', true );
        if( $description ) {
          $data[ $author_field ]['description'] = $description;
        }
      }    
      
      $GMT = new DateTimeZone( 'GMT' );
      if( $post->post_date_gmt ) {
        $published = DateTime::createFromFormat( 'Y-m-d H:i:s', $post->post_date_gmt, $GMT );
        $data['datePublished'] = $published->format('c');
      }

      if( $post->post_modified_gmt ) {
        $modified = DateTime::createFromFormat( 'Y-m-d H:i:s', $post->post_modified_gmt, $GMT );
        $data['dateModified'] = $modified->format('c');
      }
    }
    
    

    // Add text/description properties based on schema type
    $meta_description    = !empty($meta['description'])     ? ( (array) $meta['description'] )[0] : trim( wp_strip_all_tags( get_the_excerpt($post) ) );
    $meta_og_description = !empty($meta['og:description'])  ? ( (array) $meta['og:description'] )[0] : $meta_description; 
    
    // For CreativeWork types, use 'text' property
    if( in_array($type, $creative_work_types) ) {
      $data['text'] = $meta_og_description;
    } 
    // For Service, Product, Organization types, use 'description' property
    else {
      $data['description'] = $meta_og_description;
    }  


    $sizes = get_intermediate_image_sizes();
    $images = array();
    $imageUrls = array();

    if( $post instanceof WP_Post && has_post_thumbnail( $post ) ) {
      $thumbnail_ID = get_post_thumbnail_id( $post );
      $thumbnail_url = wp_get_attachment_image_url( $thumbnail_ID );

      list( $src, $width, $height ) = wp_get_attachment_image_src( $thumbnail_ID, 'full' );
      
      $image = array('@type' => 'ImageObject');

      if( $thumbnail_url != $src ) {
        $image['thumbnail'] = $thumbnail_url;
      }
      
      $image['contentUrl'] = $src;
      $image['url'] = $src;
      $image['width'] = $width;
      $image['height'] = $height;

      $images[] = $image;
      $imageUrls[] = $src;
    }


    if( !empty($meta['og:image'])) {
      foreach( (array) $meta['og:image'] as $url ) {
        if( in_array( $url, $imageUrls ) ) {
          continue;
        }

        $imageUrls[] = $url;
        $images[] = array('@type' => 'ImageObject', 'contentUrl' => $url, 'url' => $url );
      }
    }

    if( !empty($meta['og:image:url'])) {
      foreach( (array) $meta['og:image:url'] as $url ) {
        if( in_array( $url, $imageUrls ) ) {
          continue;
        }

        $imageUrls[] = $url;
        $images[] = array('@type' => 'ImageObject', 'contentUrl' => $url, 'url' => $url );
      }
    }
       


    if( count($images) ) {
      $data['thumbnailUrl'] = !empty( $images[0]['thumbnail'] ) ? $images[0]['thumbnail'] : $images[0]['contentUrl'];
      $data['image'] = $images;
    }


    return $data;
  } // post_data


  public function save_meta( $post_id, $post, $update ) {
    // check if this is a revision
    if ( $parent_id = wp_is_post_revision( $post_id ) ) {
      return;
    }

    // fix for quick edit - skip if our hidden field is not present
    if( empty($_POST['seo-headers-hidden']) ) {
      return;
    }

    // Verify nonce for security (uses same nonce as metabox-headers.php)
    if( !isset($_POST['wellweb_seo_headers_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wellweb_seo_headers_nonce'] ) ), 'wellweb_seo_headers_save' ) ) {
      return;
    }

    // Check user capability
    if( !current_user_can( 'edit_post', $post_id ) ) {
      return;
    }

    $mode = isset($_POST[ self::VAR_MODE ]) ? sanitize_text_field( wp_unslash( $_POST[ self::VAR_MODE ] ) ) : '';
    $data = isset($_POST[ self::VAR_DATA ]) ? sanitize_text_field( wp_unslash( $_POST[ self::VAR_DATA ] ) ) : '';
    $schema = isset($_POST[ self::VAR_SCHEMA ]) ? wp_kses_post( wp_unslash( $_POST[ self::VAR_SCHEMA ] ) ) : '';

    // update_post_meta() unslashes what it is given; the values above are
    // already unslashed, so they are slashed back to keep any backslash.
    update_post_meta( $post_id, self::VAR_MODE, wp_slash( $mode ) );
    update_post_meta( $post_id, self::VAR_DATA, wp_slash( $data ) );
    update_post_meta( $post_id, self::VAR_SCHEMA, wp_slash( $schema ) );
  } //


  public function save_taxonomy_meta( $term_id, $term_taxonomy_id, $args = [] ) {
    // fix for quick edit - skip if our hidden field is not present
    if( empty($_POST['seo-headers-hidden']) )
      return;

    // Verify nonce for security
    if( !isset($_POST['wellweb_seo_headers_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wellweb_seo_headers_nonce'] ) ), 'wellweb_seo_headers_save' ) )
      return;

    // Check user capability
    if( !current_user_can( 'manage_categories' ) )
      return;

    $mode = isset($_POST[ self::VAR_MODE ]) ? sanitize_text_field( wp_unslash( $_POST[ self::VAR_MODE ] ) ) : '';
    $data = isset($_POST[ self::VAR_DATA ]) ? sanitize_text_field( wp_unslash( $_POST[ self::VAR_DATA ] ) ) : '';
    $schema = isset($_POST[ self::VAR_SCHEMA ]) ? wp_kses_post( wp_unslash( $_POST[ self::VAR_SCHEMA ] ) ) : '';

    update_term_meta( $term_id, self::VAR_MODE, wp_slash( $mode ) );
    update_term_meta( $term_id, self::VAR_DATA, wp_slash( $data ) );
    update_term_meta( $term_id, self::VAR_SCHEMA, wp_slash( $schema ) );
  }

}

WellWebJsonLd::init();