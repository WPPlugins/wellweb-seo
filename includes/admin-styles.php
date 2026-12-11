<?php
/**
 * Well Web SEO Design System (WPDS) — admin styles + page-shell helper.
 *
 * Every plugin admin page wraps its content with wellweb_seo_admin_page_open()
 * / wellweb_seo_admin_page_close() so they share a consistent header (page
 * title with the W mark + version badge), an active-tab strip, and the
 * stylesheet that ships in assets/css/wpds.css.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Enqueue the design system.
 *
 * One stylesheet, one handle, callable from anywhere. It used to be four
 * sheets with four handles and no declared dependencies between them, which
 * meant the cascade order was whatever each screen happened to enqueue — so a
 * table on Snapshots and the same table on Redirects genuinely resolved to
 * different rules. That is fixed by there being one of everything, not by
 * declaring dependencies between four things.
 *
 * Safe to call more than once; WordPress deduplicates by handle.
 *
 * @return void
 */
function wellweb_seo_enqueue_wpds() {
  $css_file = plugin_dir_path( __DIR__ ) . 'assets/css/wpds.css';
  if ( ! file_exists( $css_file ) ) {
    return;
  }

  wp_enqueue_style(
    'wellweb-wpds',
    plugins_url( 'assets/css/wpds.css', dirname( __FILE__ ) ),
    array(),
    filemtime( $css_file )
  );

  // v2 — the simplified admin's components, vendored from the design project
  // (see docs/design/README.md). A separate file with a declared dependency
  // rather than appended to wpds.css, for two reasons: it stays a verbatim
  // copy that can be re-vendored without a merge, and `array('wellweb-wpds')`
  // makes the load order a fact rather than a coincidence — which is the bug
  // four unordered stylesheets caused last time.
  $v2 = plugin_dir_path( __DIR__ ) . 'assets/css/wpds-v2.css';
  if ( file_exists( $v2 ) ) {
    wp_enqueue_style(
      'wellweb-wpds-v2',
      plugins_url( 'assets/css/wpds-v2.css', dirname( __FILE__ ) ),
      array( 'wellweb-wpds' ),
      filemtime( $v2 )
    );
  }

  // Corrections, and they have to be third. They used to be the last section
  // of wpds.css, which sounds equivalent and is not: the vendored sheet is
  // enqueued AFTER wpds.css, so any correction written at the same specificity
  // as the v2 rule it corrects was being overridden by it. Six were — the Home
  // checklist, the health stat separators, the metabox label row, the page-head
  // meta — and they shipped doing nothing at all.
  //
  // Depends on the v2 handle rather than the base handle, so "last" is declared
  // rather than assumed.
  $fixes = plugin_dir_path( __DIR__ ) . 'assets/css/wpds-fixes.css';
  if ( file_exists( $fixes ) ) {
    wp_enqueue_style(
      'wellweb-wpds-fixes',
      plugins_url( 'assets/css/wpds-fixes.css', dirname( __FILE__ ) ),
      array( file_exists( $v2 ) ? 'wellweb-wpds-v2' : 'wellweb-wpds' ),
      filemtime( $fixes )
    );
  }

  /** This action is documented in includes/hooks.php */
  do_action( 'wellweb_seo_enqueue_design_system_styles' );
}

/**
 * The one stylesheet that belongs on every admin screen rather than on ours.
 *
 * It hides the sidebar rows registered for screens that are reached from inside
 * another screen. The sidebar renders everywhere, so this has to load
 * everywhere; it is a dozen bytes and one selector.
 */
add_action( 'admin_enqueue_scripts', 'wellweb_seo_enqueue_admin_menu_css' );
function wellweb_seo_enqueue_admin_menu_css() {
  $file = plugin_dir_path( __DIR__ ) . 'assets/css/admin-menu.css';
  if ( ! file_exists( $file ) ) {
    return;
  }

  wp_enqueue_style(
    'wellweb-seo-admin-menu',
    plugins_url( 'assets/css/admin-menu.css', dirname( __FILE__ ) ),
    array(),
    filemtime( $file )
  );
}

