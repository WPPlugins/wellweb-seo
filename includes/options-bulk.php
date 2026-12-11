<?php
/**
 * Bulk SEO page.
 *
 * Views:
 *   1. Titles & descriptions — formula sweep per post type
 *   2. Image alt text — formula sweep over the media library
 *   3. Image audit — broken-image report
 *
 * An add-on may add a sweep source beside the formula, or a view of its own,
 * through the extension points in includes/hooks.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once __DIR__ . '/functions.php';
include_once __DIR__ . '/title-presets.php';
include_once __DIR__ . '/title-formula.php';


const WELLWEB_SEO_BULK_PAGE_SLUG = 'wellweb-seo-bulk';


add_action( 'admin_menu', 'wellweb_seo_bulk_register_page', 13 );
function wellweb_seo_bulk_register_page() {
  // One guard, one declaration. The guard is the user's Features switch;
  // the declaration tells the nav this screen exists. See includes/admin-nav.php.
  if ( ! wellweb_seo_nav_should_register( 'bulk' ) ) {
      return;
  }

  // The nav registers every screen; this declares which module this is and
  // what renders it. See includes/admin-nav.php.
  wellweb_seo_nav_register( 'bulk', 'wellweb_seo_bulk_render_page' );
}

// ─────────────────────────────────────────────────────────────────────────────
// Titles & Descriptions — formula sweep
// ─────────────────────────────────────────────────────────────────────────────

/**
 * AJAX: list a dry-run's queued items so the client can render the diff table.
 */
add_action( 'wp_ajax_wellweb_seo_bulk_dryrun_list', 'wellweb_seo_bulk_dryrun_list_handler' );
function wellweb_seo_bulk_dryrun_list_handler() {
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
  }
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_bulk' ) ) {
    wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
  }
  $run_id = sanitize_text_field( wp_unslash( $_POST['run_id'] ?? '' ) );
  $rec = wellweb_seo_runlog_read( 'wellweb_seo_dryrun_' . $run_id );
  if ( ! is_array( $rec ) ) {
    wp_send_json_error( array( 'message' => 'Preview expired or not found.' ) );
  }

  $items = array();
  foreach ( $rec['items'] as $i => $item ) {
    $post = get_post( $item['post_id'] );
    $items[] = array(
      'idx'        => $i,
      'post_id'    => $item['post_id'],
      'field'      => $item['field'],
      'before'     => $item['before'],
      'after'      => $item['after'],
      'post_title' => $post ? $post->post_title : sprintf( '#%d', $item['post_id'] ),
    );
  }

  wp_send_json_success( array(
    'run_id' => $run_id,
    'kind'   => $rec['kind'] ?? '',
    'items'  => $items,
  ) );
}


/**
 * AJAX: commit selected items from a dry-run preview through the live write
 * path so they're captured by a new undo-able run record.
 */
add_action( 'wp_ajax_wellweb_seo_bulk_apply_dryrun', 'wellweb_seo_bulk_apply_dryrun_handler' );
function wellweb_seo_bulk_apply_dryrun_handler() {
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
  }
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_bulk' ) ) {
    wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
  }

  $run_id = sanitize_text_field( wp_unslash( $_POST['run_id'] ?? '' ) );
  $selected = isset( $_POST['idx'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['idx'] ) ) : array();

  $rec = wellweb_seo_runlog_read( 'wellweb_seo_dryrun_' . $run_id );
  if ( ! is_array( $rec ) ) {
    wp_send_json_error( array( 'message' => 'Preview expired.' ) );
  }
  if ( empty( $selected ) ) {
    wp_send_json_error( array( 'message' => 'Nothing selected.' ) );
  }

  $live_run_id = wellweb_seo_run_start( ( $rec['kind'] ?? 'apply' ) . '_applied' );
  $applied = 0;

  foreach ( $rec['items'] as $i => $item ) {
    if ( ! in_array( $i, $selected, true ) ) continue;
    if ( wellweb_seo_run_apply( $live_run_id, (int) $item['post_id'], $item['field'], $item['after'] ) ) {
      $applied++;
    }
  }
  wellweb_seo_run_finish( $live_run_id );

  // Clean up the dry-run record now that it's been applied
  wellweb_seo_runlog_delete( 'wellweb_seo_dryrun_' . $run_id );

  wp_send_json_success( array(
    'applied' => $applied,
    'run_id'  => $live_run_id,
  ) );
}


/**
 * Pull `run_id` and `dry_run` flags from the request and resolve to a session.
 *
 * Returns array { run_id, dry_run, dryrun_record (when dry_run is true) }.
 * On the first batch (offset == 0) a new run id is minted; subsequent batches
 * pass the same id back so all captures land in one record.
 */
