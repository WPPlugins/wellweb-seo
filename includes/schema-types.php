<?php
/**
 * The Schema.org types this plugin will generate, in one place.
 *
 * It was two places — the post editor's selector and the bulk sweep's — written
 * out longhand in both, nineteen types each, and they had already drifted: the
 * detector could return `SoftwareApplication` and `Book`, which neither list
 * offered, so a page detected as either could not be pinned to it by hand.
 *
 * ── What belongs here ───────────────────────────────────────────────────────
 *
 * Two kinds of type, and the distinction is the point of the grouping:
 *
 *   - **Types Google gives a rich result for.** These earn their place by
 *     changing what the page looks like in search. Product, FAQPage, Recipe,
 *     Event, JobPosting, HowTo, VideoObject, Course and the rest.
 *   - **Types that describe what the page IS.** AboutPage, ContactPage,
 *     CollectionPage, ProfilePage. No rich result, but they are the honest
 *     answer for most of a normal site, and offering only `WebPage` for all of
 *     them is why so many pages ended up marked as `Article`.
 *
 * What is NOT here: the long tail of schema.org. There are several hundred
 * types and a selector listing them is a worse tool than one listing sixty —
 * the cost of a missing type is one support request, and the cost of six
 * hundred is that nobody finds the right one. Anything absent can still be
 * written by hand in the manual editor, which accepts any valid JSON-LD.
 *
 * @package WellWeb_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Every offerable type, grouped for the selector.
 *
 * Group order is the order they appear. Within a group, the most commonly
 * wanted first rather than alphabetically — a list sorted for the machine reads
 * as a list nobody thought about.
 *
 * @return array<string,array<string,string>> Group label => ( type => label ).
 */
