<?php
/**
 * Commerce facts for Product schema, taken from the shop rather than the page.
 *
 * ── The problem this exists for ─────────────────────────────────────────────
 *
 * Every product on a WooCommerce site came back from a bulk sweep with
 * `[OFFER_PRICE_MISSING]` and `[OFFER_PRICE_CURRENCY_MISSING]`. The price was on
 * the page the whole time.
 *
 * The generator is an AI reading the page's text, and the prompt — correctly —
 * forbids it from inventing values it was not given. It was not given the price:
 * WooCommerce renders it through a shortcode-ish template that is not part of
 * `post_content`, so the model saw a description and no numbers. Omitting the
 * field was the right call from where it was standing.
 *
 * And where the price WAS visible, it was a range — "£12.00 – £18.00" — which
 * has no single `price` to put in an `Offer`, so the honest answer was still to
 * leave it out.
 *
 * ── The shape of the fix ────────────────────────────────────────────────────
 *
 * **A price is a fact, and a model should never be in the loop for a fact.**
 * WooCommerce holds the price, the currency, the stock status, the SKU and the
 * review counts as structured data. This reads them and writes them into the
 * generated schema afterwards, so the model is left doing the part it is good at
 * — describing the thing — and the numbers come from the database.
 *
 * It replaces rather than merges, for the same reason: where the shop and the
 * generated text disagree about a price, the shop is right, and a wrong price in
 * structured data is worse than none at all. Fields WooCommerce has no opinion
 * on are preserved.
 *
 * @package WellWeb_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Is there a shop here at all?
 *
 * @return bool
 */
function wellweb_seo_commerce_available() {
    return function_exists( 'wc_get_product' ) && function_exists( 'get_woocommerce_currency' );
}

/**
 * Everything the shop knows about one product, in schema.org's vocabulary.
 *
 * Returns null rather than an empty array when there is nothing to say, so a
 * caller can tell "not a product" from "a product with no price" — those call
 * for different behaviour and an empty array conflates them.
 *
 * @param int $post_id
 * @return array|null
 */
function wellweb_seo_commerce_facts( $post_id ) {
    if ( ! wellweb_seo_commerce_available() ) {
        return null;
    }

    $product = wc_get_product( (int) $post_id );
    if ( ! $product ) {
        return null;
    }

    $currency = get_woocommerce_currency();

    // The product's own name. The page node's name comes from the SEO title,
    // which carries " | Site Name" — fine for a WebPage, wrong for a Product,
    // whose name Google matches against the product shown on the page.
    $name = method_exists( $product, 'get_name' ) ? (string) $product->get_name() : '';
    if ( $name === '' ) {
        $name = (string) get_the_title( $post_id );
    }

    $facts = array(
        'name'         => wp_strip_all_tags( $name ),
        'currency'     => $currency,
        'url'          => get_permalink( $post_id ),
        'sku'          => (string) $product->get_sku(),
        'availability' => wellweb_seo_commerce_availability( $product ),
        'condition'    => 'https://schema.org/NewCondition',
    );

    // A variable product has a RANGE, and a range is an AggregateOffer — not an
    // Offer with one of the two numbers picked arbitrarily. This is the case
    // that produced the original report: the page showed "£12.00 – £18.00" and
    // there was no single price to put anywhere.
    $prices = wellweb_seo_commerce_price_range( $product );

    if ( $prices === null ) {
        // Genuinely priceless — an external/grouped product, or one that has
        // never had a price set. Saying so is better than guessing zero.
        $facts['price']      = null;
        $facts['price_low']  = null;
        $facts['price_high'] = null;
    } elseif ( $prices['low'] === $prices['high'] ) {
        $facts['price']      = $prices['low'];
        $facts['price_low']  = null;
        $facts['price_high'] = null;
    } else {
        $facts['price']       = null;
        $facts['price_low']   = $prices['low'];
        $facts['price_high']  = $prices['high'];
        $facts['offer_count'] = $prices['count'];
    }

    // A product with variations is a ProductGroup: every variation is its own
    // Product with its own Offer. Empty when the variations cannot be listed,
    // and the range above (an AggregateOffer) is then what is printed.
    // Shipping and return policy, as the shop owner entered them in Settings.
    $facts['offer_policies'] = function_exists( 'wellweb_seo_shop_offer_policies' )
        ? wellweb_seo_shop_offer_policies( $currency )
        : array();

    $facts['group_id'] = (string) $post_id;
    $facts['variants'] = wellweb_seo_commerce_variants( $product, $facts );

    // Sale end date, which is what priceValidUntil is for. Google warns when a
    // price has no expiry, and inventing one would be a promise the shop has
    // not made — so it is only set when WooCommerce actually holds a date.
    //
    // A sale that has already ended is not a date to publish either: an expired
    // priceValidUntil tells Google the offer is no longer valid, which is worse
    // than giving no date at all.
    $on_sale_to = $product->get_date_on_sale_to();
    if ( $on_sale_to ) {
        $until = $on_sale_to->date( 'Y-m-d' );
        if ( $until >= gmdate( 'Y-m-d' ) ) {
            $facts['price_valid_until'] = $until;
        }
    }

    // Ratings, and only when they are real. An aggregateRating with a count of
    // zero is a structured-data violation, not an empty state.
    $review_count = (int) $product->get_review_count();
    $average      = (float) $product->get_average_rating();
    if ( $review_count > 0 && $average > 0 ) {
        $facts['rating_value'] = round( $average, 1 );
        $facts['rating_count'] = $review_count;
    }

    // Brand, where the shop has an opinion. WooCommerce 9.4+ ships a `product_brand`
    // taxonomy; several plugins used `pwb-brand` before that.
    foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand' ) as $taxonomy ) {
        if ( ! taxonomy_exists( $taxonomy ) ) {
            continue;
        }
        $terms = get_the_terms( $post_id, $taxonomy );
        if ( $terms && ! is_wp_error( $terms ) ) {
            $facts['brand'] = $terms[0]->name;
            break;
        }
    }

    /**
     * Filter the commerce facts before they are written into schema.
     *
     * For shops that keep a GTIN, a condition or a brand somewhere this does not
     * look — a custom field, another plugin's taxonomy — rather than having to
     * correct the schema afterwards.
     *
     * @param array      $facts
     * @param int        $post_id
     * @param WC_Product $product
     */
    return apply_filters( 'wellweb_seo_commerce_facts', $facts, $post_id, $product );
}

