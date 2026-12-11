<?php
/**
 * Bulk run undo log.
 *
 * Each Bulk AI sweep gets a unique run id. Before any meta is overwritten,
 * the existing value is captured into a transient keyed by run id. After
 * completion (or at any point within 7 days) the user can click Undo to
 * restore the original values — except for posts that were edited since the
 * run (those are skipped to preserve the user's later edits).
 *
 * Storage:
 *   wellweb_seo_run_{run_id}      — run header (7d TTL)
 *   wellweb_seo_run_{run_id}_{n}  — the run's items, one chunk per batch
 *   wellweb_seo_runs_index        — list of recent run ids (capped at 20)
 *
 * Public API:
 *   wellweb_seo_run_start($kind)             → returns new run_id
 *   wellweb_seo_run_record($run_id, $post_id, $field_key, $before, $after)
 *   wellweb_seo_run_finish($run_id)
 *   wellweb_seo_run_undo($run_id)            → returns ['restored'=>n,'skipped'=>n,'errors'=>[]]
 *   wellweb_seo_run_recent($limit = 10)      → array of run summaries
 *   wellweb_seo_run_get($run_id)             → full record or null
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const WELLWEB_SEO_RUN_TTL    = 7 * DAY_IN_SECONDS;
const WELLWEB_SEO_RUN_INDEX  = 'wellweb_seo_runs_index';
const WELLWEB_SEO_RUN_PREFIX = 'wellweb_seo_run_';

/**
 * Field kinds the undo log understands.
 *
 * Each kind maps to a (read, write) pair so the undo handler knows how to
 * restore the original value. We use small closures so adding a new kind
 * means adding one entry here.
 */
function wellweb_seo_run_field_handlers() {
  return array(
    // SEO title — stored under wellweb-seo-fields[title][0]
    'seo_title' => array(
      'read'  => function( $post_id ) {
        $meta = (array) get_post_meta( $post_id, 'wellweb-seo-fields', true );
        return ! empty( $meta['title'] ) ? ( (array) $meta['title'] )[0] : '';
      },
      'write' => function( $post_id, $value ) {
        $meta = (array) get_post_meta( $post_id, 'wellweb-seo-fields', true );
        $meta['title'] = $value === '' ? array() : array( $value );
        update_post_meta( $post_id, 'wellweb-seo-fields', $meta );
      },
    ),
    'seo_description' => array(
      'read'  => function( $post_id ) {
        $meta = (array) get_post_meta( $post_id, 'wellweb-seo-fields', true );
        return ! empty( $meta['description'] ) ? ( (array) $meta['description'] )[0] : '';
      },
      'write' => function( $post_id, $value ) {
        $meta = (array) get_post_meta( $post_id, 'wellweb-seo-fields', true );
        $meta['description'] = $value === '' ? array() : array( $value );
        update_post_meta( $post_id, 'wellweb-seo-fields', $meta );
      },
    ),
    'image_alt' => array(
      'read'  => function( $post_id ) {
        return (string) get_post_meta( $post_id, '_wp_attachment_image_alt', true );
      },
      'write' => function( $post_id, $value ) {
        update_post_meta( $post_id, '_wp_attachment_image_alt', $value );
      },
    ),
    'schema' => array(
      'read'  => function( $post_id ) {
        $meta = (array) get_post_meta( $post_id, 'wellweb-seo-fields', true );
        return ! empty( $meta['chatgpt_schema'] ) ? $meta['chatgpt_schema'] : '';
      },
      'write' => function( $post_id, $value ) {
        $meta = (array) get_post_meta( $post_id, 'wellweb-seo-fields', true );
        $meta['chatgpt_schema'] = $value;
        update_post_meta( $post_id, 'wellweb-seo-fields', $meta );
      },
    ),
  );
}


// ─── Chunked log store ─────────────────────────────────────────────────────
//
// A log is a small header transient plus numbered chunk transients holding the
// items. Items recorded during a request are buffered in memory and written
// once, as one new chunk, so recording an item never rewrites what is already
// stored: the work for a run of N items is linear, whatever its size.
//
//   {key}        header: the run's own fields, 'chunks' (how many), 'count'
//   {key}_{n}    chunk n: a list of items
//
// Both the undo log (wellweb_seo_run_{id}) and the Bulk preview
// (wellweb_seo_dryrun_{id}) are stored this way.

