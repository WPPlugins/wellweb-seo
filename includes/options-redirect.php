<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


add_action( 'admin_menu', 'wellweb_seo_redirects_admin_init' );
function wellweb_seo_redirects_admin_init(){
  // Redirects is not switchable — see includes/modules.php.

  // The nav registers every screen; this declares which module this is and
  // what renders it. See includes/admin-nav.php.
  wellweb_seo_nav_register( 'redirects', 'wellweb_seo_redirects_page_cb' );
}



add_action('admin_init', 'wellweb_seo_redirects_init');
function wellweb_seo_redirects_init() {
  register_setting( 'wellweb-seo-redirects', 'wellweb-seo-redirects', array(
    'type'              => 'array',
    'sanitize_callback' => 'wellweb_seo_sanitize_redirects_option',
  ) );
  register_setting( 'wellweb-seo-redirects', 'wellweb-seo-status-codes', array(
    'type'              => 'array',
    'sanitize_callback' => 'wellweb_seo_sanitize_status_codes_option',
  ) );

  add_settings_section(
    'wellweb-seo-urls-section',
    '',
    'wellweb_seo_redirects_urls_section',
    'wellweb-seo-redirects'
  );

  add_settings_section(
    'wellweb-seo-status-codes-section',
    '',
    'wellweb_seo_status_codes_section',
    'wellweb-seo-redirects'
  );

}


