<?php
/**
 * Brand & Reviews settings page.
 *
 * Owns the site's identity for schema purposes (Organization OR Person)
 * plus the Reviews / aggregateRating module configuration.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once __DIR__ . '/functions.php';

const WELLWEB_SEO_BRAND_PAGE_SLUG  = 'wellweb-seo-brand';
const WELLWEB_SEO_BRAND_GROUP      = 'wellweb-seo-brand-settings';

add_action( 'admin_menu', 'wellweb_seo_brand_register_page', 11 );
function wellweb_seo_brand_register_page() {
  // One guard, one declaration. The guard is the user's Features switch;
  // the declaration tells the nav this screen exists. See includes/admin-nav.php.
  if ( ! wellweb_seo_nav_should_register( 'brand' ) ) {
      return;
  }

  // The nav registers every screen; this declares which module this is and
  // what renders it. See includes/admin-nav.php.
  wellweb_seo_nav_register( 'brand', 'wellweb_seo_brand_render_page' );
}

add_action( 'admin_init', 'wellweb_seo_brand_register_settings' );
function wellweb_seo_brand_register_settings() {
  // Re-register existing brand options under the Brand page's settings group
  // so they save on Brand-page submission. They were originally registered in
  // includes/options.php under the wellweb-seo-settings group; keeping that
  // registration intact would cause double-registration warnings, so the
  // General-page registration is removed there.
  register_setting( WELLWEB_SEO_BRAND_GROUP, 'wellweb-seo-schema-is-person', array(
    'type' => 'boolean', 'default' => false,
    'sanitize_callback' => 'wellweb_seo_sanitize_checkbox',
  ) );
  register_setting( WELLWEB_SEO_BRAND_GROUP, 'wellweb-seo-person', array(
    'type' => 'array', 'default' => array(),
    'sanitize_callback' => 'wellweb_seo_sanitize_person',
  ) );
  register_setting( WELLWEB_SEO_BRAND_GROUP, 'wellweb-seo-company', array(
    'type' => 'array', 'default' => array(),
    'sanitize_callback' => 'wellweb_seo_sanitize_company',
  ) );
  register_setting( WELLWEB_SEO_BRAND_GROUP, 'wellweb-seo-website', array(
    'type' => 'array', 'default' => array(),
    'sanitize_callback' => 'wellweb_seo_sanitize_website',
  ) );

  // Reviews
  register_setting( WELLWEB_SEO_BRAND_GROUP, 'wellweb-seo-reviews', array(
    'type'              => 'array',
    'sanitize_callback' => array( WellWeb_Reviews_Manager::init(), 'sanitize_config' ),
    'default'           => array(),
  ) );
  // Default social share image — used as the og:image / twitter:image fallback
  // when a page has no image of its own (see wellweb_seo_default_social_image).
  register_setting( WELLWEB_SEO_BRAND_GROUP, 'wellweb-seo-social-image', array(
    'type'              => 'string',
    'sanitize_callback' => 'esc_url_raw',
    'default'           => '',
  ) );

  register_setting( WELLWEB_SEO_BRAND_GROUP, 'wellweb-seo-google-places-api-key', array(
    'type' => 'string', 'sanitize_callback' => 'wellweb_seo_sanitize_api_key',
  ) );
  register_setting( WELLWEB_SEO_BRAND_GROUP, 'wellweb-seo-yelp-api-key', array(
    'type' => 'string', 'sanitize_callback' => 'wellweb_seo_sanitize_api_key',
  ) );
  register_setting( WELLWEB_SEO_BRAND_GROUP, 'wellweb-seo-trustpilot-api-key', array(
    'type' => 'string', 'sanitize_callback' => 'wellweb_seo_sanitize_api_key',
  ) );
}


/**
 * Brand identity, and the review source that feeds aggregateRating.
 *
 * Extracted from the page callback so the Settings screen can render it as a
 * section. Unchanged otherwise: the redesign folds six screens into four, and
 * folding is composition — not a rewrite of markup that already renders
 * correctly and already knows how to save itself.
 *
 * @return void
 */
