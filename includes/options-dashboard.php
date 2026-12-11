<?php
/**
 * Home — a worklist.
 *
 * One list, two tiers (docs/plans/the-redesign.md §1):
 *
 *   Setup    — binary, disappears when done. "Set your brand name" is finished
 *              or it is not.
 *   Coverage — a fraction, and it stays. "41 of 141 images have alt text" is
 *              the progress tracking, and a healthy site shows its ticked rows
 *              rather than a blank screen that reads as broken.
 *
 * The rules this screen follows:
 *
 *   - One primary action: the top incomplete row's. Not a generic "Scan site".
 *   - Attention items are ROWS, marked and sorted up. A separate panel is how
 *     "Nothing needs attention" came to sit directly above "81 need work".
 *   - Every number is a database count (includes/dashboard-coverage.php), and
 *     the headline explains its own arithmetic in a disclosure, because a
 *     number that cannot be audited by the person reading it is a model output
 *     wearing a fact's clothes.
 *   - Recent changes is one collapsed line. History is reference, not the lead.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const WELLWEB_SEO_DASHBOARD_PAGE_SLUG = 'wellweb-seo-dashboard';

/**
 * Home's primary header button, if a tool has offered one.
 *
 * @return string HTML, or '' when nothing is registered.
 */
function wellweb_seo_home_primary_action_html() {
    /**
     * The primary button in Home's header: { url, label }, or null for none.
     *
     * @param array|null $action
     */
    $action = apply_filters( 'wellweb_seo_home_primary_action', null );
    if ( ! is_array( $action ) || empty( $action['url'] ) || empty( $action['label'] ) ) {
        return '';
    }
    return sprintf(
        '<a class="wpds-btn wpds-btn--sm" href="%s">%s</a>',
        esc_url( $action['url'] ),
        esc_html( $action['label'] )
    );
}

/**
 * Declare the screen to the nav.
 *
 * No `add_submenu_page()` here: includes/admin-nav.php registers every screen,
 * because a section's sidebar entry has to render its first tab and WordPress
 * keys callbacks by parent-plus-slug. This declares which module the Dashboard
 * is and what draws it; the nav does the rest.
 */
add_action( 'admin_menu', 'wellweb_seo_dashboard_register_page', 21 );
function wellweb_seo_dashboard_register_page() {
    wellweb_seo_nav_register( 'dashboard', 'wellweb_seo_dashboard_render_page' );
}

/**
 * How many unresolved 404s have been logged.
 *
 * Returns null when the 404 log is unavailable — the module is switched off, or
 * its table has not been created yet. Null is not zero: "no 404s" and "not
 * watching for 404s" are different states and the row says so by not existing.
 *
 * @return int|null
 */
function wellweb_seo_dashboard_not_found_count() {
    if ( ! class_exists( 'WellWeb_SEO_NotFound_Manager' ) ) {
        return null;
    }

    global $wpdb;
    $table = WellWeb_SEO_NotFound_Manager::table_name();

    // The table is created on activation, but a site upgraded mid-request can
    // reach here before that has happened.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is a class constant, not input; count is cached below.
    $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
    if ( ! $exists ) {
        return null;
    }

    // Cached for five minutes. The number is a prompt to go and look, not a
    // live meter, and an uncached COUNT on every plugin page view is a cost
    // paid by every admin for a figure nobody watches change.
    $cached = get_transient( 'wellweb_seo_dashboard_404_count' );
    if ( $cached !== false ) {
        return (int) $cached;
    }

    // Only rows worth fixing (plan §4): probes are counted on their own line
    // in the log, never as work. The GROUP BY helper tolerates pre-1.2.0 rows.
    if ( method_exists( 'WellWeb_SEO_NotFound_Manager', 'count_new_by_classification' ) ) {
        $count = (int) WellWeb_SEO_NotFound_Manager::count_new_by_classification()['worth'];
    } else {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is a class constant; `status` is indexed.
        $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE status = %s", 'new' ) );
    }

    set_transient( 'wellweb_seo_dashboard_404_count', $count, 5 * MINUTE_IN_SECONDS );

    return $count;
}

/**
 * Site-level conditions that outrank every count, worst first.
 *
 * Each entry is { tone, title, body, action_url, action_label }. These render
 * as the top rows of the worklist — NOT as a separate panel, which is how
 * "Nothing needs attention" once sat above "81 need work".
 *
 * The 404 count used to be an item here; it is a coverage row now
 * (includes/dashboard-coverage.php), so it appears once, with its number.
 *
 * @return array<int,array<string,string>>
 */
