<?php
/**
 * 404 Listener — admin UI
 *
 * Renders the "404 Log" subtab on the Redirects page (Phase 2), the inline
 * create-redirect controls (Phase 3), and the settings panel (Phase 4).
 *
 * All AJAX endpoints here verify nonce + manage_options. No public surface.
 */

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

// ─────────────────────────────────────────────────────────────────────────────
// Asset enqueue — only when on the Redirects page with tab=not-found
// ─────────────────────────────────────────────────────────────────────────────

// The functions down to the AJAX handlers read the query string to choose a
// tab, a filter, a sort order and a page number for display. They change
// nothing, so there is no nonce to check.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
add_action( 'admin_enqueue_scripts', 'wellweb_seo_not_found_enqueue' );
function wellweb_seo_not_found_enqueue( $hook ) {
  if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'wellweb-seo-redirects' ) {
    return;
  }
  $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'redirects';
  if ( $tab !== 'not-found' ) {
    return;
  }

  $js_path = plugin_dir_path( __DIR__ ) . 'assets/js/options-not-found.js';
  wp_enqueue_script(
    'wellweb-seo-options-not-found',
    plugins_url( 'assets/js/options-not-found.js', __DIR__ ),
    array( 'jquery' ),
    file_exists( $js_path ) ? filemtime( $js_path ) : WELLWEB_SEO_VERSION,
    true
  );

  wp_add_inline_script(
    'wellweb-seo-options-not-found',
    'const wellwebSeoNotFound = ' . wp_json_encode( array(
      'ajaxUrl' => admin_url( 'admin-ajax.php' ),
      'nonce'   => wp_create_nonce( 'wellweb_seo_not_found' ),
      'i18n'    => array(
        'confirmDelete'    => __( 'Delete this entry permanently?', 'wellweb-seo' ),
        'confirmDeleteN'   => __( 'Delete the selected entries permanently?', 'wellweb-seo' ),
        'missingTarget'    => __( 'Enter a target URL or post ID.', 'wellweb-seo' ),
        'genericError'     => __( 'Something went wrong. Please try again.', 'wellweb-seo' ),
        /* translators: %d: number of 404s this redirect has caught. */
        'caughtTitle'      => __( 'This redirect has caught %d 404s since you created it.', 'wellweb-seo' ),
        /* translators: %d: number of entries changed. */
        'ignoredN'         => __( '%d entries ignored.', 'wellweb-seo' ),
        /* translators: %d: number of redirects created. */
        'redirectedN'      => __( '%d redirects created.', 'wellweb-seo' ),
        'nothingSelected'  => __( 'Nothing selected.', 'wellweb-seo' ),
      ),
    ) ),
    'before'
  );

  /** This action is documented in includes/hooks.php */
  do_action( 'wellweb_seo_not_found_enqueue_scripts' );
}

// ─────────────────────────────────────────────────────────────────────────────
// Render — tab body (called from options-redirect.php when tab=not-found)
// ─────────────────────────────────────────────────────────────────────────────

