<?php
/**
 * Schema validator — pure ruleset that mirrors Google's documented critical
 * Rich Results errors. Runs after the tolerant JSON parser so that a schema
 * that's syntactically valid but semantically broken (missing Product image,
 * FAQ without mainEntity, untimed VideoObject uploadDate, etc.) gets caught
 * before it ships to the page or the queue commits.
 *
 * Two consumers:
 *   - bulk-schema-queue.php: BLOCKS on critical errors (marks queue item failed)
 *   - metabox-headers.php save handler: FLAGS but doesn't block (preserves the
 *     author's work; surfaces issues in the metabox)
 *
 * The cleaner-style mutating logic in includes/json-ld.php
 * (merge_manual_into_graph + try_decode_json) is untouched — it stays a
 * tolerant parser. This file is purely a read-only validator.
 *
 * Public API:
 *   wellweb_seo_validate_schema( $input ) → array {
 *     valid    : bool        (false iff at least one critical issue)
 *     errors   : array<{code, severity:'critical', message, path, item_type?}>
 *     warnings : array<{code, severity:'warning', message, path, item_type?}>
 *   }
 *
 * Issues are also returned for flag persistence at:
 *   wellweb_seo_persist_validation_issues($post_id, $issues, $clear = false)
 *   wellweb_seo_get_validation_issues($post_id) → array|null
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const WELLWEB_SEO_VALIDATION_META_KEY = '_wellweb_seo_validation_issues';

// ─── Rule severity ──────────────────────────────────────────────────────────
//
// Two-valued today (`critical`, `warning`) — the metabox renders both. The
// `info` token is reserved for upcoming Level 4 best-practice nudges; nothing
// emits it yet. Plugin-wide code that branches on severity should stay
// tolerant of unknown tokens (treat as `warning`).

const WELLWEB_SEO_RULE_CRITICAL = 'critical';
const WELLWEB_SEO_RULE_WARNING  = 'warning';
const WELLWEB_SEO_RULE_INFO     = 'info';

// ─── Validation level ───────────────────────────────────────────────────────
//
// Every issue carries the level that produced it. Callers can filter by level
// without re-running validation (e.g. a future bulk audit might persist only
// Levels 1-2 to keep storage small).

const WELLWEB_SEO_LEVEL_SYNTAX     = 1;  // JSON parse
const WELLWEB_SEO_LEVEL_STRUCTURAL = 2;  // @context / @graph / @type envelope
const WELLWEB_SEO_LEVEL_TYPE       = 3;  // type-specific required fields
const WELLWEB_SEO_LEVEL_NUDGE      = 4;  // best-practice / SERP eligibility hints


// ─── GSC tier classification ────────────────────────────────────────────────
//
// Tier governs whether a local validator notice can be collapsed under a
// "Google rates this PASS" disclosure in the edit-screen UI. See
// docs/plans/gsc-authoritative-validator-ui.md for the full decision matrix.
//
//   A — Always show. Upstream of GSC: if these fire, Google literally
//       can't see the schema, so a PASS verdict couldn't have applied.
//   B — Suppressible. Google's Rich Results / Eligibility report covers
//       the same ground; a fresh authoritative PASS makes these advisory.
//   C — Always show. No GSC analogue (e.g. canonical-mismatch nudges
//       that only this plugin checks).
//
// Unknown codes default to Tier A. Principle of least surprise: a new
// validator code that hasn't been classified is presumed actionable until
// somebody confirms it overlaps with Google's checks.

const WELLWEB_SEO_TIER_ALWAYS_UPSTREAM = 'A';
const WELLWEB_SEO_TIER_SUPPRESSIBLE    = 'B';
const WELLWEB_SEO_TIER_ALWAYS_NO_GSC   = 'C';

function wellweb_seo_validation_code_tier_map() {
  // Single static array — defined once and cached. Keep this in sync with
  // every `make_issue( 'CODE', ... )` callsite below. The Phase 2 tests
  // assert exhaustive coverage so a new code without an entry here fails
  // its dedicated tier test rather than silently inheriting the default.
  static $map = null;
  if ( $map !== null ) return $map;

  $map = array(
    // Tier A — parser-blocking / structural envelope. GSC never gets a
    // chance to verdict when these fire, so they always surface.
    'JSON_INVALID'             => WELLWEB_SEO_TIER_ALWAYS_UPSTREAM,
    'CONTEXT_MISSING'          => WELLWEB_SEO_TIER_ALWAYS_UPSTREAM,
    'CONTEXT_NOT_SCHEMA_ORG'   => WELLWEB_SEO_TIER_ALWAYS_UPSTREAM,
    'CONTEXT_OR_GRAPH_MISSING' => WELLWEB_SEO_TIER_ALWAYS_UPSTREAM,
    'GRAPH_TYPE_INVALID'       => WELLWEB_SEO_TIER_ALWAYS_UPSTREAM,

    // Tier B — type-specific required fields and best-practice nudges
    // that Google's eligibility report and Rich Results test cover. A
    // fresh authoritative PASS from GSC is stronger signal than the
    // local check for any of these.
    'PRODUCT_MISSING_NAME'                     => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'PRODUCT_MISSING_IMAGE'                    => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'PRODUCT_OFFERS_REVIEW_OR_RATING_REQUIRED' => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'AGGREGATE_RATING_REVIEW_COUNT_MISSING'    => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'GTIN_FORMAT_INVALID'                      => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'BRAND_DUPLICATED_ON_VARIANT'              => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'OFFER_PRICE_MISSING'                      => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'AGGREGATE_OFFER_LOW_PRICE_MISSING'        => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'AGGREGATE_OFFER_HIGH_PRICE_MISSING'       => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'OFFER_PRICE_CURRENCY_MISSING'             => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'OFFER_AVAILABILITY_MISSING'               => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'OFFER_DELIVERY_TIME_MISSING'              => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'FAQ_MAIN_ENTITY_MISSING'                  => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'FAQ_QUESTION_TEXT_MISSING'                => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'FAQ_ANSWER_TEXT_MISSING'                  => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'VIDEO_NAME_MISSING'                       => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'VIDEO_THUMBNAIL_URL_MISSING'              => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'VIDEO_UPLOAD_DATE_MISSING'                => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'VIDEO_UPLOAD_DATE_TIMEZONE_MISSING'       => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'BLOGPOSTING_HEADLINE_MISSING'             => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'BLOGPOSTING_AUTHOR_MISSING'               => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'BLOGPOSTING_DATE_PUBLISHED_MISSING'       => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'BLOGPOSTING_IMAGE_MISSING'                => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'LOCALBUSINESS_MISSING_NAME'               => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'LOCALBUSINESS_MISSING_ADDRESS'            => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'ORGANIZATION_MISSING_NAME'                => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'ORGANIZATION_MISSING_URL'                 => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'DESCRIPTION_TOO_LONG'                     => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'DATE_NOT_ISO8601'                         => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'IMAGE_DIMENSIONS_MISSING'                 => WELLWEB_SEO_TIER_SUPPRESSIBLE,
    'PRICE_CURRENCY_MISSING'                   => WELLWEB_SEO_TIER_SUPPRESSIBLE,

    // Tier C — checks Google doesn't perform. The canonical-mismatch
    // nudge fires when a node's `url` doesn't normalise to the post's
    // canonical; that's a per-site policy concern, not a Google-eligibility
    // one, so it stays visible regardless of verdict.
    'URL_MISMATCHES_CANONICAL' => WELLWEB_SEO_TIER_ALWAYS_NO_GSC,
  );
  return $map;
}

/**
 * Tier ('A' | 'B' | 'C') for a validator issue code. Unknown codes default
 * to Tier A — see header comment for the rationale.
 */
