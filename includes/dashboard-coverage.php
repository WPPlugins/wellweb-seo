<?php
/**
 * Coverage counts — the data behind Home's worklist.
 *
 * A handful of rows, each a real count against a real denominator, and one
 * headline percentage. Every figure here comes from the database (Rule 4 of
 * docs/plans/the-redesign.md): a count of rows, never a model's opinion.
 *
 * ── The headline ─────────────────────────────────────────────────────────────
 *
 * The headline is the average of the jobs' own percentages, so every job
 * weighs the same and one huge job (a media library) cannot speak for the
 * whole site.
 *
 *   - Binary rows (sitemap) enter as 0% or 100%.
 *   - Unhandled 404s NEVER enter: the row has no denominator — there is no
 *     "total 404s a site should have". It renders as an alarm instead.
 *   - Rows marked `automatic` never enter either. A page with no title or
 *     schema of its own still prints the automatic one, so "not written by
 *     hand" is a fact to show, not a problem to count.
 *   - Only jobs this site has a tool for are rows at all, so its score is
 *     never dragged down by work it cannot do.
 *
 * ── Every query is bounded ───────────────────────────────────────────────────
 *
 * Home loads on every visit to the plugin, so each count is one aggregate over
 * an indexed key (meta_key, post_type), cached in a transient for 15 minutes
 * and deleted early when the underlying data changes. A stale count with fresh
 * styling would break Rule 4 as surely as a made-up one.
 *
 * ── Counting inside a serialized array ───────────────────────────────────────
 *
 * The SEO fields live in ONE serialized meta value (`wellweb-seo-fields`), so
 * "has a title" is a LIKE against the serialization. The write paths store a
 * field either as array-of-one (`"title";a:1:{i:0;s:8:"…"}`, the metabox and
 * bulk sweeps) or as a bare string (`"chatgpt_schema";s:123:"…"`, the hidden
 * schema input), so both shapes are matched, and the empty forms of both are
 * excluded. tests/run-coverage-tests.php holds these patterns against values
 * produced by the real write paths.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// The counts below interpolate two things into their SQL, and neither is
// input: `{$placeholders}`, a run of %s with one post type bound for each, and
// `{$condition}`, a fragment wellweb_seo_coverage_field_sql() has already
// passed through $wpdb->prepare(). The sniffs cannot see either fact, and they
// miscount the placeholders for the same reason.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

/**
 * The post types whose published items form the denominators.
 *
 * The same set the metabox honours: the `wellweb-seo-post-types` option when
 * it names any, otherwise posts and pages.
 *
 * @return string[]
 */
function wellweb_seo_coverage_post_types() {
    $active = json_decode( (string) get_option( 'wellweb-seo-post-types', '[]' ), true );
    if ( is_array( $active ) && $active ) {
        return array_values( array_map( 'sanitize_key', $active ) );
    }
    return array( 'post', 'page' );
}

/**
 * The LIKE patterns that mean "this field holds a non-empty value" inside the
 * serialized `wellweb-seo-fields` meta.
 *
 * Exposed as data so the tests can hold the patterns against real serialized
 * values instead of trusting the SQL by eye.
 *
 * @param string $field Field key inside the array, e.g. 'title'.
 * @return array{set:string[],empty:string[]} Wildcarded LIKE patterns: the
 *         field is counted when any `set` pattern matches and no `empty` one does.
 */
function wellweb_seo_coverage_field_patterns( $field ) {
    $f = '"' . $field . '";';
    return array(
        // Written as array-of-one by the metabox and the bulk sweeps, or as a
        // bare string by scalar form inputs.
        'set'   => array( '%' . $f . 'a:1:{i:0;s:%', '%' . $f . 's:%' ),
        'empty' => array( '%' . $f . 'a:1:{i:0;s:0:%', '%' . $f . 's:0:%', '%' . $f . 'a:0:%' ),
    );
}

/**
 * The SQL boolean for one field, built from the patterns above.
 *
 * @param string $field
 * @return string SQL fragment against pm.meta_value (patterns embedded via esc_like → literal).
 */
function wellweb_seo_coverage_field_sql( $field ) {
    global $wpdb;
    $p = wellweb_seo_coverage_field_patterns( $field );

    // Array shape set-and-not-empty, OR string shape set-and-not-empty. The
    // two shapes are tested separately: a bare-string schema must not be
    // discounted because the ARRAY empty-pattern happens not to match it.
    return $wpdb->prepare(
        '( ( pm.meta_value LIKE %s AND pm.meta_value NOT LIKE %s )'
        . ' OR ( pm.meta_value LIKE %s AND pm.meta_value NOT LIKE %s AND pm.meta_value NOT LIKE %s ) )',
        $p['set'][0],
        $p['empty'][0],
        $p['set'][1],
        $p['empty'][1],
        $p['set'][0] // the string-shape test must not double-count the array shape
    );
}

/**
 * Count published posts (managed types) where $field is non-empty.
 *
 * @param string $field
 * @return int
 */