function wellweb_seo_not_found_render_tab() {
  $settings = wellweb_seo_not_found_get_settings();

  $status  = isset( $_GET['nf_status'] )  ? sanitize_key( wp_unslash( $_GET['nf_status'] ) )  : 'new';
  // Worth-fixing is the default view (docs/plans/the-redesign.md §4): the
  // probes are classified, counted, and one click away — not mixed in.
  $class   = isset( $_GET['nf_class'] ) ? sanitize_key( wp_unslash( $_GET['nf_class'] ) ) : 'worth';
  $class   = in_array( $class, array( 'worth', 'probe', 'all' ), true ) ? $class : 'worth';
  $range   = isset( $_GET['nf_range'] )   ? sanitize_key( wp_unslash( $_GET['nf_range'] ) )   : 'all';
  $hasref  = ! empty( $_GET['nf_hasref'] );
  $source  = isset( $_GET['nf_source'] ) ? sanitize_key( wp_unslash( $_GET['nf_source'] ) ) : 'all';
  $source  = in_array( $source, array( 'browser', 'bot', 'all' ), true ) ? $source : 'all';
  $orderby = isset( $_GET['nf_orderby'] ) ? sanitize_key( wp_unslash( $_GET['nf_orderby'] ) ) : 'hit_count';
  $order   = ( isset( $_GET['nf_order'] ) && sanitize_key( wp_unslash( $_GET['nf_order'] ) ) === 'asc' ) ? 'ASC' : 'DESC';
  $paged   = isset( $_GET['nf_paged'] )   ? max( 1, (int) $_GET['nf_paged'] )   : 1;
  $per     = 50;

  $result = WellWeb_SEO_NotFound_Manager::query_list( array(
    'status'         => $status,
    'classification' => $class,
    'range'          => $range,
    'has_referrer' => $hasref,
    'source'       => $source,
    'orderby'      => $orderby,
    'order'        => $order,
    'per_page'     => $per,
    'paged'        => $paged,
  ) );

  $total       = (int) $result['total'];
  $rows        = $result['rows'];
  $total_pages = max( 1, (int) ceil( $total / $per ) );

  $class_counts = method_exists( 'WellWeb_SEO_NotFound_Manager', 'count_new_by_classification' )
    ? WellWeb_SEO_NotFound_Manager::count_new_by_classification()
    : array( 'worth' => 0, 'probe' => 0 );
  ?>
  <div id="wellweb-seo-not-found" class="wellweb-seo-not-found">

    <?php if ( 'worth' === $class && $class_counts['probe'] > 0 ) : ?>
      <p class="wpds-muted wpds-mt-3">
        <?php
        printf(
          /* translators: %s: how many probe requests are collapsed. */
          esc_html( _n(
            '%s vulnerability probe collapsed — scanners hunting for shells and config files, not visitors.',
            '%s vulnerability probes collapsed — scanners hunting for shells and config files, not visitors.',
            $class_counts['probe'],
            'wellweb-seo'
          ) ),
          esc_html( number_format_i18n( $class_counts['probe'] ) )
        );
        ?>
        <a href="<?php echo esc_url( add_query_arg( array( 'page' => 'wellweb-seo-redirects', 'tab' => 'not-found', 'nf_class' => 'probe' ), admin_url( 'admin.php' ) ) ); ?>">
          <?php esc_html_e( 'View them', 'wellweb-seo' ); ?>
        </a>
      </p>
    <?php elseif ( 'probe' === $class ) : ?>
      <p class="wpds-muted wpds-mt-3">
        <?php esc_html_e( 'Viewing probes. These are classified by path shape — executable extensions, config-file names, traversal — and need no action unless the volume worries you.', 'wellweb-seo' ); ?>
        <a href="<?php echo esc_url( add_query_arg( array( 'page' => 'wellweb-seo-redirects', 'tab' => 'not-found' ), admin_url( 'admin.php' ) ) ); ?>">
          <?php esc_html_e( 'Back to URLs worth fixing', 'wellweb-seo' ); ?>
        </a>
      </p>
    <?php endif; ?>

    <?php
    /** This action is documented in includes/hooks.php */
    do_action( 'wellweb_seo_not_found_before_list', $class );
    ?>

    <form method="get" class="wellweb-seo-not-found-filters wpds-my-4">
      <input type="hidden" name="page" value="wellweb-seo-redirects" />
      <input type="hidden" name="tab"  value="not-found" />
      <input type="hidden" name="nf_class" value="<?php echo esc_attr( $class ); ?>" />

      <label>
        <?php esc_html_e( 'Status', 'wellweb-seo' );?>
        <select name="nf_status">
          <?php foreach ( array(
            'new'        => __( 'New',         'wellweb-seo' ),
            'ignored'    => __( 'Ignored',     'wellweb-seo' ),
            'redirected' => __( 'Redirected',  'wellweb-seo' ),
            'all'        => __( 'All',         'wellweb-seo' ),
          ) as $k => $label ): ?>
            <option value="<?php echo esc_attr( $k );?>" <?php selected( $status, $k );?>><?php echo esc_html( $label );?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="wpds-ms-3">
        <?php esc_html_e( 'Range', 'wellweb-seo' );?>
        <select name="nf_range">
          <?php foreach ( array(
            'all' => __( 'All time', 'wellweb-seo' ),
            '24h' => __( 'Last 24 hours', 'wellweb-seo' ),
            '7d'  => __( 'Last 7 days',  'wellweb-seo' ),
            '30d' => __( 'Last 30 days', 'wellweb-seo' ),
          ) as $k => $label ): ?>
            <option value="<?php echo esc_attr( $k );?>" <?php selected( $range, $k );?>><?php echo esc_html( $label );?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="wpds-ms-3">
        <?php esc_html_e( 'Source', 'wellweb-seo' );?>
        <select name="nf_source">
          <?php foreach ( array(
            'all'     => __( 'All', 'wellweb-seo' ),
            'browser' => __( 'People', 'wellweb-seo' ),
            'bot'     => __( 'Bots', 'wellweb-seo' ),
          ) as $k => $label ): ?>
            <option value="<?php echo esc_attr( $k );?>" <?php selected( $source, $k );?>><?php echo esc_html( $label );?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="wpds-ms-3">
        <input type="checkbox" name="nf_hasref" value="1" <?php checked( $hasref );?> />
        <?php esc_html_e( 'Only entries with a referrer', 'wellweb-seo' );?>
      </label>

      <label class="wpds-ms-3">
        <?php esc_html_e( 'Sort by', 'wellweb-seo' );?>
        <select name="nf_orderby">
          <option value="hit_count"    <?php selected( $orderby, 'hit_count' );?>><?php esc_html_e( 'Hits',         'wellweb-seo' );?></option>
          <option value="last_seen"    <?php selected( $orderby, 'last_seen' );?>><?php esc_html_e( 'Last seen',    'wellweb-seo' );?></option>
          <option value="first_seen"   <?php selected( $orderby, 'first_seen' );?>><?php esc_html_e( 'First seen',   'wellweb-seo' );?></option>
          <option value="caught_count" <?php selected( $orderby, 'caught_count' );?>><?php esc_html_e( 'Caught',     'wellweb-seo' );?></option>
        </select>
      </label>

      <button type="submit" class="wpds-btn wpds-btn--ghost wpds-ms-2"><?php esc_html_e( 'Apply', 'wellweb-seo' );?></button>
    </form>

    <div class="wellweb-seo-not-found-summary wpds-mb-2">
      <strong><?php echo (int) $total;?></strong>
      <?php echo esc_html( _n( 'entry', 'entries', $total, 'wellweb-seo' ) );?>
    </div>

    <div class="wellweb-seo-not-found-bulk wpds-cluster wpds-mb-2">
      <select class="bulk-action">
        <option value=""><?php esc_html_e( 'Bulk actions…', 'wellweb-seo' );?></option>
        <option value="ignore"><?php esc_html_e( 'Ignore selected',  'wellweb-seo' );?></option>
        <option value="delete"><?php esc_html_e( 'Delete selected',  'wellweb-seo' );?></option>
        <option value="redirect"><?php esc_html_e( 'Redirect selected to…', 'wellweb-seo' );?></option>
      </select>
      <input type="text" class="wpds-input bulk-target" placeholder="<?php esc_attr_e( 'Target URL or post ID (for Redirect action)', 'wellweb-seo' );?>" style="display: none;" />
      <select class="wpds-select bulk-code" style="display: none;">
        <option value="301">301</option>
        <option value="302">302</option>
        <option value="307">307</option>
      </select>
      <button type="button" class="wpds-btn wpds-btn--ghost bulk-apply"><?php esc_html_e( 'Apply', 'wellweb-seo' );?></button>
    </div>

    <table class="wp-list-table widefat striped wellweb-seo-not-found-table">
      <thead>
        <tr>
          <td class="check-column"><input type="checkbox" class="select-all" /></td>
          <th><?php esc_html_e( 'Path',     'wellweb-seo' );?></th>
          <th><?php esc_html_e( 'Hits',     'wellweb-seo' );?></th>
          <th><?php esc_html_e( 'Last seen','wellweb-seo' );?></th>
          <th><?php esc_html_e( 'Referrer', 'wellweb-seo' );?></th>
          <th><?php esc_html_e( 'Source',   'wellweb-seo' );?></th>
          <th><?php esc_html_e( 'Status',   'wellweb-seo' );?></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if ( empty( $rows ) ): ?>
          <tr><td colspan="8" class="wellweb-seo-not-found-empty">
            <?php esc_html_e( 'No 404s logged for the selected filters.', 'wellweb-seo' );?>
          </td></tr>
        <?php else:
          foreach ( $rows as $row ):
            wellweb_seo_not_found_render_row( $row );
          endforeach;
        endif; ?>
      </tbody>
    </table>

    <?php if ( $total_pages > 1 ):
      $base = remove_query_arg( 'nf_paged' );
      ?>
      <div class="tablenav wpds-mt-3">
        <div class="tablenav-pages">
          <span class="displaying-num"><?php echo (int) $total;?> <?php esc_html_e( 'items', 'wellweb-seo' );?></span>
          <span class="pagination-links">
            <?php
            for ( $p = 1; $p <= $total_pages; $p++ ) {
              $url = add_query_arg( 'nf_paged', $p, $base );
              if ( $p === $paged ) {
                printf( '<span class="page-numbers current">%d</span> ', (int) $p );
              } else {
                printf( '<a class="page-numbers" href="%s">%d</a> ', esc_url( $url ), (int) $p );
              }
            }
            ?>
          </span>
        </div>
      </div>
    <?php endif; ?>

    <?php
    // Below the list, not above it. These four checkboxes decide what gets
    // logged, which is a decision you make once — while the list is the
    // reason anybody opens this screen. Putting the configuration first made
    // every visit begin by scrolling past it.
    wellweb_seo_not_found_render_settings_panel( $settings );
    ?>

  </div>
  <?php
}

