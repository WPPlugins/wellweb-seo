<?php
/**
 * Sanitizers for the Brand screen's company, person and site-name settings.
 *
 * Their own file so the schema tests can load them without the rest of
 * functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * A single URL field on the Brand screen: http or https, or a path on this
 * site. esc_url_raw() rather than a text filter, which lets any scheme through
 * and strips percent-encoded characters.
 *
 * @param mixed $value
 * @return string
 */
function wellweb_seo_sanitize_brand_url( $value ) {
    $value = is_scalar( $value ) ? trim( (string) $value ) : '';
    return $value === '' ? '' : esc_url_raw( $value, array( 'http', 'https' ) );
}

/**
 * A list of profile URLs (sameAs), typed one per line. Split the way
 * WellWebJsonLd::parse_url_list() reads it back, each entry cleaned as a URL,
 * and stored one per line again.
 *
 * @param mixed $value
 * @return string
 */
function wellweb_seo_sanitize_brand_url_list( $value ) {
    $urls = array();
    foreach ( (array) preg_split( '/[\s,]+/', is_scalar( $value ) ? (string) $value : '' ) as $url ) {
        $url = wellweb_seo_sanitize_brand_url( $url );
        if ( $url !== '' ) {
            $urls[] = $url;
        }
    }
    return implode( "\n", array_values( array_unique( $urls ) ) );
}

/**
 * One flat Brand field, cleaned by what it is.
 *
 * @param mixed  $value
 * @param string $type 'url' | 'urls' | 'email' | 'int' | 'lines' | 'text'
 * @return string|int
 */
function wellweb_seo_sanitize_brand_field( $value, $type ) {
    switch ( $type ) {
        case 'url':
            return wellweb_seo_sanitize_brand_url( $value );
        case 'urls':
            return wellweb_seo_sanitize_brand_url_list( $value );
        case 'email':
            return sanitize_email( (string) $value );
        case 'int':
            return trim( (string) $value ) === '' ? '' : absint( $value );
        case 'lines':
            return sanitize_textarea_field( (string) $value );
        default:
            return sanitize_text_field( (string) $value );
    }
}

/**
 * The Brand screen's company settings. Each flat field is cleaned by its type:
 * URLs as URLs, the email as an email, the one-per-line fields as lines
 * (sanitize_text_field() would fold the lines into one) and the rest as text;
 * contact_points and offices are lists of rows, re-numbered from 0 and
 * with empty rows dropped. The type is one of the offered schema types.
 *
 * @param mixed $value Posted value.
 * @return array
 */
function wellweb_seo_sanitize_company( $value ) {
    if ( ! is_array( $value ) ) {
        return array();
    }
    $types = array(
        'url'           => 'url',
        'logo'          => 'url',
        'sameAs'        => 'urls',
        'email'         => 'email',
        'description'   => 'lines',
        'alternateName' => 'lines',
    );
    $lists     = array(
        'contact_points' => array( 'contactType', 'telephone', 'email', 'availableLanguage' ),
        'offices'        => array( 'name', 'streetAddress', 'addressLocality', 'postalCode', 'addressCountry', 'telephone' ),
    );
    $clean = array();

    foreach ( $value as $key => $field ) {
        $key = (string) $key;
        if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9_]*$/', $key ) ) {
            continue;
        }
        if ( isset( $lists[ $key ] ) ) {
            $rows = array();
            foreach ( (array) $field as $row ) {
                if ( ! is_array( $row ) ) {
                    continue;
                }
                $out = array();
                foreach ( $lists[ $key ] as $name ) {
                    $v = sanitize_text_field( (string) ( $row[ $name ] ?? '' ) );
                    $out[ $name ] = $name === 'email' ? sanitize_email( $v ) : $v;
                }
                if ( implode( '', $out ) !== '' ) {
                    $rows[] = $out;
                }
            }
            $clean[ $key ] = $rows;
            continue;
        }
        if ( is_array( $field ) ) {
            continue;
        }
        $clean[ $key ] = wellweb_seo_sanitize_brand_field( $field, $types[ $key ] ?? 'text' );
    }

    if ( isset( $clean['type'] ) && class_exists( 'WellWebJsonLd' )
        && ! in_array( $clean['type'], WellWebJsonLd::company_types(), true ) ) {
        unset( $clean['type'] );
    }
    if ( isset( $clean['foundingDate'] ) && ! preg_match( '/^\d{4}(-\d{2}(-\d{2})?)?$/', $clean['foundingDate'] ) ) {
        $clean['foundingDate'] = '';
    }
    return $clean;
}

/**
 * The Brand screen's person settings: a flat list of fields, each cleaned by
 * its type. A field this list does not name is kept as text rather than
 * dropped, so one an add-on adds survives a save.
 *
 * @param mixed $value Posted value.
 * @return array
 */
function wellweb_seo_sanitize_person( $value ) {
    if ( ! is_array( $value ) ) {
        return array();
    }
    $types = array(
        'id'                 => 'url',
        'url'                => 'url',
        'image_url'          => 'url',
        'worksFor_url'       => 'url',
        'worksFor_logo'      => 'url',
        'sameAs'             => 'urls',
        'contactPoint_email' => 'email',
        'image_width'        => 'int',
        'image_height'       => 'int',
        'description'        => 'lines',
        'knowsAbout'         => 'lines',
    );
    $clean = array();

    foreach ( $value as $key => $field ) {
        $key = (string) $key;
        if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9_]*$/', $key ) || is_array( $field ) ) {
            continue;
        }
        $clean[ $key ] = wellweb_seo_sanitize_brand_field( $field, $types[ $key ] ?? 'text' );
    }
    return $clean;
}

/**
 * WebSite name / alternateName — the site name Google shows in results.
 *
 * @param mixed $value Posted value.
 * @return array
 */
function wellweb_seo_sanitize_website( $value ) {
    $value = is_array( $value ) ? $value : array();
    return array(
        'name'          => sanitize_text_field( (string) ( $value['name'] ?? '' ) ),
        'alternateName' => sanitize_textarea_field( (string) ( $value['alternateName'] ?? '' ) ),
    );
}