/**
 * How many variations one page describes individually. Past this the page
 * falls back to a price range: a product with hundreds of variations would
 * otherwise print hundreds of kilobytes of JSON on every view.
 */
const WELLWEB_SEO_COMMERCE_MAX_VARIANTS = 60;

/**
 * Attribute labels that are schema.org properties of their own. Google reads
 * `variesBy` only for these; any other option ("Experience", "Tag labels") is
 * still described, as an additionalProperty.
 */
function wellweb_seo_commerce_variant_property( $label ) {
    $map = array(
        'color'    => 'color',
        'colour'   => 'color',
        'size'     => 'size',
        'material' => 'material',
        'pattern'  => 'pattern',
    );
    $label = strtolower( trim( (string) $label ) );

    return $map[ $label ] ?? '';
}

/**
 * The variations of a variable product, each as the facts of one Product.
 *
 * ── Why this exists ─────────────────────────────────────────────────────────
 *
 * A variable product used to print one Product with an AggregateOffer. Google
 * says in so many words that AggregateOffer is not for variants, and a page
 * that uses it is not eligible for merchant listings — the product snippet
 * validates, the listing never appears. The shape Google asks for is a
 * ProductGroup whose `hasVariant` holds one Product, with one Offer, per
 * variation.
 *
 * The identifiers are the ones a Merchant Center feed of the same shop sends:
 * `sku` is the variation's ID (the feed's `id`), the group ID is the parent's
 * (`item_group_id`), the URL is the variation's own permalink and the name is
 * built the same way as the feed's title. Google matches the page to the feed
 * on these, so they have to agree.
 *
 * @param WC_Product $product The parent.
 * @param array      $facts   The parent's facts so far (name, currency, condition).
 * @return array[] Empty unless this is a variable product whose variations can be listed.
 */