function wellweb_seo_dashboard_attention() {
    $items = array();

    // Search engines blocked site-wide. Nothing else on this screen matters if
    // this is true, so it leads.
    if ( ! get_option( 'blog_public' ) ) {
        $items[] = array(
            'tone'         => 'error',
            'title'        => __( 'Search engines are being told not to index this site.', 'wellweb-seo' ),
            'body'         => __( 'WordPress’s “Discourage search engines” setting is on. No amount of SEO work will show up in search results until it is off.', 'wellweb-seo' ),
            'action_url'   => admin_url( 'options-reading.php' ),
            'action_label' => __( 'Reading settings', 'wellweb-seo' ),
        );
    }

    // The plugin switched off entirely, which people do while debugging and
    // then forget. Silent, and indistinguishable from the plugin not working.
    if ( ! get_option( 'wellweb-seo-toggle', true ) ) {
        $items[] = array(
            'tone'         => 'warn',
            'title'        => __( 'Well Web SEO output is switched off.', 'wellweb-seo' ),
            'body'         => __( 'Meta tags, schema, and canonical URLs are not being written to your pages. Settings and data are untouched.', 'wellweb-seo' ),
            'action_url'   => admin_url( 'admin.php?page=wellweb-seo-settings' ),
            'action_label' => __( 'Switch it on', 'wellweb-seo' ),
        );
    }

    /**
     * Filter the attention list.
     *
     * The extension point a module uses to surface something on the landing
     * screen without this file having to know every module exists.
     */
    return apply_filters( 'wellweb_seo_dashboard_attention', $items );
}

/**
 * A coverage row, spoken as a job.
 *
 * The coverage module reports neutral facts ("meta: 16/63"); this turns each
 * into the sentence on the row — imperative while there is work, declarative
 * once there is none. Kept out of the data layer so the counts stay counts.
 *
 * @param array<string,mixed> $row One row from wellweb_seo_coverage_rows().
 * @return array{label:string,hint:string}
 */
function wellweb_seo_dashboard_row_words( $row ) {
    $remaining = max( 0, (int) $row['total'] - (int) $row['done'] );
    $n         = number_format_i18n( $remaining );
    $automatic = ! empty( $row['automatic'] );

    switch ( $row['id'] ) {
        case 'meta':
            if ( ! $remaining ) {
                return array( 'label' => __( 'Every page has a title written for it', 'wellweb-seo' ), 'hint' => '' );
            }
            return $automatic
                ? array(
                    /* translators: %s: number of pages printing the automatic title. */
                    'label' => sprintf( _n( '%s page uses the automatic title and description', '%s pages use the automatic title and description', $remaining, 'wellweb-seo' ), $n ),
                    'hint'  => __( 'Nothing is missing: each one prints a title from your title formula and a description from its excerpt. Write your own for the pages that matter most.', 'wellweb-seo' ),
                )
                /* translators: %s: number of pages without an SEO title or description. */
                : array( 'label' => sprintf( _n( 'Give %s page a title and description', 'Give %s pages a title and description', $remaining, 'wellweb-seo' ), $n ), 'hint' => '' );
        case 'schema':
            if ( $remaining && $automatic ) {
                return array(
                    /* translators: %s: number of pages printing automatic schema. */
                    'label' => sprintf( _n( '%s page uses automatic schema', '%s pages use automatic schema', $remaining, 'wellweb-seo' ), $n ),
                    'hint'  => __( 'Nothing is missing: each one prints schema built from its title, dates and your Brand settings. Add your own in a page’s SEO box when it needs more.', 'wellweb-seo' ),
                );
            }
            return $remaining
                /* translators: %s: number of pages without JSON-LD schema. */
                ? array( 'label' => sprintf( _n( 'Generate schema for %s page', 'Generate schema for %s pages', $remaining, 'wellweb-seo' ), $n ), 'hint' => '' )
                : array( 'label' => __( 'Every page has JSON-LD schema', 'wellweb-seo' ), 'hint' => '' );
        case 'alt':
            return $remaining
                /* translators: %s: number of images without alt text. */
                ? array( 'label' => sprintf( _n( 'Write alt text for %s image', 'Write alt text for %s images', $remaining, 'wellweb-seo' ), $n ), 'hint' => '' )
                : array( 'label' => __( 'Every image has alt text', 'wellweb-seo' ), 'hint' => '' );
        case 'quality':
            return $remaining
                /* translators: %s: number of pages below the content score threshold. */
                ? array( 'label' => sprintf( _n( 'Bring %s page to a content score of 75', 'Bring %s pages to a content score of 75', $remaining, 'wellweb-seo' ), $n ),
                         'hint'  => __( 'Unscanned pages count as not done — scan first, then fix.', 'wellweb-seo' ) )
                : array( 'label' => __( 'Every page scores 75 or better', 'wellweb-seo' ), 'hint' => '' );
        case 'not_found':
            return array(
                /* translators: %s: number of unresolved 404 URLs. */
                'label' => sprintf( _n( '%s URL is returning a 404', '%s URLs are returning 404s', (int) $row['done'], 'wellweb-seo' ), number_format_i18n( (int) $row['done'] ) ),
                'hint'  => __( 'Each one is a visitor or a crawler that found nothing. Redirect the ones that matter.', 'wellweb-seo' ),
            );
        case 'sitemap':
            return $row['done']
                ? array( 'label' => __( 'Sitemap is on', 'wellweb-seo' ), 'hint' => '' )
                : array( 'label' => __( 'Turn the sitemap on', 'wellweb-seo' ), 'hint' => __( 'Search engines find new pages through it.', 'wellweb-seo' ) );
    }

    return array( 'label' => (string) $row['label'], 'hint' => '' );
}

