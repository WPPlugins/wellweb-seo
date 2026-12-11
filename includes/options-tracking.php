<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WellWeb_Seo_Tracking {

  public function __construct(){

    add_action( 'admin_init',   array( $this,'settings_init') );
    add_action( 'admin_menu',   array( $this,'admin_init') );

    add_action( 'admin_notices',array( $this, 'check_theme_tracking' ) );

    add_action( 'wp_head',      array( $this, 'tracking_head' ), 1);
    add_action( 'wp_body_open', array( $this, 'tracking_body' ), 1 );
    add_action( 'wp_footer',    array( $this, 'tracking_footer' ), 1 );
  } // __construct

  public static function init(){
    static $instance = false;

    if( !$instance ) {
      $instance = new WellWeb_Seo_Tracking();
    }

    return $instance;
  }
  
  public function settings_init() {
    // The value is a JSON array of snippets. It is written through the AJAX
    // handler, which checks `unfiltered_html`; this callback is the guard for
    // anything that reaches the option through the Settings API instead, where
    // that check would otherwise be skipped entirely.
    register_setting( 'wellweb-seo-tracking', 'wellweb-seo-tracking', array(
      'type'              => 'string',
      'sanitize_callback' => 'wellweb_seo_sanitize_tracking_option',
    ) );
  } // settings_init


  public function admin_init(){
    // The real gate is the include in options.php: when Tracking is switched
    // off this file is never loaded at all.

    // The nav registers every screen; this declares which module this is and
    // what renders it. See includes/admin-nav.php.
    wellweb_seo_nav_register( 'tracking', array( $this, 'page_cb' ) );
  } // admin_init


  public function enqueue_script(){

    wp_enqueue_script('wellweb-seo-options-tracking',
      plugins_url( 'assets/js/options-tracking.js', __DIR__ ),
      array( 'jquery' ),
      filemtime( plugin_dir_path(__DIR__) . "/assets/js/options-tracking.js" ),
      true
    );

    wp_localize_script( 'wellweb-seo-options-tracking', 'wellwebTrackingSettings', array(
      'nonce' => wp_create_nonce( 'wellweb_tracking_save' ),
      'ajaxUrl' => admin_url( 'admin-ajax.php' )
    ));

  }


  public function page_cb(){

    $this->enqueue_script();

    // get the value of the setting we've registered with register_setting()
    $codes = get_option('wellweb-seo-tracking', '[]' );
    if( empty($codes) ) {
      $codes = '[]';
    }

    ?>
    <?php wellweb_seo_admin_page_open( 'tracking', '', array(
      'meta' => __( 'Scripts and pixels injected into every page. Added here, not in the theme.', 'wellweb-seo' ),
    ) ); ?>
    <div class="ww-container ww-container-admin ww-seo-tracking">

      <div class="ww-row">
        <div class="ww-col">

        <?php
        // Same reason as the Sitemap screen: `.ww-container-admin` frames
        // nothing, and this screen brings no card of its own, so its list and
        // its Add button sat loose on the page background. A wrapper only —
        // no field name moves.
        ?>
        <section class="wpds-panel">
        <div id="list-of-codes">

          <div class="tracking-header">
            <span class="ww-autosave-status" id="tracking-save-status"></span>
          </div>

          <textarea name="wellweb-seo-tracking"
            style="display: none"
            id="wellweb-seo-tracking-codes-json"
            ><?php echo esc_textarea( $codes );?></textarea>

          <template>
            <li class="ww-tracking-item">

              <div class="ww-tracking-top">
                <textarea name="xxx-tracking-code[]"
                    class="tracking-code"
                    placeholder="<?php esc_attr_e('Paste tracking code here (scripts, pixels, etc.)', 'wellweb-seo');?>"
                    ></textarea>

                <div class="ww-tracking-actions">
                  <a href="#up" class="wpds-icon-btn btn-up" title="<?php esc_attr_e( 'Move up', 'wellweb-seo' );?>">
                    <span class="dashicons dashicons-arrow-up-alt2"></span>
                  </a>
                  <a href="#down" class="wpds-icon-btn btn-down" title="<?php esc_attr_e( 'Move down', 'wellweb-seo' );?>">
                    <span class="dashicons dashicons-arrow-down-alt2"></span>
                  </a>
                  <a href="#delete" class="wpds-icon-btn wpds-icon-btn--danger btn-delete" title="<?php esc_attr_e( 'Delete', 'wellweb-seo' );?>">
                    <span class="dashicons dashicons-trash"></span>
                  </a>
                </div>
              </div>

              <div class="ww-tracking-positions">
                <strong><?php esc_html_e('Place in', 'wellweb-seo');?></strong>
                <label class="ww-field">
                  <input type="radio" name="xxx-tracking-position[]" value="head" class="tracking-position" />
                  <span>Head</span>
                </label>
                <label class="ww-field">
                  <input type="radio" name="xxx-tracking-position[]" value="body" class="tracking-position" />
                  <span>Body</span>
                </label>
                <label class="ww-field">
                  <input type="radio" name="xxx-tracking-position[]" value="footer" class="tracking-position" />
                  <span>Footer</span>
                </label>
              </div>

            </li>
          </template>

          <ul id="tracking-list" class="ww-list-lined"></ul>

          <p>
            <button type="button" class="wpds-btn wpds-btn--secondary" id="add_new_code">
              <span class="dashicons dashicons-plus"></span>
              <?php esc_html_e( 'Add new', 'wellweb-seo' );?>
            </button>
          </p>

        </div>
        </section>

    </div>
    </div>
    </div>
    <?php wellweb_seo_admin_page_close(); ?>
    <?php
  } // page_cb

  public function check_theme_tracking(){

    if( !function_exists('wellweb_settings_tracking_field') ) { // class_exists() && method_exists() ) {
      return;
    }

    $screen = get_current_screen();

    if( $screen->id !== "admin_page_wellweb-seo-tracking" ) {
      return;
    }

    ?>

    <div class="notice notice-info">
      <p><?php esc_html_e( 'Please be aware, your theme also has Tracking Codes section', 'wellweb-seo' ); ?></p>
    </div>
    <?php

  } // check_theme_tracking


  public function tracking_head(){
    $this->print_tracking( 'head' );
  }
  
  public function tracking_body() {
    $this->print_tracking( 'body' );
  }
  
  public function tracking_footer() {
    $this->print_tracking( 'footer' );
  }
  
  
  public function print_tracking( $position ) {
  
    $json = get_option( 'wellweb-seo-tracking' );
  
    $tracking = (array) json_decode( $json );
   
    foreach( $tracking as $item ) {
      // Legacy rows lack a `position` field — default them to footer (preserves prior behavior).
      $item_position = isset( $item->position ) && $item->position !== '' ? $item->position : 'footer';
      if ( $item_position !== $position ) continue;

      $this->print_snippet( (string) $item->code );
    }
  } // print_tracking

  /**
   * Print one tracking snippet the administrator pasted in.
   *
   * Every script element in it is printed through WordPress's script-tag
   * functions, which escape its attributes. Whatever is not a script — a
   * <noscript> fallback, a tracking pixel — is printed as written: escaping it
   * would show the markup instead of running it, which is the whole feature.
   * Saving a snippet requires unfiltered_html and a nonce
   * (wellweb_autosave_tracking_handler), the same trust WordPress gives the
   * Custom HTML block.
   *
   * @param string $code
   */
  private function print_snippet( $code ) {
    $offset = 0;
    if ( preg_match_all( '#<script\b([^>]*)>(.*?)</script\s*>#is', $code, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
      foreach ( $m as $script ) {
        $this->print_raw( substr( $code, $offset, $script[0][1] - $offset ) );
        $attributes = $this->script_attributes( $script[1][0] );
        $body       = $script[2][0];
        if ( isset( $attributes['src'] ) && trim( $body ) === '' ) {
          wp_print_script_tag( $attributes );
        } else {
          unset( $attributes['src'] );
          wp_print_inline_script_tag( $body, $attributes );
        }
        $offset = $script[0][1] + strlen( $script[0][0] );
      }
    }
    $this->print_raw( substr( $code, $offset ) );
  }

  /**
   * A script tag's attributes as name => value (true for a bare attribute).
   *
   * @param string $raw
   * @return array<string,string|bool>
   */
  private function script_attributes( $raw ) {
    $attributes = array();
    if ( preg_match_all( '#([a-zA-Z_:][-a-zA-Z0-9_:.]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?#', $raw, $m, PREG_SET_ORDER ) ) {
      foreach ( $m as $a ) {
        $name = strtolower( $a[1] );
        if ( isset( $a[2] ) && $a[2] !== '' ) {
          $attributes[ $name ] = html_entity_decode( $a[2], ENT_QUOTES );
        } elseif ( isset( $a[3] ) && $a[3] !== '' ) {
          $attributes[ $name ] = html_entity_decode( $a[3], ENT_QUOTES );
        } elseif ( isset( $a[4] ) && $a[4] !== '' ) {
          $attributes[ $name ] = html_entity_decode( $a[4], ENT_QUOTES );
        } else {
          $attributes[ $name ] = true;
        }
      }
    }
    return $attributes;
  }

  /**
   * The non-script part of a snippet, as written (see print_snippet()).
   *
   * @param string $html
   */
  private function print_raw( $html ) {
    if ( trim( $html ) === '' ) {
      return;
    }
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- administrator-supplied tracking markup (noscript / pixel), saved only with unfiltered_html; escaping it would print the markup instead of running it.
    echo $html;
  }



}

WellWeb_Seo_Tracking::init();

/**
 * AJAX handler for saving tracking codes
 */
add_action( 'wp_ajax_wellweb_autosave_tracking', 'wellweb_autosave_tracking_handler' );
function wellweb_autosave_tracking_handler() {
  // Verify nonce
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_tracking_save' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }

  // Check permissions
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }

  // …and `unfiltered_html` on top, because what gets stored here is a raw
  // <script> tag that will run on every page of the site. That is the whole
  // feature — a GA4 or Meta Pixel snippet escaped is a snippet printed as text
  // — and `unfiltered_html` is precisely the capability WordPress has for
  // "may save markup that will be executed".
  //
  // It matters most on multisite, where `manage_options` belongs to every site
  // administrator but `unfiltered_html` belongs only to super admins. Without
  // this, one site's administrator could put JavaScript on their own site that
  // a network owner never sanctioned.
  if ( ! current_user_can( 'unfiltered_html' ) ) {
    wp_send_json_error(
      array(
        'message' => __( 'Saving tracking code needs the unfiltered_html capability. On a multisite network only a super admin has it.', 'wellweb-seo' ),
      ),
      403
    );
  }

  // The rows arrive as a JSON string. wellweb_seo_sanitize_tracking_rows()
  // decodes it and cleans each field; null means it was not a list of rows.
  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wellweb_seo_sanitize_tracking_rows() is the sanitizer.
  $sanitized = wellweb_seo_sanitize_tracking_rows( isset( $_POST['codes'] ) ? wp_unslash( $_POST['codes'] ) : '[]' );

  if ( $sanitized === null ) {
    wp_send_json_error( array( 'message' => __( 'Invalid data format', 'wellweb-seo' ) ), 400 );
  }

  // Save to database as JSON
  $result = update_option( 'wellweb-seo-tracking', wp_json_encode( $sanitized ) );

  if ( $result === false && get_option( 'wellweb-seo-tracking' ) !== wp_json_encode( $sanitized ) ) {
    wp_send_json_error( array( 'message' => __( 'Failed to save', 'wellweb-seo' ) ), 500 );
  }

  wp_send_json_success( array(
    'message' => __( 'Saved', 'wellweb-seo' ),
    'count'   => count( $sanitized ),
  ) );
}

