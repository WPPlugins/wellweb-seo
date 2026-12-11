<?php
/**
 * Other SEO plugins running beside this one.
 *
 * Two SEO plugins both print a title, a description, a canonical URL and
 * schema, so every page ends up with two sets and search engines pick one at
 * random. Nothing here switches anything off: it names the other plugin on
 * Home and in the setup wizard and leaves the choice to the site owner.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * The other SEO plugins that are active right now.
 *
 * Detected by the constant each one defines when it loads, which is true
 * however the plugin was installed (folder name, must-use, network-active).
 *
 * @return string[] Plugin names, as their authors write them.
 */
function wellweb_seo_conflicting_plugins() {
    $known = array(
        'WPSEO_VERSION'     => 'Yoast SEO',
        'RANK_MATH_VERSION' => 'Rank Math',
        'AIOSEO_VERSION'    => 'All in One SEO',
        'SEOPRESS_VERSION'  => 'SEOPress',
    );

    $active = array();
    foreach ( $known as $constant => $name ) {
        if ( defined( $constant ) ) {
            $active[] = $name;
        }
    }

    /**
     * The other SEO plugins found active.
     *
     * @param string[] $active Plugin names.
     */
    return array_values( array_unique( array_filter( (array) apply_filters( 'wellweb_seo_conflicting_plugins', $active ), 'is_string' ) ) );
}

/**
 * The sentence shown about them, or '' when there are none.
 *
 * @return string
 */
function wellweb_seo_conflict_message() {
    $names = wellweb_seo_conflicting_plugins();
    if ( ! $names ) {
        return '';
    }
    // With this plugin's output switched off there is only one set of tags,
    // which is the fix the message asks for.
    if ( ! get_option( 'wellweb-seo-toggle', true ) ) {
        return '';
    }

    return sprintf(
        /* translators: %s: one or more plugin names, e.g. "Yoast SEO". */
        _n(
            '%s is active too. Both plugins write titles, descriptions and schema, so your pages carry two sets. Keep one of them: deactivate the other plugin, or switch Well Web SEO output off in Settings.',
            '%s are active too. Each of them writes titles, descriptions and schema, so your pages carry several sets. Keep one: deactivate the others, or switch Well Web SEO output off in Settings.',
            count( $names ),
            'wellweb-seo'
        ),
        implode( ', ', $names )
    );
}

// Home: an attention row, above every count. It goes after the rows already
// there, so "search engines are blocked" still leads.
add_filter( 'wellweb_seo_dashboard_attention', 'wellweb_seo_conflict_attention', 5 );
function wellweb_seo_conflict_attention( $items ) {
    $message = wellweb_seo_conflict_message();
    if ( $message === '' ) {
        return $items;
    }

    $items[] = array(
        'tone'         => 'warn',
        'title'        => __( 'Another SEO plugin is running on this site.', 'wellweb-seo' ),
        'body'         => $message,
        'action_url'   => admin_url( 'plugins.php' ),
        'action_label' => __( 'Open Plugins', 'wellweb-seo' ),
    );
    return $items;
}

/**
 * The same warning as a notice, for the setup wizard.
 */
function wellweb_seo_conflict_notice() {
    $message = wellweb_seo_conflict_message();
    if ( $message === '' ) {
        return;
    }
    ?>
    <div class="wpds-notice wpds-notice--warn wpds-mb-4">
      <div>
        <div class="wpds-notice__title"><?php esc_html_e( 'Another SEO plugin is running on this site.', 'wellweb-seo' ); ?></div>
        <?php echo esc_html( $message ); ?>
        <a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Open Plugins', 'wellweb-seo' ); ?></a>
      </div>
    </div>
    <?php
}