add_action( 'admin_enqueue_scripts', 'wellweb_seo_enqueue_design_system' );
function wellweb_seo_enqueue_design_system( $hook ) {
  // Load on any Well Web SEO plugin admin page (well-web_page_wellweb-seo-*,
  // admin_page_wellweb-seo-*, etc.), on the shared "Well Web" parent screen,
  // and on post-edit screens, where the SEO Headers metabox + .wpds-modal
  // schema editor live.
  //
  // edit.php is in that list too, and was not. The plugin puts three things on
  // the post list — the SEO column, the Quick Edit panel and the Bulk Edit
  // panel — all of them written in wpds-* classes, against a stylesheet that
  // was never enqueued there. They rendered as unstyled text and a stack of
  // bare controls. Nothing about the markup said so; the sheet simply wasn't
  // on the page.
  $is_plugin_page = ( 'toplevel_page_wellweb' === $hook || strpos( (string) $hook, 'wellweb-seo' ) !== false );
  $is_post_edit   = in_array( $hook, array( 'post.php', 'post-new.php', 'edit.php' ), true );

  if ( ! $is_plugin_page && ! $is_post_edit ) {
    return;
  }

  wellweb_seo_enqueue_wpds();

  // Shared dialog helper — drop-in replacement for native confirm/alert/prompt
  // that renders inside .wpds-modal so it matches the rest of the plugin admin.
  // Loaded on the same surfaces as wpds.css so callers can rely on it.
  $js_file = plugin_dir_path( __DIR__ ) . 'assets/js/wpds-dialog.js';
  if ( file_exists( $js_file ) ) {
    wp_enqueue_script(
      'wellweb-wpds-dialog',
      plugins_url( 'assets/js/wpds-dialog.js', dirname( __FILE__ ) ),
      array( 'jquery' ),
      filemtime( $js_file ),
      true
    );
  }
}


/**
 * Tabs definition — every screen the user could navigate to, with the section
 * it belongs to.
 *
 * Derived from the module registry (includes/modules.php) rather than being a
 * hand-kept list, so a module cannot exist without a tab or gain a tab it was
 * never given a home for. The shape of each entry is unchanged from when this
 * was a literal array, because the `wellweb_seo_admin_tabs` filter is public.
 *
 * NOTE: nothing renders these as a tab strip any more — the four sections are
 * sidebar items and each is one screen. This is kept because the
 * `wellweb_seo_admin_tabs` filter is public and the label/section map is what
 * resolves a legacy `$active_tab` to its screen. See docs/design/README.md §1.
 *
 * A tab exists for a module that is switched on, available, and whose screen
 * registered on this request. Anything else has no tab.
 *
 * @return array<string,array<string,mixed>> tab id => { page, label, section, badge? }
 */
function wellweb_seo_tabs_def() {
  $tabs = array();

  foreach ( wellweb_seo_modules() as $id => $module ) {
    if ( $module['section'] === '' || ! empty( $module['hidden'] ) ) {
      continue;
    }
    // A module the user switched off, or one its add-on withholds, has no tab.
    if ( ! wellweb_seo_module_is_available( $id ) ) {
      continue;
    }
    // Nor does a module with no screen yet. Several modules can be views of
    // one screen, and only the screen's owner declares itself to the nav — so
    // the question is whether the OWNER registered, not whether this view did.
    $owner = wellweb_seo_module_for_page( $module['page'] );
    $owner_id = $owner ? $owner['id'] : $id;
    if ( ! wellweb_seo_nav_is_registered( $owner_id ) ) {
      continue;
    }

    $tabs[ $module['tab'] ] = array(
      'page'    => $module['page'],
      'args'    => $module['args'],
      'label'   => $module['label'],
      'section' => $module['section'],
      'order'   => $module['order'],
      'badge'   => $module['badge'],
    );
  }

  /**
   * Extension point for add-ons that register their own admin page.
   *
   * Without it an add-on would have to duplicate this nav or ship an orphan
   * page reachable only by URL.
   *
   * Entries added here may omit `section`; it is resolved from the registry by
   * page slug below, falling back to Settings. That keeps an add-on written
   * against the old flat tab strip working without an update.
   *
   * @param array $tabs id => { page, label, section?, badge? }
   */
  $tabs = apply_filters( 'wellweb_seo_admin_tabs', $tabs );

  foreach ( $tabs as $id => $tab ) {
    if ( ! empty( $tab['section'] ) ) {
      continue;
    }
    $module = ! empty( $tab['page'] ) ? wellweb_seo_module_for_page( $tab['page'] ) : null;
    $tabs[ $id ]['section'] = $module ? $module['section'] : 'settings';
    if ( ! isset( $tabs[ $id ]['order'] ) ) {
      $tabs[ $id ]['order'] = $module ? $module['order'] : 900;
    }
  }

  return $tabs;
}


