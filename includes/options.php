<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once __DIR__ . "/functions.php";

/**
 * The three Well Web plugins share one top-level admin menu, under the slug
 * 'wellweb'. Whichever of them loads first creates it; the rest find it and
 * hang their own page off it. SEO used to create a separate 'wellweb-seo'
 * parent with the same "Well Web" label, so installing it next to Notify or
 * Multi-lang put two identical "Well Web" items in the sidebar.
 */
/*
 * The admin menu moved to includes/admin-nav.php.
 *
 * It used to build one submenu item under a shared "Well Web" parent, with the
 * six sections rendered as a pill row inside each page. That produced four
 * things on screen all saying where you were: a section eyebrow, an H1, a pill
 * row, and a tab row — the last two boxed and full-width and near-identical, so
 * they competed instead of nesting. One sidebar item was not worth that.
 *
 * The sections are sidebar items now, under this plugin's own top-level menu,
 * which is what WordPress plugins of this size do and what leaves exactly one
 * tab bar inside the page. Every page slug is unchanged, so every existing link
 * and bookmark resolves; only which sidebar group they appear under moved.
 */

add_action( 'admin_menu', 'wellweb_seoheaders_admin_init', 20 );
function wellweb_seoheaders_admin_init(){
  // Kept because half the plugin's links are built from it.
  if ( ! defined( 'WELLWEB_SEO_SUBMENU_SLUG' ) ) {
    define( 'WELLWEB_SEO_SUBMENU_SLUG', 'wellweb-seo-settings' );
  }

  wellweb_seo_nav_register( 'general', 'wellweb_seo_settings_page_cb' );
}

/**
 * The menu icon, as a data URI so it needs no HTTP request and no colour
 * correction — `currentColor` makes WordPress's own admin scheme handle the
 * active and hover states.
 *
 * @return string
 */
function wellweb_seo_menu_icon() {
  return 'data:image/svg+xml;base64,' . base64_encode( '<svg viewBox="0 0 18 18" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" fill-rule="evenodd" clip-rule="evenodd" d="M2.75 0.75C1.64543 0.75 0.75 1.64543 0.75 2.75V15.25C0.75 16.3546 1.64543 17.25 2.75 17.25H15.25C16.3546 17.25 17.25 16.3546 17.25 15.25V2.75C17.25 1.64543 16.3546 0.75 15.25 0.75H2.75ZM6.30887 6.34001C6.18691 6.06262 5.84088 5.92769 5.53599 6.03865C5.2311 6.14961 5.08281 6.46443 5.20476 6.74183L7.36687 11.6596C7.45716 11.865 7.67579 11.9997 7.91892 11.9997C8.16205 11.9997 8.38068 11.865 8.47097 11.6596L10.081 7.99749L11.6911 11.6596C11.7814 11.865 12 11.9997 12.2431 11.9997C12.4863 11.9997 12.7049 11.865 12.7952 11.6596L14.9573 6.74183C15.0792 6.46443 14.9309 6.14961 14.6261 6.03865C14.3212 5.92769 13.9751 6.06262 13.8532 6.34001L12.2431 10.0021L10.6331 6.34001C10.5428 6.13463 10.3242 5.99996 10.081 5.99996C9.8379 5.99996 9.61927 6.13463 9.52897 6.34001L7.91892 10.0021L6.30887 6.34001ZM3.37391 6.03874C3.6788 5.92779 4.02483 6.06271 4.14679 6.3401L6.30889 11.2579C6.43085 11.5353 6.28255 11.8501 5.97766 11.9611C5.67277 12.072 5.32674 11.9371 5.20479 11.6597L3.04268 6.74192C2.92073 6.46452 3.06902 6.1497 3.37391 6.03874ZM14.9516 11.0741C14.8131 10.7281 14.4204 10.5598 14.0744 10.6982C13.7283 10.8366 13.56 11.2293 13.6984 11.5754C13.8368 11.9214 14.2296 12.0897 14.5756 11.9513C14.9217 11.8129 15.09 11.4202 14.9516 11.0741Z"/></svg>' );
}

/*
 * `wellweb_seo_remove_mirrored_parent_item()` lived here. It stripped the
 * duplicate first item WordPress mirrors into a top-level menu's own submenu,
 * which mattered while this plugin hung off the shared "Well Web" parent that
 * Notify and Multi-lang also use. This plugin has its own top-level menu now
 * and admin-nav.php names that first item deliberately, so there is nothing to
 * strip — and stripping it would remove a real section.
 */

add_action( 'admin_enqueue_scripts', 'wellweb_seoheaders_admin_scripts' );
function wellweb_seoheaders_admin_scripts(){
  $screen = get_current_screen();
 
  // `wellweb-seo-menu` (assets/js/options-menu.js) is gone. It reached into
  // #adminmenu on every screen and forced two things that are no longer true:
  // that the SEO screens live under the shared "Well Web" parent, and that the
  // dashboard link is the current one. The result was that landing on any
  // screen without its own sidebar row highlighted "Well Web" — a different
  // plugin's menu — and left this one collapsed, so there was no visible way
  // back. Highlighting is settled server-side now by the `parent_file` and
  // `submenu_file` filters in admin-nav.php, which know which section a screen
  // belongs to instead of guessing from the URL.

  // media uploader script
  wp_register_script(
    'wellweb-seo-media',
    plugins_url( 'assets/js/media-uploader.js', __DIR__ ),
    array( 'jquery' ),
    filemtime( plugin_dir_path(__DIR__) . '/assets/js/media-uploader.js' ),
    true
  );

  // Every SEO screen slug starts with wellweb-seo-; 'toplevel_page_wellweb' is
  // the shared parent's own page, which renders this plugin's settings when SEO
  // is the plugin that registered the parent. $screen is null on the handful of
  // admin requests that run before the screen is set up.
  $screen_id = $screen ? (string) $screen->id : '';
  if( $screen_id === 'toplevel_page_wellweb' || preg_match( '/wellweb-seo/', $screen_id ) ) {
    // main.css is folded into wpds.css, which admin-styles.php enqueues on
    // every one of this plugin's screens.
    wellweb_seo_enqueue_wpds();

    // enable WP media and our picker
    if( function_exists('wp_enqueue_media') ) { wp_enqueue_media(); }
    wp_enqueue_script( 'wellweb-seo-media' );
  }
} // wellweb_seoheaders_admin_scripts

add_action('admin_init', 'wellweb_seo_settings_init');
function wellweb_seo_settings_init() {

    // register_setting( string $option_group, string $option_name, array $args = array( type => 'string', 'boolean', 'integer', 'number' ) )
    register_setting( 'wellweb-seo-settings', 'wellweb-seo-toggle', array(
        'type' => 'boolean',
        'default' => true,
        'sanitize_callback' => 'wellweb_seo_sanitize_checkbox'
    ) );
    register_setting( 'wellweb-seo-settings', 'wellweb-seo-post-types', array(
        'type' => 'string',
        'default' => '[]',
        'sanitize_callback' => 'sanitize_text_field'
    ) );
    register_setting( 'wellweb-seo-settings', 'wellweb-seo-terms', array(
        'type' => 'string',
        'default' => '[]',
        'sanitize_callback' => 'sanitize_text_field'
    ) );
    register_setting( 'wellweb-seo-settings', 'wellweb-seo-robots', array(
        'type' => 'string',
        'default' => '',
        'sanitize_callback' => 'sanitize_textarea_field'
    ) );

    // Google service account (Search Console)
    register_setting( 'wellweb-seo-settings', 'wellweb-seo-gsc-service-account', array(
        'type' => 'string',
        'sanitize_callback' => 'wellweb_seo_sanitize_service_account_json'
    ) );

    // JSON-LD site entity settings
    // Brand entity (Organization/Person) settings are registered on the
    // Brand & Reviews page (includes/options-brand.php) and saved there.

    // add_settings_section( string $id, string $title, callable $callback, string $page )
    add_settings_section(
      'wellweb-seo-general-section',
      '',
      'wellweb_seo_settings_general_section',
      'wellweb-seo-settings'
    );

    add_settings_field(
      'seo-toggle',
       __('Use Well Web SEO plugin','wellweb-seo'),
      'wellweb_seo_settings_toggle_field',
      'wellweb-seo-settings', 'wellweb-seo-general-section'
    );

    // API keys —
    add_settings_field(
      'seo-gsc-service-account',
       __('Search Console service account','wellweb-seo'),
      'wellweb_seo_settings_gsc_service_account_field',
      'wellweb-seo-settings', 'wellweb-seo-general-section'
    );

    // API keys end

    // (Brand entity fields are now on the Brand & Reviews page —
    //  see includes/options-brand.php.)

    // post types —
    add_settings_field(
      'seo-post-types',
       __('Post types','wellweb-seo'),
      'wellweb_seo_settings_posttype_field',
      'wellweb-seo-settings', 'wellweb-seo-general-section'
    );
    // end of post types

    add_settings_field(
      'seo-terms',
       __('Terms','wellweb-seo'),
      'wellweb_seo_settings_terms_field',
      'wellweb-seo-settings', 'wellweb-seo-general-section'
    );


    // robots.txt —
    add_settings_field(
      'seo-robots',
       __('Robots.txt','wellweb-seo'),
      'wellweb_seo_settings_robots_field',
      'wellweb-seo-settings', 'wellweb-seo-general-section'
    );
    // end of robots.txt

    // Telemetry —
    add_settings_field(
      'seo-telemetry',
       __('Usage Analytics','wellweb-seo'),
      'wellweb_seo_settings_telemetry_field',
      'wellweb-seo-settings', 'wellweb-seo-general-section'
    );
    // end of Telemetry

    // (Title formula defaults moved to SEO Templates page — see includes/options-templates.php)
    // (Reviews moved to Brand & Reviews page — see includes/options-brand.php)

} // wellweb_seo_settings_init