/**
 * Render a single log row. Extracted so AJAX endpoints can return updated
 * row HTML after a state change without duplicating the markup.
 */
function wellweb_seo_not_found_render_row( $row ) {
  $row = (object) $row;
  $id  = (int) $row->id;
  ?>
  <tr data-id="<?php echo (int) $id;?>" data-path="<?php echo esc_attr( $row->request_path );?>" class="nf-row nf-status-<?php echo esc_attr( $row->status );?>">
    <th scope="row" class="check-column">
      <input type="checkbox" class="nf-select" value="<?php echo (int) $id;?>" />
    </th>
    <td class="--path">
      <code><?php echo esc_html( $row->request_path );?></code>
      <?php
      /** This action is documented in includes/hooks.php */
      do_action( 'wellweb_seo_not_found_row_path_after', $row );
      ?>
      <?php if ( $row->status === 'redirected' && ! empty( $row->redirect_to ) ): ?>
        <div class="wpds-mt-1 wpds-fs-12 wpds-text-muted">
          → <?php echo esc_html( $row->redirect_to );?>
          <?php if ( (int) $row->caught_count > 0 ): ?>
            <span class="wpds-badge" title="<?php
            /* translators: %d: number of 404s this redirect has caught. */
            echo esc_attr( sprintf( __( 'This redirect has caught %d 404s since you created it.', 'wellweb-seo' ), (int) $row->caught_count ) );?>">
              <?php
              /* translators: %d: number of 404s this redirect has caught. */
              printf( esc_html__( 'caught %d', 'wellweb-seo' ), (int) $row->caught_count );?>
            </span>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </td>
    <td class="--hits"><strong><?php echo (int) $row->hit_count;?></strong></td>
    <td class="--last-seen"><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row->last_seen ) );?></td>
    <td class="--referrer">
      <?php if ( ! empty( $row->last_referrer ) ): ?>
        <a href="<?php echo esc_url( $row->last_referrer );?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr( $row->last_referrer );?>">
          <?php
          $host = wp_parse_url( $row->last_referrer, PHP_URL_HOST );
          echo esc_html( $host ? $host : $row->last_referrer );
          ?>
        </a>
      <?php else: ?>
        <span class="wpds-text-muted">—</span>
      <?php endif; ?>
    </td>
    <td class="--source">
      <?php
      // A badge rather than an emoji: the list's other columns speak in badges,
      // and 🤖/👤 render as three different pictures across three platforms.
      echo $row->last_ua_bucket === 'bot'
        ? '<span class="wpds-badge wpds-badge--ghost">' . esc_html__( 'Bot', 'wellweb-seo' ) . '</span>'
        : '<span class="wpds-badge wpds-badge--blue">' . esc_html__( 'Person', 'wellweb-seo' ) . '</span>';
      ?>
    </td>
    <td class="--status">
      <?php
      $nf_tones = array(
        'new'        => array( 'warn',    __( 'New', 'wellweb-seo' ) ),
        'redirected' => array( 'success', __( 'Redirected', 'wellweb-seo' ) ),
        'ignored'    => array( 'ghost',   __( 'Ignored', 'wellweb-seo' ) ),
      );
      $nf_tone  = isset( $nf_tones[ $row->status ] ) ? $nf_tones[ $row->status ] : array( 'ghost', ucfirst( $row->status ) );
      $nf_dot   = $nf_tone[0] === 'ghost' ? '' : ' wpds-badge--dot';
      ?>
      <span class="wpds-badge wpds-badge--<?php echo esc_attr( $nf_tone[0] ) . esc_attr( $nf_dot );?>">
        <?php echo esc_html( $nf_tone[1] );?>
      </span>
    </td>
    <td class="--actions wpds-nowrap">
      <?php if ( $row->status === 'new' ): ?>
        <?php
        // `button`, not `button-primary`. One row's Redirect is not the
        // screen's primary action, and a 50-row 404 log rendered 50 filled
        // blue buttons down the right-hand side — a solid stripe of colour
        // that pulled the eye away from the paths, which are the information.
        // Being first in the row is the emphasis a likely action needs.
        ?>
        <button type="button" class="wpds-btn wpds-btn--ghost nf-redirect-toggle"><?php esc_html_e( 'Redirect', 'wellweb-seo' );?></button>
        <button type="button" class="wpds-btn wpds-btn--ghost nf-ignore"><?php esc_html_e( 'Ignore',   'wellweb-seo' );?></button>
      <?php elseif ( $row->status === 'ignored' ): ?>
        <button type="button" class="wpds-btn wpds-btn--ghost nf-unignore"><?php esc_html_e( 'Restore', 'wellweb-seo' );?></button>
      <?php endif; ?>
      <button type="button" class="wpds-btn wpds-btn--danger wpds-btn--sm nf-delete wpds-ms-1"><?php esc_html_e( 'Delete', 'wellweb-seo' );?></button>
    </td>
  </tr>
  <tr class="nf-redirect-form" data-id="<?php echo (int) $id;?>" style="display: none;">
    <td colspan="8" class="wellweb-not-found-detail">
      <strong><?php esc_html_e( 'Redirect', 'wellweb-seo' );?>
        <code><?php echo esc_html( $row->request_path );?></code> →</strong>
      <input type="text" class="wpds-input nf-redirect-target wpds-ms-2" placeholder="<?php esc_attr_e( 'Target URL or post ID', 'wellweb-seo' );?>" />
      <select class="nf-redirect-code">
        <option value="301">301</option>
        <option value="302">302</option>
        <option value="307">307</option>
      </select>
      <button type="button" class="wpds-btn nf-redirect-save"><?php esc_html_e( 'Save redirect', 'wellweb-seo' );?></button>
      <button type="button" class="wpds-btn wpds-btn--ghost nf-redirect-cancel"><?php esc_html_e( 'Cancel', 'wellweb-seo' );?></button>
    </td>
  </tr>
  <?php
}