function wellweb_seo_redirects_page_cb(){
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'Insufficient permissions.', 'wellweb-seo' ) );
  }

  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- selects a read-only view.
  $view = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
  // 404s lead. They are the thing that arrives on its own and needs deciding
  // about; redirects are the record of decisions already made.
  $view = in_array( $view, array( 'not-found', 'redirects' ), true ) ? $view : 'not-found';


  // The scripts and the data they need, as before. The redirect row's search
  // dropdown and inline save already work; this screen changes the chrome
  // around them, not the interaction.

  // Only enqueue redirect/status-code JS on the redirects subtab. The 404 Log
  // subtab has its own JS enqueued from options-not-found.php.
  if ( $view === 'redirects' ) {
    wp_enqueue_script('wellweb-seo-redirect',
                        plugins_url( 'assets/js/redirect.js', __DIR__ ),
                        array( 'jquery' ),
                        filemtime( plugin_dir_path(__DIR__) . "/assets/js/redirect.js" ),
                        true
                      );
    wp_enqueue_script('wellweb-seo-options-redirect',
                        plugins_url( 'assets/js/options-redirect.js', __DIR__ ),
                        array( 'jquery', 'wellweb-seo-redirect' ),
                        filemtime( plugin_dir_path(__DIR__) . "/assets/js/options-redirect.js" ),
                        true
                      );

    // Status Codes JS
    wp_enqueue_script('wellweb-seo-options-status-codes',
      plugins_url( 'assets/js/options-status-codes.js', __DIR__ ),
      array( 'jquery' ),
      filemtime( plugin_dir_path(__DIR__) . "/assets/js/options-status-codes.js" ),
      true
    );
  }

  // Pass nonce to JavaScript for AJAX security
  wp_localize_script( 'wellweb-seo-redirect', 'wellwebRedirectSettings', array(
    'nonce' => wp_create_nonce( 'wellweb_redirect_search' ),
    'saveNonce' => wp_create_nonce( 'wellweb_redirect_save' ),
    'ajaxUrl' => admin_url( 'admin-ajax.php' )
  ));

  // Status codes data
  $status_codes = get_option('wellweb-seo-status-codes', array());
  $status_codes = array_reverse( array_values( (array) $status_codes ) );

  wp_add_inline_script( 'wellweb-seo-options-status-codes', 'const wellwebSeoStatusCodes = ' . wp_json_encode( $status_codes ) . ';', 'before' );
  wp_add_inline_script( 'wellweb-seo-options-status-codes', 'const wellwebSeoStatusCodesSettings = ' . wp_json_encode( array(
    'nonce'   => wp_create_nonce( 'wellweb_status_codes_save' ),
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
    'homeUrl' => trailingslashit( home_url() ),
    'siteHost' => wp_parse_url( home_url(), PHP_URL_HOST ),
  ) ) . ';', 'before' );

  $redirects = get_option('wellweb-seo-redirects', array());
  $site_host = wp_parse_url( home_url(), PHP_URL_HOST );

  foreach( $redirects as &$redirect ) {
    // Normalize path - ensure leading slash
    if( !empty($redirect['from']) && $redirect['from'][0] !== '/' ) {
      $redirect['from'] = '/' . $redirect['from'];
    }

    // Ensure modified timestamp exists
    if( empty($redirect['modified']) ) {
      $redirect['modified'] = null;
    }

    if( preg_match( '/^\d+$/', $redirect['to']) ) {
      // it's a post
      if( $to = get_post( $redirect['to'] ) ) {
        $redirect['target_type'] = $to->post_type;
        $redirect['target_title'] = $to->post_title;
        $redirect['target_url'] = get_the_permalink( $to );
        $redirect['target_edit'] = get_edit_post_link( $to->ID, 'raw' );
      }
      else {
        $redirect['target_type'] = 'deleted';
        $redirect['target_title'] = "Post #{$redirect['to']} not found";
        $redirect['target_url'] = '';
      }
    }
    else {
      $redirect['target_type'] = 'url';
      $redirect['target_title'] = $redirect['to'];
      $redirect['target_url'] = $redirect['to'];
    }
  }
  unset($redirect);

  // Reverse order: newest first (last added at top)
  $redirects = array_reverse( array_values($redirects) );

  wp_add_inline_script( 'wellweb-seo-options-redirect', 'const wellwebSeoRedirects = ' . wp_json_encode( $redirects ) . ';', 'before' );
  wp_add_inline_script( 'wellweb-seo-options-redirect', 'const wellwebSeoSiteHost = ' . wp_json_encode( $site_host ) . ';', 'before' );
  wp_add_inline_script( 'wellweb-seo-options-redirect', 'const wellwebSeoHomeUrl = ' . wp_json_encode( trailingslashit( home_url() ) ) . ';', 'before' );


  ?>
  <?php
  // The Redirects / 404 log strip that used to sit here is now two tabs of the
  // Technical section — see includes/modules.php. All that is left is telling
  // the page shell which of them is open.

  wellweb_seo_admin_page_open(
    $view === 'not-found' ? 'not-found' : 'redirects',
    __( 'Traffic', 'wellweb-seo' ),
    array(
      'meta' => __( 'A 404 becoming a redirect is the job', 'wellweb-seo' ),
    )
  );
  ?>

  <section class="wpds-panel wpds-panel--flush wpds-list">
    <div class="wpds-list__toolbar">
      <div class="wpds-seg">
        <?php foreach ( array(
          'not-found' => __( 'New 404s', 'wellweb-seo' ),
          'redirects' => __( 'Redirects', 'wellweb-seo' ),
        ) as $id => $label ):
          $url = add_query_arg( array( 'page' => 'wellweb-seo-redirects', 'tab' => $id ), admin_url( 'admin.php' ) );
        ?>
          <a class="wpds-seg__btn" href="<?php echo esc_url( $url ); ?>"
             aria-pressed="<?php echo $view === $id ? 'true' : 'false'; ?>">
            <?php echo esc_html( $label ); ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="wellweb-seo-redirect-container">
      <?php
      // The two views' own renderers, unchanged. A 404 becoming a redirect is
      // one row's worth of interaction and it already works; wrapping it in
      // new chrome is the change, not rewriting it.
      if ( $view === 'redirects' ) {
        // ONE visible way to add a redirect (docs/plans/the-redesign.md §3).
        // The status-code rules and CSV import/export still exist, folded —
        // three side-by-side add-mechanisms was the screen's whole problem.
        wellweb_seo_redirects_urls_section();
      } elseif ( function_exists( 'wellweb_seo_not_found_render_tab' ) ) {
        wellweb_seo_not_found_render_tab();
      }
      ?>
    </div>
  </section>

  <?php if ( $view === 'redirects' ) : ?>
    <details class="wpds-panel wellweb-traffic-fold">
      <summary><?php esc_html_e( 'Status-code rules', 'wellweb-seo' ); ?>
        <span class="wpds-muted"><?php esc_html_e( 'serve 410 Gone and friends without a target', 'wellweb-seo' ); ?></span>
      </summary>
      <?php wellweb_seo_status_codes_section(); ?>
    </details>

    <?php
    /** This action is documented in includes/hooks.php */
    do_action( 'wellweb_seo_redirects_after_rules' );
    ?>
  <?php endif; ?>

  <?php
  // The sitemap and recrawl panels that sat here rendered on BOTH tabs, and
  // both subjects also had screens of their own — the same thing three times
  // on one screen (docs/plans/the-redesign.md §3). Sitemap is a sidebar row;
  // Traffic is 404s and redirects, and nothing else.
  wellweb_seo_admin_page_close();
} // wellweb_seo_redirects_page_cb