function wellweb_seo_bulk_session( $kind ) {
  // Called only from the bulk AJAX handlers, after each has verified the
  // `wellweb_seo_bulk` nonce and the capability.
  // phpcs:disable WordPress.Security.NonceVerification.Missing
  $dry_run = ! empty( $_POST['dry_run'] );
  $run_id  = isset( $_POST['run_id'] ) ? sanitize_text_field( wp_unslash( $_POST['run_id'] ) ) : '';
  $offset  = max( 0, absint( wp_unslash( $_POST['offset'] ?? 0 ) ) );
  // phpcs:enable WordPress.Security.NonceVerification.Missing

  if ( $offset === 0 || ! $run_id ) {
    if ( $dry_run ) {
      $run_id = wp_generate_uuid4();
      wellweb_seo_runlog_create( 'wellweb_seo_dryrun_' . $run_id, array(
        'run_id'     => $run_id,
        'kind'       => $kind,
        'started_at' => time(),
        'dry_run'    => true,
      ), DAY_IN_SECONDS );
    } else {
      $run_id = wellweb_seo_run_start( $kind );
    }
  }

  return array( 'run_id' => $run_id, 'dry_run' => $dry_run );
}

/**
 * Either commit a proposed value (live mode) or stash it for review (dry-run).
 */
function wellweb_seo_bulk_apply_or_stash( $session, $post_id, $field_key, $proposed ) {
  if ( ! empty( $session['dry_run'] ) ) {
    $handlers = wellweb_seo_run_field_handlers();
    $existing = isset( $handlers[ $field_key ] ) ? $handlers[ $field_key ]['read']( $post_id ) : '';
    // Buffered and written once per request, as a new chunk of the preview.
    wellweb_seo_runlog_append( 'wellweb_seo_dryrun_' . $session['run_id'], array(
      'post_id'  => (int) $post_id,
      'field'    => $field_key,
      'before'   => $existing,
      'after'    => $proposed,
    ) );
    return;
  }
  wellweb_seo_run_apply( $session['run_id'], $post_id, $field_key, $proposed );
}


add_action( 'wp_ajax_wellweb_seo_bulk_titles', 'wellweb_seo_bulk_titles_handler' );
function wellweb_seo_bulk_titles_handler() {
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
  }
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_bulk' ) ) {
    wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
  }

  $post_type  = sanitize_key( wp_unslash( $_POST['post_type'] ?? 'post' ) );
  $only_empty = ! empty( $_POST['only_empty'] );
  $batch_size = max( 1, min( 50, absint( wp_unslash( $_POST['batch_size'] ?? 25 ) ) ) );
  $offset     = max( 0, absint( wp_unslash( $_POST['offset'] ?? 0 ) ) );

  $formula = wellweb_seo_get_active_formula( $post_type );
  if ( $formula === '' ) {
    wp_send_json_error( array( 'message' => sprintf(
      /* translators: %s: post type name. */
      __( 'There is no title formula for "%s" yet. Set one in Settings → Titles first.', 'wellweb-seo' ),
      $post_type
    ) ) );
  }

  $session = wellweb_seo_bulk_session( 'titles_formula' );

  $query = new WP_Query( array(
    'post_type'           => $post_type,
    'post_status'         => array( 'publish', 'draft', 'private' ),
    'posts_per_page'      => $batch_size,
    'offset'              => $offset,
    'orderby'             => 'ID',
    'order'               => 'ASC',
    'ignore_sticky_posts' => true,
  ) );

  $processed = $applied = $skipped = 0;

  foreach ( $query->posts as $p ) {
    $processed++;
    $meta = (array) get_post_meta( $p->ID, 'wellweb-seo-fields', true );
    $existing = ! empty( $meta['title'] ) ? ( (array) $meta['title'] )[0] : '';

    if ( $only_empty && $existing !== '' ) { $skipped++; continue; }

    $resolved = wellweb_seo_expand_title_formula( $formula, $p );
    if ( $resolved === '' ) { $skipped++; continue; }

    wellweb_seo_bulk_apply_or_stash( $session, $p->ID, 'seo_title', $resolved );
    $applied++;
  }

  $done = count( $query->posts ) < $batch_size;
  if ( $done && empty( $session['dry_run'] ) ) {
    wellweb_seo_run_finish( $session['run_id'] );
  }

  wp_send_json_success( array(
    'processed' => $processed, 'applied' => $applied, 'skipped' => $skipped,
    'total'  => (int) $query->found_posts, 'next' => $offset + $processed,
    'done'   => $done,
    'run_id' => $session['run_id'],
    'dry_run' => ! empty( $session['dry_run'] ),
  ) );
}


// ─────────────────────────────────────────────────────────────────────────────
// Image Alt Text — formula sweep
// ─────────────────────────────────────────────────────────────────────────────

const WELLWEB_SEO_DEFAULT_ALT_FORMULA = '{parent_title} — {title}';