function wellweb_seo_commerce_variants( $product, $facts ) {
    if ( ! is_callable( array( $product, 'is_type' ) ) || ! $product->is_type( 'variable' )
        || ! is_callable( array( $product, 'get_children' ) ) ) {
        return array();
    }

    $ids = (array) $product->get_children();
    if ( ! $ids || count( $ids ) > WELLWEB_SEO_COMMERCE_MAX_VARIANTS ) {
        return array();
    }

    // WooCommerce's own filter, applied on purpose: a shop that changed the
    // separator in its variation names gets the same one here and in the feed.
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce filter, applied deliberately.
    $separator = apply_filters( 'woocommerce_product_variation_title_attributes_separator', ' - ', $product );
    $variants  = array();

    foreach ( $ids as $id ) {
        $variation = wc_get_product( (int) $id );
        if ( ! $variation || ! is_callable( array( $variation, 'get_attributes' ) ) ) {
            continue;
        }
        if ( is_callable( array( $variation, 'variation_is_visible' ) ) && ! $variation->variation_is_visible() ) {
            continue;
        }

        $price = function_exists( 'wc_get_price_to_display' ) ? wc_get_price_to_display( $variation ) : $variation->get_price();
        if ( $price === '' || $price === null || (float) $price <= 0 ) {
            continue;
        }

        $options = array();
        foreach ( (array) $variation->get_attributes() as $key => $value ) {
            $value = (string) $value;
            if ( $value === '' ) {
                continue; // "Any …": this variation does not fix that option.
            }
            if ( taxonomy_exists( $key ) && function_exists( 'get_term_by' ) ) {
                $term = get_term_by( 'slug', $value, $key );
                if ( $term && ! is_wp_error( $term ) && (string) $term->name !== '' ) {
                    $value = $term->name;
                }
            }
            $label     = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $key, $product ) : $key;
            $options[] = array(
                'name'  => trim( wp_strip_all_tags( (string) $label ) ),
                'value' => trim( wp_strip_all_tags( rawurldecode( $value ) ) ),
            );
        }

        $name = $facts['name'];
        if ( $options ) {
            $name .= $separator . implode( ', ', array_column( $options, 'value' ) );
        }

        $image    = '';
        $image_id = is_callable( array( $variation, 'get_image_id' ) ) ? $variation->get_image_id() : 0;
        if ( $image_id && function_exists( 'wp_get_attachment_url' ) ) {
            $image = (string) wp_get_attachment_url( $image_id );
        }

        $variant = array(
            'id'           => (string) $variation->get_id(),
            'name'         => $name,
            'url'          => (string) $variation->get_permalink(),
            'price'        => wellweb_seo_commerce_format_price( $price ),
            'availability' => wellweb_seo_commerce_availability( $variation ),
            'image'        => $image,
            'options'      => $options,
        );

        $sale_to = is_callable( array( $variation, 'get_date_on_sale_to' ) ) ? $variation->get_date_on_sale_to() : null;
        if ( $sale_to && $sale_to->date( 'Y-m-d' ) >= gmdate( 'Y-m-d' ) ) {
            $variant['price_valid_until'] = $sale_to->date( 'Y-m-d' );
        }

        foreach ( array( 'gtin' => '_gtin', 'mpn' => '_mpn' ) as $field => $meta_key ) {
            $meta = is_callable( array( $variation, 'get_meta' ) ) ? trim( (string) $variation->get_meta( $meta_key ) ) : '';
            if ( $meta !== '' ) {
                $variant[ $field ] = $meta;
            }
        }

        $variants[] = $variant;
    }

    return $variants;
}

/**
 * Stock status, in schema.org's URLs.
 *
 * @param WC_Product $product
 * @return string
 */
function wellweb_seo_commerce_availability( $product ) {
    $map = array(
        'instock'     => 'https://schema.org/InStock',
        'outofstock'  => 'https://schema.org/OutOfStock',
        'onbackorder' => 'https://schema.org/BackOrder',
    );

    $status = (string) $product->get_stock_status();

    return $map[ $status ] ?? 'https://schema.org/InStock';
}

/**
 * The lowest and highest price this product can be bought at.
 *
 * For a simple product both are the same number, and the caller emits a plain
 * Offer. For a variable one they differ, and the caller emits an AggregateOffer
 * — which is the only correct answer for a range and the one nothing in this
 * plugin was producing.
 *
 * @param WC_Product $product
 * @return array{low:string,high:string,count:int}|null
 */
function wellweb_seo_commerce_price_range( $product ) {
    // Variable products carry every variation's price, which is where the range
    // on the page comes from.
    if ( is_callable( array( $product, 'get_variation_prices' ) ) ) {
        $variation_prices = $product->get_variation_prices( true );
        if ( ! empty( $variation_prices['price'] ) ) {
            $values = array_map( 'floatval', array_values( $variation_prices['price'] ) );
            $values = array_filter( $values, function ( $v ) { return $v > 0; } );
            if ( $values ) {
                return array(
                    'low'   => wellweb_seo_commerce_format_price( min( $values ) ),
                    'high'  => wellweb_seo_commerce_format_price( max( $values ) ),
                    'count' => count( $values ),
                );
            }
        }
    }

    $price = $product->get_price();
    if ( $price === '' || $price === null ) {
        return null;
    }

    $price = (float) $price;
    if ( $price <= 0 ) {
        return null;
    }

    $formatted = wellweb_seo_commerce_format_price( $price );

    return array( 'low' => $formatted, 'high' => $formatted, 'count' => 1 );
}

/**
 * A price as schema.org wants it: a plain decimal, no symbol, no separators.
 *
 * `wc_price()` is for humans and returns markup and a currency symbol; neither
 * belongs in a `price` field, and Google rejects both.
 *
 * @param float $value
 * @return string
 */
function wellweb_seo_commerce_format_price( $value ) {
    $decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;

    return number_format( (float) $value, $decimals, '.', '' );
}

/**
 * Write the shop's facts into a generated schema document.
 *
 * Walks every Product node — top level or inside an `@graph` — and replaces its
 * `offers` with what the shop actually holds. Everything the shop has no opinion
 * on is left exactly as the generator wrote it.
 *
 * @param string $json    The generated JSON-LD.
 * @param int    $post_id
 * @return array{json:string,changed:bool,notes:string[]}
 */
