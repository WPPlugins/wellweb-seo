<?php
/**
 * Yelp Fusion business endpoint.
 * https://docs.developer.yelp.com/reference/v3_business_info
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WellWeb_Reviews_Source_Yelp extends WellWeb_Reviews_Source {

  public function slug() {
    return 'yelp';
  }

  public function fetch() {
    $config      = (array) get_option( 'wellweb-seo-reviews', array() );
    $business_id = !empty($config['yelp_business_id']) ? trim( $config['yelp_business_id'] ) : '';
    $api_key     = wellweb_seo_get_api_key( 'wellweb-seo-yelp-api-key' );

    if ( empty($business_id) || empty($api_key) ) {
      return null;
    }

    $url = 'https://api.yelp.com/v3/businesses/' . rawurlencode( $business_id );

    $response = wp_remote_get( $url, array(
      'headers' => array( 'Authorization' => 'Bearer ' . $api_key ),
      'timeout' => 15,
    ) );

    if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
      return null;
    }

    $body = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( !isset($body['rating']) ) {
      return null;
    }

    return array(
      'rating' => (float) $body['rating'],
      'count'  => isset($body['review_count']) ? (int) $body['review_count'] : 0,
      'best'   => 5,
      'worst'  => 1,
      'source' => 'yelp',
    );
  }
}
