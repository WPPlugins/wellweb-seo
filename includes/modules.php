<?php
/**
 * Module registry — what features exist, where they live in the admin, and
 * whether the site has them switched on.
 *
 * This file is descriptive, not behavioural. It answers two questions that
 * were previously answered implicitly, by whichever file happened to call
 * `add_submenu_page`:
 *
 *   1. Which admin section does this feature belong to, and under which tab?
 *      (includes/admin-nav.php)
 *   2. Is it on at all? Everything is, in this release; the question has a
 *      shape here because the navigation asks it.
 *
 * An add-on registers its own screens through the `wellweb_seo_module_flags`,
 * `wellweb_seo_modules` and `wellweb_seo_admin_sections` filters (see
 * includes/hooks.php). A module whose screen is not registered on this
 * request is simply not shown.
 *
 * Two rules keep this file honest:
 *
 *   - **The `page` slug is never invented here.** Every entry records the slug
 *     the feature already registers with WordPress. Renaming a slug breaks
 *     bookmarks and in-plugin links.
 *
 *   - **Switching a module off stops registration, never serving.** Schema,
 *     redirects, and meta already in the database keep being output. A toggle
 *     is not an uninstall.
 *
 * See docs/plans/v2.23.8-design-on-two-plugins.md.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Structural facts about each module: may it be switched off, and is it on
 * before the user has decided.
 *
 * Split out from wellweb_seo_modules() for one reason: this half must be
 * callable at plugin-load time, and the other half must not. index.php consults
 * it to decide which feature files to include at all, which happens before
 * `init` — and WordPress 6.7 onwards raises a notice for any `__()` called that
 * early. `get_option()` is fine there; translation is not.
 *
 * So: no translated strings below this line. Labels, descriptions, and sections
 * live in wellweb_seo_modules(), which nothing calls before `admin_menu`.
 *
 * The two are kept in step by tests/run-nav-tests.php, which asserts the key
 * sets are identical — the failure mode otherwise is a module that is gateable
 * in one half and invisible in the other.
 *
 * @return array<string,array{optional:bool,default_on:bool}>
 */
function wellweb_seo_module_flags() {
    $flags = array(
        // Everything is on, and nothing is switchable.
        //
        // The redesign arrived alongside a Features screen that let a site
        // switch modules off. That screen belongs to a different release; what
        // this file is needed for here is the navigation, which has to know
        // that a module exists and which section it belongs to. So the shape of
        // the answer is kept — callers still ask `wellweb_seo_module_enabled()`
        // — and the answer is always yes.
        //
        'dashboard'       => array( 'optional' => false, 'default_on' => true ),
        'welcome'         => array( 'optional' => false, 'default_on' => true ),

        'bulk'            => array( 'optional' => false, 'default_on' => true ),
        'bulk_alt'        => array( 'optional' => false, 'default_on' => true ),
        'bulk_audit'      => array( 'optional' => false, 'default_on' => true ),

        'sitemap'         => array( 'optional' => false, 'default_on' => true ),
        'redirects'       => array( 'optional' => false, 'default_on' => true ),
        'not_found'       => array( 'optional' => false, 'default_on' => true ),


        'general'         => array( 'optional' => false, 'default_on' => true ),
        'tracking'        => array( 'optional' => false, 'default_on' => true ),
    );

    /** This filter is documented in includes/hooks.php */
    return (array) apply_filters( 'wellweb_seo_module_flags', $flags );
}


/**
 * The admin sections, in menu order.
 *
 * Grouped by what someone is trying to do, which is why Sitemap and Redirects
 * are neighbours (both "make the site crawlable correctly") while Sitemap and
 * Product Feeds are not, despite both emitting XML.
 *
 * @return array<string,array{label:string,order:int}>
 */
function wellweb_seo_admin_sections() {
    $sections = array(
        // Four items, named for what you came to do. The six-section version
        // was named for how the code is organised — "Defaults" and "Settings"
        // are the same errand to anyone who does not maintain this plugin, and
        // "Pages" vs "Technical" put the sitemap and the page list in
        // different places for no reason a user would guess.
        'home' => array(
            'label' => __( 'Home', 'wellweb-seo' ),
            'order' => 10,
        ),
        'content' => array(
            'label' => __( 'Content', 'wellweb-seo' ),
            'order' => 20,
        ),
        'traffic' => array(
            'label' => __( 'Traffic', 'wellweb-seo' ),
            'order' => 30,
        ),
        'settings' => array(
            'label' => __( 'Settings', 'wellweb-seo' ),
            'order' => 40,
        ),
    );

    /** This filter is documented in includes/hooks.php */
    return (array) apply_filters( 'wellweb_seo_admin_sections', $sections );
}