function wellweb_seo_brand_render_section() {
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'Insufficient permissions.', 'wellweb-seo' ) );
  }
  $is_person = (bool) get_option('wellweb-seo-schema-is-person', false);
  ?>
    <form method="post" action="options.php">
      <?php settings_fields( WELLWEB_SEO_BRAND_GROUP );?>

      <div class="wpds-card">
        <div class="wpds-card__head">
          <div class="wpds-card__title"><?php esc_html_e( 'Brand identity', 'wellweb-seo' );?></div>
          <div class="wpds-card__sub"><?php esc_html_e( 'Used as the canonical Organization/Person entity in your @graph.', 'wellweb-seo' );?></div>
        </div>
        <div class="wpds-card__body">
          <div class="wpds-row">
            <div class="wpds-row__label"><?php esc_html_e( 'Entity type', 'wellweb-seo' );?></div>
            <div class="wpds-row__field">
              <label class="wpds-radio wpds-me-4">
                <input type="radio" name="wellweb-seo-schema-is-person" value="0" <?php checked( !$is_person );?> />
                <?php esc_html_e('Organization', 'wellweb-seo');?>
              </label>
              <label class="wpds-radio">
                <input type="radio" name="wellweb-seo-schema-is-person" value="1" <?php checked( $is_person );?> />
                <?php esc_html_e('Person', 'wellweb-seo');?>
              </label>
            </div>
          </div>

          <?php $website = (array) get_option( 'wellweb-seo-website', array() ); ?>
          <div class="wpds-row">
            <div class="wpds-row__label">
              <label for="wellweb-seo-website-name"><?php esc_html_e( 'Site name', 'wellweb-seo' );?></label>
              <span class="wpds-hint"><?php esc_html_e( 'The name Google shows for your site in results. Empty uses the name below.', 'wellweb-seo' );?></span>
            </div>
            <div class="wpds-row__field">
              <input type="text" id="wellweb-seo-website-name" name="wellweb-seo-website[name]" class="wpds-input"
                     placeholder="<?php echo esc_attr( html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) );?>"
                     value="<?php echo esc_attr( $website['name'] ?? '' );?>" />
            </div>
          </div>
          <div class="wpds-row">
            <div class="wpds-row__label">
              <label for="wellweb-seo-website-alternate"><?php esc_html_e( 'Alternate site name', 'wellweb-seo' );?></label>
              <span class="wpds-hint"><?php esc_html_e( 'An abbreviation or other name Google may show instead. One per line.', 'wellweb-seo' );?></span>
            </div>
            <div class="wpds-row__field">
              <textarea id="wellweb-seo-website-alternate" name="wellweb-seo-website[alternateName]" class="wpds-textarea" rows="2"><?php echo esc_textarea( $website['alternateName'] ?? '' );?></textarea>
            </div>
          </div>

          <hr class="wpds-divider" />

          <?php
          if ( function_exists( 'wellweb_seo_settings_schema_person_field' ) ) {
            echo '<div data-entity="person" style="' . ( $is_person ? '' : 'display:none;' ) . '">';
            wellweb_seo_settings_schema_person_field();
            echo '</div>';
          }
          if ( function_exists( 'wellweb_seo_settings_schema_company_field' ) ) {
            echo '<div data-entity="company" style="' . ( $is_person ? 'display:none;' : '' ) . '">';
            wellweb_seo_settings_schema_company_field();
            echo '</div>';
          }
          ?>
        </div>
      </div>

      <div class="wpds-card">
        <div class="wpds-card__head">
          <div class="wpds-card__title"><?php esc_html_e( 'Default social share image', 'wellweb-seo' );?></div>
          <div class="wpds-card__sub"><?php esc_html_e( 'Used for og:image / twitter:image when a page has no image of its own.', 'wellweb-seo' );?></div>
        </div>
        <div class="wpds-card__body">
          <div class="wpds-row">
            <div class="wpds-row__label">
              <label for="wellweb-seo-social-image"><?php esc_html_e( 'Image URL', 'wellweb-seo' );?></label>
              <span class="wpds-hint"><?php esc_html_e( 'Recommended 1200×630 (1.91:1). A logo is used only as a last resort and may crop poorly.', 'wellweb-seo' );?></span>
            </div>
            <div class="wpds-row__field">
              <input type="url" id="wellweb-seo-social-image" name="wellweb-seo-social-image" class="wpds-input"
                     placeholder="https://example.com/social-card-1200x630.jpg"
                     value="<?php echo esc_attr( get_option( 'wellweb-seo-social-image', '' ) );?>" />
              <button type="button" class="wpds-btn wpds-btn--secondary wellweb-seo-btn-media" data-target="#wellweb-seo-social-image"><?php esc_html_e( 'Add image', 'wellweb-seo' );?></button>
              <p class="wpds-muted wpds-mt-2 wpds-fs-12">
                <?php esc_html_e( 'Fallback order: page image → featured image → first content image → this image → brand logo.', 'wellweb-seo' );?>
              </p>
            </div>
          </div>
        </div>
      </div>

      <?php
      /** This action is documented in includes/hooks.php */
      do_action( 'wellweb_seo_brand_section_cards' );
      ?>

      <div class="wpds-card">
        <div class="wpds-card__head">
          <div class="wpds-card__title"><?php esc_html_e( 'Reviews / aggregateRating', 'wellweb-seo' );?></div>
          <div class="wpds-card__sub"><?php esc_html_e( 'Pulls a rating + review count and attaches it to the brand schema for star eligibility.', 'wellweb-seo' );?></div>
        </div>
        <div class="wpds-card__body">
          <?php
          if ( function_exists( 'wellweb_seo_settings_reviews_field' ) ) {
            wellweb_seo_settings_reviews_field();
          }
          ?>
        </div>
      </div>

      <?php submit_button(); ?>
    </form>
  <?php
}

/**
 * The screen on its own slug, kept while the slug is still navigable.
 *
 * Settings renders wellweb_seo_brand_render_section() as one of its sections; this renders
 * the same section under its own heading, so a bookmark still works and the
 * page shell's "Also in this section" index still has somewhere to send
 * people. Both go in the change that adds this slug to the redirect map.
 */
function wellweb_seo_brand_render_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Insufficient permissions.', 'wellweb-seo' ) );
    }

    wellweb_seo_admin_page_open( 'brand', __( 'Brand & reviews', 'wellweb-seo' ) );
    wellweb_seo_brand_render_section();
    wellweb_seo_admin_page_close();
}
