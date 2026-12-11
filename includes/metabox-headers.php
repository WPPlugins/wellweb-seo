<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once __DIR__ . "/functions.php";

add_action( 'admin_init', 'wellweb_seoheaders_meta_headers_init' );
function wellweb_seoheaders_meta_headers_init(){
  $isOn = (bool) get_option( 'wellweb-seo-toggle', true );

  if( !$isOn ) return;

  add_action( 'add_meta_boxes', 'wellweb_seoheaders_add_meta_box', 10, 2 );

  // category
  add_action( 'category_add_form_fields', 'wellweb_seoheaders_add_taxonomy_meta_box', 10, 1 );
  add_action( 'category_edit_form', 'wellweb_seoheaders_add_taxonomy_meta_box', 10, 1 );
  // tag
  add_action( 'post_tag_add_form', 'wellweb_seoheaders_add_taxonomy_meta_box', 10, 1 );
  add_action( 'post_tag_edit_form', 'wellweb_seoheaders_add_taxonomy_meta_box', 10, 1 );
}


function wellweb_seoheaders_add_meta_box( $post_type, $the_post ){

  $active_json = get_option( 'wellweb-seo-post-types', '[]' );
  $active = json_decode( $active_json, true );

  if( !empty($active) && !in_array( $post_type, $active ) ) return;

  wellweb_seoheaders_register_meta_box();
}


function wellweb_seoheaders_add_scripts(){
  // Define plugin root directory (one level up from includes/)
  $plugin_dir = plugin_dir_path( dirname( __FILE__ ) );
  $plugin_url_base = plugin_dir_url( dirname( __FILE__ ) );
  
  // Enqueue metabox scripts
  foreach( ['general','robots'] as $script ) {
    wp_enqueue_script( "wellweb-seo-metabox-{$script}", 
      $plugin_url_base . "assets/js/metabox-{$script}.js",
      array('jquery'), 
      filemtime( $plugin_dir . "assets/js/metabox-{$script}.js" ), 
      true
    );
  }
  
  // The schema editor: the modal, validation, and saving into the hidden field.
  // The handle keeps its old name: add-on scripts list it as a dependency,
  // so renaming it would stop an older add-on's editor scripts loading.
  wp_enqueue_script( 'wellweb-seo-metabox-chatgpt',
    $plugin_url_base . 'assets/js/metabox-schema-editor.js',
    array('jquery'),
    filemtime( $plugin_dir . 'assets/js/metabox-schema-editor.js' ),
    true
  );

  // Shared by the editor scripts. The editor post's address and language, and
  // the icon set (rendered from wellweb_seo_icon() rather than re-drawn in JS,
  // so the two can never drift apart).
  $ww_post = get_post();
  $wellweb_seo_editor_data = array(
    'ajaxurl' => admin_url( 'admin-ajax.php' ),
    'postUrl' => ( $ww_post && $ww_post->post_status !== 'auto-draft' ) ? get_permalink( $ww_post ) : '',
    'pageLang' => function_exists( 'wellweb_seo_post_language_tag' ) ? wellweb_seo_post_language_tag( get_the_ID() ) : '',
    'icons' => array(
      'sparkle' => wellweb_seo_icon( 'sparkle', 13 ),
      'search'  => wellweb_seo_icon( 'search', 13 ),
      'refresh' => wellweb_seo_icon( 'refresh', 13 ),
      'copy'    => wellweb_seo_icon( 'copy', 13 ),
      'insert'  => wellweb_seo_icon( 'insert', 13 ),
      'check'   => wellweb_seo_icon( 'check', 13 ),
      'cross'   => wellweb_seo_icon( 'cross', 13 ),
      'alert'   => wellweb_seo_icon( 'alert', 13 ),
      'chevron' => wellweb_seo_icon( 'chevron', 12 ),
      'plus'    => wellweb_seo_icon( 'plus', 13 ),
    ),
  );
  /** This filter is documented in includes/hooks.php */
  $wellweb_seo_editor_data = apply_filters( 'wellweb_seo_editor_script_data', $wellweb_seo_editor_data, $ww_post );
  wp_localize_script( 'wellweb-seo-metabox-chatgpt', 'wellwebAjax', $wellweb_seo_editor_data );
  // The graph as blocks: parse, collapse, remove, suggest. A suggested block is
  // added as an empty skeleton; an add-on may register a filler that drafts it
  // (window.wellwebSchemaBlockFiller — see includes/hooks.php).
  wp_enqueue_script( 'wellweb-seo-schema-blocks',
    $plugin_url_base . 'assets/js/schema-blocks.js',
    array(),
    filemtime( $plugin_dir . 'assets/js/schema-blocks.js' ),
    true
  );
  wp_localize_script( 'wellweb-seo-schema-blocks', 'wellwebSchemaBlocks', array(
    'i18n'    => array(
      'blocks'       => __( 'Schema blocks', 'wellweb-seo' ),
      'empty'        => has_action( 'wellweb_seo_metabox_schema_controls' )
        ? __( 'No schema saved yet — generate one below, or add a block.', 'wellweb-seo' )
        : __( 'This page already prints automatic schema, built from its title, dates and your Brand settings. Add a block here only when the page needs more, such as an FAQ.', 'wellweb-seo' ),
      'invalid'      => __( 'The saved schema is not valid JSON — open the raw editor below to fix it.', 'wellweb-seo' ),
      'remove'       => __( 'Remove', 'wellweb-seo' ),
      'removed'      => __( 'Removed — saved when you update the page.', 'wellweb-seo' ),
      'rawToggle'    => __( 'Edit raw JSON', 'wellweb-seo' ),
      'rawClose'     => __( 'Hide raw JSON', 'wellweb-seo' ),
      'suggested'    => __( 'Suggested for this page', 'wellweb-seo' ),
      'addEmpty'     => __( 'Add empty block', 'wellweb-seo' ),
      'addFailed'    => __( 'Could not fill the block — added empty instead.', 'wellweb-seo' ),
      'suggestPerson' => __( 'A Person block for the people behind the Organization.', 'wellweb-seo' ),
      'suggestReview' => __( 'A Review block for this Product.', 'wellweb-seo' ),
      'suggestFaq'    => __( 'An FAQPage block — this page asks questions.', 'wellweb-seo' ),
    ),
  ) );

  // Live counters and the SERP / shared-link previews. No dependency on the
  // other metabox scripts: it reads two inputs and writes text.
  $preview_js = plugin_dir_path( __DIR__ ) . 'assets/js/metabox-preview.js';
  if ( file_exists( $preview_js ) ) {
    wp_enqueue_script(
      'wellweb-seo-metabox-preview',
      plugins_url( 'assets/js/metabox-preview.js', __DIR__ ),
      array(),
      filemtime( $preview_js ),
      true
    );
  }

  /** This action is documented in includes/hooks.php */
  do_action( 'wellweb_seo_editor_enqueue_scripts', get_post() );
}

function wellweb_seoheaders_register_meta_box(){
  wellweb_seoheaders_add_scripts();
  // Ensure media library is available in post editor
  if( function_exists('wp_enqueue_media') ) wp_enqueue_media();

  // "Search & social", not "SEO headers". WordPress renders this string as the
  // box's own heading, and the box's head bar used to print a second title
  // underneath it — two headings, a few pixels apart, naming the same panel
  // two different ways. The head bar's span is gone and this is the one name.
  // Named for what the fields do rather than for the HTML they end up in; the
  // metabox ID is untouched, so collapsed/reordered preferences survive.
  add_meta_box( 'wellweb-seo-header', __('Search & social','wellweb-seo'), 'wellweb_seoheaders_meta_editor', null, 'normal', 'default', null );
}

function wellweb_seoheaders_add_taxonomy_meta_box( $taxonomy ){
  $active_json = get_option( 'wellweb-seo-terms', '[]' );
  $active = json_decode( $active_json, true );

  if( !empty($active) && !in_array( $taxonomy->taxonomy, $active ) ) return;

  wellweb_seoheaders_render_taxonomy_meta_box( $taxonomy );
}

function wellweb_seoheaders_render_taxonomy_meta_box( $taxonomy ){
  wp_enqueue_media();
  wellweb_seoheaders_add_scripts();

  ?>
  <h3><?php esc_html_e('SEO headers','wellweb-seo');?></h3>
  <div id="wellweb-seo-header">
    <?php wellweb_seoheaders_meta_editor( $taxonomy ); ?>
  </div>
  <?php 
}


/**
 * Render the Google Search Console verdict surface inside the schema block.
 *
 * The PASS state collapses to a one-line `.wpds-notice--success` strip
 * because there's nothing actionable about it — the full bordered card
 * was contributing most of the "overwhelmed" feeling in the editor. Every
 * other state (no service account / no schema / has issues / queued / not
 * yet inspected) keeps the full card because the body has real signal to
 * show or actions to offer.
 *
 * @param WP_Post|null $object         The current post being edited.
 * @param int          $post_id        The post id (already coerced).
 * @param string       $chatgpt_schema The current saved schema body.
 */
