<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once __DIR__ . "/functions.php";

add_action( 'admin_menu', 'wellweb_seo_sitemap_admin_init', 20 );
function wellweb_seo_sitemap_admin_init(){
  // The real gate is the include in index.php and options.php: when Sitemap
  // is switched off this file is never loaded at all.

  // The nav registers every screen; this declares which module this is and
  // what renders it. See includes/admin-nav.php.
  wellweb_seo_nav_register( 'sitemap', 'wellweb_seo_sitemap_page_cb' );
}

add_action('admin_init', 'wellweb_seo_settings_sitemap_init');
function wellweb_seo_settings_sitemap_init() {

    register_setting( 'wellweb-seo-sitemap', 'wellweb-seo-sitemap', array(
      'type'              => 'array',
      'sanitize_callback' => 'wellweb_seo_sanitize_sitemap_option',
    ) );
    register_setting( 'wellweb-seo-sitemap', 'wellweb-seo-custom-sitemaps', array(
      'type'              => 'array',
      'sanitize_callback' => 'wellweb_seo_sanitize_custom_sitemaps_option',
    ) );

    add_settings_section(
      'wellweb-seo-sitemap-section',
      '',
      'wellweb_seo_settings_sitemap_section',
      'wellweb-seo-sitemap'
    );

    add_settings_section(
      'wellweb-seo-custom-sitemaps-section',
      '',
      'wellweb_seo_custom_sitemaps_section',
      'wellweb-seo-sitemap'
    );

    // sitemap —
    add_settings_field(
      'seo-sitemap-state',
       __('Is Sitemap Active','wellweb-seo'),
      'wellweb_seo_settings_sitemap_state_field',
      'wellweb-seo-sitemap', 
      'wellweb-seo-sitemap-section'
    );

    add_settings_field(
      'seo-sitemap-providers',
       __('Providers','wellweb-seo'),
      'wellweb_seo_settings_sitemap_providers_field',
      'wellweb-seo-sitemap', 
      'wellweb-seo-sitemap-section'
    );

    add_settings_field(
      'seo-sitemap-taxonomies',
       __('Taxonomies','wellweb-seo'),
      'wellweb_seo_settings_sitemap_taxonomies_field',
      'wellweb-seo-sitemap', 
      'wellweb-seo-sitemap-section'
    );

    add_settings_field(
      'seo-sitemap-post-types',
       __('Post Types','wellweb-seo'),
      'wellweb_seo_settings_sitemap_post_types_field',
      'wellweb-seo-sitemap', 
      'wellweb-seo-sitemap-section'
    );
    // end of sitemap


} // wellweb_seo_settings_init

