<?php
/**
 * First-run setup wizard + General-page setup checklist.
 *
 * Activation flow:
 *   1. register_activation_hook (in wellweb-seo.php) sets transient `wellweb_seo_show_wizard`.
 *   2. admin_init reads the transient and redirects to the welcome page on the
 *      next admin pageview, then deletes the transient so the redirect fires once.
 *
 * The welcome page is registered as a hidden submenu (parent = null) so it has
 * no menu slot but is reachable by URL — same pattern WordPress uses for
 * "What's New" screens.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const WELLWEB_SEO_WELCOME_SLUG     = 'wellweb-seo-welcome';
const WELLWEB_SEO_WIZARD_TRANSIENT = 'wellweb_seo_show_wizard';

add_action( 'admin_init', 'wellweb_seo_maybe_redirect_to_wizard', 5 );
function wellweb_seo_maybe_redirect_to_wizard() {
  if ( ! get_transient( WELLWEB_SEO_WIZARD_TRANSIENT ) ) {
    return;
  }
  if ( ! current_user_can( 'manage_options' ) ) {
    return;
  }
  // Only redirect on plain admin nav, never for AJAX/REST/cron, never inside the
  // network admin, never if we're already on the welcome page.
  if ( wp_doing_ajax() || wp_doing_cron() ) {
    return;
  }
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- compares the screen slug, changes nothing.
  if ( isset( $_REQUEST['page'] ) && $_REQUEST['page'] === WELLWEB_SEO_WELCOME_SLUG ) {
    return;
  }
  if ( is_network_admin() ) {
    return;
  }
  // Several plugins activated at once: stay on the Plugins screen. The wizard
  // is still one click away on Home.
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads a flag WordPress core sets on its own redirect.
  if ( isset( $_GET['activate-multi'] ) ) {
    delete_transient( WELLWEB_SEO_WIZARD_TRANSIENT );
    return;
  }
  delete_transient( WELLWEB_SEO_WIZARD_TRANSIENT );
  wp_safe_redirect( admin_url( 'admin.php?page=' . WELLWEB_SEO_WELCOME_SLUG ) );
  exit;
}


add_action( 'admin_menu', 'wellweb_seo_register_welcome_page', 20 );
function wellweb_seo_register_welcome_page() {
  $hook = add_submenu_page(
    '', // hidden — no menu slot
    __( 'Welcome to Well Web SEO', 'wellweb-seo' ),
    __( 'Welcome', 'wellweb-seo' ),
    'manage_options',
    WELLWEB_SEO_WELCOME_SLUG,
    'wellweb_seo_render_welcome_page'
  );
  if ( $hook ) {
    add_action( 'load-' . $hook, 'wellweb_seo_welcome_page_title' );
  }
}

/**
 * Give the wizard a browser-tab title.
 *
 * WordPress finds a screen's title through its menu entry, and a hidden screen
 * has none, so the title came out null: a blank tab, and a PHP deprecation
 * notice from core on every load.
 */
