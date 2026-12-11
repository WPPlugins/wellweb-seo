<?php
/**
 * The SEO column in the posts list: one badge per row, linking into the page's
 * own SEO box. It shows the content score where a scan has written one, and
 * otherwise what the page's saved fields say.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

// Initialize quick edit functionality
add_action( 'admin_init', 'wellweb_seo_quick_edit_init' );
function wellweb_seo_quick_edit_init() {
    $isOn = (bool) get_option( 'wellweb-seo-toggle', true );
    
    if ( ! $isOn ) return;
    
    // Get enabled post types
    $active_json = get_option( 'wellweb-seo-post-types', '[]' );
    $active = json_decode( $active_json, true );
    
    // Default to post and page if nothing is set
    if ( empty( $active ) ) {
        $active = array( 'post', 'page' );
    }
    
    foreach ( $active as $post_type ) {
        // Add custom column
        add_filter( "manage_{$post_type}_posts_columns", 'wellweb_seo_add_schema_column' );
        add_action( "manage_{$post_type}_posts_custom_column", 'wellweb_seo_score_column_content', 10, 2 );
        add_filter( "manage_edit-{$post_type}_sortable_columns", 'wellweb_seo_score_sortable_column' );
    }
    
    // Handle SEO score column sorting
    add_action( 'pre_get_posts', 'wellweb_seo_score_orderby' );
}

// ONE plugin column (docs/plans/the-redesign.md §7). There were several: score,
// schema size, and a GSC verdict that read Fail thirteen times down the screen. A list table is where
// you notice something, not where you fix it — schema size, GSC verdict and
// last-checked belong on the page's own panel, which the badge links to.
function wellweb_seo_add_schema_column( $columns ) {
    $new_columns = array();

    foreach ( $columns as $key => $value ) {
        $new_columns[ $key ] = $value;
        if ( $key === 'title' ) {
            $new_columns['wellweb_seo_score'] = esc_html__( 'SEO', 'wellweb-seo' );
        }
    }

    return $new_columns;
}


// Sorting by the SEO column. Rows without a score stay in the list, after the
// scored ones: setting `meta_key` on the query (what this did before) is an
// inner join, and it emptied the list on every site that has no scores.
function wellweb_seo_score_orderby( $query ) {
    if ( ! is_admin() || ! $query->is_main_query() ) return;
    if ( $query->get( 'orderby' ) !== 'wellweb_seo_score' ) return;

    $query->set( 'wellweb_seo_score_sort', strtoupper( (string) $query->get( 'order' ) ) === 'DESC' ? 'DESC' : 'ASC' );
    add_filter( 'posts_clauses', 'wellweb_seo_score_sort_clauses', 10, 2 );
}

function wellweb_seo_score_sort_clauses( $clauses, $query ) {
    $dir = $query->get( 'wellweb_seo_score_sort' );
    if ( $dir !== 'ASC' && $dir !== 'DESC' ) {
        return $clauses;
    }

    global $wpdb;
    $clauses['join']   .= $wpdb->prepare(
        " LEFT JOIN {$wpdb->postmeta} AS wwseo_score ON ( wwseo_score.post_id = {$wpdb->posts}.ID AND wwseo_score.meta_key = %s )",
        '_wellweb_seo_score'
    );
    $clauses['orderby'] = "( wwseo_score.meta_value IS NULL ) ASC, CAST( wwseo_score.meta_value AS DECIMAL(5,1) ) {$dir}, {$wpdb->posts}.post_title ASC";
    if ( empty( $clauses['groupby'] ) ) {
        $clauses['groupby'] = "{$wpdb->posts}.ID";
    }
    return $clauses;
}

/**
 * What a page without a score shows in the SEO column: plain facts read from
 * its saved fields.
 *
 * @param mixed $meta The `wellweb-seo-fields` post meta.
 * @return array{state:string,label:string,tooltip:string}
 */
