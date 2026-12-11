<?php
/**
 * Google Search Console URL Inspection — verdict + issues per post.
 *
 * Companion to schema-validator.php. The validator catches local mistakes
 * before save; this module catches what only Google can tell us:
 *   - Did the rich result eligibility actually pass for this URL?
 *   - Is the page even indexed?
 *
 * Per-post post meta keys:
 *   _wellweb_seo_gsc_verdict             PASS | WARN | FAIL | (unset)
 *   _wellweb_seo_gsc_issues              JSON — array of {code, message, severity, item_type?}
 *   _wellweb_seo_gsc_last_inspected      MySQL datetime
 *   _wellweb_seo_gsc_hash_at_inspection  md5 of chatgpt_schema at time of inspect
 *                                        (drives wellweb_seo_gsc_verdict_authority()
 *                                        — verdicts written before this field
 *                                        existed are treated as drifted)
 *   _wellweb_seo_gsc_enqueued            MySQL datetime  (set when schema is saved)
 *
 * Drain trigger: WP-Cron job `wellweb_seo_gsc_drain` runs every 15 minutes,
 * processes up to 5 enqueued records per pass. Single-flight via transient
 * lock (mirrors bulk-schema-queue.php pattern).
 *
 * Daily quota: option key `wellweb_seo_gsc_quota_{YYYYMMDD}` transient,
 * cap 1800 calls (Google's documented limit is 2000 — we leave 200 headroom).
 *
 * Public AJAX:
 *   wp_ajax_wellweb_seo_gsc_inspect_one  → "Re-inspect now" button
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once __DIR__ . '/google-jwt.php';

const WELLWEB_SEO_GSC_DAILY_LIMIT = 1800;
const WELLWEB_SEO_GSC_DRAIN_HOOK  = 'wellweb_seo_gsc_drain';
const WELLWEB_SEO_GSC_LOCK_KEY    = 'wellweb_seo_gsc_drain_lock';
const WELLWEB_SEO_GSC_BATCH       = 5;

// Verdict strings
const WELLWEB_SEO_GSC_PASS = 'PASS';
const WELLWEB_SEO_GSC_WARN = 'WARN';
const WELLWEB_SEO_GSC_FAIL = 'FAIL';

// How long a GSC verdict is considered authoritative without a re-check, in
// days. After this window, the UI flips to "stale_age" and surfaces a
// Re-inspect nudge while still showing local validator notices at full
// volume. 7 days balances "don't nag" against "don't trust ancient PASS".
const WELLWEB_SEO_GSC_FRESHNESS_DAYS = 7;

// Verdict authority states returned by wellweb_seo_gsc_verdict_authority().
const WELLWEB_SEO_GSC_AUTHORITY_AUTHORITATIVE = 'authoritative';
const WELLWEB_SEO_GSC_AUTHORITY_STALE_AGE     = 'stale_age';
const WELLWEB_SEO_GSC_AUTHORITY_STALE_DRIFT   = 'stale_drift';
const WELLWEB_SEO_GSC_AUTHORITY_UNAVAILABLE   = 'unavailable';


// ─── Cron registration ──────────────────────────────────────────────────────

add_action( 'init', 'wellweb_seo_gsc_schedule_drain' );
function wellweb_seo_gsc_schedule_drain() {
  if ( ! wp_next_scheduled( WELLWEB_SEO_GSC_DRAIN_HOOK ) ) {
    wp_schedule_event( time() + 60, 'wellweb_seo_quarter_hourly', WELLWEB_SEO_GSC_DRAIN_HOOK );
  }
}

add_filter( 'cron_schedules', 'wellweb_seo_gsc_register_schedule' );
function wellweb_seo_gsc_register_schedule( $schedules ) {
  if ( ! isset( $schedules['wellweb_seo_quarter_hourly'] ) ) {
    $schedules['wellweb_seo_quarter_hourly'] = array(
      'interval' => 15 * MINUTE_IN_SECONDS,
      // Any plugin or theme can schedule an event before init, which runs
      // this filter; translating then loads the text domain too early.
      'display'  => did_action( 'init' ) ? __( 'Every 15 minutes (Well Web SEO)', 'wellweb-seo' ) : 'Every 15 minutes (Well Web SEO)',
    );
  }
  return $schedules;
}


// ─── Quota ──────────────────────────────────────────────────────────────────

function wellweb_seo_gsc_quota_key() {
  return 'wellweb_seo_gsc_quota_' . gmdate( 'Ymd' );
}

function wellweb_seo_gsc_quota_used() {
  return (int) get_transient( wellweb_seo_gsc_quota_key() );
}

function wellweb_seo_gsc_quota_remaining() {
  return max( 0, WELLWEB_SEO_GSC_DAILY_LIMIT - wellweb_seo_gsc_quota_used() );
}

function wellweb_seo_gsc_increment_quota() {
  $key = wellweb_seo_gsc_quota_key();
  $used = (int) get_transient( $key );
  set_transient( $key, $used + 1, DAY_IN_SECONDS );
}


// ─── Inspection API call ────────────────────────────────────────────────────

/**
 * Call Google's URL Inspection API. Returns a structured array on success,
 * WP_Error with one of: gsc_not_configured / gsc_property_not_verified /
 * gsc_rate_limited / gsc_http_error.
 */