function wellweb_seo_schema_type_groups() {
    $groups = array(

        'page' => array(
            'label' => __( 'This page is…', 'wellweb-seo' ),
            'types' => array(
                'WebPage'           => __( 'WebPage — anything else', 'wellweb-seo' ),
                'AboutPage'         => __( 'AboutPage', 'wellweb-seo' ),
                'ContactPage'       => __( 'ContactPage', 'wellweb-seo' ),
                'CollectionPage'    => __( 'CollectionPage — a list of things', 'wellweb-seo' ),
                'ItemPage'          => __( 'ItemPage — one thing', 'wellweb-seo' ),
                'ProfilePage'       => __( 'ProfilePage', 'wellweb-seo' ),
                'SearchResultsPage' => __( 'SearchResultsPage', 'wellweb-seo' ),
                'CheckoutPage'      => __( 'CheckoutPage', 'wellweb-seo' ),
                'WebSite'           => __( 'WebSite — the site itself', 'wellweb-seo' ),
            ),
        ),

        'editorial' => array(
            'label' => __( 'Editorial', 'wellweb-seo' ),
            'types' => array(
                'Article'          => __( 'Article', 'wellweb-seo' ),
                'BlogPosting'      => __( 'BlogPosting', 'wellweb-seo' ),
                'NewsArticle'      => __( 'NewsArticle', 'wellweb-seo' ),
                'TechArticle'      => __( 'TechArticle', 'wellweb-seo' ),
                'ScholarlyArticle' => __( 'ScholarlyArticle', 'wellweb-seo' ),
                'Report'           => __( 'Report', 'wellweb-seo' ),
                'Review'           => __( 'Review', 'wellweb-seo' ),
            ),
        ),

        'commerce' => array(
            'label' => __( 'Commerce', 'wellweb-seo' ),
            'types' => array(
                'Product'       => __( 'Product', 'wellweb-seo' ),
                'ProductGroup'  => __( 'ProductGroup — a product with variants', 'wellweb-seo' ),
                'Offer'         => __( 'Offer', 'wellweb-seo' ),
                'AggregateOffer' => __( 'AggregateOffer', 'wellweb-seo' ),
                'Service'       => __( 'Service', 'wellweb-seo' ),
                'SoftwareApplication' => __( 'SoftwareApplication', 'wellweb-seo' ),
                'MobileApplication'   => __( 'MobileApplication', 'wellweb-seo' ),
                'WebApplication'      => __( 'WebApplication', 'wellweb-seo' ),
            ),
        ),

        'local' => array(
            'label' => __( 'Local business', 'wellweb-seo' ),
            'types' => array(
                'LocalBusiness'              => __( 'LocalBusiness — any of the below', 'wellweb-seo' ),
                'Store'                      => __( 'Store', 'wellweb-seo' ),
                'Restaurant'                 => __( 'Restaurant', 'wellweb-seo' ),
                'FoodEstablishment'          => __( 'FoodEstablishment — café, bakery, bar', 'wellweb-seo' ),
                'ProfessionalService'        => __( 'ProfessionalService', 'wellweb-seo' ),
                'HomeAndConstructionBusiness' => __( 'Home & construction', 'wellweb-seo' ),
                'HealthAndBeautyBusiness'    => __( 'Health & beauty', 'wellweb-seo' ),
                'MedicalBusiness'            => __( 'MedicalBusiness', 'wellweb-seo' ),
                'LegalService'               => __( 'LegalService', 'wellweb-seo' ),
                'FinancialService'           => __( 'FinancialService', 'wellweb-seo' ),
                'RealEstateAgent'            => __( 'RealEstateAgent', 'wellweb-seo' ),
                'AutomotiveBusiness'         => __( 'AutomotiveBusiness', 'wellweb-seo' ),
                'LodgingBusiness'            => __( 'LodgingBusiness — hotel, B&B', 'wellweb-seo' ),
                'EntertainmentBusiness'      => __( 'EntertainmentBusiness', 'wellweb-seo' ),
                'SportsActivityLocation'     => __( 'SportsActivityLocation — gym, club', 'wellweb-seo' ),
                'TrainingBusiness'           => __( 'TrainingBusiness', 'wellweb-seo' ),
                'TravelAgency'               => __( 'TravelAgency', 'wellweb-seo' ),
                'ChildCare'                  => __( 'ChildCare', 'wellweb-seo' ),
            ),
        ),

        'events' => array(
            'label' => __( 'Events', 'wellweb-seo' ),
            'types' => array(
                'Event'          => __( 'Event', 'wellweb-seo' ),
                'BusinessEvent'  => __( 'BusinessEvent', 'wellweb-seo' ),
                'EducationEvent' => __( 'EducationEvent — class, workshop', 'wellweb-seo' ),
                'MusicEvent'     => __( 'MusicEvent', 'wellweb-seo' ),
                'SportsEvent'    => __( 'SportsEvent', 'wellweb-seo' ),
                'TheaterEvent'   => __( 'TheaterEvent', 'wellweb-seo' ),
                'Festival'       => __( 'Festival', 'wellweb-seo' ),
            ),
        ),

        'help' => array(
            'label' => __( 'Help & how-to', 'wellweb-seo' ),
            'types' => array(
                'FAQPage' => __( 'FAQPage', 'wellweb-seo' ),
                'QAPage'  => __( 'QAPage — one question, many answers', 'wellweb-seo' ),
                'HowTo'   => __( 'HowTo', 'wellweb-seo' ),
                'Recipe'  => __( 'Recipe', 'wellweb-seo' ),
                'Course'  => __( 'Course', 'wellweb-seo' ),
            ),
        ),

        'people' => array(
            'label' => __( 'People & organisations', 'wellweb-seo' ),
            'types' => array(
                'Person'                   => __( 'Person', 'wellweb-seo' ),
                'Organization'             => __( 'Organization', 'wellweb-seo' ),
                'Corporation'              => __( 'Corporation', 'wellweb-seo' ),
                'NGO'                      => __( 'NGO — non-profit', 'wellweb-seo' ),
                'EducationalOrganization'  => __( 'EducationalOrganization', 'wellweb-seo' ),
                'GovernmentOrganization'   => __( 'GovernmentOrganization', 'wellweb-seo' ),
                'SportsOrganization'       => __( 'SportsOrganization', 'wellweb-seo' ),
                'JobPosting'               => __( 'JobPosting', 'wellweb-seo' ),
            ),
        ),

        'media' => array(
            'label' => __( 'Media', 'wellweb-seo' ),
            'types' => array(
                'VideoObject'    => __( 'VideoObject', 'wellweb-seo' ),
                'ImageObject'    => __( 'ImageObject', 'wellweb-seo' ),
                'AudioObject'    => __( 'AudioObject', 'wellweb-seo' ),
                'PodcastEpisode' => __( 'PodcastEpisode', 'wellweb-seo' ),
                'MusicRecording' => __( 'MusicRecording', 'wellweb-seo' ),
                'Book'           => __( 'Book', 'wellweb-seo' ),
                'Movie'          => __( 'Movie', 'wellweb-seo' ),
                'TVSeries'       => __( 'TVSeries', 'wellweb-seo' ),
                'Game'           => __( 'Game', 'wellweb-seo' ),
            ),
        ),

        'places' => array(
            'label' => __( 'Places & travel', 'wellweb-seo' ),
            'types' => array(
                'Place'              => __( 'Place', 'wellweb-seo' ),
                'TouristAttraction'  => __( 'TouristAttraction', 'wellweb-seo' ),
                'TouristDestination' => __( 'TouristDestination', 'wellweb-seo' ),
                'Hotel'              => __( 'Hotel', 'wellweb-seo' ),
                'Trip'               => __( 'Trip — an itinerary', 'wellweb-seo' ),
            ),
        ),
    );

    /**
     * Filter the offerable Schema.org types.
     *
     * For a site with a type this list does not cover — there are several
     * hundred in schema.org and this is sixty — rather than editing the plugin.
     *
     * @param array $groups Group key => { label, types }.
     */
    return apply_filters( 'wellweb_seo_schema_type_groups', $groups );
}