function wellweb_seo_not_found_render_settings_panel( $settings ) {
  ?>
  <details class="wellweb-seo-not-found-settings" >
    <summary class="wellweb-nf-settings__summary"><?php esc_html_e( 'Capture settings', 'wellweb-seo' );?></summary>
    <div class="wellweb-nf-settings__body wpds-stack wpds-stack--tight wpds-mt-3 wpds-measure">
      <label class="wpds-check">
        <input type="checkbox" class="nf-setting" data-key="enabled" <?php checked( $settings['enabled'] );?> />
        <?php esc_html_e( 'Capture 404s (master switch — turn off to stop logging)', 'wellweb-seo' );?>
      </label>
      <label class="wpds-check">
        <input type="checkbox" class="nf-setting" data-key="filter_bots" <?php checked( $settings['filter_bots'] );?> />
        <?php esc_html_e( 'Filter bots and crawlers', 'wellweb-seo' );?>
      </label>
      <label>
        <?php esc_html_e( 'Retention (days, new entries only — ignored/redirected rows kept forever)', 'wellweb-seo' );?><br>
        <input type="number" class="wpds-input nf-setting wellweb-nf-settings__days" data-key="retention_days" min="1" max="3650" value="<?php echo (int) $settings['retention_days'];?>" />
      </label>
      <label>
        <?php esc_html_e( 'Ignore patterns (one shell glob per line, e.g. /tmp/* or /api/legacy)', 'wellweb-seo' );?><br>
        <textarea class="wpds-textarea wpds-textarea--mono nf-setting" data-key="ignore_patterns" rows="3"><?php echo esc_textarea( $settings['ignore_patterns'] );?></textarea>
      </label>
      <div>
        <button type="button" class="wpds-btn nf-settings-save"><?php esc_html_e( 'Save settings', 'wellweb-seo' );?></button>
        <span class="nf-settings-status wpds-ms-2"></span>
      </div>
    </div>
  </details>
  <?php
}