function wellweb_seo_welcome_page_title() {
  global $title;
  $title = __( 'Welcome to Well Web SEO', 'wellweb-seo' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the documented way to title a screen with no menu entry.
}


/**
 * Compute the setup checklist for the current configuration.
 * Returns an array of items, each with: id, label, description, link, ok, required.
 */
function wellweb_seo_setup_checklist() {
  $items = array();

  // 1. Brand identity
  $is_person = (bool) get_option( 'wellweb-seo-schema-is-person', false );
  $person    = (array) get_option( 'wellweb-seo-person', array() );
  $company   = (array) get_option( 'wellweb-seo-company', array() );
  $brand_ok  = $is_person ? ! empty( $person['name'] ) : ! empty( $company['name'] );
  $items[] = array(
    'id'          => 'brand',
    'label'       => __( 'Brand identity', 'wellweb-seo' ),
    'description' => $brand_ok
      /* translators: %s: the configured organisation or person name. */
      ? sprintf( __( 'Configured as %s.', 'wellweb-seo' ), $is_person ? $person['name'] : $company['name'] )
      : __( 'Tell search engines whose site this is: a company or a person, and its name.', 'wellweb-seo' ),
    'link'        => admin_url( 'admin.php?page=wellweb-seo-settings' ) . '#s-brand',
    'ok'          => $brand_ok,
    'required'    => true,
  );

  // 3. Default title formula
  $formulas = (array) get_option( 'wellweb-seo-title-formulas', array() );
  $formula_ok = ! empty( $formulas['_default'] );
  $items[] = array(
    'id'          => 'formula',
    'label'       => __( 'Default title formula', 'wellweb-seo' ),
    'description' => $formula_ok
      /* translators: %s: the active default title formula. */
      ? sprintf( __( 'Active: %s', 'wellweb-seo' ), $formulas['_default'] )
      : __( 'Pick how page titles are built when a page has no SEO title of its own.', 'wellweb-seo' ),
    'link'        => admin_url( 'admin.php?page=wellweb-seo-settings' ) . '#s-titles',
    'ok'          => $formula_ok,
    'required'    => true,
  );

  // 4. Reviews source — optional
  $reviews_cfg = (array) get_option( 'wellweb-seo-reviews', array() );
  $reviews_ok  = ! empty( $reviews_cfg['enabled'] );
  $items[] = array(
    'id'          => 'reviews',
    'label'       => __( 'Review stars', 'wellweb-seo' ),
    'description' => $reviews_ok
      ? __( 'On. Your star rating is included in the data search engines read.', 'wellweb-seo' )
      // Not "Optional: …" — `required => false` is what makes this step
      // optional, and the Home tile already renders that flag as · optional.
      // Saying it in the prose too printed the word twice in one line.
      : __( 'Connect Google, Yelp or Trustpilot so your star rating can show in search results.', 'wellweb-seo' ),
    'link'        => admin_url( 'admin.php?page=wellweb-seo-settings' ) . '#s-brand',
    'ok'          => $reviews_ok,
    'required'    => false,
  );

  // 5. Search Console — optional
  $gsc = function_exists( 'wellweb_seo_get_api_key' ) ? wellweb_seo_get_api_key( 'wellweb-seo-gsc-service-account' ) : '';
  $gsc_ok = ! empty( $gsc );
  $items[] = array(
    'id'          => 'search_console',
    'label'       => __( 'Search Console', 'wellweb-seo' ),
    'description' => $gsc_ok
      ? __( 'Service account connected.', 'wellweb-seo' )
      : __( 'See, on each page, whether Google has indexed it and accepted its schema.', 'wellweb-seo' ),
    'link'        => admin_url( 'admin.php?page=wellweb-seo-settings' ) . '#s-google',
    'ok'          => $gsc_ok,
    'required'    => false,
  );

  /** This filter is documented in includes/hooks.php */
  return (array) apply_filters( 'wellweb_seo_setup_checklist', $items );
}


/**
 * Render the setup checklist as a card on the General page.
 */
function wellweb_seo_render_setup_checklist() {
  $items = wellweb_seo_setup_checklist();
  $required_total = count( array_filter( $items, function( $i ) { return $i['required']; } ) );
  $required_ok    = count( array_filter( $items, function( $i ) { return $i['required'] && $i['ok']; } ) );
  $all_required_done = ( $required_ok === $required_total );

  $total_ok = count( array_filter( $items, function( $i ) { return $i['ok']; } ) );
  ?>
  <div class="wpds-card <?php echo $all_required_done ? 'wpds-card--collapsed' : '';?>" id="wellweb-setup-checklist">
    <div class="wpds-card__head">
      <div class="wpds-card__title">
        <?php if ( $all_required_done ): ?>
          <span class="wpds-text-success">✓</span>
          <?php esc_html_e( 'Setup complete', 'wellweb-seo' );?>
        <?php else: ?>
          <span class="wpds-text-blue">→</span>
          <?php esc_html_e( 'Get started', 'wellweb-seo' );?>
        <?php endif; ?>
      </div>
      <div class="wpds-card__sub">
        <?php
        /* translators: 1: completed step count, 2: total step count. */
        printf( esc_html__( '%1$d of %2$d items complete', 'wellweb-seo' ), (int) $total_ok, count( $items ) ); ?>
      </div>
      <div class="wpds-card__meta">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . WELLWEB_SEO_WELCOME_SLUG ) );?>" class="wpds-btn wpds-btn--ghost wpds-btn--sm">
          <?php esc_html_e( 'Re-run setup', 'wellweb-seo' );?>
        </a>
      </div>
    </div>
    <?php if ( ! $all_required_done ): ?>
      <div class="wpds-card__body">
        <ul class="wpds-checklist">
          <?php foreach ( $items as $item ): ?>
            <li class="wpds-checklist__item <?php echo $item['ok'] ? 'is-ok' : 'is-todo';?>">
              <span class="wpds-checklist__icon">
                <?php echo $item['ok'] ? '✓' : ( $item['required'] ? '○' : '◌' ); ?>
              </span>
              <div class="wpds-checklist__body">
                <div class="wpds-checklist__label">
                  <?php echo esc_html( $item['label'] ); ?>
                  <?php if ( ! $item['required'] ): ?>
                    <span class="wpds-badge wpds-badge--ghost wpds-ms-1"><?php esc_html_e( 'optional', 'wellweb-seo' );?></span>
                  <?php endif; ?>
                </div>
                <div class="wpds-checklist__hint"><?php echo esc_html( $item['description'] ); ?></div>
              </div>
              <?php if ( ! $item['ok'] ): ?>
                <a href="<?php echo esc_url( $item['link'] );?>" class="wpds-btn wpds-btn--secondary wpds-btn--sm">
                  <?php esc_html_e( 'Configure', 'wellweb-seo' );?>
                </a>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>
  <?php
}


/**
 * Render the welcome wizard.
 */