function wellweb_seo_schema_apply_commerce_facts( $json, $post_id ) {
    $unchanged = array( 'json' => $json, 'changed' => false, 'notes' => array() );

    $facts = wellweb_seo_commerce_facts( $post_id );
    if ( ! $facts ) {
        return $unchanged;
    }

    $data = json_decode( (string) $json, true );
    if ( ! is_array( $data ) ) {
        return $unchanged;
    }

    $notes   = array();
    $changed = false;

    $nodes = isset( $data['@graph'] ) && is_array( $data['@graph'] ) ? $data['@graph'] : array( &$data );
    $graph = isset( $data['@graph'] ) && is_array( $data['@graph'] );

    foreach ( $nodes as $i => $node ) {
        if ( ! is_array( $node ) || ! wellweb_seo_schema_node_is_product( $node ) ) {
            continue;
        }

        $updated = wellweb_seo_schema_fill_product_node( $node, $facts, $notes );
        if ( $updated !== $node ) {
            $changed = true;
            if ( $graph ) {
                $data['@graph'][ $i ] = $updated;
            } else {
                $data = $updated;
            }
        }
    }

    if ( ! $changed ) {
        return $unchanged;
    }

    $encoded = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

    return array(
        'json'    => $encoded ? $encoded : $json,
        'changed' => true,
        'notes'   => $notes,
    );
}

/**
 * Is this node a Product?
 *
 * `@type` may be a string or a list — a node can be both a Product and
 * something else — so a string comparison is not enough.
 *
 * @param array $node
 * @return bool
 */
function wellweb_seo_schema_node_is_product( $node ) {
    if ( ! isset( $node['@type'] ) ) {
        return false;
    }

    $types = (array) $node['@type'];

    foreach ( $types as $type ) {
        if ( in_array( (string) $type, array( 'Product', 'ProductGroup', 'IndividualProduct' ), true ) ) {
            return true;
        }
    }

    return false;
}

/**
 * One Product node, with the shop's facts written into it.
 *
 * @param array    $node
 * @param array    $facts
 * @param string[] $notes Collected for the run log, so a sweep can say what it corrected.
 * @return array
 */
function wellweb_seo_schema_fill_product_node( $node, $facts, &$notes ) {
    // Keep whatever the generator put on the offer that the shop has no view on
    // — shippingDetails and hasMerchantReturnPolicy in particular, which are
    // real and which WooCommerce does not model in a way this could read.
    $existing = array();
    if ( isset( $node['offers'] ) && is_array( $node['offers'] ) ) {
        $existing = isset( $node['offers']['@type'] ) ? $node['offers'] : ( $node['offers'][0] ?? array() );
        if ( ! is_array( $existing ) ) {
            $existing = array();
        }
    }
    // A node this function already turned into a ProductGroup keeps those
    // fields on its variants' offers, the group having none of its own.
    if ( ! $existing && isset( $node['hasVariant'][0]['offers'] ) && is_array( $node['hasVariant'][0]['offers'] ) ) {
        $existing = $node['hasVariant'][0]['offers'];
        unset( $existing['itemCondition'] );
    }

    // priceValidUntil goes too. The shop is the only thing that can promise
    // when a price ends, and the model's guess at one was a copy of the
    // prompt's example date — which expired and told Google every offer on the
    // site was no longer valid.
    unset( $existing['@type'], $existing['price'], $existing['lowPrice'], $existing['highPrice'],
        $existing['priceCurrency'], $existing['availability'], $existing['url'], $existing['offerCount'],
        $existing['priceValidUntil'] );

    // Shipping and returns set in Settings replace whatever the stored schema
    // says: like a price, a policy is the shop's to state, not the generator's.
    if ( ! empty( $facts['offer_policies'] ) ) {
        $existing = array_merge( $existing, $facts['offer_policies'] );
    }

    if ( ! empty( $facts['variants'] ) ) {
        return wellweb_seo_schema_fill_product_group( $node, $facts, $existing, $notes );
    }

    if ( $facts['price_low'] !== null && $facts['price_high'] !== null ) {
        // A range whose variations could not be listed one by one (see
        // wellweb_seo_commerce_variants()). An AggregateOffer says what is
        // known: the two ends of it.
        $offer = array(
            '@type'         => 'AggregateOffer',
            'lowPrice'      => $facts['price_low'],
            'highPrice'     => $facts['price_high'],
            'priceCurrency' => $facts['currency'],
            'offerCount'    => $facts['offer_count'] ?? 1,
            'availability'  => $facts['availability'],
            'url'           => $facts['url'],
        );
        $notes[] = sprintf(
            /* translators: 1: lowest price, 2: highest price, 3: currency code. */
            __( 'Priced from the shop: %1$s–%2$s %3$s.', 'wellweb-seo' ),
            $facts['price_low'],
            $facts['price_high'],
            $facts['currency']
        );
    } elseif ( $facts['price'] !== null ) {
        $offer = array(
            '@type'         => 'Offer',
            'price'         => $facts['price'],
            'priceCurrency' => $facts['currency'],
            'availability'  => $facts['availability'],
            'url'           => $facts['url'],
            'itemCondition' => $facts['condition'],
        );
        if ( ! empty( $facts['price_valid_until'] ) ) {
            $offer['priceValidUntil'] = $facts['price_valid_until'];
        }
        $notes[] = sprintf(
            /* translators: 1: price, 2: currency code. */
            __( 'Priced from the shop: %1$s %2$s.', 'wellweb-seo' ),
            $facts['price'],
            $facts['currency']
        );
    } else {
        // No price anywhere. Leaving whatever the generator wrote would be
        // leaving an invented one, so the offer goes rather than being filled
        // with a number nobody can stand behind.
        if ( isset( $node['offers'] ) ) {
            unset( $node['offers'] );
            $notes[] = __( 'This product has no price in the shop, so no Offer was written.', 'wellweb-seo' );
        }
        return wellweb_seo_schema_fill_product_extras( $node, $facts );
    }

    $node['offers'] = array_merge( $existing, $offer );

    return wellweb_seo_schema_fill_product_extras( $node, $facts );
}