// ─────────────────────────────────────────────────────────────────────────────
// AJAX handlers
// ─────────────────────────────────────────────────────────────────────────────

// phpcs:enable WordPress.Security.NonceVerification.Recommended

function wellweb_seo_not_found_check_request() {
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_not_found' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }
}

// Every handler below calls wellweb_seo_not_found_check_request() on its first
// line, which verifies the nonce and the capability and ends the request if
// either fails. The sniff cannot follow the call.
// phpcs:disable WordPress.Security.NonceVerification.Missing
add_action( 'wp_ajax_wellweb_not_found_ignore',     'wellweb_not_found_ignore_handler' );
add_action( 'wp_ajax_wellweb_not_found_unignore',   'wellweb_not_found_unignore_handler' );
add_action( 'wp_ajax_wellweb_not_found_delete',     'wellweb_not_found_delete_handler' );
add_action( 'wp_ajax_wellweb_not_found_delete_many','wellweb_not_found_delete_many_handler' );
add_action( 'wp_ajax_wellweb_not_found_redirect',   'wellweb_not_found_redirect_handler' );
add_action( 'wp_ajax_wellweb_not_found_bulk_redirect', 'wellweb_not_found_bulk_redirect_handler' );
add_action( 'wp_ajax_wellweb_not_found_save_settings', 'wellweb_not_found_save_settings_handler' );
add_action( 'wp_ajax_wellweb_not_found_ignore_many',   'wellweb_not_found_ignore_many_handler' );
add_action( 'wp_ajax_wellweb_not_found_redirect_many', 'wellweb_not_found_redirect_many_handler' );
add_action( 'wp_ajax_wellweb_not_found_add_patterns',  'wellweb_not_found_add_patterns_handler' );
add_action( 'wp_ajax_wellweb_not_found_apply_setting', 'wellweb_not_found_apply_setting_handler' );