function wellweb_seo_settings_reviews_field(){
  $config = (array) get_option( 'wellweb-seo-reviews', array() );
  $enabled = !empty( $config['enabled'] );
  $source  = isset($config['source']) ? $config['source'] : 'google';

  $google_place    = isset($config['google_place_id']) ? $config['google_place_id'] : '';
  $yelp_id         = isset($config['yelp_business_id']) ? $config['yelp_business_id'] : '';
  $tp_id           = isset($config['trustpilot_business_unit_id']) ? $config['trustpilot_business_unit_id'] : '';
  $manual_rating   = isset($config['manual_rating']) ? $config['manual_rating'] : '';
  $manual_count    = isset($config['manual_count']) ? $config['manual_count'] : '';

  $google_key_set    = !empty( wellweb_seo_get_api_key( 'wellweb-seo-google-places-api-key' ) );
  $yelp_key_set      = !empty( wellweb_seo_get_api_key( 'wellweb-seo-yelp-api-key' ) );
  $trustpilot_key_set = !empty( wellweb_seo_get_api_key( 'wellweb-seo-trustpilot-api-key' ) );

  $aggregate = function_exists('wellweb_seo_get_reviews_aggregate') ? wellweb_seo_get_reviews_aggregate() : null;
  ?>
  <fieldset class="wellweb-reviews-settings wpds-measure">
    <label class="wellweb-radio--block wpds-mb-3">
      <input type="checkbox" name="wellweb-seo-reviews[enabled]" value="1" <?php checked( $enabled );?> />
      <?php esc_html_e( 'Inject aggregateRating into Organization/Person schema', 'wellweb-seo' );?>
    </label>

    <p>
      <label>
        <strong><?php esc_html_e( 'Source', 'wellweb-seo' );?>:</strong>
      </label>
      <select name="wellweb-seo-reviews[source]" id="wellweb-reviews-source" class="wpds-select">
        <option value="google"     <?php selected( $source, 'google' );?>><?php esc_html_e( 'Google Business (Places API)', 'wellweb-seo' );?></option>
        <option value="yelp"       <?php selected( $source, 'yelp' );?>><?php esc_html_e( 'Yelp Fusion', 'wellweb-seo' );?></option>
        <option value="trustpilot" <?php selected( $source, 'trustpilot' );?>><?php esc_html_e( 'Trustpilot', 'wellweb-seo' );?></option>
        <option value="manual"     <?php selected( $source, 'manual' );?>><?php esc_html_e( 'Manual entry', 'wellweb-seo' );?></option>
      </select>
    </p>

    <table class="form-table" role="presentation">
      <tr data-review-source="google" <?php echo 'google' === $source ? '' : 'style="display:none;"'; ?>>
        <th><?php esc_html_e( 'Google Place ID', 'wellweb-seo' );?></th>
        <td>
          <input type="text" name="wellweb-seo-reviews[google_place_id]" value="<?php echo esc_attr( $google_place );?>" class="wpds-input" placeholder="ChIJ..." />
          <p class="description">
            <input type="text" name="wellweb-seo-google-places-api-key" value="" class="wpds-input" placeholder="<?php echo $google_key_set ? esc_attr__( 'Saved — leave empty to keep', 'wellweb-seo' ) : esc_attr__( 'Google Places API key', 'wellweb-seo' ); ?>" autocomplete="off" />
          </p>
          <p class="description">
            <?php esc_html_e( 'Setup (one-time, needs Google Cloud Console access):', 'wellweb-seo' ); ?>
            <br>1. <a href="https://developers.google.com/maps/documentation/places/web-service/place-id" target="_blank" rel="noopener"><?php esc_html_e( 'Find your Place ID', 'wellweb-seo' ); ?></a> <?php esc_html_e( '(starts with "ChIJ…") and paste it above.', 'wellweb-seo' ); ?>
            <br>2. <a href="https://developers.google.com/maps/documentation/places/web-service/get-api-key" target="_blank" rel="noopener"><?php esc_html_e( 'Create an API key', 'wellweb-seo' ); ?></a> <?php esc_html_e( 'in a Cloud project with the Places API enabled and billing on, then paste it above.', 'wellweb-seo' ); ?>
          </p>
        </td>
      </tr>
      <tr data-review-source="yelp" <?php echo 'yelp' === $source ? '' : 'style="display:none;"'; ?>>
        <th><?php esc_html_e( 'Yelp business ID/alias', 'wellweb-seo' );?></th>
        <td>
          <input type="text" name="wellweb-seo-reviews[yelp_business_id]" value="<?php echo esc_attr( $yelp_id );?>" class="wpds-input" placeholder="example-business-name-city" />
          <p class="description">
            <input type="text" name="wellweb-seo-yelp-api-key" value="" class="wpds-input" placeholder="<?php echo $yelp_key_set ? esc_attr__( 'Saved — leave empty to keep', 'wellweb-seo' ) : esc_attr__( 'Yelp Fusion API key', 'wellweb-seo' ); ?>" autocomplete="off" />
          </p>
        </td>
      </tr>
      <tr data-review-source="trustpilot" <?php echo 'trustpilot' === $source ? '' : 'style="display:none;"'; ?>>
        <th><?php esc_html_e( 'Trustpilot business unit ID', 'wellweb-seo' );?></th>
        <td>
          <input type="text" name="wellweb-seo-reviews[trustpilot_business_unit_id]" value="<?php echo esc_attr( $tp_id );?>" class="wpds-input" />
          <p class="description">
            <input type="text" name="wellweb-seo-trustpilot-api-key" value="" class="wpds-input" placeholder="<?php echo $trustpilot_key_set ? esc_attr__( 'Saved — leave empty to keep', 'wellweb-seo' ) : esc_attr__( 'Trustpilot API key', 'wellweb-seo' ); ?>" autocomplete="off" />
          </p>
        </td>
      </tr>
      <tr data-review-source="manual" <?php echo 'manual' === $source ? '' : 'style="display:none;"'; ?>>
        <th><?php esc_html_e( 'Manual rating', 'wellweb-seo' );?></th>
        <td>
          <input type="number" step="0.1" min="0" max="5" name="wellweb-seo-reviews[manual_rating]" value="<?php echo esc_attr( $manual_rating );?>" placeholder="4.7" />
          <input type="number" min="0" name="wellweb-seo-reviews[manual_count]" value="<?php echo esc_attr( $manual_count );?>" placeholder="142" />
          <p class="description"><?php esc_html_e( 'First field is rating (0–5), second is review count.', 'wellweb-seo' );?></p>
        </td>
      </tr>
    </table>

    <?php if ( $aggregate ): ?>
      <p class="wellweb-callout wellweb-callout--success">
        <?php
          printf(
            /* translators: 1: average rating, 2: review count, 3: review source name. */
            esc_html__( 'Currently showing: ★ %1$s from %2$d reviews (source: %3$s).', 'wellweb-seo' ),
            esc_html( $aggregate['rating'] ),
            (int) $aggregate['count'],
            esc_html( $aggregate['source'] )
          );
        ?>
      </p>
    <?php else: ?>
      <p class="description"><?php esc_html_e( 'No aggregate cached yet. Save settings, then click Refresh.', 'wellweb-seo' );?></p>
    <?php endif; ?>

    <p>
      <button type="button" class="wpds-btn wpds-btn--ghost" id="wellweb-reviews-refresh">
        <?php esc_html_e( 'Refresh now', 'wellweb-seo' );?>
      </button>
      <span class="wpds-ms-2" id="wellweb-reviews-refresh-status"></span>
    </p>
  </fieldset>
  <?php
  // Enqueued rather than printed. The three values that used to be interpolated
  // straight into the tag — two translated strings and a nonce — are passed as
  // JSON instead, which is both what WordPress.org asks for and the difference
  // between "escaped for JS" and "cannot be anything but data".
  wp_add_inline_script(
    'wellweb-seo-options-general',
    'var wellwebSeoReviewsRefresh = ' . wp_json_encode( array(
      'nonce'      => wp_create_nonce( 'wellweb_general_save' ),
      'refreshing' => __( 'Refreshing…', 'wellweb-seo' ),
      'failed'     => __( 'Failed', 'wellweb-seo' ),
    ) ) . ';'
    . "(function(){"
    . "var btn = document.getElementById('wellweb-reviews-refresh');"
    . "var status = document.getElementById('wellweb-reviews-refresh-status');"
    . "if( !btn ) return;"
    . "btn.addEventListener('click', function(){"
    . "btn.disabled = true; status.textContent = wellwebSeoReviewsRefresh.refreshing;"
    . "var fd = new FormData();"
    . "fd.append('action', 'wellweb_seo_reviews_refresh');"
    . "fd.append('nonce', wellwebSeoReviewsRefresh.nonce);"
    . "fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })"
    . ".then(function(r){ return r.json(); })"
    . ".then(function(json){"
    . "btn.disabled = false;"
    . "if( json && json.success ){"
    . "status.textContent = '\u2605 ' + json.data.rating + ' (' + json.data.count + ')';"
    . "} else {"
    . "status.textContent = (json && json.data && json.data.message) || wellwebSeoReviewsRefresh.failed;"
    . "}"
    . "})"
    . ".catch(function(err){ btn.disabled = false; status.textContent = err.message; });"
    . "});"
    // Show only the live branch (plan §6): four sources rendered at once was
    // most of the panel's height, and three of the rows were about a source
    // that was not selected.
    . "var src = document.getElementById('wellweb-reviews-source');"
    . "if( src ){ src.addEventListener('change', function(){"
    . "document.querySelectorAll('[data-review-source]').forEach(function(row){"
    . "row.style.display = row.getAttribute('data-review-source') === src.value ? '' : 'none';"
    . "});"
    . "}); }"
    . "})();"
  );
}


/*
 * wellweb_seo_breadcrumbs() lived here: an <h1> plus a hand-maintained <ul>
 * of twelve links, one per screen, duplicating the tab strip in
 * includes/admin-styles.php. Nothing called it — the last call site went when
 * the page shell took over — so it had been a second, silently drifting copy
 * of the navigation for several releases.
 *
 * The nav is now the section pills plus the section's tabs, both derived from
 * includes/modules.php. There is one list of screens in the plugin, and it is
 * that registry.
 */


