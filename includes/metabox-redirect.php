<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once __DIR__ . "/functions.php";

add_action( 'admin_init', 'wellweb_seoheaders_meta_redirect_init' );
function wellweb_seoheaders_meta_redirect_init(){
  $isOn = (bool) get_option( 'wellweb-seo-toggle', true );

  if( !$isOn ) return;

  // The sidebar box is gone (docs/plans/the-redesign.md §9): a redirect is a
  // per-page fact, and it renders as a collapsed row inside the one SEO box —
  // see wellweb_seo_render_page_facts() in metabox-headers.php. The editor,
  // its save handler and the search AJAX below are unchanged.

}


function wellweb_seoheaders_redirect_add_meta_box( $post_type, $the_post ){

  add_meta_box( 'wellweb-seo-redirect', __('Redirect','wellweb-seo'), 'wellweb_seoredirect_meta_editor', null, 'side', 'default', null );

}


function wellweb_seoredirect_meta_editor( $post ){

  wp_enqueue_script( 'wellweb-seo-redirect', plugins_url( "assets/js/redirect.js", __DIR__ ), array('jquery'), filemtime( plugin_dir_path( __FILE__ ) . "../assets/js/redirect.js" ), true );

  // Pass nonce to JavaScript for AJAX security
  wp_localize_script( 'wellweb-seo-redirect', 'wellwebRedirectSettings', array(
    'nonce' => wp_create_nonce( 'wellweb_redirect_search' ),
    'ajaxUrl' => admin_url( 'admin-ajax.php' )
  ));

  $meta = get_post_meta( $post->ID, 'wellweb-seo-redirect', true );

  if( empty( $meta ) ) {

    $meta = array( 
      'code'  => null,
      'to'    => null,
      'label' => ''
    );

  }
  else {

    if( preg_match( '/^\d+$/', $meta['to']) ) {
      // it's a post
      $to = get_post( $meta['to'] );

      if( !$to ) {
        /* translators: %d: the post or page ID the redirect points at. */
        $meta['label'] = sprintf( __( 'Post/page %d not found', 'wellweb-seo' ), intval( $meta['to'] ) );
      }
      else {
        $url = esc_url( get_the_permalink( $to ) );
        $meta['label'] = "<a href='" . esc_attr( $url ) . "' target='_blank'><code>" . esc_html( $to->post_type ) . "</code> " . esc_html( $to->post_title ) . "</a>";
      }
    }
    else {
      $meta['label'] = "<a href='" . esc_attr( esc_url( $meta['to'] ) ) . "' target='_blank'><code>URL</code> " . esc_html( $meta['to'] ) . "</a>";
    }

  }

  $codes = array(
    ''    => 'NONE',
    '300' => '300 Multiple Choices',
    '301' => '301 Moved Permanently',
    '302' => '302 Found',
    '303' => '303 See Other',
    '304' => '304 Not Modified',
    '305' => '305 Use Proxy',
    '306' => '306',
    '307' => '307 Temporary Redirect',
  );

  ?>
  <div class="wellweb-seo-redirect">

    <input type="hidden" name="seo-redirect-hidden" value="true" />
    <?php wp_nonce_field( 'wellweb_seo_redirect_save', 'wellweb_seo_redirect_nonce' ); ?>

    <button class="wellweb-seo-redirect--toggle <?php echo !empty($meta['code']) ? '--is-on' : ''; ?>">
      
      <span class="--on"><?php esc_html_e( 'Redirect', 'wellweb-seo' )?></span>
      <span class="--off"><?php esc_html_e( 'Don\'t Redirect', 'wellweb-seo' )?></span>

    </button>
  
    <div class="wellweb-seo-redirect--config">
      <div>
        HTTP code:<br>

        <select name="wellweb-seo-redirect[code]" class="wellweb-seo-redirect--code">
          <?php foreach( $codes as $code => $label ): ?>

            <option value="<?php echo esc_attr( $code );?>" <?php selected( $meta['code'], $code );?>>
              <?php echo esc_html( $label );?>
            </option>

          <?php endforeach; ?>
        </select>
      </div>
      
      <br>

      <div>
        Redirect to:<br>

        <div class="wellweb-seo-redirect--to">
          <p class="wellweb-seo-redirect--label"><?php echo wp_kses_post( $meta['label'] );?></p>

          <input type="hidden" name="wellweb-seo-redirect[to]" 
                  class="wellweb-seo-redirect--input"
                  value="<?php echo esc_attr( $meta['to'] );?>" />

          <input type="search" name="wellweb-seo-redirect[search]" 
            class="wellweb-seo-redirect--search"
            placeholder="Where to redirect?" value="" />
          
          <span class="dashicons dashicons-update"></span>
          
          <ul class="wellweb-seo-redirect--list"></ul>
        </div>
      </div>
    </div>

  </div>
  <?php

} // wellweb_seoredirect_meta_editor


