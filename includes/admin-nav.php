<?php
/**
 * Admin navigation — which screens exist, and how they group.
 *
 * ── What was wrong, in two rounds ────────────────────────────────────────────
 *
 * **Round one.** The sidebar had one item ("Well Web → SEO") and every screen
 * was a tab in a single `.nav-tab-wrapper` — twelve to sixteen of them, in
 * registration order, wrapping onto a second row at any normal window width,
 * with nothing to say which of Sitemap / Tracking / Redirects / Snapshots a
 * user wanting to fix a 404 should click.
 *
 * **Round two, which I caused.** The fix was two in-page levels: a row of
 * section pills, then the active section's tabs. On a screenshot that is four
 * elements stacked, all saying where you are — a section eyebrow, an H1, the
 * pill row, and the tab row — with the last two boxed, full-width and nearly
 * identical, so they competed instead of nesting. Keeping the sidebar to one
 * item was not worth that, and the comment in the first version of this file
 * predicting exactly that failure did not save me from shipping it.
 *
 * ── What it is now ───────────────────────────────────────────────────────────
 *
 * The sections are SIDEBAR items, under this plugin's own top-level menu. That
 * leaves exactly one tab bar inside the page — the active section's views — and
 * it is the structure every WordPress plugin of this size uses, for this
 * reason.
 *
 * The cost is a second "Well Web"-ish item for someone running Notify and
 * Multi-lang too. That is a real cost and it is smaller than the one above:
 * this plugin has six sections and eighteen screens, which is a top-level menu
 * whether or not it shares a name with its siblings.
 *
 * ── Slugs do not move ────────────────────────────────────────────────────────
 *
 * Every page keeps the `admin.php?page=` slug it always had. Only which sidebar
 * group it appears under changed, so every link in a notice or a bookmark
 * still resolves — and there are dozens.
 *
 * See docs/plans/v2.23.8-design-on-two-plugins.md.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** This plugin's own top-level menu. */
const WELLWEB_SEO_MENU_SLUG = 'wellweb-seo';

/** Marks a sidebar row that exists for WordPress but not for the reader. */
const WELLWEB_SEO_NAV_HIDDEN_CLASS = 'ww-nav-hidden';

/**
 * Declare that a module's screen is registered and reachable.
 *
 * Called by each feature alongside its `add_submenu_page()` call. It replaces
 * nothing and guards nothing; it only answers a question the nav could not
 * otherwise answer.
 *
 * Why a registry rather than inspecting WordPress's own `$_registered_pages`:
 * that array is keyed by a hook name derived from the parent slug, so reading it
 * means reimplementing `get_plugin_page_hookname()` and staying bug-compatible
 * with it. One explicit line per feature is cheaper and does not rot.
 *
 * The consequence that matters: a module in the registry with no screen — a
 * paid one whose file is not in this download — has no tab of its own. The nav
 * describes what is installed, not what exists.
 *
 * @param string   $module_id Key from wellweb_seo_modules().
 * @param callable $callback  Renders the screen.
 * @return void
 */
function wellweb_seo_nav_register( $module_id, $callback = null ) {
    $registry = &wellweb_seo_nav_registry();
    $registry[ (string) $module_id ] = $callback;
}

/**
 * The presence registry, by reference.
 *
 * A function-static rather than a global so nothing outside this file can
 * replace the whole map; the only way in is wellweb_seo_nav_register().
 *
 * @return array<string,callable|null>
 */
function &wellweb_seo_nav_registry() {
    static $registry = array();
    return $registry;
}

/**
 * Has this module registered a screen?
 *
 * @param string $module_id
 * @return bool
 */
function wellweb_seo_nav_is_registered( $module_id ) {
    $registry = wellweb_seo_nav_registry();
    return array_key_exists( (string) $module_id, $registry );
}

/**
 * A module's render callback, or null.
 *
 * @param string $module_id
 * @return callable|null
 */
function wellweb_seo_nav_callback( $module_id ) {
    $registry = wellweb_seo_nav_registry();
    $callback = isset( $registry[ $module_id ] ) ? $registry[ $module_id ] : null;
    return is_callable( $callback ) ? $callback : null;
}

/**
 * Should a feature register its screen at all?
 *
 * The single guard each feature file consults, so the answer lives in one place
 * and a feature cannot accidentally implement its own version of it.
 *
 * Only the user's switch: whether the module is turned on.
 *
 * @param string $module_id
 * @return bool
 */
function wellweb_seo_nav_should_register( $module_id ) {
    return wellweb_seo_module_enabled( $module_id );
}