/**
 * Settings — one screen, six sections, everything autosaved.
 *
 * Absorbs what used to be separate screens: Brand & reviews, SEO templates,
 * Google's service account and General. The reason they were separate
 * was that each grew its own page as it was written, not that anybody arrives
 * with five separate errands.
 *
 * Layout is a sticky in-page index beside stacked panels. The index is
 * anchor links, not tabs, so every section is on ONE page: a settings screen
 * is something people scan and search with ⌘F, and tabs hide two thirds of it
 * from both.
 *
 * Composition, not a rewrite. Each section calls the renderer that already
 * drew it — `wellweb_seo_brand_render_section()`, the field functions below —
 * so nothing that already saves correctly had its markup retyped. Retyping is
 * where `name=` attributes get lost, and a lost name attribute writes to a new
 * option key while the old value sits in the database looking fine.
 *
 * See docs/design/README.md §3.4.
 */
function wellweb_seo_settings_page_cb(){
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'Insufficient permissions.', 'wellweb-seo' ) );
  }

  // Lights up the sub-nav link for whichever section is on screen. No jQuery
  // and no localised data — it reads the nav's own hrefs.
  wp_enqueue_script(
    'wellweb-seo-subnav',
    plugins_url( 'assets/js/subnav.js', __DIR__ ),
    array(),
    filemtime( plugin_dir_path( __DIR__ ) . '/assets/js/subnav.js' ),
    true
  );

  // Autosave, as the General fields already do. Extended to the sections that
  // came from screens with their own Save button; those buttons go with the
  // screens.
  wp_enqueue_script('wellweb-seo-options-general',
    plugins_url( 'assets/js/options-general.js', __DIR__ ),
    array( 'jquery' ),
    filemtime( plugin_dir_path(__DIR__) . "/assets/js/options-general.js" ),
    true
  );
  wp_localize_script( 'wellweb-seo-options-general', 'wellwebGeneralSettings', array(
    'nonce'   => wp_create_nonce( 'wellweb_general_save' ),
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
  ));

  $sections = wellweb_seo_settings_sections();

  // No blanket "changes save automatically" in the page head. Most of this
  // screen does, and Brand and Titles keep their own Save button because they
  // are Settings-API forms — so a single line at the top was true of most of
  // the page and wrong about the rest. Each panel says for itself, next to its
  // own title, which is where somebody is looking when they change something.
  wellweb_seo_admin_page_open( 'general', __( 'Settings', 'wellweb-seo' ) );
  ?>
  <?php
  // WordPress prints "Settings saved." through settings_errors(), and does it
  // automatically only on its own options pages. On a custom admin.php screen
  // it has to be called, and it was not — so the two sections that save through
  // the Settings API came back from a successful save looking exactly like a
  // page that had done nothing.
  settings_errors();
  ?>
  <div class="wpds-settings">
    <nav class="wpds-subnav" aria-label="<?php esc_attr_e( 'Settings sections', 'wellweb-seo' ); ?>">
      <?php foreach ( $sections as $id => $section ): ?>
        <a href="#<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $section['label'] ); ?></a>
      <?php endforeach; ?>
    </nav>

    <div>
      <?php foreach ( $sections as $id => $section ): ?>
        <section class="wpds-panel" id="<?php echo esc_attr( $id ); ?>" data-autosave-group="<?php echo esc_attr( $id ); ?>">
          <h2 class="wpds-panel__title">
            <?php echo esc_html( $section['label'] ); ?>
            <span class="ww-autosave-status"></span>
          </h2>
          <?php if ( $section['intro'] !== '' ): ?>
            <p class="wpds-panel__intro"><?php echo esc_html( $section['intro'] ); ?></p>
          <?php endif; ?>
          <?php call_user_func( $section['render'] ); ?>
        </section>
      <?php endforeach; ?>

      <?php
      // One muted line at the foot, where somebody looking for it will find
      // it and nobody else has to read past it. When the add-on is active it
      // prints its own line, with the plan this site is on.
      if ( has_action( 'wellweb_seo_settings_footer' ) ) {
        /** This action is documented in includes/hooks.php */
        do_action( 'wellweb_seo_settings_footer' );
      } else {
        ?>
        <p class="wpds-panel__intro wpds-mt-4 wpds-mb-0">
          <?php esc_html_e( 'Well Web SEO Pro, a separate paid add-on, adds AI writing, programmatic pages, product feeds, Commerce7, GA4 eCommerce and snapshots.', 'wellweb-seo' ); ?>
          <a href="<?php echo esc_url( WELLWEB_SEO_ADDON_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Learn more', 'wellweb-seo' ); ?></a>
        </p>
        <?php
      }
      ?>
    </div>
  </div>
  <?php
  wellweb_seo_admin_page_close();
} // wellweb_seo_settings_page_cb

/**
 * The Settings sections, in order, each with the renderer that draws it.
 *
 * A data structure rather than markup so the sub-nav and the panels cannot
 * disagree about what exists — the index is generated from the same list the
 * body is. A section whose renderer is missing (a build without that module)
 * drops out of both.
 *
 * @return array<string,array{label:string,intro:string,render:callable}>
 */
function wellweb_seo_settings_sections() {
  $candidates = array(
    's-brand' => array(
      'label'  => __( 'Brand', 'wellweb-seo' ),
      'intro'  => __( 'Who this site is. Used for the Organization or Person schema on every page.', 'wellweb-seo' ),
      'render' => 'wellweb_seo_brand_render_section',
    ),
    's-titles' => array(
      'label'  => __( 'Titles', 'wellweb-seo' ),
      'intro'  => __( 'The rule each post type follows when a page has no title of its own.', 'wellweb-seo' ),
      'render' => 'wellweb_seo_templates_render_section',
    ),
    's-google' => array(
      'label'  => __( 'Google', 'wellweb-seo' ),
      'intro'  => __( 'A service account lets this plugin read Search Console verdicts and submit URLs.', 'wellweb-seo' ),
      'render' => 'wellweb_seo_settings_google_section',
    ),
    's-types' => array(
      'label'  => __( 'Content types', 'wellweb-seo' ),
      'intro'  => __( 'Which post types and taxonomies get SEO fields.', 'wellweb-seo' ),
      'render' => 'wellweb_seo_settings_types_section',
    ),
    's-advanced' => array(
      'label'  => __( 'Advanced', 'wellweb-seo' ),
      'intro'  => __( 'Everything that has a sensible default and rarely needs changing.', 'wellweb-seo' ),
      'render' => 'wellweb_seo_settings_advanced_section',
    ),
  );

  /** This filter is documented in includes/hooks.php */
  $candidates = (array) apply_filters( 'wellweb_seo_settings_sections', $candidates );

  $sections = array();
  foreach ( $candidates as $id => $section ) {
    if ( is_callable( $section['render'] ) ) {
      $sections[ $id ] = $section;
    }
  }

  return $sections;
}


/**
 * Google: one card, one state.
 */
function wellweb_seo_settings_google_section() {
  ?>
  <div class="wpds-fields">
    <label for="wellweb-seo-gsc-service-account">
      <?php esc_html_e( 'Service account', 'wellweb-seo' ); ?>
      <span class="wpds-fields__hint"><?php esc_html_e( 'The JSON key file Google gives you.', 'wellweb-seo' ); ?></span>
    </label>
    <div><?php wellweb_seo_settings_gsc_service_account_field(); ?></div>
  </div>
  <?php
}

/**
 * Content types: post types and taxonomies, side by side.
 *
 * The sitemap's own provider checkboxes belong here too — that is one table in
 * the design — and they move in the change that absorbs the Sitemap screen.
 */
function wellweb_seo_settings_types_section() {
  ?>
  <div class="wpds-fields">
    <label><?php esc_html_e( 'Post types', 'wellweb-seo' ); ?></label>
    <div><?php wellweb_seo_settings_posttype_field(); ?></div>

    <label><?php esc_html_e( 'Taxonomies', 'wellweb-seo' ); ?></label>
    <div><?php wellweb_seo_settings_terms_field(); ?></div>
  </div>
  <?php
}

/**
 * Advanced: disclosures, each showing its current value on the summary.
 *
 * The point of the summary line is that the section can be skimmed without
 * opening anything — a column of closed rows that all say nothing is worse
 * than a long page.
 */