add_action( 'wp_ajax_wellweb_seo_bulk_alt_formula', 'wellweb_seo_bulk_alt_formula_handler' );
function wellweb_seo_bulk_alt_formula_handler() {
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
  }
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_bulk' ) ) {
    wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
  }

  $only_empty = ! empty( $_POST['only_empty'] );
  $batch_size = max( 1, min( 50, absint( wp_unslash( $_POST['batch_size'] ?? 25 ) ) ) );
  $offset     = max( 0, absint( wp_unslash( $_POST['offset'] ?? 0 ) ) );

  $formula = (string) get_option( 'wellweb-seo-alt-formula', WELLWEB_SEO_DEFAULT_ALT_FORMULA );
  if ( $formula === '' ) {
    wp_send_json_error( array( 'message' => __( 'There is no alt-text formula yet. Write one in the Formula field above and save it first.', 'wellweb-seo' ) ) );
  }

  $session = wellweb_seo_bulk_session( 'alt_formula' );

  $args = array(
    'post_type'           => 'attachment',
    'post_status'         => 'inherit',
    'post_mime_type'      => 'image',
    'posts_per_page'      => $batch_size,
    'offset'              => $offset,
    'orderby'             => 'ID',
    'order'               => 'ASC',
    'ignore_sticky_posts' => true,
  );

  $query = new WP_Query( $args );

  $processed = $applied = $skipped = 0;
  foreach ( $query->posts as $att ) {
    $processed++;
    $existing = (string) get_post_meta( $att->ID, '_wp_attachment_image_alt', true );
    if ( $only_empty && $existing !== '' ) { $skipped++; continue; }

    $resolved = wellweb_seo_expand_title_formula( $formula, $att );
    if ( $resolved === '' ) { $skipped++; continue; }

    wellweb_seo_bulk_apply_or_stash( $session, $att->ID, 'image_alt', $resolved );
    $applied++;
  }

  $done = count( $query->posts ) < $batch_size;
  if ( $done && empty( $session['dry_run'] ) ) {
    wellweb_seo_run_finish( $session['run_id'] );
  }

  wp_send_json_success( array(
    'processed' => $processed, 'applied' => $applied, 'skipped' => $skipped,
    'total'   => (int) $query->found_posts, 'next' => $offset + $processed,
    'done'    => $done,
    'run_id'  => $session['run_id'],
    'dry_run' => ! empty( $session['dry_run'] ),
  ) );
}


// ─────────────────────────────────────────────────────────────────────────────
// Page rendering
// ─────────────────────────────────────────────────────────────────────────────

function wellweb_seo_bulk_render_page() {
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'Insufficient permissions.', 'wellweb-seo' ) );
  }

  // These four views used to be a `.wpds-subtabs` strip rendered here, inside
  // the page. They are tabs of the Pages section now — see includes/modules.php
  // — because a sub-tab strip inside a tab bar inside the section pills is
  // three levels of navigation on one screen, and the third one is invisible
  // until you have already clicked into it.
  //
  // The map below is all that is left of the strip: which view a `?tab=` value
  // means, and which nav tab id to tell the page shell to mark active.
  $views = array(
    'meta'   => 'bulk',
    'alt'    => 'bulk-alt',
    'audit'  => 'bulk-audit',
  );
  /** This filter is documented in includes/hooks.php */
  $views = (array) apply_filters( 'wellweb_seo_bulk_views', $views );

  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- selects a read-only view.
  $view = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'meta';
  if ( ! isset( $views[ $view ] ) ) {
    $view = 'meta';
  }

  // Choices carried over from Content's "Fix in bulk" drawer, which picks a
  // sweep and hands it here rather than running one of its own. Enqueued for
  // every view because the drawer can open any of them; the script returns
  // immediately when there is nothing in the URL for it.
  wp_enqueue_script(
    'wellweb-seo-bulk-prefill',
    wellweb_seo_asset_url( 'assets/js/bulk-prefill.js' ),
    array(),
    filemtime( wellweb_seo_asset_path( 'assets/js/bulk-prefill.js' ) ),
    true
  );

  wellweb_seo_admin_page_open( $views[ $view ], __( 'Bulk SEO', 'wellweb-seo' ), array(
    'meta' => __( 'Sweep a whole post type at once', 'wellweb-seo' ),
  ) );

  // The switcher. Without it these four views are reachable only by typing
  // `&tab=` — which is what shipped when the sub-tab strip came out and the
  // replacement turned out to be nav entries that the sidebar never renders.
  // Labels come from the module registry so the switcher and the navigation
  // cannot disagree about what a view is called.
  $modules = wellweb_seo_modules();
  ?>
  <div class="wpds-seg wpds-mb-4">
    <?php foreach ( $views as $id => $tab ):
      $module = null;
      foreach ( $modules as $m ) {
        if ( $m['tab'] === $tab ) { $module = $m; break; }
      }
      if ( ! $module ) { continue; }
      $url = $id === 'meta'
        ? add_query_arg( array( 'page' => WELLWEB_SEO_BULK_PAGE_SLUG ), admin_url( 'admin.php' ) )
        : add_query_arg( array( 'page' => WELLWEB_SEO_BULK_PAGE_SLUG, 'tab' => $id ), admin_url( 'admin.php' ) );
    ?>
      <a class="wpds-seg__btn" href="<?php echo esc_url( $url ); ?>"
         aria-pressed="<?php echo $view === $id ? 'true' : 'false'; ?>">
        <?php echo esc_html( $module['label'] ); ?>
      </a>
    <?php endforeach; ?>
  </div>
  <?php

  // One panel around whichever view renders. All four are a short form —
  // a post-type select, a couple of radios, a Start button — and without a
  // frame they sat loose on the page background looking like an unstyled
  // page rather than a tool. Wrapped here, at the one dispatch point, so the
  // four tab renderers stay as they are and cannot drift apart.
  //
  // Views that bring their own cards are fine: a card inside a panel is
  // de-chromed by the stylesheet rather than drawing a second frame.
  echo '<section class="wpds-panel">';

  if ( $view === 'meta' ) {
    wellweb_seo_bulk_render_meta_tab();
  } elseif ( $view === 'alt' ) {
    wellweb_seo_bulk_render_alt_tab();
  } elseif ( $view === 'audit' ) {
    wellweb_seo_bulk_render_audit_tab();
  } else {
    /** This action is documented in includes/hooks.php */
    do_action( 'wellweb_seo_bulk_render_view', $view );
  }

  echo '</section>';

  wellweb_seo_admin_page_close();
}