function wellweb_seo_gsc_inspect_url( $inspection_url, $site_url ) {
  $token = wellweb_seo_get_google_access_token( 'https://www.googleapis.com/auth/webmasters.readonly' );
  if ( is_wp_error( $token ) ) {
    if ( $token->get_error_code() === 'gsc_not_configured' ) {
      return $token;
    }
    return new WP_Error( 'gsc_token_error', $token->get_error_message() );
  }

  // GSC has two property identifier forms and Google treats them as separate
  // permission scopes. Try the cached preference first; on 403, try the other
  // form and cache whichever wins so subsequent calls go straight to it.
  //
  //   'url'       → URL-prefix property, e.g. "https://example.com/"
  //   'sc-domain' → Domain property,    e.g. "sc-domain:example.com"
  $host           = wp_parse_url( $site_url, PHP_URL_HOST );
  $sc_domain_form = $host ? ( 'sc-domain:' . $host ) : '';
  $cached_form    = get_option( 'wellweb_seo_gsc_site_form', '' );

  $forms = array( $site_url );
  if ( $sc_domain_form && $sc_domain_form !== $site_url ) {
    if ( $cached_form === 'sc-domain' ) {
      $forms = array( $sc_domain_form, $site_url );
    } else {
      $forms = array( $site_url, $sc_domain_form );
    }
  }

  $last_response = null;
  $last_payload  = null;
  foreach ( $forms as $form ) {
    $body = wp_json_encode( array(
      'inspectionUrl' => $inspection_url,
      'siteUrl'       => $form,
      'languageCode'  => 'en-US',
    ) );

    $response = wp_remote_post( 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', array(
      'headers' => array(
        'Authorization' => 'Bearer ' . $token,
        'Content-Type'  => 'application/json',
      ),
      'body'    => $body,
      'timeout' => 30,
    ) );

    if ( is_wp_error( $response ) ) {
      return $response;
    }

    $code    = (int) wp_remote_retrieve_response_code( $response );
    $payload = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( $code < 400 ) {
      // Cache the form that worked so we don't double-call next time.
      $resolved = ( $form === $sc_domain_form ) ? 'sc-domain' : 'url';
      if ( $cached_form !== $resolved ) {
        update_option( 'wellweb_seo_gsc_site_form', $resolved, false );
      }
      return $payload ?: array();
    }

    if ( $code === 429 ) {
      return new WP_Error( 'gsc_rate_limited', __( 'Rate-limited by Google.', 'wellweb-seo' ), array( 'retry_after' => 60 ) );
    }

    // 403 → try the alternate form on the next loop iteration. Other 4xx/5xx
    // errors aren't a property-mismatch signal, so don't retry; surface them.
    if ( $code !== 403 ) {
      $msg = isset( $payload['error']['message'] ) ? $payload['error']['message'] : sprintf( 'HTTP %d', $code );
      return new WP_Error( 'gsc_http_error', $msg );
    }

    $last_response = $response;
    $last_payload  = $payload;
  }

  // Both forms 403'd — the SA legitimately isn't authorized on either property
  // type. Surface the API's own message if it gave us one (often more specific
  // than our generic copy).
  $api_msg = isset( $last_payload['error']['message'] ) ? $last_payload['error']['message'] : '';
  $msg     = $api_msg
    /* translators: %s: the error message Search Console returned. */
    ? sprintf( __( 'Search Console rejected the request: %s', 'wellweb-seo' ), $api_msg )
    : __( "Storefront isn't verified in Google Search Console for the connected service account.", 'wellweb-seo' );
  return new WP_Error( 'gsc_property_not_verified', $msg );
}