function wellweb_seo_render_gsc_verdict_card( $object, $post_id, $chatgpt_schema ) {
  if ( ! ( $object instanceof WP_Post ) || ! function_exists( 'wellweb_seo_gsc_get_post_state' ) ) {
    return;
  }
  $sa            = function_exists( 'wellweb_seo_get_service_account_json' ) ? wellweb_seo_get_service_account_json() : null;
  $state         = wellweb_seo_gsc_get_post_state( $post_id );
  $sa_configured = ! empty( $sa );
  $has_schema    = ! empty( $chatgpt_schema );
  $can_inspect   = $sa_configured && $has_schema;
  $has_state     = $state['verdict'] || $state['enqueued'];
  $settings_url  = admin_url( 'admin.php?page=wellweb-seo-settings' );
  // Authority gates whether the compact PASS strip is appropriate. A PASS
  // verdict for a since-edited schema or a verdict older than the freshness
  // window should fall through to the full card so the staleness callout
  // has room to render — the strip's "all good" tone would be misleading.
  $gsc_authority = function_exists( 'wellweb_seo_gsc_verdict_authority' )
    ? wellweb_seo_gsc_verdict_authority( $post_id )
    : 'unavailable';
  $is_clean_pass = (
    $state['verdict'] === 'PASS'
    && empty( $state['issues'] )
    && $gsc_authority === WELLWEB_SEO_GSC_AUTHORITY_AUTHORITATIVE
  );

  $last_human = '';
  if ( ! empty( $state['last_inspected'] ) ) {
    $last_t = strtotime( (string) $state['last_inspected'] );
    $last_human = $last_t ? date_i18n( 'M j, H:i', $last_t ) : (string) $state['last_inspected'];
  }

  // Compact PASS strip — single line, no card chrome. The Re-inspect
  // button sits inline at the trailing edge so users can still trigger
  // a manual recheck.
  if ( $is_clean_pass ) {
    ?>
    <div class="wpds wellweb-gsc-verdict-wrap wpds-mb-2">
      <div class="wpds-notice wpds-notice--success wpds-items-center">
        <div class="wpds-grow wpds-cluster">
          <?php echo wellweb_seo_icon( 'search', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
          <span><?php esc_html_e( 'Google Search Console', 'wellweb-seo' ); ?></span>
          <?php echo wp_kses_post( wellweb_seo_gsc_badge_html( $state['verdict'], $state['enqueued'] ) ); ?>
          <?php if ( $last_human !== '' ): ?>
            <span class="wpds-muted wpds-fs-11" title="<?php echo esc_attr( $state['last_inspected'] ); ?>">
              <?php
              /* translators: %s: how long ago the check ran, e.g. "2 hours". */
              printf( esc_html__( 'Last checked %s', 'wellweb-seo' ), esc_html( $last_human ) ); ?>
            </span>
          <?php endif; ?>
        </div>
        <?php if ( $can_inspect ): ?>
          <button type="button" class="wpds-btn wpds-btn--ghost wpds-btn--sm" id="wellweb-gsc-reinspect" data-post-id="<?php echo (int) $post_id; ?>">
            <?php esc_html_e( 'Re-inspect', 'wellweb-seo' );?>
          </button>
          <span id="wellweb-gsc-reinspect-status" class="wpds-muted wpds-ms-1 wpds-fs-11"></span>
        <?php endif; ?>
      </div>
    </div>
    <?php
    return;
  }

  // Full card — all the non-PASS states (or PASS-with-issues, which
  // happens when partial verdicts come back).
  ?>
  <div class="wpds wellweb-gsc-verdict-wrap wpds-mb-2">
    <div class="wpds-card">
      <div class="wpds-card__head">
        <div class="wpds-card__title">
          <span class="wpds-text-blue" aria-hidden="true"><?php echo wellweb_seo_icon( 'search', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
          <?php esc_html_e( 'Google Search Console', 'wellweb-seo' ); ?>
        </div>
        <div class="wpds-card__meta">
          <?php if ( $has_state ): ?>
            <?php echo wp_kses_post( wellweb_seo_gsc_badge_html( $state['verdict'], $state['enqueued'] ) ); ?>
            <?php if ( $last_human !== '' ): ?>
              <span class="wpds-muted wpds-fs-11" title="<?php echo esc_attr( $state['last_inspected'] ); ?>">
                <?php
                /* translators: %s: how long ago the check ran, e.g. "2 hours". */
                printf( esc_html__( 'Last checked %s', 'wellweb-seo' ), esc_html( $last_human ) ); ?>
              </span>
            <?php endif; ?>
            <?php
            // Staleness callout — drift wins over age because a PASS for a
            // different schema body is more dangerous than an old PASS for
            // the current one. Pills sit alongside the badge so the user
            // sees verdict + freshness in the same glance.
            if ( $gsc_authority === WELLWEB_SEO_GSC_AUTHORITY_STALE_DRIFT ): ?>
              <span class="wpds-badge wpds-badge--warn" title="<?php esc_attr_e( 'The schema has been edited since this verdict was taken. Re-inspect to refresh.', 'wellweb-seo' );?>">
                <?php esc_html_e( 'Schema changed since', 'wellweb-seo' );?>
              </span>
            <?php elseif ( $gsc_authority === WELLWEB_SEO_GSC_AUTHORITY_STALE_AGE ): ?>
              <span class="wpds-badge wpds-badge--ghost" title="<?php esc_attr_e( 'This verdict is older than 7 days. Re-inspect to refresh.', 'wellweb-seo' );?>">
                <?php esc_html_e( 'May be stale', 'wellweb-seo' );?>
              </span>
            <?php endif; ?>
          <?php else: ?>
            <span class="wpds-badge wpds-badge--ghost"><?php esc_html_e( 'Not checked', 'wellweb-seo' ); ?></span>
          <?php endif; ?>
        </div>
      </div>
      <div class="wpds-card__body">
        <?php if ( ! $sa_configured ): ?>
          <p class="wpds-m-0 wpds-fs-12">
            <?php esc_html_e( 'Schema verification needs a Google service account.', 'wellweb-seo' ); ?>
            <a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Configure in Settings → Google', 'wellweb-seo' ); ?> →</a>
          </p>
          <p class="wpds-muted wpds-mt-1 wpds-fs-11">
            <?php esc_html_e( "The same service account also needs Owner or Full permission on this site's Google Search Console property.", 'wellweb-seo' ); ?>
          </p>
        <?php elseif ( ! $has_schema ): ?>
          <p class="wpds-muted wpds-m-0 wpds-fs-12">
            <?php esc_html_e( 'Add a JSON-LD schema below (generate or paste) and update the post — verification runs automatically after save.', 'wellweb-seo' ); ?>
          </p>
        <?php elseif ( ! empty( $state['issues'] ) ): ?>
          <ul class="wpds-list-plain wpds-fs-12 wellweb-gsc-issues__list">
            <?php foreach ( $state['issues'] as $iss ):
              $sev = isset( $iss['severity'] ) ? $iss['severity'] : 'warning';
              $sev_class = $sev === 'critical' ? 'wpds-badge--error' : 'wpds-badge--warn';
              $sev_label = $sev === 'critical' ? __( 'Critical', 'wellweb-seo' ) : __( 'Warning', 'wellweb-seo' );
              ?>
              <li class="wpds-cluster wpds-items-baseline">
                <span class="wpds-badge <?php echo esc_attr( $sev_class ); ?>"><?php echo esc_html( $sev_label ); ?></span>
                <?php if ( ! empty( $iss['item_type'] ) ): ?>
                  <code class="wpds-fs-11"><?php echo esc_html( $iss['item_type'] ); ?></code>
                <?php endif; ?>
                <span><?php echo esc_html( $iss['message'] ); ?></span>
                <?php
                // Pick a genuinely useful target per issue. The old code searched
                // Google for the literal error message + "schema.org", which
                // returned nothing — worse than no link. Our own synthetic codes
                // (GSC_*, URL_NOT_INDEXED) carry an actionable message already, so
                // they link to the relevant Google help; real rich-result issue
                // strings still benefit from a structured-data web search.
                $iss_code     = ! empty( $iss['code'] ) ? $iss['code'] : '';
                $lookup_url   = '';
                $lookup_label = __( 'Look up →', 'wellweb-seo' );
                if ( $iss_code === 'GSC_PROPERTY_NOT_VERIFIED' ) {
                  $lookup_url   = 'https://support.google.com/webmasters/answer/7687615';
                  $lookup_label = __( 'How to add the service account →', 'wellweb-seo' );
                } elseif ( $iss_code === 'URL_NOT_INDEXED' ) {
                  $lookup_url   = 'https://support.google.com/webmasters/answer/7440203';
                  $lookup_label = __( 'About indexing status →', 'wellweb-seo' );
                } elseif ( $iss_code && $iss_code !== 'GSC_ISSUE' && strpos( $iss_code, 'GSC_' ) !== 0 ) {
                  $lookup_url = 'https://www.google.com/search?q=' . rawurlencode( '"' . $iss['message'] . '" structured data' );
                }
                ?>
                <?php if ( $lookup_url ): ?>
                  <a href="<?php echo esc_url( $lookup_url ); ?>"
                     target="_blank" rel="noopener" class="wpds-muted">
                    <?php echo esc_html( $lookup_label ); ?>
                  </a>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
          <?php if ( $has_schema ): ?>
            <div class="wpds-cluster wpds-mt-3">
              <?php
              /** This action is documented in includes/hooks.php */
              do_action( 'wellweb_seo_gsc_verdict_fix_actions', $state['issues'], $post_id );
              ?>
              <button type="button" class="wpds-btn wpds-btn--secondary wpds-btn--sm" id="wellweb-gsc-fix-manual">
                <?php echo wellweb_seo_icon( 'edit', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
                <?php esc_html_e( 'Edit manually', 'wellweb-seo' ); ?>
              </button>
              <span id="wellweb-gsc-fix-hint" class="wpds-muted wpds-fs-11 wpds-self-center"></span>
            </div>
          <?php endif; ?>
        <?php elseif ( $state['enqueued'] ): ?>
          <p class="wpds-muted wpds-m-0 wpds-fs-12"><?php esc_html_e( 'Queued for inspection — runs automatically every 15 minutes. Click Inspect now to skip the wait.', 'wellweb-seo' ); ?></p>
        <?php else: ?>
          <p class="wpds-muted wpds-m-0 wpds-fs-12"><?php esc_html_e( "This post has schema but hasn't been verified yet. Click Inspect now to check it with Google.", 'wellweb-seo' ); ?></p>
        <?php endif; ?>

        <?php if ( $can_inspect ): ?>
          <p class="wpds-mt-2">
            <button type="button" class="wpds-btn wpds-btn--secondary wpds-btn--sm" id="wellweb-gsc-reinspect" data-post-id="<?php echo (int) $post_id; ?>">
              <?php echo $has_state
                ? esc_html__( 'Re-inspect now', 'wellweb-seo' )
                : esc_html__( 'Inspect now', 'wellweb-seo' ); ?>
            </button>
            <span id="wellweb-gsc-reinspect-status" class="wpds-muted wpds-ms-2 wpds-fs-11"></span>
          </p>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php
  // The Re-inspect / Fix-with-AI / Edit-manually handlers used to live in
  // a per-card inline IIFE here. They moved into the metabox-level jQuery
  // block at the bottom of the editor render as $(document).on() delegated
  // handlers — that way they survive the live HTML swap the AJAX response
  // does after a successful re-inspection.
}


/**
 * The schema status, as one line.
 *
 * Google's verdict where there is one, because that is the only opinion that
 * decides whether a rich result appears — this plugin's validator can pass
 * something Google rejects, and saying "valid" in that case is worse than
 * saying nothing.
 *
 * `open` is the judgement about whether to expand on load: when something is
 * wrong, the detail is what the author came for, so it opens. When it is fine,
 * a stack of cards about a thing that is fine is the noise this replaced.
 *
 * @param WP_Post|WP_Term $object
 * @param string          $schema The saved JSON-LD, if any.
 * @return array{status:string,tone:string,type:string,open:bool}
 */
function wellweb_seo_schema_status_line( $object, $schema ) {
  // No schema of the page's own is not "no schema": the automatic one prints
  // (see WellWebJsonLd::build()). Open only where a tool has attached
  // its controls in there, because otherwise there is nothing to press.
  $none = array(
    'status' => __( 'automatic', 'wellweb-seo' ),
    'tone'   => '',
    'type'   => '',
    'open'   => (bool) has_action( 'wellweb_seo_metabox_schema_controls' ),
  );

  if ( empty( $schema ) ) {
    return $none;
  }

  // The @type, for the line's own label. Read from the saved JSON rather than
  // from the type selector, which shows what would be generated NEXT.
  $type = '';
  $decoded = json_decode( (string) $schema, true );
  if ( is_array( $decoded ) ) {
    $graph = isset( $decoded['@graph'] ) && is_array( $decoded['@graph'] ) ? $decoded['@graph'] : array( $decoded );
    foreach ( $graph as $node ) {
      if ( is_array( $node ) && ! empty( $node['@type'] ) ) {
        $type = is_array( $node['@type'] ) ? (string) reset( $node['@type'] ) : (string) $node['@type'];
        break;
      }
    }
  }

  $post_id = ( $object instanceof WP_Post ) ? (int) $object->ID : 0;
  if ( ! $post_id || ! function_exists( 'wellweb_seo_gsc_get_post_state' ) ) {
    return array(
      'status' => __( 'saved', 'wellweb-seo' ),
      'tone'   => '',
      'type'   => $type,
      'open'   => false,
    );
  }

  $state = wellweb_seo_gsc_get_post_state( $post_id );

  if ( ! empty( $state['issues'] ) ) {
    return array(
      'status' => sprintf(
        /* translators: %s: how many issues Google reported. */
        _n( 'Google found %s issue', 'Google found %s issues', count( $state['issues'] ), 'wellweb-seo' ),
        number_format_i18n( count( $state['issues'] ) )
      ),
      'tone'   => 'bad',
      'type'   => $type,
      'open'   => true,
    );
  }

  switch ( $state['verdict'] ) {
    case 'PASS':
      $when = ! empty( $state['last_inspected'] ) ? strtotime( (string) $state['last_inspected'] ) : 0;
      return array(
        'status' => $when
          ? sprintf(
              /* translators: %s: date Google last checked, e.g. "Sep 8". */
              __( 'verified by Google %s', 'wellweb-seo' ),
              date_i18n( 'M j', $when )
            )
          : __( 'verified by Google', 'wellweb-seo' ),
        'tone'   => 'ok',
        'type'   => $type,
        'open'   => false,
      );

    case 'FAIL':
      return array(
        'status' => __( 'rejected by Google', 'wellweb-seo' ),
        'tone'   => 'bad',
        'type'   => $type,
        'open'   => true,
      );
  }

  if ( ! empty( $state['enqueued'] ) ) {
    return array(
      'status' => __( 'queued for checking', 'wellweb-seo' ),
      'tone'   => 'warn',
      'type'   => $type,
      'open'   => false,
    );
  }

  return array(
    'status' => __( 'not checked yet', 'wellweb-seo' ),
    'tone'   => 'warn',
    'type'   => $type,
    'open'   => false,
  );
}

function wellweb_seoheaders_meta_editor( $object ){

  $name = 'wellweb-seo-fields';
  $meta = wellweb_seoheader_get_meta( $object, $name, true );

  if( empty($meta) ) $meta = array();

  // Get saved values only (not fallbacks) - manual overrides have priority
  $title        = !empty($meta['title'])        ? ( (array) $meta['title'] )[0] : '';
  $description  = !empty($meta['description'])  ? ( (array) $meta['description'] )[0] : '';

  // Resolved formula preview for the author (server-side; honors per-post-type formula chain)
  $resolved_title_preview = function_exists('wellweb_seo_resolve_title') ? wellweb_seo_resolve_title( $object ) : '';
  $canonical    = !empty($meta['canonical'])    ? ( (array) $meta['canonical'] )[0] : '';
  $robots       = !empty($meta['robots'])       ? ( (array) $meta['robots'] )[0] : '';
  $chatgpt_schema = !empty($meta['chatgpt_schema']) ? ( (array) $meta['chatgpt_schema'] )[0] : '';
  // OG/Twitter image related fields
  $og_image           = !empty($meta['og:image'])          ? ( (array) $meta['og:image'] )[0]          : '';
  $og_image_id        = !empty($meta['og:image:id'])       ? ( (array) $meta['og:image:id'] )[0]       : '';
  $og_image_width     = !empty($meta['og:image:width'])    ? ( (array) $meta['og:image:width'] )[0]    : '';
  $og_image_height    = !empty($meta['og:image:height'])   ? ( (array) $meta['og:image:height'] )[0]   : '';
  $twitter_card       = !empty($meta['twitter:card'])      ? ( (array) $meta['twitter:card'] )[0]      : '';

  // Get featured image as fallback for OG image preview
  $featured_image_url = '';
  $featured_image_width = '';
  $featured_image_height = '';
  if ( $object instanceof WP_Post && has_post_thumbnail( $object->ID ) ) {
      $thumbnail_id = get_post_thumbnail_id( $object->ID );
      $featured_image_url = wp_get_attachment_image_url( $thumbnail_id, 'large' );
      $image_meta = wp_get_attachment_metadata( $thumbnail_id );
      if ( $image_meta && isset( $image_meta['sizes']['large'] ) ) {
          $featured_image_width = $image_meta['sizes']['large']['width'];
          $featured_image_height = $image_meta['sizes']['large']['height'];
      } elseif ( $image_meta ) {
          $featured_image_width = $image_meta['width'];
          $featured_image_height = $image_meta['height'];
      }
  }

  // Get content image as second fallback (when no featured image)
  $content_image_url = '';
  $content_image_width = '';
  $content_image_height = '';
  if ( $object instanceof WP_Post && empty( $featured_image_url ) ) {
      $content_image = wellweb_get_first_content_image( $object );
      if ( $content_image ) {
          $content_image_url = $content_image['url'];
          $content_image_width = $content_image['width'];
          $content_image_height = $content_image['height'];
      }
  }

  $site_name = get_bloginfo( 'name' );
  $title_fallback = '';
  if( $object instanceof WP_Post ) {
    $title_fallback = trim( (string) $object->post_title );
  }
  else if ( $object instanceof WP_Term ) {
    $title_fallback = trim( (string) $object->name );
  }
  if( $title_fallback && $site_name ) {
    $title_fallback .= ' | ' . $site_name;
  }

  // Build sample/fallback description from excerpt
  $description_fallback = '';
  if( $object instanceof WP_Post ) {
    $description_fallback = trim( wp_strip_all_tags( get_the_excerpt( $object ) ) );
  }
  $title_fallback = '';
  if( $object instanceof WP_Post ) {
    $title_fallback = trim( (string) $object->post_title );
  }
  else if ( $object instanceof WP_Term ) {
    $title_fallback = trim( (string) $object->name );
  }
  if( $title_fallback && $site_name ) {
    $title_fallback .= ' | ' . $site_name;
  }


  ?>
  <div class="ww-container">

    <?php
    // `wpds wpds-v2` is load-bearing, not decoration. Every rule this metabox's
    // markup was written against is scoped `.wpds .wpds-meta__*` (and the score
    // pill `.wpds.wpds-v2 .wpds-score`), so without both classes on the
    // container the whole redesign silently misses: the two-column grid falls
    // back to `display:block`, the previews column stacks under the fields, and
    // the head bar renders as loose text. The markup was right and the CSS was
    // right; they just never met.
    ?>
    <div class="wwsh wpds wpds-v2" id="wellweb-seoheader">
      <input type="hidden" name="seo-headers-hidden" value="true" />
      <?php wp_nonce_field( 'wellweb_seo_headers_save', 'wellweb_seo_headers_nonce' ); ?>
      <?php
      // The block view parses the field with JSON.parse, which is stricter
      // than the renderer: code fences, several <script> blocks, comments and
      // trailing commas all print fine and still read as "not valid JSON" in
      // the editor. When only the renderer can read it, hand the editor what
      // the renderer read.
      $schema_normalized = '';
      if ( $chatgpt_schema !== '' && json_decode( $chatgpt_schema ) === null && class_exists( 'WellWebJsonLd' ) ) {
        $tolerant = WellWebJsonLd::try_decode_json_public( $chatgpt_schema );
        if ( is_array( $tolerant ) ) {
          $schema_normalized = (string) wp_json_encode( $tolerant, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        }
      }
      ?>
      <input type="hidden" name="<?php echo esc_attr( $name );?>[chatgpt_schema]" id="wellweb-chatgpt-schema-field" value="<?php echo esc_attr($chatgpt_schema);?>"<?php if ( $schema_normalized !== '' ) : ?> data-normalized="<?php echo esc_attr( $schema_normalized ); ?>"<?php endif; ?> />

      <?php
      $invalid_schema_post_id = $object instanceof WP_Post ? $object->ID : ( $object instanceof WP_Term ? $object->term_id : 0 );

      // Note: the two schema-validation notices that used to render here
      // ("AI schema is malformed" transient + "Schema has N critical issue(s)"
      // validation meta) have moved DOWN into the JSON-LD card around the
      // AI Schema Generator block (see id="wellweb-schema-block" below) so
      // they sit with the schema they describe, not with the meta titles.
      // Dismiss + Clear-schema behaviour is unchanged; the JS handler at the
      // bottom of this file uses event delegation, so the new DOM location is
      // transparent.

      // GSC verdict card is now rendered inside #wellweb-schema-block (below)
      // so external Google verdicts and the in-plugin validator notices sit
      // next to the schema editor instead of stacking above the meta titles.
      // The render lives in wellweb_seo_render_gsc_verdict_card(); the call
      // site moved into the schema-block render path further down.
      ?>


      <?php
      // The head bar: what this box is, and how the page is doing.
      //
      // It replaced a two-item tab strip — "SEO Headers" and "Content Checker"
      // — which was two tabs for one box, and the second one hid the page's
      // score behind a click. The score is the thing worth seeing on open, so
      // it is in the bar; the checker's results expand underneath rather than
      // living on a tab of their own.
      // This editor renders for a post AND for a taxonomy term, so there is
      // no post id to assume — a term has no score, and asking for one with a
      // term id would read another post's meta by coincidence of numbering.
      $wwsh_post_id = ( $object instanceof WP_Post ) ? (int) $object->ID : 0;

      $wwsh_score = $wwsh_post_id ? get_post_meta( $wwsh_post_id, '_wellweb_seo_score', true ) : '';
      $wwsh_score = ( $wwsh_score === '' ) ? null : (int) $wwsh_score;
      $wwsh_tone  = $wwsh_score === null ? '' : ( $wwsh_score >= 75 ? 'good' : ( $wwsh_score >= 50 ? 'ok' : 'bad' ) );
      $wwsh_gaps  = 0;
      $wwsh_checks = $wwsh_post_id ? get_post_meta( $wwsh_post_id, '_wellweb_seo_checks', true ) : array();
      if ( is_array( $wwsh_checks ) && ! empty( $wwsh_checks['checks'] ) ) {
        foreach ( $wwsh_checks['checks'] as $wwsh_check ) {
          if ( ( $wwsh_check['status'] ?? 'present' ) !== 'present' ) { $wwsh_gaps++; }
        }
      }
      // ── The box's own facts, before any tab is opened ─────────────────
      // docs/design/12b–12d: six pills, each a dot and a word. They are
      // computed here rather than inside a tab because the whole point of the
      // strip is to answer "is anything wrong with this page" without opening
      // one. The image resolution below is the same order the front end uses,
      // hoisted out of the Social image field so the pill and the field cannot
      // disagree about which image the page shares with.
      // Determine which image to show in preview (priority: custom >
      // featured > content > site-wide brand fallback). The brand
      // fallback mirrors the front-end so the editor matches what
      // actually ships, instead of warning "No image found".
      $brand_social     = function_exists( 'wellweb_seo_default_social_image' ) ? wellweb_seo_default_social_image() : null;
      $brand_social_url = $brand_social ? $brand_social['url'] : '';
      $preview_image = $og_image ? $og_image : ( $featured_image_url ? $featured_image_url : ( $content_image_url ? $content_image_url : $brand_social_url ) );
      $is_using_featured = empty( $og_image ) && ! empty( $featured_image_url );
      $is_using_content = empty( $og_image ) && empty( $featured_image_url ) && ! empty( $content_image_url );
      $is_using_brand = empty( $og_image ) && empty( $featured_image_url ) && empty( $content_image_url ) && ! empty( $brand_social_url );

      $wwsh_title_shown = $title !== '' ? $title : $resolved_title_preview;
      $wwsh_desc_shown  = $description !== '' ? $description
        : ( ( $object instanceof WP_Post ) ? (string) $object->post_excerpt : '' );

      // Inside the budget is good, over it is a warning, and empty is neither:
      // nothing has been written yet, which is a state, not a fault.
      $wwsh_len_tone = function ( $len, $max ) {
        if ( $len === 0 )  { return ''; }
        if ( $len > $max ) { return 'warn'; }
        return 'success';
      };

      $wwsh_title_len = function_exists( 'mb_strlen' ) ? mb_strlen( $wwsh_title_shown ) : strlen( $wwsh_title_shown );
      $wwsh_desc_len  = function_exists( 'mb_strlen' ) ? mb_strlen( $wwsh_desc_shown )  : strlen( $wwsh_desc_shown );

      if ( ! empty( $og_image ) )   { $wwsh_img_word = __( 'custom', 'wellweb-seo' );        $wwsh_img_tone = 'success'; }
      elseif ( $is_using_featured ) { $wwsh_img_word = __( 'featured', 'wellweb-seo' );      $wwsh_img_tone = 'success'; }
      elseif ( $is_using_content )  { $wwsh_img_word = __( 'from content', 'wellweb-seo' );  $wwsh_img_tone = 'success'; }
      elseif ( $is_using_brand )    { $wwsh_img_word = __( 'brand default', 'wellweb-seo' ); $wwsh_img_tone = 'success'; }
      else                          { $wwsh_img_word = __( 'none', 'wellweb-seo' );          $wwsh_img_tone = 'warn'; }

      // The @type when there is one, so the pill says what the page claims to
      // be rather than only that it claims something.
      $wwsh_schema_type = '';
      if ( $chatgpt_schema !== '' ) {
        $wwsh_decoded = json_decode( $chatgpt_schema, true );
        if ( is_array( $wwsh_decoded ) ) {
          $wwsh_node = isset( $wwsh_decoded['@graph'][0] ) ? $wwsh_decoded['@graph'][0] : $wwsh_decoded;
          $wwsh_type = isset( $wwsh_node['@type'] ) ? $wwsh_node['@type'] : '';
          $wwsh_schema_type = is_array( $wwsh_type ) ? (string) reset( $wwsh_type ) : (string) $wwsh_type;
        }
      }
      $wwsh_schema_word = $wwsh_schema_type !== ''
        ? $wwsh_schema_type
        : ( $chatgpt_schema !== '' ? __( 'set', 'wellweb-seo' ) : __( 'automatic', 'wellweb-seo' ) );
      // Automatic schema is schema: it prints, so it is not a warning.
      $wwsh_schema_tone = 'success';

      // The redirect lives on the Advanced tab; while the box is
      // closed the pill is the only place it is visible at all.
      $wwsh_redirect      = ( $object instanceof WP_Post ) ? get_post_meta( $object->ID, 'wellweb-seo-redirect', true ) : null;
      $wwsh_redirect_on   = is_array( $wwsh_redirect ) && ! empty( $wwsh_redirect['code'] );
      $wwsh_redirect_word = $wwsh_redirect_on
        /* translators: %s: the HTTP status code, e.g. 301. */
        ? sprintf( __( 'on · %s', 'wellweb-seo' ), (string) $wwsh_redirect['code'] )
        : __( 'off', 'wellweb-seo' );

      $wwsh_subject = ( $object instanceof WP_Post )
        ? get_the_title( $object )
        : ( $object instanceof WP_Term ? $object->name : '' );

      $wwsh_title_tone = $wwsh_len_tone( $wwsh_title_len, 60 );
      $wwsh_desc_tone  = $wwsh_len_tone( $wwsh_desc_len, 160 );
      ?>

      <div class="wpds-metabox">

        <?php // ── Head ──────────────────────────────────────────────────── ?>
        <div class="wpds-metabox__head">
          <div class="wpds-metabox__title">
            <span class="wpds-mark" aria-hidden="true">W</span>
            <span class="wpds-bold wpds-fs-13"><?php esc_html_e( 'SEO', 'wellweb-seo' ); ?></span>
            <?php if ( $wwsh_subject !== '' ): ?>
              <span class="wpds-muted wpds-fs-12">· <?php echo esc_html( $wwsh_subject ); ?></span>
            <?php endif; ?>
          </div>
          <div class="wpds-metabox__actions">
            <?php if ( $wwsh_score !== null ): ?>
              <span class="wpds-score wpds-score--<?php echo esc_attr( $wwsh_tone ); ?>" title="<?php
                /* translators: %d: the page's SEO score out of 100. */
                echo esc_attr( sprintf( __( 'Page score %d/100', 'wellweb-seo' ), $wwsh_score ) );
              ?>"><?php echo esc_html( $wwsh_score ); ?></span>
            <?php endif; ?>
            <?php
            /** This action is documented in includes/hooks.php */
            do_action( 'wellweb_seo_metabox_head_actions', $object, $wwsh_score );
            ?>
            <?php
            // Collapses the box. WordPress keys a postbox's collapsed state on
            // a class, so this toggles the same one the native header would
            // have — that header is hidden, because this box draws its own.
            ?>
            <button type="button" class="wpds-icon-btn wpds-icon-btn--sm wpds-metabox__toggle"
                    aria-expanded="true" aria-controls="wellweb-seo-panels"
                    aria-label="<?php esc_attr_e( 'Collapse the SEO box', 'wellweb-seo' ); ?>">
              <svg class="wpds-chevron" xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24"
                   fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="6 15 12 9 18 15"/>
              </svg>
            </button>
          </div>
        </div>

        <?php // ── The six facts ─────────────────────────────────────────── ?>
        <div class="wpds-mb-summary" id="wellweb-seo-summary">
          <span class="wpds-mb-summary__item">
            <span class="wpds-dot<?php echo $wwsh_title_tone ? ' wpds-dot--' . esc_attr( $wwsh_title_tone ) : ''; ?>" data-summary-dot="wellweb-seo-title"></span>
            <?php esc_html_e( 'Title', 'wellweb-seo' ); ?>
            <span data-summary-count="wellweb-seo-title"><?php echo esc_html( $wwsh_title_len . '/60' ); ?></span>
          </span>
          <span class="wpds-mb-summary__item">
            <span class="wpds-dot<?php echo $wwsh_desc_tone ? ' wpds-dot--' . esc_attr( $wwsh_desc_tone ) : ''; ?>" data-summary-dot="wellweb-seo-description"></span>
            <?php esc_html_e( 'Description', 'wellweb-seo' ); ?>
            <span data-summary-count="wellweb-seo-description"><?php echo esc_html( $wwsh_desc_len . '/160' ); ?></span>
          </span>
          <span class="wpds-mb-summary__item">
            <span class="wpds-dot wpds-dot--<?php echo esc_attr( $wwsh_img_tone ); ?>"></span>
            <?php esc_html_e( 'Social image', 'wellweb-seo' ); ?> · <?php echo esc_html( $wwsh_img_word ); ?>
          </span>
          <span class="wpds-mb-summary__item">
            <span class="wpds-dot wpds-dot--<?php echo esc_attr( $wwsh_schema_tone ); ?>"></span>
            <?php esc_html_e( 'Schema', 'wellweb-seo' ); ?> · <?php echo esc_html( $wwsh_schema_word ); ?>
          </span>
          <?php
          /** This action is documented in includes/hooks.php */
          do_action( 'wellweb_seo_metabox_summary_items', $object );
          ?>
          <span class="wpds-mb-summary__item">
            <span class="wpds-dot<?php echo $wwsh_redirect_on ? ' wpds-dot--warn' : ''; ?>"></span>
            <?php esc_html_e( 'Redirect', 'wellweb-seo' ); ?> · <?php echo esc_html( $wwsh_redirect_word ); ?>
          </span>
        </div>

        <?php
        // ── What needs fixing ──────────────────────────────────────────
        // Directly under the head, because that is where the button that
        // opens it lives. It used to render after the whole box, so on a
        // long page the panel opened somewhere below the fold and the
        // button appeared to do nothing at all.
        ?>
      <?php
      /** This action is documented in includes/hooks.php */
      do_action( 'wellweb_seo_metabox_before_tabs', $object );
      ?>

        <?php // ── Tabs ──────────────────────────────────────────────────── ?>
        <div class="wpds-metabox__tabs" role="tablist" id="wellweb-seo-tabs">
          <button type="button" class="wpds-metabox__tab wpds-metabox__tab--on" role="tab"
                  aria-selected="true" aria-controls="wellweb-seo-panel-search" data-tab="wellweb-seo-panel-search">
            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/>
              <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>
            </svg>
            <?php esc_html_e( 'Search &amp; social', 'wellweb-seo' ); ?>
          </button>
          <button type="button" class="wpds-metabox__tab" role="tab"
                  aria-selected="false" aria-controls="wellweb-seo-panel-schema" data-tab="wellweb-seo-panel-schema">
            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>
            </svg>
            <?php esc_html_e( 'Schema', 'wellweb-seo' ); ?>
            <span class="wpds-badge wpds-badge--<?php echo esc_attr( $wwsh_schema_tone ); ?>"><?php echo esc_html( $wwsh_schema_word ); ?></span>
          </button>
          <button type="button" class="wpds-metabox__tab" role="tab"
                  aria-selected="false" aria-controls="wellweb-seo-panel-advanced" data-tab="wellweb-seo-panel-advanced">
            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="12" cy="12" r="3"/>
              <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
            </svg>
            <?php esc_html_e( 'Advanced', 'wellweb-seo' ); ?>
          </button>
        </div>

        <div id="wellweb-seo-panels">

        <?php // ── Tab 1 · Search & social ───────────────────────────────── ?>
        <div class="wpds-metabox__body" id="wellweb-seo-panel-search" role="tabpanel">
          <div class="wpds-metabox__split">
            <div class="wpds-metabox__fields">

              <div class="wpds-field">
                <div class="wpds-field-head">
                  <label class="wpds-field__label" for="wellweb-seo-title"><?php esc_html_e( 'Title', 'wellweb-seo' ); ?></label>
                  <span class="wpds-field-head__count wpds-count" data-count-for="wellweb-seo-title" data-count-max="60"></span>
                  <span class="wpds-hint-tip" title="<?php
                    echo esc_attr(
                      ( $resolved_title_preview !== ''
                        /* translators: %s: the title the formula resolves to. */
                        ? sprintf( __( 'When left empty, your title formula gives: %s', 'wellweb-seo' ), $resolved_title_preview )
                        /* translators: %s: the title used when no formula applies. */
                        : sprintf( __( 'Empty → defaults to: %s', 'wellweb-seo' ), $title_fallback ) )
                      . ' ' . __( 'Also used for og:title and twitter:title unless explicitly overridden.', 'wellweb-seo' )
                    ); ?>">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                      <circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                    </svg>
                  </span>
                  <a class="wpds-fs-11 wpds-muted" href="<?php echo esc_url( admin_url( 'admin.php?page=wellweb-seo-templates' ) ); ?>"><?php esc_html_e( 'Edit formulas', 'wellweb-seo' ); ?></a>
                  <?php
                  /** This action is documented in includes/hooks.php */
                  do_action( 'wellweb_seo_metabox_field_actions', 'title', $object );
                  ?>
                </div>
            <div class="wwsh-field-input">
              <div class="ww-ai-field-wrapper">
                <input type="text" name="<?php echo esc_attr( $name );?>[title]" id="wellweb-seo-title" value="<?php echo esc_attr( $title );?>" placeholder="<?php echo esc_attr( $resolved_title_preview ?: $title_fallback );?>" />
                <?php
                /** This action is documented in includes/hooks.php */
                do_action( 'wellweb_seo_metabox_field_after_input', 'title', $object );
                ?>
              </div>
              <p class="description">
                <?php if ( $resolved_title_preview !== '' ): ?>
                  <?php esc_html_e('When left empty, your title formula gives', 'wellweb-seo');?>:
                  <code><?php echo esc_html( $resolved_title_preview );?></code>
                  · <a href="<?php echo esc_url( admin_url('admin.php?page=wellweb-seo-templates') );?>"><?php esc_html_e('Edit formulas', 'wellweb-seo');?></a>
                <?php else: ?>
                  <?php esc_html_e('Empty → defaults to', 'wellweb-seo');?>:
                  <code><?php echo esc_html( $title_fallback );?></code>
                  · <a href="<?php echo esc_url( admin_url('admin.php?page=wellweb-seo-templates') );?>"><?php esc_html_e('Configure formula', 'wellweb-seo');?></a>
                <?php endif; ?>
                <br />
                <?php esc_html_e('Also used for og:title and twitter:title unless explicitly overridden.', 'wellweb-seo');?>
              </p>
            </div>
                <div class="wpds-char-bar"><div class="wpds-char-bar__fill" data-bar-for="wellweb-seo-title" data-bar-max="60"></div></div>
              </div>

              <div class="wpds-field">
                <div class="wpds-field-head">
                  <label class="wpds-field__label" for="wellweb-seo-description"><?php esc_html_e( 'Description', 'wellweb-seo' ); ?></label>
                  <span class="wpds-field-head__count wpds-count" data-count-for="wellweb-seo-description" data-count-max="160"></span>
                  <span class="wpds-hint-tip" title="<?php esc_attr_e( 'Empty → the post excerpt. Also used for og:description and twitter:description.', 'wellweb-seo' ); ?>">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                      <circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                    </svg>
                  </span>
                  <?php
                  /** This action is documented in includes/hooks.php */
                  do_action( 'wellweb_seo_metabox_field_actions', 'description', $object );
                  ?>
                </div>
            <div class="wwsh-field-input">
              <div class="ww-ai-field-wrapper">
                <textarea name="<?php echo esc_attr( $name );?>[description]" id="wellweb-seo-description" placeholder="<?php echo esc_attr( $description_fallback );?>"><?php echo esc_textarea( $description );?></textarea>
                <?php
                /** This action is documented in includes/hooks.php */
                do_action( 'wellweb_seo_metabox_field_after_input', 'description', $object );
                ?>
              </div>
              <p class="description">
                <?php esc_html_e('If left empty, it defaults to the post excerpt (or an auto-generated excerpt from content). This value is also used for og:description and twitter:description unless explicitly set.', 'wellweb-seo');?>
              </p>
            </div>
                <div class="wpds-char-bar"><div class="wpds-char-bar__fill" data-bar-for="wellweb-seo-description" data-bar-max="160"></div></div>
              </div>

              <?php // ── Social image: one row, the controls behind a fold ── ?>
              <div class="wpds-field">
                <div class="wpds-field-head">
                  <span class="wpds-field__label"><?php esc_html_e( 'Social image', 'wellweb-seo' ); ?></span>
                  <span class="wpds-muted wpds-fs-11">og:image · twitter:image</span>
                </div>

                <?php if ( $preview_image ) : ?>
                  <div class="wpds-og-compact" id="wellweb-og-image-preview">
                    <img src="<?php echo esc_url( $preview_image ); ?>" alt="" class="wpds-og-compact__thumb" />
                    <div class="wpds-og-compact__body">
                      <div class="wpds-cluster wpds-cluster--tight">
                        <span class="wpds-bold wpds-fs-13"><?php
                          if ( ! empty( $og_image ) )   { esc_html_e( 'Custom image', 'wellweb-seo' ); }
                          elseif ( $is_using_featured ) { esc_html_e( 'Featured image', 'wellweb-seo' ); }
                          elseif ( $is_using_content )  { esc_html_e( 'First image in the content', 'wellweb-seo' ); }
                          else                          { esc_html_e( 'Brand default', 'wellweb-seo' ); }
                        ?></span>
                        <?php if ( empty( $og_image ) ) : ?>
                          <span class="wpds-badge wpds-badge--ghost"><?php esc_html_e( 'auto', 'wellweb-seo' ); ?></span>
                        <?php endif; ?>
                      </div>
                      <div class="wpds-muted wpds-fs-12">
                        <?php
                        $wwsh_dims = ( $og_image_width && $og_image_height )
                          ? $og_image_width . ' × ' . $og_image_height
                          : ( ( $featured_image_width && $featured_image_height ) ? $featured_image_width . ' × ' . $featured_image_height : '' );
                        if ( $wwsh_dims !== '' ) { echo esc_html( $wwsh_dims ) . ' · '; }
                        ?>
                        <span class="wpds-mono"><?php echo esc_html( $twitter_card ? $twitter_card : 'summary_large_image' ); ?></span>
                      </div>
                    </div>
                    <button type="button" class="wpds-btn wpds-btn--secondary wpds-btn--sm wellweb-og-details-toggle"><?php esc_html_e( 'Change', 'wellweb-seo' ); ?></button>
                  </div>
                <?php elseif ( $object instanceof WP_Post ) : ?>
                  <?php
                  echo wp_kses_post( wellweb_seo_notice_html(
                    'warn',
                    esc_html__( 'Add a featured image, put one in the content, or choose one below.', 'wellweb-seo' ),
                    __( 'No image to share with.', 'wellweb-seo' )
                  ) );
                  ?>
                <?php endif; ?>

                <button type="button" class="wpds-disclosure wpds-mt-2 wellweb-og-details-toggle"
                        aria-expanded="false" aria-controls="wellweb-og-details">
                  <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none"
                       stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="9 6 15 12 9 18"/>
                  </svg>
                  <?php esc_html_e( 'Image details', 'wellweb-seo' ); ?>
                </button>
                <div class="wpds-mt-2" id="wellweb-og-details" hidden>
              <?php
              // Determine fallback URL for placeholder (featured > content)
              $fallback_url = $featured_image_url ? $featured_image_url : $content_image_url;
              $fallback_width = $featured_image_url ? $featured_image_width : $content_image_width;
              $fallback_height = $featured_image_url ? $featured_image_height : $content_image_height;
              ?>
              <div class="wwsh-image-picker">
                <input
                  type="url"
                  class="regular-text"
                  id="wellweb-og-image-url"
                  name="<?php echo esc_attr( $name );?>[og:image]"
                  value="<?php echo esc_attr( $og_image );?>"
                  placeholder="<?php echo $fallback_url ? esc_attr( $fallback_url ) : esc_attr__('Image URL', 'wellweb-seo'); ?>"
                  data-featured-url="<?php echo esc_attr( $featured_image_url ); ?>"
                  data-featured-width="<?php echo esc_attr( $featured_image_width ); ?>"
                  data-featured-height="<?php echo esc_attr( $featured_image_height ); ?>"
                  data-content-url="<?php echo esc_attr( $content_image_url ); ?>"
                  data-content-width="<?php echo esc_attr( $content_image_width ); ?>"
                  data-content-height="<?php echo esc_attr( $content_image_height ); ?>" />

                <input type="hidden" name="<?php echo esc_attr( $name );?>[og:image:id]" value="<?php echo esc_attr( $og_image_id );?>" />

                <a href="#select" id="wellweb-og-image-select" class="wpds-btn wpds-btn--secondary wpds-btn--sm">
                  <?php esc_html_e( 'Select image', 'wellweb-seo' );?>
                </a>

                <a href="#remove" id="wellweb-og-image-remove" class="wpds-btn wpds-btn--ghost wpds-btn--sm" <?php if ( empty( $og_image ) ) { echo 'hidden'; } ?>>
                  <?php esc_html_e( 'Remove', 'wellweb-seo' );?>
                </a>
              </div>

              <div class="ww-pt-1 wpds-cluster wpds-mt-3">
                <div class="ww-col">
                  <label class="ww-field wpds-gap-3">
                    <span>og:image:width</span>
                    <input type="number" min="0" step="1" id="wellweb-og-image-width" name="<?php echo esc_attr( $name );?>[og:image:width]" value="<?php echo esc_attr( $og_image_width );?>" placeholder="<?php echo esc_attr( $fallback_width ); ?>" />
                  </label>
                </div>
                <div class="ww-col">
                  <label class="ww-field wpds-gap-3">
                    <span>og:image:height</span>
                    <input type="number" min="0" step="1" id="wellweb-og-image-height" name="<?php echo esc_attr( $name );?>[og:image:height]" value="<?php echo esc_attr( $og_image_height );?>" placeholder="<?php echo esc_attr( $fallback_height ); ?>" />
                  </label>
                </div>
                <div class="ww-col">
                  <label class="ww-field wpds-gap-3">
                  <span>twitter:card</span>
                  <select name="<?php echo esc_attr( $name );?>[twitter:card]">
                    <?php
                      $tc_options = array('summary','summary_large_image','app','player');
                      $tc_value   = $twitter_card ? $twitter_card : 'summary_large_image';
                      foreach( $tc_options as $opt ){
                        echo '<option value="' . esc_attr($opt) . '"' . selected( $tc_value, $opt, false ) . '>' . esc_html($opt) . '</option>';
                      }
                    ?>
                  </select>
                  </label>
                </div>
              </div>

              <p class="description">
                <?php esc_html_e('Selecting an image will also populate og:image:alt and twitter:image:alt from the media library alt text.', 'wellweb-seo');?>
              </p>
                </div>
              </div>

            </div>

            <?php // ── The preview column ────────────────────────────────── ?>
            <?php
            // ── Previews ──────────────────────────────────────────────────
            // What the two things being written for will actually show. Both
            // update live from the inputs, because the point of a preview is
            // to see the truncation before it ships, not after Google does it.
            $wwsh_home  = wp_parse_url( home_url(), PHP_URL_HOST );
            $wwsh_path  = ( $object instanceof WP_Post ) ? (string) wp_parse_url( get_permalink( $object->ID ), PHP_URL_PATH ) : '/';
            $wwsh_shown = $title !== '' ? $title : $resolved_title_preview;
            $wwsh_desc  = $description !== '' ? $description : ( ( $object instanceof WP_Post ) ? (string) $object->post_excerpt : '' );
            // The breadcrumb Google draws, not the raw path: host › segment.
            $wwsh_crumb = $wwsh_home . str_replace( '/', ' › ', rtrim( (string) $wwsh_path, '/' ) );
            ?>
            <aside class="wpds-metabox__preview">
              <div class="wpds-cluster wpds-cluster--between wpds-mb-2">
                <span class="wpds-muted wpds-fs-11 wpds-bold"><?php esc_html_e( 'PREVIEW', 'wellweb-seo' ); ?></span>
                <?php
                // One preview at a time. Both used to render stacked, under a
                // "Preview" disclosure inside a column already labelled
                // Preview — three headings for two cards.
                ?>
                <div class="wpds-seg wpds-seg--sm" id="wellweb-preview-switch" role="tablist">
                  <button type="button" class="wpds-seg__opt wpds-seg__opt--active" role="tab"
                          aria-selected="true" data-preview="wellweb-preview-google"><?php esc_html_e( 'Google', 'wellweb-seo' ); ?></button>
                  <button type="button" class="wpds-seg__opt" role="tab"
                          aria-selected="false" data-preview="wellweb-preview-social"><?php esc_html_e( 'Shared link', 'wellweb-seo' ); ?></button>
                </div>
              </div>

              <div id="wellweb-preview-google" role="tabpanel">
                <div class="wpds-serp">
                  <div class="wpds-serp__site">
                    <span class="wpds-serp__favicon" aria-hidden="true"></span>
                    <span>
                      <?php echo esc_html( get_bloginfo( 'name' ) ); ?><br />
                      <span class="wpds-serp__crumb"><?php echo esc_html( $wwsh_crumb ); ?></span>
                    </span>
                  </div>
                  <div class="wpds-serp__title" id="wellweb-serp-title"><?php echo esc_html( $wwsh_shown ); ?></div>
                  <div class="wpds-serp__desc" id="wellweb-serp-snippet"><?php echo esc_html( $wwsh_desc ); ?></div>
                </div>
              </div>

              <div id="wellweb-preview-social" role="tabpanel" hidden>
                <div class="wpds-og-card">
                  <?php
                  $wwsh_social = $og_image !== '' ? $og_image : ( $featured_image_url ? $featured_image_url : $preview_image );
                  if ( $wwsh_social ):
                  ?>
                    <img class="wpds-og-card__img" id="wellweb-social-img" src="<?php echo esc_url( $wwsh_social ); ?>" alt="" />
                  <?php else: ?>
                    <div class="wpds-og-card__img" id="wellweb-social-img"></div>
                  <?php endif; ?>
                  <div class="wpds-og-card__meta">
                    <div class="wpds-muted wpds-fs-11"><?php echo esc_html( strtoupper( (string) $wwsh_home ) ); ?></div>
                    <div class="wpds-bold wpds-fs-13" id="wellweb-social-title"><?php echo esc_html( $wwsh_shown ); ?></div>
                  </div>
                </div>
              </div>
            </aside>
          </div>
        </div>

        <?php // ── Tab 2 · Schema ────────────────────────────────────────── ?>
        <div class="wpds-metabox__body" id="wellweb-seo-panel-schema" role="tabpanel" hidden>
        <div class="wwsh-row" id="wellweb-schema-block">
          <div class="wwsh-col wpds-flex-col">

            <?php
            // ── Drift toast — one-shot post-save notice ──────────────────
            // Save just edited the schema while a GSC verdict was on file
            // for the previous version. The verdict card below also shows a
            // "Schema changed since" pill, but the toast catches users while
            // they're still in schema-edit headspace. Read + delete: a
            // single render consumes it, then it's gone unless they edit
            // again. The Re-inspect button has its own handler that clears
            // the transient too in case the user clicks it before the toast
            // has rendered (race-safe).
            if ( $invalid_schema_post_id ) {
              $drift_toast_key = 'wellweb_seo_gsc_drift_just_appeared_' . (int) $invalid_schema_post_id;
              $drift_toast     = get_transient( $drift_toast_key );
              if ( $drift_toast ) {
                $prev_verdict = isset( $drift_toast['previous_verdict'] ) ? (string) $drift_toast['previous_verdict'] : '';
                delete_transient( $drift_toast_key );
                ?>
                <div class="wpds wpds-mb-2">
                  <div class="wpds-notice wpds-notice--info wellweb-seo-dismissible-notice">
                    <div class="wpds-grow">
                      <span class="wpds-notice__title"><?php esc_html_e( 'Schema changed — Google Search Console verdict is now out of date.', 'wellweb-seo' );?></span>
                      <?php
                      if ( $prev_verdict !== '' ) {
                        printf(
                          /* translators: %s: previous verdict (PASS/WARN/FAIL) */
                          esc_html__( 'Previous verdict: %s. Re-inspect to refresh the freshness check.', 'wellweb-seo' ),
                          esc_html( $prev_verdict )
                        );
                      } else {
                        esc_html_e( 'Re-inspect to refresh the freshness check.', 'wellweb-seo' );
                      }
                      ?>
                    </div>
                    <button type="button" class="wpds-icon-btn" onclick="this.closest('.wpds-notice').remove();" aria-label="<?php esc_attr_e( 'Dismiss this notice', 'wellweb-seo' );?>" title="<?php esc_attr_e( 'Dismiss', 'wellweb-seo' );?>">
                      <?php echo wellweb_seo_icon( 'cross', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
                    </button>
                  </div>
                </div>
                <?php
              }
            }
            ?>

            <?php
            // ── Schema ────────────────────────────────────────────────────
            // One line, then everything else behind it.
            //
            // What was here: a Google verdict card, a stack of validator
            // notices, a local-recommendations card, a suggestions card and
            // an AI Schema Generator card — five bordered boxes about one
            // JSON-LD blob, which is most of why this metabox felt like a
            // form to survive rather than a field to fill in.
            //
            // The line answers the only question an author has ("is my schema
            // all right?") and the disclosure holds the answer to the next one
            // ("what exactly is wrong?"). A `<details>` rather than a rewrite
            // on purpose: every element in there is bound by name from
            // metabox-schema-editor.js — the generate button, the model and type
            // selectors, the result and error panes, the GSC paste box — and
            // collapsing keeps them all in the DOM, where that JS can still
            // find them. Re-threading eleven selectors blind is how a working
            // schema editor becomes a silent one.
            $wwsh_schema_line = wellweb_seo_schema_status_line( $object, $chatgpt_schema );
            ?>
            <details class="wellweb-schema-details" <?php echo $wwsh_schema_line['open'] ? 'open' : ''; ?>>
              <summary class="wpds-schema-line">
                <span class="wpds-schema-line__body">
                  <strong><?php esc_html_e( 'Schema', 'wellweb-seo' ); ?></strong>
                  <?php if ( $wwsh_schema_line['type'] !== '' ): ?>
                    <span class="wpds-muted">· <?php echo esc_html( $wwsh_schema_line['type'] ); ?></span>
                  <?php endif; ?>
                  <span class="wpds-schema-line__status wpds-schema-line__status--<?php echo esc_attr( $wwsh_schema_line['tone'] ); ?>">
                    <?php echo esc_html( $wwsh_schema_line['status'] ); ?>
                  </span>
                </span>
                <?php
                // "details" alone reads as a label, not a control. A chevron
                // that turns on open says the row does something, which is the
                // same affordance the box uses everywhere else.
                ?>
                <span class="wpds-schema-line__more">
                  <span class="wpds-muted wpds-fs-12"><?php esc_html_e( 'details', 'wellweb-seo' ); ?></span>
                  <span class="wpds-schema-line__chevron" aria-hidden="true"><?php
                    echo wellweb_seo_icon( 'chevron', 12 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
                  ?></span>
                </span>
              </summary>
              <div class="wpds-mt-3">

            <?php
            // ── The graph, as blocks ──────────────────────────────────────
            // A raw JSON textarea is correct and not a tool anybody enjoys.
            // assets/js/schema-blocks.js reads the hidden field above and
            // renders each @graph node as a collapsible, removable block,
            // suggests blocks the page is missing (a Person for an
            // Organization, a Review for a Product, an FAQPage where the
            // content asks questions), and keeps raw JSON behind a toggle.
            // Server-side it is one container: everything else is data the
            // page already carries.
            ?>
            <div id="wellweb-schema-blocks" class="wpds"
                 data-post-id="<?php echo $object instanceof WP_Post ? (int) $object->ID : 0; ?>"></div>

            <?php
            // ── Google Search Console verdict ─────────────────────────────
            // Lives at the top of the schema block so external (Google) and
            // internal (plugin) schema validation surfaces sit together with
            // the editor. PASS state collapses to a one-line strip; other
            // states keep the full card. Render lives in
            // wellweb_seo_render_gsc_verdict_card() above so the metabox
            // callback stays a layout file, not a state machine.
            wellweb_seo_render_gsc_verdict_card( $object, $invalid_schema_post_id, $chatgpt_schema );
            ?>

            <?php
            // ── Schema validation notices ─────────────────────────────────
            // These live with the JSON-LD schema, not with the meta titles
            // above. Per-schema-hash dismiss: storing md5(current
            // chatgpt_schema) on the post means BOTH notices stay
            // suppressed for that exact saved state, even if the front-end
            // render keeps re-setting the transient or save_post keeps
            // re-setting the validation meta. Saving a different schema
            // (still broken or not) changes the hash, so the notices
            // re-appear automatically — no permanent silencing of a real
            // problem.
            $schema_hash_now   = md5( (string) $chatgpt_schema );
            $dismissed_hash    = $invalid_schema_post_id ? (string) get_post_meta( $invalid_schema_post_id, '_wellweb_seo_notice_dismissed_schema_hash', true ) : '';
            $notices_dismissed = ( $dismissed_hash !== '' && $dismissed_hash === $schema_hash_now );

            // GSC authoritative + PASS → collapse Tier B (Google-covered)
            // local notices behind a disclosure with an "advisory" framing.
            // Tier A (parser-blocking) and Tier C (no GSC analogue) keep
            // their prominent placement regardless of verdict. See
            // docs/plans/gsc-authoritative-validator-ui.md for the matrix.
            $gsc_auth_for_panel = ( $invalid_schema_post_id && function_exists( 'wellweb_seo_gsc_verdict_authority' ) )
              ? wellweb_seo_gsc_verdict_authority( $invalid_schema_post_id )
              : 'unavailable';
            $gsc_state_for_panel = ( $invalid_schema_post_id && function_exists( 'wellweb_seo_gsc_get_post_state' ) )
              ? wellweb_seo_gsc_get_post_state( $invalid_schema_post_id )
              : null;
            $gsc_authoritative_pass = (
              $gsc_auth_for_panel === WELLWEB_SEO_GSC_AUTHORITY_AUTHORITATIVE
              && $gsc_state_for_panel
              && $gsc_state_for_panel['verdict'] === 'PASS'
              && empty( $gsc_state_for_panel['issues'] )
            );

            if ( $invalid_schema_post_id && ! $notices_dismissed && ( $invalid_source = get_transient( 'wellweb_seo_invalid_schema_' . $invalid_schema_post_id ) ) ): ?>
              <div class="wpds">
                <div class="wpds-notice wpds-notice--warn wellweb-seo-dismissible-notice" data-dismiss-kind="transient" data-post-id="<?php echo (int) $invalid_schema_post_id; ?>">
                  <div class="wpds-grow">
                    <span class="wpds-notice__title"><?php esc_html_e( 'The saved schema for this post is malformed and was skipped.', 'wellweb-seo' );?></span>
                    <?php esc_html_e( 'Fix it so it appears in your JSON-LD.', 'wellweb-seo' );?>
                    <em>(<?php echo esc_html( $invalid_source );?>)</em>
                  </div>
                  <button type="button" class="wellweb-seo-dismiss-notice wpds-icon-btn" aria-label="<?php esc_attr_e( 'Dismiss this notice', 'wellweb-seo' );?>" title="<?php esc_attr_e( 'Dismiss', 'wellweb-seo' );?>">
                    <?php echo wellweb_seo_icon( 'cross', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
                  </button>
                </div>
              </div>
            <?php endif; ?>

            <?php
            // The site prints its own Organization and WebSite; a node in this
            // page's schema with the same @id is merged into them, and where
            // the two disagree the site's value is printed. Say which.
            $overruled = ( $chatgpt_schema !== '' && class_exists( 'WellWebJsonLd' ) )
              ? WellWebJsonLd::overruled_properties( $chatgpt_schema )
              : array();
            if ( $overruled ) :
              ?>
              <div class="wpds wpds-mb-2">
                <div class="wpds-notice wpds-notice--info">
                  <div class="wpds-grow">
                    <span class="wpds-notice__title"><?php esc_html_e( 'Some of this schema is replaced by your Brand settings.', 'wellweb-seo' ); ?></span>
                    <?php
                    printf(
                      /* translators: %s: comma-separated property names, e.g. "Organization.name, WebSite.name". */
                      esc_html__( 'These properties print with the value from Settings → Brand, not the one here: %s. Properties the Brand settings do not set are kept.', 'wellweb-seo' ),
                      '<code>' . esc_html( implode( ', ', $overruled ) ) . '</code>'
                    );
                    ?>
                  </div>
                </div>
              </div>
            <?php endif; ?>

            <?php
            if ( $invalid_schema_post_id && ! $notices_dismissed && function_exists( 'wellweb_seo_get_validation_issues' ) ) {
              $validation = wellweb_seo_get_validation_issues( $invalid_schema_post_id );
              if ( $validation && ( ! empty( $validation['errors'] ) || ! empty( $validation['warnings'] ) ) ):
                // Partition errors+warnings by GSC tier when the verdict is
                // authoritative + PASS. Tier B items still need to be
                // accessible (the user might want to investigate even when
                // Google's happy), so they go inside a closed disclosure
                // rather than being dropped. Tier A + Tier C stay in the
                // loud notice.
                $combined_issues = array_merge(
                  is_array( $validation['errors'] ) ? $validation['errors'] : array(),
                  is_array( $validation['warnings'] ) ? $validation['warnings'] : array()
                );
                if ( $gsc_authoritative_pass && function_exists( 'wellweb_seo_partition_issues_by_gsc_tier' ) ) {
                  $partition         = wellweb_seo_partition_issues_by_gsc_tier( $combined_issues );
                  $loud_issues       = $partition['always'];
                  $advisory_issues   = $partition['suppressible'];
                } else {
                  $loud_issues       = $combined_issues;
                  $advisory_issues   = array();
                }
                // Errors / warnings split is rendered inside the loud notice
                // for the same look-and-feel as before; we re-derive it from
                // the partitioned list so the count badges match what users
                // see in the bullet list.
                $loud_errors   = array_values( array_filter( $loud_issues, function ( $i ) { return isset( $i['severity'] ) && $i['severity'] === 'critical'; } ) );
                $loud_warnings = array_values( array_filter( $loud_issues, function ( $i ) { return ! isset( $i['severity'] ) || $i['severity'] !== 'critical'; } ) );
                $has_json_invalid = false;
                foreach ( $loud_errors as $iss ) {
                  if ( ! empty( $iss['code'] ) && $iss['code'] === 'JSON_INVALID' ) { $has_json_invalid = true; break; }
                }
              ?>
                <?php if ( ! empty( $loud_issues ) ): ?>
                <div class="wpds wpds-mb-2">
                  <div class="wpds-notice <?php echo ! empty( $loud_errors ) ? 'wpds-notice--error' : 'wpds-notice--warn'; ?> wellweb-seo-dismissible-notice" data-dismiss-kind="validation" data-post-id="<?php echo (int) $invalid_schema_post_id; ?>">
                    <div class="wpds-grow">
                      <div class="wpds-notice__title">
                        <?php
                        if ( ! empty( $loud_errors ) ) {
                          /* translators: %d: number of critical schema issues. */
                          printf( esc_html__( 'Schema has %d critical issue(s) — Google may reject the rich result', 'wellweb-seo' ), count( $loud_errors ) );
                        } else {
                          /* translators: %d: number of schema warnings. */
                          printf( esc_html__( '%d schema warning(s)', 'wellweb-seo' ), count( $loud_warnings ) );
                        }
                        ?>
                      </div>
                      <ul class="wellweb-sublist wpds-mt-1 wpds-fs-12">
                        <?php foreach ( $loud_errors as $iss ): ?>
                          <li><strong>[<?php echo esc_html( $iss['code'] ); ?>]</strong> <?php echo esc_html( $iss['message'] ); ?></li>
                        <?php endforeach; ?>
                        <?php foreach ( $loud_warnings as $iss ): ?>
                          <li><em>[<?php echo esc_html( $iss['code'] ); ?>]</em> <?php echo esc_html( $iss['message'] ); ?></li>
                        <?php endforeach; ?>
                      </ul>
                      <?php if ( $has_json_invalid ): ?>
                        <p class="wpds-cluster wpds-mt-2 wpds-fs-12">
                          <button type="button" class="wpds-btn wpds-btn--ai wpds-btn--sm wellweb-seo-review-fix" data-post-id="<?php echo (int) $invalid_schema_post_id; ?>">
                            <?php echo wellweb_seo_icon( 'sparkle', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
                            <?php esc_html_e( 'Review suggested fix', 'wellweb-seo' );?>
                          </button>
                          <button type="button" class="wpds-btn wpds-btn--danger wpds-btn--sm wellweb-seo-clear-schema" data-post-id="<?php echo (int) $invalid_schema_post_id; ?>">
                            <?php echo wellweb_seo_icon( 'trash', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
                            <?php esc_html_e( 'Clear malformed schema', 'wellweb-seo' );?>
                          </button>
                          <span class="wpds-muted wpds-fs-11"><?php esc_html_e( 'Review attempts an automatic repair. Clear removes the schema entirely.', 'wellweb-seo' );?></span>
                        </p>
                      <?php endif; ?>
                    </div>
                    <button type="button" class="wellweb-seo-dismiss-notice wpds-icon-btn" aria-label="<?php esc_attr_e( 'Dismiss this notice', 'wellweb-seo' );?>" title="<?php esc_attr_e( 'Dismiss', 'wellweb-seo' );?>">
                      <?php echo wellweb_seo_icon( 'cross', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
                    </button>
                  </div>
                </div>
                <?php endif; ?>

                <?php if ( ! empty( $advisory_issues ) ): ?>
                  <!-- Tier B local checks the GSC PASS supersedes. Closed by
                       default so the loud surface stays the GSC verdict, but
                       expandable for users who want to see what the plugin
                       still flags. -->
                  <div class="wpds wpds-mb-2">
                    <details class="wpds-card">
                      <summary class="wpds-card__head">
                        <span class="wpds-text-success" aria-hidden="true"><?php echo wellweb_seo_icon( 'check', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
                        <span class="wpds-card__title"><?php esc_html_e( 'Local recommendations', 'wellweb-seo' );?></span>
                        <span class="wpds-card__sub">
                          <?php printf(
                            /* translators: %d: number of advisory items. */
                            esc_html__( '%d items · Google rates this PASS — these are advisory', 'wellweb-seo' ),
                            count( $advisory_issues )
                          );?>
                        </span>
                      </summary>
                      <div class="wpds-card__body">
                        <ul class="wellweb-sublist wpds-m-0 wpds-fs-12">
                          <?php foreach ( $advisory_issues as $iss ): ?>
                            <li><em>[<?php echo esc_html( $iss['code'] ); ?>]</em> <?php echo esc_html( $iss['message'] ); ?></li>
                          <?php endforeach; ?>
                        </ul>
                      </div>
                    </details>
                  </div>
                <?php endif; ?>
              <?php endif;
            }
            ?>

            <?php
            // ── Compact suggestions list — Level 3 warnings + Level 4 info
            // nudges (no errors; those live in the red notice above). Renders
            // a stacked list of advisories with an optional "Apply suggestion"
            // button per item. The validation meta is whatever the last save_
            // post / bulk-queue run persisted — Step 8 keeps both Level 3
            // warnings and Level 4 info around in the meta so this list has
            // something to show.
            $sugg_validation = $invalid_schema_post_id && function_exists( 'wellweb_seo_get_validation_issues' )
              ? wellweb_seo_get_validation_issues( $invalid_schema_post_id )
              : null;
            $sugg_warnings = ( is_array( $sugg_validation ) && ! empty( $sugg_validation['warnings'] ) ) ? $sugg_validation['warnings'] : array();
            $sugg_info     = ( is_array( $sugg_validation ) && ! empty( $sugg_validation['info'] ) )     ? $sugg_validation['info']     : array();
            if ( ! $notices_dismissed && ( ! empty( $sugg_warnings ) || ! empty( $sugg_info ) ) ):
              // When GSC has spoken with an authoritative PASS, default the
              // suggestions disclosure to closed and reframe the summary —
              // these items are Tier B / Tier C nudges that don't change the
              // verdict, so they shouldn't be the first thing the user sees.
              $sugg_open    = ! $gsc_authoritative_pass;
              $sugg_summary = $gsc_authoritative_pass
                ? sprintf(
                    /* translators: 1: warning count, 2: nudge count */
                    __( '%1$d advisory items · %2$d best-practice nudges · Google rates this PASS', 'wellweb-seo' ),
                    count( $sugg_warnings ),
                    count( $sugg_info )
                  )
                : sprintf(
                    /* translators: 1: warning count, 2: nudge count */
                    __( '%1$d advisory items · %2$d best-practice nudges', 'wellweb-seo' ),
                    count( $sugg_warnings ),
                    count( $sugg_info )
                  );
              ?>
              <div class="wpds wpds-mb-3">
                <details class="wpds-card" id="wellweb-schema-suggestions"<?php if ( $sugg_open ) { echo ' open'; } ?>>
                  <summary class="wpds-card__head">
                    <?php
                    // Two class attributes here meant the second was dropped,
                    // so the tone never applied — and the ternary picked the
                    // same glyph either way. One attribute, one icon, the tone
                    // on it.
                    ?>
                    <span class="<?php echo $gsc_authoritative_pass ? 'wpds-text-success' : 'wpds-text-muted'; ?>" aria-hidden="true"><?php
                      echo wellweb_seo_icon( 'check', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
                    ?></span>
                    <span class="wpds-card__title"><?php esc_html_e( 'Schema suggestions', 'wellweb-seo' );?></span>
                    <span class="wpds-card__sub"><?php echo esc_html( $sugg_summary );?></span>
                  </summary>
                  <div class="wpds-card__body">
                    <ul class="wellweb-schema-suggestions__list wpds-list-plain">
                      <?php
                      // Render warnings first (they matter more), then nudges.
                      $rows = array();
                      foreach ( $sugg_warnings as $w ) { $w['_kind'] = 'warning'; $rows[] = $w; }
                      foreach ( $sugg_info     as $n ) { $n['_kind'] = 'info';    $rows[] = $n; }
                      foreach ( $rows as $iss ):
                        $is_warn  = ( $iss['_kind'] === 'warning' );
                        $has_fix  = ! empty( $iss['suggested_fix'] );
                        $serial   = $has_fix ? (string) wp_json_encode( $iss['suggested_fix'] ) : '';
                      ?>
                        <li class="wellweb-schema-suggestion">
                          <span class="wellweb-schema-suggestion__ico <?php echo $is_warn ? 'wpds-text-warn' : 'wpds-text-muted'; ?>" aria-hidden="true"><?php
                            echo wellweb_seo_icon( $is_warn ? 'alert' : 'info', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
                          ?></span>
                          <div class="wpds-grow">
                            <div class="wpds-fs-12">
                              <strong><?php echo esc_html( $iss['code'] ); ?></strong>
                              <span class="wpds-muted"> · L<?php echo (int) ( isset( $iss['level'] ) ? $iss['level'] : 0 ); ?></span>
                              <br>
                              <?php echo esc_html( $iss['message'] ); ?>
                              <span class="wpds-muted wpds-fs-11">(<?php echo esc_html( $iss['path'] ); ?>)</span>
                            </div>
                          </div>
                          <?php if ( $has_fix ): ?>
                            <button type="button"
                                    class="wpds-btn wpds-btn--secondary wpds-btn--sm wellweb-schema-apply-suggestion"
                                    data-post-id="<?php echo (int) $invalid_schema_post_id; ?>"
                                    data-suggested-fix="<?php echo esc_attr( $serial ); ?>">
                              <?php esc_html_e( 'Apply suggestion', 'wellweb-seo' );?>
                            </button>
                          <?php endif; ?>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  </div>
                </details>
              </div>
            <?php endif; ?>

            <?php // The schema card: edit or paste JSON-LD for this page. ?>
            <div class="wpds wellweb-schema-generator">
              <div class="wpds-card">
                <div class="wpds-card__head">
                  <span class="wpds-card__title"><?php esc_html_e( 'JSON-LD schema', 'wellweb-seo' ); ?></span>
                  <?php if ( ! empty( $chatgpt_schema ) ): ?>
                    <span class="wpds-card__sub"><?php esc_html_e( 'Schema saved', 'wellweb-seo' ); ?></span>
                  <?php endif; ?>
                </div>
                <div class="wpds-card__body">
                  <div class="wellweb-schema-generator__controls wpds-cluster wpds-cluster--loose wpds-items-end">
                    <?php
                    /** This action is documented in includes/hooks.php */
                    do_action( 'wellweb_seo_metabox_schema_controls', $object, $chatgpt_schema );
                    ?>
                    <button type="button" id="wellweb-chatgpt-edit-manual" class="wpds-btn wpds-btn--secondary wpds-self-end">
                      <?php echo wellweb_seo_icon( 'edit', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
                      <?php echo empty( $chatgpt_schema ) ? esc_html__( 'Add manually', 'wellweb-seo' ) : esc_html__( 'Edit / Paste', 'wellweb-seo' ); ?>
                    </button>
                  </div>

                  <p class="wpds-muted wpds-mt-2 wpds-fs-11">
                    <?php esc_html_e( 'Paste or write JSON-LD for this page. It is validated, saved with the post and included in the page head.', 'wellweb-seo' );?>
                  </p>

                  <?php
                  /** This action is documented in includes/hooks.php */
                  do_action( 'wellweb_seo_metabox_schema_after_controls', $object, $chatgpt_schema );
                  ?>

                  <!-- Canonical "schema active" indicator. JS toggles visibility. -->
                  <div id="wellweb-chatgpt-result" class="wpds-mt-2" hidden>
                    <p class="description wpds-text-blue wpds-m-0">
                      <?php echo wellweb_seo_icon( 'check', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
                      <?php esc_html_e( 'Schema is active and will be included in the page head when you save the post. Click Edit Schema to review.', 'wellweb-seo' );?>
                    </p>
                    <button type="button" id="wellweb-chatgpt-edit" class="wpds-btn wpds-btn--secondary wpds-btn--sm wpds-mt-1"><?php esc_html_e( 'Edit schema', 'wellweb-seo' );?></button>
                  </div>
                </div>
              </div>
            </div>
              </div>
            </details>
          </div>
        </div>
        </div><!-- /#wellweb-seo-panel-schema -->

        <?php // ── Tab 3 · Advanced ──────────────────────────────────────── ?>
        <div class="wpds-metabox__body" id="wellweb-seo-panel-advanced" role="tabpanel" hidden>

          <div class="wpds-adv-row">
            <div class="wpds-adv-row__label">
              <label for="wellweb-seo-canonical"><?php esc_html_e( 'Canonical', 'wellweb-seo' ); ?></label>
              <span class="wpds-hint"><?php esc_html_e( 'Defaults to the permalink', 'wellweb-seo' ); ?></span>
            </div>
            <div class="wpds-input-group">
              <span class="wpds-input-group__addon wpds-input-group__addon--lead"><?php echo esc_html( is_ssl() ? 'https://' : 'http://' ); ?></span>
              <input
                type="text"
                class="wpds-input wpds-input--mono"
                id="wellweb-seo-canonical"
                name="<?php echo esc_attr( $name );?>[canonical]"
                value="<?php echo esc_attr( $canonical );?>"
                placeholder="<?php echo esc_attr( wp_get_canonical_url($object) );?>"
                />
            </div>
          </div>

          <div class="wpds-adv-row">
            <div class="wpds-adv-row__label"><?php esc_html_e( 'Robots', 'wellweb-seo' ); ?></div>
            <div class="wellweb-robots-field">

            <?php
            // The directives are the control now, not a summary of one. The
            // readonly field below is still what gets saved — metabox-robots.js
            // composes it from whichever chips are on — but it is no longer
            // something to click: the block it used to reveal is always open,
            // and the chips are their own preview, so the tag strip that
            // repeated them underneath is gone.
            ?>
            <div class="wwsh-field-input">

              <input type="hidden"
                      name="<?php echo esc_attr( $name );?>[robots]" id="robots-result"
                      value="<?php echo esc_attr($robots);?>"
                      readonly />

              <?php $r = explode(',', $robots ); ?>

              <div>
                <div id="wellweb-seo-robots-options" class="wellweb-robots-options">
                  <div class="wpds-cluster wpds-cluster--tight">
                    <div class="ww-col">
                      <label class="ww-field wpds-chip">
                        <input type="checkbox" name="robots" value="all" 
                                data-value="index,follow" 
                                data-unset="noindex,nofollow,none" 
                                <?php if( in_array( 'all', $r ) ) echo 'checked'; ?>
                                />
                        <strong>All</strong>
                      </label>
                    </div>
                    
                    <div class="ww-col">
                      <label class="ww-field wpds-chip">
                        <input type="checkbox" name="robots" value="none" 
                                data-value="noindex,nofollow" 
                                data-unset="index,follow,all" 
                                <?php if( in_array( 'none', $r ) ) echo 'checked'; ?>
                                />
                        <strong>None</strong>
                      </label>
                    </div>
                  </div>



                  <div class="wpds-cluster wpds-cluster--tight">

                    <div class="ww-col">
                      <label class="ww-field wpds-chip">
                        <input type="checkbox" name="robots" value="index" 
                                data-unset="noindex,none" 
                                <?php if( in_array( 'index', $r ) ) echo 'checked'; ?>
                                />
                        <span>index</span>
                      </label>
                    </div>
                    
                    <div class="ww-col">

                      <label class="ww-field wpds-chip">
                        <input type="checkbox" name="robots" value="noindex" 
                                data-unset="index,all" 
                                <?php if( in_array( 'noindex', $r ) ) echo 'checked'; ?>
                                />
                        <span>noindex</span>
                      </label>
                    </div>

                  </div>



                  <div class="wpds-cluster wpds-cluster--tight">

                    <div class="ww-col">
                      <label class="ww-field wpds-chip">
                        <input type="checkbox" name="robots" value="follow" 
                                data-unset="nofollow,none" 
                                <?php if( in_array( 'follow', $r ) ) echo 'checked'; ?>
                                />
                        <span>follow</span>
                      </label>
                    </div>

                    <div class="ww-col">
                      <label class="ww-field wpds-chip">
                        <input type="checkbox" name="robots" value="nofollow" 
                                data-unset="follow,all" 
                                <?php if( in_array( 'nofollow', $r ) ) echo 'checked'; ?>
                                />
                        <span>nofollow</span>
                      </label>
                    </div>
                  </div>



                  <div class="wpds-cluster wpds-cluster--tight">

                    <div class="ww-col">
                      <label class="ww-field wpds-chip">
                        <input type="checkbox" name="robots" value="noarchive" 
                                <?php if( in_array( 'noarchive', $r ) ) echo 'checked'; ?>
                                />
                        <span>noarchive</span>
                      </label>
                    </div>

                    <div class="ww-col">
                      <label class="ww-field wpds-chip">
                        <input type="checkbox" name="robots" value="nosnippet" 
                                <?php if( in_array( 'nosnippet', $r ) ) echo 'checked'; ?>
                                />
                        <span>nosnippet</span>
                      </label>
                    </div>

                    <div class="ww-col">
                      <label class="ww-field wpds-chip">
                        <input type="checkbox" name="robots" value="notranslate" 
                                <?php if( in_array( 'notranslate', $r ) ) echo 'checked'; ?>
                                />
                        <span>notranslate</span>
                      </label>
                    </div>

                    <div class="ww-col">
                      <label class="ww-field wpds-chip">
                        <input type="checkbox" name="robots" value="noimageindex" 
                                <?php if( in_array( 'noimageindex', $r ) ) echo 'checked'; ?>   
                                />
                        <span>noimageindex</span>
                      </label>
                    </div>
                  </div>

                  <div class="wpds-cluster wpds-cluster--tight">
                    <div class="ww-col ww-seo-col-double">
                      <div>
                        <label class="ww-field wpds-chip">
                          <?php preg_match( '/max-snippet:([-]{0,1}\d+)/', $robots, $matched );?>
                          <input type="checkbox" name="robots" data-prefix="max-snippet"
                                  value="<?php echo esc_attr( $matched ? $matched[0] : 'max-snippet:' );?>" 
                                  <?php if( $matched ) echo 'checked'; ?>
                                  />
                          <span>max-snippet</span>
                        </label>
                      </div>
                        
                      <div class="wellweb-robots-value">
                          <input type="number" name="max-snippet-length" value="<?php echo esc_attr( $matched ? $matched[1] : '-1' );?>" min="-1" step="1" />
                        </div>

                    </div>

                    <div class="ww-col ww-seo-col-double">
                      <div>
                        <label class="ww-field wpds-chip">
                          <?php preg_match( '/max-image-preview:(none|standard|large)/', $robots, $matched );?>
                          <input type="checkbox" name="robots" data-prefix="max-image-preview"
                                  value="<?php echo esc_attr( $matched ? $matched[0] : 'max-image-preview:' );?>" 
                                  <?php if( $matched ) echo 'checked'; ?>
                                  />
                          <span>max-image-preview</span>
                        </label>
                      </div>

                      <div class="wellweb-robots-value">
                          <select name="max-image-preview-size">
                            <option value="none"     <?php if( $matched  && $matched[1] == 'none' ) echo 'selected'; ?>>none</option>
                            <option value="standard" <?php if( !$matched || $matched[1] == 'standard' ) echo 'selected'; ?>>standard</option>
                            <option value="large"    <?php if( $matched  && $matched[1] == 'large' ) echo 'selected'; ?>>large</option>
                          </select>
                        </div>
                    </div>
                  </div>

                  <div class="wpds-cluster wpds-cluster--tight">
                    <div class="ww-col ww-seo-col-double">
                      <label class="ww-field wpds-chip">
                        <?php preg_match( '/max-video-preview:([-]{0,1}\d+)/', $robots, $matched );?>
                        <input type="checkbox" name="robots" data-prefix="max-video-preview"
                                value="<?php echo esc_attr( $matched ? $matched[0] : 'max-video-preview:' );?>" 
                                <?php if( $matched ) echo 'checked'; ?>              
                                />
                        <span>max-video-preview</span>
                      </label>

                      <div class="wellweb-robots-value">
                          <input type="number" name="max-video-preview-length" value="<?php echo esc_attr( $matched ? $matched[1] : '-1' );?>" min="-1" step="1" />
                        </div>
                    </div>
                    
                    <div class="ww-col ww-seo-col-double">
                      <label class="ww-field wpds-chip">
                        <?php preg_match( '/unavailable_after:(\d{4}\-\d{2}\-\d{2})(?:\s(\d{2}\:\d{2})){0,1}/', $robots, $matched );?>
                        <input type="checkbox" name="robots" data-prefix="unavailable_after" 
                                value="<?php echo esc_attr( $matched ? $matched[0] : 'unavailable_after:' );?>" 
                                <?php if( $matched ) echo 'checked'; ?>              
                                />
                        <span>unavailable_after</span>
                      </label>

                      <div class="wellweb-robots-value">
                          <input type="date" name="unavailable_after_date" value="<?php echo esc_attr( $matched ? $matched[1] : '' );?>" min="<?php echo esc_attr( wp_date( 'Y-m-d' ) );?>" />
                          <input type="time" name="unavailable_after_time" value="<?php echo esc_attr( $matched && !empty($matched[2]) ? $matched[2] : '' );?>" />
                        </div>

                    </div>
                  </div>

                  </div>
                </div>
            
              </div>
            </div>
          </div>

          <?php
          // ── Per-page facts ──────────────────────────────────────────────
          // The redirect was a sidebar box, then a row in this
          // box; it is an Advanced row now (docs/design/12d). One subject per
          // row, its state in words, its controls behind that.
          wellweb_seo_render_page_facts( $object );
          ?>
        </div>

        </div><!-- /#wellweb-seo-panels -->
      </div><!-- /.wpds-metabox -->



      <template id="wwsh-image-uploader-tpl">
        <div class="wwsh-image-uploader" id="_uploader">
          <div class="__preview">
          </div>

          <div class="__controls">
            <input name="_image" class="__url" type="url" placeholder="URL" />
            <input name="_image_id" class="__id" type="hidden" />

            <a href="#select" class="wpds-btn wpds-btn--sm __select">
              <?php echo wellweb_seo_icon( 'plus', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
              <span class="__text"></span>
            </a>

            <a href="#remove" class="__detach">
              <?php echo wellweb_seo_icon( 'trash', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
            </a>
            <a href="#undo"class="__undo">
              <?php echo wellweb_seo_icon( 'refresh', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
            </a>
          </div>

        </div>
      </template>

      <template id="wwsh-image-option-tpl">
        <div class="__option">
          <label>
            <input type="radio" name="__option" value="" />
            <span></span>
          </label>
        </div>
      </template>

    </div>
  </div>

  <!-- Schema editor modal -->
  <div id="wellweb-chatgpt-modal" class="wpds-modal wpds-modal--wide" hidden>
    <div class="wpds-modal__backdrop" data-close></div>
    <div class="wpds-modal__panel" role="dialog" aria-modal="true" aria-labelledby="wellweb-chatgpt-modal-title">
      <div class="wpds-modal__head">
        <h3 class="wpds-modal__title" id="wellweb-chatgpt-modal-title"><?php esc_html_e( 'Edit schema', 'wellweb-seo' );?></h3>
        <button type="button" class="wpds-modal__close" data-close aria-label="<?php esc_attr_e( 'Close', 'wellweb-seo' );?>">&times;</button>
      </div>
      <div class="wpds-modal__body">
        <p class="description">
          <?php esc_html_e( 'Review and edit the JSON-LD schema. It is included in the page head when you save or update the post.', 'wellweb-seo' );?>
        </p>
        <textarea id="wellweb-chatgpt-modal-editor" class="wpds-textarea wpds-textarea--mono"></textarea>
      </div>
      <div class="wpds-modal__foot">
        <button type="button" id="wellweb-chatgpt-modal-cancel" class="wpds-btn wpds-btn--ghost">
          <?php esc_html_e( 'Cancel', 'wellweb-seo' );?>
        </button>
        <button type="button" id="wellweb-chatgpt-modal-save" class="wpds-btn">
          <?php esc_html_e( 'Update Schema', 'wellweb-seo' );?>
        </button>
      </div>
    </div>
  </div>

  <!-- Schema autofix Review modal — opens from the "Review suggested fix"
       button on the validator notice. Populated via AJAX (wellweb_seo_
       schema_get_proposed_fix); displays a side-by-side diff + plain-
       English summary + tier badge. The Apply action is currently stubbed
       (Step 7 lands the snapshot + rollback wiring). Edit manually loads
       the proposed JSON into the existing schema editor modal above and
       lets the user save through the normal Update flow. -->
  <div id="wellweb-schema-review-modal" class="wpds-modal wpds-modal--wide" hidden>
    <div class="wpds-modal__backdrop" data-close></div>
    <div class="wpds-modal__panel" role="dialog" aria-modal="true" aria-labelledby="wellweb-schema-review-modal-title">
      <div class="wpds-modal__head">
        <h3 class="wpds-modal__title" id="wellweb-schema-review-modal-title"><?php esc_html_e( 'Suggested schema fix', 'wellweb-seo' );?></h3>
        <span id="wellweb-schema-review-tier-badge" class="wpds-badge wpds-ms-2"></span>
        <button type="button" class="wpds-modal__close" data-close aria-label="<?php esc_attr_e( 'Close', 'wellweb-seo' );?>">&times;</button>
      </div>
      <div class="wpds-modal__body">
        <!-- Loading / error / empty states. Mutually exclusive — JS toggles
             between them as the AJAX call progresses. -->
        <div id="wellweb-schema-review-loading">
          <p class="description"><span class="wellweb-spin" aria-hidden="true"><?php echo wellweb_seo_icon( 'refresh', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span> <?php esc_html_e( 'Analysing the saved schema and computing a fix…', 'wellweb-seo' );?></p>
        </div>
        <div id="wellweb-schema-review-error" hidden>
          <div class="wpds-notice wpds-notice--error">
            <div class="wpds-grow"><span id="wellweb-schema-review-error-msg"></span></div>
          </div>
        </div>
        <div id="wellweb-schema-review-content" hidden>
          <p id="wellweb-schema-review-summary" class="description wpds-m-0"></p>
          <!-- Diff stats summary: +N -M =K. JS populates the three spans. -->
          <div id="wellweb-schema-review-stats" class="wellweb-schema-diff-stats">
            <span class="stat stat--add">+<span data-stat="added">0</span></span>
            <span class="stat stat--rm">−<span data-stat="removed">0</span></span>
            <span class="stat stat--eq">=<span data-stat="same">0</span></span>
          </div>

          <?php
          /** This action is documented in includes/hooks.php */
          do_action( 'wellweb_seo_schema_review_before_diff' );
          ?>

          <!-- Side-by-side diff. Two columns; rows are aligned by index.
               .row--changed / .row--added / .row--removed get highlighted
               via the CSS rules below. The diff wrap + panes flex-grow
               to fill the remaining modal body so users on tall screens
               don't see a giant blank gap. -->
          <div class="wellweb-schema-diff-wrap">
            <div class="wellweb-schema-diff-side">
              <div class="wpds-muted wellweb-schema-diff-side__label"><?php esc_html_e( 'Current (saved)', 'wellweb-seo' );?></div>
              <pre id="wellweb-schema-review-before" class="wellweb-schema-diff-pane" aria-label="<?php esc_attr_e( 'Current schema, before fix', 'wellweb-seo' );?>"></pre>
            </div>
            <div class="wellweb-schema-diff-side">
              <div class="wpds-muted wellweb-schema-diff-side__label"><?php esc_html_e( 'Proposed', 'wellweb-seo' );?></div>
              <pre id="wellweb-schema-review-after" class="wellweb-schema-diff-pane" aria-label="<?php esc_attr_e( 'Proposed schema, after fix', 'wellweb-seo' );?>"></pre>
            </div>
          </div>

          <?php
          /** This action is documented in includes/hooks.php */
          do_action( 'wellweb_seo_schema_review_after_diff' );
          ?>
        </div>
      </div>
      <div class="wpds-modal__foot">
        <button type="button" id="wellweb-schema-review-discard" class="wpds-btn wpds-btn--ghost" data-close>
          <?php esc_html_e( 'Discard', 'wellweb-seo' );?>
        </button>
        <button type="button" id="wellweb-schema-review-edit-manually" class="wpds-btn wpds-btn--secondary" disabled>
          <?php esc_html_e( 'Edit manually', 'wellweb-seo' );?>
        </button>
        <button type="button" id="wellweb-schema-review-apply" class="wpds-btn" disabled>
          <?php esc_html_e( 'Apply fix', 'wellweb-seo' );?>
        </button>
      </div>
    </div>
  </div>


  <?php
  // Enqueued rather than inline; see assets/js/metabox-schema-review.js.
  //
  // jQuery is a declared dependency because the script's outermost wrapper is
  // `(function($){ … })(jQuery)` — without it the file can load before jQuery
  // and throw on its first line, which on a metabox means the whole SEO panel
  // silently does nothing.
  //
  // `fieldName` is the metabox's input-name prefix. It differs between the post
  // and term boxes, which is why the selectors are built at runtime rather than
  // written into the file.
  wp_enqueue_script(
    'wellweb-seo-metabox-review',
    plugins_url( 'assets/js/metabox-schema-review.js', __DIR__ ),
    array( 'jquery' ),
    filemtime( plugin_dir_path( __DIR__ ) . 'assets/js/metabox-schema-review.js' ),
    true
  );
  wp_localize_script( 'wellweb-seo-metabox-review', 'wellwebSeoMetabox', array(
    'fieldName' => $name,
    'nonces'    => array(
      'dismissSchemaNotice' => wp_create_nonce( 'wellweb_seo_dismiss_schema_notice' ),
      'gscInspect'          => wp_create_nonce( 'wellweb_seo_gsc_inspect' ),
    ),
    'i18n'      => array(
      'customImageSet' => __( 'Custom image set', 'wellweb-seo' ),
      'usingFeaturedImage' => __( 'Using Featured Image', 'wellweb-seo' ),
      'thisWillBeUsed' => __( 'This will be used for og:image and twitter:image. Select a different image below to override.', 'wellweb-seo' ),
      'noFeaturedImageSet' => __( 'No featured image set. Add a featured image or select an OG image below.', 'wellweb-seo' ),
      'selectOgTwitterImage' => __( 'Select OG/Twitter image', 'wellweb-seo' ),
      'useThisImage' => __( 'Use this image', 'wellweb-seo' ),
      'failedToFetchA' => __( 'Failed to fetch a fix.', 'wellweb-seo' ),
      'failedToReachThe' => __( 'Failed to reach the server.', 'wellweb-seo' ),
      'mechanical' => __( 'Mechanical', 'wellweb-seo' ),
      'noFixProduced' => __( 'No fix produced.', 'wellweb-seo' ),
      'yourSavedSchemaAlready' => __( 'Your saved schema already matches the proposed fix — nothing to apply. If the validator still flags issues, try Rewrite from page content instead.', 'wellweb-seo' ),
      'noChanges' => __( 'No changes.', 'wellweb-seo' ),
      'schemaFixApplied' => __( 'Schema fix applied.', 'wellweb-seo' ),
      'applyFailed' => __( 'Apply failed.', 'wellweb-seo' ),
      'inspecting' => __( 'Inspecting…', 'wellweb-seo' ),
      'failed' => __( 'Failed', 'wellweb-seo' ),
      'queuedQuotaExhaustedWill' => __( "Queued — Google's daily inspection limit is reached; it will retry.", 'wellweb-seo' ),
      'updated' => __( 'Updated.', 'wellweb-seo' ),
      'schemaFixerNotAvailable' => __( 'Schema fixer not available — generate a schema first.', 'wellweb-seo' ),
      'schemaEditorNotAvailable' => __( 'Schema editor not available.', 'wellweb-seo' ),
      'suggestionFailed' => __( 'Suggestion failed.', 'wellweb-seo' ),
      'confirmRemoveSchema' => __( "Remove the saved schema from this post? The live page already renders without it. This cannot be undone — you'll need to paste a new schema to bring it back.", 'wellweb-seo' ),
    ),
  ) );
  ?>
  <?php

} // wellweb_client_editor

add_action( 'save_post', 'wellweb_seoheaders_meta_save', 10, 3 );

/**
 * Sanitize the SEO fields array before it becomes post or term meta.
 *
 * `(array) $_POST['wellweb-seo-fields']` went straight into update_post_meta()
 * until the WordPress.org review pointed at it. A cast is not sanitization: it
 * fixes the shape and keeps every byte, including keys nobody defined and
 * values nobody checked.
 *
 * Each known field is handled by what it IS rather than by a blanket filter:
 *
 *   - URLs through esc_url_raw(), which is the one that drops a `javascript:`
 *     scheme. These are rendered as <link rel="canonical"> and og:image, so a
 *     text-level filter would let a dangerous scheme through intact.
 *   - Dimensions through absint(); `og:image:id` is an attachment ID.
 *   - `twitter:card` and `robots` through sanitize_key()/sanitize_text_field()
 *     — both are short tokens from a fixed vocabulary.
 *   - `chatgpt_schema` kept as a raw string, because it is JSON-LD and any
 *     HTML-aware filter would corrupt valid syntax. It is never echoed raw:
 *     everything that renders it parses it first and re-encodes with
 *     JSON_HEX_TAG (see includes/json-ld.php). Invalid JSON is flagged, not refused, by
 *     wellweb_seo_validate_schema() after it is written.
 *
 * Expects input the caller has already passed through wp_unslash(). Unslashing
 * again here stripped every backslash a person typed, so `\"` and `\u2019` in
 * a schema arrived as `"` and `u2019`.
 *
 * Unknown keys are kept and sanitized as text rather than dropped. Losing a
 * field an add-on filtered in would be a silent data loss on every save, which
 * is worse than the thing being prevented.
 *
 * @param array $fields Raw submitted fields.
 * @return array
 */
function wellweb_seo_sanitize_fields( $fields ) {
  $urls    = array( 'canonical', 'og:image' );
  $ints    = array( 'og:image:width', 'og:image:height', 'og:image:id' );
  $keys    = array( 'twitter:card' );
  $raw     = array( 'chatgpt_schema' );
  $clean   = array();

  foreach ( (array) $fields as $key => $value ) {
    $key = sanitize_text_field( (string) $key );

    if ( is_array( $value ) ) {
      // One level is all these fields ever have; anything deeper is not ours.
      $clean[ $key ] = array_map( 'sanitize_text_field', $value );
      continue;
    }

    $value = (string) $value;

    if ( in_array( $key, $urls, true ) ) {
      $clean[ $key ] = esc_url_raw( $value );
    } elseif ( in_array( $key, $ints, true ) ) {
      $clean[ $key ] = $value === '' ? '' : absint( $value );
    } elseif ( in_array( $key, $keys, true ) ) {
      $clean[ $key ] = sanitize_key( $value );
    } elseif ( in_array( $key, $raw, true ) ) {
      $clean[ $key ] = $value;
    } else {
      $clean[ $key ] = sanitize_textarea_field( $value );
    }
  }

  return $clean;
}

function wellweb_seoheaders_meta_save( $post_id, $post, $update ) {
  // check if this is a revision
  if ( $parent_id = wp_is_post_revision( $post_id ) )
    return;

  // fix for quick edit - skip if our hidden field is not present
  if( empty($_POST['seo-headers-hidden']) )
    return;

  // Verify nonce for security
  if( !isset($_POST['wellweb_seo_headers_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wellweb_seo_headers_nonce'] ) ), 'wellweb_seo_headers_save' ) )
    return;

  // Check user capability
  if( !current_user_can( 'edit_post', $post_id ) )
    return;


  // phpcs:ignore WordPress.Security.NonceVerification.Missing -- both callers verify the metabox nonce before reaching here.
  $fields = isset( $_POST['wellweb-seo-fields'] )
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wellweb_seo_sanitize_fields() is the sanitizer: it cleans each field by its own type.
    ? wellweb_seo_sanitize_fields( (array) wp_unslash( $_POST['wellweb-seo-fields'] ) )
    : array();

  // If an image ID is present, auto-populate alt tags from media
  if( !empty($fields['og:image:id']) ){
    $attachment_id = intval( $fields['og:image:id'] );
    $alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
    if( $alt ){
      $fields['og:image:alt'] = $alt;
      $fields['twitter:image:alt'] = $alt;
    }
  }

  // Track schema timestamp - update if schema changed
  $old_meta = get_post_meta( $post_id, 'wellweb-seo-fields', true );
  $old_schema = is_array( $old_meta ) && ! empty( $old_meta['chatgpt_schema'] ) ? $old_meta['chatgpt_schema'] : '';
  $new_schema = ! empty( $fields['chatgpt_schema'] ) ? $fields['chatgpt_schema'] : '';

  if ( $new_schema !== $old_schema && ! empty( $new_schema ) ) {
    $fields['chatgpt_schema_timestamp'] = current_time( 'mysql' );
  } elseif ( ! empty( $old_meta['chatgpt_schema_timestamp'] ) ) {
    // Preserve existing timestamp if schema didn't change
    $fields['chatgpt_schema_timestamp'] = $old_meta['chatgpt_schema_timestamp'];
  }

  // Clear timestamp if schema is cleared
  if ( empty( $new_schema ) ) {
    $fields['chatgpt_schema_timestamp'] = '';
  }

  update_post_meta( $post_id, 'wellweb-seo-fields', $fields );

  // Validate the schema (if present) and store any issues for the metabox to render.
  // Per-post saves FLAG but never block — the author's other edits stay intact even
  // when the schema is broken. The Bulk AI queue blocks separately.
  //
  // Also sync the front-end malformed-schema transient with the save-time verdict.
  // The transient is otherwise set + cleared only by the front-end JSON-LD renderer,
  // so a saved-and-fixed schema would keep the editor banner up until someone visits
  // the public page. We treat "valid at save time" and "empty" as authoritative-enough
  // to drop the flag; if the schema later fails to parse at render time the front-end
  // will set it again.
  if ( function_exists( 'wellweb_seo_validate_schema' ) ) {
    if ( $new_schema !== '' ) {
      $result = wellweb_seo_validate_schema( $new_schema );
      wellweb_seo_persist_validation_issues( $post_id, $result );
      if ( $result['valid'] ) {
        update_post_meta( $post_id, '_wellweb_seo_gsc_enqueued', current_time( 'mysql' ) );
        if ( class_exists( 'WellWebJsonLd' ) && method_exists( 'WellWebJsonLd', 'clear_invalid_schema_flag_public' ) ) {
          WellWebJsonLd::clear_invalid_schema_flag_public( $post_id );
        }
      }
    } else {
      delete_post_meta( $post_id, WELLWEB_SEO_VALIDATION_META_KEY );
      if ( class_exists( 'WellWebJsonLd' ) && method_exists( 'WellWebJsonLd', 'clear_invalid_schema_flag_public' ) ) {
        WellWebJsonLd::clear_invalid_schema_flag_public( $post_id );
      }
    }
  }

  // GSC drift nudge — if there's an existing verdict and the schema changed
  // out from under it, set a one-shot transient so the next metabox render
  // can show a non-blocking "your verdict no longer reflects the saved
  // schema" toast. The verdict card already shows a "Schema changed since"
  // badge for the drift state (Phase 3), but the badge is small and easy to
  // miss on a save-then-look-away cycle; the toast catches the user while
  // they're still focused on the schema edit. Transient (not meta) because
  // it should fire once and dissolve after the next render.
  if (
    $new_schema !== $old_schema
    && function_exists( 'wellweb_seo_gsc_get_post_state' )
  ) {
    $existing_state = wellweb_seo_gsc_get_post_state( $post_id );
    $has_verdict    = ! empty( $existing_state['verdict'] );
    $prev_hash      = isset( $existing_state['hash_at_inspection'] ) ? (string) $existing_state['hash_at_inspection'] : '';
    $new_hash       = md5( $new_schema );
    if ( $has_verdict && $prev_hash !== '' && $prev_hash !== $new_hash ) {
      set_transient(
        'wellweb_seo_gsc_drift_just_appeared_' . $post_id,
        array( 'previous_verdict' => $existing_state['verdict'] ),
        DAY_IN_SECONDS
      );
    }
  }

} //


add_action( 'created_category', 'wellweb_seoheaders_taxonomy_meta_save', 10, 2 );
add_action( 'edited_category', 'wellweb_seoheaders_taxonomy_meta_save', 10, 2 );
add_action( 'created_post_tag', 'wellweb_seoheaders_taxonomy_meta_save', 10, 2 );
add_action( 'edited_post_tag', 'wellweb_seoheaders_taxonomy_meta_save', 10, 2 );
function wellweb_seoheaders_taxonomy_meta_save( $term_id, $term_taxonomy_id, $args = [] ) {
  // fix for quick edit - skip if our hidden field is not present
  if( empty($_POST['seo-headers-hidden']) )
    return;

  // Verify nonce for security
  if( !isset($_POST['wellweb_seo_headers_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wellweb_seo_headers_nonce'] ) ), 'wellweb_seo_headers_save' ) )
    return;

  // Check user capability
  if( !current_user_can( 'manage_categories' ) )
    return;

  // phpcs:ignore WordPress.Security.NonceVerification.Missing -- both callers verify the metabox nonce before reaching here.
  $fields = isset( $_POST['wellweb-seo-fields'] )
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wellweb_seo_sanitize_fields() is the sanitizer: it cleans each field by its own type.
    ? wellweb_seo_sanitize_fields( (array) wp_unslash( $_POST['wellweb-seo-fields'] ) )
    : array();
  update_term_meta( $term_id, 'wellweb-seo-fields', $fields );
}


// AJAX: schema autofix Review modal — fetches a proposed fix for the post
// through the repair coordinator, unless an add-on supplies the proposal.
// Returns the diff rows + summary + tier so the modal can render without a
// second round-trip.
add_action( 'wp_ajax_wellweb_seo_schema_get_proposed_fix', 'wellweb_seo_ajax_schema_get_proposed_fix' );
function wellweb_seo_ajax_schema_get_proposed_fix() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_dismiss_schema_notice' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
    }
    $post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
    }
    if ( ! function_exists( 'wellweb_seo_repair_schema' ) ) {
        wp_send_json_error( array( 'message' => 'Schema repair module not loaded.' ), 500 );
    }

    $meta = get_post_meta( $post_id, 'wellweb-seo-fields', true );
    $current = ( is_array( $meta ) && ! empty( $meta['chatgpt_schema'] ) ) ? (string) $meta['chatgpt_schema'] : '';
    if ( $current === '' ) {
        wp_send_json_error( array( 'message' => 'There is no saved schema to repair.' ), 400 );
    }

    /**
     * A proposal from an add-on instead of core's repair (for example a
     * rewrite from page content the user asked for). Null to use core's.
     *
     * @param array|null $result Same shape as wellweb_seo_repair_schema().
     * @param int        $post_id
     * @param string     $current The saved schema.
     */
    $result = apply_filters( 'wellweb_seo_schema_proposal', null, $post_id, $current );
    if ( ! is_array( $result ) ) {
        $result = wellweb_seo_repair_schema( $post_id, $current );
    }

    if ( empty( $result['accepted'] ) ) {
        wp_send_json_success( array(
            'accepted'      => false,
            'tier'          => isset( $result['tier'] ) ? $result['tier'] : 'mechanical',
            'tier_label'    => wellweb_seo_schema_repair_tier_label( isset( $result['tier'] ) ? $result['tier'] : 'mechanical' ),
            'reject_reason' => isset( $result['reject_reason'] ) ? $result['reject_reason'] : 'unknown',
            'summary'       => wellweb_seo_schema_repair_summarize_failure( $result ),
            // The modal needs the current body even on failure so the user
            // can still inspect what's saved + use Edit manually as an
            // escape hatch.
            'current'       => $current,
        ) );
    }

    $proposed_pretty = (string) wp_json_encode(
        $result['decoded'],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
    // Pretty-print the saved side so the diff isn't comparing a single
    // compact line against a multi-line pretty proposal (which would dump
    // the entire schema as one giant change). If the saved schema doesn't
    // parse — common when this modal opened to fix a broken schema —
    // wellweb_seo_schema_repair_pretty() falls back to the raw trimmed
    // string, which is also what we want to show as the "before".
    $current_pretty = wellweb_seo_schema_repair_pretty( $current );

    wp_send_json_success( array(
        'accepted'   => true,
        'tier'       => $result['tier'],
        'tier_label' => wellweb_seo_schema_repair_tier_label( $result['tier'] ),
        'from_cache' => ! empty( $result['from_cache'] ),
        'applied'    => isset( $result['applied'] ) ? $result['applied'] : array(),
        'summary'    => wellweb_seo_schema_repair_summarize(
            isset( $result['applied'] ) ? $result['applied'] : array(),
            $result['tier']
        ),
        'current'    => $current_pretty,
        'proposed'   => $proposed_pretty,
        'diff'       => wellweb_seo_schema_repair_diff_hunks( $current_pretty, $proposed_pretty ),
    ) );
}


/**
 * The badge text for the repair step that produced a proposal.
 *
 * @param string $tier
 * @return string
 */
function wellweb_seo_schema_repair_tier_label( $tier ) {
    $label = ( $tier === 'mechanical' ) ? __( 'Mechanical', 'wellweb-seo' ) : (string) $tier;
    /** This filter is documented in includes/hooks.php */
    return (string) apply_filters( 'wellweb_seo_schema_repair_tier_label', $label, (string) $tier );
}


// Small helper so the failure messaging in the modal reads as plain English
// even when the underlying reject_reason is a code.
function wellweb_seo_schema_repair_summarize_failure( $result ) {
    $reason  = isset( $result['reject_reason'] ) ? (string) $result['reject_reason'] : '';
    $message = __( 'Couldn\'t produce a fix automatically.', 'wellweb-seo' );
    if ( $reason === 'json_unparseable' ) {
        $message = __( 'The saved schema could not be repaired automatically. You can still Edit manually or Clear it.', 'wellweb-seo' );
    } elseif ( $reason === 'no_context' ) {
        $message = __( 'The proposed fix parses but is missing the @context entry — search engines won\'t pick it up. Edit it manually.', 'wellweb-seo' );
    } elseif ( $reason === 'no_typed_node' ) {
        $message = __( 'The proposed fix has @context but no recognised @type — Google won\'t emit a rich result. Edit it manually.', 'wellweb-seo' );
    }

    /**
     * The message for a repair failure, for reasons an add-on's own repair
     * step produces.
     *
     * @param string $message
     * @param string $reason
     */
    return (string) apply_filters( 'wellweb_seo_schema_repair_failure_message', $message, $reason );
}


// AJAX: apply a proposed schema fix. Delegates the actual write +
// rollback work to wellweb_seo_apply_schema_fix() in schema-repair.php
// (keeping the testable logic out of the AJAX layer). The `proposed`
// payload is whatever the modal showed the user — the server doesn't
// recompute the proposal. It is parsed and sanitised here, validated, and
// written only if it validates. Hard guarantee from §11: never leave the
// user worse off than they started.
add_action( 'wp_ajax_wellweb_seo_schema_apply_fix', 'wellweb_seo_ajax_schema_apply_fix' );
function wellweb_seo_ajax_schema_apply_fix() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_dismiss_schema_notice' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
    }
    $post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
    }
    if ( ! function_exists( 'wellweb_seo_apply_schema_fix' ) ) {
        wp_send_json_error( array( 'message' => 'Apply function not loaded.' ), 500 );
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wellweb_seo_sanitize_schema_document() is the sanitizer: it parses the JSON-LD, cleans every string in it and re-encodes it.
    $proposed = isset( $_POST['proposed'] ) ? wellweb_seo_sanitize_schema_document( wp_unslash( $_POST['proposed'] ) ) : '';
    if ( $proposed === '' ) {
        wp_send_json_error( array(
            'ok'       => false,
            'reverted' => false,
            'message'  => __( 'No valid proposed schema received. Re-open the review modal and try again.', 'wellweb-seo' ),
        ), 400 );
    }
    // Tier comes from the modal's last get_proposed_fix response so the
    // audit log captures which tier the user approved. Sanitised against
    // the allowlist; anything else falls back to 'mechanical'.
    $tier = isset( $_POST['tier'] ) ? sanitize_text_field( wp_unslash( $_POST['tier'] ) ) : 'mechanical';
    /** This filter is documented in includes/hooks.php */
    $tiers = (array) apply_filters( 'wellweb_seo_schema_repair_tiers', array( 'mechanical' ) );
    if ( ! in_array( $tier, $tiers, true ) ) {
        $tier = 'mechanical';
    }

    $result = wellweb_seo_apply_schema_fix( $post_id, $proposed, $tier, get_current_user_id() );

    if ( ! empty( $result['ok'] ) ) {
        wp_send_json_success( $result );
    }
    // Rollback case → 422 (Unprocessable Entity) so the modal JS can
    // distinguish "your fix didn't take, here's the previous state" from
    // a generic 400/500. Non-rollback failure → 400 (bad request).
    wp_send_json_error( $result, ! empty( $result['reverted'] ) ? 422 : 400 );
}


// AJAX: apply a single Level 4 nudge / Level 3 warning suggestion (e.g.
// "truncate description to 5000 chars" or "switch the date to ISO 8601").
// Reads the current schema, mutates it per the suggested_fix op, then
// runs the same wellweb_seo_apply_schema_fix flow (backup + write +
// re-validate + rollback) so the safety guarantees are uniform across
// every server-side write path.
add_action( 'wp_ajax_wellweb_seo_schema_apply_suggestion', 'wellweb_seo_ajax_schema_apply_suggestion' );
function wellweb_seo_ajax_schema_apply_suggestion() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_dismiss_schema_notice' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
    }
    $post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
    }
    if ( ! function_exists( 'wellweb_seo_apply_schema_fix' ) ) {
        wp_send_json_error( array( 'message' => 'Apply function not loaded.' ), 500 );
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wellweb_seo_sanitize_schema_suggestion() is the sanitizer: it checks the op against the known three and cleans the path and the value.
    $fix = isset( $_POST['suggested_fix'] ) ? wellweb_seo_sanitize_schema_suggestion( wp_unslash( $_POST['suggested_fix'] ) ) : null;
    if ( ! is_array( $fix ) ) {
        wp_send_json_error( array( 'message' => 'Invalid suggestion payload.' ), 400 );
    }

    $meta = get_post_meta( $post_id, 'wellweb-seo-fields', true );
    if ( ! is_array( $meta ) ) $meta = array();
    $current = isset( $meta['chatgpt_schema'] ) ? (string) $meta['chatgpt_schema'] : '';
    if ( $current === '' ) {
        wp_send_json_error( array( 'message' => 'No saved schema to modify.' ), 400 );
    }

    $decoded = json_decode( $current, true );
    if ( ! is_array( $decoded ) ) {
        wp_send_json_error( array( 'message' => 'Saved schema is not valid JSON; use Review suggested fix first.' ), 400 );
    }

    if ( ! wellweb_seo_schema_apply_suggestion_op( $decoded, $fix ) ) {
        wp_send_json_error( array( 'message' => 'Suggestion op not recognised or path not found.' ), 400 );
    }

    $proposed = (string) wp_json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

    $result = wellweb_seo_apply_schema_fix( $post_id, $proposed, 'mechanical', get_current_user_id() );
    if ( ! empty( $result['ok'] ) ) {
        wp_send_json_success( $result );
    }
    wp_send_json_error( $result, ! empty( $result['reverted'] ) ? 422 : 400 );
}


/**
 * Apply a single suggestion op to a decoded schema in place. Returns true
 * iff the op landed somewhere meaningful. The path syntax accepts `$.foo`,
 * `$.foo.bar`, and `$['@graph'][0].name`-style references — the same form
 * the validator emits.
 *
 * Lives in metabox-headers.php (the AJAX wrap) rather than schema-
 * validator.php because it's about the apply pipeline and only metabox-
 * driven callers use it; the validator stays a pure read-only ruleset.
 */
function wellweb_seo_schema_apply_suggestion_op( &$decoded, $fix ) {
    $segments = wellweb_seo_schema_path_segments( (string) $fix['path'] );
    if ( empty( $segments ) ) return false;
    $ref = &$decoded;
    // Walk all but the last segment. If a segment doesn't exist we bail
    // (mutating into a non-existent path would silently corrupt the
    // schema rather than fix it).
    $last = array_pop( $segments );
    foreach ( $segments as $seg ) {
        if ( ! is_array( $ref ) || ! array_key_exists( $seg, $ref ) ) {
            return false;
        }
        $ref = &$ref[ $seg ];
    }
    if ( ! is_array( $ref ) || ! array_key_exists( $last, $ref ) ) {
        // For set_field we accept the leaf not existing yet — creating
        // priceCurrency on a node that doesn't have one is a valid
        // suggestion. For truncate_field / format_date the leaf must
        // exist (we're modifying an existing value).
        if ( $fix['op'] !== 'set_field' ) return false;
    }

    switch ( $fix['op'] ) {
        case 'truncate_field':
            if ( ! is_string( $ref[ $last ] ) ) return false;
            $max = isset( $fix['max_length'] ) ? (int) $fix['max_length'] : 5000;
            if ( $max <= 0 ) return false;
            $ref[ $last ] = function_exists( 'mb_substr' )
                ? mb_substr( $ref[ $last ], 0, $max, 'UTF-8' )
                : substr( $ref[ $last ], 0, $max );
            return true;

        case 'set_field':
            if ( ! array_key_exists( 'value', $fix ) ) return false;
            $ref[ $last ] = $fix['value'];
            return true;

        case 'format_date':
            if ( ! is_string( $ref[ $last ] ) ) return false;
            $ts = @strtotime( $ref[ $last ] );
            if ( ! $ts ) return false;
            $ref[ $last ] = gmdate( 'c', $ts );
            return true;
    }
    return false;
}


/**
 * Crude path parser — converts the validator's JSONPath-ish strings into
 * an ordered list of array keys. Handles `$.foo`, `$.foo.bar`,
 * `$['@graph']`, `$['@graph'][0]`, and mixed forms. Strict by design: any
 * malformed segment short-circuits to an empty list so the caller refuses
 * the op rather than guess.
 */
function wellweb_seo_schema_path_segments( $path ) {
    $path = trim( $path );
    if ( $path === '' || $path[0] !== '$' ) return array();
    $rest = substr( $path, 1 );
    $segments = array();
    while ( $rest !== '' ) {
        if ( $rest[0] === '.' ) {
            $rest = substr( $rest, 1 );
            $end = strcspn( $rest, ".[" );
            if ( $end === 0 ) return array();
            $segments[] = substr( $rest, 0, $end );
            $rest = substr( $rest, $end );
            continue;
        }
        if ( $rest[0] === '[' ) {
            $close = strpos( $rest, ']' );
            if ( $close === false ) return array();
            $inner = substr( $rest, 1, $close - 1 );
            // Quoted key, e.g. ['@graph']
            if ( strlen( $inner ) >= 2 && ( $inner[0] === "'" || $inner[0] === '"' ) && substr( $inner, -1 ) === $inner[0] ) {
                $segments[] = substr( $inner, 1, -1 );
            } elseif ( ctype_digit( $inner ) ) {
                $segments[] = (int) $inner;
            } else {
                return array();
            }
            $rest = substr( $rest, $close + 1 );
            continue;
        }
        return array();
    }
    return $segments;
}


// AJAX: dismiss one of the two stale-prone schema notices in the SEO Headers
// metabox. The dismissal is per-schema-content — we md5() the current saved
// chatgpt_schema and store it under _wellweb_seo_notice_dismissed_schema_hash.
// As long as the schema stays the same, the metabox suppresses BOTH notices
// (front-end renderer + save-time validator). Saving a new schema changes
// the hash, so the dismissal naturally invalidates and the notices re-appear.
//
// The `kind` parameter still flushes the underlying state for immediate
// visual feedback (the transient or the validation meta) so the notice
// disappears right away even before the dismiss-hash check kicks in on the
// next page render.
add_action( 'wp_ajax_wellweb_seo_dismiss_schema_notice', 'wellweb_seo_ajax_dismiss_schema_notice' );
function wellweb_seo_ajax_dismiss_schema_notice() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_dismiss_schema_notice' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
    }
    $post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
    }
    $kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';

    // Record the dismissal against the current schema content. Both kinds
    // share the same dismiss hash because Phase B made the two parsers
    // agree — they're tracking the same underlying state now.
    $meta = get_post_meta( $post_id, 'wellweb-seo-fields', true );
    $schema = ( is_array( $meta ) && ! empty( $meta['chatgpt_schema'] ) ) ? (string) $meta['chatgpt_schema'] : '';
    update_post_meta( $post_id, '_wellweb_seo_notice_dismissed_schema_hash', md5( $schema ) );

    if ( $kind === 'transient' ) {
        if ( class_exists( 'WellWebJsonLd' ) && method_exists( 'WellWebJsonLd', 'clear_invalid_schema_flag_public' ) ) {
            WellWebJsonLd::clear_invalid_schema_flag_public( $post_id );
        } else {
            delete_transient( 'wellweb_seo_invalid_schema_' . $post_id );
        }
        wp_send_json_success();
    }
    if ( $kind === 'validation' ) {
        if ( defined( 'WELLWEB_SEO_VALIDATION_META_KEY' ) ) {
            delete_post_meta( $post_id, WELLWEB_SEO_VALIDATION_META_KEY );
        } else {
            delete_post_meta( $post_id, '_wellweb_seo_validation_issues' );
        }
        wp_send_json_success();
    }
    wp_send_json_error( array( 'message' => 'Unknown notice kind' ), 400 );
}


// AJAX: clear a malformed AI schema from storage. The notice surfaces this
// action only when the validator reports JSON_INVALID — i.e. the saved
// chatgpt_schema can't be parsed at all and the live page is already
// rendering without it. Wipes the chatgpt_schema key + its timestamp + the
// notice state so the user gets back to a clean baseline in one click.
add_action( 'wp_ajax_wellweb_seo_clear_chatgpt_schema', 'wellweb_seo_ajax_clear_chatgpt_schema' );
function wellweb_seo_ajax_clear_chatgpt_schema() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_dismiss_schema_notice' ) ) {
        wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
    }
    $post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
    }
    $meta = get_post_meta( $post_id, 'wellweb-seo-fields', true );
    if ( ! is_array( $meta ) ) {
        $meta = array();
    }
    $meta['chatgpt_schema'] = '';
    $meta['chatgpt_schema_timestamp'] = '';
    update_post_meta( $post_id, 'wellweb-seo-fields', $meta );

    // Clear the dependent state so both notices stop firing immediately.
    if ( defined( 'WELLWEB_SEO_VALIDATION_META_KEY' ) ) {
        delete_post_meta( $post_id, WELLWEB_SEO_VALIDATION_META_KEY );
    } else {
        delete_post_meta( $post_id, '_wellweb_seo_validation_issues' );
    }
    if ( class_exists( 'WellWebJsonLd' ) && method_exists( 'WellWebJsonLd', 'clear_invalid_schema_flag_public' ) ) {
        WellWebJsonLd::clear_invalid_schema_flag_public( $post_id );
    } else {
        delete_transient( 'wellweb_seo_invalid_schema_' . $post_id );
    }
    // Reset the dismiss-hash so a future broken schema is surfaced afresh.
    delete_post_meta( $post_id, '_wellweb_seo_notice_dismissed_schema_hash' );

    wp_send_json_success();
}




// AI-generated schema (chatgpt_schema) is folded into the unified @graph by
// includes/json-ld.php — no separate wp_head emission.
/**
 * The per-page facts, folded into the one SEO box: Redirect, and any row an
 * add-on adds through `wellweb_seo_page_facts_rows`.
 *
 * These were sidebar metaboxes — two more boxes about the same page, each with
 * its own at-a-glance position and its own visual language. Here each is one
 * collapsed line whose summary carries the fact ("Redirect · 301"), and the
 * working UI only exists once it is open.
 * The editors, save handlers and scripts are the originals, unchanged — this
 * is placement, not a rewrite.
 *
 * @param WP_Post|mixed $object The post being edited; term screens get nothing
 *                              (neither fact exists for a term).
 * @return void
 */
function wellweb_seo_render_page_facts( $object ) {
    if ( ! $object instanceof WP_Post ) {
        return;
    }

    // ── Redirect ─────────────────────────────────────────────────────────
    // An Advanced row (docs/design/12d), not a collapsed status line: the
    // state is one word, and the control that changes it is the editor's own
    // toggle — putting a second toggle in front of it would be two switches
    // for one setting, which is how they end up disagreeing.
    $redirect      = get_post_meta( $object->ID, 'wellweb-seo-redirect', true );
    $redirect_on   = is_array( $redirect ) && ! empty( $redirect['code'] );
    $redirect_word = $redirect_on
        /* translators: %s: the HTTP status code, e.g. 301. */
        ? sprintf( __( 'on · %s', 'wellweb-seo' ), (string) $redirect['code'] )
        : __( 'off', 'wellweb-seo' );
    ?>
    <div class="wpds-adv-row">
      <div class="wpds-adv-row__label">
        <?php esc_html_e( 'Redirect', 'wellweb-seo' ); ?>
        <span class="wpds-hint"><?php esc_html_e( 'Also in the editor sidebar', 'wellweb-seo' ); ?></span>
      </div>
      <?php
      // One line: the switch, the state in a word, then what it does — the
      // shape 12d gives every Advanced row. It used to stack the badge and
      // the sentence above the editor, so the row read as three separate
      // things about one setting. The editor's own wrapper is dropped with
      // `display: contents` (see wpds.css) so its toggle joins this line and
      // its configuration falls to a line of its own underneath.
      ?>
      <div class="wpds-cluster wellweb-redirect-row">
        <?php wellweb_seoredirect_meta_editor( $object ); ?>
        <span class="wpds-badge wpds-badge--<?php echo $redirect_on ? 'warn wpds-badge--dot' : 'ghost'; ?>">
          <?php echo esc_html( $redirect_word ); ?>
        </span>
        <span class="wpds-muted wpds-fs-12"><?php esc_html_e( 'Redirect this URL elsewhere when unpublished.', 'wellweb-seo' ); ?></span>
      </div>
    </div>
    <?php

    // ── Rows an add-on adds ─────────────────────────────────────────────
    /** This action is documented in includes/hooks.php */
    do_action( 'wellweb_seo_page_facts_rows', $object );
    ?>
    <?php
}