const WELLWEB_SEO_RUNLOG_CHUNK = 100;

/**
 * Items recorded in this request and not yet written, by log key.
 */
function &wellweb_seo_runlog_buffer() {
  static $buffer = array();
  return $buffer;
}

/**
 * Load a header, or null. A header is the record wellweb_seo_runlog_create()
 * wrote: it names its run. A chunk is a plain list and never passes, so a
 * key that happens to address a chunk ("{id}_0") is not mistaken for a run.
 */
function wellweb_seo_runlog_load( $key ) {
  $header = get_transient( $key );
  if ( ! is_array( $header ) || empty( $header['run_id'] ) || ! is_string( $header['run_id'] ) ) {
    return null;
  }
  // The key must be the one this header was stored under.
  if ( substr( $key, -strlen( $header['run_id'] ) ) !== $header['run_id'] ) {
    return null;
  }
  return $header;
}

function wellweb_seo_runlog_create( $key, $header, $ttl ) {
  $header['chunks'] = 0;
  $header['count']  = 0;
  $header['ttl']    = (int) $ttl;
  unset( $header['items'] );
  set_transient( $key, $header, (int) $ttl );
}

/**
 * Queue one item for a log. Nothing is written until the buffer fills, the
 * log is read, or the request ends.
 */
function wellweb_seo_runlog_append( $key, $item ) {
  $buffer = &wellweb_seo_runlog_buffer();
  if ( ! isset( $buffer[ $key ] ) ) {
    // One read per request, to refuse items for a log that does not exist.
    if ( null === wellweb_seo_runlog_load( $key ) ) {
      return false;
    }
    $buffer[ $key ] = array();
  }
  $buffer[ $key ][] = $item;
  if ( count( $buffer[ $key ] ) >= WELLWEB_SEO_RUNLOG_CHUNK ) {
    wellweb_seo_runlog_flush( $key );
  }
  return true;
}

/**
 * Write buffered items as a new chunk. With no key, flushes every log.
 */
function wellweb_seo_runlog_flush( $key = null ) {
  $buffer = &wellweb_seo_runlog_buffer();
  $keys   = null === $key ? array_keys( $buffer ) : array( $key );
  foreach ( $keys as $k ) {
    if ( empty( $buffer[ $k ] ) ) {
      continue;
    }
    $items        = $buffer[ $k ];
    $buffer[ $k ] = array();
    $header       = wellweb_seo_runlog_load( $k );
    if ( null === $header ) {
      continue;
    }
    $ttl = wellweb_seo_runlog_ttl( $header );
    $n   = (int) ( $header['chunks'] ?? 0 );
    set_transient( $k . '_' . $n, $items, $ttl );
    $header['chunks'] = $n + 1;
    $header['count']  = wellweb_seo_runlog_count( $header ) + count( $items );
    set_transient( $k, $header, $ttl );
  }
}
add_action( 'shutdown', 'wellweb_seo_runlog_flush', 5, 0 );

function wellweb_seo_runlog_ttl( $header ) {
  return ! empty( $header['ttl'] ) ? (int) $header['ttl'] : WELLWEB_SEO_RUN_TTL;
}

/**
 * How many items a log holds, without loading them.
 */
function wellweb_seo_runlog_count( $header ) {
  if ( isset( $header['count'] ) ) {
    return (int) $header['count'];
  }
  // A record written before 2.33.8 keeps its items in the header.
  return isset( $header['items'] ) && is_array( $header['items'] ) ? count( $header['items'] ) : 0;
}

/**
 * The header alone, with anything buffered written first.
 */
function wellweb_seo_runlog_header( $key ) {
  wellweb_seo_runlog_flush( $key );
  return wellweb_seo_runlog_load( $key );
}

/**
 * The whole log: header fields plus 'items' gathered from every chunk.
 */