function wellweb_seo_settings_advanced_section() {
  $toggle_on = (bool) get_option( 'wellweb-seo-toggle', true );
  ?>
  <div class="wpds-advanced">

    <details>
      <summary><?php esc_html_e( 'robots.txt', 'wellweb-seo' ); ?></summary>
      <div class="wpds-mt-3"><?php wellweb_seo_settings_robots_field(); ?></div>
    </details>

    <?php
    // Which commerce platform this site runs. A site-wide fact, so it lives
    // here rather than on the Commerce7 screen, where "resolves to
    // woocommerce" read as a Commerce7 malfunction (plan §5).
    ?>
    <details>
      <summary>
        <?php esc_html_e( 'Commerce platform', 'wellweb-seo' ); ?>
        <span class="wpds-muted"><?php
          /** This filter is documented in includes/hooks.php */
          echo esc_html( (string) apply_filters( 'wellweb_seo_commerce_platform_label', (string) get_option( 'wellweb-seo-commerce-platform', 'auto' ) ) ); ?></span>
      </summary>
      <div class="wpds-mt-3">
        <?php $wwsh_platform = get_option( 'wellweb-seo-commerce-platform', 'auto' ); ?>
        <select name="wellweb-seo-commerce-platform" id="wellweb-seo-commerce-platform" class="wpds-select wellweb-select--narrow">
          <?php foreach ( array(
            'auto'        => __( 'Auto-detect', 'wellweb-seo' ),
            'woocommerce' => __( 'WooCommerce', 'wellweb-seo' ),
            'commerce7'   => __( 'Commerce7', 'wellweb-seo' ),
            'none'        => __( 'None', 'wellweb-seo' ),
          ) as $wwsh_val => $wwsh_label ) : ?>
            <option value="<?php echo esc_attr( $wwsh_val ); ?>" <?php selected( $wwsh_platform, $wwsh_val ); ?>><?php echo esc_html( $wwsh_label ); ?></option>
          <?php endforeach; ?>
        </select>
        <p class="wpds-muted wpds-fs-12 wpds-mt-1">
          <?php esc_html_e( 'Decides where product prices and schema come from. Auto picks WooCommerce when active, otherwise Commerce7 when configured.', 'wellweb-seo' ); ?>
        </p>
      </div>
    </details>

    <?php
    // Tracking scripts fold in here (plan §12): raw head/body/footer script
    // injection stays its own screen — a textarea that can break the front end
    // should be somewhere you went on purpose — but this is now its way in,
    // since the footer menu that used to carry it is gone.
    ?>
    <details>
      <summary>
        <?php esc_html_e( 'Tracking scripts', 'wellweb-seo' ); ?>
        <span class="wpds-muted"><?php
          $wwsh_tracking = json_decode( (string) get_option( 'wellweb-seo-tracking', '[]' ), true );
          $wwsh_tracking = is_array( $wwsh_tracking ) ? count( $wwsh_tracking ) : 0;
          echo $wwsh_tracking
            /* translators: %s: how many tracking scripts are configured. */
            ? esc_html( sprintf( _n( '%s script', '%s scripts', $wwsh_tracking, 'wellweb-seo' ), number_format_i18n( $wwsh_tracking ) ) )
            : esc_html__( 'none', 'wellweb-seo' );
        ?></span>
      </summary>
      <div class="wpds-mt-3">
        <p class="wpds-muted wpds-mb-2">
          <?php esc_html_e( 'Raw scripts injected into the head, body or footer of every page — analytics snippets, pixels, verification tags.', 'wellweb-seo' ); ?>
        </p>
        <a class="wpds-btn wpds-btn--secondary wpds-btn--sm" href="<?php echo esc_url( admin_url( 'admin.php?page=wellweb-seo-tracking' ) ); ?>">
          <?php esc_html_e( 'Edit tracking scripts', 'wellweb-seo' ); ?>
        </a>
      </div>
    </details>

    <details>
      <summary>
        <?php esc_html_e( 'Usage analytics', 'wellweb-seo' ); ?>
        <span class="wpds-muted"><?php
          // `wellweb-seo-telemetry-consent`, which is the option the setting
          // writes and the only one telemetry.php ever reads. This read
          // `wellweb-seo-telemetry`, an option nothing has ever written, so the
          // summary said "off" on every site — including ones actively
          // reporting, with the tick box directly beneath it showing on.
          echo get_option( 'wellweb-seo-telemetry-consent' )
            ? esc_html__( 'on', 'wellweb-seo' )
            : esc_html__( 'off', 'wellweb-seo' ); ?></span>
      </summary>
      <div class="wpds-mt-3"><?php wellweb_seo_settings_telemetry_field(); ?></div>
    </details>

    <?php
    /** This action is documented in includes/hooks.php */
    do_action( 'wellweb_seo_settings_advanced_end' );
    ?>

    <details>
      <summary>
        <?php esc_html_e( 'Turn the plugin’s output off', 'wellweb-seo' ); ?>
        <span class="wpds-muted"><?php
          echo $toggle_on
            ? esc_html__( 'output is on', 'wellweb-seo' )
            : esc_html__( 'output is OFF', 'wellweb-seo' ); ?></span>
      </summary>
      <div class="wpds-mt-3">
        <?php wellweb_seo_settings_toggle_field(); ?>
        <p class="wpds-field__help">
          <?php esc_html_e( 'Stops meta tags, schema and canonical URLs being written. Nothing is deleted, and redirects keep working.', 'wellweb-seo' ); ?>
        </p>
      </div>
    </details>

  </div>
  <?php
}

// section content cb
function wellweb_seo_settings_general_section(){
  echo '<a id="section-general"></a>';
}


function wellweb_seo_settings_toggle_field(){
  // get the value of the setting we've registered with register_setting()
  $toggle = (bool) get_option('wellweb-seo-toggle', true );
  
  ?>
  <label class="ww-field" for="wellweb-seo-toggle">
    <input type="checkbox" id="wellweb-seo-toggle" name="wellweb-seo-toggle" value="1" <?php if( $toggle ) echo 'checked';?>/>
    <span><?php esc_html_e( 'Use Well Web SEO plugin', 'wellweb-seo' );?></span>
  </label>
  <?php
}


function wellweb_seo_settings_gsc_service_account_field(){
  $json = wellweb_seo_get_gsc_service_account();
  $data = ! empty( $json ) ? json_decode( $json, true ) : null;
  $is_configured = ! empty( $data ) && ! empty( $data['private_key'] ) && ! empty( $data['client_email'] );

  ?>
  <div class="wellweb-gsc-settings" data-key="gsc-service-account">
    <div class="wellweb-gsc-status <?php echo $is_configured ? '--configured' : ''; ?>">
      <?php if ( $is_configured ) : ?>
      <span class="--title">
        <span class="dashicons dashicons-yes-alt"></span>
        <?php esc_html_e( 'Configured', 'wellweb-seo' ); ?>
      </span>
      <span class="--email"><?php echo esc_html( $data['client_email'] ); ?></span>
      <?php
      /** This action is documented in includes/hooks.php */
      do_action( 'wellweb_seo_service_account_status', $data );
      ?>
      <?php else : ?>
      <span class="--title">
        <span class="dashicons dashicons-minus"></span>
        <?php esc_html_e( 'Not configured', 'wellweb-seo' ); ?>
      </span>
      <?php endif; ?>
    </div>

    <div class="wellweb-gsc-input">
      <textarea id="wellweb-seo-gsc-service-account"
                name="wellweb-seo-gsc-service-account"
                rows="4"
                class="wpds-textarea wpds-textarea--mono"
                placeholder='{"type": "service_account", ...}'></textarea>
      <div class="ww-field-actions">
        <button type="button" class="ww-field-confirm" title="<?php esc_attr_e( 'Save', 'wellweb-seo' ); ?>">
          <span class="dashicons dashicons-yes"></span>
        </button>
        <button type="button" class="ww-field-cancel" title="<?php esc_attr_e( 'Cancel', 'wellweb-seo' ); ?>">
          <span class="dashicons dashicons-no-alt"></span>
        </button>
        <span class="ww-field-status"></span>
      </div>
    </div>

    <p class="description">
      <?php esc_html_e( 'Paste Service Account JSON.', 'wellweb-seo' ); ?>
      <a href="https://developers.google.com/webmaster-tools/v1/prereqs" target="_blank" rel="noopener">
        <?php esc_html_e( 'Setup guide', 'wellweb-seo' ); ?>
        <span class="dashicons dashicons-external"></span>
      </a>
    </p>
  </div>
  <?php
}

/**
 * Sanitize and validate Service Account JSON
 */
function wellweb_seo_sanitize_service_account_json( $input ) {
  // The textarea renders empty (we never echo back the private key).
  // An empty submission via the main "Save Changes" button must NOT wipe the saved value.
  if ( empty( $input ) ) {
    return get_option( 'wellweb-seo-gsc-service-account', '' );
  }

  $input = is_string( $input ) ? trim( $input ) : '';

  // A value that looks encrypted gets no shortcut. This callback runs again on
  // every update_option(), so the handlers' own encrypted output does come back
  // through here — but so can anything a request posts with an `enc:` prefix.
  // Decrypt it and put the result through the same checks as a pasted key file;
  // what does not decrypt under this site's key is not a key file.
  if ( strpos( $input, 'enc:' ) === 0 || strpos( $input, 'enc2:' ) === 0 ) {
    $input = wellweb_seo_get_encryption()->decrypt( $input );
  }

  // Try to decode JSON
  $data = json_decode( $input, true );

  if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $data ) ) {
    add_settings_error(
      'wellweb-seo-gsc-service-account',
      'invalid_json',
      __( 'Invalid JSON format for Service Account.', 'wellweb-seo' ),
      'error'
    );
    return get_option( 'wellweb-seo-gsc-service-account', '' ); // Return old value
  }

  // Check required fields
  $required = array( 'client_email', 'private_key', 'token_uri' );
  $missing = array();

  foreach ( $required as $field ) {
    if ( empty( $data[ $field ] ) ) {
      $missing[] = $field;
    }
  }

  if ( ! empty( $missing ) ) {
    add_settings_error(
      'wellweb-seo-gsc-service-account',
      'missing_fields',
      sprintf(
        /* translators: %s: comma-separated list of the missing JSON field names. */
        __( 'Service Account JSON is missing required fields: %s', 'wellweb-seo' ),
        implode( ', ', $missing )
      ),
      'error'
    );
    return get_option( 'wellweb-seo-gsc-service-account', '' ); // Return old value
  }

  // Sanitise field by field, re-encode for consistent formatting, then encrypt.
  $data = wellweb_seo_sanitize_service_account_fields( $data );
  $json = wp_json_encode( $data );
  return wellweb_seo_encrypt_api_key( $json );
}

/**
 * Get decrypted GSC service account JSON
 *
 * @return string The decrypted JSON
 */
function wellweb_seo_get_gsc_service_account() {
  return wellweb_seo_get_api_key( 'wellweb-seo-gsc-service-account' );
}