function wellweb_seo_sitemap_page_cb(){

  wp_enqueue_script('wellweb-seo-options-sitemap',
    plugins_url( 'assets/js/options-sitemap.js', __DIR__ ),
    array( 'jquery' ),
    filemtime( plugin_dir_path(__DIR__) . "/assets/js/options-sitemap.js" ),
    true
  );

  wp_localize_script( 'wellweb-seo-options-sitemap', 'wellwebSitemapSettings', array(
    'nonce' => wp_create_nonce( 'wellweb_sitemap_save' ),
    'ajaxUrl' => admin_url( 'admin-ajax.php' )
  ));

  // Custom Sitemaps JS
  wp_enqueue_script('wellweb-seo-options-custom-sitemaps',
    plugins_url( 'assets/js/options-custom-sitemaps.js', __DIR__ ),
    array( 'jquery' ),
    filemtime( plugin_dir_path(__DIR__) . "/assets/js/options-custom-sitemaps.js" ),
    true
  );

  // Custom sitemaps data
  $custom_sitemaps = (array) get_option( 'wellweb-seo-custom-sitemaps', array() );

  // Count URLs per sitemap for display
  $status_codes = (array) get_option( 'wellweb-seo-status-codes', array() );
  foreach ( $custom_sitemaps as &$sm ) {
    $count = 0;
    if ( $sm['source'] === 'status-code' ) {
      $filter = isset( $sm['filter'] ) ? $sm['filter'] : 'all';
      foreach ( $status_codes as $entry ) {
        if ( $filter === 'all' || (string) $entry['code'] === (string) $filter ) {
          $count++;
        }
      }
    }
    $sm['url_count'] = $count;
  }
  unset($sm);

  wp_add_inline_script( 'wellweb-seo-options-custom-sitemaps', 'const wellwebSeoCustomSitemaps = ' . wp_json_encode( array_values( $custom_sitemaps ) ) . ';', 'before' );
  wp_add_inline_script( 'wellweb-seo-options-custom-sitemaps', 'const wellwebSeoCustomSitemapsSettings = ' . wp_json_encode( array(
    'nonce'   => wp_create_nonce( 'wellweb_custom_sitemap_save' ),
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
    'homeUrl' => trailingslashit( home_url() ),
  ) ) . ';', 'before' );

  ?>
  <?php wellweb_seo_admin_page_open( 'sitemap', '', array(
    'meta' => __( 'What WordPress puts in the sitemap, and any extra sitemaps you build yourself.', 'wellweb-seo' ),
  ) ); ?>
  <div class="ww-container ww-container-admin" id="wellweb-sitemap-container">

    <div class="ww-autosave-status" id="sitemap-save-status"></div>

    <?php
    // The panel wrapper is the whole of this screen's styling.
    // `do_settings_sections()` emits a bare run of headings, paragraphs and
    // form-tables with nothing around them, and `.ww-container-admin`
    // deliberately contributes no frame — which is right on screens that bring
    // their own cards and left this one rendering as naked controls flush to
    // the page margin. It looked like a different, older plugin, which is how
    // it was reported.
    //
    // A wrapper div, so no field's `name=""` moves.
    ?>
    <section class="wpds-panel">
      <?php do_settings_sections( 'wellweb-seo-sitemap' ); ?>
    </section>

  </div>

  <?php
  // Outside #wellweb-sitemap-container on purpose: that container's autosave
  // listens to every checkbox inside it, and this one saves through its own form.
  ?>
  <section class="wpds-panel wpds-mt-5">
    <?php wellweb_seo_llmstxt_settings_section(); ?>
  </section>
  <?php wellweb_seo_admin_page_close(); ?>
  <?php

} // wellweb_seo_sitemap_page_cb


function wellweb_seo_settings_sitemap_section(){
  ?>
  <a id="section-sitemap"></a>
  
  <?php if( function_exists('get_sitemap_url') ) : ?>
    <p><?php esc_html_e('Our plugin uses Wordpress core sitemap', 'wellweb-seo' );?></p>

    <p><?php  esc_html_e('Check the current', 'wellweb-seo');?>
      <a href="<?php echo esc_url( get_sitemap_url( 'index' ) );?>" target="_blank">
        sitemap.xml
      </a>
    </p>
  
  <?php else: ?>

  <div class="wpds-notice wpds-notice--warn">
    <?php esc_html_e( 'Your version of WordPress does not implement automatic sitemap generation.', 'wellweb-seo' ); ?>
  </div>

  <?php endif;
  
}


function wellweb_seo_settings_sitemap_state_field(){
  $sitemap = get_option('wellweb-seo-sitemap', wellweb_seo_settings_sitemap_default() );
  $toggle = isset( $sitemap['state'] ) ? (bool) $sitemap['state'] : true;
  
  ?>
  <div class="ww-fields">
    <label class="ww-field" for="wellweb-seo-sitemap-toggle-on">
      <input type="radio" id="wellweb-seo-sitemap-toggle-on" 
      name="wellweb-seo-sitemap[state]" value="1" <?php if( $toggle ) echo 'checked';?>/>
      <?php esc_html_e( 'On', 'wellweb-seo' );?>
    </label>
    
    <label class="ww-field" for="wellweb-seo-sitemap-toggle-off">
      <input type="radio" id="wellweb-seo-sitemap-toggle-off" name="wellweb-seo-sitemap[state]" value="0" <?php if( !$toggle ) echo 'checked';?>/>
      <?php esc_html_e( 'Off', 'wellweb-seo' );?>
    </label>
  </div>

<?php
} // wellweb_seo_settings_sitemap_state_field