function wellweb_seo_runlog_read( $key ) {
  $header = wellweb_seo_runlog_header( $key );
  if ( null === $header ) {
    return null;
  }
  $items  = isset( $header['items'] ) && is_array( $header['items'] ) ? $header['items'] : array();
  $chunks = (int) ( $header['chunks'] ?? 0 );
  for ( $n = 0; $n < $chunks; $n++ ) {
    $chunk = get_transient( $key . '_' . $n );
    if ( is_array( $chunk ) ) {
      foreach ( $chunk as $item ) {
        $items[] = $item;
      }
    }
  }
  $header['items'] = $items;
  return $header;
}

/**
 * Change header fields. Items are not touched.
 */
function wellweb_seo_runlog_update( $key, $fields ) {
  $header = wellweb_seo_runlog_header( $key );
  if ( null === $header ) {
    return false;
  }
  set_transient( $key, array_merge( $header, $fields ), wellweb_seo_runlog_ttl( $header ) );
  return true;
}

function wellweb_seo_runlog_delete( $key ) {
  $buffer = &wellweb_seo_runlog_buffer();
  unset( $buffer[ $key ] );
  $header = wellweb_seo_runlog_load( $key );
  if ( null === $header ) {
    return;
  }
  $chunks = (int) ( $header['chunks'] ?? 0 );
  for ( $n = 0; $n < $chunks; $n++ ) {
    delete_transient( $key . '_' . $n );
  }
  delete_transient( $key );
}


function wellweb_seo_run_start( $kind ) {
  $run_id = wp_generate_uuid4();
  $record = array(
    'run_id'     => $run_id,
    'kind'       => sanitize_key( $kind ),
    'started_at' => time(),
    'status'     => 'open',
    'undone_at'  => 0,
  );
  wellweb_seo_runlog_create( WELLWEB_SEO_RUN_PREFIX . $run_id, $record, WELLWEB_SEO_RUN_TTL );

  // Push onto the index, capped at 20 most-recent
  $index = (array) get_option( WELLWEB_SEO_RUN_INDEX, array() );
  array_unshift( $index, array( 'run_id' => $run_id, 'kind' => $record['kind'], 'started_at' => $record['started_at'] ) );
  if ( count( $index ) > 20 ) {
    $index = array_slice( $index, 0, 20 );
  }
  update_option( WELLWEB_SEO_RUN_INDEX, $index, false );

  return $run_id;
}


function wellweb_seo_run_record( $run_id, $post_id, $field_key, $before, $after ) {
  if ( ! $run_id ) {
    return;
  }
  wellweb_seo_runlog_append( WELLWEB_SEO_RUN_PREFIX . $run_id, array(
    'post_id'   => (int) $post_id,
    'field'     => sanitize_key( $field_key ),
    'before'    => $before,
    'after'     => $after,
    'restored'  => false,
  ) );
}


function wellweb_seo_run_finish( $run_id ) {
  wellweb_seo_runlog_update( WELLWEB_SEO_RUN_PREFIX . $run_id, array(
    'status'      => 'finished',
    'finished_at' => time(),
  ) );
}


function wellweb_seo_run_get( $run_id ) {
  return wellweb_seo_runlog_read( WELLWEB_SEO_RUN_PREFIX . $run_id );
}


function wellweb_seo_run_recent( $limit = 10 ) {
  $index = (array) get_option( WELLWEB_SEO_RUN_INDEX, array() );
  $out = array();
  foreach ( array_slice( $index, 0, $limit ) as $entry ) {
    $rec = wellweb_seo_runlog_header( WELLWEB_SEO_RUN_PREFIX . $entry['run_id'] );
    if ( ! is_array( $rec ) ) continue; // expired
    $out[] = array(
      'run_id'     => $rec['run_id'],
      'kind'       => $rec['kind'],
      'started_at' => $rec['started_at'],
      'count'      => wellweb_seo_runlog_count( $rec ),
      'status'     => $rec['status'],
      'undone_at'  => isset( $rec['undone_at'] ) ? $rec['undone_at'] : 0,
    );
  }
  return $out;
}