function wellweb_seo_validation_code_tier( $code ) {
  $map = wellweb_seo_validation_code_tier_map();
  return isset( $map[ $code ] ) ? $map[ $code ] : WELLWEB_SEO_TIER_ALWAYS_UPSTREAM;
}

/**
 * Split a flat issue list into [always, suppressible] buckets. The
 * caller (UI render code) merges errors + warnings + info before passing
 * them in. Order within each bucket is preserved so the rendered list
 * reflects the original validation order.
 *
 * 'always'      = Tier A (upstream of GSC) + Tier C (no GSC analogue).
 * 'suppressible' = Tier B (covered by Google's checks).
 */
function wellweb_seo_partition_issues_by_gsc_tier( $issues ) {
  $always       = array();
  $suppressible = array();
  foreach ( (array) $issues as $iss ) {
    $code = isset( $iss['code'] ) ? (string) $iss['code'] : '';
    if ( wellweb_seo_validation_code_tier( $code ) === WELLWEB_SEO_TIER_SUPPRESSIBLE ) {
      $suppressible[] = $iss;
    } else {
      $always[] = $iss;
    }
  }
  return array( 'always' => $always, 'suppressible' => $suppressible );
}


/**
 * Validate a JSON-LD blob (string or array). Returns the same public shape
 * regardless of input. Each issue in `errors` / `warnings` carries `level`
 * (1-4) and `severity` (`critical`/`warning`/`info`) — see constants above.
 *
 * Internally splits the work into level-tagged passes so future callers can
 * skip downstream levels when an earlier one fails (e.g. don't run Level 3
 * type-rules when Level 1 says the JSON didn't parse — there's nothing to
 * walk).
 */
/**
 * @param mixed $input    JSON-LD as a string or pre-decoded array.
 * @param array $context  Optional caller-supplied context for Level-4
 *                        nudges that need post-aware data. Recognised
 *                        keys:
 *                          - 'canonical_url' : string — when present, the
 *                            canonical-mismatch nudge fires on nodes whose
 *                            `url` doesn't normalise to this value.
 *                        Unknown keys are ignored; an empty / missing
 *                        context just means the nudges that depend on it
 *                        don't run.
 * @return array {
 *   valid    : bool
 *   errors   : array<Issue>   blocks emission via the bulk queue
 *   warnings : array<Issue>   non-blocking — Level 2 / 3 advisories
 *   info     : array<Issue>   Level 4 best-practice nudges
 * }
 */