/**
 * The whole worklist, in render order.
 *
 * Attention first (site-level, then the alarm rows), then setup, then the
 * jobs with work left, then the rows that are information and not work, then
 * the done rows — ticked and kept,
 * because removing them is what leaves a healthy site with a blank screen.
 *
 * @return array<int,array<string,mixed>>
 */
function wellweb_seo_dashboard_worklist() {
    $out = array();

    foreach ( wellweb_seo_dashboard_attention() as $item ) {
        $out[] = array(
            'state'        => 'attention',
            'tone'         => $item['tone'],
            'label'        => $item['title'],
            'hint'         => $item['body'],
            'count'        => '',
            'action_url'   => $item['action_url'],
            'action_label' => $item['action_label'],
            'badge'        => '',
        );
    }

    $rows      = function_exists( 'wellweb_seo_coverage_rows' ) ? wellweb_seo_coverage_rows() : array();
    $todo      = array();
    $info      = array();
    $done      = array();

    foreach ( $rows as $row ) {
        // Nothing to count (a site with no images yet) is not a job and not a
        // tick. The 404 row is the exception: it has no total by design.
        if ( (int) $row['total'] <= 0 && 'not_found' !== $row['id'] ) {
            continue;
        }
        $words = wellweb_seo_dashboard_row_words( $row );
        $entry = array(
            'state'        => 'todo',
            'tone'         => '',
            'label'        => $words['label'],
            'hint'         => $words['hint'],
            'count'        => $row['total'] > 1 ? number_format_i18n( $row['done'] ) . ' / ' . number_format_i18n( $row['total'] ) : '',
            'action_url'   => $row['action_url'],
            'action_label' => $row['action_label'],
            'badge'        => '',
        );

        $is_info = ! empty( $row['automatic'] ) && (int) $row['done'] < (int) $row['total'];
        if ( $is_info ) {
            // The number is in the sentence; a "16 / 63" beside it would read
            // as progress on a job, which this row is not.
            $entry['count'] = '';
            $entry['badge'] = __( 'optional', 'wellweb-seo' );
            $info[]         = $entry;
            continue;
        }

        if ( ! empty( $row['attention'] ) ) {
            $entry['state'] = 'attention';
            $entry['tone']  = 'warn';
            $out[]          = $entry;
        } elseif ( (int) $row['total'] > 0 && (int) $row['done'] >= (int) $row['total'] ) {
            $entry['state']        = 'done';
            $entry['action_url']   = '';
            $entry['action_label'] = '';
            $done[]                = $entry;
        } elseif ( 'not_found' === $row['id'] && 0 === (int) $row['done'] ) {
            // Zero unhandled 404s is a done row, not an invisible one: the
            // module is watching and finding nothing, which is worth a tick.
            $entry['state']        = 'done';
            $entry['label']        = __( 'No unhandled 404s', 'wellweb-seo' );
            $entry['hint']         = '';
            $entry['action_url']   = '';
            $entry['action_label'] = '';
            $done[]                = $entry;
        } else {
            $todo[] = $entry;
        }
    }

    // Setup — binary, and it disappears. While any REQUIRED step is missing,
    // every incomplete step shows (the optional ones marked so); once the
    // required ones are done the tier vanishes rather than nagging forever.
    $steps    = function_exists( 'wellweb_seo_setup_checklist' ) ? wellweb_seo_setup_checklist() : array();
    $missing  = 0;
    foreach ( $steps as $step ) {
        if ( ! empty( $step['required'] ) && empty( $step['ok'] ) ) {
            $missing++;
        }
    }
    $setup = array();
    if ( $missing > 0 ) {
        foreach ( $steps as $step ) {
            if ( ! empty( $step['ok'] ) ) {
                continue;
            }
            $setup[] = array(
                'state'        => 'todo',
                'tone'         => '',
                'label'        => $step['label'],
                'hint'         => $step['description'],
                'count'        => '',
                'action_url'   => $step['link'],
                'action_label' => __( 'Set up', 'wellweb-seo' ),
                'badge'        => empty( $step['required'] ) ? __( 'optional', 'wellweb-seo' ) : '',
            );
        }
    }

    // Real jobs first, then the rows that are only worth knowing.
    return array_merge( $out, $setup, $todo, $info, $done );
}