function wellweb_seo_render_welcome_page() {
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'Insufficient permissions.', 'wellweb-seo' ) );
  }

  // Step navigation by query var; default = 1
  $steps = wellweb_seo_wizard_steps();
  $count = count( $steps );
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- selects which step to show.
  $step  = isset( $_GET['step'] ) ? max( 1, min( $count, absint( $_GET['step'] ) ) ) : 1;

  $version = defined( 'WELLWEB_SEO_VERSION' ) ? WELLWEB_SEO_VERSION : '';
  ?>
  <div class="wrap wpds">
    <header class="wpds-flex wpds-items-center wpds-gap-3 wpds-mb-4">
      <h1 class="wpds-page-title wpds-m-0">
        <span class="wpds-mark">W</span>
        <?php esc_html_e( 'Welcome to Well Web SEO', 'wellweb-seo' );?>
        <?php if ( $version ): ?>
          <span class="wpds-badge wpds-badge--ghost wpds-ms-1">v<?php echo esc_html( $version ); ?></span>
        <?php endif; ?>
      </h1>
    </header>

    <div class="wellweb-setup-steps wpds-flex wpds-gap-1 wpds-mb-4">
      <?php for ( $i = 1; $i <= $count; $i++ ):
        $is_active = ( $i === $step );
        $is_done   = ( $i < $step );
      ?>
        <?php $chip_state = $is_active ? 'is-active' : ( $is_done ? 'is-done' : '' ); ?>
        <div class="wellweb-setup-step <?php echo esc_attr( $chip_state ); ?>">
          <span class="wellweb-setup-step__n"><?php echo (int) $i; ?>.</span>
          <?php
          $ids = array_keys( $steps );
          echo ' ' . esc_html( $steps[ $ids[ $i - 1 ] ]['label'] );
          ?>
        </div>
      <?php endfor; ?>
    </div>

    <?php
    if ( function_exists( 'wellweb_seo_conflict_notice' ) ) {
      wellweb_seo_conflict_notice();
    }
    $ids     = array_keys( $steps );
    $current = $steps[ $ids[ $step - 1 ] ];
    if ( is_callable( $current['render'] ) ) {
      call_user_func( $current['render'] );
    }
    ?>
  </div>
  <?php
}


function wellweb_seo_render_wizard_step_brand() {
  $is_person = (bool) get_option( 'wellweb-seo-schema-is-person', false );
  $company   = (array) get_option( 'wellweb-seo-company', array() );
  $person    = (array) get_option( 'wellweb-seo-person', array() );
  ?>
  <div class="wpds-card">
    <div class="wpds-card__head">
      <div class="wpds-card__title"><?php esc_html_e( 'Who are you?', 'wellweb-seo' );?></div>
      <div class="wpds-card__sub"><?php esc_html_e( 'Search engines and AI assistants use this to know whose site they are reading.', 'wellweb-seo' );?></div>
    </div>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) );?>" class="wpds-card__body">
      <?php wellweb_seo_wizard_form_fields( 'brand' ); ?>

      <div class="wpds-row">
        <div class="wpds-row__label"><?php esc_html_e( 'Type', 'wellweb-seo' );?></div>
        <div class="wpds-row__field">
          <label class="wpds-radio wpds-me-4">
            <input type="radio" name="entity_type" value="org" <?php checked( ! $is_person );?> />
            <?php esc_html_e( 'A company or organisation', 'wellweb-seo' );?>
          </label>
          <label class="wpds-radio">
            <input type="radio" name="entity_type" value="person" <?php checked( $is_person );?> />
            <?php esc_html_e( 'A person', 'wellweb-seo' );?>
          </label>
          <p class="wpds-muted wpds-fs-12 wpds-mt-1">
            <?php esc_html_e( 'Pick a person for a portfolio or a personal brand. Pick a company for everything else.', 'wellweb-seo' );?>
          </p>
        </div>
      </div>

      <div class="wpds-row">
        <div class="wpds-row__label"><?php esc_html_e( 'Name', 'wellweb-seo' );?></div>
        <div class="wpds-row__field">
          <input type="text" name="entity_name" class="wpds-input" required
                 value="<?php echo esc_attr( $is_person ? ( $person['name'] ?? '' ) : ( $company['name'] ?? '' ) );?>"
                 placeholder="<?php esc_attr_e( 'Acme Inc.', 'wellweb-seo' );?>" />
          <p class="wpds-muted wpds-fs-12 wpds-mt-1">
            <?php esc_html_e( 'Write the name exactly as you want it to appear in search results.', 'wellweb-seo' );?>
          </p>
        </div>
      </div>

      <div class="wpds-row">
        <div class="wpds-row__label"><?php esc_html_e( 'Website URL', 'wellweb-seo' );?></div>
        <div class="wpds-row__field">
          <input type="url" name="entity_url" class="wpds-input"
                 value="<?php echo esc_attr( $is_person ? ( $person['url'] ?? '' ) : ( $company['url'] ?? home_url() ) );?>"
                 placeholder="<?php echo esc_attr( home_url() );?>" />
          <p class="wpds-muted wpds-fs-12 wpds-mt-1">
            <?php esc_html_e( 'The address of your home page.', 'wellweb-seo' );?>
          </p>
        </div>
      </div>

      <div class="wpds-row">
        <div class="wpds-row__label"><?php esc_html_e( 'Logo URL', 'wellweb-seo' );?> <span class="wpds-hint"><?php esc_html_e( 'optional', 'wellweb-seo' );?></span></div>
        <div class="wpds-row__field">
          <input type="url" name="entity_logo" class="wpds-input"
                 value="<?php echo esc_attr( $is_person ? ( $person['image_url'] ?? '' ) : ( $company['logo'] ?? '' ) );?>"
                 placeholder="https://example.com/logo.png" />
          <p class="wpds-muted wpds-fs-12 wpds-mt-1">
            <?php esc_html_e( 'Helps Google show your logo next to results. A square image of at least 112 × 112 pixels works best.', 'wellweb-seo' );?>
          </p>
        </div>
      </div>

      <div class="wpds-card__foot wellweb-wizard__foot">
        <button type="submit" class="wpds-btn"><?php esc_html_e( 'Save & continue →', 'wellweb-seo' );?></button>
        <a href="<?php echo esc_url( wellweb_seo_wizard_next_url( 'brand' ) );?>" class="wpds-btn wpds-btn--ghost"><?php esc_html_e( 'Skip', 'wellweb-seo' );?></a>
      </div>
    </form>
  </div>
  <?php
}