/**
 * Every offerable type as a flat slug => label map.
 *
 * @return array<string,string>
 */
function wellweb_seo_schema_types() {
    $flat = array();

    foreach ( wellweb_seo_schema_type_groups() as $group ) {
        foreach ( $group['types'] as $type => $label ) {
            $flat[ $type ] = $label;
        }
    }

    return $flat;
}

/**
 * Is this a type the plugin will accept as a forced choice?
 *
 * The selectors are the only thing that should be producing these values, but
 * they arrive over AJAX and a request is not a promise. A type that is not on
 * the list is dropped rather than passed to the model, because the prompt puts
 * a forced type into a sentence that instructs it to generate that entity —
 * an unvalidated value there is somebody else's text in our instructions.
 *
 * @param string $type
 * @return bool
 */
function wellweb_seo_is_offerable_schema_type( $type ) {
    return is_string( $type ) && $type !== '' && isset( wellweb_seo_schema_types()[ $type ] );
}

/**
 * Render the type selector's options, including the auto-detect entry.
 *
 * One function, two screens: the post editor's panel and the bulk sweep's. They
 * were written out longhand in both and had already drifted apart.
 *
 * @param string $selected  Currently chosen type, '' for auto-detect.
 * @param string $auto_label Wording for the auto-detect option, which differs
 *                           between "this page" and "each post in the batch".
 * @return void
 */
function wellweb_seo_schema_type_options( $selected = '', $auto_label = '' ) {
    if ( $auto_label === '' ) {
        $auto_label = __( 'Auto-detect from content', 'wellweb-seo' );
    }

    printf(
        '<option value="" %s>%s</option>',
        selected( $selected, '', false ),
        esc_html( $auto_label )
    );

    foreach ( wellweb_seo_schema_type_groups() as $group ) {
        printf( '<optgroup label="%s">', esc_attr( $group['label'] ) );
        foreach ( $group['types'] as $type => $label ) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr( $type ),
                selected( $selected, $type, false ),
                esc_html( $label )
            );
        }
        echo '</optgroup>';
    }
}