function wellweb_seo_bulk_render_meta_tab() {
  $targets    = wellweb_seo_get_template_targets();
  unset( $targets['_default'] );

  $formulas   = wellweb_seo_get_title_formulas();
  ?>
  <p class="description wpds-measure">
    <?php esc_html_e( 'Sweep existing posts and write SEO titles in bulk from your title formula.', 'wellweb-seo' );?>
  </p>

  <table class="form-table wpds-measure" role="presentation">
    <tr>
      <th><?php esc_html_e( 'Post type', 'wellweb-seo' );?></th>
      <td>
        <select id="ww-bulk-post-type">
          <?php foreach ( $targets as $slug => $label ):
            if ( taxonomy_exists( $slug ) ) continue;
            $f = isset( $formulas[ $slug ] ) ? $formulas[ $slug ] : ( $formulas['_default'] ?? '' );
          ?>
          <option value="<?php echo esc_attr( $slug );?>"><?php echo esc_html( $label );?> — <code><?php echo esc_html( $f ?: '(no formula set)' );?></code></option>
          <?php endforeach; ?>
        </select>
      </td>
    </tr>
    <tr>
      <th><?php esc_html_e( 'Source', 'wellweb-seo' );?></th>
      <td>
        <label class="wpds-me-4"><input type="radio" name="ww-bulk-source" value="formula" checked /> <?php esc_html_e( 'Formula (deterministic)', 'wellweb-seo' );?></label>
        <?php
        /** This action is documented in includes/hooks.php */
        do_action( 'wellweb_seo_bulk_sources', 'meta' );
        ?>
      </td>
    </tr>
    <?php
    /** This action is documented in includes/hooks.php */
    do_action( 'wellweb_seo_bulk_source_rows', 'meta' );
    ?>
    <tr>
      <th><?php esc_html_e( 'Scope', 'wellweb-seo' );?></th>
      <td>
        <label><input type="checkbox" id="ww-bulk-only-empty" checked /> <?php esc_html_e( 'Only posts whose SEO fields are still empty', 'wellweb-seo' );?></label>
        <p id="ww-bulk-formula-note" class="description wpds-mt-1">
          <span class="dashicons dashicons-info" aria-hidden="true"></span>
          <?php esc_html_e( 'The formula sweep writes SEO titles. Descriptions fall back to each post\'s excerpt.', 'wellweb-seo' ); ?>
        </p>
      </td>
    </tr>
  </table>

  <p class="wpds-cluster wpds-cluster--loose">
    <button type="button" class="wpds-btn" id="ww-bulk-start"><?php esc_html_e( 'Start sweep', 'wellweb-seo' );?></button>
    <label class="wpds-check"><input type="checkbox" id="ww-bulk-dryrun" /> <?php esc_html_e( 'Preview only — don\'t write', 'wellweb-seo' );?></label>
    <span class="wpds-push" id="ww-bulk-status"></span>
  </p>

  <div id="ww-bulk-progress-wrap" class="wpds-measure wpds-mt-4" style="display:none;">
    <div class="wpds-progress">
      <div id="ww-bulk-progress-bar" class="wpds-progress__bar" style="width: 0%;"></div>
    </div>
    <p id="ww-bulk-progress-text" class="wpds-muted wpds-mt-1 wpds-fs-12"></p>
    <pre id="ww-bulk-log" class="wpds-log" style="display:none;"></pre>
  </div>

  <div id="ww-bulk-after" class="wpds-measure wpds-mt-4" style="display:none;"></div>
  <div id="ww-bulk-review" class="wellweb-measure-wide wpds-mt-4" style="display:none;"></div>

  <?php
  // Enqueued rather than inline; see assets/js/bulk-meta.js.
  wp_enqueue_script(
    'wellweb-seo-bulk-meta',
    plugins_url( 'assets/js/bulk-meta.js', __DIR__ ),
    array(),
    filemtime( plugin_dir_path( __DIR__ ) . 'assets/js/bulk-meta.js' ),
    true
  );
  wp_localize_script( 'wellweb-seo-bulk-meta', 'wellwebSeoBulkMeta', array(
    'nonce' => wp_create_nonce( 'wellweb_seo_bulk' ),
    'i18n'  => array(
      'sweepComplete' => __( 'Sweep complete', 'wellweb-seo' ),
      'confirmOverwriteTitle' => __( 'Replace existing titles?', 'wellweb-seo' ),
      'confirmOverwrite' => __( 'This replaces the SEO title on every post of this type, including titles written by hand. You can undo the run afterwards, but posts edited since are skipped.', 'wellweb-seo' ),
      'overwrite' => __( 'Replace them', 'wellweb-seo' ),
      'wrote' => __( 'Wrote', 'wellweb-seo' ),
      'itemsSkipped' => __( 'items, skipped', 'wellweb-seo' ),
      'undoThisRun' => __( 'Undo this run', 'wellweb-seo' ),
      'keep' => __( 'Keep', 'wellweb-seo' ),
      'restoreTheValuesThese' => __( 'Restore the values these posts had before the sweep? Posts that were edited after the sweep will be skipped to preserve those edits.', 'wellweb-seo' ),
      'restored' => __( 'Restored', 'wellweb-seo' ),
      'skippedEditedAfterRun' => __( 'skipped (edited after run)', 'wellweb-seo' ),
      'previewReviewAndApply' => __( 'Preview — review and apply', 'wellweb-seo' ),
      'proposedChanges' => __( 'proposed changes', 'wellweb-seo' ),
      'toggleAll' => __( 'Toggle all', 'wellweb-seo' ),
      'post' => __( 'Post', 'wellweb-seo' ),
      'before' => __( 'Before', 'wellweb-seo' ),
      'after' => __( 'After', 'wellweb-seo' ),
      'applyChecked' => __( 'Apply checked', 'wellweb-seo' ),
      'discardPreview' => __( 'Discard preview', 'wellweb-seo' ),
      'previewReady' => __( 'Preview ready.', 'wellweb-seo' ),
      'done' => __( 'Done.', 'wellweb-seo' ),
      'running' => __( 'Running…', 'wellweb-seo' ),
    ),
  ) );
  /** This action is documented in includes/hooks.php */
  do_action( 'wellweb_seo_bulk_enqueue_scripts', 'meta' );
  ?>
  <?php
}