function wellweb_seo_coverage_count_field( $field ) {
    global $wpdb;

    $types        = wellweb_seo_coverage_post_types();
    $placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
    $condition    = wellweb_seo_coverage_field_sql( $field );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $condition is prepared above, $placeholders is %s repetition; aggregate over indexed keys, cached by the caller.
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(DISTINCT p.ID)
           FROM {$wpdb->posts} p
           JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
          WHERE p.post_status = 'publish'
            AND p.post_type IN ({$placeholders})
            AND {$condition}",
        array_merge( array( 'wellweb-seo-fields' ), $types )
    ) );
}

/**
 * All published posts of the managed types — the denominator for three rows.
 *
 * @return int
 */
function wellweb_seo_coverage_published_total() {
    global $wpdb;

    $types        = wellweb_seo_coverage_post_types();
    $placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is %s repetition; cached by the caller.
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders})",
        $types
    ) );
}

/**
 * Image alt-text coverage: images with a non-empty alt ÷ all image attachments.
 *
 * @return array{done:int,total:int}
 */
function wellweb_seo_coverage_count_alts() {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one aggregate over post_type + an indexed meta key, cached by the caller.
    $row = $wpdb->get_row( $wpdb->prepare(
        "SELECT COUNT(*) AS total,
                SUM( CASE WHEN pm.meta_value IS NOT NULL AND pm.meta_value != '' THEN 1 ELSE 0 END ) AS done
           FROM {$wpdb->posts} p
           LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
          WHERE p.post_type = 'attachment'
            AND p.post_status != 'trash'
            AND p.post_mime_type LIKE %s",
        '_wp_attachment_image_alt',
        'image/%'
    ), ARRAY_A );

    return array(
        'done'  => $row ? (int) $row['done'] : 0,
        'total' => $row ? (int) $row['total'] : 0,
    );
}

/**
 * Published posts scanned AND scoring at or above the threshold.
 *
 * The denominator is PUBLISHED pages, not scanned ones — dividing by scanned
 * would let a three-page scan read 100% while sixty pages sit unexamined,
 * which is a number that has stopped describing the site.
 *
 * @return int
 */
function wellweb_seo_coverage_count_quality() {
    global $wpdb;

    $types        = wellweb_seo_coverage_post_types();
    $placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is %s repetition; aggregate over an indexed key, cached by the caller.
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(DISTINCT p.ID)
           FROM {$wpdb->posts} p
           JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
          WHERE p.post_status = 'publish'
            AND p.post_type IN ({$placeholders})
            AND CAST(pm.meta_value AS DECIMAL(5,1)) >= %d",
        array_merge( array( '_wellweb_seo_score' ), $types, array( 75 ) )
    ) );
}

/**
 * The rows, cached.
 *
 * Each row: {
 *   id, label, done, total,
 *   pooled     bool — enters the headline
 *   automatic  bool — what is not done is covered automatically, so the row
 *                     is information and never a job (optional; pooled false)
 *   attention  bool — renders as an alarm (▲), sorted up
 *   action_url, action_label
 * }
 *
 * An add-on may add rows or point a row at its own tool through the
 * `wellweb_seo_coverage_rows` filter.
 *
 * The 404 row's `total` is 0 by construction (no denominator exists); its
 * `done` carries the count. It is never pooled.
 *
 * @param bool $force Skip the transient. The tests use this; screens never should.
 * @return array<int,array<string,mixed>>
 */
