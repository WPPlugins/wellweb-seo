<?php
/**
 * Not-Found Manager
 *
 * Owns the wp_wellweb_seo_not_found table — creation, schema migrations, and
 * the static query helpers used by the logger and (in later phases) the UI.
 * Mirrors the pSEO Manager pattern: singleton, DB version constant, dbDelta
 * on admin_init when the stored version trails the constant.
 */

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

// Every query below is a direct query against wp_wellweb_seo_not_found, a table
// this plugin creates and owns. There is no core API for it — no WP_Query, no
// options, no meta — so "use a core function instead" has no answer here, and a
// disable for the whole file is honest where twelve identical inline
// annotations would just be noise.
//
// Caching is deliberately absent too. This is a 404 log: the admin list must
// show the hits that arrived a second ago, the writes are counter increments
// that a cache layer would only make stale, and the reads are one per admin
// page view. Persistent caching here would trade correctness for nothing.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

// In every query of this class the table name is self::table_name(): the
// site's table prefix plus a constant, never input. Every value is bound
// through a placeholder, and an `IN ({$placeholders})` list is a run of %d,
// one per id bound in the same call. The sniffs below cannot tell an
// interpolated table name from interpolated input.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
class WellWeb_SEO_NotFound_Manager {

  /**
   * 1.0.0 — initial schema (Phase 1 of the 404 listener plan)
   * 1.1.0 — adds caught_count column (Phase 3 — track how many hits each
   *         redirect-from-log entry has caught since creation)
   * 1.2.0 — adds classification column ('worth' | 'probe')
   * 1.3.0 — no schema change; re-runs the classifier over existing rows after
   *         it learned plugin/theme/core directory scans
   */
  const DB_VERSION        = '1.3.0';
  const DB_VERSION_OPTION = 'wellweb_seo_not_found_db_version';

  private static $instance = null;

  public static function get_instance() {
    if ( null === self::$instance ) {
      self::$instance = new self();
    }
    return self::$instance;
  }

  public function init() {
    add_action( 'admin_init', array( $this, 'maybe_create_tables' ) );
  }

  public static function table_name() {
    global $wpdb;
    return $wpdb->prefix . 'wellweb_seo_not_found';
  }

  public function maybe_create_tables() {
    $installed = get_option( self::DB_VERSION_OPTION, '0' );
    if ( version_compare( $installed, self::DB_VERSION, '<' ) ) {
      $this->create_tables();
      update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
    }
  }