add_action( 'save_post', 'wellweb_seoredirect_meta_save', 10, 3 );
function wellweb_seoredirect_meta_save( $post_id, $post, $update ) {
  // check if this is a revision
  if ( $parent_id = wp_is_post_revision( $post_id ) )
    return;

  // fix for quick edit - skip if our hidden field is not present
  if( empty($_POST['seo-redirect-hidden']) )
    return;

  // Verify nonce for security
  if( !isset($_POST['wellweb_seo_redirect_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wellweb_seo_redirect_nonce'] ) ), 'wellweb_seo_redirect_save' ) )
    return;

  // Check user capability
  if( !current_user_can( 'edit_post', $post_id ) )
    return;

  // Sanitize redirect data
  $sanitized = array(
    'code' => isset( $_POST['wellweb-seo-redirect']['code'] ) ? absint( wp_unslash( $_POST['wellweb-seo-redirect']['code'] ) ) : '',
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wellweb_seo_sanitize_redirect_target() is the sanitizer: a post ID via absint(), anything else via esc_url_raw().
    'to'   => isset( $_POST['wellweb-seo-redirect']['to'] ) ? wellweb_seo_sanitize_redirect_target( wp_unslash( $_POST['wellweb-seo-redirect']['to'] ) ) : '',
  );

  update_post_meta( $post_id, 'wellweb-seo-redirect', wp_slash( $sanitized ) );

} // 


add_action( 'created_category', 'wellweb_seoredirect_taxonomy_meta_save', 10, 2 );
add_action( 'edited_category', 'wellweb_seoredirect_taxonomy_meta_save', 10, 2 );
add_action( 'created_post_tag', 'wellweb_seoredirect_taxonomy_meta_save', 10, 2 );
add_action( 'edited_post_tag', 'wellweb_seoredirect_taxonomy_meta_save', 10, 2 );
function wellweb_seoredirect_taxonomy_meta_save( $term_id, $term_taxonomy_id, $args = [] ) {
  // fix for quick edit - skip if our hidden field is not present
  if( empty($_POST['seo-redirect-hidden']) )
    return;

  // Verify nonce for security
  if( !isset($_POST['wellweb_seo_redirect_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wellweb_seo_redirect_nonce'] ) ), 'wellweb_seo_redirect_save' ) )
    return;

  // Check user capability
  if( !current_user_can( 'manage_categories' ) )
    return;

  // Sanitize redirect data
  $sanitized = array(
    'code' => isset( $_POST['wellweb-seo-redirect']['code'] ) ? absint( wp_unslash( $_POST['wellweb-seo-redirect']['code'] ) ) : '',
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wellweb_seo_sanitize_redirect_target() is the sanitizer: a post ID via absint(), anything else via esc_url_raw().
    'to'   => isset( $_POST['wellweb-seo-redirect']['to'] ) ? wellweb_seo_sanitize_redirect_target( wp_unslash( $_POST['wellweb-seo-redirect']['to'] ) ) : '',
  );

  update_term_meta( $term_id, 'wellweb-seo-redirect', wp_slash( $sanitized ) );
}


add_action('wp_ajax_wellweb-seo-post-search', 'wellweb_seo_post_search' );
function wellweb_seo_post_search(){

  // Verify nonce
  if( !isset($_REQUEST['nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ), 'wellweb_redirect_search' ) ) {
    wp_send_json_error( __('Security check failed', 'wellweb-seo') );
  }

  if( !current_user_can( 'edit_posts' ) ) {
    wp_send_json_error( __('Not allowed', 'wellweb-seo') );
  }

  $search = isset($_REQUEST['search']) ? sanitize_text_field( wp_unslash( $_REQUEST['search'] ) ) : '';
  $search = trim( $search );

  if( empty($search) ) {
    wp_send_json( array() );
    wp_die();
  }

  $args = array(
    's' => $search,
    'post_type' => 'any',
    'posts_per_page' => 50
  );

  $posts = get_posts( $args );

  $list = array();

  foreach( $posts as $item ) {
    $list[] = array(
      'ID'  => $item->ID,
      'url' => get_the_permalink( $item ),
      'post_title' => esc_html( $item->post_title ),
      'post_type'  => esc_html( $item->post_type )
    );
  }

  wp_send_json( $list );
  wp_die();
} // wellweb_seo_post_search