/**
 * Sanitize the stored tracking snippets.
 *
 * The option holds a JSON array of `{code, position}` objects. `code` is a raw
 * analytics snippet and stays verbatim — escaping it prints the tag instead of
 * running it, which is the feature — so the protection is WHO may write it, not
 * what it contains: the AJAX path checks `unfiltered_html`, and this callback
 * enforces the same rule for anything arriving through the Settings API.
 *
 * A user without that capability gets their submission rejected rather than
 * silently stripped, because half a tracking snippet is worse than none.
 *
 * @param mixed $value
 * @return string JSON.
 */
function wellweb_seo_sanitize_tracking_option( $value ) {
  if ( ! current_user_can( 'unfiltered_html' ) ) {
    return (string) get_option( 'wellweb-seo-tracking', '[]' );
  }

  return wp_json_encode( (array) wellweb_seo_sanitize_tracking_rows( $value ) );
}

/**
 * The tracking rows, from a JSON string or an array: each row's position is
 * one of head / body / footer and its code is cleaned by
 * wellweb_seo_sanitize_tracking_code(). Rows without code are dropped.
 *
 * json_decode() is not sanitization — it only changes the shape of whatever
 * arrived — so nothing from the decoded value is kept without going through
 * one of the two calls below.
 *
 * @param mixed $value
 * @return array[]|null Null when $value is not a list of rows at all.
 */