function wellweb_seo_redirects_urls_section(){
  $site_host = wp_parse_url( home_url(), PHP_URL_HOST );
  ?>
  <div id="wellweb-seo-redirect-static">

    <div class="redirect-summary">
      <span><strong class="redirect-count">0</strong> <?php esc_html_e('redirects', 'wellweb-seo');?></span>
    </div>

    <?php
    // Two rules for one address that disagree about where it goes: only the
    // first can fire. Left for a person to settle rather than picked for them.
    $conflicts = wellweb_seo_redirect_conflicts( get_option( 'wellweb-seo-redirects', array() ) );
    if ( $conflicts ) : ?>
      <div class="notice notice-warning inline">
        <p><strong><?php esc_html_e( 'These addresses have more than one redirect. Only the first is used — delete the ones you do not want.', 'wellweb-seo' ); ?></strong></p>
        <ul>
          <?php foreach ( $conflicts as $conflict ) : ?>
            <li><code><?php echo esc_html( $conflict['from'] ); ?></code> &rarr; <?php echo esc_html( implode( ', ', $conflict['targets'] ) ); ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <table class="wellweb-redirect-table">
      <thead>
        <tr>
          <th class="--from"><?php esc_html_e('From', 'wellweb-seo');?></th>
          <th class="--to"><?php esc_html_e('To', 'wellweb-seo');?></th>
          <th class="--code"><?php esc_html_e('Code', 'wellweb-seo');?></th>
          <th class="--modified"><?php esc_html_e('Modified', 'wellweb-seo');?></th>
          <th class="--used"><?php esc_html_e('Used', 'wellweb-seo');?></th>
          <th class="--actions"></th>
        </tr>
      </thead>
      <tbody class="redirect-body">
        <!-- Add new row (always first) -->
        <tr class="add-row">
          <td class="--from">
            <input type="text" class="add-from redirect-from-input" placeholder="<?php echo esc_attr( home_url('/example-page') );?>" />
          </td>
          <td class="--to">
            <div class="add-target-display target-display" style="display: none;">
              <span class="badge"></span>
              <span class="title"></span>
              <button type="button" class="btn-change"><?php esc_html_e('change', 'wellweb-seo');?></button>
            </div>
            <div class="target-search-wrapper add-search-wrapper">
              <input type="search" class="add-search" placeholder="<?php esc_attr_e('Search page or enter URL...', 'wellweb-seo');?>" />
              <input type="hidden" class="add-to" />
              <input type="hidden" class="add-target-type" />
              <input type="hidden" class="add-target-title" />
              <ul class="search-dropdown"></ul>
            </div>
          </td>
          <td class="--code">
            <select class="add-code redirect-code">
              <option value="301" selected>301</option>
              <option value="302">302</option>
              <option value="307">307</option>
            </select>
          </td>
          <td class="--modified">
            <span class="redirect-modified --never">-</span>
          </td>
          <td class="--used">
            <span class="redirect-used --never">-</span>
          </td>
          <td class="--actions">
            <button type="button" class="btn-add" disabled>+ <?php esc_html_e('Add', 'wellweb-seo');?></button>
          </td>
        </tr>

        <!-- Existing redirects will be rendered here by JS -->
      </tbody>
    </table>

  </div>

  <?php
}