function wellweb_seo_bulk_render_alt_tab() {
  $formula    = (string) get_option( 'wellweb-seo-alt-formula', WELLWEB_SEO_DEFAULT_ALT_FORMULA );

  // Quick count of images in the media library
  $totals = wp_count_attachments( 'image' );
  $total_images = 0;
  foreach ( (array) $totals as $count ) $total_images += (int) $count;
  ?>
  <p class="description wpds-measure">
    <?php
      printf(
        /* translators: %d: image count */
        esc_html__( 'Sweep the media library (%d image attachments) and write missing alt text from a formula.', 'wellweb-seo' ),
        (int) $total_images
      );
    ?>
  </p>

  <table class="form-table wpds-measure" role="presentation">
    <tr>
      <th><?php esc_html_e( 'Source', 'wellweb-seo' );?></th>
      <td>
        <label class="wpds-me-4"><input type="radio" name="ww-alt-source" value="formula" checked /> <?php esc_html_e( 'Formula', 'wellweb-seo' );?></label>
        <?php
        /** This action is documented in includes/hooks.php */
        do_action( 'wellweb_seo_bulk_sources', 'alt' );
        ?>
      </td>
    </tr>
    <tr id="ww-alt-formula-row">
      <th><?php esc_html_e( 'Formula', 'wellweb-seo' );?></th>
      <td>
        <input type="text" id="ww-alt-formula" name="wellweb-seo-alt-formula" value="<?php echo esc_attr( $formula );?>" class="wpds-input wellweb-formula-field" />
        <p class="description">
          <?php esc_html_e( 'Variables for image attachments:', 'wellweb-seo' );?>
          <code>{title}</code> <code>{filename}</code> <code>{caption}</code>
          <code>{parent_title}</code> <code>{parent_post_type}</code> <code>{brand}</code>
        </p>
        <p>
          <button type="button" class="wpds-btn wpds-btn--secondary" id="ww-alt-formula-save"><?php esc_html_e( 'Save formula', 'wellweb-seo' );?></button>
          <span class="wpds-ms-2" id="ww-alt-formula-save-status"></span>
        </p>
      </td>
    </tr>
    <?php
    /** This action is documented in includes/hooks.php */
    do_action( 'wellweb_seo_bulk_source_rows', 'alt' );
    ?>
    <tr>
      <th><?php esc_html_e( 'Scope', 'wellweb-seo' );?></th>
      <td>
        <label><input type="checkbox" id="ww-alt-only-empty" checked /> <?php esc_html_e( 'Only images with empty alt text (recommended)', 'wellweb-seo' );?></label>
      </td>
    </tr>
  </table>

  <p>
    <button type="button" class="wpds-btn" id="ww-alt-start"><?php esc_html_e( 'Start sweep', 'wellweb-seo' );?></button>
    <button type="button" class="wpds-btn wpds-btn--secondary" id="ww-alt-preview"><?php esc_html_e( 'Preview 5', 'wellweb-seo' );?></button>
    <span class="wpds-ms-3" id="ww-alt-status"></span>
  </p>
  <p class="wpds-hint wpds-measure">
    <?php esc_html_e( 'Preview 5 runs the first five images without saving anything — judge the style before committing the whole library.', 'wellweb-seo' );?>
  </p>

  <div id="ww-alt-progress-wrap" class="wpds-measure wpds-mt-4" style="display:none;">
    <div class="wpds-progress">
      <div id="ww-alt-progress-bar" class="wpds-progress__bar" style="width: 0%;"></div>
    </div>
    <p id="ww-alt-progress-text" class="description wpds-mt-1"></p>
    <pre id="ww-alt-log" class="wpds-log" style="display:none;"></pre>
  </div>

  <?php
  // Enqueued rather than inline. The nonce and the seven translated strings it
  // used to write into the tag with esc_js() are passed as JSON instead.
  wp_enqueue_script(
    'wellweb-seo-bulk-alt',
    plugins_url( 'assets/js/bulk-alt.js', __DIR__ ),
    array(),
    filemtime( plugin_dir_path( __DIR__ ) . 'assets/js/bulk-alt.js' ),
    true
  );
  wp_localize_script( 'wellweb-seo-bulk-alt', 'wellwebSeoBulkAlt', array(
    'nonce' => wp_create_nonce( 'wellweb_seo_bulk' ),
    'i18n'  => array(
      'saving'      => __( 'Saving…', 'wellweb-seo' ),
      'confirmOverwriteTitle' => __( 'Replace existing alt text?', 'wellweb-seo' ),
      'confirmOverwrite' => __( 'This replaces the alt text on every image, including alt text written by hand. Preview 5 shows what would be written first.', 'wellweb-seo' ),
      'overwrite'   => __( 'Replace it', 'wellweb-seo' ),
      'saved'       => __( 'Saved.', 'wellweb-seo' ),
      'previewNote' => __( 'preview — nothing saved', 'wellweb-seo' ),
      'previewDone' => __( 'Preview complete — nothing was saved.', 'wellweb-seo' ),
      'done'        => __( 'Done.', 'wellweb-seo' ),
      'running'     => __( 'Running…', 'wellweb-seo' ),
      'previewing'  => __( 'Previewing…', 'wellweb-seo' ),
    ),
  ) );
  /** This action is documented in includes/hooks.php */
  do_action( 'wellweb_seo_bulk_enqueue_scripts', 'alt' );
  ?>
  <?php
}