function wellweb_seo_render_wizard_step_formula() {
  $current  = (array) get_option( 'wellweb-seo-title-formulas', array() );
  $existing = isset( $current['_default'] ) ? $current['_default'] : '';
  $presets  = function_exists( 'wellweb_seo_get_title_presets' ) ? wellweb_seo_get_title_presets( '_default' ) : array(
    '{title} | {brand}',
    '{title} — {tagline}',
  );

  // Build a live example with whatever brand/tagline is already configured so the
  // user can see what the formula will actually produce on the next post they save.
  $is_person = (bool) get_option( 'wellweb-seo-schema-is-person', false );
  $brand     = $is_person
    ? ( get_option( 'wellweb-seo-person',  array() )['name'] ?? '' )
    : ( get_option( 'wellweb-seo-company', array() )['name'] ?? '' );
  if ( $brand === '' ) { $brand = get_bloginfo( 'name' ); }
  $tagline = get_bloginfo( 'description' );
  $example_title = __( 'Your Latest Post', 'wellweb-seo' );
  $render_example = function( $formula ) use ( $example_title, $brand, $tagline ) {
    return strtr( $formula, array(
      '{title}'   => $example_title,
      '{brand}'   => $brand !== '' ? $brand : 'Acme Inc.',
      '{tagline}' => $tagline !== '' ? $tagline : __( 'Your tagline', 'wellweb-seo' ),
    ) );
  };
  ?>
  <div class="wpds-card">
    <div class="wpds-card__head">
      <div class="wpds-card__title"><?php esc_html_e( 'How should page titles read?', 'wellweb-seo' );?></div>
      <div class="wpds-card__sub"><?php esc_html_e( 'This is the title search engines get for every page that has no SEO title of its own.', 'wellweb-seo' );?></div>
    </div>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) );?>" class="wpds-card__body">
      <?php wellweb_seo_wizard_form_fields( 'formula' ); ?>

      <div class="wpds-row">
        <div class="wpds-row__label"><?php esc_html_e( 'Pick a preset', 'wellweb-seo' );?></div>
        <div class="wpds-row__field">
          <?php foreach ( $presets as $i => $preset ):
            $checked = ( $existing === $preset ) || ( $i === 0 && $existing === '' );
          ?>
            <label class="wpds-radio wellweb-radio--block wpds-mb-2">
              <input type="radio" name="formula" value="<?php echo esc_attr( $preset );?>" <?php checked( $checked );?> />
              <code class="wpds-mono"><?php echo esc_html( $preset );?></code>
              <span class="wpds-muted wpds-fs-12 wellweb-radio__hint">
                <?php esc_html_e( 'Looks like:', 'wellweb-seo' );?>
                <em>&ldquo;<?php echo esc_html( $render_example( $preset ) ); ?>&rdquo;</em>
              </span>
            </label>
          <?php endforeach; ?>
          <label class="wpds-radio wellweb-radio--block">
            <input type="radio" name="formula" value="__custom__" />
            <?php esc_html_e( 'Custom:', 'wellweb-seo' );?>
            <input type="text" name="custom_formula" class="wpds-input wpds-input--mono wellweb-formula-input wpds-ms-1"
                   placeholder="{title} | {brand}" value="<?php echo esc_attr( $existing );?>" />
          </label>
          <p class="wpds-muted wpds-mt-2 wpds-fs-12">
            <?php esc_html_e( 'You can use {title}, {brand} and {tagline}. Each content type can have its own formula later, in Settings → Titles.', 'wellweb-seo' );?>
          </p>
        </div>
      </div>

      <div class="wpds-card__foot wellweb-wizard__foot">
        <button type="submit" class="wpds-btn"><?php esc_html_e( 'Save & continue →', 'wellweb-seo' );?></button>
        <a href="<?php echo esc_url( wellweb_seo_wizard_next_url( 'formula' ) );?>" class="wpds-btn wpds-btn--ghost"><?php esc_html_e( 'Skip', 'wellweb-seo' );?></a>
      </div>
    </form>
  </div>
  <?php
}


