<?php
/**
 * SEO Templates page.
 *
 * Per-post-type title formula configuration with a preset library.
 * Storage: option `wellweb-seo-title-formulas` (array<post_type, string>).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once __DIR__ . '/functions.php';
include_once __DIR__ . '/title-presets.php';
include_once __DIR__ . '/title-formula.php';

const WELLWEB_SEO_TEMPLATES_PAGE_SLUG = 'wellweb-seo-templates';
const WELLWEB_SEO_TEMPLATES_GROUP     = 'wellweb-seo-templates-settings';

add_action( 'admin_menu', 'wellweb_seo_templates_register_page', 12 );
function wellweb_seo_templates_register_page() {
  // One guard, one declaration. The guard is the user's Features switch;
  // the declaration tells the nav this screen exists. See includes/admin-nav.php.
  if ( ! wellweb_seo_nav_should_register( 'templates' ) ) {
      return;
  }

  // The nav registers every screen; this declares which module this is and
  // what renders it. See includes/admin-nav.php.
  wellweb_seo_nav_register( 'templates', 'wellweb_seo_templates_render_page' );
}

add_action( 'admin_init', 'wellweb_seo_templates_register_settings' );
function wellweb_seo_templates_register_settings() {
  register_setting( WELLWEB_SEO_TEMPLATES_GROUP, WELLWEB_SEO_TITLE_FORMULAS_OPTION, array(
    'type'              => 'array',
    'sanitize_callback' => 'wellweb_seo_sanitize_title_formulas',
    'default'           => array(),
  ) );
}

function wellweb_seo_sanitize_title_formulas( $input ) {
  if ( ! is_array( $input ) ) return array();
  $clean = array();
  foreach ( $input as $key => $value ) {
    $k = $key === '_default' ? '_default' : sanitize_key( $key );
    $v = sanitize_text_field( (string) $value );
    if ( $v !== '' ) $clean[ $k ] = $v;
  }
  return $clean;
}


/**
 * Title and description rules, one per post type.
 *
 * Extracted from the page callback so the Settings screen can render it as a
 * section. Unchanged otherwise: the redesign folds six screens into four, and
 * folding is composition — not a rewrite of markup that already renders
 * correctly and already knows how to save itself.
 *
 * @return void
 */