/**
 * Flatten a URL Inspection response into our verdict + issue list shape.
 */
function wellweb_seo_gsc_derive_verdict( $api ) {
  $issues = array();
  $verdict = WELLWEB_SEO_GSC_PASS;

  // Indexing status
  $coverage = isset( $api['inspectionResult']['indexStatusResult']['coverageState'] )
    ? $api['inspectionResult']['indexStatusResult']['coverageState']
    : '';
  if ( $coverage && (
        stripos( $coverage, 'excluded' ) !== false
     || stripos( $coverage, 'noindex' ) !== false
     || stripos( $coverage, 'not indexed' ) !== false
  ) ) {
    $issues[] = array(
      'code'     => 'URL_NOT_INDEXED',
      'severity' => 'warning',
      /* translators: %s: the coverage state Search Console reports, e.g. "Submitted and indexed". */
      'message'  => sprintf( __( 'Indexing state: %s', 'wellweb-seo' ), $coverage ),
    );
    $verdict = WELLWEB_SEO_GSC_WARN;
  }

  // Rich Results items
  $rich = isset( $api['inspectionResult']['richResultsResult'] ) ? $api['inspectionResult']['richResultsResult'] : array();
  $top_verdict = isset( $rich['verdict'] ) ? $rich['verdict'] : '';
  $detected = isset( $rich['detectedItems'] ) && is_array( $rich['detectedItems'] ) ? $rich['detectedItems'] : array();

  foreach ( $detected as $item ) {
    $type = isset( $item['richResultType'] ) ? $item['richResultType'] : '';
    $items = isset( $item['items'] ) && is_array( $item['items'] ) ? $item['items'] : array();
    foreach ( $items as $entry ) {
      $entry_issues = isset( $entry['issues'] ) && is_array( $entry['issues'] ) ? $entry['issues'] : array();
      foreach ( $entry_issues as $iss ) {
        $sev = isset( $iss['severity'] ) ? strtoupper( $iss['severity'] ) : 'WARNING';
        $issues[] = array(
          'code'      => isset( $iss['issueMessage'] ) ? sanitize_key( substr( $iss['issueMessage'], 0, 60 ) ) : 'GSC_ISSUE',
          'severity'  => $sev === 'ERROR' ? 'critical' : 'warning',
          'message'   => isset( $iss['issueMessage'] ) ? $iss['issueMessage'] : 'Unknown issue',
          'item_type' => $type,
        );
        if ( $sev === 'ERROR' ) {
          $verdict = WELLWEB_SEO_GSC_FAIL;
        } elseif ( $verdict === WELLWEB_SEO_GSC_PASS ) {
          $verdict = WELLWEB_SEO_GSC_WARN;
        }
      }
    }
  }

  if ( $top_verdict === 'FAIL' ) {
    $verdict = WELLWEB_SEO_GSC_FAIL;
  }

  return array( 'verdict' => $verdict, 'issues' => $issues );
}


/**
 * Inspect one post: read its permalink, call GSC, store the verdict.
 * Returns array { ok:bool, verdict?, issues?, error? }.
 */