function wellweb_not_found_ignore_handler() {
  wellweb_seo_not_found_check_request();
  $id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
  if ( ! $id ) {
    wp_send_json_error( array( 'message' => 'Bad id' ), 400 );
  }
  $ok = WellWeb_SEO_NotFound_Manager::update_status( $id, 'ignored' );
  wp_send_json_success( array( 'ok' => (bool) $ok ) );
}

function wellweb_not_found_unignore_handler() {
  wellweb_seo_not_found_check_request();
  $id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
  if ( ! $id ) {
    wp_send_json_error( array( 'message' => 'Bad id' ), 400 );
  }
  $ok = WellWeb_SEO_NotFound_Manager::update_status( $id, 'new' );
  wp_send_json_success( array( 'ok' => (bool) $ok ) );
}

function wellweb_not_found_delete_handler() {
  wellweb_seo_not_found_check_request();
  $id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
  if ( ! $id ) {
    wp_send_json_error( array( 'message' => 'Bad id' ), 400 );
  }
  WellWeb_SEO_NotFound_Manager::delete_row( $id );
  wp_send_json_success( array( 'ok' => true ) );
}

function wellweb_not_found_delete_many_handler() {
  wellweb_seo_not_found_check_request();
  $ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
  $count = WellWeb_SEO_NotFound_Manager::delete_many( $ids );
  wp_send_json_success( array( 'deleted' => $count ) );
}

/**
 * Append a redirect to the existing wellweb-seo-redirects option for ONE
 * log row, then mark the row redirected. The redirect target is whatever
 * the user typed — a URL or a post ID. The existing validation filter on
 * the option normalizes things further.
 */
function wellweb_not_found_redirect_handler() {
  wellweb_seo_not_found_check_request();

  $id     = isset( $_POST['id'] )     ? (int) $_POST['id'] : 0;
  // A URL or a post ID; wellweb_seo_sanitize_redirect_target() keeps digits as
  // digits and cleans anything else as a URL.
  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wellweb_seo_sanitize_redirect_target() is the sanitizer.
  $target = isset( $_POST['target'] ) ? wellweb_seo_sanitize_redirect_target( wp_unslash( $_POST['target'] ) ) : '';
  $code   = isset( $_POST['code'] )   ? (int) $_POST['code'] : 301;

  if ( ! $id || $target === '' ) {
    wp_send_json_error( array( 'message' => __( 'Missing id or target', 'wellweb-seo' ) ), 400 );
  }
  if ( $code < 300 || $code > 399 ) {
    $code = 301;
  }

  $row = WellWeb_SEO_NotFound_Manager::get_by_id( $id );
  if ( ! $row ) {
    wp_send_json_error( array( 'message' => __( 'Entry not found', 'wellweb-seo' ) ), 404 );
  }

  $from = $row->request_path;
  if ( $from === $target ) {
    wp_send_json_error( array( 'message' => __( 'Source and target are identical — would loop.', 'wellweb-seo' ) ), 400 );
  }

  $redirects = (array) get_option( 'wellweb-seo-redirects', array() );
  $redirects[] = array(
    'from'     => $from,
    'to'       => $target,
    'code'     => $code,
    'modified' => current_time( 'mysql' ),
  );
  update_option( 'wellweb-seo-redirects', $redirects );

  WellWeb_SEO_NotFound_Manager::update_status( $id, 'redirected', $target );

  wp_send_json_success( array(
    'ok'    => true,
    'from'  => $from,
    'to'    => $target,
    'code'  => $code,
  ) );
}