/**
 * Render the screen.
 */
function wellweb_seo_dashboard_render_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to view this page.', 'wellweb-seo' ) );
    }

    // The Undo buttons in Recent changes post to the bulk-undo endpoint; this
    // screen has to carry the script and the nonce or they are furniture.
    wp_enqueue_script(
        'wellweb-seo-dashboard-home',
        plugins_url( 'assets/js/dashboard-home.js', __DIR__ ),
        array(),
        filemtime( plugin_dir_path( __DIR__ ) . 'assets/js/dashboard-home.js' ),
        true
    );
    wp_localize_script( 'wellweb-seo-dashboard-home', 'wellwebSeoHome', array(
        'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
        'nonce'      => wp_create_nonce( 'wellweb_seo_bulk' ),
        'undoneText' => __( 'undone', 'wellweb-seo' ),
        'failedText' => __( 'could not undo', 'wellweb-seo' ),
    ) );

    $health   = wellweb_seo_dashboard_health();
    $worklist = wellweb_seo_dashboard_worklist();
    $rows     = function_exists( 'wellweb_seo_coverage_rows' ) ? wellweb_seo_coverage_rows() : array();
    $headline = function_exists( 'wellweb_seo_coverage_headline' )
        ? wellweb_seo_coverage_headline( $rows )
        : array( 'done' => 0, 'total' => 0, 'jobs' => 0, 'percent' => null );
    $runs     = function_exists( 'wellweb_seo_run_recent' ) ? wellweb_seo_run_recent( 5 ) : array();

    $host = wp_parse_url( home_url(), PHP_URL_HOST );
    $meta = $host ? $host : '';
    if ( $health['scanned_at'] ) {
        $meta .= ' · ' . sprintf(
            /* translators: %s: how long ago the last scan ran, e.g. "2 hours". */
            __( 'last scan %s ago', 'wellweb-seo' ),
            human_time_diff( $health['scanned_at'] )
        );
    } elseif ( wellweb_seo_home_primary_action_html() !== '' ) {
        // Only where something can scan. Without a scanner, "not scanned yet"
        // is a to-do nobody can do.
        $meta .= ' · ' . __( 'not scanned yet', 'wellweb-seo' );
    }

    // "Re-run setup" is here rather than in the list below, because the setup
    // tier hides itself once nothing is missing — and wanting to walk the
    // wizard again is not a thing that only happens while setup is incomplete.
    wellweb_seo_admin_page_open( 'overview', __( 'Well Web SEO', 'wellweb-seo' ), array(
        'meta'  => $meta,
        // Two ghost buttons side by side gave these equal weight, and they are
        // not equal: scanning is the routine act, re-running the wizard is a
        // handful of times in a site's life. So the scan is the primary button
        // and setup steps back to a plain link beside it.
        // The primary button is whatever a scanning tool registers; with none,
        // the header carries the setup link alone.
        'right' => sprintf(
            '<a class="wpds-muted wpds-fs-12 wpds-me-2" href="%s">%s</a>',
            esc_url( admin_url( 'admin.php?page=' . WELLWEB_SEO_WELCOME_SLUG ) ),
            esc_html__( 'Re-run setup', 'wellweb-seo' )
        ) . wellweb_seo_home_primary_action_html(),
    ) );

    $jobs_started = 0;
    $jobs_total   = 0;
    foreach ( $rows as $row ) {
        if ( empty( $row['pooled'] ) || (int) $row['total'] <= 0 ) {
            continue;
        }
        $jobs_total++;
        if ( (int) $row['done'] > 0 ) {
            $jobs_started++;
        }
    }
    ?>
    <section class="wpds-panel wpds-panel--flush">
      <div class="wpds-work-head">
        <?php if ( $headline['percent'] !== null ): ?>
          <div class="wpds-work-head__line">
            <span class="wpds-work-head__pct"><?php echo esc_html( number_format_i18n( $headline['percent'] ) ); ?>%</span>
            <span class="wpds-work-head__word"><?php esc_html_e( 'ready', 'wellweb-seo' ); ?></span>
            <span class="wpds-work-head__sub">
              <?php if ( $health['score'] !== null ) : ?>
                <?php
                /* translators: %s: the average content score. */
                printf( esc_html__( 'Site score %s', 'wellweb-seo' ), esc_html( number_format_i18n( $health['score'] ) ) );
                ?> ·
              <?php endif; ?>
              <?php
              /* translators: 1: jobs with any progress, 2: all jobs. */
              printf( esc_html__( '%1$s of %2$s jobs started', 'wellweb-seo' ), esc_html( number_format_i18n( $jobs_started ) ), esc_html( number_format_i18n( $jobs_total ) ) );
              ?>
            </span>
          </div>
          <div class="wpds-meter">
            <div class="wpds-meter__fill" style="width: <?php echo esc_attr( max( 0, min( 100, (int) $headline['percent'] ) ) ); ?>%;"></div>
          </div>
          <details class="wpds-work-how">
            <summary><?php esc_html_e( 'How this is calculated', 'wellweb-seo' ); ?></summary>
            <p>
              <?php
              printf(
                /* translators: %s: number of jobs counted. */
                esc_html( _n( 'The headline is the progress of the %s job counted below.', 'The headline is the average progress of the %s jobs counted below. Each job weighs the same, however many items it has.', (int) $headline['jobs'], 'wellweb-seo' ) ),
                esc_html( number_format_i18n( (int) $headline['jobs'] ) )
              );
              ?>
            </p>
            <ul>
              <?php foreach ( $rows as $row ) :
                if ( ! empty( $row['automatic'] ) && empty( $row['pooled'] ) ) {
                    $note = __( 'not counted — pages without their own still print the automatic one', 'wellweb-seo' );
                } elseif ( empty( $row['pooled'] ) ) {
                    $note = __( 'not counted — an alarm with a target of zero, not progress', 'wellweb-seo' );
                } else {
                    $note = number_format_i18n( $row['done'] ) . ' / ' . number_format_i18n( $row['total'] );
                }
              ?>
                <li><?php echo esc_html( $row['label'] ); ?> — <?php echo esc_html( $note ); ?></li>
              <?php endforeach; ?>
            </ul>
            <?php if ( in_array( 'quality', wp_list_pluck( $rows, 'id' ), true ) ) : ?>
            <p>
              <?php esc_html_e( 'Content quality counts a page once it has been scanned and scores 75 or better — unscanned pages count as not done.', 'wellweb-seo' ); ?>
            </p>
            <?php endif; ?>
          </details>
        <?php else: ?>
          <div class="wpds-work-head__line">
            <span class="wpds-work-head__word"><?php esc_html_e( 'Nothing to measure yet — publish a page and it will show up here.', 'wellweb-seo' ); ?></span>
          </div>
        <?php endif; ?>
      </div>

      <?php
      $primary_used = false;
      foreach ( $worklist as $item ):
        $is_done  = 'done' === $item['state'];
        $classes  = 'wpds-work';
        if ( $is_done ) {
            $classes .= ' is-done';
        } elseif ( 'attention' === $item['state'] ) {
            $classes .= ' is-attention' . ( 'error' === $item['tone'] ? ' is-attention--error' : '' );
        }
        $is_primary = false;
        if ( ! $primary_used && ! $is_done && $item['action_url'] ) {
            $is_primary   = true;
            $primary_used = true;
        }
      ?>
        <div class="<?php echo esc_attr( $classes ); ?>">
          <span class="wpds-work__mark" aria-hidden="true"><?php
            if ( $is_done ) {
                echo '&#10003;';
            } elseif ( 'attention' === $item['state'] ) {
                echo '!';
            }
          ?></span>
          <div class="wpds-work__body">
            <div class="wpds-work__label">
              <?php echo esc_html( $item['label'] ); ?>
              <?php if ( $item['badge'] ): ?>
                <span class="wpds-badge wpds-badge--ghost"><?php echo esc_html( $item['badge'] ); ?></span>
              <?php endif; ?>
            </div>
            <?php if ( $item['hint'] ): ?>
              <div class="wpds-work__hint"><?php echo esc_html( $item['hint'] ); ?></div>
            <?php endif; ?>
          </div>
          <?php if ( $item['count'] ): ?>
            <span class="wpds-work__count"><?php echo esc_html( $item['count'] ); ?></span>
          <?php endif; ?>
          <?php if ( $item['action_url'] ): ?>
            <a class="wpds-btn <?php echo $is_primary ? '' : 'wpds-btn--secondary '; ?>wpds-btn--sm" href="<?php echo esc_url( $item['action_url'] ); ?>">
              <?php echo esc_html( $item['action_label'] ); ?>
            </a>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </section>

    <!-- ── Recent changes: one line, expandable ─────────────────────────── -->
    <?php if ( ! $runs ): ?>
      <section class="wpds-panel">
        <p class="wpds-work-recent__empty wpds-muted">
          <?php esc_html_e( 'Nothing has been changed in bulk recently.', 'wellweb-seo' ); ?>
        </p>
      </section>
    <?php else: ?>
      <details class="wpds-panel wpds-panel--flush wpds-recent">
        <summary>
          <?php
          printf(
            /* translators: %s: number of bulk runs in the last 7 days. */
            esc_html( _n( 'Recent changes · %s in the last 7 days', 'Recent changes · %s in the last 7 days', count( $runs ), 'wellweb-seo' ) ),
            esc_html( number_format_i18n( count( $runs ) ) )
          );
          ?>
        </summary>
        <?php foreach ( $runs as $run ):
          $started = is_numeric( $run['started_at'] ) ? (int) $run['started_at'] : strtotime( (string) $run['started_at'] );
          $undone  = ! empty( $run['undone_at'] );
        ?>
          <div class="wpds-issue">
            <div class="wpds-issue__body">
              <div class="wpds-issue__title">
                <?php
                printf(
                  /* translators: 1: what was changed, 2: how many items. */
                  esc_html__( '%1$s for %2$s items', 'wellweb-seo' ),
                  esc_html( wellweb_seo_dashboard_run_label( $run['kind'] ) ),
                  '<strong>' . esc_html( number_format_i18n( (int) $run['count'] ) ) . '</strong>'
                );
                ?>
              </div>
              <div class="wpds-issue__hint">
                <?php echo $started ? esc_html( date_i18n( 'M j, H:i', $started ) ) : '—'; ?>
                <?php if ( $undone ): ?> · <?php esc_html_e( 'undone', 'wellweb-seo' ); ?><?php endif; ?>
              </div>
            </div>
            <?php if ( ! $undone ): ?>
              <button type="button" class="wpds-btn wpds-btn--ghost wpds-btn--sm wellweb-undo-run"
                      data-run="<?php echo esc_attr( $run['run_id'] ); ?>">
                <?php esc_html_e( 'Undo', 'wellweb-seo' ); ?>
              </button>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </details>
    <?php endif; ?>

    <?php wellweb_seo_dashboard_render_tools(); ?>

    <?php
    wellweb_seo_admin_page_close();
}

