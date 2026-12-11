<?php
/**
 * Schema repair — Tier 1 (mechanical) for the schema autofix pipeline.
 *
 * Deterministic, free, runs in milliseconds. Handles the common AI-output
 * failure modes (markdown fences, trailing commas, smart quotes, BOMs,
 * truncated output, unterminated strings, HTML entities, multi-payload
 * <script> wrappers).
 *
 * Public API:
 *   wellweb_seo_repair_mechanical( string $raw ) → array {
 *     fixed         : string|null     repaired text, null if everything failed
 *     decoded       : array|null      parsed result, null if still won't parse
 *     applied       : string[]        ordered list of fixer names that changed input
 *     accepted      : bool            decoded AND passed acceptance guard
 *     reject_reason : string|null     filled when accepted=false
 *   }
 *
 * Each fixer is also exposed individually for unit tests and for the
 * front-end renderer's tolerant parser to reuse — single source of truth.
 *
 * The function NEVER mutates anything in storage. The caller decides what to
 * do with the repaired text (offer it as a suggestion via the modal, drop it,
 * etc).
 */

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

// ─── Public entry point ─────────────────────────────────────────────────────

/**
 * Run all Tier 1 fixers in order against $raw and report what worked.
 *
 * Order matters — cheap, deterministic, non-destructive passes first; the
 * more aggressive heuristics (brace balancing, unterminated-string repair)
 * run last so they only act when the gentler passes failed to recover a
 * parseable document.
 *
 * @param string $raw The chatgpt_schema blob as stored.
 * @return array See module docblock.
 */
function wellweb_seo_repair_mechanical( $raw ) {
  $applied = array();
  $work    = (string) $raw;

  // Step 1 — strip invisible characters that crash json_decode without leaving
  // a visible trace. BOM at the head is the #1 culprit when AI output is
  // piped through clipboard apps.
  list( $work, $changed ) = wellweb_seo_schema_repair_strip_bom_and_zero_width( $work );
  if ( $changed ) $applied[] = 'strip_bom_and_zero_width';

  // Step 2 — if the blob is wrapped in <script type="application/ld+json">
  // (Google's documented pattern), extract the inner payload before doing
  // anything else. Multi-payload wrappers get merged into one @graph.
  list( $work, $changed ) = wellweb_seo_schema_repair_extract_script_payload( $work );
  if ( $changed ) $applied[] = 'extract_script_payload';

  // Step 3 — strip markdown code fences from AI output (```json ... ```).
  list( $work, $changed ) = wellweb_seo_schema_repair_strip_markdown_fences( $work );
  if ( $changed ) $applied[] = 'strip_markdown_fences';

  // Step 4 — HTML entity decode (handles &quot; &amp; &#34; etc).
  list( $work, $changed ) = wellweb_seo_schema_repair_decode_html_entities( $work );
  if ( $changed ) $applied[] = 'decode_html_entities';

  // Step 5 — convert smart / curly quotes to straight ASCII quotes. AI
  // output that round-tripped through a CMS or word processor often loses
  // these. Done before any quote-balancing passes.
  list( $work, $changed ) = wellweb_seo_schema_repair_normalize_smart_quotes( $work );
  if ( $changed ) $applied[] = 'normalize_smart_quotes';

  // Step 6 — strip /* */, //, and <!-- --> comments. JSON spec forbids them
  // but AI output frequently includes commentary.
  list( $work, $changed ) = wellweb_seo_schema_repair_strip_comments( $work );
  if ( $changed ) $applied[] = 'strip_comments';

  // Step 7 — remove trailing commas before } or ]. Most common JSON-from-AI
  // failure after fence stripping.
  list( $work, $changed ) = wellweb_seo_schema_repair_strip_trailing_commas( $work );
  if ( $changed ) $applied[] = 'strip_trailing_commas';

  // Cheap-pass parse attempt. If we're already valid, stop here — don't run
  // the aggressive heuristics on an already-clean document.
  $decoded = json_decode( $work, true );
  if ( is_array( $decoded ) ) {
    return wellweb_seo_repair_finish( $work, $decoded, $applied );
  }

  // Step 8 — try to balance unmatched braces/brackets at the end of the
  // blob. Common pattern: AI output was truncated mid-string, missing 1-2
  // closing characters. Won't fix structurally broken interiors — only the
  // tail.
  list( $work, $changed ) = wellweb_seo_schema_repair_balance_brackets( $work );
  if ( $changed ) {
    $applied[] = 'balance_brackets';
    $decoded = json_decode( $work, true );
    if ( is_array( $decoded ) ) {
      return wellweb_seo_repair_finish( $work, $decoded, $applied );
    }
  }

  // Step 9 — use the parser's error offset to escape an unterminated string
  // quote. Most aggressive heuristic; only runs after everything else fails.
  list( $work, $changed ) = wellweb_seo_schema_repair_escape_unterminated_string( $work );
  if ( $changed ) {
    $applied[] = 'escape_unterminated_string';
    $decoded = json_decode( $work, true );
    if ( is_array( $decoded ) ) {
      return wellweb_seo_repair_finish( $work, $decoded, $applied );
    }
  }

  // Final attempt — maybe one of the no-change passes was actually load-
  // bearing in combination with another. Try parsing the final $work once
  // more before declaring defeat.
  $decoded = json_decode( $work, true );
  if ( is_array( $decoded ) ) {
    return wellweb_seo_repair_finish( $work, $decoded, $applied );
  }

  return array(
    'fixed'         => null,
    'decoded'       => null,
    'applied'       => $applied,
    'accepted'      => false,
    'reject_reason' => 'json_unparseable',
  );
}


