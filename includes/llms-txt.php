<?php
/**
 * llms.txt generator (free).
 *
 * Serves /llms.txt — a plain-text map of the site's key content for AI engines
 * (https://llmstxt.org): the site name, its tagline, then one section per public
 * post type listing title, URL and a one-line description from the SEO fields.
 * Off by default; switched on from Traffic → Sitemap.
 *
 * Moved out of the Pro add-on in 2.31.0: it reads the site's own database and
 * spends nothing of ours, so it is free (see ARCHITECTURE.md, "What is paid").
 *
 * Every name here is NEW. Add-on builds up to 2.30.x still declare
 * wellweb_seo_llms_txt_serve(), wellweb_seo_build_llms_txt() and the
 * WELLWEB_SEO_LLMS_TXT_OPTION constant; reusing any of them would fatal (or
 * warn) on every site that updates core before the add-on. The option name
 * itself is shared on purpose, so an existing "on" setting carries over.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WELLWEB_SEO_LLMSTXT_OPTION    = 'wellweb-seo-llms-txt-enabled';
const WELLWEB_SEO_LLMSTXT_GROUP     = 'wellweb-seo-llms-txt';
const WELLWEB_SEO_LLMSTXT_TRANSIENT = 'wellweb_seo_llmstxt';

/**
 * The path /llms.txt is served at, relative to the server root.
 *
 * Derived from home_url() so a site installed at example.com/blog/ answers on
 * /blog/llms.txt rather than only on a /llms.txt it does not own.
 */
function wellweb_seo_llmstxt_path() {
	$path = (string) wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH );
	return $path !== '' ? $path : '/llms.txt';
}

add_action( 'parse_request', 'wellweb_seo_llmstxt_serve', 1 );
function wellweb_seo_llmstxt_serve( $wp ) {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path = (string) wp_parse_url( (string) $uri, PHP_URL_PATH );
	if ( $path === '' || $path !== wellweb_seo_llmstxt_path() ) {
		return;
	}
	if ( ! get_option( WELLWEB_SEO_LLMSTXT_OPTION, false ) ) {
		return; // let WordPress 404
	}

	$body = get_transient( WELLWEB_SEO_LLMSTXT_TRANSIENT );
	if ( ! is_string( $body ) || $body === '' ) {
		$body = wellweb_seo_llmstxt_build();
		set_transient( WELLWEB_SEO_LLMSTXT_TRANSIENT, $body, 12 * HOUR_IN_SECONDS );
	}

	status_header( 200 );
	header( 'Content-Type: text/plain; charset=UTF-8' );
	// Cacheable by a CDN for an hour; our own transient already absorbs repeat
	// builds, so there is no reason to send every bot through PHP.
	header( 'Cache-Control: public, max-age=3600' );
	// The file is for AI engines to read, not a page to rank in search results.
	header( 'X-Robots-Tag: noindex' );
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text, every line built by wellweb_seo_llmstxt_line().
	exit;
}

/**
 * Post types to list: every public, viewable type except attachments.
 * Pages first, then the rest by label.
 *
 * @return WP_Post_Type[]
 */
function wellweb_seo_llmstxt_post_types() {
	$types = get_post_types( array( 'public' => true ), 'objects' );
	unset( $types['attachment'] );
	if ( function_exists( 'is_post_type_viewable' ) ) {
		$types = array_filter( $types, 'is_post_type_viewable' );
	}

	uasort( $types, function ( $a, $b ) {
		if ( $a->name === 'page' ) {
			return -1;
		}
		if ( $b->name === 'page' ) {
			return 1;
		}
		return strcasecmp( $a->labels->name, $b->labels->name );
	} );

	/**
	 * Filter the post types listed in /llms.txt.
	 *
	 * @param WP_Post_Type[] $types Keyed by post type name.
	 */
	return (array) apply_filters( 'wellweb_seo_llms_txt_post_types', $types );
}

/**
 * Is this post marked noindex in its SEO fields? `none` means noindex,nofollow.
 */
function wellweb_seo_llmstxt_is_noindex( $meta ) {
	if ( ! is_array( $meta ) || empty( $meta['robots'] ) ) {
		return false;
	}
	$robots = strtolower( (string) ( (array) $meta['robots'] )[0] );
	$parts  = array_map( 'trim', explode( ',', $robots ) );
	return in_array( 'noindex', $parts, true ) || in_array( 'none', $parts, true );
}