function wellweb_seo_settings_sitemap_providers_field(){
  //wp_enqueue_script( 'wellweb-seo-post-types', plugins_url( "assets/js/post-types.js", __DIR__ ), array('jquery'), filemtime( plugin_dir_path( __FILE__ ) . "../assets/js/post-types.js" ), true );

  if( !function_exists('wp_get_sitemap_providers') ) {
    ?>
    <div class="wpds-notice wpds-notice--warn">
      <?php esc_html_e( 'Your WordPress version does not implement sitemap providers.', 'wellweb-seo' ); ?>
    </div>
    <?php
    return;
  }

  remove_filter('wp_sitemaps_add_provider', 'wellweb_seoheaders_sitemap_exclude_providers', 10 );
  $providers = wp_get_sitemap_providers();

  $sitemap = get_option('wellweb-seo-sitemap', wellweb_seo_settings_sitemap_default() );
  $active = isset($sitemap['providers']) ? $sitemap['providers'] : array();

  
  ?>
  <p class="wpds-hint"><?php esc_html_e( 'Tick all that should be added to the sitemap.', 'wellweb-seo' );?></p>

  <div id="wellweb-seo-sitemap-providers-list">
    
    <ul>
    <?php
    foreach( $providers as $name => $provider ):
      ?>
      <li>
        <label class="ww-field" for="wellweb-seo-sitemap-provider-<?php echo esc_attr($name);?>">
          <input type="checkbox" 
                  id="wellweb-seo-sitemap-provider-<?php echo esc_attr($name);?>" 
                  name="wellweb-seo-sitemap[providers][]" 
                  value="<?php echo esc_attr($name)?>" 
                  <?php if( in_array( $name, $active ) ) { echo 'checked'; }?>/>

          <span><?php echo esc_html( $name );?></span>

        </label>
      </li>
      <?php 
    endforeach;
    ?>
    </ul>

  </div>


  <?php
} // wellweb_seo_settings_sitemap_providers_field


function wellweb_seo_settings_sitemap_taxonomies_field(){
  //wp_enqueue_script( 'wellweb-seo-post-types', plugins_url( "assets/js/post-types.js", __DIR__ ), array('jquery'), filemtime( plugin_dir_path( __FILE__ ) . "../assets/js/post-types.js" ), true );

  $taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
  $taxonomies = function_exists( 'is_taxonomy_viewable' ) ? array_filter( $taxonomies, 'is_taxonomy_viewable' ) : array();

  $sitemap = get_option('wellweb-seo-sitemap', wellweb_seo_settings_sitemap_default() );
  $active = isset($sitemap['taxonomies']) ? $sitemap['taxonomies'] : array();

  
  ?>
  <p class="wpds-hint"><?php esc_html_e( 'Tick all that should be added to the sitemap.', 'wellweb-seo' );?></p>

  <div id="wellweb-seo-sitemap-taxonomies-list">
    
    <ul>
    <?php
    foreach( $taxonomies as $taxonomy ):
      ?>
      <li>
        <label class="ww-field" for="wellweb-seo-sitemap-taxonomy-<?php echo esc_attr($taxonomy->name);?>">
          <input type="checkbox" 
                  id="wellweb-seo-sitemap-taxonomy-<?php echo esc_attr($taxonomy->name);?>" 
                  name="wellweb-seo-sitemap[taxonomies][]" 
                  value="<?php echo esc_attr($taxonomy->name)?>" 
                  <?php if( in_array( $taxonomy->name, $active ) ) { echo 'checked'; }?>/>

          <span><?php echo esc_html( $taxonomy->labels->singular_name );?></span>

          &nbsp;&times;&nbsp;
          <strong><?php echo esc_html( $taxonomy->name );?></strong>

        </label>
      </li>
      <?php 
    endforeach;
    ?>
    </ul>

  </div>


  <?php
} // wellweb_seo_settings_sitemap_taxonomies_field