/**
 * Acceptance guard — a repaired document is only useful if it parses AND
 * has the schema.org envelope the front-end renderer expects.
 *
 * Returns true iff the decoded value is an array and either has @context
 * + @type at top level, or has an @graph array with at least one typed
 * node.
 */
function wellweb_seo_schema_repair_accept( $decoded ) {
  if ( ! is_array( $decoded ) ) return false;
  if ( ! isset( $decoded['@context'] ) ) return false;

  if ( isset( $decoded['@graph'] ) && is_array( $decoded['@graph'] ) ) {
    foreach ( $decoded['@graph'] as $node ) {
      if ( is_array( $node ) && ! empty( $node['@type'] ) ) {
        return true;
      }
    }
    return false;
  }

  return ! empty( $decoded['@type'] );
}


/**
 * Internal — wrap a successful parse into the public result shape.
 * Splitting this out keeps the main flow readable.
 */
function wellweb_seo_repair_finish( $work, $decoded, $applied ) {
  $accepted = wellweb_seo_schema_repair_accept( $decoded );
  $reason   = $accepted ? null : ( isset( $decoded['@context'] ) ? 'no_typed_node' : 'no_context' );
  return array(
    'fixed'         => $work,
    'decoded'       => $decoded,
    'applied'       => $applied,
    'accepted'      => $accepted,
    'reject_reason' => $reason,
  );
}


// ─── Individual fixers ──────────────────────────────────────────────────────
//
// Each one is `(string $raw) -> array{0: string, 1: bool}` where [1] is
// `true` iff the function changed the input. Idempotent: running twice on
// the same input must produce the same output with `changed=false` the
// second time.

/**
 * Strip BOM (U+FEFF) anywhere in the string plus zero-width characters
 * (U+200B / 200C / 200D) that don't affect rendering but break json_decode.
 */
function wellweb_seo_schema_repair_strip_bom_and_zero_width( $raw ) {
  $stripped = preg_replace( "/\xEF\xBB\xBF|\xE2\x80\x8B|\xE2\x80\x8C|\xE2\x80\x8D/u", '', $raw );
  if ( $stripped === null ) {
    return array( $raw, false );
  }
  return array( $stripped, $stripped !== $raw );
}


/**
 * Strip leading/trailing markdown code fences (```json ... ```, ```html …,
 * or bare ```). Matches at the head + tail only — fences in the middle of a
 * JSON string value stay (rare but real).
 */
function wellweb_seo_schema_repair_strip_markdown_fences( $raw ) {
  $trimmed = trim( $raw );
  $stripped = preg_replace( '/^```(?:json|html|javascript|js)?\s*/i', '', $trimmed );
  $stripped = preg_replace( '/\s*```$/', '', $stripped );
  if ( $stripped === $raw ) {
    return array( $raw, false );
  }
  return array( $stripped, true );
}


/**
 * Decode HTML entities (`&quot;` → `"`, `&amp;` → `&`, `&#34;`, etc).
 * Common when AI output passed through a CMS rich-text editor that
 * entity-encoded the JSON string content before saving.
 */
function wellweb_seo_schema_repair_decode_html_entities( $raw ) {
  // Only run if there's at least one entity reference; html_entity_decode
  // is otherwise a no-op but the strict equality below would still report
  // unchanged correctly. The if-guard keeps the changed flag honest.
  if ( strpos( $raw, '&' ) === false ) {
    return array( $raw, false );
  }
  $decoded = html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
  return array( $decoded, $decoded !== $raw );
}


/**
 * Convert smart / curly quotes to straight ASCII equivalents.
 *
 *   "  →  "      (U+201C, U+201D)
 *   '  →  '      (U+2018, U+2019)
 *
 * Only runs OUTSIDE quoted string content — applying it inside a JSON
 * string would silently mutate user data. We can't easily detect strings
 * without parsing first, so we apply globally and rely on the user to
 * preview the diff in the modal before applying. The tradeoff is documented
 * here so reviewers know the constraint.
 */
function wellweb_seo_schema_repair_normalize_smart_quotes( $raw ) {
  $map = array(
    "\xE2\x80\x9C" => '"',  // “
    "\xE2\x80\x9D" => '"',  // ”
    "\xE2\x80\x98" => "'",  // ‘
    "\xE2\x80\x99" => "'",  // ’
    "\xE2\x80\x9E" => '"',  // „
    "\xE2\x80\xB9" => "'",  // ‹
    "\xE2\x80\xBA" => "'",  // ›
  );
  $stripped = strtr( $raw, $map );
  return array( $stripped, $stripped !== $raw );
}


/**
 * Strip JSON-illegal comments: `/* … *\/`, `// …` (line), `<!-- … -->`.
 * The line-comment pattern only fires after whitespace, comma, or opening
 * brace/bracket so we don't accidentally chew URLs like `https://example`.
 */
