<?php
/**
 * Plugin Name: Well Web SEO
 * Plugin URI: https://wellweb.marketing/tools/wellweb-seo/
 * Description: Technical SEO for WordPress: meta titles and descriptions, JSON-LD schema with validation, sitemaps, redirects, and Search Console verdicts.
 * Version: 2.34.1
 * Author: Well Web Marketing
 * Author URI: https://wellweb.marketing/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wellweb-seo
 * Requires PHP: 8.2
 * Requires at least: 6.8
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin file constant for activation/deactivation hooks
define( 'WELLWEB_SEO_PLUGIN_FILE', __FILE__ );
define( 'WELLWEB_SEO_VERSION', '2.34.1' );

// Where the separate, paid Well Web SEO Pro add-on is described. Linked from one
// line at the foot of the Settings screen; nothing in this plugin depends on it.
define( 'WELLWEB_SEO_ADDON_URL', 'https://wellweb.marketing/wellweb-seo-pro/' );

// First-run setup wizard transient — fires on the *first* activation only.
// register_activation_hook also runs on the deactivate/reactivate cycle WP uses for
// plugin updates, so an unconditional set_transient() would re-fire the wizard on
// every update. The install marker prevents that. Existing installs being upgraded
// from <2.13.2 are detected via heuristic (any of the core option keys already set)
// so they don't see the wizard one final time on the bump to 2.13.2.
register_activation_hook( __FILE__, 'wellweb_seo_set_wizard_flag' );
function wellweb_seo_set_wizard_flag() {
  if ( get_option( 'wellweb_seo_install_completed' ) ) {
    return;
  }

  $heuristic_keys = array(
    'wellweb-seo-company',
    'wellweb-seo-person',
    'wellweb-seo-title-formulas',
    'wellweb-seo-post-types',
    'wellweb-seo-gsc-service-account',
  );
  foreach ( $heuristic_keys as $k ) {
    if ( get_option( $k ) ) {
      // Pre-existing install — mark complete and don't redirect.
      update_option( 'wellweb_seo_install_completed', current_time( 'mysql' ), true );
      return;
    }
  }

  // Genuinely fresh install.
  update_option( 'wellweb_seo_install_completed', current_time( 'mysql' ), true );
  // Not from WP-CLI: nobody is at a screen to be redirected, and the next
  // person to open wp-admin did not ask for a wizard.
  if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
    set_transient( 'wellweb_seo_show_wizard', 1, 30 * MINUTE_IN_SECONDS );
  }
}

// include "config.php";

// Extension points: the actions and filters another plugin may use to add to
// this one. Documentation only — it declares nothing.
include dirname(__FILE__) . "/includes/hooks.php";

// The module registry and the navigation built from it. Both must load before
// admin-styles.php, which asks them which section a screen belongs to.
include dirname(__FILE__) . "/includes/modules.php";
include dirname(__FILE__) . "/includes/admin-nav.php";

// The Schema.org types the plugin offers, and the selector both screens render
// from. A pure registry with no side effects, loaded ahead of everything that
// reads it — the post editor's panel at line ~90 and the bulk sweep's, which
// the add-on pulls in later still.
include dirname(__FILE__) . "/includes/schema-types.php";

include dirname(__FILE__) . "/includes/admin-styles.php";
include dirname(__FILE__) . "/includes/headers.php";
include dirname(__FILE__) . "/includes/title-formula.php";
include dirname(__FILE__) . "/includes/title-presets.php";
include dirname(__FILE__) . "/includes/bulk-runs.php";
include dirname(__FILE__) . "/includes/onboarding.php";
include dirname(__FILE__) . "/includes/conflicts.php";
include dirname(__FILE__) . "/includes/reviews/class-reviews-manager.php";
include dirname(__FILE__) . "/includes/options.php";
include dirname(__FILE__) . "/includes/dashboard-coverage.php";
include dirname(__FILE__) . "/includes/options-dashboard.php";
include dirname(__FILE__) . "/includes/options-brand.php";
include dirname(__FILE__) . "/includes/options-templates.php";
include dirname(__FILE__) . "/includes/options-bulk.php";
include dirname(__FILE__) . "/includes/metabox.php";
include dirname(__FILE__) . "/includes/sitemap.php";

include dirname(__FILE__) . "/includes/redirect.php";
include dirname(__FILE__) . "/includes/not-found.php";
include dirname(__FILE__) . "/includes/sitemap-custom.php";
// /llms.txt — free since 2.31.0; was in the add-on's Content & GEO module.
include dirname(__FILE__) . "/includes/llms-txt.php";
include dirname(__FILE__) . "/includes/json-ld.php";
include dirname(__FILE__) . "/includes/brand-sanitize.php";

// Quick Edit columns + inline SEO fields (free)
include dirname(__FILE__) . "/includes/quick-edit.php";

// The separate Well Web SEO Pro add-on is its own plugin and attaches through
// includes/hooks.php; nothing here loads it.

// Google service-account sign-in (used by Search Console inspection)
include dirname(__FILE__) . "/includes/google-jwt.php";

// Schema validator (pre-save) + GSC URL Inspection (post-publish verdict)
include dirname(__FILE__) . "/includes/schema-validator.php";
// Prices, stock and SKUs read from the shop rather than from the page. Product
// schema needs numbers, and a model reading a description is the wrong place to
// get them from. No-ops without WooCommerce.
include dirname(__FILE__) . "/includes/schema-commerce.php";
// Shipping and return policy for Product offers, and the Settings section that asks for them.
include dirname(__FILE__) . "/includes/options-shop.php";
// Schema repair — mechanical fixers for malformed JSON-LD. Loaded after the
// validator because it leans on the same tolerant parser, and the review modal
// coordinates through wellweb_seo_repair_schema().
include dirname(__FILE__) . "/includes/schema-repair.php";
include dirname(__FILE__) . "/includes/gsc-inspection.php";

// Indexing Monitor (checks for "Discourage search engines" and noindex URLs).
// Free: it's a health warning about the site's own settings, not a submission.
include dirname(__FILE__) . "/includes/indexing-monitor.php";

// Telemetry — opt-in usage data. NOT anonymous: the payload carries the
// site URL and the administrator email. See includes/telemetry.php.
include dirname(__FILE__) . "/includes/telemetry.php";


// wellweb-multilang integration (hreflang, per-language schema/canonical/sitemap).
// No-op when multilang isn't active.
include dirname(__FILE__) . "/includes/multilang.php";