/**
 * The screen a section's sidebar row opens, or null.
 *
 * The first tab of the section **that this site can actually render**. Those
 * last five words are the whole function: a section's first tab can belong to
 * an add-on that is not installed, and asking for it by order alone gives you a
 * tab with no callback. A missing lead is a reason to lead with the next
 * screen, never a reason to remove the section.
 *
 * @param string $section
 * @return array{tab:array,module:array,callback:callable}|null
 */
function wellweb_seo_nav_section_lead( $section ) {
    foreach ( wellweb_seo_section_tabs_def( $section ) as $tab ) {
        $module = wellweb_seo_module_for_page( $tab['page'] );
        if ( ! $module ) {
            continue;
        }
        $callback = wellweb_seo_nav_callback( $module['id'] );
        if ( ! $callback ) {
            continue;
        }
        return array( 'tab' => $tab, 'module' => $module, 'callback' => $callback );
    }

    return null;
}

/**
 * The sections that have a screen to open, in menu order.
 *
 * A section with nothing this site can render is not rendered, rather than
 * showing a sidebar item that leads nowhere.
 *
 * @return array<string,array{label:string,order:int,lead:string,lead_url:string}>
 */
function wellweb_seo_nav_sections() {
    $sections = wellweb_seo_admin_sections();
    $out      = array();

    foreach ( $sections as $key => $meta ) {
        $lead = wellweb_seo_nav_section_lead( $key );
        if ( ! $lead ) {
            continue;
        }
        $meta['lead']     = $lead['tab']['page'];
        $meta['lead_url'] = wellweb_seo_tab_url( $lead['tab'] );
        $out[ $key ]      = $meta;
    }

    uasort( $out, function ( $a, $b ) {
        return (int) $a['order'] <=> (int) $b['order'];
    } );

    return $out;
}

/**
 * Build the menu: one top-level item, one sidebar entry per section, and every
 * other screen as a hidden page on its own slug.
 *
 * This file registers all of it, rather than each feature registering its own,
 * for one reason: a section's sidebar entry has to RENDER its first tab, and
 * WordPress keys a page's callback by parent-plus-slug — so a callback attached
 * to a hidden registration cannot serve a visible one. Something has to know
 * both the slug and the callback, and one place knowing that is better than
 * sixteen places each half-knowing it.
 *
 * Priority 30: after every feature has declared itself, because the section
 * list is derived from what registered.
 */
add_action( 'admin_menu', 'wellweb_seo_nav_build_menu', 30 );
function wellweb_seo_nav_build_menu() {
    $sections = wellweb_seo_nav_sections();
    if ( ! $sections ) {
        return;
    }

    add_menu_page(
        __( 'Well Web SEO', 'wellweb-seo' ),
        __( 'Well Web SEO', 'wellweb-seo' ),
        'manage_options',
        WELLWEB_SEO_MENU_SLUG,
        '__return_false',
        function_exists( 'wellweb_seo_menu_icon' ) ? wellweb_seo_menu_icon() : 'dashicons-search',
        76
    );

    $leads   = array();
    $claimed = array();
    $first   = true;

    foreach ( $sections as $key => $meta ) {
        $resolved = wellweb_seo_nav_section_lead( $key );
        if ( ! $resolved ) {
            continue;
        }
        $lead     = $resolved['tab'];
        $callback = $resolved['callback'];

        // WordPress mirrors a top-level menu into the first slot of its own
        // submenu, labelled with the parent — "Well Web SEO → Well Web SEO,
        // Pages, …". Registering the FIRST section against the parent slug
        // replaces that mirror with something useful instead of leaving it to
        // be stripped afterwards.
        $slug = $first ? WELLWEB_SEO_MENU_SLUG : $lead['page'];
        $first = false;

        add_submenu_page(
            WELLWEB_SEO_MENU_SLUG,
            $meta['label'],
            $meta['label'],
            'manage_options',
            $slug,
            $callback
        );

        $leads[ $key ] = $slug;
        $claimed[]     = $lead['page'];

        // The lead also keeps its own slug as a hidden page when the parent
        // slug took its place, or every link built from that slug would 403.
        if ( $slug !== $lead['page'] ) {
            wellweb_seo_nav_add_hidden_page( $lead['page'], $meta['label'], $callback );
            $claimed[] = $lead['page'];
        }
    }

    // Every other screen: hidden, on the slug it has always had.
    foreach ( wellweb_seo_modules() as $id => $module ) {
        if ( $module['page'] === '' || in_array( $module['page'], $claimed, true ) ) {
            continue;
        }
        if ( ! empty( $module['args'] ) ) {
            continue;   // a view of a screen already registered
        }
        $callback = wellweb_seo_nav_callback( $id );
        if ( ! $callback || ! wellweb_seo_module_is_available( $id ) ) {
            continue;
        }

        wellweb_seo_nav_add_hidden_page( $module['page'], $module['label'], $callback );
        $claimed[] = $module['page'];
    }

    wellweb_seo_nav_section_leads( $leads );
}