/**
 * Every screen this plugin has, grouped by section, for the "All tools" fold.
 *
 * A map like this lived on Home before and was removed in the redesign
 * (docs/plans/the-redesign.md §12), on the grounds that every screen is now
 * linked from the screen that owns it. That is true and it was not enough:
 * "linked from Settings → Advanced" only helps someone who already knows to
 * look there, and shop owners kept asking where the 404 log or the alt-text
 * sweep had gone. This is the one place that lists them all.
 *
 * Which screens count is wellweb_seo_admin_section_screens()'s decision, not
 * this function's, so the map and the nav cannot disagree about what exists.
 * Two additions on top: the VIEWS inside a screen (the Bulk tabs, the 404 log),
 * because those are the ones people cannot find; and Settings broken into its
 * sections, because nobody looks for "General".
 *
 * @return array<string,array{label:string,tools:array<int,array{label:string,hint:string,url:string,badge:string}>}>
 */
function wellweb_seo_dashboard_tools() {
    // Module labels that name the section they lead ("Traffic", "Content") say
    // nothing in a list already grouped by section.
    // Module labels that name the section they lead ("Traffic") say nothing in
    // a list already grouped by section. An add-on's module may carry its own
    // `tools_label` and `hint`.
    $labels = array(
        'redirects'   => __( 'Redirects', 'wellweb-seo' ),
    );
    $hints = array(
        'bulk'          => __( 'Write missing titles and meta descriptions in bulk.', 'wellweb-seo' ),
        'bulk_alt'      => __( 'Write missing image alt text in bulk.', 'wellweb-seo' ),
        'bulk_audit'    => __( 'Find images with missing or weak alt text.', 'wellweb-seo' ),
        'redirects'     => __( 'Send old or broken URLs somewhere that exists.', 'wellweb-seo' ),
        'not_found'     => __( 'See which URLs visitors hit that do not exist.', 'wellweb-seo' ),
        'sitemap'       => __( 'Choose what goes in the XML sitemap.', 'wellweb-seo' ),
        'tracking'      => __( 'Add analytics or pixel code to the head, body or footer.', 'wellweb-seo' ),
    );

    $entry = function ( $id, $module, $url ) use ( $labels, $hints ) {
        return array(
            'label' => $labels[ $id ] ?? ( $module['tools_label'] ?? $module['label'] ),
            'hint'  => $hints[ $id ] ?? ( $module['hint'] ?? '' ),
            'url'   => $url,
            'badge' => (string) $module['badge'],
            'order' => (int) $module['order'],
        );
    };

    $groups = array();
    foreach ( wellweb_seo_admin_sections() as $key => $meta ) {
        $tools = array();

        foreach ( wellweb_seo_admin_section_screens( $key ) as $id => $module ) {
            if ( $id === 'general' && function_exists( 'wellweb_seo_settings_sections' ) ) {
                foreach ( wellweb_seo_settings_sections() as $anchor => $section ) {
                    $tools[] = array(
                        'label' => $section['label'],
                        'hint'  => wp_strip_all_tags( $section['intro'] ),
                        'url'   => admin_url( 'admin.php?page=' . $module['page'] ) . '#' . $anchor,
                        'badge' => '',
                        'order' => (int) $module['order'],
                    );
                }
                continue;
            }
            $tools[] = $entry( $id, $module, wellweb_seo_admin_screen_url( $module ) );

            // The views of this screen, which section_screens() leaves out as
            // "the same destination" — true of the URL, not of the tool.
            foreach ( wellweb_seo_modules() as $view_id => $view ) {
                if ( $view['page'] !== $module['page'] || empty( $view['args'] ) || ! wellweb_seo_module_is_available( $view_id ) ) {
                    continue;
                }
                $tools[] = $entry( $view_id, $view, wellweb_seo_tab_url( $view ) );
            }
        }

        if ( ! $tools ) {
            continue;
        }
        usort( $tools, function ( $a, $b ) {
            return $a['order'] <=> $b['order'];
        } );
        $groups[ $key ] = array( 'label' => $meta['label'], 'order' => (int) $meta['order'], 'tools' => $tools );
    }

    uasort( $groups, function ( $a, $b ) {
        return $a['order'] <=> $b['order'];
    } );

    return $groups;
}