function wellweb_seo_gsc_inspect_post( $post_id ) {
  $sa = wellweb_seo_get_service_account_json();
  if ( ! $sa ) {
    $synth = array(
      'verdict' => WELLWEB_SEO_GSC_FAIL,
      'issues'  => array( array(
        'code'     => 'GSC_NOT_CONFIGURED',
        'severity' => 'critical',
        'message'  => __( 'Connect Search Console in Settings → Google to see Google’s verdict here.', 'wellweb-seo' ),
      ) ),
    );
    wellweb_seo_gsc_persist( $post_id, $synth );
    return array( 'ok' => false, 'error' => 'gsc_not_configured', 'verdict' => $synth['verdict'], 'issues' => $synth['issues'] );
  }

  if ( wellweb_seo_gsc_quota_remaining() <= 0 ) {
    return array( 'ok' => false, 'error' => 'gsc_quota_exceeded' );
  }

  $url = get_permalink( $post_id );
  if ( ! $url ) {
    return array( 'ok' => false, 'error' => 'no_permalink' );
  }

  $home = trailingslashit( home_url() );
  $api = wellweb_seo_gsc_inspect_url( $url, $home );

  if ( is_wp_error( $api ) ) {
    $code = $api->get_error_code();
    if ( $code === 'gsc_property_not_verified' ) {
      // A service account can sign in to Google (which only needs the Cloud
      // project) yet fail URL Inspection, because Search Console authorises
      // users *separately*. Name the account and the
      // exact place to add it, so the fix is one click in GSC rather than a
      // mystery. See docs/plans/colleague-feedback-v2.17.md (#5).
      $sa_email = ( is_array( $sa ) && ! empty( $sa['client_email'] ) ) ? $sa['client_email'] : '';
      $msg = $sa_email
        ? sprintf(
            /* translators: %s: service account email address. */
            __( "The service account is connected, but page verification doesn't work: %1\$s is not a user in Search Console. In Search Console → Settings → Users and permissions, add %2\$s, then re-inspect.", 'wellweb-seo' ),
            $sa_email,
            $sa_email
          )
        : __( "The service account is connected, but page verification doesn't work: it is not a user in Search Console. Add it under Search Console → Settings → Users and permissions, then re-inspect.", 'wellweb-seo' );
      $synth = array(
        'verdict' => WELLWEB_SEO_GSC_FAIL,
        'issues'  => array( array(
          'code'     => 'GSC_PROPERTY_NOT_VERIFIED',
          'severity' => 'critical',
          'message'  => $msg,
        ) ),
      );
      wellweb_seo_gsc_persist( $post_id, $synth );
      return array( 'ok' => false, 'error' => $code );
    }
    if ( $code === 'gsc_rate_limited' ) {
      // Don't write a verdict; just back off.
      return array( 'ok' => false, 'error' => $code );
    }
    return array( 'ok' => false, 'error' => $code, 'message' => $api->get_error_message() );
  }

  $derived = wellweb_seo_gsc_derive_verdict( $api );
  wellweb_seo_gsc_persist( $post_id, $derived );
  wellweb_seo_gsc_increment_quota();

  return array( 'ok' => true, 'verdict' => $derived['verdict'], 'issues' => $derived['issues'] );
}


function wellweb_seo_gsc_persist( $post_id, $derived ) {
  update_post_meta( $post_id, '_wellweb_seo_gsc_verdict', $derived['verdict'] );
  update_post_meta( $post_id, '_wellweb_seo_gsc_issues', wp_json_encode( $derived['issues'] ) );
  update_post_meta( $post_id, '_wellweb_seo_gsc_last_inspected', current_time( 'mysql' ) );
  // Snapshot the schema hash at inspection time so a later read can detect
  // drift (schema edited since GSC verdict was taken). Without this, a
  // stale "PASS" would silently keep suppressing the local validator
  // notices after the user changes their schema. md5 matches the dismiss-
  // hash scheme used elsewhere in the metabox so the two never disagree.
  $meta = get_post_meta( $post_id, 'wellweb-seo-fields', true );
  $current_schema = ( is_array( $meta ) && ! empty( $meta['chatgpt_schema'] ) ) ? (string) $meta['chatgpt_schema'] : '';
  update_post_meta( $post_id, '_wellweb_seo_gsc_hash_at_inspection', md5( $current_schema ) );
  // Clear the enqueued flag — this record has been processed
  delete_post_meta( $post_id, '_wellweb_seo_gsc_enqueued' );
  // A fresh verdict supersedes any pending "drift just appeared" toast.
  // Without this, a user who Re-inspects before reloading the metabox
  // would still see the stale-drift toast after their fresh PASS arrives.
  delete_transient( 'wellweb_seo_gsc_drift_just_appeared_' . (int) $post_id );
}


// ─── Cron drain ─────────────────────────────────────────────────────────────

add_action( WELLWEB_SEO_GSC_DRAIN_HOOK, 'wellweb_seo_gsc_drain' );
function wellweb_seo_gsc_drain() {
  // Single-flight: mirror bulk-schema-queue's lock pattern
  $lock = get_transient( WELLWEB_SEO_GSC_LOCK_KEY );
  if ( $lock && ( time() - intval( $lock ) ) < 120 ) {
    return;
  }
  set_transient( WELLWEB_SEO_GSC_LOCK_KEY, time(), 120 );

  try {
    $sa = wellweb_seo_get_service_account_json();
    if ( ! $sa ) {
      // Don't churn through the queue when there's no way to call the API.
      // The synthetic GSC_NOT_CONFIGURED issue gets written on inspect_post()
      // anyway when a user clicks "Re-inspect now".
      return;
    }
    if ( wellweb_seo_gsc_quota_remaining() <= 0 ) {
      return;
    }

    $ids = wellweb_seo_gsc_pending_post_ids( WELLWEB_SEO_GSC_BATCH );
    foreach ( $ids as $post_id ) {
      $result = wellweb_seo_gsc_inspect_post( $post_id );
      if ( ! empty( $result['error'] ) && in_array( $result['error'], array( 'gsc_rate_limited', 'gsc_quota_exceeded' ), true ) ) {
        // Stop — try again next tick
        break;
      }
      // Tiny pause between calls to be polite
      usleep( 200 * 1000 );
    }
  } finally {
    delete_transient( WELLWEB_SEO_GSC_LOCK_KEY );
  }
}