function wellweb_seo_coverage_rows( $force = false ) {
    if ( ! $force ) {
        $cached = get_transient( 'wellweb_seo_coverage' );
        if ( is_array( $cached ) ) {
            return $cached;
        }
    }

    $published = wellweb_seo_coverage_published_total();
    $alts      = wellweb_seo_coverage_count_alts();

    $rows = array(
        array(
            'id'           => 'meta',
            'label'        => __( 'Titles & descriptions', 'wellweb-seo' ),
            'done'         => min( wellweb_seo_coverage_count_field( 'title' ), $published ),
            'total'        => $published,
            // A page without a title of its own still prints one, from the
            // title formula. So this is a count worth showing and not a job:
            // it stays out of the headline.
            'automatic'    => true,
            'pooled'       => false,
            'attention'    => false,
            'action_url'   => admin_url( 'edit.php?post_type=page' ),
            'action_label' => __( 'Open pages', 'wellweb-seo' ),
        ),
        array(
            'id'           => 'schema',
            'label'        => __( 'JSON-LD schema', 'wellweb-seo' ),
            'done'         => min( wellweb_seo_coverage_count_field( 'chatgpt_schema' ), $published ),
            'total'        => $published,
            // The same: automatic schema prints where none was written. A
            // tool that writes schema may turn this into a job (see the
            // `wellweb_seo_coverage_rows` filter).
            'automatic'    => true,
            'pooled'       => false,
            'attention'    => false,
            // Schema is written per page, in the SEO box.
            'action_url'   => admin_url( 'edit.php?post_type=page' ),
            'action_label' => __( 'Open pages', 'wellweb-seo' ),
        ),
        array(
            'id'           => 'alt',
            'label'        => __( 'Image alt text', 'wellweb-seo' ),
            'done'         => min( $alts['done'], $alts['total'] ),
            'total'        => $alts['total'],
            'pooled'       => true,
            'attention'    => false,
            'action_url'   => admin_url( 'admin.php?page=wellweb-seo-bulk&tab=alt' ),
            'action_label' => __( 'Write alt text', 'wellweb-seo' ),
        ),
    );

    // 404s: an alarm, not progress. `total` 0 marks "no denominator" and the
    // headline pool skips it by construction. Null from the counter means the
    // module is off — no row at all, because "not watching" must not render
    // as "nothing broken".
    $not_found = function_exists( 'wellweb_seo_dashboard_not_found_count' )
        ? wellweb_seo_dashboard_not_found_count()
        : null;
    if ( $not_found !== null ) {
        $rows[] = array(
            'id'           => 'not_found',
            'label'        => __( 'Unhandled 404s', 'wellweb-seo' ),
            'done'         => (int) $not_found,
            'total'        => 0,
            'pooled'       => false,
            'attention'    => $not_found > 0,
            'action_url'   => admin_url( 'admin.php?page=wellweb-seo-redirects&tab=not-found' ),
            'action_label' => __( 'Review', 'wellweb-seo' ),
        );
    }

    $sitemap = get_option( 'wellweb-seo-sitemap', null );
    $sitemap_on = is_array( $sitemap )
        ? ! empty( $sitemap['state'] )
        : true; // never saved = the default, which is on
    $rows[] = array(
        'id'           => 'sitemap',
        'label'        => __( 'Sitemap', 'wellweb-seo' ),
        'done'         => $sitemap_on ? 1 : 0,
        'total'        => 1,
        'pooled'       => true,
        'attention'    => false,
        'action_url'   => admin_url( 'admin.php?page=wellweb-seo-sitemap' ),
        'action_label' => __( 'Turn on', 'wellweb-seo' ),
    );

    /** This filter is documented in includes/hooks.php */
    $rows = (array) apply_filters( 'wellweb_seo_coverage_rows', $rows );

    set_transient( 'wellweb_seo_coverage', $rows, 15 * MINUTE_IN_SECONDS );

    return $rows;
}

/**
 * The headline: the average of the pooled jobs' own percentages.
 *
 * Every job weighs the same. Pooling raw counts (what this did before) let
 * one large job speak for the whole site: a media library of 2,000 images
 * made a new site read "3% ready" whatever else was true of it.
 *
 * @param array<int,array<string,mixed>> $rows From wellweb_seo_coverage_rows().
 * @return array{done:int,total:int,jobs:int,percent:int|null} done/total are
 *         the summed counts, kept for the explanation under the headline.
 *         percent is null when nothing is poolable — a brand-new site with no
 *         content is "nothing to do yet", not 0% or 100%.
 */
function wellweb_seo_coverage_headline( $rows ) {
    $done   = 0;
    $total  = 0;
    $shares = array();

    foreach ( $rows as $row ) {
        if ( empty( $row['pooled'] ) || (int) $row['total'] <= 0 ) {
            continue;
        }
        $row_done = min( (int) $row['done'], (int) $row['total'] );
        $done    += $row_done;
        $total   += (int) $row['total'];
        $shares[] = $row_done / (int) $row['total'];
    }

    return array(
        'done'    => $done,
        'total'   => $total,
        'jobs'    => count( $shares ),
        'percent' => $shares ? (int) round( 100 * array_sum( $shares ) / count( $shares ) ) : null,
    );
}

/**
 * Throw the cache away. Cheap, and called from every write path that can move
 * a count — a stale figure here is a fact that has stopped being one.
 */
function wellweb_seo_coverage_bust() {
    delete_transient( 'wellweb_seo_coverage' );
}

// Posts appearing, disappearing, or changing status move three denominators.
add_action( 'save_post', 'wellweb_seo_coverage_bust' );
add_action( 'deleted_post', 'wellweb_seo_coverage_bust' );

// The three metas whose values ARE the numerators.
add_action( 'added_post_meta', 'wellweb_seo_coverage_bust_meta', 10, 3 );
add_action( 'updated_post_meta', 'wellweb_seo_coverage_bust_meta', 10, 4 );
add_action( 'deleted_post_meta', 'wellweb_seo_coverage_bust_meta', 10, 3 );
function wellweb_seo_coverage_bust_meta( $meta_id, $post_id = 0, $meta_key = '', $meta_value = null ) {
    // updated_post_meta passes ($meta_id, $post_id, $meta_key, $value);
    // added/deleted pass the key third as well.
    if ( in_array( (string) $meta_key, array( 'wellweb-seo-fields', '_wp_attachment_image_alt', '_wellweb_seo_score' ), true ) ) {
        wellweb_seo_coverage_bust();
    }
}

// A finished scan rewrites scores wholesale; a sitemap toggle flips a row; the
// managed-types option moves every denominator.
add_action( 'update_option_wellweb_seo_scan_state', 'wellweb_seo_coverage_bust' );
add_action( 'update_option_wellweb-seo-sitemap', 'wellweb_seo_coverage_bust' );
add_action( 'update_option_wellweb-seo-post-types', 'wellweb_seo_coverage_bust' );
