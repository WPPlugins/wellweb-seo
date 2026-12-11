<?php
/**
 * Not-Found Cron
 *
 * Daily prune of old `new`-status log rows so a long-running site doesn't
 * grow the not-found table without bound. `ignored` and `redirected` rows
 * are never auto-pruned — those reflect explicit user decisions and stay
 * forever.
 */

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

class WellWeb_SEO_NotFound_Cron {

  const HOOK = 'wellweb_seo_not_found_prune';

  public static function init() {
    add_action( 'init', array( __CLASS__, 'maybe_schedule' ) );
    add_action( self::HOOK, array( __CLASS__, 'run' ) );
  }

  public static function maybe_schedule() {
    if ( ! wp_next_scheduled( self::HOOK ) ) {
      wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
    }
  }

  public static function run() {
    $settings = wellweb_seo_not_found_get_settings();
    if ( ! $settings['enabled'] ) {
      return;
    }
    WellWeb_SEO_NotFound_Manager::prune_old( $settings['retention_days'] );
  }

  public static function unschedule() {
    $ts = wp_next_scheduled( self::HOOK );
    if ( $ts ) {
      wp_unschedule_event( $ts, self::HOOK );
    }
  }
}