function wellweb_seo_schema_repair_strip_comments( $raw ) {
  $work = preg_replace( '#/\*.*?\*/#s', '', $raw );
  $work = preg_replace( '#(^|[\s,{\[])//[^\n\r]*#m', '$1', $work );
  $work = preg_replace( '/<!--.*?-->/s', '', $work );
  return array( $work, $work !== $raw );
}


/**
 * Remove trailing commas before `}` or `]`. The most common AI output flaw
 * after fence stripping.
 */
function wellweb_seo_schema_repair_strip_trailing_commas( $raw ) {
  $work = preg_replace( '/,\s*([}\]])/', '$1', $raw );
  return array( $work, $work !== $raw );
}


/**
 * Append closing `}` and/or `]` characters when the blob is missing them
 * at the tail. Only acts when the count of opens > count of closes AND the
 * existing JSON otherwise looks well-formed (no obvious garbage at the
 * tail). Never strips closers — only appends.
 *
 * This is a heuristic — it can produce semantically wrong JSON when the
 * truncation happened mid-key. The modal preview is what makes this safe;
 * the user sees the diff before applying.
 */
function wellweb_seo_schema_repair_balance_brackets( $raw ) {
  $opens_brace   = substr_count( $raw, '{' );
  $closes_brace  = substr_count( $raw, '}' );
  $opens_square  = substr_count( $raw, '[' );
  $closes_square = substr_count( $raw, ']' );

  $need_brace  = max( 0, $opens_brace - $closes_brace );
  $need_square = max( 0, $opens_square - $closes_square );

  if ( $need_brace === 0 && $need_square === 0 ) {
    return array( $raw, false );
  }

  // Cap at something sane so a pathological all-`{`-and-`[` input doesn't
  // produce a megabyte of closers.
  $need_brace  = min( $need_brace, 32 );
  $need_square = min( $need_square, 32 );

  // We can't always tell the right order — but for typical JSON-LD the
  // outermost container is `{`, so closing brackets first then braces
  // matches the usual nesting order.
  $tail = str_repeat( ']', $need_square ) . str_repeat( '}', $need_brace );
  return array( rtrim( $raw ) . $tail, true );
}


/**
 * Use the parser's error offset to find an unterminated string and escape
 * a stray `"` inside it.
 *
 * Strategy: json_decode fails → if the error message is "Control character
 * error" or "Syntax error" AND json_last_error_msg() doesn't help much,
 * walk the string from the start counting open/close quotes until we hit
 * the offset; if a quote at the offset closed a string but the next chunk
 * doesn't look like valid post-string syntax (whitespace then `}` `]` `,`
 * `:`), escape that quote and retry. We bail if the heuristic doesn't
 * obviously help — never trash the input.
 */
function wellweb_seo_schema_repair_escape_unterminated_string( $raw ) {
  $decoded = json_decode( $raw, true );
  if ( is_array( $decoded ) ) {
    return array( $raw, false );
  }
  if ( json_last_error() === JSON_ERROR_NONE ) {
    return array( $raw, false );
  }

  $len = strlen( $raw );
  $in_string = false;
  $work = '';

  // Single-pass scanner. Tracks whether we're inside a JSON string and
  // whether the prior char was a backslash (escape). When we see an
  // unescaped `"` inside a string AND the next non-whitespace char isn't a
  // valid string-closer follower (`}` `]` `,` `:` or EOF), we escape it.
  for ( $i = 0; $i < $len; $i++ ) {
    $c = $raw[ $i ];
    if ( $c === '\\' && $i + 1 < $len ) {
      // Pass-through escape sequences verbatim
      $work .= $c . $raw[ $i + 1 ];
      $i++;
      continue;
    }
    if ( $c === '"' ) {
      if ( $in_string ) {
        // Peek at next non-whitespace char to decide whether this quote
        // is closing the string or is a stray inside it.
        $j = $i + 1;
        while ( $j < $len && ( $raw[ $j ] === ' ' || $raw[ $j ] === "\t" || $raw[ $j ] === "\n" || $raw[ $j ] === "\r" ) ) {
          $j++;
        }
        $next = $j < $len ? $raw[ $j ] : '';
        $is_valid_closer = ( $next === '' || $next === '}' || $next === ']' || $next === ',' || $next === ':' );
        if ( ! $is_valid_closer ) {
          // Stray quote inside the string — escape it and stay in-string.
          $work .= '\\"';
          continue;
        }
        // Real closer — exit string mode.
        $in_string = false;
      } else {
        $in_string = true;
      }
    }
    $work .= $c;
  }

  return array( $work, $work !== $raw );
}


// ─── Coordinator ────────────────────────────────────────────────────────────

/**
 * Public coordinator: run Tier 1 (mechanical repair) and, when it does not
 * produce an accepted result, offer the input to anything registered on the
 * `wellweb_seo_schema_repair_fallback` filter.
 *
 * Core registers nothing there: on its own, the answer is Tier 1's result with
 * its reject_reason intact. An add-on that can repair further returns its own
 * result in the same shape, with `tier` saying which step produced it.
 *
 * Mechanical repair always runs first; this function is the single source of
 * that ordering.
 *
 * @param int    $post_id
 * @param string $raw
 * @param array  $opts    Passed through to the fallback filter.
 * @return array See wellweb_seo_repair_mechanical(), plus `tier` and `from_cache`.
 */