function wellweb_seo_redirects_posts_section(){
  echo "In development...";
}

function wellweb_seo_status_codes_section(){
  ?>
  <div id="wellweb-seo-status-codes">

    <h3 class="wellweb-section-head"><?php esc_html_e('HTTP Status Codes', 'wellweb-seo');?></h3>
    <p class="wpds-hint wpds-mb-4">
      <?php esc_html_e('Serve specific HTTP status codes for URLs (e.g., 410 Gone for deleted content, 404 Not Found).', 'wellweb-seo');?>
    </p>

    <div class="status-codes-summary">
      <span><strong class="status-codes-count">0</strong> <?php esc_html_e('status code entries', 'wellweb-seo');?></span>
    </div>

    <table class="wellweb-seo-status-codes-table">
      <thead>
        <tr>
          <th class="--url"><?php esc_html_e('URL', 'wellweb-seo');?></th>
          <th class="--code"><?php esc_html_e('Code', 'wellweb-seo');?></th>
          <th class="--note"><?php esc_html_e('Note', 'wellweb-seo');?></th>
          <th class="--modified"><?php esc_html_e('Modified', 'wellweb-seo');?></th>
          <th class="--actions"></th>
        </tr>
      </thead>
      <tbody class="status-codes-body">
        <!-- Add new row (always first) -->
        <tr class="add-row">
          <td class="--url">
            <input type="text" class="add-url" placeholder="<?php echo esc_attr( home_url('/example-page') );?>" />
          </td>
          <td class="--code">
            <select class="add-code status-code-select">
              <option value="410">410 Gone</option>
              <option value="404">404 Not Found</option>
              <option value="451">451 Legal</option>
              <option value="503">503 Unavailable</option>
            </select>
          </td>
          <td class="--note">
            <input type="text" class="add-note" placeholder="<?php esc_attr_e('Optional note...', 'wellweb-seo');?>" />
          </td>
          <td class="--modified">
            <span class="status-code-modified --never">-</span>
          </td>
          <td class="--actions">
            <button type="button" class="btn-add" disabled>+ <?php esc_html_e('Add', 'wellweb-seo');?></button>
          </td>
        </tr>

        <!-- Existing entries will be rendered here by JS -->
      </tbody>
    </table>

    <!-- Bulk paste -->
    <div class="status-codes-bulk wpds-mt-5">
      <h4 class="wpds-mb-2"><?php esc_html_e('Bulk Add URLs', 'wellweb-seo');?></h4>
      <textarea class="bulk-urls" rows="4" placeholder="<?php esc_attr_e('Paste URLs here, one per line...', 'wellweb-seo');?>"></textarea>
      <div class="wpds-cluster wpds-mt-2">
        <select class="bulk-code status-code-select">
          <option value="410">410 Gone</option>
          <option value="404">404 Not Found</option>
          <option value="451">451 Legal</option>
          <option value="503">503 Unavailable</option>
        </select>
        <button type="button" class="wpds-btn wpds-btn--secondary bulk-add-btn"><?php esc_html_e( 'Add all', 'wellweb-seo' );?></button>
      </div>
    </div>

  </div>
  <?php
}