function wellweb_seo_render_wizard_step_google() {
  $existing_json = function_exists( 'wellweb_seo_get_gsc_service_account' ) ? wellweb_seo_get_gsc_service_account() : '';
  $data          = ! empty( $existing_json ) ? json_decode( $existing_json, true ) : null;
  $is_configured = ! empty( $data ) && ! empty( $data['private_key'] ) && ! empty( $data['client_email'] );

  // Errors from a previous submission of this step (set in the save handler before
  // wp_safe_redirect, since add_settings_error() doesn't survive a redirect).
  $errors = get_transient( 'wellweb_seo_wizard_errors' );
  if ( $errors ) {
    delete_transient( 'wellweb_seo_wizard_errors' );
  }
  ?>
  <div class="wpds-card">
    <div class="wpds-card__head">
      <div class="wpds-card__title"><span class="wpds-ico"><?php echo wellweb_seo_icon( 'key', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span> <?php esc_html_e( 'Connect Google Search Console', 'wellweb-seo' );?></div>
      <div class="wpds-card__sub"><?php esc_html_e( 'Optional. Everything else works without it, and you can connect it later in Settings → Google.', 'wellweb-seo' );?></div>
      <div class="wpds-card__meta"><span class="wpds-badge wpds-badge--ghost"><?php esc_html_e( 'optional', 'wellweb-seo' );?></span></div>
    </div>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) );?>" class="wpds-card__body">
      <?php wellweb_seo_wizard_form_fields( 'google' ); ?>

      <?php if ( $is_configured ): ?>
        <div class="wpds-notice wpds-notice--success wpds-mb-4">
          <div>
            <div class="wpds-notice__title"><?php esc_html_e( 'Already configured', 'wellweb-seo' );?></div>
            <?php
            /* translators: %s: the service account email address, wrapped in a <code> tag. */
            printf( esc_html__( 'Service account %s is connected. Paste a different JSON below to replace it, or skip.', 'wellweb-seo' ), '<code>' . esc_html( $data['client_email'] ) . '</code>' );?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ( ! empty( $errors ) ): ?>
        <div class="wpds-notice wpds-notice--error wpds-mb-4">
          <div>
            <div class="wpds-notice__title"><?php esc_html_e( 'Could not save service account', 'wellweb-seo' );?></div>
            <?php foreach ( $errors as $err ): ?>
              <div><?php echo esc_html( $err['message'] ); ?></div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <p class="wpds-lede wpds-mb-3">
        <?php esc_html_e( 'Once connected, each page shows whether Google has indexed it and accepted its schema. Connecting takes about ten minutes and a free Google Cloud account, so most people skip it now and come back.', 'wellweb-seo' );?>
      </p>

      <details class="wpds-mb-4" <?php echo ( $is_configured || ! empty( $errors ) ) ? 'open' : ''; ?>>
      <summary><?php esc_html_e( 'Connect it now', 'wellweb-seo' );?></summary>

      <p class="wpds-mt-3 wpds-mb-3">
        <?php esc_html_e( 'Follow the four steps below. The connection stays inside your own Google account, and nobody else gets access.', 'wellweb-seo' );?>
      </p>

      <ol class="wellweb-wizard__steps">
        <li>
          <strong><?php esc_html_e( 'Create or pick a Google Cloud project.', 'wellweb-seo' );?></strong><br>
          <a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener">
            <?php esc_html_e( 'Open Cloud Console → New project', 'wellweb-seo' );?>
            <span class="dashicons dashicons-external wpds-fs-14"></span>
          </a>
          <span class="wpds-muted wpds-fs-12"><?php esc_html_e( "Any name works. Skip this if you already have a project you'd like to reuse.", 'wellweb-seo' );?></span>
        </li>
        <li>
          <strong><?php esc_html_e( 'Enable the Search Console API for that project.', 'wellweb-seo' );?></strong>
          <span class="wpds-muted wpds-fs-12"><?php esc_html_e( 'This is what lets the plugin ask Google about a page.', 'wellweb-seo' );?></span><br>
          <a href="https://console.cloud.google.com/apis/library/searchconsole.googleapis.com" target="_blank" rel="noopener">
            <?php esc_html_e( 'Enable Search Console API', 'wellweb-seo' );?>
            <span class="dashicons dashicons-external wpds-fs-14"></span>
          </a>
          <?php
          /** This action is documented in includes/hooks.php */
          do_action( 'wellweb_seo_wizard_google_api_links' );
          ?>
          <span class="wpds-muted wpds-fs-12 wellweb-radio__hint">
            <?php esc_html_e( 'Click the link, make sure the right project is selected at the top of the page, then click the blue Enable button.', 'wellweb-seo' );?>
          </span>
        </li>
        <li>
          <strong><?php esc_html_e( 'Create a service account and download its JSON key.', 'wellweb-seo' );?></strong><br>
          <a href="https://console.cloud.google.com/iam-admin/serviceaccounts" target="_blank" rel="noopener">
            <?php esc_html_e( 'Open Service Accounts → Create service account → Keys → Add key → JSON', 'wellweb-seo' );?>
            <span class="dashicons dashicons-external wpds-fs-14"></span>
          </a>
          <span class="wpds-muted wpds-fs-12"><?php esc_html_e( "The browser will download a .json file. Open it in a text editor — you'll paste its contents below.", 'wellweb-seo' );?></span>
        </li>
        <li class="wellweb-wizard__caution">
          <strong><?php esc_html_e( 'Add the service-account email as an Owner in Search Console.', 'wellweb-seo' );?></strong>
          <span class="wpds-badge wpds-badge--warn wpds-ms-1"><?php esc_html_e( 'most-forgotten step', 'wellweb-seo' );?></span><br>
          <?php esc_html_e( "Open the JSON file you just downloaded, copy the value of client_email (it looks like name@project.iam.gserviceaccount.com), then add it as an Owner under Search Console → Settings → Users and permissions for your verified property.", 'wellweb-seo' );?><br>
          <a href="https://search.google.com/search-console/users" target="_blank" rel="noopener">
            <?php esc_html_e( 'Open Search Console users page', 'wellweb-seo' );?>
            <span class="dashicons dashicons-external wpds-fs-14"></span>
          </a>
          &nbsp;·&nbsp;
          <a href="https://developers.google.com/webmaster-tools/v1/prereqs" target="_blank" rel="noopener">
            <?php esc_html_e( "Google's full setup guide", 'wellweb-seo' );?>
            <span class="dashicons dashicons-external wpds-fs-14"></span>
          </a>
        </li>
      </ol>

      <div class="wpds-row">
        <div class="wpds-row__label"><?php esc_html_e( 'Service account JSON', 'wellweb-seo' );?></div>
        <div class="wpds-row__field">
          <textarea name="gsc_service_account_json"
                    rows="6"
                    class="wpds-textarea wpds-textarea--mono"
                    placeholder='{"type":"service_account","project_id":"…","private_key":"…","client_email":"name@project.iam.gserviceaccount.com",…}'></textarea>
          <p class="wpds-muted wpds-fs-12 wpds-mt-1">
            <?php esc_html_e( 'Saved encrypted on this site. The plugin uses it only to sign its requests to Google.', 'wellweb-seo' );?>
          </p>
        </div>
      </div>

      <p>
        <button type="submit" class="wpds-btn wpds-btn--secondary"><?php esc_html_e( 'Save & continue →', 'wellweb-seo' );?></button>
      </p>
      </details>

      <div class="wpds-card__foot wellweb-wizard__foot">
        <a href="<?php echo esc_url( wellweb_seo_wizard_next_url( 'google' ) );?>" class="wpds-btn"><?php esc_html_e( 'Skip for now →', 'wellweb-seo' );?></a>
      </div>
    </form>
  </div>
  <?php
}