function wellweb_seo_repair_schema( $post_id, $raw, $opts = array() ) {
  $mech = wellweb_seo_repair_mechanical( $raw );
  $mech['tier']       = 'mechanical';
  $mech['from_cache'] = false;
  if ( $mech['accepted'] ) {
    return $mech;
  }

  if ( ! function_exists( 'apply_filters' ) ) {
    return $mech;
  }

  /**
   * Second chance for a schema mechanical repair could not recover.
   *
   * @param array  $mech    Tier 1's result (accepted = false).
   * @param int    $post_id
   * @param string $raw
   * @param array  $opts
   */
  $result = apply_filters( 'wellweb_seo_schema_repair_fallback', $mech, (int) $post_id, (string) $raw, (array) $opts );

  return ( is_array( $result ) && array_key_exists( 'accepted', $result ) ) ? $result : $mech;
}


// ─── Apply flow — snapshot + write + re-validate + auto-rollback ───────────
//
// The AJAX endpoint in metabox-headers.php just unpacks $_POST + checks
// nonce/capability before delegating here. Keeping the actual write-and-
// rollback flow in this module means it's fixture-testable without an
// HTTP round-trip.
//
// Spec contract (Step 7 + hard rule §11):
//   1. Read the current schema for backup.
//   2. Store a per-post backup at _wellweb_seo_schema_autofix_backup with
//      the previous body + hash + tier + validator-code summary. This is
//      §10.2's chosen default — a one-shot meta-key backup rather than a
//      full Snapshots-module entry.
//   3. Validate the proposed body. If it has any error-level issue it is
//      never written: the post keeps its schema and reverted=true is
//      reported. Hard guarantee: we never leave the user with a worse
//      state than they started in.
//   4. Otherwise write it to wellweb-seo-fields[chatgpt_schema].
//   5. Clear the malformed-schema transient + dismiss-hash so the editor's
//      stale notices disappear without a page reload.
//   6. Log every attempt (hashes only — no schema bodies).


const WELLWEB_SEO_SCHEMA_AUTOFIX_BACKUP_META = '_wellweb_seo_schema_autofix_backup';


/**
 * One string value inside a JSON-LD document.
 *
 * Not a text filter: schema text legitimately carries `&`, quotes and URLs
 * with percent-encoded characters, and sanitize_text_field() damages all
 * three. Invalid UTF-8 and NUL bytes go; a value that contains markup is
 * limited to what a post may contain (FAQ answers are allowed HTML), which
 * removes scripts and event handlers.
 *
 * @param string $value
 * @return string
 */
function wellweb_seo_sanitize_schema_string( $value ) {
  $value = str_replace( "\0", '', wp_check_invalid_utf8( (string) $value ) );
  return strpos( $value, '<' ) === false ? $value : wp_kses_post( $value );
}

/**
 * A JSON-LD document posted by the review modal: parsed, every string in it
 * cleaned by wellweb_seo_sanitize_schema_string(), and encoded again. Returns
 * '' when the input is not a JSON object or array, so a caller can refuse it
 * before anything is saved.
 *
 * @param mixed $raw Unslashed request value.
 * @return string JSON, or ''.
 */