/**
 * Find posts that have a chatgpt_schema and either:
 *   (a) have never been inspected, or
 *   (b) were re-enqueued (gscEnqueuedAt newer than gscLastInspected).
 */
function wellweb_seo_gsc_pending_post_ids( $limit ) {
  global $wpdb;
  // Self-join on postmeta ordered by a meta value, to find the next batch to
  // inspect. Expressible in WP_Query only as two meta_query clauses plus a
  // meta ordering that would still hit postmeta twice.
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- queue read; must see the current queue, so caching would defeat it.
  $ids = $wpdb->get_col( $wpdb->prepare(
    "SELECT pm1.post_id
     FROM {$wpdb->postmeta} pm1
     INNER JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id AND pm2.meta_key = 'wellweb-seo-fields'
     WHERE pm1.meta_key = '_wellweb_seo_gsc_enqueued'
       AND pm2.meta_value LIKE %s
     ORDER BY pm1.meta_value ASC
     LIMIT %d",
    '%' . $wpdb->esc_like( 'chatgpt_schema' ) . '%',
    $limit
  ) );
  return array_map( 'intval', (array) $ids );
}


// ─── Helpers for UI ─────────────────────────────────────────────────────────

function wellweb_seo_gsc_get_post_state( $post_id ) {
  return array(
    'verdict'             => get_post_meta( $post_id, '_wellweb_seo_gsc_verdict', true ),
    'issues'              => json_decode( (string) get_post_meta( $post_id, '_wellweb_seo_gsc_issues', true ), true ) ?: array(),
    'last_inspected'      => get_post_meta( $post_id, '_wellweb_seo_gsc_last_inspected', true ),
    'hash_at_inspection'  => get_post_meta( $post_id, '_wellweb_seo_gsc_hash_at_inspection', true ),
    'enqueued'            => get_post_meta( $post_id, '_wellweb_seo_gsc_enqueued', true ),
  );
}


/**
 * How much trust to place in the stored GSC verdict for $post_id.
 *
 *   - 'authoritative' — verdict exists, < WELLWEB_SEO_GSC_FRESHNESS_DAYS old,
 *                       AND the inspected schema hash matches the current
 *                       saved chatgpt_schema hash.
 *   - 'stale_age'     — verdict exists but is older than the freshness window.
 *                       Hash may still match — caller should still surface
 *                       both the verdict and local notices.
 *   - 'stale_drift'   — verdict exists but the schema has been edited since
 *                       inspection (or the verdict was written before the
 *                       hash_at_inspection field existed). Most dangerous
 *                       case to silently trust.
 *   - 'unavailable'   — no verdict on file (not yet inspected, queued, or
 *                       the user hasn't configured GSC).
 *
 * Callers in the metabox UI use this to decide whether Tier B validator
 * notices can be collapsed under a "Google rates this PASS" disclosure.
 * The decision should ONLY collapse on 'authoritative' — anything else
 * means GSC's signal can't be safely substituted for the local check.
 */