/**
 * AJAX handler for saving all redirects
 */
add_action( 'wp_ajax_wellweb_redirect_save_all', 'wellweb_redirect_save_all_handler' );
function wellweb_redirect_save_all_handler() {
  // Verify nonce
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_redirect_save' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }

  // Check permissions
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }

  // Get and validate redirects data
  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every string in it is sanitised by wellweb_seo_decode_json_input().
  $redirects = wellweb_seo_decode_json_input( isset( $_POST['redirects'] ) ? wp_unslash( $_POST['redirects'] ) : '[]' );

  if ( $redirects === null ) {
    wp_send_json_error( array( 'message' => __( 'Invalid data format', 'wellweb-seo' ) ), 400 );
  }

  // Sanitize each redirect
  $sanitized = array();
  $sources   = array();
  foreach ( (array) $redirects as $redirect ) {
    if ( empty( $redirect['from'] ) || empty( $redirect['to'] ) ) {
      continue;
    }

    // One rule per address. /blog and /blog/ are the same address, so a second
    // row for either is refused rather than saved as a rule that never fires.
    $source_key = wellweb_seo_redirect_from_key( sanitize_text_field( $redirect['from'] ) );
    if ( isset( $sources[ $source_key ] ) ) {
      wp_send_json_error( array(
        'message' => sprintf(
          /* translators: %s: the address two redirect rows share. */
          __( 'A redirect for this URL already exists: %s', 'wellweb-seo' ),
          wellweb_seo_normalize_redirect_from( sanitize_text_field( $redirect['from'] ) )
        ),
      ), 409 );
    }
    $sources[ $source_key ] = true;

    $sanitized[] = array(
      'from'     => wellweb_seo_normalize_redirect_from( sanitize_text_field( $redirect['from'] ) ),
      'to'       => wellweb_seo_sanitize_redirect_target( $redirect['to'] ),
      'code'     => in_array( (string) ( $redirect['code'] ?? '' ), array( '301', '302', '307' ), true ) ? (string) $redirect['code'] : '301',
      'modified' => isset( $redirect['modified'] ) ? sanitize_text_field( $redirect['modified'] ) : null,
      'used'     => isset( $redirect['used'] ) ? sanitize_text_field( $redirect['used'] ) : null,
    );
  }

  // Save to database
  $result = update_option( 'wellweb-seo-redirects', $sanitized );

  // update_option() also returns false when nothing changed. What is stored is
  // the list as wellweb_seo_validate_redirects() leaves it, so compare with that.
  if ( $result === false && get_option( 'wellweb-seo-redirects' ) !== wellweb_seo_validate_redirects( $sanitized, array() ) ) {
    wp_send_json_error( array( 'message' => __( 'Failed to save', 'wellweb-seo' ) ), 500 );
  }

  wp_send_json_success( array(
    'message' => __( 'Saved', 'wellweb-seo' ),
    'count'   => count( $sanitized ),
  ) );
}

/**
 * AJAX handler for saving all status codes
 */