/**
 * A variable product: a ProductGroup with one Product, and one Offer, per variation.
 *
 * The group keeps what describes the product as a whole — name, description,
 * image, brand, rating. It has no offer and no SKU of its own: nobody can buy
 * "the kit", only one of its variations.
 *
 * @param array    $node     The Product node as stored or generated.
 * @param array    $facts    With a non-empty `variants`.
 * @param array    $existing Offer fields the shop has no view on (shipping, returns), repeated on every Offer.
 * @param string[] $notes
 * @return array
 */
function wellweb_seo_schema_fill_product_group( $node, $facts, $existing, &$notes ) {
    $types = array();
    foreach ( (array) ( $node['@type'] ?? 'Product' ) as $type ) {
        $types[] = in_array( (string) $type, array( 'Product', 'IndividualProduct' ), true ) ? 'ProductGroup' : (string) $type;
    }
    $types         = array_values( array_unique( $types ) );
    $node['@type'] = count( $types ) === 1 ? $types[0] : $types;

    unset( $node['offers'], $node['sku'], $node['gtin'], $node['mpn'], $node['hasVariant'], $node['variesBy'] );

    $node['productGroupID'] = $facts['group_id'];
    if ( empty( $node['url'] ) ) {
        $node['url'] = $facts['url'];
    }

    $group_image = $node['image'] ?? '';
    $varies_by   = array();
    $variants    = array();

    foreach ( $facts['variants'] as $variant ) {
        $offer = array_merge( $existing, array(
            '@type'         => 'Offer',
            'price'         => $variant['price'],
            'priceCurrency' => $facts['currency'],
            'availability'  => $variant['availability'],
            'url'           => $variant['url'],
            'itemCondition' => $facts['condition'],
        ) );
        if ( ! empty( $variant['price_valid_until'] ) ) {
            $offer['priceValidUntil'] = $variant['price_valid_until'];
        }

        $item = array(
            '@type' => 'Product',
            '@id'   => $facts['url'] . '#variant-' . $variant['id'],
            'name'  => $variant['name'],
            'sku'   => $variant['id'],
            'url'   => $variant['url'],
        );
        if ( ! empty( $variant['image'] ) ) {
            $item['image'] = $variant['image'];
        } elseif ( $group_image ) {
            $item['image'] = $group_image;
        }
        if ( ! empty( $node['description'] ) ) {
            $item['description'] = $node['description'];
        }
        foreach ( array( 'gtin', 'mpn' ) as $field ) {
            if ( ! empty( $variant[ $field ] ) ) {
                $item[ $field ] = $variant[ $field ];
            }
        }

        $properties = array();
        foreach ( $variant['options'] as $option ) {
            $property = wellweb_seo_commerce_variant_property( $option['name'] );
            if ( $property !== '' ) {
                $item[ $property ]      = $option['value'];
                $varies_by[ $property ] = 'https://schema.org/' . $property;
            } else {
                $properties[] = array( '@type' => 'PropertyValue', 'name' => $option['name'], 'value' => $option['value'] );
            }
        }
        if ( $properties ) {
            $item['additionalProperty'] = $properties;
        }

        $item['offers'] = $offer;
        $variants[]     = $item;
    }

    if ( $varies_by ) {
        $node['variesBy'] = array_values( $varies_by );
    }
    $node['hasVariant'] = $variants;

    $notes[] = sprintf(
        /* translators: %d: number of product variations. */
        __( 'Priced from the shop: %d variations, each with its own offer.', 'wellweb-seo' ),
        count( $variants )
    );

    // The group has no SKU of its own, so the shop's parent SKU is not filled in.
    $facts['sku'] = '';

    return wellweb_seo_schema_fill_product_extras( $node, $facts );
}