/**
 * The admin URL for a tab, including any args that identify a view within a
 * shared screen.
 *
 * A `page` that already carries query args (`slug&key=value`) is passed
 * through rather than rebuilt — re-encoding it would double-escape the
 * ampersand.
 *
 * @param array<string,mixed> $tab Entry from wellweb_seo_tabs_def().
 * @return string
 */
function wellweb_seo_tab_url( $tab ) {
  $page = isset( $tab['page'] ) ? (string) $tab['page'] : '';

  if ( strpos( $page, '&' ) !== false ) {
    return admin_url( 'admin.php?page=' . $page );
  }

  $args = array( 'page' => $page );
  if ( ! empty( $tab['args'] ) && is_array( $tab['args'] ) ) {
    $args = array_merge( $args, $tab['args'] );
  }

  return add_query_arg( $args, admin_url( 'admin.php' ) );
}


/**
 * The tabs of one section, ordered.
 *
 * @param string $section
 * @return array<string,array<string,mixed>>
 */
function wellweb_seo_section_tabs_def( $section ) {
  if ( $section === '' ) {
    return array();
  }

  $tabs = array();
  foreach ( wellweb_seo_tabs_def() as $id => $tab ) {
    if ( ( $tab['section'] ?? '' ) === $section ) {
      $tabs[ $id ] = $tab;
    }
  }

  uasort( $tabs, function ( $a, $b ) {
    return (int) ( $a['order'] ?? 900 ) <=> (int) ( $b['order'] ?? 900 );
  } );

  return $tabs;
}


/**
 * Render the page header + tabs strip for a given tab id, and open the
 * `.wrap.wpds` container that the page body lives in.
 *
 * @param string $active_tab    Tab id (key from wellweb_seo_tabs_def()).
 * @param string $title         Optional override for the page title.
 * @param array  $args {
 *   @type string $description  Optional lede paragraph.
 *   @type string $extra_badge  Optional extra badge (e.g. 'AI') next to the title.
 *   @type string $right        Optional HTML rendered on the right of the title row.
 * }
 */
/**
 * The module the current screen renders, by tab id or by the `page` in the URL.
 *
 * Same resolution order as wellweb_seo_current_section(), which asks the same
 * question and throws away everything but the section. Two callers now need
 * the label and the page too, so the lookup is its own function rather than
 * being done twice slightly differently.
 *
 * @param string $active_tab
 * @return array|null
 */
function wellweb_seo_admin_current_module( $active_tab ) {
  $module = wellweb_seo_module_for_tab( $active_tab );
  if ( $module ) {
    return $module;
  }

  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the current screen, not acting on it.
  $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
  return $page !== '' ? wellweb_seo_module_for_page( $page ) : null;
}

/**
 * Every slug that resolves to a section's lead screen.
 *
 * Usually one. It is two for whichever section the nav puts first, because
 * WordPress mirrors a top-level menu into the first slot of its own submenu:
 * the nav registers that lead against the PARENT slug to replace the mirror,
 * and keeps the screen's own slug alive as a hidden page so the dozens of
 * links built from it do not 403.
 *
 * Both have to count as "this is the lead", or the screen reached by its own
 * slug is treated as a sub-screen of itself — which is what it was. Home
 * rendered with a "← Home" link pointing at the page you were already on.
 *
 * The registered slug comes first, so callers wanting one href take the one
 * whose sidebar row actually highlights.
 *
 * @param string $section
 * @return string[] Empty when the section has no screens.
 */