function wellweb_seo_settings_schema_toggle_field(){
  $is_person = (bool) get_option('wellweb-seo-schema-is-person', false );
  ?>
  <div class="ww-flex ww-items-center ww-gap-3">
    <label class="ww-field" for="wellweb-seo-schema-is-person">
      <input type="checkbox" id="wellweb-seo-schema-is-person" name="wellweb-seo-schema-is-person" value="1" <?php if( $is_person ) echo 'checked';?>/>
      <span><?php esc_html_e( 'Use Person schema (unchecked = Company)', 'wellweb-seo' );?></span>
    </label>
  </div>
  <?php
  // Attached to the settings screen's own script rather than printed as a
  // <script> tag: WordPress.org requires JS to go through the enqueue system so
  // it can be deferred, deduplicated and given a version, and an inline tag
  // bypasses all of it.
  //
  // Shorter than it was. The old version also toggled `#seo-schema-person` and
  // `#seo-schema-company`, with a `.closest('tr')` fallback — neither of which
  // exists since the v2 redesign replaced the form tables with divs, so both
  // branches were operating on empty collections. Two <style> blocks hiding
  // those same absent IDs went with them.
  wp_add_inline_script(
    'wellweb-seo-options-general',
    "(function($){"
    . "function applyVisibility(){"
    . "var isPerson = $('#wellweb-seo-schema-is-person').is(':checked');"
    . "$('#wellweb-seo-person-fields').toggle(isPerson);"
    . "$('#wellweb-seo-company-fields').toggle(!isPerson);"
    . "}"
    . "$(document).on('change', '#wellweb-seo-schema-is-person', applyVisibility);"
    . "$(applyVisibility);"
    . "})(jQuery);"
  );
}

function wellweb_seo_settings_schema_person_field(){
  $data = (array) get_option('wellweb-seo-person', array());
  $is_person = (bool) get_option('wellweb-seo-schema-is-person', false );
  ?>
  <div id="wellweb-seo-person-fields"<?php echo $is_person ? '' : ' style="display: none"';?>>
    <div class="ww-grid ww-grid-cols-2 ww-gap-3">
      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-person[id]" placeholder="https://example.com/#person" value="<?php echo esc_attr( $data['id'] ?? '' );?>" />
        <span class="ww-field-label">@id</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-person[name]" placeholder="Jane Doe" value="<?php echo esc_attr( $data['name'] ?? '' );?>" />
        <span class="ww-field-label">Name</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-person[alternateName]" placeholder="Jane" value="<?php echo esc_attr( $data['alternateName'] ?? '' );?>" />
        <span class="ww-field-label">Alternate name</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="url" name="wellweb-seo-person[url]" placeholder="https://example.com/" value="<?php echo esc_attr( $data['url'] ?? '' );?>" />
        <span class="ww-field-label">URL</span>
      </label>

      <label class="ww-field ww-field-labeled">
        <div class="ww-flex ww-gap-2">
          <input type="url" id="wellweb-seo-person-image-url" name="wellweb-seo-person[image_url]" placeholder="https://example.com/photo-1200x1200.jpg" value="<?php echo esc_attr( $data['image_url'] ?? '' );?>" />
          <button type="button" class="wpds-btn wpds-btn--secondary wellweb-seo-btn-media" data-target="#wellweb-seo-person-image-url"><?php esc_html_e( 'Add image', 'wellweb-seo' );?></button>
        </div>
        <span class="ww-field-label">Image URL</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="number" name="wellweb-seo-person[image_width]" placeholder="1200" value="<?php echo esc_attr( $data['image_width'] ?? '' );?>" />
        <span class="ww-field-label">Image width</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="number" name="wellweb-seo-person[image_height]" placeholder="1200" value="<?php echo esc_attr( $data['image_height'] ?? '' );?>" />
        <span class="ww-field-label">Image height</span>
      </label>

      <label class="ww-field ww-field-labeled ww-col-span-2">
        <textarea name="wellweb-seo-person[description]" placeholder="Short professional bio (1–2 sentences)"><?php echo esc_textarea( $data['description'] ?? '' );?></textarea>
        <span class="ww-field-label">Description</span>
      </label>

      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-person[jobTitle]" placeholder="Frontend Engineer" value="<?php echo esc_attr( $data['jobTitle'] ?? '' );?>" />
        <span class="ww-field-label">Job title</span>
      </label>

      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-person[worksFor_name]" placeholder="Company Name" value="<?php echo esc_attr( $data['worksFor_name'] ?? '' );?>" />
        <span class="ww-field-label">WorksFor name</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="url" name="wellweb-seo-person[worksFor_url]" placeholder="https://example.com" value="<?php echo esc_attr( $data['worksFor_url'] ?? '' );?>" />
        <span class="ww-field-label">WorksFor URL</span>
      </label>
      <label class="ww-field ww-field-labeled ww-col-span-2">
        <div class="ww-flex ww-gap-2">
          <input type="url" id="wellweb-seo-person-worksfor-logo" name="wellweb-seo-person[worksFor_logo]" placeholder="https://example.com/logo.png" value="<?php echo esc_attr( $data['worksFor_logo'] ?? '' );?>" />
          <button type="button" class="wpds-btn wpds-btn--secondary wellweb-seo-btn-media" data-target="#wellweb-seo-person-worksfor-logo"><?php esc_html_e( 'Add image', 'wellweb-seo' );?></button>
        </div>
        <span class="ww-field-label">WorksFor logo</span>
      </label>

      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-person[worksLocation_addressLocality]" placeholder="Anytown" value="<?php echo esc_attr( $data['worksLocation_addressLocality'] ?? '' );?>" />
        <span class="ww-field-label">Works location locality</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-person[worksLocation_addressCountry]" placeholder="US" value="<?php echo esc_attr( $data['worksLocation_addressCountry'] ?? '' );?>" />
        <span class="ww-field-label">Works location country</span>
      </label>

      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-person[contactPoint_contactType]" placeholder="customer support" value="<?php echo esc_attr( $data['contactPoint_contactType'] ?? '' );?>" />
        <span class="ww-field-label">Contact type</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="email" name="wellweb-seo-person[contactPoint_email]" placeholder="hello@example.com" value="<?php echo esc_attr( $data['contactPoint_email'] ?? '' );?>" />
        <span class="ww-field-label">Contact email</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-person[contactPoint_telephone]" placeholder="+1 555 010 0000" value="<?php echo esc_attr( $data['contactPoint_telephone'] ?? '' );?>" />
        <span class="ww-field-label">Contact phone</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-person[contactPoint_areaServed]" placeholder="US" value="<?php echo esc_attr( $data['contactPoint_areaServed'] ?? '' );?>" />
        <span class="ww-field-label">Area served</span>
      </label>

      <label class="ww-field ww-field-labeled ww-col-span-2">
        <textarea name="wellweb-seo-person[knowsAbout]" placeholder="Web development&#10;E-commerce&#10;SEO&#10;Content strategy"><?php echo esc_textarea( $data['knowsAbout'] ?? '' );?></textarea>
        <span class="ww-field-label">Knows about (one per line)</span>
      </label>
      <label class="ww-field ww-field-labeled ww-col-span-2">
        <input type="text" name="wellweb-seo-person[knowsLanguage]" placeholder="en,de,fr" value="<?php echo esc_attr( $data['knowsLanguage'] ?? '' );?>" />
        <span class="ww-field-label">Knows language (comma separated, e.g. en,de,fr)</span>
      </label>

      <label class="ww-field ww-field-labeled ww-col-span-2">
        <input type="text" name="wellweb-seo-person[alumniOf_name]" placeholder="University Name" value="<?php echo esc_attr( $data['alumniOf_name'] ?? '' );?>" />
        <span class="ww-field-label">Alumni of (name)</span>
      </label>

      <label class="ww-field ww-field-labeled ww-col-span-2">
        <textarea name="wellweb-seo-person[sameAs]" placeholder="https://www.linkedin.com/in/username&#10;https://github.com/username&#10;https://twitter.com/username"><?php echo esc_textarea( $data['sameAs'] ?? '' );?></textarea>
        <span class="ww-field-label">SameAs (one URL per line)</span>
      </label>
    </div>
  </div>
  <?php
}