/**
 * Register a screen that is reachable but has no row in the sidebar.
 *
 * Under the REAL parent, with the row hidden by a class rather than removed.
 * Both of the obvious alternatives are broken, and it is worth saying how,
 * because each looks like the fix and each shipped:
 *
 * **`add_submenu_page( null, … )`.** The page registers under the hookname
 * `admin_page_<slug>`, and access works. Navigation does not: WordPress decides
 * which sidebar item is open by comparing every top-level slug against the
 * global `$parent_file`, and `wp-admin/menu-header.php` calls
 * `get_admin_page_parent()` on the line AFTER it applies the `parent_file`
 * filter. That function answers the question by scanning `$submenu` for the
 * current slug — a null-parent page is in no `$submenu`, so it answers "no
 * parent" and overwrites whatever the filter just said. The plugin's own menu
 * then renders collapsed and unhighlighted on every screen without a row of its
 * own, which is most of them, and there is no later hook to correct it from.
 *
 * **`add_submenu_page( $parent, … )` then `remove_submenu_page()`.** This is the
 * idiom you find everywhere and it breaks the screens outright.
 * `user_can_access_admin_page()` recomputes the hookname through the same
 * `get_admin_page_parent()`, so removing the row removes the only evidence of
 * the parent: the hookname comes out as `admin_page_<slug>` rather than
 * `<parent>_page_<slug>`, `$_registered_pages` has no such key, and every one of
 * these screens answers "Sorry, you are not allowed to access this page."
 *
 * So the row stays in `$submenu`, where both of those functions can see it, and
 * is hidden in the one place that costs nothing: `_wp_menu_output()` prints
 * `$submenu[$parent][$i][4]` as a class on the `<li>`, and
 * `assets/css/admin-menu.css` hides that class. Nothing about access or
 * highlighting is guessed at — WordPress resolves both itself.
 *
 * @param string   $page     The `admin.php?page=` slug.
 * @param string   $label    Menu/page title.
 * @param callable $callback Render callback.
 * @return void
 */
function wellweb_seo_nav_add_hidden_page( $page, $label, $callback ) {
    global $submenu;

    add_submenu_page( WELLWEB_SEO_MENU_SLUG, $label, $label, 'manage_options', $page, $callback );

    if ( ! empty( $submenu[ WELLWEB_SEO_MENU_SLUG ] ) ) {
        $last = array_key_last( $submenu[ WELLWEB_SEO_MENU_SLUG ] );
        if ( isset( $submenu[ WELLWEB_SEO_MENU_SLUG ][ $last ][2] )
             && $submenu[ WELLWEB_SEO_MENU_SLUG ][ $last ][2] === $page ) {
            $submenu[ WELLWEB_SEO_MENU_SLUG ][ $last ][4] = WELLWEB_SEO_NAV_HIDDEN_CLASS;
        }
    }

    wellweb_seo_nav_hidden_pages( $page );
}

/**
 * The slugs that have no sidebar row. Pass one to add it, nothing to read them.
 *
 * Kept as a record rather than as a work list: nothing has to be removed any
 * more, but "which screens are reachable without a row of their own" is exactly
 * the set the access and highlighting tests need to walk.
 *
 * @param string|null $add
 * @return string[]
 */
function wellweb_seo_nav_hidden_pages( $add = null ) {
    static $pages = array();
    if ( $add !== null ) {
        $pages[] = (string) $add;
    }
    return $pages;
}


/**
 * Section => the slug its sidebar entry uses, recorded during menu build.
 *
 * @param array<string,string>|null $set Pass a map to store it; omit to read.
 * @return array<string,string>
 */
function wellweb_seo_nav_section_leads( $set = null ) {
    static $leads = array();
    if ( is_array( $set ) ) {
        $leads = $set;
    }
    return $leads;
}