/**
 * Every feature module.
 *
 * Fields:
 *   label      Tab label. Short — it sits in a horizontal bar.
 *   section    Key from wellweb_seo_admin_sections(), or '' for a module with
 *              no screen of its own (a detail view, or headless behaviour).
 *   page       The `admin.php?page=` slug the feature already registers. '' for
 *              a module that has no page at all.
 *   args        Extra query args identifying a view WITHIN that page, e.g.
 *              array( 'tab' => 'alt' ). Several modules may share one `page`
 *              when they are views of one screen; exactly one of them — the one
 *              the screen renders by default — must have no args, because that
 *              is the entry the slug resolves to.
 *   optional   Reserved. Nothing is switchable in this release.
 *   default_on Its state before the user has decided anything.
 *   order      Position within its section.
 *   hidden     Registers a screen, but never appears in a tab bar. Detail views
 *              and interstitials: reachable by URL, not by browsing.
 *
 * @return array<string,array<string,mixed>>
 */
function wellweb_seo_modules() {
    $modules = array(

        // ── Home ────────────────────────────────────────────────────────────
        // A landing screen. Something has to be the first thing a user sees,
        // and a settings form is the wrong thing.
        'dashboard' => array(
            'label'      => __( 'Overview', 'wellweb-seo' ),
            'tab'        => 'overview',
            'page'       => 'wellweb-seo-dashboard',
            'order'      => 10,
            'section'    => 'home',
        ),
        'welcome' => array(
            'label'      => __( 'Setup', 'wellweb-seo' ),
            'tab'        => 'welcome',
            'page'       => 'wellweb-seo-welcome',
            'order'      => 11,
            'section'    => 'home',
            'hidden'     => true,
        ),

        // No args: this is what `wellweb-seo-bulk` renders by default, so it is
        // the entry the bare slug resolves to.
        // Folded into Content (plan §12) when an add-on's Content screen
        // exists to hand off from; listed otherwise, so the Content section
        // never disappears.
        'bulk' => array(
            'label'      => __( 'Titles & descriptions', 'wellweb-seo' ),
            'tab'        => 'bulk',
            'page'       => 'wellweb-seo-bulk',
            'order'      => 20,
            'section'    => 'content',
        ),
        'bulk_alt' => array(
            'label'      => __( 'Image alt text', 'wellweb-seo' ),
            'tab'        => 'bulk-alt',
            'page'       => 'wellweb-seo-bulk',
            'args'       => array( 'tab' => 'alt' ),
            'order'      => 30,
            'section'    => 'content',
            'hidden'     => true,
        ),
        'bulk_audit' => array(
            'label'      => __( 'Image audit', 'wellweb-seo' ),
            'tab'        => 'bulk-audit',
            'page'       => 'wellweb-seo-bulk',
            'args'       => array( 'tab' => 'audit' ),
            'order'      => 50,
            'section'    => 'content',
            'hidden'     => true,
        ),

        // ── Traffic ─────────────────────────────────────────────────────────
        'redirects' => array(
            'label'      => __( 'Traffic', 'wellweb-seo' ),
            'tab'        => 'redirects',
            'page'       => 'wellweb-seo-redirects',
            'order'      => 10,
            'section'    => 'traffic',
        ),
        // The 404 log was a subtab strip inside the Redirects page — a third
        // nav level nobody could see until they were already there.
        'not_found' => array(
            'label'      => __( '404 log', 'wellweb-seo' ),
            'tab'        => 'not-found',
            'page'       => 'wellweb-seo-redirects',
            'args'       => array( 'tab' => 'not-found' ),
            'order'      => 20,
            'section'    => 'traffic',
            'hidden'     => true,
        ),
        'sitemap' => array(
            'label'      => __( 'Sitemap', 'wellweb-seo' ),
            'tab'        => 'sitemap',
            'page'       => 'wellweb-seo-sitemap',
            'order'      => 30,
            'section'    => 'traffic',
        ),


        // ── Settings ────────────────────────────────────────────────────────
        // General absorbs what used to be several screens: Brand & reviews,
        // SEO templates, Google, content types and the advanced block.
        'general' => array(
            'label'      => __( 'General', 'wellweb-seo' ),
            'tab'        => 'general',
            'page'       => 'wellweb-seo-settings',
            'order'      => 10,
            'section'    => 'settings',
        ),
        // Raw head/body/footer script injection. Its own screen rather than a
        // panel in Settings: a textarea that can break the front end should be
        // somewhere you went on purpose.
        'tracking' => array(
            'label'      => __( 'Tracking scripts', 'wellweb-seo' ),
            'tab'        => 'tracking',
            'page'       => 'wellweb-seo-tracking',
            'order'      => 20,
            'section'    => 'settings',
            'hidden'     => true,
        ),
    );

    /** This filter is documented in includes/hooks.php */
    $modules = (array) apply_filters( 'wellweb_seo_modules', $modules );

    // Merge in the structural flags rather than restating them, then default
    // the optional keys so consumers can read any field without isset()
    // gymnastics.
    $flags = wellweb_seo_module_flags();

    foreach ( $modules as $id => $module ) {
        if ( isset( $flags[ $id ] ) ) {
            $module['optional']   = (bool) $flags[ $id ]['optional'];
            $module['default_on'] = (bool) $flags[ $id ]['default_on'];
        }

        $modules[ $id ] = array_merge(
            array(
                'label'      => $id,
                'tab'        => $id,
                'badge'      => '',
                'section'    => '',
                'page'       => '',
                'args'       => array(),
                'order'      => 100,
                'hidden'     => false,
            ),
            $module
        );
        $modules[ $id ]['id'] = $id;
    }

    return $modules;
}