/**
 * Restore the original values captured in a run.
 * Skips items where the current value differs from the recorded `after`
 * (someone edited the post after the run completed — preserve their work).
 *
 * Each chunk is read and written back once.
 */
function wellweb_seo_run_undo( $run_id ) {
  $key    = WELLWEB_SEO_RUN_PREFIX . $run_id;
  $header = wellweb_seo_runlog_header( $key );
  if ( ! $header ) {
    return array( 'restored' => 0, 'skipped' => 0, 'errors' => array( 'Run not found or expired' ) );
  }
  if ( ! empty( $header['undone_at'] ) ) {
    return array( 'restored' => 0, 'skipped' => 0, 'errors' => array( 'Already undone on ' . wp_date( 'Y-m-d H:i', (int) $header['undone_at'] ) ) );
  }

  $ttl    = wellweb_seo_runlog_ttl( $header );
  $tally  = array( 'restored' => 0, 'skipped' => 0, 'errors' => array() );

  // Items a record written before 2.33.8 keeps in its header.
  if ( ! empty( $header['items'] ) && is_array( $header['items'] ) ) {
    $header['items'] = wellweb_seo_run_undo_items( $header['items'], $tally );
  }
  $chunks = (int) ( $header['chunks'] ?? 0 );
  for ( $n = 0; $n < $chunks; $n++ ) {
    $chunk = get_transient( $key . '_' . $n );
    if ( ! is_array( $chunk ) ) {
      continue;
    }
    set_transient( $key . '_' . $n, wellweb_seo_run_undo_items( $chunk, $tally ), $ttl );
  }

  $header['status']    = 'undone';
  $header['undone_at'] = time();
  set_transient( $key, $header, $ttl );

  return $tally;
}

/**
 * Restore one list of items; returns it with the restored ones marked.
 */
function wellweb_seo_run_undo_items( $items, &$tally ) {
  $handlers = wellweb_seo_run_field_handlers();
  foreach ( $items as &$item ) {
    if ( ! empty( $item['restored'] ) ) {
      continue;
    }
    $h = isset( $handlers[ $item['field'] ] ) ? $handlers[ $item['field'] ] : null;
    if ( ! $h ) {
      $tally['errors'][] = sprintf( 'Unknown field: %s', $item['field'] );
      continue;
    }
    $current = $h['read']( $item['post_id'] );
    if ( $current !== $item['after'] ) {
      $tally['skipped']++;
      continue; // post was edited after the run; preserve the later edit
    }
    $h['write']( $item['post_id'], $item['before'] );
    $item['restored'] = true;
    $tally['restored']++;
  }
  unset( $item );
  return $items;
}


/**
 * Convenience wrapper: capture-and-write a value through one of the
 * registered field handlers, recording the change in the active run.
 *
 * Returns true if the write happened, false if the run is invalid.
 */
function wellweb_seo_run_apply( $run_id, $post_id, $field_key, $new_value ) {
  $handlers = wellweb_seo_run_field_handlers();
  if ( ! isset( $handlers[ $field_key ] ) ) {
    return false;
  }
  $h = $handlers[ $field_key ];
  $before = $h['read']( $post_id );
  $h['write']( $post_id, $new_value );
  wellweb_seo_run_record( $run_id, $post_id, $field_key, $before, $new_value );
  return true;
}


// ─── AJAX: undo a run ──────────────────────────────────────────────────────

add_action( 'wp_ajax_wellweb_seo_bulk_undo', 'wellweb_seo_bulk_undo_handler' );
function wellweb_seo_bulk_undo_handler() {
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
  }
  if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wellweb_seo_bulk' ) ) {
    wp_send_json_error( array( 'message' => 'Security check failed' ), 403 );
  }
  $run_id = sanitize_text_field( wp_unslash( $_POST['run_id'] ?? '' ) );
  if ( ! $run_id ) {
    wp_send_json_error( array( 'message' => 'Missing run id' ) );
  }
  $result = wellweb_seo_run_undo( $run_id );
  wp_send_json_success( $result );
}