function wellweb_seo_validate_schema( $input, $context = array() ) {
  $errors   = array();
  $warnings = array();
  $info     = array();

  // ── Level 1 — JSON syntax ────────────────────────────────────────────
  $data = $input;
  if ( is_string( $input ) ) {
    $raw = trim( $input );
    if ( $raw === '' ) {
      return array( 'valid' => true, 'errors' => array(), 'warnings' => array(), 'info' => array() );
    }
    // Use the SAME tolerant parser the front-end renderer applies so the
    // validator and the renderer never disagree about what's parseable.
    // Strips markdown fences, HTML-decodes entities, extracts payloads from
    // <script type="application/ld+json"> wrappers, removes // and /* */
    // comments and trailing commas. Falls back to plain json_decode when
    // the tolerant path isn't loaded (e.g. unit tests).
    if ( class_exists( 'WellWebJsonLd' ) && method_exists( 'WellWebJsonLd', 'try_decode_json_public' ) ) {
      $data = WellWebJsonLd::try_decode_json_public( $raw );
    } else {
      $data = json_decode( $raw, true );
    }
    if ( ! is_array( $data ) ) {
      $errors[] = wellweb_seo_make_issue( 'JSON_INVALID', WELLWEB_SEO_RULE_CRITICAL, 'Schema is not valid JSON.', '$', null, WELLWEB_SEO_LEVEL_SYNTAX );
      return array( 'valid' => false, 'errors' => $errors, 'warnings' => $warnings, 'info' => $info );
    }
  }

  if ( ! is_array( $data ) ) {
    $errors[] = wellweb_seo_make_issue( 'JSON_INVALID', WELLWEB_SEO_RULE_CRITICAL, 'Schema is not an object.', '$', null, WELLWEB_SEO_LEVEL_SYNTAX );
    return array( 'valid' => false, 'errors' => $errors, 'warnings' => $warnings, 'info' => $info );
  }

  // ── Level 2 — JSON-LD structural envelope ───────────────────────────
  // @context must be 'https://schema.org' (or include it when @context is an
  // array). Missing / non-schema.org contexts get caught here, not at Level 1.
  // Schemas without @context still parse — they just won't be recognised as
  // schema.org by crawlers.
  if ( ! isset( $data['@context'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'CONTEXT_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'Schema is missing @context. Add "@context": "https://schema.org".', '$.@context', null, WELLWEB_SEO_LEVEL_STRUCTURAL );
  } else {
    $ctx = $data['@context'];
    $ctx_values = is_array( $ctx ) ? array_values( $ctx ) : array( $ctx );
    $has_schema_org = false;
    foreach ( $ctx_values as $v ) {
      if ( is_string( $v ) && preg_match( '@^https?://schema\.org/?$@i', $v ) ) {
        $has_schema_org = true;
        break;
      }
    }
    if ( ! $has_schema_org ) {
      $warnings[] = wellweb_seo_make_issue( 'CONTEXT_NOT_SCHEMA_ORG', WELLWEB_SEO_RULE_WARNING,
        '@context does not reference https://schema.org — search engines may not interpret this graph.', '$.@context', null, WELLWEB_SEO_LEVEL_STRUCTURAL );
    }
  }

  // Outer envelope: must be either {@graph: [...]} or a single typed node.
  $nodes = array();
  if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
    foreach ( $data['@graph'] as $i => $node ) {
      if ( is_array( $node ) ) {
        $nodes[] = array( 'node' => $node, 'path' => "\$['@graph'][$i]" );
      }
    }
  } elseif ( ! empty( $data['@type'] ) ) {
    $nodes[] = array( 'node' => $data, 'path' => '$' );
  } else {
    $errors[] = wellweb_seo_make_issue( 'CONTEXT_OR_GRAPH_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'Schema must have either an @graph array or a top-level @type.', '$', null, WELLWEB_SEO_LEVEL_STRUCTURAL );
    return array( 'valid' => false, 'errors' => $errors, 'warnings' => $warnings, 'info' => $info );
  }

  // ── Level 3 — type-specific required fields ─────────────────────────
  $brand_ids_seen = array();
  foreach ( $nodes as $entry ) {
    $node = $entry['node'];
    $path = $entry['path'];

    $type = isset( $node['@type'] ) ? $node['@type'] : null;
    if ( ! $type ) {
      // Missing @type on a graph node is a structural problem (Level 2);
      // we can't even decide what type rules to apply downstream.
      $errors[] = wellweb_seo_make_issue( 'GRAPH_TYPE_INVALID', WELLWEB_SEO_RULE_CRITICAL,
        'Graph node has no @type.', $path, null, WELLWEB_SEO_LEVEL_STRUCTURAL );
      continue;
    }
    $primary_type = is_array( $type ) ? reset( $type ) : (string) $type;

    // Per-type rules
    if ( wellweb_seo_type_matches( $primary_type, array( 'Product' ) ) ) {
      wellweb_seo_validate_product( $node, $path, $errors, $warnings );
    }
    // A product with variations. The group itself has no offer; each variant
    // is a Product in its own right and is held to the same rules as one.
    if ( wellweb_seo_type_matches( $primary_type, array( 'ProductGroup' ) ) ) {
      if ( empty( $node['name'] ) ) {
        $errors[] = wellweb_seo_make_issue( 'PRODUCT_MISSING_NAME', WELLWEB_SEO_RULE_CRITICAL,
          'ProductGroup schema requires a name.', $path . '.name', 'ProductGroup' );
      }
      $variants = isset( $node['hasVariant'] ) && is_array( $node['hasVariant'] ) ? $node['hasVariant'] : array();
      if ( isset( $variants['@type'] ) ) {
        $variants = array( $variants );
      }
      foreach ( $variants as $vi => $variant ) {
        if ( is_array( $variant ) ) {
          wellweb_seo_validate_product( $variant, $path . ".hasVariant[$vi]", $errors, $warnings );
        }
      }
    }
    if ( wellweb_seo_type_matches( $primary_type, array( 'FAQPage' ) ) ) {
      wellweb_seo_validate_faq( $node, $path, $errors, $warnings );
    }
    if ( wellweb_seo_type_matches( $primary_type, array( 'VideoObject' ) ) ) {
      wellweb_seo_validate_video( $node, $path, $errors, $warnings );
    }
    if ( wellweb_seo_type_matches( $primary_type, array( 'BlogPosting', 'Article', 'NewsArticle' ) ) ) {
      wellweb_seo_validate_article( $node, $path, $errors, $warnings );
    }
    if ( wellweb_seo_type_matches( $primary_type, array( 'Offer' ) ) ) {
      wellweb_seo_validate_offer( $node, $path, $errors, $warnings );
    }
    if ( wellweb_seo_type_matches( $primary_type, array( 'Organization', 'LocalBusiness', 'Corporation' ) ) ) {
      $bid = isset( $node['@id'] ) ? wellweb_seo_normalize_id( $node['@id'] ) : '';
      if ( $bid !== '' ) {
        if ( isset( $brand_ids_seen[ $bid ] ) ) {
          $warnings[] = wellweb_seo_make_issue( 'BRAND_DUPLICATED_ON_VARIANT', WELLWEB_SEO_RULE_WARNING,
            'Multiple brand entities (Organization/LocalBusiness) share the same @id.', $path, $primary_type );
        }
        $brand_ids_seen[ $bid ] = true;
      }
    }
    if ( wellweb_seo_type_matches( $primary_type, array( 'LocalBusiness', 'Restaurant', 'Store', 'Hotel', 'AutoDealer' ) ) ) {
      wellweb_seo_validate_localbusiness( $node, $path, $warnings );
    }
    // Pure Organization (not LocalBusiness — those have their own stricter
    // address rule above) — needs `name` + `url`. These are RECOMMENDED
    // rather than required for emission, so they go to warnings: the
    // schema still emits, the user just doesn't get the full eligibility.
    if ( wellweb_seo_type_matches( $primary_type, array( 'Organization', 'Corporation' ) )
         && ! wellweb_seo_type_matches( $primary_type, array( 'LocalBusiness', 'Restaurant', 'Store', 'Hotel', 'AutoDealer' ) ) ) {
      wellweb_seo_validate_organization( $node, $path, $warnings );
    }
  }

  // ── Level 4 — best-practice nudges ──────────────────────────────────
  // Info-level only — these never block emission. Walk every node in the
  // graph (or the single root) and run the suite of context-aware nudges.
  // Most don't need $context at all; canonical-mismatch reads
  // $context['canonical_url'] when present and quietly skips otherwise.
  foreach ( $nodes as $entry ) {
    wellweb_seo_run_nudges( $entry['node'], $entry['path'], $info, $context );
  }

  return array(
    'valid'    => count( $errors ) === 0,
    'errors'   => $errors,
    'warnings' => $warnings,
    'info'     => $info,
  );
}


/**
 * Construct an issue record. `level` defaults to the type-specific tier (3)
 * because the bulk of call sites are inside per-type validators (Product /
 * Offer / FAQPage / etc.). Structural / syntax / nudge callers pass the
 * appropriate WELLWEB_SEO_LEVEL_* constant explicitly.
 *
 * Optional 7th arg `suggested_fix` is an array describing how the Apply
 * Suggestion button should mutate the schema. Shape is open-ended but the
 * Apply endpoint understands these well-known operations:
 *
 *   ['op' => 'truncate_field', 'path' => '$.description', 'max_length' => 5000]
 *   ['op' => 'format_date',    'path' => '$.datePublished']
 *   ['op' => 'set_field',      'path' => '$.priceCurrency', 'value' => 'USD']
 *
 * Validators that can't compute a concrete fix leave it null.
 */
function wellweb_seo_make_issue( $code, $severity, $message, $path, $item_type = null, $level = WELLWEB_SEO_LEVEL_TYPE, $suggested_fix = null ) {
  $issue = array(
    'code'     => $code,
    'severity' => $severity,
    'message'  => $message,
    'path'     => $path,
    'level'    => (int) $level,
  );
  if ( $item_type )     $issue['item_type']     = $item_type;
  if ( $suggested_fix ) $issue['suggested_fix'] = $suggested_fix;
  return $issue;
}


function wellweb_seo_type_matches( $type_value, $candidates ) {
  if ( is_array( $type_value ) ) {
    foreach ( $type_value as $t ) {
      if ( in_array( $t, $candidates, true ) ) return true;
    }
    return false;
  }
  return in_array( (string) $type_value, $candidates, true );
}


function wellweb_seo_normalize_id( $id ) {
  $id = strtolower( (string) $id );
  $id = preg_replace( '@/{2,}@', '/', $id );
  $id = preg_replace( '@^(https?:)/@', '$1//', $id );
  $id = preg_replace( '@/(?=#)@', '', $id );
  $id = preg_replace( '@#{2,}@', '#', $id );
  return rtrim( $id, '/' );
}


// ─── Product ────────────────────────────────────────────────────────────────

function wellweb_seo_validate_product( $node, $path, &$errors, &$warnings ) {
  if ( empty( $node['name'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'PRODUCT_MISSING_NAME', WELLWEB_SEO_RULE_CRITICAL,
      'Product schema requires a name.', $path . '.name', 'Product' );
  }
  if ( empty( $node['image'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'PRODUCT_MISSING_IMAGE', WELLWEB_SEO_RULE_CRITICAL,
      'Product schema requires at least one image URL.', $path . '.image', 'Product' );
  }

  // Google's "review snippet" eligibility: needs offers OR review OR aggregateRating.
  $has_offers = ! empty( $node['offers'] );
  $has_review = ! empty( $node['review'] );
  $has_rating = ! empty( $node['aggregateRating'] );
  if ( ! $has_offers && ! $has_review && ! $has_rating ) {
    $errors[] = wellweb_seo_make_issue( 'PRODUCT_OFFERS_REVIEW_OR_RATING_REQUIRED', WELLWEB_SEO_RULE_CRITICAL,
      'Product schema must include at least one of: offers, review, or aggregateRating.', $path, 'Product' );
  }

  // Drill into nested offers
  if ( $has_offers ) {
    $offers = $node['offers'];
    if ( ! is_array( $offers ) ) {
      $offers = array();
    } elseif ( isset( $offers['@type'] ) ) {
      $offers = array( $offers );
    }
    foreach ( $offers as $i => $offer ) {
      if ( is_array( $offer ) ) {
        wellweb_seo_validate_offer( $offer, $path . ".offers[$i]", $errors, $warnings );
      }
    }
  }

  // aggregateRating → reviewCount required for SERP eligibility
  if ( $has_rating && is_array( $node['aggregateRating'] ) ) {
    $ar = $node['aggregateRating'];
    if ( empty( $ar['reviewCount'] ) && empty( $ar['ratingCount'] ) ) {
      $warnings[] = wellweb_seo_make_issue( 'AGGREGATE_RATING_REVIEW_COUNT_MISSING', WELLWEB_SEO_RULE_WARNING,
        'aggregateRating should include reviewCount or ratingCount.', $path . '.aggregateRating', 'Product' );
    }
  }

  // GTIN format check (digits only, length 8/12/13/14)
  foreach ( array( 'gtin', 'gtin8', 'gtin12', 'gtin13', 'gtin14' ) as $field ) {
    if ( isset( $node[ $field ] ) && $node[ $field ] !== '' ) {
      $clean = preg_replace( '/\D+/', '', (string) $node[ $field ] );
      if ( ! in_array( strlen( $clean ), array( 8, 12, 13, 14 ), true ) ) {
        $warnings[] = wellweb_seo_make_issue( 'GTIN_FORMAT_INVALID', WELLWEB_SEO_RULE_WARNING,
          sprintf( '%s value is not a valid GTIN length.', $field ), $path . '.' . $field, 'Product' );
      }
    }
  }
}


// ─── Offer ──────────────────────────────────────────────────────────────────

function wellweb_seo_validate_offer( $node, $path, &$errors, &$warnings ) {
  // An AggregateOffer prices a RANGE and has no `price` at all — it carries
  // lowPrice and highPrice. Checking every offer for `price` reported a correct
  // AggregateOffer as missing one, which is the shape any variable product needs
  // and therefore the shape this got wrong for every shop that sells one.
  $type = isset( $node['@type'] ) ? (string) $node['@type'] : 'Offer';

  if ( $type === 'AggregateOffer' ) {
    if ( empty( $node['lowPrice'] ) ) {
      $errors[] = wellweb_seo_make_issue( 'AGGREGATE_OFFER_LOW_PRICE_MISSING', WELLWEB_SEO_RULE_CRITICAL,
        'AggregateOffer requires lowPrice.', $path . '.lowPrice', 'AggregateOffer' );
    }
    if ( empty( $node['priceCurrency'] ) ) {
      $errors[] = wellweb_seo_make_issue( 'OFFER_PRICE_CURRENCY_MISSING', WELLWEB_SEO_RULE_CRITICAL,
        'AggregateOffer requires priceCurrency (ISO 4217, e.g. USD).', $path . '.priceCurrency', 'AggregateOffer' );
    }
    // highPrice is optional in schema.org but an AggregateOffer without one is
    // describing a range with no top, which is rarely what was meant.
    if ( empty( $node['highPrice'] ) ) {
      $warnings[] = wellweb_seo_make_issue( 'AGGREGATE_OFFER_HIGH_PRICE_MISSING', WELLWEB_SEO_RULE_WARNING,
        'AggregateOffer should include highPrice as well as lowPrice.', $path . '.highPrice', 'AggregateOffer' );
    }
    return;
  }

  if ( empty( $node['price'] ) && ( ! isset( $node['priceSpecification'] ) ) ) {
    $errors[] = wellweb_seo_make_issue( 'OFFER_PRICE_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'Offer requires price (or a priceSpecification with price).', $path . '.price', 'Offer' );
  }
  if ( empty( $node['priceCurrency'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'OFFER_PRICE_CURRENCY_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'Offer requires priceCurrency (ISO 4217, e.g. USD).', $path . '.priceCurrency', 'Offer' );
  }
  if ( empty( $node['availability'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'OFFER_AVAILABILITY_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'Offer requires availability (e.g. https://schema.org/InStock).', $path . '.availability', 'Offer' );
  }
  if ( empty( $node['shippingDetails'] ) && empty( $node['hasMerchantReturnPolicy'] ) ) {
    $warnings[] = wellweb_seo_make_issue( 'OFFER_DELIVERY_TIME_MISSING', WELLWEB_SEO_RULE_WARNING,
      'Offer is missing shippingDetails / hasMerchantReturnPolicy — Google may downgrade rich result eligibility.', $path, 'Offer' );
  }
}


// ─── FAQPage ────────────────────────────────────────────────────────────────

function wellweb_seo_validate_faq( $node, $path, &$errors, &$warnings ) {
  if ( empty( $node['mainEntity'] ) || ! is_array( $node['mainEntity'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'FAQ_MAIN_ENTITY_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'FAQPage requires a mainEntity array of Question items.', $path . '.mainEntity', 'FAQPage' );
    return;
  }
  $entities = $node['mainEntity'];
  if ( isset( $entities['@type'] ) ) {
    $entities = array( $entities );
  }
  foreach ( $entities as $i => $q ) {
    if ( ! is_array( $q ) ) continue;
    if ( empty( $q['name'] ) && empty( $q['text'] ) ) {
      $errors[] = wellweb_seo_make_issue( 'FAQ_QUESTION_TEXT_MISSING', WELLWEB_SEO_RULE_CRITICAL,
        'FAQ Question requires text (the question itself, in `name`).', $path . ".mainEntity[$i].name", 'FAQPage' );
    }
    $accepted = isset( $q['acceptedAnswer'] ) ? $q['acceptedAnswer'] : null;
    $answer_text = '';
    if ( is_array( $accepted ) ) {
      $answer_text = isset( $accepted['text'] ) ? trim( (string) $accepted['text'] ) : '';
    }
    if ( $answer_text === '' ) {
      $errors[] = wellweb_seo_make_issue( 'FAQ_ANSWER_TEXT_MISSING', WELLWEB_SEO_RULE_CRITICAL,
        'FAQ Question requires acceptedAnswer.text with non-empty content.', $path . ".mainEntity[$i].acceptedAnswer.text", 'FAQPage' );
    }
  }
}


// ─── VideoObject ────────────────────────────────────────────────────────────

function wellweb_seo_validate_video( $node, $path, &$errors, &$warnings ) {
  if ( empty( $node['name'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'VIDEO_NAME_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'VideoObject requires a name.', $path . '.name', 'VideoObject' );
  }
  if ( empty( $node['thumbnailUrl'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'VIDEO_THUMBNAIL_URL_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'VideoObject requires thumbnailUrl.', $path . '.thumbnailUrl', 'VideoObject' );
  }
  if ( empty( $node['uploadDate'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'VIDEO_UPLOAD_DATE_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'VideoObject requires uploadDate.', $path . '.uploadDate', 'VideoObject' );
  } else {
    // Google requires the timezone to be present.
    $u = (string) $node['uploadDate'];
    if ( ! preg_match( '/(Z|[+\-]\d{2}:?\d{2})$/', $u ) ) {
      $errors[] = wellweb_seo_make_issue( 'VIDEO_UPLOAD_DATE_TIMEZONE_MISSING', WELLWEB_SEO_RULE_CRITICAL,
        'uploadDate must include a timezone (e.g. 2026-05-06T12:00:00+00:00 or trailing Z).', $path . '.uploadDate', 'VideoObject' );
    }
  }
}


// ─── Article / BlogPosting / NewsArticle ────────────────────────────────────

function wellweb_seo_validate_article( $node, $path, &$errors, &$warnings ) {
  if ( empty( $node['headline'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'BLOGPOSTING_HEADLINE_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'Article/BlogPosting requires a headline.', $path . '.headline', 'BlogPosting' );
  }
  if ( empty( $node['author'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'BLOGPOSTING_AUTHOR_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'Article/BlogPosting requires an author (Person or Organization).', $path . '.author', 'BlogPosting' );
  }
  if ( empty( $node['datePublished'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'BLOGPOSTING_DATE_PUBLISHED_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'Article/BlogPosting requires datePublished.', $path . '.datePublished', 'BlogPosting' );
  }
  if ( empty( $node['image'] ) ) {
    $errors[] = wellweb_seo_make_issue( 'BLOGPOSTING_IMAGE_MISSING', WELLWEB_SEO_RULE_CRITICAL,
      'Article/BlogPosting requires an image.', $path . '.image', 'BlogPosting' );
  }
}


// ─── LocalBusiness (Level 3, warnings — recommended fields) ─────────────────
//
// Google's LocalBusiness rich-result rules want both name and a real
// address. Missing those won't reject the schema — emission proceeds —
// but the user loses rich-snippet eligibility. So we emit warnings, not
// critical errors. The bulk queue won't block on these; the metabox
// surfaces them in the compact suggestions list.

function wellweb_seo_validate_localbusiness( $node, $path, &$warnings ) {
  $type_label = isset( $node['@type'] )
    ? ( is_array( $node['@type'] ) ? implode( '/', $node['@type'] ) : (string) $node['@type'] )
    : 'LocalBusiness';

  if ( empty( $node['name'] ) ) {
    $warnings[] = wellweb_seo_make_issue( 'LOCALBUSINESS_MISSING_NAME', WELLWEB_SEO_RULE_WARNING,
      'LocalBusiness should declare a name for rich-result eligibility.',
      $path . '.name', $type_label, WELLWEB_SEO_LEVEL_TYPE );
  }

  $has_address = isset( $node['address'] ) && (
    is_string( $node['address'] )
    || ( is_array( $node['address'] ) && (
         ! empty( $node['address']['streetAddress'] )
      || ! empty( $node['address']['addressLocality'] )
      || ! empty( $node['address']['addressRegion'] )
      || ! empty( $node['address']['postalCode'] )
      || ! empty( $node['address']['addressCountry'] )
    ) )
  );

  if ( ! $has_address ) {
    $warnings[] = wellweb_seo_make_issue( 'LOCALBUSINESS_MISSING_ADDRESS', WELLWEB_SEO_RULE_WARNING,
      'LocalBusiness should include a PostalAddress (streetAddress, locality, region, postalCode, or country).',
      $path . '.address', $type_label, WELLWEB_SEO_LEVEL_TYPE );
  }
}


// ─── Organization (Level 3, warnings) ───────────────────────────────────────

function wellweb_seo_validate_organization( $node, $path, &$warnings ) {
  $type_label = isset( $node['@type'] )
    ? ( is_array( $node['@type'] ) ? implode( '/', $node['@type'] ) : (string) $node['@type'] )
    : 'Organization';

  if ( empty( $node['name'] ) ) {
    $warnings[] = wellweb_seo_make_issue( 'ORGANIZATION_MISSING_NAME', WELLWEB_SEO_RULE_WARNING,
      'Organization should declare a name.',
      $path . '.name', $type_label, WELLWEB_SEO_LEVEL_TYPE );
  }
  if ( empty( $node['url'] ) ) {
    $warnings[] = wellweb_seo_make_issue( 'ORGANIZATION_MISSING_URL', WELLWEB_SEO_RULE_WARNING,
      'Organization should declare a url so search engines can link the entity to your site.',
      $path . '.url', $type_label, WELLWEB_SEO_LEVEL_TYPE );
  }
}


// ─── Level 4 — best-practice nudges (info severity) ─────────────────────────
//
// Every nudge function receives the same five args:
//   ($node, $path, &$info, $context)
// and appends zero or more issue records to $info. Nudges never block
// emission; they're rendered in the metabox suggestions list under the
// schema preview, separate from the red error notice.
//
// Each nudge that can compute a concrete fix attaches a `suggested_fix`
// to the issue. The Apply-suggestion endpoint understands the well-known
// op codes (`truncate_field`, `format_date`, `set_field`).

function wellweb_seo_run_nudges( $node, $path, &$info, $context ) {
  if ( ! is_array( $node ) ) return;

  wellweb_seo_nudge_description_length( $node, $path, $info );
  wellweb_seo_nudge_date_format( $node, $path, $info );
  wellweb_seo_nudge_image_dimensions( $node, $path, $info );
  wellweb_seo_nudge_price_currency( $node, $path, $info );
  wellweb_seo_nudge_canonical_mismatch( $node, $path, $info, $context );

  // Recurse into nested objects so nudges fire on aggregateRating /
  // offers / mainEntity / address etc. without each nudge having to
  // re-walk the tree.
  foreach ( $node as $k => $v ) {
    if ( is_array( $v ) && wellweb_seo_is_assoc( $v ) ) {
      wellweb_seo_run_nudges( $v, $path . '.' . $k, $info, $context );
    } elseif ( is_array( $v ) ) {
      foreach ( $v as $i => $vi ) {
        if ( is_array( $vi ) ) {
          wellweb_seo_run_nudges( $vi, $path . '.' . $k . '[' . $i . ']', $info, $context );
        }
      }
    }
  }
}


function wellweb_seo_is_assoc( $arr ) {
  if ( ! is_array( $arr ) ) return false;
  if ( $arr === array() ) return false;
  return array_keys( $arr ) !== range( 0, count( $arr ) - 1 );
}


/**
 * `description` over 5,000 chars — Google truncates it, and Lighthouse
 * flags it. Auto-fixable: truncate to 5,000 with an ellipsis.
 */
function wellweb_seo_nudge_description_length( $node, $path, &$info ) {
  if ( empty( $node['description'] ) || ! is_string( $node['description'] ) ) return;
  $len = mb_strlen( $node['description'], 'UTF-8' );
  if ( $len > 5000 ) {
    $info[] = wellweb_seo_make_issue(
      'DESCRIPTION_TOO_LONG',
      WELLWEB_SEO_RULE_INFO,
      sprintf( 'description is %d characters — Google truncates around 5,000.', $len ),
      $path . '.description',
      null,
      WELLWEB_SEO_LEVEL_NUDGE,
      array( 'op' => 'truncate_field', 'path' => $path . '.description', 'max_length' => 5000 )
    );
  }
}


/**
 * Common date fields without an ISO 8601 representation. The Article /
 * VideoObject validators already flag missing-date as critical (Level 3);
 * here we just nudge on formatting. Auto-fixable when the input parses
 * via strtotime — we suggest the canonical ISO 8601 + UTC form.
 */
function wellweb_seo_nudge_date_format( $node, $path, &$info ) {
  $fields = array( 'datePublished', 'dateModified', 'uploadDate', 'startDate', 'endDate', 'dateCreated' );
  foreach ( $fields as $f ) {
    if ( empty( $node[ $f ] ) || ! is_string( $node[ $f ] ) ) continue;
    $v = $node[ $f ];
    // Full ISO 8601: 2026-05-12 or 2026-05-12T10:00:00+00:00 (timezone
    // optional for date-only; timezone required for date-time).
    $iso_date_only = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v );
    $iso_date_time = preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(Z|[+\-]\d{2}:?\d{2})$/', $v );
    if ( $iso_date_only || $iso_date_time ) continue;

    // Try to parse and offer the canonical replacement.
    $ts = @strtotime( $v );
    $fix = null;
    if ( $ts ) {
      $fix = array( 'op' => 'set_field', 'path' => $path . '.' . $f, 'value' => gmdate( 'c', $ts ) );
    }
    $info[] = wellweb_seo_make_issue(
      'DATE_NOT_ISO8601',
      WELLWEB_SEO_RULE_INFO,
      sprintf( '%s is not in ISO 8601 format. Use YYYY-MM-DD or YYYY-MM-DDThh:mm:ss±hh:mm.', $f ),
      $path . '.' . $f,
      null,
      WELLWEB_SEO_LEVEL_NUDGE,
      $fix
    );
  }
}


/**
 * ImageObject without explicit width/height. Google's image-related rich
 * results (Article, Product) prefer dimensions for crop-decision logic.
 * Can't auto-fix without inspecting the file, so no suggested_fix.
 */
function wellweb_seo_nudge_image_dimensions( $node, $path, &$info ) {
  $type = isset( $node['@type'] ) ? $node['@type'] : null;
  if ( ! $type ) return;
  $matches = is_array( $type )
    ? in_array( 'ImageObject', $type, true )
    : ( $type === 'ImageObject' );
  if ( ! $matches ) return;
  if ( empty( $node['width'] ) || empty( $node['height'] ) ) {
    $info[] = wellweb_seo_make_issue(
      'IMAGE_DIMENSIONS_MISSING',
      WELLWEB_SEO_RULE_INFO,
      'ImageObject should declare width and height so search engines can pick the right crop.',
      $path,
      'ImageObject',
      WELLWEB_SEO_LEVEL_NUDGE
    );
  }
}


/**
 * A `price` outside an Offer / PriceSpecification with no `priceCurrency`
 * sibling. The Offer validator already flags this as critical; here we
 * catch the case where a price appears loose on some other type.
 */
function wellweb_seo_nudge_price_currency( $node, $path, &$info ) {
  if ( empty( $node['price'] ) ) return;
  $type = isset( $node['@type'] ) ? $node['@type'] : null;
  $is_offer = $type && ( ( is_array( $type ) && ( in_array( 'Offer', $type, true ) || in_array( 'PriceSpecification', $type, true ) ) )
    || $type === 'Offer' || $type === 'PriceSpecification' );
  if ( $is_offer ) return;  // covered by the critical Offer rule
  if ( ! empty( $node['priceCurrency'] ) ) return;
  $info[] = wellweb_seo_make_issue(
    'PRICE_CURRENCY_MISSING',
    WELLWEB_SEO_RULE_INFO,
    'price has no priceCurrency sibling — search engines may treat it as numeric noise.',
    $path . '.priceCurrency',
    null,
    WELLWEB_SEO_LEVEL_NUDGE
  );
}


/**
 * `url` on a typed node that doesn't normalise to the post's canonical
 * URL. Only runs when $context['canonical_url'] is set — otherwise we
 * have nothing to compare against. Normalisation strips trailing slashes,
 * case, and protocol so `http://Example.COM/` and `https://example.com`
 * compare equal.
 */
function wellweb_seo_nudge_canonical_mismatch( $node, $path, &$info, $context ) {
  if ( empty( $context['canonical_url'] ) || empty( $node['url'] ) || ! is_string( $node['url'] ) ) return;
  $canonical = wellweb_seo_nudge_normalize_url( (string) $context['canonical_url'] );
  $node_url  = wellweb_seo_nudge_normalize_url( (string) $node['url'] );
  if ( $canonical === '' || $node_url === '' ) return;
  if ( $canonical === $node_url ) return;
  $info[] = wellweb_seo_make_issue(
    'URL_MISMATCHES_CANONICAL',
    WELLWEB_SEO_RULE_INFO,
    sprintf( 'url (%s) does not match the post canonical (%s).', $node['url'], $context['canonical_url'] ),
    $path . '.url',
    null,
    WELLWEB_SEO_LEVEL_NUDGE,
    array( 'op' => 'set_field', 'path' => $path . '.url', 'value' => (string) $context['canonical_url'] )
  );
}

function wellweb_seo_nudge_normalize_url( $url ) {
  $url = strtolower( trim( $url ) );
  $url = preg_replace( '@^https?://@', '', $url );
  $url = rtrim( $url, '/' );
  return $url;
}


// ─── Persistence helpers ────────────────────────────────────────────────────

function wellweb_seo_persist_validation_issues( $post_id, $issues, $clear_when_clean = true ) {
  // `info` (Level 4 nudges) is included in the cleanliness check so that
  // a schema with only nudges still surfaces them in the metabox
  // suggestions list. The clear-when-clean shortcut only fires when
  // there's literally nothing to show.
  if ( $clear_when_clean
       && empty( $issues['errors'] )
       && empty( $issues['warnings'] )
       && empty( $issues['info'] ) ) {
    delete_post_meta( $post_id, WELLWEB_SEO_VALIDATION_META_KEY );
    return;
  }
  $payload = wp_json_encode( $issues );
  update_post_meta( $post_id, WELLWEB_SEO_VALIDATION_META_KEY, $payload );
}


function wellweb_seo_get_validation_issues( $post_id ) {
  $raw = get_post_meta( $post_id, WELLWEB_SEO_VALIDATION_META_KEY, true );
  if ( ! $raw ) return null;
  $decoded = json_decode( $raw, true );
  return is_array( $decoded ) ? $decoded : null;
}