function wellweb_seo_settings_schema_company_field(){
  $data = (array) get_option('wellweb-seo-company', array());
  $is_person = (bool) get_option('wellweb-seo-schema-is-person', false );
  ?>
  <?php
  // No saved company yet means a new install: offer Organization, the type
  // that fits most sites. A company saved before the choice existed has no
  // `type` and keeps LocalBusiness, which is what it has been printing.
  $type = empty( $data ) ? 'Organization' : WellWebJsonLd::company_type( $data );
  $type_labels = array(
    'Organization'        => __( 'Organization — a company or brand without a public storefront', 'wellweb-seo' ),
    'ProfessionalService' => __( 'ProfessionalService — agencies, studios, consultancies, law and accounting firms', 'wellweb-seo' ),
    'LocalBusiness'       => __( 'LocalBusiness — customers visit an address (shop, restaurant, clinic)', 'wellweb-seo' ),
  );
  ?>
  <div id="wellweb-seo-company-fields"<?php echo $is_person ? ' style="display: none"' : '';?>>
    <div class="ww-grid ww-grid-cols-2 ww-gap-3">
      <label class="ww-field ww-field-labeled ww-col-span-2">
        <select name="wellweb-seo-company[type]" class="wpds-select">
          <?php foreach ( $type_labels as $value => $label ) : ?>
            <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $type, $value ); ?>><?php echo esc_html( $label ); ?></option>
          <?php endforeach; ?>
        </select>
        <span class="ww-field-label"><?php esc_html_e( 'Schema type', 'wellweb-seo' ); ?></span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-company[name]" placeholder="Acme Inc." value="<?php echo esc_attr( $data['name'] ?? '' );?>" />
        <span class="ww-field-label">Name</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-company[legalName]" placeholder="Acme Holdings Ltd." value="<?php echo esc_attr( $data['legalName'] ?? '' );?>" />
        <span class="ww-field-label"><?php esc_html_e( 'Legal name', 'wellweb-seo' ); ?></span>
      </label>
      <label class="ww-field ww-field-labeled">
        <textarea name="wellweb-seo-company[alternateName]" rows="2" placeholder="Acme&#10;ACME Ceramics"><?php echo esc_textarea( $data['alternateName'] ?? '' );?></textarea>
        <span class="ww-field-label"><?php esc_html_e( 'Other names (one per line)', 'wellweb-seo' ); ?></span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-company[foundingDate]" placeholder="2009" pattern="\d{4}(-\d{2}(-\d{2})?)?" value="<?php echo esc_attr( $data['foundingDate'] ?? '' );?>" />
        <span class="ww-field-label"><?php esc_html_e( 'Founded (YYYY or YYYY-MM-DD)', 'wellweb-seo' ); ?></span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="url" name="wellweb-seo-company[url]" placeholder="https://example.com" value="<?php echo esc_attr( $data['url'] ?? '' );?>" />
        <span class="ww-field-label">URL</span>
      </label>
      <label class="ww-field ww-field-labeled ww-col-span-2">
        <div class="ww-flex ww-gap-2">
          <input type="url" id="wellweb-seo-company-logo" name="wellweb-seo-company[logo]" placeholder="https://example.com/logo.png" value="<?php echo esc_attr( $data['logo'] ?? '' );?>" />
          <button type="button" class="wpds-btn wpds-btn--secondary wellweb-seo-btn-media" data-target="#wellweb-seo-company-logo"><?php esc_html_e( 'Add image', 'wellweb-seo' );?></button>
        </div>
        <span class="ww-field-label">Logo URL</span>
      </label>
      <label class="ww-field ww-field-labeled ww-col-span-2">
        <textarea name="wellweb-seo-company[description]" placeholder="Acme Inc. makes handmade ceramics in small batches."><?php echo esc_textarea( $data['description'] ?? '' );?></textarea>
        <span class="ww-field-label">Description</span>
      </label>

      <label class="ww-field ww-field-labeled ww-col-span-2">
        <input type="text" name="wellweb-seo-company[address_streetAddress]" placeholder="123 Example St" value="<?php echo esc_attr( $data['address_streetAddress'] ?? '' );?>" />
        <span class="ww-field-label">Street address</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-company[address_addressLocality]" placeholder="Anytown" value="<?php echo esc_attr( $data['address_addressLocality'] ?? '' );?>" />
        <span class="ww-field-label">City/Locality</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-company[address_postalCode]" placeholder="12345" value="<?php echo esc_attr( $data['address_postalCode'] ?? '' );?>" />
        <span class="ww-field-label">Postal code</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-company[address_addressCountry]" placeholder="US" value="<?php echo esc_attr( $data['address_addressCountry'] ?? '' );?>" />
        <span class="ww-field-label">Country</span>
      </label>

      <label class="ww-field ww-field-labeled">
        <input type="text" name="wellweb-seo-company[telephone]" placeholder="+1 555 010 0000" value="<?php echo esc_attr( $data['telephone'] ?? '' );?>" />
        <span class="ww-field-label">Telephone</span>
      </label>
      <label class="ww-field ww-field-labeled">
        <input type="email" name="wellweb-seo-company[email]" placeholder="info@example.com" value="<?php echo esc_attr( $data['email'] ?? '' );?>" />
        <span class="ww-field-label">Email</span>
      </label>

        <label class="ww-field ww-field-labeled ww-col-span-2">
        <textarea name="wellweb-seo-company[sameAs]" placeholder="https://facebook.com/yourbrand&#10;https://instagram.com/yourbrand"><?php echo esc_textarea( $data['sameAs'] ?? '' );?></textarea>
        <span class="ww-field-label">SameAs (one URL per line)</span>
      </label>

      <label class="ww-field ww-field-labeled ww-col-span-2">
        <input type="text" name="wellweb-seo-company[openingHours]" placeholder="Mo-Fr 09:00-18:00" value="<?php echo esc_attr( $data['openingHours'] ?? '' );?>" />
        <span class="ww-field-label">Opening hours (e.g. Mo-Fr 09:00-18:00)</span>
      </label>

      <?php
      wellweb_seo_brand_repeater(
        'contact_points',
        __( 'Contact points', 'wellweb-seo' ),
        __( 'Departments people can reach — sales, support, billing. Each needs a phone or an email.', 'wellweb-seo' ),
        __( 'Add contact point', 'wellweb-seo' ),
        array(
          'contactType'       => array( __( 'Contact type', 'wellweb-seo' ), 'sales', 'text' ),
          'telephone'         => array( __( 'Telephone', 'wellweb-seo' ), '+1 555 010 0000', 'text' ),
          'email'             => array( __( 'Email', 'wellweb-seo' ), 'sales@example.com', 'email' ),
          'availableLanguage' => array( __( 'Languages (comma-separated)', 'wellweb-seo' ), 'English, German', 'text' ),
        ),
        (array) ( $data['contact_points'] ?? array() )
      );
      wellweb_seo_brand_repeater(
        'offices',
        __( 'Other offices', 'wellweb-seo' ),
        __( 'Locations besides the address above. Each is printed as its own entity, linked to this one.', 'wellweb-seo' ),
        __( 'Add office', 'wellweb-seo' ),
        array(
          'name'            => array( __( 'Office name', 'wellweb-seo' ), 'Acme Kharkiv', 'text' ),
          'streetAddress'   => array( __( 'Street address', 'wellweb-seo' ), '1 Example St', 'text' ),
          'addressLocality' => array( __( 'City/Locality', 'wellweb-seo' ), 'Kharkiv', 'text' ),
          'postalCode'      => array( __( 'Postal code', 'wellweb-seo' ), '61000', 'text' ),
          'addressCountry'  => array( __( 'Country', 'wellweb-seo' ), 'UA', 'text' ),
          'telephone'       => array( __( 'Telephone', 'wellweb-seo' ), '+380 00 000 0000', 'text' ),
        ),
        (array) ( $data['offices'] ?? array() )
      );
      ?>
    </div>
  </div>
  <?php
}

/**
 * A list of rows the person can add to and remove from — contact points,
 * offices. Fields post as wellweb-seo-company[$key][n][field]; the <template>
 * holds the blank row brand-repeater.js clones.
 *
 * @param string $key    Array key inside wellweb-seo-company.
 * @param array  $fields field => array( label, placeholder, input type ).
 * @param array  $rows   Saved rows.
 */