/**
 * The fields beside `offers` that the shop also answers for.
 *
 * Only filled where the generator left a gap: a SKU it read off the page is as
 * likely to be right as the one in the database, and overwriting a human's
 * correction on every regeneration is its own kind of wrong.
 *
 * @param array $node
 * @param array $facts
 * @return array
 */
function wellweb_seo_schema_fill_product_extras( $node, $facts ) {
    // Unlike the SKU below, the name is always the shop's: the stored schema's
    // name was usually the SEO title, not something a person chose.
    if ( ! empty( $facts['name'] ) ) {
        $node['name'] = $facts['name'];
    }

    if ( empty( $node['sku'] ) && ! empty( $facts['sku'] ) ) {
        $node['sku'] = $facts['sku'];
    }

    if ( empty( $node['brand'] ) && ! empty( $facts['brand'] ) ) {
        $node['brand'] = array( '@type' => 'Brand', 'name' => $facts['brand'] );
    }

    // Ratings only when the shop has real ones. An aggregateRating with nothing
    // behind it is a structured-data violation rather than an empty state, and
    // Google treats inventing one as a manual-action offence.
    if ( empty( $node['aggregateRating'] ) && ! empty( $facts['rating_count'] ) ) {
        $node['aggregateRating'] = array(
            '@type'       => 'AggregateRating',
            'ratingValue' => (string) $facts['rating_value'],
            'reviewCount' => (int) $facts['rating_count'],
        );
    }

    return $node;
}


/**
 * The shop's facts, applied to the graph as it is printed.
 *
 * Generation-time enrichment only reaches schema generated after it existed.
 * Everything stored before that — and every schema someone pasted by hand —
 * kept the offer the model wrote: no price, an `Offer` with an empty `@type`,
 * a `priceValidUntil` from the prompt's example. Doing it again at render time
 * costs one product lookup and means the page always carries the shop's
 * current numbers, including after a price change nobody regenerated for.
 *
 * Also replaces every BreadcrumbList with the shop's own trail. The generator
 * derived breadcrumbs from the URL, so `/product/thing/` became
 * Home → Product → Thing, with a middle crumb linking to a page that does not
 * exist. WooCommerce already knows the real trail (Home → category → product);
 * this uses the same class that draws the visible one, so the two cannot
 * disagree.
 *
 * @param array $graph   Decoded @graph nodes.
 * @param int   $post_id
 * @return array{graph:array,has_product:bool,has_breadcrumb:bool}
 */
function wellweb_seo_commerce_apply_to_graph( $graph, $post_id ) {
    $out = array( 'graph' => $graph, 'has_product' => false, 'has_breadcrumb' => false );

    $facts = wellweb_seo_commerce_facts( $post_id );
    if ( ! $facts ) {
        return $out;
    }

    $notes      = array();
    $breadcrumb = wellweb_seo_commerce_breadcrumb_node( $post_id );

    /**
     * Filter the product page's BreadcrumbList before it is printed.
     *
     * Return null when the theme prints its own trail (one that matches the
     * breadcrumb visitors see): this plugin then prints none, and drops any
     * trail in the stored schema, so the page carries exactly one.
     *
     * @param array|null $breadcrumb BreadcrumbList node, as WooCommerce draws the trail.
     * @param int        $post_id
     */
    $breadcrumb = apply_filters( 'wellweb_seo_commerce_breadcrumb', $breadcrumb, $post_id );
    $result     = array();

    foreach ( $graph as $node ) {
        if ( is_array( $node ) && wellweb_seo_schema_node_is_product( $node ) ) {
            $node = wellweb_seo_schema_fill_product_node( $node, $facts, $notes );
            $out['has_product'] = true;
        }

        $is_crumb = is_array( $node ) && isset( $node['@type'] )
            && in_array( 'BreadcrumbList', (array) $node['@type'], true );
        if ( $is_crumb ) {
            if ( ! $breadcrumb || $out['has_breadcrumb'] ) {
                // One trail per page. Without a shop trail to replace it with,
                // a URL-derived one is still dropped: it is the wrong trail.
                continue;
            }
            $node = $breadcrumb;
            $out['has_breadcrumb'] = true;
        }

        $result[] = $node;
    }

    // Exactly one Product, always ours. WooCommerce's own is switched off
    // before the page renders (wellweb_seo_commerce_claim_markup), so when the
    // stored schema has no Product node this page would otherwise have none.
    if ( ! $out['has_product'] ) {
        $result[]           = wellweb_seo_schema_fill_product_node( wellweb_seo_commerce_product_node( $post_id ), $facts, $notes );
        $out['has_product'] = true;
    }

    if ( $breadcrumb && ! $out['has_breadcrumb'] ) {
        $result[] = $breadcrumb;
        $out['has_breadcrumb'] = true;
    }

    $out['graph'] = $result;

    return $out;
}