/**
 * The "All tools" fold at the foot of Home. Collapsed by default: it is a map
 * for when you cannot find something, not the first thing to read.
 */
function wellweb_seo_dashboard_render_tools() {
    $groups = wellweb_seo_dashboard_tools();
    if ( ! $groups ) {
        return;
    }

    $count = 0;
    foreach ( $groups as $group ) {
        $count += count( $group['tools'] );
    }
    ?>
    <details class="wpds-panel wpds-panel--flush wpds-recent wpds-tools" id="all-tools">
      <summary>
        <?php esc_html_e( 'All tools', 'wellweb-seo' ); ?>
        <span class="wpds-panel__meta">
          <?php
          /* translators: %s: number of screens listed. */
          printf( esc_html( _n( '%s screen', '%s screens', $count, 'wellweb-seo' ) ), esc_html( number_format_i18n( $count ) ) );
          ?>
        </span>
      </summary>
      <div class="wpds-tools__grid">
        <?php foreach ( $groups as $group ) : ?>
          <div class="wpds-tools__group">
            <h3 class="wpds-tools__heading"><?php echo esc_html( $group['label'] ); ?></h3>
            <ul class="wpds-tools__list">
              <?php foreach ( $group['tools'] as $tool ) : ?>
                <li>
                  <a href="<?php echo esc_url( $tool['url'] ); ?>"><?php echo esc_html( $tool['label'] ); ?></a>
                  <?php if ( $tool['badge'] !== '' ) : ?>
                    <span class="wpds-badge wpds-badge--ghost"><?php echo esc_html( $tool['badge'] ); ?></span>
                  <?php endif; ?>
                  <?php if ( $tool['hint'] !== '' ) : ?>
                    <div class="wpds-tools__hint"><?php echo esc_html( $tool['hint'] ); ?></div>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endforeach; ?>
      </div>
    </details>
    <?php
}