function wellweb_seo_brand_repeater( $key, $title, $hint, $add_label, $fields, $rows ) {
  $render_row = function ( $index, $row ) use ( $key, $fields ) {
    ?>
    <div class="wellweb-repeater__row">
      <div class="ww-grid ww-grid-cols-2 ww-gap-3">
        <?php foreach ( $fields as $field => $def ) : ?>
          <label class="ww-field ww-field-labeled">
            <input type="<?php echo esc_attr( $def[2] ); ?>"
                   name="<?php echo esc_attr( 'wellweb-seo-company[' . $key . '][' . $index . '][' . $field . ']' ); ?>"
                   placeholder="<?php echo esc_attr( $def[1] ); ?>"
                   value="<?php echo esc_attr( is_array( $row ) ? ( $row[ $field ] ?? '' ) : '' ); ?>" />
            <span class="ww-field-label"><?php echo esc_html( $def[0] ); ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <button type="button" class="wpds-icon-btn wpds-icon-btn--danger wellweb-repeater__remove" aria-label="<?php esc_attr_e( 'Remove', 'wellweb-seo' ); ?>" title="<?php esc_attr_e( 'Remove', 'wellweb-seo' ); ?>">
        <?php echo wellweb_seo_icon( 'cross', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
      </button>
    </div>
    <?php
  };

  wp_enqueue_script( 'wellweb-seo-brand-repeater', plugins_url( 'assets/js/brand-repeater.js', __DIR__ ), array(), filemtime( plugin_dir_path( __FILE__ ) . '../assets/js/brand-repeater.js' ), true );
  ?>
  <div class="wellweb-repeater ww-col-span-2" data-repeater="<?php echo esc_attr( $key ); ?>">
    <div class="wellweb-repeater__head">
      <span class="wpds-card__title"><?php echo esc_html( $title ); ?></span>
      <span class="wpds-hint"><?php echo esc_html( $hint ); ?></span>
    </div>
    <div class="wellweb-repeater__rows">
      <?php
      foreach ( array_values( $rows ) as $i => $row ) {
        $render_row( $i, $row );
      }
      ?>
    </div>
    <template class="wellweb-repeater__template"><?php $render_row( '__i__', array() ); ?></template>
    <button type="button" class="wpds-btn wpds-btn--ghost wpds-btn--sm wellweb-repeater__add">
      <?php echo wellweb_seo_icon( 'plus', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
      <?php echo esc_html( $add_label ); ?>
    </button>
  </div>
  <?php
}

function wellweb_seo_settings_posttype_field(){
  wp_enqueue_script( 'wellweb-seo-post-types', plugins_url( "assets/js/post-types.js", __DIR__ ), array('jquery'), filemtime( plugin_dir_path( __FILE__ ) . "../assets/js/post-types.js" ), true );

  $active_json = get_option('wellweb-seo-post-types', '' );
  $active = $active_json ? json_decode( $active_json, true ) : array();
  $types  = get_post_types( array('public'=>true), 'objects' );
  ?>
  <textarea name="wellweb-seo-post-types" id="wellweb-seo-post-types" style="display: none"><?php echo esc_textarea( $active_json );?></textarea>

  <div id="wellweb-seo-post-types-list">
    <button type="button" class="wpds-btn wpds-btn--ghost wpds-btn--sm"><?php esc_html_e( 'Toggle all', 'wellweb-seo' );?></button>
    <ul>
    <?php foreach( $types as $type ): ?>
      <li>
        <label class="ww-field" for="wellweb-seo-post-type-<?php echo esc_attr($type->name);?>">
          <input type="checkbox"
                  id="wellweb-seo-post-type-<?php echo esc_attr($type->name);?>"
                  name="wellweb-seo-post-type"
                  value="<?php echo esc_attr($type->name)?>"
                  <?php checked( in_array( $type->name, $active ) ); ?>/>
          <span><?php echo esc_html( $type->labels->singular_name );?></span>
        </label>
      </li>
    <?php endforeach; ?>
    </ul>
  </div>
  <p class="description"><?php esc_html_e('Select post types to enable SEO meta box', 'wellweb-seo');?></p>
  <?php
}

function wellweb_seo_settings_terms_field(){
  wp_enqueue_script( 'wellweb-seo-terms', plugins_url( "assets/js/terms.js", __DIR__ ), array('jquery'), filemtime( plugin_dir_path( __FILE__ ) . "../assets/js/terms.js" ), true );

  $active_json = get_option('wellweb-seo-terms', '' );
  $active = $active_json ? json_decode( $active_json, true ) : array();
  $types  = [
    (object) ['name' => 'category', 'label' => __('Category', 'wellweb-seo')],
    (object) ['name' => 'tag', 'label' => __('Tag', 'wellweb-seo')]
  ];
  ?>
  <textarea name="wellweb-seo-terms" id="wellweb-seo-terms" style="display: none"><?php echo esc_textarea( $active_json );?></textarea>

  <div id="wellweb-seo-terms-list">
    <button type="button" class="wpds-btn wpds-btn--ghost wpds-btn--sm"><?php esc_html_e( 'Toggle all', 'wellweb-seo' );?></button>
    <ul>
    <?php foreach( $types as $type ): ?>
      <li>
        <label class="ww-field" for="wellweb-seo-terms-<?php echo esc_attr($type->name);?>">
          <input type="checkbox"
                  id="wellweb-seo-terms-<?php echo esc_attr($type->name);?>"
                  name="wellweb-seo-term"
                  value="<?php echo esc_attr($type->name)?>"
                  <?php checked( in_array( $type->name, $active ) ); ?>/>
          <span><?php echo esc_html( $type->label );?></span>
        </label>
      </li>
    <?php endforeach; ?>
    </ul>
  </div>
  <p class="description"><?php esc_html_e('Select taxonomies to enable SEO meta box', 'wellweb-seo');?></p>
  <?php
}

function wellweb_seo_settings_robots_field(){
  wp_enqueue_script( 'wellweb-seo-robots', plugins_url( "assets/js/robots.js", __DIR__ ), array('jquery'), filemtime( plugin_dir_path( __FILE__ ) . "../assets/js/robots.js" ), true );

  wp_localize_script( 'wellweb-seo-robots', 'wellweb_seo_robots_labels', 
    array( 
      'loading'         => __('Loading...', 'wellweb-seo'),
      'auto_generated'  => __('This is an auto-generated by WP robots.txt', 'wellweb-seo' ), 
      'no_response'     => __('No response for robots.txt', 'wellweb-seo' ),
      'url'             => home_url( '/robots.txt' ),
    )
  );

  // The option is the source. It used to read the physical file back when one
  // existed, which meant the textarea showed something the plugin had not
  // saved and could not control — and after the switch to the robots_txt
  // filter it would show a file that is no longer what visitors are served.
  $robots = (string) get_option( 'wellweb-seo-robots', '' );

  $physical = wellweb_seo_robots_physical_path();
  ?>

  <?php if ( $physical !== '' ) : ?>
    <div class="wpds-notice wpds-notice--warn">
      <span class="wpds-notice__title"><?php esc_html_e( 'A robots.txt file exists on the server', 'wellweb-seo' ); ?></span>
      <p class="wpds-mt-1">
        <?php
        printf(
          /* translators: %s: absolute path to the robots.txt file. */
          esc_html__( 'Visitors and crawlers are served that file, not what you set here — the web server answers before WordPress runs. Delete %s to make this setting take effect.', 'wellweb-seo' ),
          '<code>' . esc_html( $physical ) . '</code>'
        );
        ?>
      </p>
      <p class="wpds-hint wpds-mt-1">
        <?php esc_html_e( 'Earlier versions of this plugin wrote that file. It is no longer written or removed by the plugin, so deleting it is safe and is something only you can decide.', 'wellweb-seo' ); ?>
      </p>
    </div>
  <?php endif; ?>
  <?php ?>

  <div id="wellweb-seo-robots-container">
    <div>
      <label class="ww-field ww-field-labeled ww-field-labeled-not-empty">
        <textarea name="wellweb-seo-robots"
            id="wellweb-seo-robots"
            placeholder="<?php esc_attr_e( 'No robots.txt file', 'wellweb-seo' );?>"><?php echo esc_textarea( $robots );?></textarea>

        <span class="ww-field-label">
          <?php esc_html_e('robots.txt file content', 'wellweb-seo' );?>
        </span>
      </label>

      <p class="description"><?php esc_html_e('Saving with empty box will delete robots.txt file', 'wellweb-seo' );?></p>
    </div>

    <div id="current-robots-txt">
      <div>
        <?php
        /* translators: the <a> tag wraps the words "robots.txt" and links to the file itself. */
        echo wp_kses_post( __( 'Current <a href="/robots.txt" target="_blank">robots.txt</a> response: ', 'wellweb-seo' ) );
        ?>

        <button type="button"
          class="wpds-icon-btn"
          onclick="loadRobotsTxt()"
          title="<?php esc_attr_e( 'Reload', 'wellweb-seo' ); ?>">
          <span class="dashicons dashicons-update"></span>
        </button>
      </div>

      <pre></pre>

      <div id="robots-note" class="description"></div>
    </div>
  </div>
  <?php
} // wellweb_seo_settings_robots_field


/**
 * Serve the configured robots.txt, without writing a file.
 *
 * This used to write ABSPATH/robots.txt on every save and unlink it when the
 * setting was emptied. It worked, and it was the wrong mechanism for three
 * reasons — the first of which is the one WordPress.org objects to:
 *
 *   - **It writes to the site root.** Plugins are not supposed to, and many
 *     hosts mount the root read-only. There the save appeared to succeed and
 *     the file never changed, with nothing said.
 *   - **It fought WordPress.** Core already serves a virtual /robots.txt and
 *     offers this exact filter. Writing a real file next to it means two
 *     sources for one URL, and the file wins silently.
 *   - **It could destroy a robots.txt this plugin did not create.** Emptying
 *     the setting called unlink() on whatever was at that path.
 *
 * Nothing is written now. WordPress serves the value, and the option is the
 * only copy.
 *
 * A physical robots.txt still takes precedence over anything PHP produces —
 * the web server answers before WordPress boots — so a file left behind by the
 * old behaviour would shadow this. wellweb_seo_robots_physical_file_notice()
 * below says so on the settings screen rather than letting the setting look
 * broken.
 *
 * @param string $output The robots.txt body core assembled.
 * @param bool   $public Whether the site is set to be indexed.
 * @return string
 */
add_filter( 'robots_txt', 'wellweb_seo_robots_txt', 10, 2 );
function wellweb_seo_robots_txt( $output, $public ) {
  $custom = (string) get_option( 'wellweb-seo-robots', '' );
  if ( trim( $custom ) === '' ) {
    return $output;
  }

  // A site set to "discourage search engines" must keep core's blanket
  // disallow. Overriding it here would let an SEO plugin quietly undo a
  // deliberate choice made in Settings → Reading.
  if ( ! $public ) {
    return $output;
  }

  return $custom;
} // wellweb_seo_robots_txt

/**
 * The path a physical robots.txt would sit at, if one exists.
 *
 * Read-only: this function locates, it never writes or deletes. Kept separate
 * so the screen and the notice ask the same question the same way.
 *
 * @return string '' when there is none.
 */
function wellweb_seo_robots_physical_path() {
  if ( ! function_exists( 'get_home_path' ) ) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
  }
  $path = trailingslashit( get_home_path() ) . 'robots.txt';
  return file_exists( $path ) ? $path : '';
}

add_action( 'do_robotstxt', 'wellweb_seo_robots_mark_default', 10 );
function wellweb_seo_robots_mark_default(){
  if( !headers_sent() ) {
    header('X-Robots-Auto-Generated: 1');
  }
}

/**
 * Telemetry consent settings field
 */
function wellweb_seo_settings_telemetry_field() {
  $consent = get_option( 'wellweb-seo-telemetry-consent', false );
  // Handle all possible stored values: true, '1', 1, 'yes', etc.
  $is_enabled = ! empty( $consent ) && $consent !== 'no' && $consent !== '0';
  ?>
  <div class="wellweb-telemetry-settings">
    <label class="ww-field">
      <input type="checkbox"
             id="wellweb-seo-telemetry"
             name="wellweb-seo-telemetry-consent"
             value="1"
             <?php checked( $is_enabled ); ?> />
      <span><?php esc_html_e( 'Help improve Well Web SEO by sharing usage data', 'wellweb-seo' ); ?></span>
    </label>
    <p class="description">
      <?php esc_html_e( 'When enabled, this sends: your site URL and administrator email address, the plugin, WordPress, PHP and MySQL versions, whether the plugin came from WordPress.org or from wellweb.marketing, your locale and timezone, which features are switched on (on/off only, never their settings), and counts such as schemas generated and redirects in place. Page content, titles, descriptions, API keys and anything about your visitors are never sent.', 'wellweb-seo' ); ?>
      <a href="https://wellweb.marketing/privacy-policy" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy Policy', 'wellweb-seo' ); ?></a>
    </p>
    <?php
    // Shown because the alternative is what actually happened: reports stopped
    // arriving for days and nothing on any site said so. A failure recorded where
    // nobody looks is the same as no record at all.
    $send_error = get_option( 'wellweb-seo-telemetry-last-error', array() );
    if ( $is_enabled && is_array( $send_error ) && ! empty( $send_error['message'] ) ) :
      $failed_at = isset( $send_error['at'] ) ? (int) $send_error['at'] : 0;
      ?>
      <p class="description wpds-mt-2">
        <strong><?php esc_html_e( 'The last report did not arrive.', 'wellweb-seo' ); ?></strong><br>
        <?php echo esc_html( $send_error['message'] ); ?>
        <?php if ( $failed_at > 0 ) : ?>
          <br><em><?php
          printf(
              /* translators: %s: human-readable time difference, e.g. "2 hours" */
              esc_html__( 'Recorded %s ago. Nothing is wrong with your site; the report simply did not reach us.', 'wellweb-seo' ),
              esc_html( human_time_diff( $failed_at ) )
          );
          ?></em>
        <?php endif; ?>
      </p>
    <?php endif; ?>
  </div>
  <?php
}

// Handle telemetry consent setting update
add_action( 'admin_init', 'wellweb_seo_register_telemetry_setting' );
function wellweb_seo_register_telemetry_setting() {
  register_setting( 'wellweb-seo-settings', 'wellweb-seo-telemetry-consent', array(
    'type' => 'boolean',
    'default' => false,
    'sanitize_callback' => 'wellweb_seo_sanitize_telemetry_consent'
  ) );
}

/**
 * Sanitize telemetry consent and send event when newly enabled
 */
function wellweb_seo_sanitize_telemetry_consent( $value ) {
  $enabled = ! empty( $value );
  $was_enabled = get_option( 'wellweb-seo-telemetry-consent', false );

  // If just enabled, send initial consent telemetry
  if ( $enabled && empty( $was_enabled ) && class_exists( 'WellWeb_Telemetry' ) ) {
    // Send telemetry directly and store result for admin notice
    $result = WellWeb_Telemetry::send_telemetry( 'consent' );
    set_transient( 'wellweb_telemetry_sent', $result ? 'success' : 'failed', 30 );
  }

  return $enabled;
}

// Show admin notice after telemetry consent
add_action( 'admin_notices', function() {
  $result = get_transient( 'wellweb_telemetry_sent' );
  if ( $result ) {
    delete_transient( 'wellweb_telemetry_sent' );
    $error = get_transient( 'wellweb_telemetry_error' );
    delete_transient( 'wellweb_telemetry_error' );

    $class = $result === 'success' ? 'notice-success' : 'notice-error';
    if ( $result === 'success' ) {
      $message = 'Well Web SEO: Telemetry sent successfully!';
    } else {
      $message = 'Well Web SEO: Failed to send telemetry.';
      if ( $error ) {
        $message .= ' Error: ' . $error;
      }
    }
    // $class is one of two literals above; $message is assembled from literals
    // plus the transport error, escaped here rather than while building it.
    echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
  }
});

include "options-redirect.php";
include "options-sitemap.php";
include "options-tracking.php";

/**
 * AJAX handler for auto-saving plugin toggle
 */
add_action( 'wp_ajax_wellweb_autosave_toggle', 'wellweb_autosave_toggle_handler' );
function wellweb_autosave_toggle_handler() {
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_general_save' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }

  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }

  $toggle = isset( $_POST['toggle'] ) && $_POST['toggle'] === '1';
  update_option( 'wellweb-seo-toggle', $toggle );

  wp_send_json_success( array( 'message' => __( 'Saved', 'wellweb-seo' ) ) );
}

