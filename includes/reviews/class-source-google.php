<?php
/**
 * Google Places "Place Details" source.
 * Requires a Place ID and an API key with Places API enabled.
 * https://developers.google.com/maps/documentation/places/web-service/details
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WellWeb_Reviews_Source_Google extends WellWeb_Reviews_Source {

  public function slug() {
    return 'google';
  }

  public function fetch() {
    $config   = (array) get_option( 'wellweb-seo-reviews', array() );
    $place_id = !empty($config['google_place_id']) ? trim( $config['google_place_id'] ) : '';
    $api_key  = wellweb_seo_get_api_key( 'wellweb-seo-google-places-api-key' );

    if ( empty($place_id) || empty($api_key) ) {
      return null;
    }

    $url = add_query_arg( array(
      'place_id' => $place_id,
      'fields'   => 'rating,user_ratings_total,name',
      'key'      => $api_key,
    ), 'https://maps.googleapis.com/maps/api/place/details/json' );

    $response = wp_remote_get( $url, array( 'timeout' => 15 ) );
    if ( is_wp_error( $response ) ) {
      return null;
    }
    if ( wp_remote_retrieve_response_code( $response ) !== 200 ) {
      return null;
    }

    $body = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( empty($body['result']) || !isset($body['result']['rating']) ) {
      return null;
    }

    return array(
      'rating' => (float) $body['result']['rating'],
      'count'  => isset($body['result']['user_ratings_total']) ? (int) $body['result']['user_ratings_total'] : 0,
      'best'   => 5,
      'worst'  => 1,
      'source' => 'google',
    );
  }
}