function wellweb_seo_settings_sitemap_post_types_field(){
  //wp_enqueue_script( 'wellweb-seo-post-types', plugins_url( "assets/js/post-types.js", __DIR__ ), array('jquery'), filemtime( plugin_dir_path( __FILE__ ) . "../assets/js/post-types.js" ), true );

  $types  = get_post_types( array('public' => true), 'objects' );
  
  $sitemap = get_option('wellweb-seo-sitemap', wellweb_seo_settings_sitemap_default() );
  $active = isset($sitemap['post-types']) ? $sitemap['post-types'] : array();

  ?>
  <p class="wpds-hint"><?php esc_html_e( 'Tick all that should be added to the sitemap.', 'wellweb-seo' );?></p>

  <div id="wellweb-seo-sitemap-post-types-list">
    
    <ul>
    <?php
    foreach( $types as $type ):
      ?>
      <li>
        <label class="ww-field" for="wellweb-seo-sitemap-post-type-<?php echo esc_attr($type->name);?>">
          <input type="checkbox" 
                  id="wellweb-seo-sitemap-post-type-<?php echo esc_attr($type->name);?>" 
                  name="wellweb-seo-sitemap[post-types][]" 
                  value="<?php echo esc_attr($type->name)?>" 
                  <?php if( in_array( $type->name, $active ) ) { echo 'checked'; }?>/>

          <span><?php echo esc_html( $type->labels->singular_name );?></span>

          &nbsp;&times;&nbsp;
          <strong><?php echo esc_html( $type->name );?></strong>

        </label>
      </li>
      <?php 
    endforeach;
    ?>
    </ul>

  </div>


  <?php
} // wellweb_seo_settings_sitemap_post_types_field


function wellweb_seo_settings_sitemap_default(){

  $providers = function_exists('wp_get_sitemap_providers') ? wp_get_sitemap_providers() : array();

  $taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
  $taxonomies = function_exists('is_taxonomy_viewable') ? array_filter( $taxonomies, 'is_taxonomy_viewable' ) : array();

  $types  = get_post_types( array('public' => true), 'objects' );


  return array(
    'state'      => true,
    'providers'  => array_keys( $providers ),
    'taxonomies' => array_map( function($item){ return $item->name; }, $taxonomies ),
    'post-types' => array_map( function($item){ return $item->name; }, $types )
  );
}

/**
 * AJAX handler for saving sitemap settings
 */
add_action( 'wp_ajax_wellweb_autosave_sitemap', 'wellweb_autosave_sitemap_handler' );
function wellweb_autosave_sitemap_handler() {
  // Verify nonce
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_sitemap_save' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }

  // Check permissions
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }

  // Get and validate data
  $data = array();

  // State (boolean)
  $data['state'] = isset( $_POST['state'] ) && $_POST['state'] === '1';

  // Providers (array of strings)
  $data['providers'] = array();
  if ( isset( $_POST['providers'] ) && is_array( $_POST['providers'] ) ) {
    foreach ( array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['providers'] ) ) as $provider ) {
      $data['providers'][] = sanitize_text_field( $provider );
    }
  }

  // Taxonomies (array of strings)
  $data['taxonomies'] = array();
  if ( isset( $_POST['taxonomies'] ) && is_array( $_POST['taxonomies'] ) ) {
    foreach ( array_map( 'sanitize_key', wp_unslash( (array) $_POST['taxonomies'] ) ) as $taxonomy ) {
      $data['taxonomies'][] = sanitize_text_field( $taxonomy );
    }
  }

  // Post types (array of strings)
  $data['post-types'] = array();
  if ( isset( $_POST['post_types'] ) && is_array( $_POST['post_types'] ) ) {
    foreach ( array_map( 'sanitize_key', wp_unslash( (array) $_POST['post_types'] ) ) as $type ) {
      $data['post-types'][] = sanitize_text_field( $type );
    }
  }

  // Save to database
  $result = update_option( 'wellweb-seo-sitemap', $data );

  if ( $result === false && get_option( 'wellweb-seo-sitemap' ) !== $data ) {
    wp_send_json_error( array( 'message' => __( 'Failed to save', 'wellweb-seo' ) ), 500 );
  }

  wp_send_json_success( array( 'message' => __( 'Saved', 'wellweb-seo' ) ) );
}