function wellweb_seo_column_facts( $meta ) {
    $meta  = is_array( $meta ) ? $meta : array();
    $first = function ( $key ) use ( $meta ) {
        if ( empty( $meta[ $key ] ) ) {
            return '';
        }
        $value = is_array( $meta[ $key ] ) ? reset( $meta[ $key ] ) : $meta[ $key ];
        return is_string( $value ) ? trim( $value ) : '';
    };

    $schema = $first( 'chatgpt_schema' ) !== ''
        ? __( 'Schema: your own.', 'wellweb-seo' )
        : __( 'Schema: automatic.', 'wellweb-seo' );

    $robots = strtolower( $first( 'robots' ) );
    if ( strpos( $robots, 'noindex' ) !== false || preg_match( '/\bnone\b/', $robots ) ) {
        return array(
            'state'   => 'warn',
            'label'   => __( 'Noindex', 'wellweb-seo' ),
            'tooltip' => __( 'Search engines are told not to index this page.', 'wellweb-seo' ),
        );
    }

    $title = $first( 'title' ) !== '';
    $desc  = $first( 'description' ) !== '';

    if ( $title && $desc ) {
        return array(
            'state'   => 'success',
            'label'   => __( 'Written', 'wellweb-seo' ),
            'tooltip' => __( 'Title and description written by you.', 'wellweb-seo' ) . ' ' . $schema,
        );
    }
    if ( $title ) {
        return array(
            'state'   => 'info',
            'label'   => __( 'Title only', 'wellweb-seo' ),
            'tooltip' => __( 'Title written by you. The description comes from the excerpt.', 'wellweb-seo' ) . ' ' . $schema,
        );
    }
    if ( $desc ) {
        return array(
            'state'   => 'info',
            'label'   => __( 'Description only', 'wellweb-seo' ),
            'tooltip' => __( 'Description written by you. The title comes from your title formula.', 'wellweb-seo' ) . ' ' . $schema,
        );
    }
    return array(
        'state'   => 'neutral',
        'label'   => __( 'Automatic', 'wellweb-seo' ),
        'tooltip' => __( 'The title comes from your title formula and the description from the excerpt.', 'wellweb-seo' ) . ' ' . $schema,
    );
}

// One state per row, linking into the page's own panel — where schema size,
// GSC verdict and last-checked actually live.
function wellweb_seo_score_column_content( $column_name, $post_id ) {
    if ( $column_name !== 'wellweb_seo_score' ) {
        return;
    }

    $edit = get_edit_post_link( $post_id );
    $url  = $edit ? $edit . '#wellweb-seoheader' : '';

    $score = get_post_meta( $post_id, '_wellweb_seo_score', true );

    if ( $score !== '' && $score !== false ) {
        $score = intval( $score );
        if ( $score >= 90 )      { $state = 'success'; }
        elseif ( $score >= 75 )  { $state = 'info';    }
        elseif ( $score >= 60 )  { $state = 'warn';    }
        else                     { $state = 'error';   }

        /* translators: %d: the post's SEO score out of 100. */
        $tooltip = sprintf( __( 'SEO score %d/100 — open the page for details', 'wellweb-seo' ), $score );
        $badge   = wellweb_seo_status_badge( $state, (string) $score, array(
            'tooltip' => $tooltip,
            'class'   => 'wellweb-seo-score-badge',
        ) );
    } else {
        $facts = wellweb_seo_column_facts( get_post_meta( $post_id, 'wellweb-seo-fields', true ) );
        $badge = wellweb_seo_status_badge( $facts['state'], $facts['label'], array(
            'tooltip' => $facts['tooltip'],
            'class'   => 'wellweb-seo-score-badge',
        ) );
    }

    // The badge carries its own colour, so the anchor must not repaint it or
    // underline it on hover — `.wellweb-seo-score-link` is the one rule that
    // says so, and it lives in wpds.css beside the badge.
    if ( $url ) {
        echo '<a class="wellweb-seo-score-link" href="' . esc_url( $url ) . '">' . wp_kses_post( $badge ) . '</a>';
    } else {
        echo wp_kses_post( $badge );
    }
}

// Make SEO score column sortable
function wellweb_seo_score_sortable_column( $columns ) {
    $columns['wellweb_seo_score'] = 'wellweb_seo_score';
    return $columns;
}