function wellweb_seo_gsc_verdict_authority( $post_id ) {
  $state = wellweb_seo_gsc_get_post_state( $post_id );
  if ( empty( $state['verdict'] ) || empty( $state['last_inspected'] ) ) {
    return WELLWEB_SEO_GSC_AUTHORITY_UNAVAILABLE;
  }

  // Drift check first — a fresh-but-wrong verdict is worse than a stale-
  // but-matching one. Legacy verdicts (written before hash_at_inspection
  // existed) have an empty hash and are treated as drifted; the user only
  // needs to click Re-inspect once to migrate them onto the new scheme.
  $meta = get_post_meta( $post_id, 'wellweb-seo-fields', true );
  $current_schema = ( is_array( $meta ) && ! empty( $meta['chatgpt_schema'] ) ) ? (string) $meta['chatgpt_schema'] : '';
  $current_hash = md5( $current_schema );
  if ( empty( $state['hash_at_inspection'] ) || $state['hash_at_inspection'] !== $current_hash ) {
    return WELLWEB_SEO_GSC_AUTHORITY_STALE_DRIFT;
  }

  // Age check — accept anything inside the window. strtotime on the
  // MySQL datetime is in site-local time (current_time('mysql') wrote it),
  // so we compare against time() in the same frame.
  $ts = strtotime( (string) $state['last_inspected'] );
  if ( ! $ts ) {
    // Unparseable timestamp — treat as drift rather than guess.
    return WELLWEB_SEO_GSC_AUTHORITY_STALE_DRIFT;
  }
  $age = time() - $ts;
  if ( $age > WELLWEB_SEO_GSC_FRESHNESS_DAYS * DAY_IN_SECONDS ) {
    return WELLWEB_SEO_GSC_AUTHORITY_STALE_AGE;
  }

  return WELLWEB_SEO_GSC_AUTHORITY_AUTHORITATIVE;
}


function wellweb_seo_gsc_badge_html( $verdict, $enqueued = '' ) {
  if ( ! $verdict ) {
    return $enqueued
      ? wellweb_seo_status_badge( 'queued',  __( 'Queued', 'wellweb-seo' ) )
      : wellweb_seo_status_badge( 'neutral', '—' );
  }
  $map = array(
    WELLWEB_SEO_GSC_PASS => array( 'success', __( 'Pass', 'wellweb-seo' ) ),
    WELLWEB_SEO_GSC_WARN => array( 'warn',    __( 'Warn', 'wellweb-seo' ) ),
    WELLWEB_SEO_GSC_FAIL => array( 'error',   __( 'Fail', 'wellweb-seo' ) ),
  );
  $cfg = isset( $map[ $verdict ] ) ? $map[ $verdict ] : array( 'neutral', $verdict );
  return wellweb_seo_status_badge( $cfg[0], $cfg[1] );
}


// ─── AJAX: Re-inspect now ───────────────────────────────────────────────────

add_action( 'wp_ajax_wellweb_seo_gsc_inspect_one', 'wellweb_seo_gsc_inspect_one_handler' );
function wellweb_seo_gsc_inspect_one_handler() {
  if ( ! current_user_can( 'edit_posts' ) ) {
    wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
  }
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_gsc_inspect' ) ) {
    wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
  }

  $post_id = absint( wp_unslash( $_POST['post_id'] ?? 0 ) );
  if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
    wp_send_json_error( array( 'message' => 'Bad post id' ), 400 );
  }

  $result = wellweb_seo_gsc_inspect_post( $post_id );

  if ( ! empty( $result['error'] ) && $result['error'] === 'gsc_quota_exceeded' ) {
    // Fallback: just re-enqueue
    update_post_meta( $post_id, '_wellweb_seo_gsc_enqueued', current_time( 'mysql' ) );
    wp_send_json_success( array(
      'queued'    => true,
      'card_html' => wellweb_seo_gsc_render_card_html( $post_id ),
    ) );
  }

  $state = wellweb_seo_gsc_get_post_state( $post_id );
  // Bundle the freshly-rendered card HTML so the editor JS can swap the
  // verdict panel in place without making the user reload the post-edit
  // screen. Falls back to an empty string if the metabox render function
  // isn't loaded (cron / WP-CLI context).
  $state['card_html'] = wellweb_seo_gsc_render_card_html( $post_id );
  wp_send_json_success( $state );
}


/**
 * Render the GSC verdict card for a post and return its HTML. Output-
 * buffers the existing wellweb_seo_render_gsc_verdict_card() so the AJAX
 * handler can return one source of truth for the markup. Returns an
 * empty string if the renderer isn't loaded.
 */
function wellweb_seo_gsc_render_card_html( $post_id ) {
  if ( ! function_exists( 'wellweb_seo_render_gsc_verdict_card' ) ) {
    return '';
  }
  $post = get_post( $post_id );
  if ( ! $post ) return '';

  $meta = get_post_meta( $post_id, 'wellweb-seo-fields', true );
  $chatgpt_schema = ( is_array( $meta ) && ! empty( $meta['chatgpt_schema'] ) )
    ? (string) $meta['chatgpt_schema']
    : '';

  ob_start();
  wellweb_seo_render_gsc_verdict_card( $post, (int) $post_id, $chatgpt_schema );
  return (string) ob_get_clean();
}