/**
 * Keep the right sidebar item highlighted on a screen that is not a lead.
 *
 * Answers the question the sidebar is actually asked — not "which page is
 * this" but "which part of the plugin am I in". On Sitemap, Traffic lights up.
 *
 * This runs at render time, well after WordPress has decided whether the user
 * may see the page, so it is free to name a slug the current screen is not.
 * That is the whole reason the highlighting is solved here and not by how the
 * screens are registered — see wellweb_seo_nav_add_hidden_page() for what
 * happened when it was tried the other way round.
 *
 * It was correct before and had no visible effect, because a script was
 * rewriting #adminmenu in the browser afterwards and marking a different
 * plugin's menu current. That script is gone.
 */
add_filter( 'submenu_file', 'wellweb_seo_nav_highlight_section', 10, 2 );
function wellweb_seo_nav_highlight_section( $submenu_file, $parent_file ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the current screen, not acting on it.
    $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
    if ( $page === '' ) {
        return $submenu_file;
    }

    $module = wellweb_seo_module_for_page( $page );
    if ( ! $module || $module['section'] === '' ) {
        return $submenu_file;
    }

    $leads = wellweb_seo_nav_section_leads();

    return isset( $leads[ $module['section'] ] ) ? $leads[ $module['section'] ] : $submenu_file;
}

/*
 * `wellweb_seo_nav_highlight_parent()` lived here — a `parent_file` filter that
 * named this plugin's menu so it would stay open on a screen with no row of its
 * own. It never worked, and could not: menu-header.php calls
 * `get_admin_page_parent()` on the line after it applies that filter, and that
 * function recomputes the answer from `$submenu` and overwrites it. Every hidden
 * screen is registered under the real parent now, so WordPress resolves the
 * parent correctly without being told. See wellweb_seo_nav_add_hidden_page().
 */

/**
 * Screens that moved, and where they went.
 *
 * A slug that has ever been in the admin is in somebody's bookmarks, in a
 * support thread, and in the odd blog post. Removing a screen is fine; removing
 * the URL and leaving "Sorry, you are not allowed to access this page" behind
 * is how a tidy-up reads as a broken plugin.
 *
 * Each entry is the destination slug plus an optional `#anchor` — the section
 * of the destination screen the old screen became. The anchor is the point: a
 * bookmark to "Brand & Reviews" should land on the Brand section of Settings,
 * not at the top of a long page for the reader to hunt down.
 *
 * WHAT IS NOT HERE YET, and deliberately: the screens still listed by
 * the screens that link to them are reachable on their own slugs, so
 * redirecting them now would send a bookmark to a screen that does not yet
 * contain what the bookmark was for. Each moves into this list in the same
 * change that absorbs its content.
 *
 * @return array<string,string> retired slug => destination slug, with optional #anchor
 */
function wellweb_seo_nav_retired_slugs() {
    return array(
        // Absorbed into Settings. Each anchor is the section that screen
        // became, so a bookmark to "Brand & Reviews" lands on Brand rather
        // than at the top of a long page for the reader to hunt down.
        'wellweb-seo-brand'     => 'wellweb-seo-settings#s-brand',
        'wellweb-seo-templates' => 'wellweb-seo-settings#s-titles',
        // The Updates screen is gone (plan §12): WordPress already shows
        // plugin updates twice; the bookmark lands on Settings.
        'wellweb-seo-versions'  => 'wellweb-seo-settings',
    );
}

/**
 * Send a retired slug to its replacement, preserving the query it arrived with.
 *
 * On `admin_init`, before any output, so it is a real redirect rather than a
 * meta refresh. 302, not 301: these are admin screens behind a login, and a
 * permanent redirect cached in a browser is one that cannot be undone if a slug
 * is ever reinstated.
 */
add_action( 'admin_init', 'wellweb_seo_nav_redirect_retired' );
function wellweb_seo_nav_redirect_retired() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the requested screen, not acting on it.
    $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
    if ( $page === '' ) {
        return;
    }

    $retired = wellweb_seo_nav_retired_slugs();
    if ( ! isset( $retired[ $page ] ) ) {
        return;
    }

    $target = $retired[ $page ];
    $anchor = '';
    if ( strpos( $target, '#' ) !== false ) {
        list( $target, $anchor ) = explode( '#', $target, 2 );
        $anchor = '#' . $anchor;
    }

    $url = admin_url( 'admin.php?page=' . $target );

    // Carry `tab` through when the destination still understands it — a deep
    // link to one view of a screen should land on that view, not on its
    // default. Everything else in the query is dropped: it belonged to a
    // screen that no longer exists.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the requested view.
    $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
    if ( $tab !== '' && wellweb_seo_module_for_page( $target ) ) {
        $url = add_query_arg( 'tab', $tab, $url );
    }

    wp_safe_redirect( $url . $anchor, 302 );
    exit;
}