function wellweb_seo_sanitize_tracking_rows( $value ) {
  $decoded = is_string( $value ) ? json_decode( $value, true ) : $value;
  if ( ! is_array( $decoded ) ) {
    return null;
  }

  $clean = array();
  foreach ( $decoded as $row ) {
    if ( ! is_array( $row ) || empty( $row['code'] ) || ! is_string( $row['code'] ) ) {
      continue;
    }
    $code = wellweb_seo_sanitize_tracking_code( $row['code'] );
    if ( $code === '' ) {
      continue;
    }
    $position = isset( $row['position'] ) ? sanitize_key( $row['position'] ) : '';
    $clean[]  = array(
      'code'     => $code,
      'position' => in_array( $position, array( 'head', 'body', 'footer' ), true ) ? $position : 'footer',
    );
  }

  return $clean;
}

/**
 * One tracking snippet.
 *
 * It is script and markup a person with `unfiltered_html` pasted in on
 * purpose, so an HTML filter is the wrong tool: wp_kses() rewrites `<` and `&`
 * inside inline JavaScript and the snippet stops working. What is removed is
 * what no snippet needs — invalid UTF-8 and NUL bytes — and line endings are
 * made uniform.
 *
 * @param string $code
 * @return string
 */
function wellweb_seo_sanitize_tracking_code( $code ) {
  $code = wp_check_invalid_utf8( (string) $code );
  $code = str_replace( "\0", '', $code );
  $code = str_replace( array( "\r\n", "\r" ), "\n", $code );
  return trim( $code );
}