function wellweb_not_found_bulk_redirect_handler() {
  wellweb_seo_not_found_check_request();

  $ids    = isset( $_POST['ids'] )    ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) : array();
  // A URL or a post ID; see wellweb_not_found_redirect_handler().
  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wellweb_seo_sanitize_redirect_target() is the sanitizer.
  $target = isset( $_POST['target'] ) ? wellweb_seo_sanitize_redirect_target( wp_unslash( $_POST['target'] ) ) : '';
  $code   = isset( $_POST['code'] )   ? (int) $_POST['code'] : 301;

  if ( empty( $ids ) || $target === '' ) {
    wp_send_json_error( array( 'message' => __( 'Missing ids or target', 'wellweb-seo' ) ), 400 );
  }
  if ( $code < 300 || $code > 399 ) {
    $code = 301;
  }

  $redirects = (array) get_option( 'wellweb-seo-redirects', array() );
  $created = 0;

  foreach ( $ids as $id ) {
    $row = WellWeb_SEO_NotFound_Manager::get_by_id( $id );
    if ( ! $row ) {
      continue;
    }
    if ( $row->request_path === $target ) {
      continue;
    }
    $redirects[] = array(
      'from'     => $row->request_path,
      'to'       => $target,
      'code'     => $code,
      'modified' => current_time( 'mysql' ),
    );
    WellWeb_SEO_NotFound_Manager::update_status( $id, 'redirected', $target );
    $created++;
  }

  update_option( 'wellweb-seo-redirects', $redirects );

  wp_send_json_success( array(
    'created' => $created,
  ) );
}

function wellweb_not_found_save_settings_handler() {
  wellweb_seo_not_found_check_request();

  // An array or a JSON string. Either way every string in it is sanitized on
  // the way in, and each of the four fields is cast or sanitized again when
  // $clean is built below.
  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by wellweb_seo_sanitize_decoded() / wellweb_seo_decode_json_input().
  $settings = isset( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();
  $settings = is_array( $settings )
    ? wellweb_seo_sanitize_decoded( $settings, 'sanitize_textarea_field' )
    : wellweb_seo_decode_json_input( $settings, 'sanitize_textarea_field' );
  if ( ! is_array( $settings ) ) {
    wp_send_json_error( array( 'message' => __( 'Invalid payload', 'wellweb-seo' ) ), 400 );
  }

  $clean = array(
    'enabled'         => ! empty( $settings['enabled'] ),
    'filter_bots'     => ! empty( $settings['filter_bots'] ),
    'retention_days'  => max( 1, min( 3650, isset( $settings['retention_days'] ) ? (int) $settings['retention_days'] : 90 ) ),
    'ignore_patterns' => isset( $settings['ignore_patterns'] ) ? sanitize_textarea_field( $settings['ignore_patterns'] ) : '',
  );
  update_option( 'wellweb_seo_not_found_settings', $clean );

  // A pattern added today should also clear the rows that prompted it.
  $ignored = WellWeb_SEO_NotFound_Manager::ignore_many(
    WellWeb_SEO_NotFound_Manager::ids_matching_patterns( $clean['ignore_patterns'] )
  );

  wp_send_json_success( array(
    'message'  => $ignored > 0
      /* translators: %d: number of log entries now ignored. */
      ? sprintf( _n( 'Saved. %d existing entry matched the ignore patterns and was ignored.', 'Saved. %d existing entries matched the ignore patterns and were ignored.', $ignored, 'wellweb-seo' ), $ignored )
      : __( 'Saved.', 'wellweb-seo' ),
    'settings' => $clean,
    'ignored'  => $ignored,
  ) );
}




/** Is this exact pattern already one of the saved ignore lines? */
function wellweb_seo_not_found_path_matches_ignore_exact( $pattern, $patterns_text ) {
  $lines = array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $patterns_text ) );
  return in_array( trim( (string) $pattern ), $lines, true );
}