  public function create_tables() {
    global $wpdb;

    $charset_collate = $wpdb->get_charset_collate();
    $table           = self::table_name();

    // request_hash is md5(request_path) — the UNIQUE key. The path itself is
    // VARCHAR(2048) so it can hold realistic URLs without being indexable
    // directly (utf8mb4 index limits). status is 'new' | 'ignored' |
    // 'redirected'. last_ua_bucket is 'bot' | 'browser' — we never store the
    // raw UA string.
    $sql = "CREATE TABLE {$table} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      request_hash CHAR(32) NOT NULL,
      request_path VARCHAR(2048) NOT NULL,
      hit_count INT UNSIGNED NOT NULL DEFAULT 1,
      first_seen DATETIME NOT NULL,
      last_seen DATETIME NOT NULL,
      last_referrer VARCHAR(2048) DEFAULT '',
      last_ua_bucket VARCHAR(20) DEFAULT 'browser',
      status VARCHAR(20) NOT NULL DEFAULT 'new',
      classification VARCHAR(10) NOT NULL DEFAULT 'worth',
      redirect_to VARCHAR(2048) DEFAULT NULL,
      resolved_at DATETIME DEFAULT NULL,
      caught_count INT UNSIGNED NOT NULL DEFAULT 0,
      PRIMARY KEY  (id),
      UNIQUE KEY request_hash (request_hash),
      KEY last_seen (last_seen),
      KEY status (status),
      KEY classification (classification)
    ) {$charset_collate};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );

    // Rows logged before 1.2.0 default to 'worth'; run them through the real
    // classifier once so the first screen after the upgrade tells the truth.
    // The log is bounded (retention prunes it), so a one-time pass is cheap.
    if ( function_exists( 'wellweb_seo_not_found_classify' ) ) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time schema migration.
      $rows = $wpdb->get_results( "SELECT id, request_path, last_referrer FROM {$table}" );
      foreach ( (array) $rows as $row ) {
        $class = wellweb_seo_not_found_classify( (string) $row->request_path, (string) $row->last_referrer );
        if ( 'worth' !== $class ) {
          // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- same migration.
          $wpdb->update( $table, array( 'classification' => $class ), array( 'id' => (int) $row->id ), array( '%s' ), array( '%d' ) );
        }
      }
    }
  }

  /**
   * Upsert a 404 hit. INSERT on first sighting, increment hit_count + refresh
   * last_seen / last_referrer / last_ua_bucket on subsequent sightings of the
   * same request_hash.
   *
   * Returns true on success, false on DB failure.
   */
  public static function record_hit( $request_path, $referrer = '', $ua_bucket = 'browser' ) {
    global $wpdb;

    $request_path = (string) $request_path;
    if ( $request_path === '' ) {
      return false;
    }

    // The table is made on the first admin page load. A 404 that arrives
    // before that (a plugin activated from WP-CLI, say) makes it here, instead
    // of failing the insert with a database error. One cheap option read on a
    // request that is already a 404.
    if ( version_compare( (string) get_option( self::DB_VERSION_OPTION, '0' ), self::DB_VERSION, '<' ) ) {
      self::get_instance()->maybe_create_tables();
    }

    $hash = md5( $request_path );
    $now  = current_time( 'mysql' );
    $tbl  = self::table_name();

    $classification = function_exists( 'wellweb_seo_not_found_classify' )
      ? wellweb_seo_not_found_classify( $request_path, (string) $referrer )
      : 'worth';

    return false !== $wpdb->query( $wpdb->prepare(
      "INSERT INTO {$tbl}
        (request_hash, request_path, hit_count, first_seen, last_seen, last_referrer, last_ua_bucket, status, classification)
       VALUES (%s, %s, 1, %s, %s, %s, %s, 'new', %s)
       ON DUPLICATE KEY UPDATE
        hit_count = hit_count + 1,
        last_seen = VALUES(last_seen),
        last_referrer = VALUES(last_referrer),
        last_ua_bucket = VALUES(last_ua_bucket),
        classification = VALUES(classification)",
      $hash,
      $request_path,
      $now,
      $now,
      (string) $referrer,
      (string) $ua_bucket,
      $classification
    ) );
  }

  // ───────────────────────────────────────────────────────────────────────────
  // Query helpers (Phase 2 — read-only admin UI)
  // ───────────────────────────────────────────────────────────────────────────

  /**
   * Paginated list with filters.
   *
   * @param array $args {
   *   @type string $status     'new' | 'ignored' | 'redirected' | 'all'   (default 'new')
   *   @type string $classification 'worth' | 'probe' | 'all'              (default 'all')
   *   @type string $range      '24h' | '7d' | '30d' | 'all'               (default 'all')
   *   @type bool   $has_referrer Only rows with a non-empty referrer.     (default false)
   *   @type string $source     'browser' | 'bot' | 'all'                  (default 'all')
   *   @type string $orderby    'hit_count' | 'last_seen' | 'first_seen'   (default 'hit_count')
   *   @type string $order      'ASC' | 'DESC'                             (default 'DESC')
   *   @type int    $per_page                                              (default 50)
   *   @type int    $paged      1-indexed                                  (default 1)
   * }
   * @return array { rows: array<object>, total: int }
   */
  public static function query_list( $args = array() ) {
    global $wpdb;

    $defaults = array(
      'status'         => 'new',
      'classification' => 'all',
      'range'          => 'all',
      'has_referrer' => false,
      'source'       => 'all',
      'orderby'      => 'hit_count',
      'order'        => 'DESC',
      'per_page'     => 50,
      'paged'        => 1,
    );
    $args = wp_parse_args( $args, $defaults );

    $tbl     = self::table_name();
    $where   = array( '1=1' );
    $prepare = array();

    if ( in_array( $args['status'], array( 'new', 'ignored', 'redirected' ), true ) ) {
      $where[] = 'status = %s';
      $prepare[] = $args['status'];
    }

    if ( in_array( $args['classification'], array( 'worth', 'probe' ), true ) ) {
      $where[] = 'classification = %s';
      $prepare[] = $args['classification'];
    }

    $cutoff = self::range_to_cutoff( $args['range'] );
    if ( $cutoff !== null ) {
      $where[] = 'last_seen >= %s';
      $prepare[] = $cutoff;
    }

    if ( ! empty( $args['has_referrer'] ) ) {
      $where[] = "last_referrer <> ''";
    }

    if ( in_array( $args['source'], array( 'browser', 'bot' ), true ) ) {
      $where[] = 'last_ua_bucket = %s';
      $prepare[] = $args['source'];
    }

    $orderby_whitelist = array( 'hit_count', 'last_seen', 'first_seen', 'caught_count' );
    $orderby = in_array( $args['orderby'], $orderby_whitelist, true ) ? $args['orderby'] : 'hit_count';
    $order   = strtoupper( $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';

    $per_page = max( 1, min( 200, (int) $args['per_page'] ) );
    $paged    = max( 1, (int) $args['paged'] );
    $offset   = ( $paged - 1 ) * $per_page;

    $where_sql = implode( ' AND ', $where );

    $count_sql = "SELECT COUNT(*) FROM {$tbl} WHERE {$where_sql}";
    $rows_sql  = "SELECT * FROM {$tbl} WHERE {$where_sql} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d";

    // Both statements are safe, and the sniff cannot see why: $tbl comes from
    // self::table_name(), every caller-supplied value is bound through a %s/%d
    // placeholder in $prepare, $orderby is checked against $orderby_whitelist
    // and $order collapses to the literal 'ASC' or 'DESC'. $where is seeded
    // with '1=1', so $where_sql is never empty and the else branch below
    // contains no interpolated input at all. Assembling the statement in a
    // variable is what defeats the taint analysis, not a missing escape.
    if ( ! empty( $prepare ) ) {
      // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared -- see above; values are bound via $prepare.
      $total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $prepare ) );
      $prepare_rows = array_merge( $prepare, array( $per_page, $offset ) );
      // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared -- see above; values are bound via $prepare_rows.
      $rows  = $wpdb->get_results( $wpdb->prepare( $rows_sql, $prepare_rows ) );
    } else {
      // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared -- see above; this branch interpolates no input.
      $total = (int) $wpdb->get_var( $count_sql );
      // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared -- see above; only %d placeholders remain.
      $rows  = $wpdb->get_results( $wpdb->prepare( $rows_sql, $per_page, $offset ) );
    }

    return array(
      'rows'  => is_array( $rows ) ? $rows : array(),
      'total' => $total,
    );
  }

  /**
   * How many unresolved rows in each classification — the probes line and the
   * Home coverage row read this. One indexed aggregate.
   *
   * @return array{worth:int,probe:int}
   */
  public static function count_new_by_classification() {
    global $wpdb;
    $tbl = self::table_name();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is a class constant; status and classification are indexed.
    $rows = $wpdb->get_results( "SELECT classification, COUNT(*) AS n FROM {$tbl} WHERE status = 'new' GROUP BY classification" );
    $out  = array( 'worth' => 0, 'probe' => 0 );
    foreach ( (array) $rows as $row ) {
      if ( isset( $out[ $row->classification ] ) ) {
        $out[ $row->classification ] = (int) $row->n;
      } else {
        // Pre-1.2.0 rows carry the default; they count as worth fixing.
        $out['worth'] += (int) $row->n;
      }
    }
    return $out;
  }

  public static function get_by_id( $id ) {
    global $wpdb;
    $tbl = self::table_name();
    return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d", (int) $id ) );
  }

  public static function get_by_hash( $hash ) {
    global $wpdb;
    $tbl = self::table_name();
    return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE request_hash = %s", (string) $hash ) );
  }

  public static function update_status( $id, $status, $redirect_to = null ) {
    global $wpdb;
    if ( ! in_array( $status, array( 'new', 'ignored', 'redirected' ), true ) ) {
      return false;
    }
    $data = array(
      'status'      => $status,
      'resolved_at' => ( $status === 'new' ) ? null : current_time( 'mysql' ),
    );
    if ( $status === 'redirected' && $redirect_to !== null ) {
      $data['redirect_to'] = (string) $redirect_to;
    }
    if ( $status === 'new' ) {
      $data['redirect_to'] = null;
    }
    return false !== $wpdb->update( self::table_name(), $data, array( 'id' => (int) $id ) );
  }

  /**
   * Rows by id, keyed by id. Used to re-check an AI report against the log as
   * it is now — anything resolved since the report ran drops out.
   *
   * @param int[] $ids
   * @return array<int,object>
   */
  public static function get_many( $ids ) {
    global $wpdb;
    $ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
    if ( empty( $ids ) ) {
      return array();
    }
    $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
    $tbl  = self::table_name();
    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id IN ({$placeholders})", $ids ) );
    $out  = array();
    foreach ( (array) $rows as $row ) {
      $out[ (int) $row->id ] = $row;
    }
    return $out;
  }

  /**
   * Mark many rows ignored in one statement. Only rows still 'new' move — a
   * row redirected in another tab keeps its redirect.
   *
   * @return int Rows changed.
   */
  public static function ignore_many( $ids ) {
    global $wpdb;
    $ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
    if ( empty( $ids ) ) {
      return 0;
    }
    $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
    $tbl  = self::table_name();
    $args = array_merge( array( current_time( 'mysql' ) ), $ids );
    return (int) $wpdb->query( $wpdb->prepare(
      "UPDATE {$tbl} SET status = 'ignored', resolved_at = %s WHERE status = 'new' AND id IN ({$placeholders})",
      $args
    ) );
  }

  /**
   * Ids of 'new' rows whose path matches the ignore globs. An ignore pattern
   * only stops future logging; this is how it also clears what is already
   * there. The log is bounded by retention, so a PHP-side scan is cheap.
   *
   * @param string $patterns_text Newline-separated globs.
   * @return int[]
   */
  public static function ids_matching_patterns( $patterns_text ) {
    global $wpdb;
    if ( trim( (string) $patterns_text ) === '' ) {
      return array();
    }
    $tbl  = self::table_name();
    $rows = $wpdb->get_results( "SELECT id, request_path FROM {$tbl} WHERE status = 'new'" );
    $ids  = array();
    foreach ( (array) $rows as $row ) {
      if ( wellweb_seo_not_found_path_matches_ignore( (string) $row->request_path, $patterns_text ) ) {
        $ids[] = (int) $row->id;
      }
    }
    return $ids;
  }

  public static function delete_row( $id ) {
    global $wpdb;
    return false !== $wpdb->delete( self::table_name(), array( 'id' => (int) $id ), array( '%d' ) );
  }

  public static function delete_many( $ids ) {
    global $wpdb;
    $ids = array_filter( array_map( 'intval', (array) $ids ) );
    if ( empty( $ids ) ) {
      return 0;
    }
    $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
    $tbl = self::table_name();
    return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$tbl} WHERE id IN ({$placeholders})", $ids ) );
  }

  // ───────────────────────────────────────────────────────────────────────────
  // Phase 3 — catch-count tracking
  // ───────────────────────────────────────────────────────────────────────────

  /**
   * Bump caught_count for the log row matching this path hash. Called from
   * the redirect handler when a static redirect actually fires, so the user
   * can see "this redirect has caught N 404s since you created it".
   */
  public static function increment_caught( $request_path ) {
    global $wpdb;
    $request_path = (string) $request_path;
    if ( $request_path === '' ) {
      return false;
    }
    $tbl  = self::table_name();
    // Rows are logged without a trailing slash since 2.33.5; ones logged
    // before that may have it, and the rule may be written either way.
    $bare = strlen( $request_path ) > 1 ? '/' . trim( $request_path, '/' ) : $request_path;
    return false !== $wpdb->query( $wpdb->prepare(
      "UPDATE {$tbl} SET caught_count = caught_count + 1 WHERE request_hash IN ( %s, %s, %s )",
      md5( $request_path ),
      md5( $bare ),
      md5( $bare . '/' )
    ) );
  }

  // ───────────────────────────────────────────────────────────────────────────
  // Phase 4 — retention prune
  // ───────────────────────────────────────────────────────────────────────────

  /**
   * Delete rows where status='new' and last_seen is older than $days days.
   * Ignored and redirected rows are never auto-pruned — the user's review
   * decisions are sacred.
   */
  public static function prune_old( $days ) {
    global $wpdb;
    $days = max( 1, (int) $days );
    $cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
    $tbl = self::table_name();
    return (int) $wpdb->query( $wpdb->prepare(
      "DELETE FROM {$tbl} WHERE status = 'new' AND last_seen < %s",
      $cutoff
    ) );
  }

  /**
   * Translate a UI range token to a MySQL DATETIME cutoff, or null for 'all'.
   */
  private static function range_to_cutoff( $range ) {
    switch ( $range ) {
      case '24h': $seconds = DAY_IN_SECONDS;          break;
      case '7d':  $seconds = 7  * DAY_IN_SECONDS;     break;
      case '30d': $seconds = 30 * DAY_IN_SECONDS;     break;
      default:    return null;
    }
    return gmdate( 'Y-m-d H:i:s', time() - $seconds );
  }
}