// AJAX: save the alt formula inline (lighter than full settings page round-trip)
add_action( 'wp_ajax_wellweb_seo_bulk_alt_save_formula', 'wellweb_seo_bulk_alt_save_formula_handler' );
function wellweb_seo_bulk_alt_save_formula_handler() {
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
  }
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_bulk' ) ) {
    wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
  }
  $formula = sanitize_text_field( wp_unslash( $_POST['formula'] ?? '' ) );
  update_option( 'wellweb-seo-alt-formula', $formula );
  wp_send_json_success();
}


add_action( 'wp_ajax_wellweb_seo_audit_broken_images', 'wellweb_seo_audit_broken_images_handler' );
function wellweb_seo_audit_broken_images_handler() {
  if ( ! check_ajax_referer( 'wellweb_seo_bulk', 'nonce', false ) ) {
    wp_send_json_error( 'bad_nonce' );
  }
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( 'forbidden' );
  }

  $offset      = max( 0, intval( wp_unslash( $_POST['offset'] ?? 0 ) ) );
  $batch_size  = max( 1, min( 50, intval( wp_unslash( $_POST['batch'] ?? 25 ) ) ) );
  $check_http  = ! empty( $_POST['check_http'] );

  // Note: we don't narrow with WP_Query's `s` because it applies relevance
  // ordering that conflicts with `orderby => ID`. We just skip non-matching
  // post_content rows in the loop below.
  $query = new WP_Query( array(
    'post_type'      => array( 'post', 'page' ),
    'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
    'posts_per_page' => $batch_size,
    'offset'         => $offset,
    'orderby'        => 'ID',
    'order'          => 'ASC',
    'fields'         => 'ids',
    'no_found_rows'  => false,
  ) );

  $total      = (int) $query->found_posts;
  $site_host  = wp_parse_url( home_url(), PHP_URL_HOST );
  $offenders  = array();

  foreach ( $query->posts as $post_id ) {
    $post    = get_post( $post_id );
    if ( ! $post ) continue;
    $content = (string) $post->post_content;
    if ( strpos( $content, '<img' ) === false ) continue;

    preg_match_all( '/<img\b[^>]*>/is', $content, $matches );
    $bad_imgs = array();
    foreach ( $matches[0] as $tag ) {
      $src = '';
      if ( preg_match( '/\ssrc=["\']([^"\']+)["\']/i', $tag, $m ) ) {
        $src = $m[1];
      }
      if ( $src === '' ) continue;

      $verdict = wellweb_seo_classify_img_src( $src, $site_host, $check_http );
      if ( $verdict !== 'ok' && $verdict !== 'external_unchecked' ) {
        $bad_imgs[] = array(
          'src'     => $src,
          'verdict' => $verdict,
        );
      }
    }

    if ( ! empty( $bad_imgs ) ) {
      $offenders[] = array(
        'post_id' => $post_id,
        'title'   => get_the_title( $post_id ),
        'edit'    => get_edit_post_link( $post_id, 'raw' ),
        'view'    => get_permalink( $post_id ),
        'bad'     => $bad_imgs,
      );
    }
  }

  $next = $offset + $batch_size;
  $done = $next >= $total;

  wp_send_json_success( array(
    'total'     => $total,
    'next'      => $next,
    'done'      => $done,
    'offenders' => $offenders,
  ) );
}