function wellweb_seo_templates_render_section() {
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'Insufficient permissions.', 'wellweb-seo' ) );
  }

  $targets   = wellweb_seo_get_template_targets();
  $formulas  = wellweb_seo_get_title_formulas();
  $variables = array(
    '{title}', '{brand}', '{site_name}', '{tagline}', '{post_type}',
    '{author}', '{category}', '{primary_category}', '{tags}',
    '{date}', '{price}', '{vendor}',
  );
  ?>
    <form method="post" action="options.php">
      <?php settings_fields( WELLWEB_SEO_TEMPLATES_GROUP ); ?>

      <div class="wpds-card">
        <div class="wpds-card__head">
          <div class="wpds-card__title"><?php esc_html_e( 'Title formulas', 'wellweb-seo' );?></div>
          <div class="wpds-card__sub"><?php esc_html_e( 'Resolved at render time. Manual SEO Title on the post still wins when set.', 'wellweb-seo' );?></div>
        </div>
        <div class="wpds-card__body">
          <table class="wpds-tbl">
            <thead>
              <tr>
                <th class="wellweb-tpl-col--type"><?php esc_html_e( 'Post type / taxonomy', 'wellweb-seo' );?></th>
                <th><?php esc_html_e( 'Active formula', 'wellweb-seo' );?></th>
                <th class="wellweb-tpl-col--preset"><?php esc_html_e( 'Preset library', 'wellweb-seo' );?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ( $targets as $slug => $label ):
                $value    = isset( $formulas[ $slug ] ) ? $formulas[ $slug ] : '';
                $presets  = wellweb_seo_get_title_presets( $slug );
                $field_id = 'wwsf-' . sanitize_key( $slug );
              ?>
              <tr>
                <td>
                  <strong class="wpds-text-ink"><?php echo esc_html( $label );?></strong>
                  <div class="wpds-mono wpds-fs-11 wpds-text-muted"><?php echo esc_html( $slug );?></div>
                </td>
                <td>
                  <input type="text"
                         id="<?php echo esc_attr( $field_id );?>"
                         class="wpds-input wpds-input--mono"
                         name="<?php echo esc_attr( WELLWEB_SEO_TITLE_FORMULAS_OPTION );?>[<?php echo esc_attr( $slug );?>]"
                         value="<?php echo esc_attr( $value );?>"
                         placeholder="<?php echo $slug === '_default' ? '{title} | {brand}' : esc_attr__('Leave blank to use default', 'wellweb-seo');?>" />
                </td>
                <td>
                  <select class="wpds-select wellweb-preset-picker" data-target="<?php echo esc_attr( $field_id );?>">
                    <option value=""><?php esc_html_e( 'Apply preset…', 'wellweb-seo' );?></option>
                    <?php foreach ( $presets as $preset ): ?>
                      <option value="<?php echo esc_attr( $preset );?>"><?php echo esc_html( $preset );?></option>
                    <?php endforeach; ?>
                  </select>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>

          <div class="wpds-cluster wpds-cluster--tight wpds-mt-4">
            <strong class="wpds-text-ink wpds-me-1"><?php esc_html_e( 'Variables', 'wellweb-seo' );?>:</strong>
            <?php foreach ( $variables as $v ) echo '<span class="wpds-token">' . esc_html( $v ) . '</span>'; ?>
          </div>
        </div>
        <div class="wpds-card__foot">
          <?php submit_button( __( 'Save formulas', 'wellweb-seo' ), 'primary', 'submit', false, array( 'class' => 'wpds-btn' ) );?>
          <span class="wpds-muted wpds-fs-12"><?php esc_html_e( 'Changes apply immediately to posts without a manual SEO Title.', 'wellweb-seo' );?></span>
        </div>
      </div>
    </form>

    <div class="wpds-card">
      <div class="wpds-card__head">
        <div class="wpds-card__title"><?php esc_html_e( 'Live preview', 'wellweb-seo' );?></div>
        <div class="wpds-card__sub"><?php esc_html_e( 'Resolved against the most-recent published item of each post type.', 'wellweb-seo' );?></div>
      </div>
      <div class="wpds-card__body wellweb-card__body--flush">
        <table class="wpds-tbl wpds-tbl--flush">
          <tbody>
          <?php
          foreach ( $targets as $slug => $label ) {
            if ( $slug === '_default' ) continue;
            if ( taxonomy_exists( $slug ) ) {
              $terms = get_terms( array( 'taxonomy' => $slug, 'number' => 1, 'hide_empty' => false ) );
              $sample = ( !is_wp_error($terms) && !empty($terms) ) ? $terms[0] : null;
            } else {
              $posts = get_posts( array( 'post_type' => $slug, 'numberposts' => 1, 'post_status' => 'publish' ) );
              $sample = !empty($posts) ? $posts[0] : null;
            }
            if ( ! $sample ) continue;
            $resolved = wellweb_seo_resolve_title( $sample );
            echo '<tr>';
            echo '<td class="wellweb-tpl-col--type"><strong class="wpds-text-ink">' . esc_html( $label ) . '</strong></td>';
            echo '<td><code class="wpds-mono">' . esc_html( $resolved ?: '— no formula —' ) . '</code></td>';
            echo '</tr>';
          }
          ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php
}

/**
 * The screen on its own slug, kept while the slug is still navigable.
 *
 * Settings renders wellweb_seo_templates_render_section() as one of its sections; this renders
 * the same section under its own heading, so a bookmark still works and the
 * page shell's "Also in this section" index still has somewhere to send
 * people. Both go in the change that adds this slug to the redirect map.
 */
function wellweb_seo_templates_render_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Insufficient permissions.', 'wellweb-seo' ) );
    }

    wellweb_seo_admin_page_open( 'templates', __( 'Titles & formulas', 'wellweb-seo' ) );
    wellweb_seo_templates_render_section();
    wellweb_seo_admin_page_close();
}