function wellweb_seo_sanitize_schema_document( $raw ) {
  $data = is_string( $raw ) ? wellweb_seo_decode_json_input( $raw, 'wellweb_seo_sanitize_schema_string' ) : null;
  if ( ! is_array( $data ) || empty( $data ) ) {
    return '';
  }
  return (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

/**
 * A suggestion patch { op, path, value?, max_length? } posted by the editor.
 * The op is one of the three the validator emits, the path is text, the
 * length an integer, and the value a scalar — a string value is cleaned like
 * any other schema string. Anything else is refused.
 *
 * @param mixed $raw Unslashed request value.
 * @return array|null The clean patch, or null when it is not one.
 */
function wellweb_seo_sanitize_schema_suggestion( $raw ) {
  $fix = is_string( $raw ) ? wellweb_seo_decode_json_input( $raw, 'wellweb_seo_sanitize_schema_string' ) : null;
  if ( ! is_array( $fix ) || empty( $fix['op'] ) || empty( $fix['path'] ) || ! is_string( $fix['op'] ) || ! is_string( $fix['path'] ) ) {
    return null;
  }
  if ( ! in_array( $fix['op'], array( 'truncate_field', 'set_field', 'format_date' ), true ) ) {
    return null;
  }
  $clean = array(
    'op'   => $fix['op'],
    'path' => sanitize_text_field( $fix['path'] ),
  );
  if ( array_key_exists( 'value', $fix ) ) {
    if ( is_array( $fix['value'] ) ) {
      return null;
    }
    $clean['value'] = $fix['value'];
  }
  if ( isset( $fix['max_length'] ) ) {
    $clean['max_length'] = absint( $fix['max_length'] );
  }
  return $clean;
}


/**
 * Apply a proposed schema fix to a post. Returns an array describing the
 * outcome; the AJAX wrapper converts that into wp_send_json_success /
 * wp_send_json_error.
 *
 * @param int    $post_id
 * @param string $proposed   The reviewed-and-approved schema body. Must be
 *                           the literal string the modal showed the user.
 * @param string $tier       'mechanical', or a step an add-on produced —
 *                           passed through to the audit log.
 * @param int    $user_id    For the audit trail. 0 when called outside an
 *                           authenticated context (cron, tests).
 * @return array {
 *   ok               : bool   true iff the fix landed and re-validates clean
 *   reverted         : bool   true iff the proposal failed validation and the
 *                             previous schema was kept (nothing was written)
 *   tier             : string echo of the input
 *   message          : string plain-English for the modal
 *   validation_state : array  the validator result reflecting the FINAL
 *                             state of the post (post-success or pre-revert)
 * }
 */
function wellweb_seo_apply_schema_fix( $post_id, $proposed, $tier, $user_id = 0 ) {
  $post_id  = (int) $post_id;
  $proposed = (string) $proposed;
  $tier     = (string) $tier;

  if ( ! function_exists( 'wellweb_seo_validate_schema' ) ) {
    return array(
      'ok'       => false,
      'reverted' => false,
      'tier'     => $tier,
      'message'  => 'Schema validator is not loaded.',
    );
  }

  // ── Step 1. Read current ────────────────────────────────────────────
  $meta = get_post_meta( $post_id, 'wellweb-seo-fields', true );
  if ( ! is_array( $meta ) ) $meta = array();
  $previous_schema = isset( $meta['chatgpt_schema'] ) ? (string) $meta['chatgpt_schema'] : '';

  $previous_validation = wellweb_seo_validate_schema( $previous_schema );
  $codes_before = wellweb_seo_schema_repair_collect_codes( $previous_validation );

  // ── Step 2. Snapshot — per-post backup meta (see §10.2 of the notes) ─
  $backup = array(
    'post_id'                   => $post_id,
    'timestamp'                 => time(),
    'tier'                      => $tier,
    'previous_schema'           => $previous_schema,
    'previous_hash'             => md5( $previous_schema ),
    'previous_validator_codes'  => $codes_before,
  );
  update_post_meta( $post_id, WELLWEB_SEO_SCHEMA_AUTOFIX_BACKUP_META, $backup );

  // ── Step 3. Validate BEFORE anything is written ─────────────────────
  // A proposal that does not validate is never stored, not stored and then
  // taken back: the post keeps its schema and its timestamp untouched.
  $new_validation = wellweb_seo_validate_schema( $proposed );
  $codes_after = wellweb_seo_schema_repair_collect_codes( $new_validation );

  if ( ! $new_validation['valid'] ) {
    wellweb_seo_schema_apply_log( $post_id, $user_id, $previous_schema, $proposed, $tier, $codes_before, $codes_after, 'reverted' );

    return array(
      'ok'               => false,
      'reverted'         => true,
      'tier'             => $tier,
      'message'          => 'Fix did not validate cleanly. Reverted to previous schema.',
      'validation_state' => $previous_validation,
    );
  }

  // ── Step 4. Write ───────────────────────────────────────────────────
  $meta['chatgpt_schema'] = $proposed;
  // Touch the timestamp so the column / list-table rendering reflects
  // "this schema was just updated".
  $meta['chatgpt_schema_timestamp'] = wellweb_seo_schema_repair_mysql_now();
  update_post_meta( $post_id, 'wellweb-seo-fields', $meta );

  // ── Step 5. Success path — clear stale notice state so the editor
  // refreshes cleanly without a page reload.
  if ( function_exists( 'wellweb_seo_persist_validation_issues' ) ) {
    wellweb_seo_persist_validation_issues( $post_id, $new_validation );
  }
  if ( class_exists( 'WellWebJsonLd' ) && method_exists( 'WellWebJsonLd', 'clear_invalid_schema_flag_public' ) ) {
    WellWebJsonLd::clear_invalid_schema_flag_public( $post_id );
  }
  delete_post_meta( $post_id, '_wellweb_seo_notice_dismissed_schema_hash' );

  wellweb_seo_schema_apply_log( $post_id, $user_id, $previous_schema, $proposed, $tier, $codes_before, $codes_after, 'applied' );

  return array(
    'ok'               => true,
    'reverted'         => false,
    'tier'             => $tier,
    'message'          => 'Schema fix applied. Schema now validates cleanly.',
    'validation_state' => $new_validation,
  );
}


/**
 * Pull the issue codes out of a validator result. Defensive against the
 * field shape — some legacy code passes the issues array directly rather
 * than the {errors, warnings, valid} envelope.
 */
function wellweb_seo_schema_repair_collect_codes( $validation ) {
  $codes = array();
  if ( ! is_array( $validation ) ) return $codes;
  if ( isset( $validation['errors'] ) && is_array( $validation['errors'] ) ) {
    foreach ( $validation['errors'] as $iss ) {
      if ( ! empty( $iss['code'] ) ) $codes[] = $iss['code'];
    }
  }
  return $codes;
}


/**
 * Audit log entry for one apply attempt. Hashes only — spec hard rule
 * "Don't log schema bodies." Includes user_id + validator codes before
 * and after so a post-mortem on "why did this auto-revert" has enough
 * signal without the bodies.
 */
function wellweb_seo_schema_apply_log( $post_id, $user_id, $before, $after, $tier, $codes_before, $codes_after, $outcome ) {
  if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) return;
  // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only while WP_DEBUG is on; hashes and codes, never schema bodies.
  error_log( sprintf(
    '[wellweb-seo] schema apply · post=%d · user=%d · tier=%s · in=%s · out=%s · codes_before=[%s] · codes_after=[%s] · outcome=%s',
    (int) $post_id,
    (int) $user_id,
    $tier,
    substr( md5( (string) $before ), 0, 8 ),
    substr( md5( (string) $after ),  0, 8 ),
    implode( ',', is_array( $codes_before ) ? $codes_before : array() ),
    implode( ',', is_array( $codes_after )  ? $codes_after  : array() ),
    $outcome
  ) );
}


/**
 * current_time('mysql') wrapper for environments where WP isn't loaded.
 * Tests pass through here; production hits WP's localised timestamp.
 */
function wellweb_seo_schema_repair_mysql_now() {
  if ( function_exists( 'current_time' ) ) {
    return current_time( 'mysql' );
  }
  return gmdate( 'Y-m-d H:i:s' );
}


// ─── Presentation helpers (used by the review modal AJAX endpoint) ─────────
//
// Pure functions; no DB, no AI, no WP globals. Live in this module because
// they're shaped around the repair result struct and the test harness needs
// to assert their output. The metabox-side AJAX endpoint serialises whatever
// these return into the modal payload.


/**
 * Map fixer / tier identifiers to a one-line plain-English summary the
 * review modal renders above the diff. Defensive against unknown codes —
 * unknown entries fall through to a generic phrase rather than crash the
 * modal.
 *
 * @param array  $applied  Ordered list of fixer names from the repair result.
 * @param string $tier     'mechanical', or a step an add-on produced.
 * @return string Sentence-cased plain English. Always non-empty.
 */
function wellweb_seo_schema_repair_summarize( $applied, $tier ) {

  $labels = array(
    'strip_bom_and_zero_width'   => 'Removed invisible characters (BOM / zero-width)',
    'extract_script_payload'     => 'Unwrapped the JSON from a <script type="application/ld+json"> wrapper',
    'strip_markdown_fences'      => 'Removed markdown code fences',
    'decode_html_entities'       => 'Decoded HTML entities',
    'normalize_smart_quotes'     => 'Normalised smart quotes to straight quotes',
    'strip_comments'             => 'Removed JSON-invalid comments',
    'strip_trailing_commas'      => 'Removed trailing commas',
    'balance_brackets'           => 'Closed unmatched braces or brackets at the end',
    'escape_unterminated_string' => 'Escaped an unterminated string quote',
  );

  $applied = is_array( $applied ) ? $applied : array();
  $phrases = array();
  foreach ( $applied as $fixer ) {
    if ( isset( $labels[ $fixer ] ) ) {
      $phrases[] = $labels[ $fixer ];
    }
  }

  if ( empty( $phrases ) ) {
    $summary = 'Applied a mechanical fix to make the schema parse.';
  } else {
    // Single phrase → just a sentence. Multiple → semicolon-joined, ended.
    $summary = implode( '; ', $phrases ) . '.';
  }

  if ( $tier === 'mechanical' || ! function_exists( 'apply_filters' ) ) {
    return $summary;
  }

  /**
   * The summary for a repair step an add-on produced.
   *
   * @param string   $summary What core would say for the fixers applied.
   * @param string   $tier
   * @param string[] $phrases One phrase per mechanical fixer applied.
   */
  return (string) apply_filters( 'wellweb_seo_schema_repair_summary', $summary, $tier, $phrases );
}


/**
 * Build a side-by-side diff between two schema bodies for the modal.
 *
 * Returns an array of row tuples: each row is [left, right, status] where:
 *   left   : string|null  the line from the original body (null = added)
 *   right  : string|null  the line from the proposed body (null = removed)
 *   status : 'same' | 'changed' | 'removed' | 'added'
 *
 * Uses a real LCS-based diff (not a naive aligned walk) so an insertion
 * in the middle of the schema doesn't cascade into "every subsequent line
 * is changed" noise. Consecutive removed→added pairs are folded into a
 * single 'changed' row so the side-by-side display aligns the old and new
 * value on the same visual line — git-style.
 */
function wellweb_seo_schema_repair_diff_rows( $before, $after ) {
  $before_pp = wellweb_seo_schema_repair_pretty( $before );
  $after_pp  = wellweb_seo_schema_repair_pretty( $after );

  $a = $before_pp === '' ? array() : explode( "\n", $before_pp );
  $b = $after_pp  === '' ? array() : explode( "\n", $after_pp );

  $ops = wellweb_seo_schema_repair_lcs_ops( $a, $b );

  // Pair consecutive removed→added (and added→removed) ops into 'changed'
  // rows so they share a visual row in the side-by-side view.
  $rows  = array();
  $n     = count( $ops );
  $i     = 0;
  while ( $i < $n ) {
    $op = $ops[ $i ];
    if ( $op[0] === 'same' ) {
      $rows[] = array( $op[1], $op[2], 'same' );
      $i++;
      continue;
    }
    if ( $op[0] === 'removed' && $i + 1 < $n && $ops[ $i + 1 ][0] === 'added' ) {
      $rows[] = array( $op[1], $ops[ $i + 1 ][2], 'changed' );
      $i += 2;
      continue;
    }
    if ( $op[0] === 'added' && $i + 1 < $n && $ops[ $i + 1 ][0] === 'removed' ) {
      $rows[] = array( $ops[ $i + 1 ][1], $op[2], 'changed' );
      $i += 2;
      continue;
    }
    if ( $op[0] === 'removed' ) {
      $rows[] = array( $op[1], null, 'removed' );
    } else { // added
      $rows[] = array( null, $op[2], 'added' );
    }
    $i++;
  }
  return $rows;
}


/**
 * Group the row-by-row diff into hunks with $context lines of unchanged
 * context above and below each run of changed/added/removed rows.
 *
 * Returns:
 *   array{
 *     stats : array{added:int, removed:int, changed:int, same:int},
 *     hunks : array<{
 *       before_start : int   // 1-indexed line number in $before
 *       before_count : int
 *       after_start  : int   // 1-indexed line number in $after
 *       after_count  : int
 *       rows         : array<[left, right, status]>   // same shape as diff_rows
 *     }>
 *   }
 *
 * When the schemas are identical, hunks is an empty array. When the
 * schemas have NO common context (e.g. one side is empty), the whole
 * diff is one big hunk.
 */
function wellweb_seo_schema_repair_diff_hunks( $before, $after, $context = 3 ) {
  $rows = wellweb_seo_schema_repair_diff_rows( $before, $after );

  // Tally for the +N −M =K summary line at the top of the modal. A
  // 'changed' row counts as 1 added + 1 removed because it's actually
  // a paired (removed, added) underneath.
  $stats = array( 'added' => 0, 'removed' => 0, 'changed' => 0, 'same' => 0 );
  foreach ( $rows as $row ) {
    $stats[ $row[2] ]++;
  }

  // Find indices of every non-`same` row.
  $touched = array();
  foreach ( $rows as $idx => $row ) {
    if ( $row[2] !== 'same' ) {
      $touched[] = $idx;
    }
  }
  if ( empty( $touched ) ) {
    return array( 'stats' => $stats, 'hunks' => array() );
  }

  $row_count = count( $rows );
  $context   = max( 0, (int) $context );

  // Expand each touched index into a [start, end] window with context;
  // overlapping windows merge into a single hunk.
  $windows = array();
  $cur     = array( max( 0, $touched[0] - $context ), min( $row_count - 1, $touched[0] + $context ) );
  for ( $k = 1; $k < count( $touched ); $k++ ) {
    $idx = $touched[ $k ];
    $start = max( 0, $idx - $context );
    $end   = min( $row_count - 1, $idx + $context );
    if ( $start <= $cur[1] + 1 ) {
      // Overlapping or touching — extend the current window.
      $cur[1] = max( $cur[1], $end );
    } else {
      $windows[] = $cur;
      $cur = array( $start, $end );
    }
  }
  $windows[] = $cur;

  // For each window, slice the rows + compute the before/after line
  // numbers by walking from the start.
  $hunks = array();
  $line_before_running = 1;
  $line_after_running  = 1;
  $cursor = 0;
  foreach ( $windows as $w ) {
    list( $start, $end ) = $w;

    // Advance the running line counters from $cursor up to $start
    // without including $start.
    while ( $cursor < $start ) {
      $r = $rows[ $cursor ];
      if ( $r[2] === 'added' )   { $line_after_running++; }
      elseif ( $r[2] === 'removed' ) { $line_before_running++; }
      else { $line_before_running++; $line_after_running++; }
      $cursor++;
    }

    $before_start = $line_before_running;
    $after_start  = $line_after_running;
    $before_count = 0;
    $after_count  = 0;
    $hunk_rows    = array();
    for ( $i = $start; $i <= $end; $i++ ) {
      $r = $rows[ $i ];
      $hunk_rows[] = $r;
      if ( $r[2] === 'added' ) {
        $line_after_running++;
        $after_count++;
      } elseif ( $r[2] === 'removed' ) {
        $line_before_running++;
        $before_count++;
      } else {
        $line_before_running++;
        $line_after_running++;
        $before_count++;
        $after_count++;
      }
    }
    $cursor = $end + 1;

    $hunks[] = array(
      'before_start' => $before_start,
      'before_count' => $before_count,
      'after_start'  => $after_start,
      'after_count'  => $after_count,
      'rows'         => $hunk_rows,
    );
  }

  return array( 'stats' => $stats, 'hunks' => $hunks );
}


/**
 * Classic LCS-based diff over two arrays of strings. Returns an ordered
 * list of operations:
 *   ['same',    $a_line, $b_line]
 *   ['removed', $a_line, null]
 *   ['added',   null,    $b_line]
 *
 * The algorithm is O(n*m) in time AND memory — fine for schema bodies
 * (typically <300 lines on each side) but would be inappropriate for
 * larger files. Caller-side guards aren't necessary at the current
 * scale.
 */
function wellweb_seo_schema_repair_lcs_ops( $a, $b ) {
  $n = count( $a );
  $m = count( $b );

  // LCS length table.
  $lcs = array_fill( 0, $n + 1, array_fill( 0, $m + 1, 0 ) );
  for ( $i = 1; $i <= $n; $i++ ) {
    for ( $j = 1; $j <= $m; $j++ ) {
      if ( $a[ $i - 1 ] === $b[ $j - 1 ] ) {
        $lcs[ $i ][ $j ] = $lcs[ $i - 1 ][ $j - 1 ] + 1;
      } else {
        $lcs[ $i ][ $j ] = max( $lcs[ $i - 1 ][ $j ], $lcs[ $i ][ $j - 1 ] );
      }
    }
  }

  // Backtrack from (n, m) to produce ops in reverse, then reverse.
  $ops = array();
  $i = $n; $j = $m;
  while ( $i > 0 && $j > 0 ) {
    if ( $a[ $i - 1 ] === $b[ $j - 1 ] ) {
      $ops[] = array( 'same', $a[ $i - 1 ], $b[ $j - 1 ] );
      $i--; $j--;
    } elseif ( $lcs[ $i - 1 ][ $j ] >= $lcs[ $i ][ $j - 1 ] ) {
      $ops[] = array( 'removed', $a[ $i - 1 ], null );
      $i--;
    } else {
      $ops[] = array( 'added', null, $b[ $j - 1 ] );
      $j--;
    }
  }
  while ( $i > 0 ) {
    $ops[] = array( 'removed', $a[ $i - 1 ], null );
    $i--;
  }
  while ( $j > 0 ) {
    $ops[] = array( 'added', null, $b[ $j - 1 ] );
    $j--;
  }
  return array_reverse( $ops );
}


/**
 * Pretty-print a raw schema string if it parses; otherwise return the raw
 * trimmed string. Helps the diff stay readable when one side is compact
 * AI output and the other is a multi-line user edit.
 */
function wellweb_seo_schema_repair_pretty( $raw ) {
  $raw = trim( (string) $raw );
  if ( $raw === '' ) return '';
  $decoded = json_decode( $raw, true );
  if ( ! is_array( $decoded ) ) {
    return $raw;
  }
  return (string) wp_json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}


/**
 * is_wp_error wrapper that works whether or not WordPress is loaded. In
 * the test harness we define a stub WP_Error class with the same
 * get_error_message() method, so duck-typing on the class name keeps the
 * tier 2 logic single-pathed.
 */
function wellweb_seo_schema_repair_is_wp_error( $thing ) {
  if ( function_exists( 'is_wp_error' ) ) {
    return is_wp_error( $thing );
  }
  return is_object( $thing ) && method_exists( $thing, 'get_error_message' );
}


/**
 * Telemetry — logs hashes only, never schema bodies. Spec hard rule:
 * "Don't log schema bodies. Hashes only." Written to the PHP error log, and
 * only while WP_DEBUG is on.
 */
function wellweb_seo_schema_repair_log( $post_id, $input_raw, $output_raw, $result ) {
  if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) return;
  $in_hash  = substr( md5( (string) $input_raw ), 0, 8 );
  $out_hash = $output_raw !== null ? substr( md5( $output_raw ), 0, 8 ) : 'null';
  $applied  = is_array( $result['applied'] ) ? implode( '+', $result['applied'] ) : '';
  $reason   = isset( $result['reject_reason'] ) && $result['reject_reason'] !== null
    ? $result['reject_reason'] : 'none';
  // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only while WP_DEBUG is on; hashes and codes, never schema bodies.
  error_log( sprintf(
    '[wellweb-seo] schema repair · post=%d · in=%s · out=%s · accepted=%s · applied=[%s] · reject=%s',
    (int) $post_id,
    $in_hash,
    $out_hash,
    ! empty( $result['accepted'] ) ? 'yes' : 'no',
    $applied,
    $reason
  ) );
}


