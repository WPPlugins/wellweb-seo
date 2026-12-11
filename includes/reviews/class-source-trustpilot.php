<?php
/**
 * Trustpilot Business Profile source.
 * https://documentation-apidocumentation.trustpilot.com/business-units-api
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WellWeb_Reviews_Source_Trustpilot extends WellWeb_Reviews_Source {

  public function slug() {
    return 'trustpilot';
  }

  public function fetch() {
    $config           = (array) get_option( 'wellweb-seo-reviews', array() );
    $business_unit_id = !empty($config['trustpilot_business_unit_id']) ? trim( $config['trustpilot_business_unit_id'] ) : '';
    $api_key          = wellweb_seo_get_api_key( 'wellweb-seo-trustpilot-api-key' );

    if ( empty($business_unit_id) || empty($api_key) ) {
      return null;
    }

    $url = 'https://api.trustpilot.com/v1/business-units/' . rawurlencode( $business_unit_id );

    $response = wp_remote_get( $url, array(
      'headers' => array( 'apikey' => $api_key ),
      'timeout' => 15,
    ) );

    if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
      return null;
    }

    $body = json_decode( wp_remote_retrieve_body( $response ), true );
    $score = isset($body['score']['trustScore']) ? (float) $body['score']['trustScore'] : null;
    if ( $score === null ) {
      return null;
    }

    return array(
      'rating' => $score,
      'count'  => isset($body['numberOfReviews']['total']) ? (int) $body['numberOfReviews']['total'] : 0,
      'best'   => 5,
      'worst'  => 1,
      'source' => 'trustpilot',
    );
  }
}