/**
 * The product's breadcrumb trail as WooCommerce draws it, as a BreadcrumbList.
 *
 * @param int $post_id
 * @return array|null
 */
function wellweb_seo_commerce_breadcrumb_node( $post_id ) {
    $crumbs = array();

    if ( class_exists( 'WC_Breadcrumb' ) && function_exists( 'is_product' ) && is_product() ) {
        $trail = new WC_Breadcrumb();
        $trail->add_crumb( __( 'Home', 'wellweb-seo' ), home_url( '/' ) );
        foreach ( (array) $trail->generate() as $crumb ) {
            $crumbs[] = array( (string) ( $crumb[0] ?? '' ), (string) ( $crumb[1] ?? '' ) );
        }
    } else {
        // Outside a product request (or without the class): the same walk
        // WooCommerce does — the product's deepest category and its ancestors.
        $crumbs[] = array( __( 'Home', 'wellweb-seo' ), home_url( '/' ) );
        $terms = function_exists( 'wc_get_product_terms' )
            ? wc_get_product_terms( $post_id, 'product_cat', array( 'orderby' => 'parent', 'order' => 'DESC' ) )
            : array();
        if ( $terms && ! is_wp_error( $terms ) ) {
            $term  = $terms[0];
            $chain = array();
            foreach ( array_reverse( get_ancestors( $term->term_id, 'product_cat' ) ) as $ancestor_id ) {
                $chain[] = get_term( $ancestor_id, 'product_cat' );
            }
            $chain[] = $term;
            foreach ( $chain as $t ) {
                if ( $t && ! is_wp_error( $t ) ) {
                    $link     = get_term_link( $t );
                    $crumbs[] = array( $t->name, is_wp_error( $link ) ? '' : $link );
                }
            }
        }
        $crumbs[] = array( get_the_title( $post_id ), '' );
    }

    if ( count( $crumbs ) < 2 ) {
        return null;
    }

    $permalink = get_permalink( $post_id );
    $items     = array();
    $position  = 1;
    $last      = count( $crumbs ) - 1;

    foreach ( $crumbs as $i => $crumb ) {
        $name = trim( wp_strip_all_tags( $crumb[0] ) );
        if ( $name === '' ) {
            continue;
        }
        $url = $crumb[1] !== '' ? $crumb[1] : ( $i === $last ? $permalink : '' );
        $item = array( '@type' => 'ListItem', 'position' => $position++, 'name' => $name );
        if ( $url !== '' ) {
            $item['item'] = $url;
        }
        $items[] = $item;
    }

    return array(
        '@type'           => 'BreadcrumbList',
        '@id'             => $permalink . '#breadcrumb',
        'itemListElement' => $items,
    );
}

/**
 * A Product node for a product whose stored schema has none.
 *
 * Carries what WooCommerce's own Product carried apart from the offer, which
 * wellweb_seo_schema_fill_product_node() adds from the shop.
 *
 * @param int $post_id
 * @return array
 */
function wellweb_seo_commerce_product_node( $post_id ) {
    $permalink = get_permalink( $post_id );
    $node      = array(
        '@type' => 'Product',
        '@id'   => $permalink . '#product',
        'url'   => $permalink,
    );

    $product = wc_get_product( (int) $post_id );
    if ( $product && method_exists( $product, 'get_short_description' ) ) {
        $description = trim( wp_strip_all_tags( (string) $product->get_short_description() ) );
        if ( $description === '' && method_exists( $product, 'get_description' ) ) {
            $description = trim( wp_strip_all_tags( (string) $product->get_description() ) );
        }
        if ( $description !== '' ) {
            $node['description'] = $description;
        }
    }

    if ( function_exists( 'get_the_post_thumbnail_url' ) ) {
        $image = get_the_post_thumbnail_url( $post_id, 'full' );
        if ( $image ) {
            $node['image'] = $image;
        }
    }

    return $node;
}

/**
 * Switch WooCommerce's Product and BreadcrumbList off before the page renders.
 *
 * WooCommerce builds its Product while it renders the product template. On a
 * block theme the template renders before wp_head, so the filters that
 * wellweb_seo_commerce_suppress_wc_markup() adds while this plugin prints its
 * graph arrived after WooCommerce had already collected its Product, and the
 * page carried two. On `wp` the product is known and nothing has rendered yet.
 *
 * Safe to do this early: on a product page this plugin's graph always carries
 * a Product (see wellweb_seo_commerce_apply_to_graph()), and the trail is
 * either ours or, through the `wellweb_seo_commerce_breadcrumb` filter, the
 * theme's.
 *
 * @return void
 */