function wellweb_seo_render_wizard_step_done() {
  $gsc_json      = function_exists( 'wellweb_seo_get_gsc_service_account' ) ? wellweb_seo_get_gsc_service_account() : '';
  $gsc_data      = ! empty( $gsc_json ) ? json_decode( $gsc_json, true ) : null;
  $gsc_connected = ! empty( $gsc_data ) && ! empty( $gsc_data['client_email'] );
  ?>
  <div class="wpds-card">
    <div class="wpds-card__head">
      <div class="wpds-card__title"><span class="wpds-text-success">✓</span> <?php esc_html_e( "You're set", 'wellweb-seo' );?></div>
    </div>
    <div class="wpds-card__body">
      <?php if ( $gsc_connected ): ?>
        <div class="wpds-notice wpds-notice--success wpds-mb-4">
          <?php
          /* translators: %s: the service account email address, wrapped in a <code> tag. */
          printf( esc_html__( 'Search Console connected as %s.', 'wellweb-seo' ), '<code>' . esc_html( $gsc_data['client_email'] ) . '</code>' );?>
        </div>
      <?php else: ?>
        <div class="wpds-notice wpds-mb-4">
          <?php esc_html_e( 'Search Console is not connected. You can connect it any time in Settings → Google.', 'wellweb-seo' );?>
        </div>
      <?php endif; ?>

      <p class="wpds-lede"><?php esc_html_e( 'Well Web SEO is already working on every page of this site:', 'wellweb-seo' );?></p>
      <ul class="wellweb-wizard__list">
        <li><?php esc_html_e( 'A title, a description and a canonical address for search engines.', 'wellweb-seo' );?></li>
        <li><?php esc_html_e( 'A preview for when a page is shared on social networks.', 'wellweb-seo' );?></li>
        <li><?php esc_html_e( 'Schema that says who you are and what each page is.', 'wellweb-seo' );?></li>
        <li><?php esc_html_e( 'A sitemap that tells search engines about new and changed pages.', 'wellweb-seo' );?></li>
      </ul>

      <p class="wpds-lede wpds-mt-4"><?php esc_html_e( 'Good next steps:', 'wellweb-seo' );?></p>
      <ul class="wellweb-wizard__list">
        <li><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) );?>"><?php esc_html_e( 'Open a page', 'wellweb-seo' );?></a> — <?php esc_html_e( 'the SEO box under the editor shows how it looks in Google, and lets you change it.', 'wellweb-seo' );?></li>
        <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=wellweb-seo-settings' ) . '#s-brand' );?>"><?php esc_html_e( 'Add review stars', 'wellweb-seo' );?></a> — <?php esc_html_e( 'connect Google, Yelp or Trustpilot.', 'wellweb-seo' );?></li>
        <li><a href="<?php echo esc_url( admin_url( 'admin.php?page=wellweb-seo-bulk&tab=alt' ) );?>"><?php esc_html_e( 'Write image alt text in bulk', 'wellweb-seo' );?></a> — <?php esc_html_e( 'preview first, undo afterwards if you change your mind.', 'wellweb-seo' );?></li>
      </ul>

      <div class="wpds-card__foot wellweb-wizard__foot">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . WELLWEB_SEO_DASHBOARD_PAGE_SLUG ) );?>" class="wpds-btn"><?php esc_html_e( 'Go to Home', 'wellweb-seo' );?></a>
      </div>
    </div>
  </div>
  <?php
}