/**
 * One module by ID, or null.
 *
 * @param string $id
 * @return array<string,mixed>|null
 */
function wellweb_seo_module( $id ) {
    $modules = wellweb_seo_modules();
    return isset( $modules[ $id ] ) ? $modules[ $id ] : null;
}

/**
 * The module that owns a given `admin.php?page=` slug, or null.
 *
 * The nav needs this to answer "which section am I in" from the current URL,
 * which is the only thing it can know on a hidden-slug screen.
 *
 * @param string $page
 * @return array<string,mixed>|null
 */
function wellweb_seo_module_for_page( $page ) {
    $page = (string) $page;
    if ( $page === '' ) {
        return null;
    }
    $fallback = null;

    foreach ( wellweb_seo_modules() as $module ) {
        if ( $module['page'] !== $page ) {
            continue;
        }
        // Several modules may be views of one screen. The argless one is the
        // view that screen renders by default, so it is what a bare slug means;
        // an args-carrying entry is only a fallback for a malformed registry.
        if ( empty( $module['args'] ) ) {
            return $module;
        }
        if ( $fallback === null ) {
            $fallback = $module;
        }
    }

    return $fallback;
}

/**
 * Is this module switched on?
 *
 * Answers the user's choice only; wellweb_seo_module_is_available() also asks
 * any add-on that registered the module.
 *
 * A non-optional module is always on: there is no stored state to consult and
 * no UI that could have written one.
 *
 * @param string $id
 * @return bool
 */
function wellweb_seo_module_enabled( $id ) {
    $flags = wellweb_seo_module_flags();
    return isset( $flags[ $id ] );
}


/**
 * Should this module's screen be reachable?
 *
 * Switched on, and not withheld by whoever registered it — an add-on answers
 * for its own modules through `wellweb_seo_module_available`.
 *
 * @param string $id
 * @return bool
 */
function wellweb_seo_module_is_available( $id ) {
    $module = wellweb_seo_module( $id );
    if ( ! $module ) {
        return false;
    }
    if ( ! wellweb_seo_module_enabled( $id ) ) {
        return false;
    }
    /** This filter is documented in includes/hooks.php */
    return (bool) apply_filters( 'wellweb_seo_module_available', true, $id, $module );
}

/**
 * Modules in a section, ordered, optionally including the hidden ones.
 *
 * @param string $section
 * @param bool   $include_hidden
 * @return array<string,array<string,mixed>>
 */
function wellweb_seo_section_modules( $section, $include_hidden = false ) {
    $out = array();
    foreach ( wellweb_seo_modules() as $id => $module ) {
        if ( $module['section'] !== $section ) {
            continue;
        }
        if ( ! $include_hidden && ! empty( $module['hidden'] ) ) {
            continue;
        }
        $out[ $id ] = $module;
    }

    uasort( $out, function ( $a, $b ) {
        return (int) $a['order'] <=> (int) $b['order'];
    } );

    return $out;
}

/**
 * The module owning a legacy tab id, or null.
 *
 * `wellweb_seo_admin_page_open()` has always been called with a short tab id
 * ('bulk-tools', 'content-geo', 'feeds') that predates this registry and is
 * hard-coded at twenty call sites inside page callbacks. Those callbacks are
 * off-limits for the nav rework — touching them would turn a navigation change
 * into a rewrite of every screen — so the tab ids stay and this function maps
 * them onto modules instead.
 *
 * @param string $tab
 * @return array<string,mixed>|null
 */
function wellweb_seo_module_for_tab( $tab ) {
    $tab = (string) $tab;
    if ( $tab === '' ) {
        return null;
    }
    foreach ( wellweb_seo_modules() as $module ) {
        if ( $module['tab'] === $tab ) {
            return $module;
        }
    }
    return null;
}

/**
 * Which section is the user currently in?
 *
 * Resolved from the tab id when there is one, then from the `page` query var,
 * which is the only signal available on a screen that never calls the page
 * shell (the pSEO list table, for one). Returns '' when the answer is genuinely
 * unknown, so callers can render no section chrome rather than a wrong one.
 *
 * @param string $active_tab Optional tab id from the page shell.
 * @return string Section key, or ''.
 */
function wellweb_seo_current_section( $active_tab = '' ) {
    $module = wellweb_seo_module_for_tab( $active_tab );

    if ( ! $module ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the current screen, not acting on it.
        $page   = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        $module = wellweb_seo_module_for_page( $page );
    }

    return $module ? (string) $module['section'] : '';
}