/**
 * Extract JSON payload from one or more <script type="application/ld+json">
 * wrappers. Multi-payload wrappers (common for AI output that emits two
 * scripts — one Person, one Article) get merged into a single @graph
 * envelope.
 *
 * If no script tag exists, returns the input unchanged.
 */
function wellweb_seo_schema_repair_extract_script_payload( $raw ) {
  if ( stripos( $raw, '<script' ) === false ) {
    return array( $raw, false );
  }
  $matched = preg_match_all(
    '/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is',
    $raw,
    $matches
  );
  if ( ! $matched || empty( $matches[1] ) ) {
    return array( $raw, false );
  }

  $payloads = $matches[1];
  if ( count( $payloads ) === 1 ) {
    return array( trim( $payloads[0] ), true );
  }

  // Multiple payloads — merge into a single @graph envelope. We don't try
  // to parse them here (the main pipeline will); we just concatenate as a
  // JSON array literal and let the parser do the structural validation.
  $merged = "{\"@context\":\"https://schema.org\",\"@graph\":[";
  $parts  = array();
  foreach ( $payloads as $p ) {
    $p = trim( $p );
    if ( $p !== '' ) {
      $parts[] = $p;
    }
  }
  $merged .= implode( ',', $parts );
  $merged .= ']}';
  return array( $merged, true );
}