/**
 * The setup wizard's steps, in order.
 *
 * Each: label, render callback, and save callback (none for the last). An
 * add-on adds a step through `wellweb_seo_wizard_steps`. Step URLs carry the
 * step's position (`&step=2`); forms carry its id.
 *
 * @return array<string,array{label:string,render:callable|string,save:callable|string|null}>
 */
function wellweb_seo_wizard_steps() {
  $steps = array(
    'brand'    => array( 'label' => __( 'Brand identity', 'wellweb-seo' ), 'render' => 'wellweb_seo_render_wizard_step_brand',    'save' => 'wellweb_seo_wizard_save_brand' ),
    'formula'  => array( 'label' => __( 'Title formula', 'wellweb-seo' ),  'render' => 'wellweb_seo_render_wizard_step_formula',  'save' => 'wellweb_seo_wizard_save_formula' ),
    'google'   => array( 'label' => __( 'Search Console', 'wellweb-seo' ),   'render' => 'wellweb_seo_render_wizard_step_google', 'save' => 'wellweb_seo_wizard_save_google' ),
    'done'     => array( 'label' => __( 'Done', 'wellweb-seo' ),           'render' => 'wellweb_seo_render_wizard_step_done',     'save' => null ),
  );
  /** This filter is documented in includes/hooks.php */
  $steps = (array) apply_filters( 'wellweb_seo_wizard_steps', $steps );
  // The last step is always "done".
  if ( isset( $steps['done'] ) ) {
    $done = $steps['done'];
    unset( $steps['done'] );
    $steps['done'] = $done;
  }
  return $steps;
}

/**
 * URL of a wizard step, by id.
 *
 * @param string $id
 * @return string
 */
function wellweb_seo_wizard_step_url( $id ) {
  $pos = array_search( $id, array_keys( wellweb_seo_wizard_steps() ), true );
  $n   = ( $pos === false ) ? 1 : $pos + 1;
  return admin_url( 'admin.php?page=' . WELLWEB_SEO_WELCOME_SLUG . '&step=' . $n );
}

/**
 * URL of the step after this one.
 *
 * @param string $id
 * @return string
 */
function wellweb_seo_wizard_next_url( $id ) {
  $ids = array_keys( wellweb_seo_wizard_steps() );
  $pos = array_search( $id, $ids, true );
  $n   = ( $pos === false ) ? 1 : min( count( $ids ), $pos + 2 );
  return admin_url( 'admin.php?page=' . WELLWEB_SEO_WELCOME_SLUG . '&step=' . $n );
}

/**
 * The hidden fields every wizard form carries: nonce, action, step id.
 *
 * @param string $id
 */
function wellweb_seo_wizard_form_fields( $id ) {
  wp_nonce_field( 'wellweb_seo_wizard_' . $id, 'wellweb_seo_wizard_nonce' );
  ?>
  <input type="hidden" name="action" value="wellweb_seo_wizard_save_step" />
  <input type="hidden" name="step" value="<?php echo esc_attr( $id ); ?>" />
  <?php
}