/**
 * AJAX handler for auto-saving the commerce platform choice.
 */
add_action( 'wp_ajax_wellweb_autosave_platform', 'wellweb_autosave_platform_handler' );
function wellweb_autosave_platform_handler() {
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_general_save' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }

  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }

  $platform = isset( $_POST['platform'] ) ? sanitize_key( wp_unslash( $_POST['platform'] ) ) : 'auto';
  if ( ! in_array( $platform, array( 'auto', 'woocommerce', 'commerce7', 'none' ), true ) ) {
    $platform = 'auto';
  }
  update_option( 'wellweb-seo-commerce-platform', $platform );

  wp_send_json_success( array( 'message' => __( 'Saved', 'wellweb-seo' ) ) );
}

/**
 * AJAX handler for auto-saving schema settings
 */
add_action( 'wp_ajax_wellweb_autosave_schema', 'wellweb_autosave_schema_handler' );
function wellweb_autosave_schema_handler() {
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_general_save' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }

  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }

  // Save is_person toggle
  $is_person = isset( $_POST['is_person'] ) && $_POST['is_person'] === '1';
  update_option( 'wellweb-seo-schema-is-person', $is_person );

  // Save person data. wp_unslash() first: WordPress addslashes() every value in
  // $_POST, so a brand called O'Brien & Sons was being stored — and then
  // rendered into your schema — as O\'Brien & Sons.
  if ( isset( $_POST['person'] ) && is_array( $_POST['person'] ) ) {
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wellweb_seo_sanitize_person() is the sanitizer: it cleans every field by its own type.
    $person = wellweb_seo_sanitize_person( wp_unslash( $_POST['person'] ) );
    update_option( 'wellweb-seo-person', $person );
  }

  // Save company data
  if ( isset( $_POST['company'] ) && is_array( $_POST['company'] ) ) {
    // Merged over what is saved: this handler posts only the flat fields, and
    // the contact points and offices it does not know about must survive it.
    $company = array_merge(
      (array) get_option( 'wellweb-seo-company', array() ),
      // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wellweb_seo_sanitize_company() is the sanitizer: it cleans every field by its own type.
      wellweb_seo_sanitize_company( wp_unslash( $_POST['company'] ) )
    );
    update_option( 'wellweb-seo-company', $company );
  }

  wp_send_json_success( array( 'message' => __( 'Saved', 'wellweb-seo' ) ) );
}

/**
 * AJAX handler for auto-saving post types and terms
 */
add_action( 'wp_ajax_wellweb_autosave_content', 'wellweb_autosave_content_handler' );
function wellweb_autosave_content_handler() {
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_general_save' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }

  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }

  // Save post types
  if ( isset( $_POST['post_types'] ) ) {
    $post_types = is_array( $_POST['post_types'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['post_types'] ) ) : array();
    $post_types = array_map( 'sanitize_text_field', $post_types );
    update_option( 'wellweb-seo-post-types', wp_json_encode( $post_types ) );
  }

  // Save terms
  if ( isset( $_POST['terms'] ) ) {
    $terms = is_array( $_POST['terms'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['terms'] ) ) : array();
    $terms = array_map( 'sanitize_text_field', $terms );
    update_option( 'wellweb-seo-terms', wp_json_encode( $terms ) );
  }

  wp_send_json_success( array( 'message' => __( 'Saved', 'wellweb-seo' ) ) );
}

/**
 * AJAX handler for auto-saving robots.txt
 */
add_action( 'wp_ajax_wellweb_autosave_robots', 'wellweb_autosave_robots_handler' );
function wellweb_autosave_robots_handler() {
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_general_save' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }

  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }

  $robots = isset( $_POST['robots'] ) ? sanitize_textarea_field( wp_unslash( $_POST['robots'] ) ) : '';

  // Use the existing filter to handle file writing
  $old_value = get_option( 'wellweb-seo-robots', '' );
  update_option( 'wellweb-seo-robots', $robots );

  wp_send_json_success( array( 'message' => __( 'Saved', 'wellweb-seo' ) ) );
}

/**
 * AJAX handler for auto-saving telemetry consent
 */
add_action( 'wp_ajax_wellweb_autosave_telemetry', 'wellweb_autosave_telemetry_handler' );
function wellweb_autosave_telemetry_handler() {
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_general_save' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }

  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }

  $enabled = isset( $_POST['enabled'] ) && $_POST['enabled'] === '1';
  $was_enabled = get_option( 'wellweb-seo-telemetry-consent', false );

  update_option( 'wellweb-seo-telemetry-consent', $enabled );

  // If just enabled, send initial consent telemetry
  if ( $enabled && empty( $was_enabled ) && class_exists( 'WellWeb_Telemetry' ) ) {
    WellWeb_Telemetry::send_telemetry( 'consent' );
  }

  wp_send_json_success( array( 'message' => __( 'Saved', 'wellweb-seo' ) ) );
}


/**
 * AJAX handler for auto-saving GSC service account
 */
add_action( 'wp_ajax_wellweb_autosave_gsc', 'wellweb_autosave_gsc_handler' );
function wellweb_autosave_gsc_handler() {
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_general_save' ) ) {
    wp_send_json_error( array( 'message' => __( 'Security check failed', 'wellweb-seo' ) ), 403 );
  }

  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => __( 'Permission denied', 'wellweb-seo' ) ), 403 );
  }

  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a JSON key file; decoded and sanitised field by field below.
  $json = isset( $_POST['service_account'] ) ? trim( (string) wp_unslash( $_POST['service_account'] ) ) : '';

  if ( empty( $json ) ) {
    wp_send_json_success( array( 'message' => __( 'Saved', 'wellweb-seo' ) ) );
    return;
  }

  // Validate JSON, then sanitise every field (the private key keeps its line breaks).
  $data = json_decode( $json, true );
  if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $data ) ) {
    wp_send_json_error( array( 'message' => __( 'Invalid JSON format', 'wellweb-seo' ) ), 400 );
  }
  $data = wellweb_seo_sanitize_service_account_fields( $data );

  // Check required fields
  $required = array( 'client_email', 'private_key', 'token_uri' );
  $missing = array();
  foreach ( $required as $field ) {
    if ( empty( $data[ $field ] ) ) {
      $missing[] = $field;
    }
  }

  if ( ! empty( $missing ) ) {
    wp_send_json_error( array(
      /* translators: %s: comma-separated list of the missing field names. */
      'message' => sprintf( __( 'Missing fields: %s', 'wellweb-seo' ), implode( ', ', $missing ) )
    ), 400 );
  }

  // Encrypt and save
  $encrypted = wellweb_seo_encrypt_api_key( wp_json_encode( $data ) );
  update_option( 'wellweb-seo-gsc-service-account', $encrypted );

  wp_send_json_success( array(
    'message' => __( 'Saved', 'wellweb-seo' ),
    'email' => $data['client_email']
  ) );
}