/**
 * Classify a src path. Returns:
 *   'ok'                  — internal attachment that resolves, or a real file on disk
 *   'missing_internal'    — same-host or relative URL with no matching file
 *   'broken_external'     — external URL that returned non-2xx (only if HTTP check enabled)
 *   'external_unchecked'  — external URL, HTTP check disabled (treated as ok by the caller)
 */

/**
 * Does an internal URL correspond to a file on disk?
 *
 * Each WordPress location is asked for its own URL and its own directory, and
 * the first prefix that matches decides the mapping — uploads first because it
 * is the most likely and can be relocated independently of everything else.
 *
 * Returns false rather than guessing when no prefix matches. A wrong path is
 * worse than no answer here: the caller reports "missing", and reporting a
 * present image as missing sends somebody hunting for a broken asset that is
 * fine.
 *
 * @param string $url Absolute URL on this site.
 * @return bool
 */
function wellweb_seo_internal_url_exists_on_disk( $url ) {
  $path = wp_parse_url( $url, PHP_URL_PATH );
  if ( ! is_string( $path ) || $path === '' ) {
    return false;
  }
  $path = rawurldecode( $path );

  $uploads = wp_get_upload_dir();

  $map = array();
  if ( empty( $uploads['error'] ) ) {
    $map[] = array( $uploads['baseurl'], $uploads['basedir'] );
  }
  $map[] = array( plugins_url(), defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : '' );
  $map[] = array( content_url(), defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '' );
  $map[] = array( get_template_directory_uri(), get_template_directory() );
  $map[] = array( get_stylesheet_directory_uri(), get_stylesheet_directory() );
  $map[] = array( site_url(), untrailingslashit( ABSPATH ) );

  foreach ( $map as $pair ) {
    list( $base_url, $base_dir ) = $pair;
    if ( ! $base_url || ! $base_dir ) {
      continue;
    }

    $base_path = wp_parse_url( $base_url, PHP_URL_PATH );
    $base_path = is_string( $base_path ) ? untrailingslashit( $base_path ) : '';

    // A base with no path component (site at the domain root) matches
    // everything, which is correct and must not be treated as "no prefix".
    if ( $base_path !== '' && strpos( $path, $base_path . '/' ) !== 0 ) {
      continue;
    }

    $relative = $base_path === '' ? ltrim( $path, '/' ) : ltrim( substr( $path, strlen( $base_path ) ), '/' );
    if ( $relative === '' ) {
      continue;
    }

    // Traversal cannot reach outside the base: the candidate is realpath'd and
    // must still start with it.
    $candidate = trailingslashit( $base_dir ) . $relative;
    $real      = realpath( $candidate );
    $real_base = realpath( $base_dir );
    if ( $real && $real_base && strpos( $real, $real_base ) === 0 && is_file( $real ) ) {
      return true;
    }
  }

  return false;
}
function wellweb_seo_classify_img_src( $src, $site_host, $check_http ) {
  $src = trim( $src );
  if ( $src === '' ) return 'missing_internal';

  // Data URIs are fine.
  if ( stripos( $src, 'data:' ) === 0 ) return 'ok';

  $parsed = wp_parse_url( $src );
  $host   = $parsed['host'] ?? '';

  $is_internal = ( $host === '' || $host === $site_host );

  if ( $is_internal ) {
    $abs = $src;
    if ( $host === '' ) {
      $abs = home_url( $src );
    }
    if ( attachment_url_to_postid( $abs ) ) {
      return 'ok';
    }
    // Theme/plugin assets are legitimate even without an attachment record, so
    // fall back to asking whether the file is on disk.
    //
    // Resolved through WordPress's directory APIs rather than by gluing the URL
    // path onto ABSPATH. That shortcut assumes the URL path maps one-to-one
    // onto the filesystem from the web root, which is false on two very common
    // setups: WordPress installed in a subdirectory, and wp-content moved
    // somewhere else. On both, every internal asset would be reported missing.
    if ( wellweb_seo_internal_url_exists_on_disk( $abs ) ) {
      return 'ok';
    }
    return 'missing_internal';
  }

  // External URL.
  if ( ! $check_http ) return 'external_unchecked';

  $response = wp_remote_head( $src, array( 'timeout' => 5, 'redirection' => 3 ) );
  if ( is_wp_error( $response ) ) return 'broken_external';
  $code = wp_remote_retrieve_response_code( $response );
  if ( $code >= 200 && $code < 400 ) return 'ok';
  return 'broken_external';
}