/**
 * The score and scan-recency read by the header line.
 *
 * `score` is null when the site has never been scanned — which is a different
 * thing from a score of zero, and the header says so rather than showing a
 * confident 0.
 *
 * @return array{score:int|null,delta:int|null,scanned:int,needs_work:int,scanned_at:int}
 */
function wellweb_seo_dashboard_health() {
    $cached = get_transient( 'wellweb_seo_dashboard_health' );
    if ( is_array( $cached ) ) {
        return $cached;
    }

    global $wpdb;

    // One aggregate over an indexed meta_key, not a row fetch. AVG and COUNT
    // in the same statement so this is one query rather than three.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- aggregate over an indexed key; cached below.
    $row = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT COUNT(*) AS scanned,
                    AVG(CAST(meta_value AS DECIMAL(5,1))) AS avg_score,
                    SUM(CASE WHEN CAST(meta_value AS DECIMAL(5,1)) < %d THEN 1 ELSE 0 END) AS needs_work
               FROM {$wpdb->postmeta}
              WHERE meta_key = %s",
            75,
            '_wellweb_seo_score'
        ),
        ARRAY_A
    );

    $scanned = $row ? (int) $row['scanned'] : 0;
    $score   = ( $row && $scanned > 0 && $row['avg_score'] !== null ) ? (int) round( (float) $row['avg_score'] ) : null;

    // The delta compares against the score recorded at the END of the previous
    // scan, not against a rolling average — "up 4 since you last scanned" is a
    // sentence somebody can act on.
    $previous = get_option( 'wellweb-seo-last-score', null );
    $delta    = ( $score !== null && is_numeric( $previous ) ) ? $score - (int) $previous : null;

    // The scan records `finished_at` with current_time( 'mysql' ) — a local
    // datetime STRING. Casting that to an int gives 2026, which as a Unix
    // timestamp is a few minutes past midnight on 1 January 1970, which is why
    // the header read "last scan 57 years ago".
    $state    = get_option( 'wellweb_seo_scan_state', array() );
    $finished = ( is_array( $state ) && ! empty( $state['finished_at'] ) ) ? $state['finished_at'] : '';

    if ( is_numeric( $finished ) ) {
        // Some writers record a real timestamp; both shapes are accepted rather
        // than migrating a value whose only consumer is this line.
        $scanned_at = (int) $finished;
    } elseif ( $finished !== '' ) {
        $scanned_at = (int) get_gmt_from_date( (string) $finished, 'U' );
    } else {
        $scanned_at = 0;
    }

    $health = array(
        'score'      => $score,
        'delta'      => $delta,
        'scanned'    => $scanned,
        'needs_work' => $row ? (int) $row['needs_work'] : 0,
        'scanned_at' => $scanned_at,
    );

    set_transient( 'wellweb_seo_dashboard_health', $health, 5 * MINUTE_IN_SECONDS );

    return $health;
}