function wellweb_seo_section_lead_pages( $section ) {
  if ( $section === '' ) {
    return array();
  }

  $pages = array();

  if ( function_exists( 'wellweb_seo_nav_section_leads' ) ) {
    $leads = wellweb_seo_nav_section_leads();
    if ( ! empty( $leads[ $section ] ) ) {
      $pages[] = (string) $leads[ $section ];
    }
  }

  // The section's own first tab. Also the whole answer before admin_menu has
  // run, which is the case in tests and on requests that never build a menu.
  $tabs = wellweb_seo_section_tabs_def( $section );
  if ( $tabs ) {
    $lead = reset( $tabs );
    if ( ! empty( $lead['page'] ) ) {
      $pages[] = (string) $lead['page'];
    }
  }

  return array_values( array_unique( $pages ) );
}

/**
 * The one slug to link to when sending somebody back to a section.
 *
 * @param string $section
 * @return string '' when the section has no screens.
 */
function wellweb_seo_section_lead_page( $section ) {
  $pages = wellweb_seo_section_lead_pages( $section );
  return $pages ? $pages[0] : '';
}

function wellweb_seo_admin_page_open( $active_tab, $title = '', $args = array() ) {
  $sections = wellweb_seo_admin_sections();
  $section  = wellweb_seo_current_section( $active_tab );

  // Which screen is this, and is it the one the sidebar row points at?
  $module     = wellweb_seo_admin_current_module( $active_tab );
  $lead_pages = wellweb_seo_section_lead_pages( $section );
  $lead_page  = $lead_pages ? $lead_pages[0] : '';
  $is_lead    = $module && $lead_pages && in_array( (string) $module['page'], $lead_pages, true );

  // A section's LEAD screen is titled after the section: five sidebar rows,
  // five screens, and on those the section IS the screen.
  //
  // Every other screen is titled after ITSELF, which it was not. Five screens
  // reach the user only through their section's "More tools" list, and they
  // fell through to this same section label — so clicking "Sitemap" landed on
  // a page headed "Traffic", holding content that looked nothing like the
  // Traffic screen you had just left. It read as a broken redirect, which is
  // exactly how it was reported.
  if ( $title === '' && $module && ! $is_lead ) {
    $title = (string) $module['label'];
  }
  if ( $title === '' ) {
    $title = isset( $sections[ $section ] ) ? $sections[ $section ]['label'] : '';
  }
  if ( $title === '' ) {
    $tabs  = wellweb_seo_tabs_def();
    $title = isset( $tabs[ $active_tab ] ) ? $tabs[ $active_tab ]['label'] : '';
  }

  // A screen with no row of its own says where it sits and how to get back.
  // The sidebar highlights the section, but the section it highlights is not
  // the page you are on, and that gap is what left people pressing Back.
  $back = '';
  if ( ! $is_lead && $lead_page !== '' && isset( $sections[ $section ] ) ) {
    $back = sprintf(
      '<a class="wpds-backlink" href="%s"><span aria-hidden="true">&larr;</span> %s</a>',
      esc_url( admin_url( 'admin.php?page=' . $lead_page ) ),
      esc_html( $sections[ $section ]['label'] )
    );
  }

  // `meta` replaced `description`. A lede paragraph under a heading is a
  // sentence nobody reads twice; the same words next to the title, muted, say
  // what this screen is about ("acmewinery.com · last scan 2 hours ago")
  // without occupying a line of its own. Explanation that earns a paragraph
  // belongs inside the section it explains.
  $meta  = isset( $args['meta'] ) ? $args['meta'] : ( isset( $args['description'] ) ? $args['description'] : '' );
  $right = isset( $args['right'] ) ? $args['right'] : '';

  // Home reads as a summary and wants the shorter measure; the working screens
  // are tables and forms and want the room.
  $narrow = ! empty( $args['narrow'] ) || $section === 'home';
  ?>
  <div class="wrap wpds wpds-v2 <?php echo $narrow ? 'wpds-page--narrow' : 'wpds-page'; ?>">
    <?php if ( $back !== '' ): ?>
      <nav class="wpds-pagehead__back"><?php echo wp_kses_post( $back ); ?></nav>
    <?php endif; ?>
    <header class="wpds-pagehead">
      <h1 class="wpds-page-title"><?php echo esc_html( $title ); ?></h1>
      <?php if ( $meta !== '' ): ?>
        <span class="wpds-pagehead__meta"><?php echo wp_kses_post( $meta ); ?></span>
      <?php endif; ?>
      <?php if ( $right !== '' ): ?>
        <div class="wpds-pagehead__actions"><?php echo wp_kses_post( $right ); ?></div>
      <?php endif; ?>
    </header>
  <?php
}