add_action( 'wp_ajax_wellweb_status_codes_save_all', 'wellweb_status_codes_save_all_handler' );
function wellweb_status_codes_save_all_handler() {
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_status_codes_save' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }

  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }

  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every string in it is sanitised by wellweb_seo_decode_json_input().
  $entries = wellweb_seo_decode_json_input( isset( $_POST['entries'] ) ? wp_unslash( $_POST['entries'] ) : '[]' );

  if ( $entries === null ) {
    wp_send_json_error( array( 'message' => __( 'Invalid data format', 'wellweb-seo' ) ), 400 );
  }

  $valid_codes = array( '404', '410', '451', '503' );
  $sanitized = array();

  foreach ( (array) $entries as $entry ) {
    if ( empty( $entry['url'] ) || empty( $entry['code'] ) ) {
      continue;
    }

    $url = sanitize_text_field( $entry['url'] );
    if ( strpos( $url, '/' ) !== 0 ) {
      $url = '/' . $url;
    }

    $sanitized[] = array(
      'url'      => $url,
      'code'     => in_array( (string) $entry['code'], $valid_codes, true ) ? intval( $entry['code'] ) : 410,
      'modified' => isset( $entry['modified'] ) ? sanitize_text_field( $entry['modified'] ) : null,
      'note'     => isset( $entry['note'] ) ? sanitize_text_field( $entry['note'] ) : '',
    );
  }

  $result = update_option( 'wellweb-seo-status-codes', $sanitized );

  if ( $result === false && get_option( 'wellweb-seo-status-codes' ) !== $sanitized ) {
    wp_send_json_error( array( 'message' => __( 'Failed to save', 'wellweb-seo' ) ), 500 );
  }

  wp_send_json_success( array(
    'message' => __( 'Saved', 'wellweb-seo' ),
    'count'   => count( $sanitized ),
  ) );
}

/**
 * Sanitize the redirect table.
 *
 * `from`, `to` and `target_url` go through esc_url_raw(), which is the function
 * that rejects a `javascript:` target — these become a Location header, and a
 * text-level filter would pass a dangerous scheme through unchanged.
 *
 * The status code is constrained to the ones this plugin serves rather than to
 * "any integer": an arbitrary number here is an arbitrary HTTP status on a real
 * request. Everything else — `modified`, `used`, `note`, `target_title` — is
 * preserved and filtered as text, because dropping it would delete a column of
 * the redirect table on every save.
 *
 * @param mixed $value
 * @return array
 */
function wellweb_seo_sanitize_redirects_option( $value ) {
  if ( ! is_array( $value ) ) {
    return array();
  }

  $allowed_codes = array( 301, 302, 303, 307, 308, 410, 451 );
  $types = array(
    'from'       => 'url',
    // A post ID or a URL; 'url' alone turned the ID 42 into http://42.
    'to'         => 'target',
    'url'        => 'url',
    'target_url' => 'url',
    'code'       => 'int',
    'used'       => 'int',
  );

  $clean = array();
  foreach ( $value as $index => $row ) {
    // A source typed without its leading slash ("old-page/") is a path, not a
    // host: esc_url_raw() would save it as "http://old-page/".
    if ( is_array( $row ) && isset( $row['from'] ) && is_string( $row['from'] ) ) {
      $typed = trim( $row['from'] );
      if ( '' !== $typed && ! preg_match( '#^(/|\\?|[a-z][a-z0-9+.\\-]*:)#i', $typed ) ) {
        $row['from'] = '/' . $typed;
      }
    }
    $row = wellweb_seo_sanitize_row( $row, $types );
    if ( ! $row ) {
      continue;
    }
    if ( isset( $row['code'] ) && ! in_array( (int) $row['code'], $allowed_codes, true ) ) {
      $row['code'] = 301;
    }
    $clean[ $index ] = $row;
  }

  return $clean;
}

/**
 * Sanitize the status-code rules.
 *
 * Same shape and the same reasoning as the redirect table above.
 *
 * @param mixed $value
 * @return array
 */
function wellweb_seo_sanitize_status_codes_option( $value ) {
  if ( ! is_array( $value ) ) {
    return array();
  }

  $allowed_codes = array( 200, 301, 302, 307, 308, 404, 410, 451, 503 );
  $types = array( 'url' => 'url', 'code' => 'int' );

  $clean = array();
  foreach ( $value as $index => $row ) {
    $row = wellweb_seo_sanitize_row( $row, $types );
    if ( ! $row ) {
      continue;
    }
    if ( isset( $row['code'] ) && ! in_array( (int) $row['code'], $allowed_codes, true ) ) {
      $row['code'] = 404;
    }
    $clean[ $index ] = $row;
  }

  return $clean;
}