function wellweb_seo_bulk_render_audit_tab() {
  $nonce = wp_create_nonce( 'wellweb_seo_bulk' );
  ?>
  <p class="description wpds-measure">
    <?php esc_html_e( 'Scans every post and page for <img> tags whose source does not resolve to a real attachment in your media library (and is not a real theme/plugin asset on disk). Flags candidates so you can review and remove them manually.', 'wellweb-seo' );?>
  </p>
  <p class="wpds-hint wpds-measure">
    <?php esc_html_e( 'Read-only. Nothing is deleted. Use it to find broken image references left behind by edits, migrations or imports.', 'wellweb-seo' );?>
  </p>

  <table class="form-table wpds-measure" role="presentation">
    <tr>
      <th><?php esc_html_e( 'Also check external URLs', 'wellweb-seo' );?></th>
      <td>
        <label>
          <input type="checkbox" id="ww-audit-check-http" />
          <?php esc_html_e( 'Send a HEAD request to external image URLs to detect 4xx/5xx', 'wellweb-seo' );?>
        </label>
        <p class="description"><?php esc_html_e( 'Slower. Disable on large sites or when network egress is limited.', 'wellweb-seo' );?></p>
      </td>
    </tr>
  </table>

  <p>
    <button type="button" class="wpds-btn" id="ww-audit-start">
      <span class="dashicons dashicons-search"></span>
      <?php esc_html_e( 'Scan for broken images', 'wellweb-seo' );?>
    </button>
    <button type="button" class="wpds-btn wpds-btn--ghost" id="ww-audit-cancel" style="display:none;">
      <?php esc_html_e( 'Cancel', 'wellweb-seo' );?>
    </button>
  </p>

  <div id="ww-audit-status" class="wpds-my-3 wpds-fs-13"></div>

  <div id="ww-audit-results" class="wpds-card wellweb-measure-wide" style="display:none;">
    <div class="wpds-card__head">
      <div class="wpds-card__title"><?php esc_html_e( 'Posts with broken image references', 'wellweb-seo' );?></div>
      <div class="wpds-card__meta">
        <span class="wpds-badge wpds-badge--ghost" id="ww-audit-count">0</span>
      </div>
    </div>
    <div class="wpds-card__body wellweb-card__body--flush">
      <table class="widefat striped wpds-tbl--flush">
        <thead>
          <tr>
            <th><?php esc_html_e( 'Post', 'wellweb-seo' );?></th>
            <th><?php esc_html_e( 'Broken images', 'wellweb-seo' );?></th>
            <th class="wellweb-audit-col--actions"><?php esc_html_e( 'Actions', 'wellweb-seo' );?></th>
          </tr>
        </thead>
        <tbody id="ww-audit-tbody"></tbody>
      </table>
    </div>
  </div>

  <?php
  // Enqueued rather than inline; see assets/js/bulk-audit.js.
  wp_enqueue_script(
    'wellweb-seo-bulk-audit',
    plugins_url( 'assets/js/bulk-audit.js', __DIR__ ),
    array(),
    filemtime( plugin_dir_path( __DIR__ ) . 'assets/js/bulk-audit.js' ),
    true
  );
  wp_localize_script( 'wellweb-seo-bulk-audit', 'wellwebSeoBulkAudit', array(
    'nonce'   => $nonce,
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
    'i18n'    => array(
      'edit' => __( 'Edit', 'wellweb-seo' ),
      'view' => __( 'View', 'wellweb-seo' ),
      'scanning' => __( 'Scanning…', 'wellweb-seo' ),
      'scanFailed' => __( 'Scan failed.', 'wellweb-seo' ),
      'scanComplete' => __( 'Scan complete.', 'wellweb-seo' ),
      'postSFlagged' => __( 'post(s) flagged.', 'wellweb-seo' ),
      'networkError' => __( 'Network error.', 'wellweb-seo' ),
      'scanCancelled' => __( 'Scan cancelled.', 'wellweb-seo' ),
      'notInMediaLibrary' => __( 'Not in media library', 'wellweb-seo' ),
      'externalXxXx' => __( 'External 4xx/5xx', 'wellweb-seo' ),
    ),
  ) );
  ?>
  <?php
}