/**
 * A human name for a run kind.
 *
 * The stored kinds are internal identifiers, and showing them raw
 * ("meta_formula") on a landing screen is the kind of detail that makes a
 * plugin feel like somebody's build directory.
 *
 * @param string $kind
 * @return string
 */
function wellweb_seo_dashboard_run_label( $kind ) {
    $labels = array(
        'meta_formula' => __( 'Titles from formulas', 'wellweb-seo' ),
        'alt_formula'  => __( 'Image alt from formulas', 'wellweb-seo' ),
    );
    /** This filter is documented in includes/hooks.php */
    $labels = (array) apply_filters( 'wellweb_seo_run_labels', $labels );

    if ( isset( $labels[ $kind ] ) ) {
        return $labels[ $kind ];
    }

    // Applying a preview starts a SECOND run, keyed `<kind>_applied`, so that
    // the write can be undone separately from the dry run that proposed it.
    // Those kinds were never in the table above and fell through to the tidy-up
    // below, which is where "Titles ai applied for 2 items" came from.
    if ( substr( $kind, -8 ) === '_applied' ) {
        $base = substr( $kind, 0, -8 );
        if ( isset( $labels[ $base ] ) ) {
            return sprintf(
                /* translators: %s: what was written, e.g. "Titles from formulas". */
                __( '%s — applied from preview', 'wellweb-seo' ),
                $labels[ $base ]
            );
        }
    }

    // Unknown kinds are tidied rather than hidden: a run that happened should
    // appear in the list even if this table has not learned its name yet.
    return ucfirst( str_replace( array( '_', '-' ), ' ', (string) $kind ) );
}