/**
 * Build the llms.txt content.
 */
function wellweb_seo_llmstxt_build() {
	$out  = '# ' . wellweb_seo_llmstxt_line( get_bloginfo( 'name' ) ) . "\n\n";
	$desc = wellweb_seo_llmstxt_line( get_bloginfo( 'description' ) );
	if ( $desc !== '' ) {
		$out .= '> ' . $desc . "\n\n";
	}

	/** Filter how many entries each post type section lists. */
	$limit = max( 1, (int) apply_filters( 'wellweb_seo_llms_txt_limit', 50 ) );

	// Shop plumbing pages tell an AI engine nothing about the business.
	$skip = array();
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $wc_page ) {
			$skip[] = (int) wc_get_page_id( $wc_page );
		}
	}
	$skip  = array_values( array_filter( $skip, function ( $id ) { return $id > 0; } ) );
	$front = get_option( 'show_on_front' ) === 'page' ? (int) get_option( 'page_on_front' ) : 0;

	foreach ( wellweb_seo_llmstxt_post_types() as $type ) {
		$args = array(
			'post_type'              => $type->name,
			'post_status'            => 'publish',
			'has_password'           => false,
			'posts_per_page'         => $limit,
			'orderby'                => $type->hierarchical ? 'menu_order title' : 'date',
			'order'                  => $type->hierarchical ? 'ASC' : 'DESC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'ignore_sticky_posts'    => true,
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- at most the three WooCommerce utility pages (cart, checkout, account), on a result cached by the caller.
			'post__not_in'           => $skip,
		);
		// Same filter the sitemap uses, so noindex posts don't use up the limit.
		if ( function_exists( 'wellweb_seoheaders_sitemap_exclude_noindex' ) ) {
			$args = wellweb_seoheaders_sitemap_exclude_noindex( $args, $type->name );
		}

		$lines = array();
		foreach ( get_posts( $args ) as $post ) {
			$meta = get_post_meta( $post->ID, 'wellweb-seo-fields', true );
			if ( wellweb_seo_llmstxt_is_noindex( $meta ) ) {
				continue;
			}
			$title = wellweb_seo_llmstxt_line( get_the_title( $post ) );
			if ( $title === '' ) {
				continue;
			}
			$blurb = '';
			if ( is_array( $meta ) && ! empty( $meta['description'] ) ) {
				$blurb = (string) ( (array) $meta['description'] )[0];
			}
			if ( $blurb === '' ) {
				$blurb = $post->post_excerpt !== '' ? $post->post_excerpt : wp_trim_words( strip_shortcodes( $post->post_content ), 30, '…' );
			}
			$blurb = wellweb_seo_llmstxt_line( $blurb );
			$line  = '- [' . $title . '](' . get_permalink( $post ) . ')' . ( $blurb !== '' ? ': ' . $blurb : '' );
			if ( $post->ID === $front ) {
				array_unshift( $lines, $line ); // the home page leads its section
			} else {
				$lines[] = $line;
			}
		}

		if ( $lines ) {
			$out .= '## ' . wellweb_seo_llmstxt_line( $type->labels->name ) . "\n" . implode( "\n", $lines ) . "\n\n";
		}
	}

	return rtrim( $out ) . "\n";
}

/**
 * Collapse to one line of plain text. Square brackets would break the
 * Markdown link syntax the file uses, so they become parentheses.
 */