/**
 * Custom Sitemaps admin section
 */
function wellweb_seo_custom_sitemaps_section() {
  ?>
  <div id="wellweb-seo-custom-sitemaps">

    <h3 class="wellweb-section-head"><?php esc_html_e('Custom Sitemaps', 'wellweb-seo');?></h3>
    <p class="wpds-hint wpds-mb-4">
      <?php esc_html_e('Create named sitemaps from URL sources (e.g., all 410 URLs). Served as live XML.', 'wellweb-seo');?>
    </p>

    <!-- Create form -->
    <div class="custom-sitemap-create ww-card wpds-mb-5">
      <h4 class="wpds-mb-3"><?php esc_html_e('Create Custom Sitemap', 'wellweb-seo');?></h4>
      <div class="ww-grid ww-grid-cols-2 ww-gap-2">
        <label class="ww-field ww-field-labeled">
          <input type="text" class="wpds-input cs-name" placeholder="<?php esc_attr_e( 'e.g., 410 Gone URLs', 'wellweb-seo' );?>" />
          <span class="ww-field-label"><?php esc_html_e('Name', 'wellweb-seo');?></span>
        </label>
        <label class="ww-field ww-field-labeled">
          <select class="wpds-select cs-source">
            <option value="status-code"><?php esc_html_e('Status Code URLs', 'wellweb-seo');?></option>
          </select>
          <span class="ww-field-label"><?php esc_html_e('Source', 'wellweb-seo');?></span>
        </label>
        <label class="ww-field ww-field-labeled">
          <select class="wpds-select cs-filter">
            <option value="all"><?php esc_html_e('All Codes', 'wellweb-seo');?></option>
            <option value="404">404 Not Found</option>
            <option value="410">410 Gone</option>
            <option value="451">451 Legal</option>
            <option value="503">503 Unavailable</option>
          </select>
          <span class="ww-field-label"><?php esc_html_e('Filter', 'wellweb-seo');?></span>
        </label>
        <label class="ww-field wpds-self-end">
          <input type="checkbox" class="cs-in-index" value="1" />
          <span><?php esc_html_e('Include in sitemap index', 'wellweb-seo');?></span>
        </label>
      </div>
      <div class="wpds-mt-3">
        <button type="button" class="wpds-btn cs-create-btn"><?php esc_html_e( 'Create sitemap', 'wellweb-seo' );?></button>
      </div>
    </div>

    <!-- List -->
    <div class="custom-sitemaps-summary">
      <span><strong class="custom-sitemaps-count">0</strong> <?php esc_html_e('custom sitemaps', 'wellweb-seo');?></span>
    </div>

    <table class="wellweb-seo-custom-sitemaps-table">
      <thead>
        <tr>
          <th class="--name"><?php esc_html_e('Name', 'wellweb-seo');?></th>
          <th class="--source"><?php esc_html_e('Source', 'wellweb-seo');?></th>
          <th class="--url"><?php esc_html_e('URL', 'wellweb-seo');?></th>
          <th class="--count"><?php esc_html_e('URLs', 'wellweb-seo');?></th>
          <th class="--active"><?php esc_html_e('Active', 'wellweb-seo');?></th>
          <th class="--actions"></th>
        </tr>
      </thead>
      <tbody class="custom-sitemaps-body">
        <!-- Rendered by JS -->
      </tbody>
    </table>

  </div>
  <?php
}


