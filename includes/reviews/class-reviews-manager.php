<?php
/**
 * Reviews module manager.
 *
 * Pulls aggregate rating + review count from one of: google, yelp, trustpilot, manual.
 * The result is cached and refreshed once a day by WP-Cron; a page view only
 * ever reads the cache. Cleared on settings save.
 * The cached aggregate is rendered into Organization/Person aggregateRating
 * by includes/json-ld.php via wellweb_seo_get_reviews_aggregate().
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// functions.php provides wellweb_seo_get_api_key / wellweb_seo_sanitize_api_key
include_once __DIR__ . '/../functions.php';

require_once __DIR__ . '/class-source.php';
require_once __DIR__ . '/class-source-google.php';
require_once __DIR__ . '/class-source-yelp.php';
require_once __DIR__ . '/class-source-trustpilot.php';

class WellWeb_Reviews_Manager {

  const TRANSIENT = 'wellweb_seo_reviews_aggregate';
  const CRON_HOOK = 'wellweb_seo_reviews_refresh';

  /** Set while a refresh is queued or the service is failing. */
  const WAIT_TRANSIENT = 'wellweb_seo_reviews_wait';

  /** A rating older than this is refreshed in the background. */
  const FRESH_FOR = DAY_IN_SECONDS;

  /** How long the last known rating keeps printing if refreshes fail. */
  const KEEP_FOR = WEEK_IN_SECONDS;

  public static function init() {
    static $instance;
    if ( !$instance ) {
      $instance = new self();
    }
    return $instance;
  }

  private function __construct() {
    add_action( 'admin_init', array( $this, 'register_settings' ) );
    add_action( self::CRON_HOOK, array( $this, 'refresh' ) );

    // Scheduling runs every cron_schedules filter on the site, and some of
    // them translate their labels. Before init that is too early.
    add_action( 'init', array( $this, 'schedule' ) );

    add_action( 'wp_ajax_wellweb_seo_reviews_refresh', array( $this, 'ajax_refresh' ) );
  }

  public function schedule() {
    if ( !wp_next_scheduled( self::CRON_HOOK ) ) {
      wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
    }
  }

  public function register_settings() {
    register_setting( 'wellweb-seo-settings', 'wellweb-seo-reviews', array(
      'type'              => 'array',
      'sanitize_callback' => array( $this, 'sanitize_config' ),
      'default'           => array(),
    ) );

    register_setting( 'wellweb-seo-settings', 'wellweb-seo-google-places-api-key', array(
      'type'              => 'string',
      'sanitize_callback' => 'wellweb_seo_sanitize_api_key',
    ) );
    register_setting( 'wellweb-seo-settings', 'wellweb-seo-yelp-api-key', array(
      'type'              => 'string',
      'sanitize_callback' => 'wellweb_seo_sanitize_api_key',
    ) );
    register_setting( 'wellweb-seo-settings', 'wellweb-seo-trustpilot-api-key', array(
      'type'              => 'string',
      'sanitize_callback' => 'wellweb_seo_sanitize_api_key',
    ) );

    // Allow manual API-key options to be preserved on empty submit
    add_filter( 'pre_update_option', array( $this, 'preserve_api_keys_on_empty' ), 10, 3 );
  }

  public function preserve_api_keys_on_empty( $value, $option, $old_value ) {
    $tracked = array(
      'wellweb-seo-google-places-api-key',
      'wellweb-seo-yelp-api-key',
      'wellweb-seo-trustpilot-api-key',
    );
    if ( in_array( $option, $tracked, true ) && empty( $value ) && !empty( $old_value ) ) {
      return $old_value;
    }
    return $value;
  }

  public function sanitize_config( $input ) {
    if ( !is_array( $input ) ) {
      $input = array();
    }
    $clean = array(
      'enabled'                     => !empty( $input['enabled'] ) ? '1' : '',
      'source'                      => isset( $input['source'] ) ? sanitize_key( $input['source'] ) : 'google',
      'google_place_id'             => isset( $input['google_place_id'] ) ? sanitize_text_field( $input['google_place_id'] ) : '',
      'yelp_business_id'            => isset( $input['yelp_business_id'] ) ? sanitize_text_field( $input['yelp_business_id'] ) : '',
      'trustpilot_business_unit_id' => isset( $input['trustpilot_business_unit_id'] ) ? sanitize_text_field( $input['trustpilot_business_unit_id'] ) : '',
      'manual_rating'               => isset( $input['manual_rating'] ) ? (float) $input['manual_rating'] : 0,
      'manual_count'                => isset( $input['manual_count'] ) ? (int) $input['manual_count'] : 0,
    );

    delete_transient( self::TRANSIENT );
    delete_transient( self::WAIT_TRANSIENT );
    return $clean;
  }

  /**
   * Build a source instance for a slug. Returns null for unknown / manual.
   */
  protected function get_source( $slug ) {
    switch ( $slug ) {
      case 'google':     return new WellWeb_Reviews_Source_Google();
      case 'yelp':       return new WellWeb_Reviews_Source_Yelp();
      case 'trustpilot': return new WellWeb_Reviews_Source_Trustpilot();
    }
    return null;
  }

  /**
   * The rating to print, from the cache only.
   *
   * This runs while a visitor's page is being built, so it never contacts the
   * rating service itself. A missing or day-old value queues a background
   * refresh and the page carries on: with the last known rating if there is
   * one, without a rating if there is not.
   */
  public function get_aggregate() {
    $config = (array) get_option( 'wellweb-seo-reviews', array() );
    if ( empty( $config['enabled'] ) ) {
      return null;
    }

    $source = isset( $config['source'] ) ? $config['source'] : 'google';
    if ( $source === 'manual' ) {
      return $this->manual_aggregate( $config );
    }

    $cached = get_transient( self::TRANSIENT );
    if ( is_array( $cached ) && !empty( $cached['rating'] ) ) {
      $age = time() - ( isset( $cached['fetched_at'] ) ? (int) $cached['fetched_at'] : 0 );
      if ( $age > self::FRESH_FOR ) {
        $this->queue_refresh();
      }
      return $cached;
    }

    $this->queue_refresh();
    return null;
  }

  /** A rating typed in by hand: no service, so nothing to fetch or cache. */
  protected function manual_aggregate( $config ) {
    if ( empty( $config['manual_rating'] ) ) {
      return null;
    }
    return array(
      'rating' => (float) $config['manual_rating'],
      'count'  => isset( $config['manual_count'] ) ? (int) $config['manual_count'] : 0,
      'best'   => 5,
      'worst'  => 1,
      'source' => 'manual',
    );
  }

  /**
   * Ask WP-Cron for a refresh soon, at most once per wait period. The wait
   * also covers a failing service: refresh() extends it, so a wrong key or an
   * outage is retried hourly rather than on every page view.
   */
  protected function queue_refresh() {
    if ( get_transient( self::WAIT_TRANSIENT ) ) {
      return;
    }
    set_transient( self::WAIT_TRANSIENT, 1, 15 * MINUTE_IN_SECONDS );
    wp_schedule_single_event( time(), self::CRON_HOOK );
  }

  /**
   * Fetch from the configured source and update the cache. Runs from WP-Cron
   * and from the Refresh button, never from a page view.
   *
   * A failed fetch leaves the last known rating in place until it expires.
   */
  public function refresh() {
    $config = (array) get_option( 'wellweb-seo-reviews', array() );
    if ( empty( $config['enabled'] ) ) {
      delete_transient( self::TRANSIENT );
      return null;
    }

    $source_slug = isset( $config['source'] ) ? $config['source'] : 'google';
    if ( $source_slug === 'manual' ) {
      return $this->manual_aggregate( $config );
    }

    $source    = $this->get_source( $source_slug );
    $aggregate = $source ? $source->fetch() : null;

    if ( $aggregate ) {
      $aggregate['fetched_at'] = time();
      set_transient( self::TRANSIENT, $aggregate, self::KEEP_FOR );
      delete_transient( self::WAIT_TRANSIENT );
      return $aggregate;
    }

    set_transient( self::WAIT_TRANSIENT, 1, HOUR_IN_SECONDS );
    return null;
  }

  public function ajax_refresh() {
    if ( !current_user_can( 'manage_options' ) ) {
      wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
    }
    if ( !isset( $_POST['nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_general_save' ) ) {
      wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
    }

    $aggregate = $this->refresh();
    if ( !$aggregate ) {
      wp_send_json_error( array( 'message' => 'No rating returned. Check source configuration.' ) );
    }
    wp_send_json_success( $aggregate );
  }
}

WellWeb_Reviews_Manager::init();

/**
 * Read-only accessor used by includes/json-ld.php to attach aggregateRating.
 */
function wellweb_seo_get_reviews_aggregate() {
  return WellWeb_Reviews_Manager::init()->get_aggregate();
}