function wellweb_not_found_ignore_many_handler() {
  wellweb_seo_not_found_check_request();
  $ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
  wp_send_json_success( array( 'ignored' => WellWeb_SEO_NotFound_Manager::ignore_many( $ids ) ) );
}

/**
 * Create several redirects, each to its own target, in ONE write of the
 * redirects option. One request per row would race: each reads the option,
 * appends, and writes it back, and all but the last append are lost.
 */
function wellweb_not_found_redirect_many_handler() {
  wellweb_seo_not_found_check_request();

  // Rows of { id, target }; each field is cast or sanitized in the loop below.
  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
  $items = isset( $_POST['items'] ) ? (array) wp_unslash( $_POST['items'] ) : array();
  $code  = isset( $_POST['code'] ) ? (int) $_POST['code'] : 301;
  if ( $code < 300 || $code > 399 ) {
    $code = 301;
  }

  $redirects = (array) get_option( 'wellweb-seo-redirects', array() );
  $existing  = array();
  foreach ( $redirects as $r ) {
    if ( is_array( $r ) && isset( $r['from'] ) ) {
      $existing[ wellweb_seo_redirect_from_key( (string) $r['from'] ) ] = true;
    }
  }

  $created = 0;
  foreach ( $items as $item ) {
    $id     = isset( $item['id'] ) ? (int) $item['id'] : 0;
    $target = isset( $item['target'] ) ? wellweb_seo_sanitize_redirect_target( $item['target'] ) : '';
    if ( ! $id || $target === '' ) {
      continue;
    }
    $row = WellWeb_SEO_NotFound_Manager::get_by_id( $id );
    if ( ! $row || $row->status !== 'new' || $row->request_path === $target ) {
      continue;
    }
    if ( ! isset( $existing[ wellweb_seo_redirect_from_key( $row->request_path ) ] ) ) {
      $redirects[] = array(
        'from'     => $row->request_path,
        'to'       => $target,
        'code'     => $code,
        'modified' => current_time( 'mysql' ),
      );
      $existing[ $row->request_path ] = true;
    }
    WellWeb_SEO_NotFound_Manager::update_status( $id, 'redirected', $target );
    $created++;
  }

  update_option( 'wellweb-seo-redirects', $redirects );
  wp_send_json_success( array( 'created' => $created ) );
}

/** Append ignore patterns to the settings and ignore what they already match. */
function wellweb_not_found_add_patterns_handler() {
  wellweb_seo_not_found_check_request();

  $patterns = isset( $_POST['patterns'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['patterns'] ) ) : array();
  $patterns = array_values( array_filter( array_map( 'trim', $patterns ), function ( $p ) {
    return $p !== '' && $p[0] === '/';
  } ) );
  if ( empty( $patterns ) ) {
    wp_send_json_error( array( 'message' => __( 'Nothing selected.', 'wellweb-seo' ) ), 400 );
  }

  $settings = wellweb_seo_not_found_get_settings();
  $lines    = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $settings['ignore_patterns'] ) ), 'strlen' );
  foreach ( $patterns as $p ) {
    if ( ! in_array( $p, $lines, true ) ) {
      $lines[] = $p;
    }
  }
  $settings['ignore_patterns'] = implode( "\n", $lines );
  update_option( 'wellweb_seo_not_found_settings', $settings );

  $ignored = WellWeb_SEO_NotFound_Manager::ignore_many(
    WellWeb_SEO_NotFound_Manager::ids_matching_patterns( implode( "\n", $patterns ) )
  );
  wp_send_json_success( array( 'ignored' => $ignored ) );
}

function wellweb_not_found_apply_setting_handler() {
  wellweb_seo_not_found_check_request();

  $key      = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
  $value    = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
  $settings = wellweb_seo_not_found_get_settings();

  if ( 'filter_bots' === $key ) {
    $settings['filter_bots'] = (bool) (int) $value;
  } elseif ( 'retention_days' === $key ) {
    $settings['retention_days'] = max( 1, min( 3650, (int) $value ) );
  } else {
    wp_send_json_error( array( 'message' => __( 'Unknown setting', 'wellweb-seo' ) ), 400 );
  }
  update_option( 'wellweb_seo_not_found_settings', $settings );
  wp_send_json_success( array( 'settings' => $settings ) );
}
// phpcs:enable WordPress.Security.NonceVerification.Missing