/**
 * AJAX handler for saving custom sitemaps
 */
add_action( 'wp_ajax_wellweb_custom_sitemap_save', 'wellweb_custom_sitemap_save_handler' );
function wellweb_custom_sitemap_save_handler() {
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_custom_sitemap_save' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }

  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }

  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every string in it is sanitised by wellweb_seo_decode_json_input().
  $sitemaps = wellweb_seo_decode_json_input( isset( $_POST['sitemaps'] ) ? wp_unslash( $_POST['sitemaps'] ) : '[]' );

  if ( $sitemaps === null ) {
    wp_send_json_error( array( 'message' => __( 'Invalid data format', 'wellweb-seo' ) ), 400 );
  }

  $sanitized = array();
  foreach ( (array) $sitemaps as $sitemap ) {
    if ( empty( $sitemap['name'] ) || empty( $sitemap['slug'] ) ) {
      continue;
    }

    $sanitized[] = array(
      'id'       => sanitize_text_field( $sitemap['id'] ?? wp_generate_uuid4() ),
      'name'     => sanitize_text_field( $sitemap['name'] ),
      'slug'     => sanitize_title( $sitemap['slug'] ),
      'source'   => sanitize_text_field( $sitemap['source'] ?? 'status-code' ),
      'filter'   => sanitize_text_field( $sitemap['filter'] ?? 'all' ),
      'active'   => ! empty( $sitemap['active'] ),
      'in_index' => ! empty( $sitemap['in_index'] ),
      'created'  => sanitize_text_field( $sitemap['created'] ?? gmdate('c') ),
      'modified' => sanitize_text_field( $sitemap['modified'] ?? gmdate('c') ),
    );
  }

  $result = update_option( 'wellweb-seo-custom-sitemaps', $sanitized );

  if ( $result === false && get_option( 'wellweb-seo-custom-sitemaps' ) !== $sanitized ) {
    wp_send_json_error( array( 'message' => __( 'Failed to save', 'wellweb-seo' ) ), 500 );
  }

  wp_send_json_success( array(
    'message' => __( 'Saved', 'wellweb-seo' ),
    'count'   => count( $sanitized ),
  ) );
}

/**
 * Sanitize the sitemap settings array.
 *
 * Shape: `state` is on/off, and `providers`, `taxonomies` and `post-types` are
 * lists of slugs. Every one is a key, so sanitize_key() is the right width —
 * nothing here is free text and nothing is rendered as HTML.
 *
 * @param mixed $value
 * @return array
 */
function wellweb_seo_sanitize_sitemap_option( $value ) {
  if ( ! is_array( $value ) ) {
    return array();
  }

  $clean = array();

  if ( isset( $value['state'] ) ) {
    $clean['state'] = sanitize_key( $value['state'] );
  }

  foreach ( array( 'providers', 'taxonomies', 'post-types' ) as $list ) {
    if ( ! isset( $value[ $list ] ) || ! is_array( $value[ $list ] ) ) {
      continue;
    }
    $clean[ $list ] = array_values( array_filter( array_map( 'sanitize_key', $value[ $list ] ) ) );
  }

  return $clean;
}

/**
 * Sanitize the custom sitemap definitions.
 *
 * Rows also carry `id`, `active`, `created` and `modified`; those are preserved
 * and filtered as text rather than dropped, because a callback that keeps only
 * the fields it names deletes the rest on every save.
 *
 * @param mixed $value
 * @return array
 */
function wellweb_seo_sanitize_custom_sitemaps_option( $value ) {
  if ( ! is_array( $value ) ) {
    return array();
  }

  $types = array(
    'slug'   => 'title',
    'source' => 'key',
    'filter' => 'key',
    'limit'  => 'int',
    'id'     => 'int',
  );

  $clean = array();
  foreach ( $value as $index => $row ) {
    $row = wellweb_seo_sanitize_row( $row, $types );
    if ( $row ) {
      $clean[ $index ] = $row;
    }
  }

  return $clean;
}