function wellweb_seo_commerce_claim_markup() {
    if ( ! wellweb_seo_commerce_available() ) {
        return;
    }
    // The shop archive: this plugin prints the trail there (see
    // wellweb_seo_commerce_shop_archive_graph()), so WooCommerce's goes.
    if ( function_exists( 'is_shop' ) && is_shop() && function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) > 0 ) {
        wellweb_seo_commerce_suppress_wc_markup( false, true );
        return;
    }
    if ( ! function_exists( 'is_product' ) || ! is_product() ) {
        return;
    }
    if ( ! wellweb_seo_commerce_facts( get_queried_object_id() ) ) {
        return;
    }
    wellweb_seo_commerce_suppress_wc_markup( true, true );
}
add_action( 'wp', 'wellweb_seo_commerce_claim_markup' );

/**
 * Stop WooCommerce printing its own Product and BreadcrumbList for this page.
 *
 * Called only once this plugin's graph carries both, from the shop's data. Two
 * sets on one page — ours in the head, WooCommerce's in the footer — gave
 * Google two Products and two trails that did not agree. WooCommerce drops a
 * structured-data entry whose filter returns something without an `@type`.
 *
 * @param bool $product    Our graph has a Product.
 * @param bool $breadcrumb Our graph has the shop's trail.
 * @return void
 */
function wellweb_seo_commerce_suppress_wc_markup( $product, $breadcrumb ) {
    if ( $product ) {
        add_filter( 'woocommerce_structured_data_product', '__return_empty_array', 99 );
    }
    if ( $breadcrumb ) {
        add_filter( 'woocommerce_structured_data_breadcrumblist', '__return_empty_array', 99 );
    }
}

/**
 * Is this request the shop archive, and this post the page it is assigned to?
 *
 * @param mixed $object What wellweb_seoheader_get_post() resolved the request to.
 * @return bool
 */
function wellweb_seo_commerce_is_shop_archive( $object ) {
    return $object instanceof WP_Post
        && function_exists( 'is_shop' ) && is_shop()
        && function_exists( 'wc_get_page_id' )
        && (int) wc_get_page_id( 'shop' ) === (int) $object->ID;
}

/**
 * The shop archive's graph: a CollectionPage, one trail, and no Product.
 *
 * Since 2.33.5 the shop archive is described by the Shop page, so whatever
 * schema is stored on that page is printed on /shop/. Generated schema for it
 * was often a Product called "Shop" with an Offer and no price, which Google
 * reported as a critical Merchant listings error on the shop's most important
 * listing page. The archive lists products; it is not one.
 *
 * The trail is rebuilt for the same reason a product's is: there is exactly
 * one right answer and the shop knows it. WooCommerce's own is switched off
 * in wellweb_seo_commerce_claim_markup().
 *
 * @param array   $graph
 * @param WP_Post $post  The Shop page.
 * @return array
 */
function wellweb_seo_commerce_shop_archive_graph( $graph, $post ) {
    $url   = get_permalink( $post->ID );
    $title = trim( wp_strip_all_tags( (string) get_the_title( $post->ID ) ) );

    $breadcrumb = array(
        '@type'           => 'BreadcrumbList',
        '@id'             => $url . '#breadcrumb',
        'itemListElement' => array(
            array( '@type' => 'ListItem', 'position' => 1, 'name' => __( 'Home', 'wellweb-seo' ), 'item' => home_url( '/' ) ),
            array( '@type' => 'ListItem', 'position' => 2, 'name' => $title !== '' ? $title : __( 'Shop', 'wellweb-seo' ), 'item' => $url ),
        ),
    );
    /** This filter is documented in wellweb_seo_commerce_apply_to_graph(). */
    $breadcrumb = apply_filters( 'wellweb_seo_commerce_breadcrumb', $breadcrumb, $post->ID );

    $out = array();
    foreach ( (array) $graph as $node ) {
        if ( ! is_array( $node ) ) {
            $out[] = $node;
            continue;
        }
        if ( wellweb_seo_schema_node_is_product( $node ) ) {
            continue;
        }
        $types = (array) ( $node['@type'] ?? array() );
        if ( in_array( 'BreadcrumbList', $types, true ) ) {
            continue;
        }
        if ( in_array( 'WebPage', $types, true ) ) {
            $types         = array_values( array_unique( array_map( function ( $type ) {
                return $type === 'WebPage' ? 'CollectionPage' : $type;
            }, $types ) ) );
            $node['@type'] = count( $types ) === 1 ? $types[0] : $types;
        }
        $out[] = $node;
    }

    if ( $breadcrumb ) {
        $out[] = $breadcrumb;
    }

    return $out;
}