add_action( 'admin_post_wellweb_seo_wizard_save_step', 'wellweb_seo_wizard_save_step' );
function wellweb_seo_wizard_save_step() {
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'Insufficient permissions.', 'wellweb-seo' ) );
  }
  $id    = sanitize_key( wp_unslash( $_POST['step'] ?? '' ) );
  $steps = wellweb_seo_wizard_steps();
  if ( ! isset( $steps[ $id ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wellweb_seo_wizard_nonce'] ?? '' ) ), 'wellweb_seo_wizard_' . $id ) ) {
    wp_die( esc_html__( 'Security check failed.', 'wellweb-seo' ) );
  }

  if ( ! empty( $steps[ $id ]['save'] ) && is_callable( $steps[ $id ]['save'] ) ) {
    call_user_func( $steps[ $id ]['save'] );
    wp_safe_redirect( wellweb_seo_wizard_next_url( $id ) );
    exit;
  }

  // Mark install complete when the wizard is walked to the end (Skip/Save on last step).
  update_option( 'wellweb_seo_install_completed', current_time( 'mysql' ), true );

  wp_safe_redirect( admin_url( 'admin.php?page=' . WELLWEB_SEO_WELCOME_SLUG ) );
  exit;
}

/**
 * Step: brand identity. Nonce verified by wellweb_seo_wizard_save_step().
 */
function wellweb_seo_wizard_save_brand() {
  // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by the caller.
    $type = ( isset( $_POST['entity_type'] ) ? sanitize_key( wp_unslash( $_POST['entity_type'] ) ) : '' ) === 'person' ? 'person' : 'org';
    // wp_unslash() on all of them. WordPress runs wp_magic_quotes() over
    // $_POST on every request, so what a handler receives is addslashes()'d —
    // a brand called O'Brien & Sons was being stored as O\'Brien & Sons, and
    // step 4 below was failing outright.
    $name = sanitize_text_field( wp_unslash( $_POST['entity_name'] ?? '' ) );
    $url  = esc_url_raw( wp_unslash( $_POST['entity_url'] ?? '' ) );
    $logo = esc_url_raw( wp_unslash( $_POST['entity_logo'] ?? '' ) );

    update_option( 'wellweb-seo-schema-is-person', $type === 'person' );

    if ( $type === 'person' ) {
      $person = (array) get_option( 'wellweb-seo-person', array() );
      $person['name']      = $name;
      $person['url']       = $url;
      $person['image_url'] = $logo;
      update_option( 'wellweb-seo-person', $person );
    } else {
      $company = (array) get_option( 'wellweb-seo-company', array() );
      // A company first saved here is a new install's: Organization, as the
      // Brand screen offers it. One saved earlier keeps the type it prints.
      if ( empty( $company ) ) {
        $company['type'] = 'Organization';
      }
      $company['name'] = $name;
      $company['url']  = $url;
      $company['logo'] = $logo;
      update_option( 'wellweb-seo-company', $company );
    }
  // phpcs:enable WordPress.Security.NonceVerification.Missing
}

/**
 * Step: default title formula. Nonce verified by wellweb_seo_wizard_save_step().
 */
function wellweb_seo_wizard_save_formula() {
  // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by the caller.
    $choice = sanitize_text_field( wp_unslash( $_POST['formula'] ?? '' ) );
    if ( $choice === '__custom__' ) {
      $choice = sanitize_text_field( wp_unslash( $_POST['custom_formula'] ?? '' ) );
    }
    if ( $choice !== '' ) {
      $formulas = (array) get_option( 'wellweb-seo-title-formulas', array() );
      $formulas['_default'] = $choice;
      update_option( 'wellweb-seo-title-formulas', $formulas );
    }
  // phpcs:enable WordPress.Security.NonceVerification.Missing
}

/**
 * Step: Google service account. Nonce verified by wellweb_seo_wizard_save_step().
 */
function wellweb_seo_wizard_save_google() {
  // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by the caller.
    // wp_unslash() is the whole fix here, and without it this step could never
    // succeed for anybody. A service-account file is JSON, so it is nothing but
    // quoted strings; addslashes() turns every `"` into `\"`, json_decode()
    // refuses it, and the screen says "Invalid JSON format for Service Account"
    // about a file that is perfectly valid. The equivalent handler on the
    // Settings screen unslashes and has always worked, which is why this looked
    // like a problem with the key rather than with the step.
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a JSON key file; wellweb_seo_sanitize_service_account_json() below validates and rebuilds it, and sanitize_text_field() would corrupt the private key's line breaks.
    $raw = trim( (string) wp_unslash( $_POST['gsc_service_account_json'] ?? '' ) );

    // Empty submission == skip; just advance.
    if ( $raw !== '' && function_exists( 'wellweb_seo_sanitize_service_account_json' ) ) {
      $sanitized = wellweb_seo_sanitize_service_account_json( $raw );
      $errors    = get_settings_errors( 'wellweb-seo-gsc-service-account' );

      if ( ! empty( $errors ) ) {
        // Stash errors in a transient — add_settings_error() won't survive a redirect.
        set_transient( 'wellweb_seo_wizard_errors', $errors, 30 );
        wp_safe_redirect( wellweb_seo_wizard_step_url( 'google' ) );
        exit;
      }

      // Sanitizer returned the existing value (encrypted blob) on bad input even
      // without an error code; only persist when we actually have a fresh encrypted value.
      if ( ! empty( $sanitized ) ) {
        update_option( 'wellweb-seo-gsc-service-account', $sanitized );
      }
    }
  // phpcs:enable WordPress.Security.NonceVerification.Missing
}