function wellweb_seo_llmstxt_line( $text ) {
	$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = strtr( $text, array( '[' => '(', ']' => ')' ) );
	return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * Drop the cached file whenever something it lists could have changed.
 */
foreach ( array( 'save_post', 'deleted_post', 'update_option_' . WELLWEB_SEO_LLMSTXT_OPTION, 'update_option_blogname', 'update_option_blogdescription', 'update_option_permalink_structure' ) as $wellweb_seo_llmstxt_hook ) {
	add_action( $wellweb_seo_llmstxt_hook, 'wellweb_seo_llmstxt_flush' );
}
unset( $wellweb_seo_llmstxt_hook );

function wellweb_seo_llmstxt_flush() {
	delete_transient( WELLWEB_SEO_LLMSTXT_TRANSIENT );
}

/**
 * Things that would stop our /llms.txt from being the one visitors get.
 *
 * @return string[] Human-readable warnings, already translated.
 */
function wellweb_seo_llmstxt_conflicts() {
	$warnings = array();

	// A real file wins: the web server serves it before WordPress ever runs.
	if ( ! function_exists( 'get_home_path' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	if ( file_exists( trailingslashit( get_home_path() ) . 'llms.txt' ) ) {
		$warnings[] = __( 'There is an llms.txt file in your site\'s root folder. Your web server sends that file instead of this one. Delete or rename it to use the generated version.', 'wellweb-seo' );
	}

	// Other SEO plugins that can generate llms.txt. We can't tell whether their
	// option is on, so this only names them.
	$others = array();
	if ( defined( 'WPSEO_VERSION' ) ) {
		$others[] = 'Yoast SEO';
	}
	if ( defined( 'RANK_MATH_VERSION' ) ) {
		$others[] = 'Rank Math';
	}
	if ( defined( 'AIOSEO_VERSION' ) ) {
		$others[] = 'All in One SEO';
	}
	if ( $others ) {
		$warnings[] = sprintf(
			/* translators: %s: comma-separated plugin names */
			__( '%s can also generate llms.txt. Switch it off in that plugin so the two don\'t compete for the same address.', 'wellweb-seo' ),
			implode( ', ', $others )
		);
	}

	return $warnings;
}

add_action( 'admin_init', 'wellweb_seo_llmstxt_register_setting' );
function wellweb_seo_llmstxt_register_setting() {
	register_setting( WELLWEB_SEO_LLMSTXT_GROUP, WELLWEB_SEO_LLMSTXT_OPTION, array(
		'type'              => 'boolean',
		'sanitize_callback' => 'rest_sanitize_boolean',
		'default'           => false,
	) );
}

/**
 * Settings section on the Sitemap screen. Its own form, posting to options.php:
 * the rest of that screen autosaves over AJAX and does not sit in a <form>.
 */
function wellweb_seo_llmstxt_settings_section() {
	$on        = (bool) get_option( WELLWEB_SEO_LLMSTXT_OPTION, false );
	$url       = home_url( '/llms.txt' );
	$conflicts = $on ? wellweb_seo_llmstxt_conflicts() : array();
	?>
	<div id="wellweb-seo-llms-txt">
		<h3 class="wellweb-section-head"><?php esc_html_e( 'llms.txt', 'wellweb-seo' ); ?></h3>
		<p class="wpds-hint wpds-mb-4">
			<?php esc_html_e( 'A plain-text list of your pages, posts and products, with a one-line description of each, for AI tools like ChatGPT and Perplexity to read. Descriptions come from your SEO fields. Password-protected and noindex pages are left out.', 'wellweb-seo' ); ?>
		</p>

		<?php foreach ( $conflicts as $warning ) : ?>
			<div class="wpds-notice wpds-notice--warn wpds-mb-3"><?php echo esc_html( $warning ); ?></div>
		<?php endforeach; ?>

		<form method="post" action="options.php">
			<?php settings_fields( WELLWEB_SEO_LLMSTXT_GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( WELLWEB_SEO_LLMSTXT_OPTION ); ?>" value="0" />
			<label class="ww-field" for="wellweb-seo-llms-txt-toggle">
				<input type="checkbox" id="wellweb-seo-llms-txt-toggle" name="<?php echo esc_attr( WELLWEB_SEO_LLMSTXT_OPTION ); ?>" value="1" <?php checked( $on ); ?> />
				<span><?php esc_html_e( 'Serve llms.txt', 'wellweb-seo' ); ?></span>
			</label>
			<?php if ( $on ) : ?>
				<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener" class="wpds-ms-2"><?php esc_html_e( 'View llms.txt ↗', 'wellweb-seo' ); ?></a>
			<?php endif; ?>
			<div class="wpds-mt-3">
				<button type="submit" class="wpds-btn"><?php esc_html_e( 'Save', 'wellweb-seo' ); ?></button>
			</div>
		</form>
	</div>
	<?php
}