/**
 * The screens in a section that a person can actually navigate to.
 *
 * One definition, two callers — the per-section footer and the map of
 * everything on Home. They were going to be written twice and drift: the footer
 * is "what else is in this section", the map is "what is there at all", and the
 * only difference is whether the section's own lead screen counts. That
 * difference is the `$exclude_lead` argument; every other rule about what is a
 * navigable screen is stated once, here.
 *
 * It used to select on `hidden` instead, which was a different question wearing
 * the same clothes and got the answer wrong for screens that are views of
 * another: they had a sidebar row on nobody's screen and were absent from the
 * footer too, so they were reachable only by typing the URL.
 *
 * Excluded, and why:
 *
 *   - Interstitials (`welcome`, and an add-on's detail views such as one
 *     snapshot). Somewhere you are sent, not somewhere you go.
 *   - Modules carrying `args`. Those are VIEWS of a screen already listed —
 *     the four Bulk tabs share one page — so listing them is listing the same
 *     destination four times.
 *   - Anything that never registered a screen, or that its add-on withholds.
 *   - The screen you are on. Both callers render at the foot of a page, and a
 *     link that reloads the page you are reading looks like broken navigation
 *     rather than a no-op.
 *
 * @param string $section      Section key.
 * @param bool   $exclude_lead True to leave out the screen the sidebar row already points at.
 * @return array<string,array> Module id => module, in registry order.
 */
function wellweb_seo_admin_section_screens( $section, $exclude_lead = false ) {
  if ( $section === '' ) {
    return array();
  }

  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the current screen, not acting on it.
  $current_page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
  $leads        = $exclude_lead ? wellweb_seo_section_lead_pages( $section ) : array();

  $screens = array();
  foreach ( wellweb_seo_modules() as $id => $module ) {
    if ( $module['section'] !== $section ) {
      continue;
    }
    // Interstitials and detail views. Somewhere you are sent from another
    // screen, not somewhere you go — `snapshot_detail` is one snapshot, opened
    // from the list, and listing it beside "Snapshots" says there are two
    // screens when there is one.
    if ( $id === 'welcome' || ! empty( $module['interstitial'] ) ) {
      continue;
    }
    if ( ! empty( $module['args'] ) ) {
      continue;
    }
    if ( $current_page !== '' && $module['page'] === $current_page ) {
      continue;
    }
    if ( $leads && in_array( (string) $module['page'], $leads, true ) ) {
      continue;
    }

    if ( ! wellweb_seo_nav_is_registered( $id ) || ! wellweb_seo_module_is_available( $id ) ) {
      continue;
    }

    $screens[ $id ] = $module;
  }

  uasort( $screens, function ( $a, $b ) {
    return (int) $a['order'] <=> (int) $b['order'];
  } );

  return $screens;
}

/**
 * Where a screen listing should send somebody.
 *
 * @param array<string,mixed> $module
 * @return string
 */
function wellweb_seo_admin_screen_url( $module ) {
  return admin_url( 'admin.php?page=' . $module['page'] );
}

/**
 * One entry in a screen listing — the footer index or the map on Home.
 *
 * @param array<string,mixed> $module
 * @return void
 */
function wellweb_seo_admin_screen_link( $module ) {
  ?>
  <a href="<?php echo esc_url( wellweb_seo_admin_screen_url( $module ) ); ?>">
    <?php echo esc_html( $module['label'] ); ?>
  </a>
  <?php
}







/**
 * Close the wpds page wrapper opened by wellweb_seo_admin_page_open().
 */
function wellweb_seo_admin_page_close() {
  // The per-section footer menu used to render here. It is gone
  // (docs/plans/the-redesign.md §12): every screen either has a sidebar row or
  // is linked from the screen that owns it. Home's map of every screen came
  // back as the collapsed "All tools" fold — see wellweb_seo_dashboard_tools().
  // run-nav-tests.php asserts that reachability holds.
  echo '</div>';
}
