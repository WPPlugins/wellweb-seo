<?php

/**
 * Data Encryption class for securing API keys.
 *
 * Uses AES-256-CTR with HMAC-SHA256 authentication.
 *
 * Where the key comes from, first match wins:
 *   1. `wellweb_seo_encryption_key_material` — a filter another file may answer
 *      with { key, salt, source, secure } (used to keep a site's existing key).
 *   2. The WELLWEB_SEO_ENCRYPTION_KEY constant, if wp-config.php defines it.
 *   3. A random key generated once with random_bytes() and kept in the
 *      `wellweb_seo_encryption_key` option (not autoloaded).
 *
 * Format v2 (enc2:): base64( IV + ciphertext + HMAC-SHA256 )
 * Format v1 (enc:):  base64( IV + ciphertext ) — legacy, read-only
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
class WellWeb_Data_Encryption {

    /** Option holding the generated key, base64 of 48 random bytes. */
    const KEY_OPTION = 'wellweb_seo_encryption_key';

    /**
     * @var string Encryption method
     */
    private $method = 'aes-256-ctr';

    /**
     * @var string Encryption key
     */
    private $key;

    /**
     * @var string Salt appended to each value before encryption
     */
    private $salt;

    /**
     * @var string 'constant' | 'generated' | 'site' (supplied through the filter)
     */
    private $source;

    /**
     * @var bool Whether the key material is one the site can rely on
     */
    private $key_available;

    /**
     * @var bool Whether OpenSSL extension is loaded
     */
    private $openssl_available;

    /**
     * @param array|null $material Optional { key, salt, source, secure }; when
     *                             omitted, the filter, the constant, then the
     *                             generated key are tried in that order.
     */
    public function __construct( $material = null ) {
        $this->openssl_available = extension_loaded( 'openssl' );

        if ( ! is_array( $material ) && function_exists( 'apply_filters' ) ) {
            /**
             * Key material for encrypting saved credentials. Return
             * { key, salt, source, secure } to supply it; null for the default.
             *
             * @param array|null $material
             */
            $material = apply_filters( 'wellweb_seo_encryption_key_material', null );
        }

        if ( is_array( $material ) && isset( $material['key'], $material['salt'] ) && '' !== (string) $material['key'] ) {
            $this->key           = (string) $material['key'];
            $this->salt          = (string) $material['salt'];
            $this->source        = isset( $material['source'] ) ? (string) $material['source'] : 'site';
            $this->key_available = ! isset( $material['secure'] ) || (bool) $material['secure'];
            return;
        }

        if ( defined( 'WELLWEB_SEO_ENCRYPTION_KEY' ) && is_string( WELLWEB_SEO_ENCRYPTION_KEY ) && '' !== WELLWEB_SEO_ENCRYPTION_KEY ) {
            $this->key           = WELLWEB_SEO_ENCRYPTION_KEY;
            $this->salt          = hash_hmac( 'sha256', 'wellweb-seo-salt', WELLWEB_SEO_ENCRYPTION_KEY );
            $this->source        = 'constant';
            $this->key_available = true;
            return;
        }

        $bytes               = self::generated_key_bytes();
        $this->key           = substr( $bytes, 0, 32 );
        $this->salt          = bin2hex( substr( $bytes, 32, 16 ) );
        $this->source        = 'generated';
        $this->key_available = strlen( $bytes ) === 48;
    }

    /**
     * The generated key: read from its option, or created once and stored.
     *
     * @return string 48 raw bytes.
     */
    public static function generated_key_bytes() {
        $stored = function_exists( 'get_option' ) ? get_option( self::KEY_OPTION, '' ) : '';
        $bytes  = is_string( $stored ) ? base64_decode( $stored, true ) : false;
        if ( is_string( $bytes ) && strlen( $bytes ) === 48 ) {
            return $bytes;
        }

        $bytes = random_bytes( 48 );
        if ( function_exists( 'add_option' ) ) {
            // add_option() refuses when another request stored one first, so
            // whatever is stored after this is the key every request uses.
            add_option( self::KEY_OPTION, base64_encode( $bytes ), '', false );
            $stored = get_option( self::KEY_OPTION, '' );
            $again  = is_string( $stored ) ? base64_decode( $stored, true ) : false;
            if ( is_string( $again ) && strlen( $again ) === 48 ) {
                return $again;
            }
        }
        return $bytes;
    }

    /**
     * Where the key came from: 'constant', 'generated', or 'site'.
     *
     * @return string
     */
    public function key_source() {
        return $this->source;
    }

    /**
     * Whether credentials can be encrypted with a key the site can rely on.
     *
     * @return bool
     */
    public function has_secure_key(): bool {
        return $this->key_available && $this->openssl_available;
    }

    /**
     * Encrypt a value (v2 format with HMAC).
     *
     * Returns empty string on failure — never stores plaintext.
     *
     * @param string $value The value to encrypt
     * @return string The encrypted value (base64 encoded) or empty string
     */
    public function encrypt( $value ) {
        if ( empty( $value ) ) {
            return '';
        }

        if ( ! $this->openssl_available ) {
            return ''; // Never store plaintext
        }

        $iv_length = openssl_cipher_iv_length( $this->method );
        $iv        = openssl_random_pseudo_bytes( $iv_length );

        $raw = openssl_encrypt( $value . $this->salt, $this->method, $this->key, 0, $iv );

        if ( ! $raw ) {
            return '';
        }

        $payload = $iv . $raw;
        $hmac    = hash_hmac( 'sha256', $payload, $this->key, true ); // 32 bytes

        return 'enc2:' . base64_encode( $payload . $hmac );
    }

    /**
     * Decrypt a value — supports both v2 (enc2:) and v1 (enc:) formats.
     *
     * @param string $value The encrypted value
     * @return string The decrypted value
     */
    public function decrypt( $value ) {
        if ( empty( $value ) ) {
            return '';
        }

        if ( strpos( $value, 'enc2:' ) === 0 ) {
            return $this->decrypt_v2( $value );
        }

        if ( strpos( $value, 'enc:' ) === 0 ) {
            return $this->decrypt_v1( $value );
        }

        return $value; // Unencrypted legacy value
    }

    /**
     * Decrypt v2 format (with HMAC authentication).
     */
    private function decrypt_v2( $value ) {
        if ( ! $this->openssl_available ) {
            return '';
        }

        $raw = base64_decode( substr( $value, 5 ), true ); // 5 = strlen('enc2:')
        if ( ! $raw ) {
            return '';
        }

        // Extract HMAC (last 32 bytes)
        $hmac_length = 32;
        if ( strlen( $raw ) <= $hmac_length ) {
            return '';
        }

        $payload     = substr( $raw, 0, -$hmac_length );
        $stored_hmac = substr( $raw, -$hmac_length );

        // Verify HMAC — constant-time comparison
        $expected_hmac = hash_hmac( 'sha256', $payload, $this->key, true );
        if ( ! hash_equals( $expected_hmac, $stored_hmac ) ) {
            return ''; // Tampered or wrong key
        }

        // Decrypt payload (IV + ciphertext)
        $iv_length  = openssl_cipher_iv_length( $this->method );
        $iv         = substr( $payload, 0, $iv_length );
        $ciphertext = substr( $payload, $iv_length );

        $decrypted = openssl_decrypt( $ciphertext, $this->method, $this->key, 0, $iv );
        if ( ! $decrypted ) {
            return '';
        }

        // Verify and strip salt
        $salt_length = strlen( $this->salt );
        if ( substr( $decrypted, -$salt_length ) === $this->salt ) {
            return substr( $decrypted, 0, -$salt_length );
        }

        return '';
    }

    /**
     * Decrypt v1 format (legacy, no HMAC).
     */
    private function decrypt_v1( $value ) {
        if ( ! $this->openssl_available ) {
            return '';
        }

        $raw = base64_decode( substr( $value, 4 ), true ); // 4 = strlen('enc:')
        if ( ! $raw ) {
            return '';
        }

        $iv_length = openssl_cipher_iv_length( $this->method );
        $iv        = substr( $raw, 0, $iv_length );
        $raw       = substr( $raw, $iv_length );

        $decrypted = openssl_decrypt( $raw, $this->method, $this->key, 0, $iv );
        if ( ! $decrypted ) {
            return '';
        }

        $salt_length = strlen( $this->salt );
        if ( substr( $decrypted, -$salt_length ) === $this->salt ) {
            return substr( $decrypted, 0, -$salt_length );
        }

        return '';
    }
}

/**
 * URL / filesystem path for a bundled asset, anchored to the CORE plugin file.
 *
 * Core's `assets/` holds what core's own screens use, plus the shared design
 * system (`wpds.css`), which an add-on may enqueue too. An add-on's own scripts
 * live in the add-on's folder and are not here.
 *
 * Anchoring to WELLWEB_SEO_PLUGIN_FILE (rather than __DIR__) keeps these
 * location-independent.
 *
 * @param string $relative e.g. 'assets/js/options-general.js'
 * @return string
 */
function wellweb_seo_asset_url( $relative ) {
    return plugins_url( $relative, WELLWEB_SEO_PLUGIN_FILE );
}

/**
 * @param string $relative e.g. 'assets/js/options-general.js'
 * @return string Absolute filesystem path, for filemtime() cache-busting.
 */
function wellweb_seo_asset_path( $relative ) {
    return plugin_dir_path( WELLWEB_SEO_PLUGIN_FILE ) . $relative;
}

/**
 * Decode a JSON request field and sanitise every string in it.
 *
 * json_decode() is not sanitisation — it only changes the shape of whatever
 * arrived — so every string leaf goes through $sanitizer before a caller sees
 * it. Callers still validate each field they keep.
 *
 * @param string   $raw       Unslashed request value.
 * @param callable $sanitizer Applied to each string leaf. Default sanitize_text_field.
 * @return array|null The sanitised array, or null when $raw is not a JSON array/object.
 */
function wellweb_seo_decode_json_input( $raw, $sanitizer = 'sanitize_text_field' ) {
    $decoded = json_decode( (string) $raw, true );
    if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $decoded ) ) {
        return null;
    }
    return wellweb_seo_sanitize_decoded( $decoded, $sanitizer );
}

/**
 * Sanitise every string in a decoded JSON structure; keys go through
 * sanitize_text_field(), scalars that are not strings are kept as they are.
 *
 * @param array    $data
 * @param callable $sanitizer
 * @return array
 */
function wellweb_seo_sanitize_decoded( $data, $sanitizer = 'sanitize_text_field' ) {
    $out = array();
    foreach ( (array) $data as $key => $value ) {
        $key = is_int( $key ) ? $key : sanitize_text_field( (string) $key );
        if ( is_array( $value ) ) {
            $out[ $key ] = wellweb_seo_sanitize_decoded( $value, $sanitizer );
        } elseif ( is_string( $value ) ) {
            $out[ $key ] = call_user_func( $sanitizer, $value );
        } elseif ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || $value === null ) {
            $out[ $key ] = $value;
        }
    }
    return $out;
}

/**
 * Sanitise a Google service-account key file, field by field. The private key
 * keeps its line breaks (sanitize_textarea_field); every other field is text,
 * and the client email an email.
 *
 * @param array $data Decoded key file.
 * @return array
 */
function wellweb_seo_sanitize_service_account_fields( $data ) {
    $out = array();
    foreach ( (array) $data as $key => $value ) {
        if ( ! is_string( $value ) ) {
            continue;
        }
        $key = sanitize_key( (string) $key );
        if ( $key === 'private_key' ) {
            $out[ $key ] = sanitize_textarea_field( $value );
        } elseif ( $key === 'client_email' ) {
            $out[ $key ] = sanitize_email( $value );
        } else {
            $out[ $key ] = sanitize_text_field( $value );
        }
    }
    return $out;
}

/**
 * Get the encryption instance (singleton pattern)
 *
 * @return WellWeb_Data_Encryption
 */
function wellweb_seo_get_encryption() {
    static $instance = null;

    if ( null === $instance ) {
        $instance = new WellWeb_Data_Encryption();
    }

    return $instance;
}

/**
 * Get a decrypted API key
 *
 * @param string $option_name The option name
 * @return string The decrypted API key
 */
function wellweb_seo_get_api_key( $option_name ) {
    $encrypted = get_option( $option_name, '' );

    if ( empty( $encrypted ) ) {
        return '';
    }

    $encryption = wellweb_seo_get_encryption();
    return $encryption->decrypt( $encrypted );
}

/**
 * Whether a value is ciphertext produced by this site's key: it carries the
 * `enc:` / `enc2:` prefix AND decrypts. A prefixed string that does not decrypt
 * (typed in, forged, or encrypted under another key) is not.
 *
 * @param mixed $value
 * @return bool
 */
function wellweb_seo_is_encrypted_value( $value ) {
    if ( ! is_string( $value ) || ( strpos( $value, 'enc:' ) !== 0 && strpos( $value, 'enc2:' ) !== 0 ) ) {
        return false;
    }
    return wellweb_seo_get_encryption()->decrypt( $value ) !== '';
}

/**
 * Encrypt an API key for storage
 *
 * @param string $value The plain API key
 * @return string The encrypted API key
 */
function wellweb_seo_encrypt_api_key( $value ) {
    if ( empty( $value ) ) {
        return '';
    }

    $encryption = wellweb_seo_get_encryption();

    // A value this site already encrypted is kept as it is — a registered
    // sanitize callback runs again on every update_option(), so the callers'
    // own output comes back through here. The prefix alone proves nothing,
    // though: only a value that decrypts under this site's key is ours.
    // Anything else that merely starts with `enc:` is input like any other
    // and is encrypted.
    if ( wellweb_seo_is_encrypted_value( $value ) ) {
        return $value;
    }

    return $encryption->encrypt( $value );
}


/**
 * Sanitize callback for API keys - encrypts before saving
 * If empty value is submitted, keeps the existing encrypted value
 *
 * @param string $value The submitted value
 * @return string The encrypted value
 */
function wellweb_seo_sanitize_api_key( $value ) {
    $value = sanitize_text_field( $value );

    // If empty, we need to keep the old value
    // This is handled by a filter that provides the option name
    if ( empty( $value ) ) {
        return $value; // Return empty - will be handled by pre_update filter
    }

    return wellweb_seo_encrypt_api_key( $value );
}

/**
 * Sanitize callback for checkbox/boolean settings
 * Converts any truthy value to true, falsy to false
 *
 * @param mixed $value The submitted value
 * @return bool The sanitized boolean value
 */
function wellweb_seo_sanitize_checkbox( $value ) {
    return ! empty( $value );
}


/** Meta marker recording that an empty alt was a deliberate decorative call. */
const WELLWEB_SEO_ALT_DECORATIVE_META = '_wellweb_seo_alt_decorative';


/**
 * A redirect target: a post ID or a URL, the two things the redirect screens
 * accept and includes/redirect.php understands.
 *
 * Digits stay digits. Anything else is a URL and goes through esc_url_raw(),
 * which drops schemes other than http and https and keeps percent-encoded
 * characters — sanitize_text_field() strips those, so /caf%C3%A9/ arrived as
 * /caf/. A bare number must not reach esc_url_raw(): it has no scheme, so it
 * would come back as http://42.
 *
 * @param mixed $value Unslashed value.
 * @return string
 */
function wellweb_seo_sanitize_redirect_target( $value ) {
    $value = is_scalar( $value ) ? trim( (string) $value ) : '';
    if ( $value === '' ) {
        return '';
    }
    if ( preg_match( '/^\d+$/', $value ) ) {
        return (string) absint( $value );
    }
    return esc_url_raw( $value, array( 'http', 'https' ) );
}

/**
 * Prevent overwriting API keys with empty values
 * This filter runs before option update and keeps existing value if new is empty
 */
add_filter( 'pre_update_option', 'wellweb_seo_preserve_api_keys', 10, 3 );
function wellweb_seo_preserve_api_keys( $value, $option, $old_value ) {
    /**
     * Options holding an encrypted secret, which an empty submission must not
     * wipe. An add-on that stores its own keys adds their option names here.
     *
     * @param string[] $options
     */
    $api_key_options = (array) apply_filters( 'wellweb_seo_secret_options', array(
        'wellweb-seo-gsc-service-account',
    ) );

    if ( in_array( $option, $api_key_options, true ) ) {
        // If new value is empty, keep the old encrypted value
        if ( empty( $value ) && ! empty( $old_value ) ) {
            return $old_value;
        }
    }

    return $value;
}

// ─── Encryption health admin notice ──────────────────────────

add_action( 'admin_notices', 'wellweb_seo_encryption_notice' );
function wellweb_seo_encryption_notice() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $enc = wellweb_seo_get_encryption();

    if ( ! extension_loaded( 'openssl' ) ) {
        echo '<div class="notice notice-error"><p>';
        echo '<strong>' . esc_html__( 'Well Web SEO:', 'wellweb-seo' ) . '</strong> ';
        echo esc_html__( 'The OpenSSL PHP extension is not available. API credentials cannot be encrypted and will not be saved. Please enable OpenSSL in your PHP configuration.', 'wellweb-seo' );
        echo '</p></div>';
        return;
    }

    /** This action is documented in includes/hooks.php */
    do_action( 'wellweb_seo_encryption_notice', $enc );
}

/**
 * On this plugin's Settings screen only: a dismissible hint that saved
 * credentials are encrypted with a key kept in the database, and that a key
 * in wp-config.php is stronger. Not shown once dismissed, or when the
 * constant is defined.
 */
add_action( 'wellweb_seo_encryption_notice', 'wellweb_seo_encryption_key_hint' );
function wellweb_seo_encryption_key_hint( $enc ) {
    if ( $enc->key_source() !== 'generated' ) {
        return;
    }
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $screen || strpos( (string) $screen->id, 'wellweb-seo-settings' ) === false ) {
        return;
    }
    if ( get_user_meta( get_current_user_id(), 'wellweb_seo_key_hint_dismissed', true ) ) {
        return;
    }
    $dismiss = wp_nonce_url( add_query_arg( 'wellweb_seo_dismiss_key_hint', '1' ), 'wellweb_seo_dismiss_key_hint' );
    echo '<div class="notice notice-info"><p>';
    echo esc_html__( 'Saved API keys are encrypted with a key this plugin generated and keeps in your database. For stronger protection, define your own key in wp-config.php:', 'wellweb-seo' );
    echo ' <code>define( \'WELLWEB_SEO_ENCRYPTION_KEY\', \'a long random string\' );</code> ';
    echo esc_html__( 'Do this before saving any keys, or save them again afterwards.', 'wellweb-seo' );
    echo ' <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'wellweb-seo' ) . '</a>';
    echo '</p></div>';
}

add_action( 'admin_init', 'wellweb_seo_dismiss_key_hint' );
function wellweb_seo_dismiss_key_hint() {
    if ( empty( $_GET['wellweb_seo_dismiss_key_hint'] ) || ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'wellweb_seo_dismiss_key_hint' ) ) {
        return;
    }
    update_user_meta( get_current_user_id(), 'wellweb_seo_key_hint_dismissed', 1 );
}

/**
 * Display indicator for a saved API key.
 *
 * Security policy: **never** echo any character of a saved key, token, or
 * service-account JSON to the page. Once a credential is in place the user
 * can replace, delete, or change it — but not view it. This function only
 * returns bullet glyphs (or empty string when no key is saved).
 *
 * @param string $key The decrypted key (used only to detect presence).
 * @return string Bullet placeholder when a key exists, empty string otherwise.
 */
function wellweb_seo_mask_api_key( $key ) {
    return empty( $key ) ? '' : '••••••••••••';
}


/**
 * Render a single, consistent status badge for use across the admin.
 *
 * This is the design system's badge — a tinted pill with a leading dot and a
 * word (`Indexed`, `Pending`, `Failed`), per Design System v2.8 §Badges and
 * §Indexing status pill. It used to be its own `.wpds-status` primitive with a
 * dashicon in front, which is the same idea drawn twice: two pills, two type
 * weights, two sets of tokens, in one admin.
 *
 * WCAG SC 1.4.1 (Use of Color) still holds, because a badge is never colour
 * alone: the label is the state in words, and it is always rendered. The one
 * exception is `icon_only`, used where a column is too tight for a word — and
 * there the dot is replaced by a per-state dashicon rather than dropped, so
 * the shape still distinguishes the states with the colour removed.
 *
 * Available states: success, warn, error, queued, neutral, edited,
 * untouched, info. New states are easy to add — just extend the map below.
 *
 * @param string $state One of the documented state keys.
 * @param string $label Human-readable text (e.g. 'Pass', 'Warning', '5 issues').
 *                      Empty falls back to the default label for the state.
 * @param array  $args  Optional. Keys: 'icon_only' (bool, default false),
 *                      'tooltip' (string, optional override for the title attr),
 *                      'class' (string, extra CSS classes).
 * @return string HTML.
 */
function wellweb_seo_status_badge( $state, $label = '', $args = array() ) {
  static $map = array(
    'success'  => array( 'dashicons-yes-alt',     'success', 'OK' ),
    'warn'     => array( 'dashicons-warning',     'warn',    'Warning' ),
    'error'    => array( 'dashicons-dismiss',     'error',   'Error' ),
    'queued'   => array( 'dashicons-clock',       'blue',    'Queued' ),
    'edited'   => array( 'dashicons-edit',        'warn',    'Edited' ),
    'untouched'=> array( 'dashicons-yes',         'ghost',   'Untouched' ),
    'neutral'  => array( 'dashicons-minus',       'ghost',   '—' ),
    'info'     => array( 'dashicons-info',        'blue',    'Info' ),
  );

  $key = isset( $map[ $state ] ) ? $state : 'neutral';
  list( $icon, $tone, $default_label ) = $map[ $key ];
  $label   = $label !== '' ? $label : $default_label;
  $tooltip = isset( $args['tooltip'] ) && $args['tooltip'] !== '' ? $args['tooltip'] : $label;

  $extra_class = isset( $args['class'] ) ? ' ' . sanitize_html_class( $args['class'] ) : '';
  $icon_only   = ! empty( $args['icon_only'] );

  $classes  = 'wpds-badge wpds-badge--' . $tone;
  $classes .= $icon_only ? '' : ' wpds-badge--dot';
  $classes .= $extra_class;

  $html  = '<span class="' . esc_attr( $classes ) . '"';
  $html .= ' title="' . esc_attr( $tooltip ) . '"';
  // Always include an aria-label so screen readers announce the state even
  // in icon-only mode (the visible text would be hidden).
  $html .= ' aria-label="' . esc_attr( $tooltip ) . '">';
  if ( $icon_only ) {
    $html .= '<span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
  } else {
    $html .= esc_html( $label );
  }
  $html .= '</span>';
  return $html;
}

/**
 * Sanitize one row of a settings array without losing fields nobody listed.
 *
 * The important half is the default. A `register_setting()` callback runs on
 * EVERY update_option() for that option, not only on a Settings-API form post,
 * so a callback that keeps only the keys its author remembered silently deletes
 * the rest on every save — `modified`, `used`, `note`, `target_title` and the
 * others this plugin's rows carry. That is the same failure as retyping a
 * `name=""` attribute: the data is gone and the screen looks fine.
 *
 * So: known keys are sanitized by what they are, and everything else is kept
 * and passed through a text filter. Narrow where we know the type, safe where
 * we do not, lossy nowhere.
 *
 * @param mixed                 $row
 * @param array<string,string>  $types key => 'url' | 'target' | 'int' | 'key' | 'title' | 'text'
 * @return array
 */
function wellweb_seo_sanitize_row( $row, $types ) {
  if ( ! is_array( $row ) ) {
    return array();
  }

  $clean = array();
  foreach ( $row as $key => $value ) {
    $key = sanitize_key( (string) $key );

    if ( is_array( $value ) ) {
      $clean[ $key ] = array_map( 'sanitize_text_field', $value );
      continue;
    }

    switch ( isset( $types[ $key ] ) ? $types[ $key ] : 'text' ) {
      case 'url':
        $clean[ $key ] = esc_url_raw( (string) $value );
        break;
      case 'target':
        $clean[ $key ] = wellweb_seo_sanitize_redirect_target( $value );
        break;
      case 'int':
        $clean[ $key ] = absint( $value );
        break;
      case 'key':
        $clean[ $key ] = sanitize_key( (string) $value );
        break;
      case 'title':
        $clean[ $key ] = sanitize_title( (string) $value );
        break;
      default:
        $clean[ $key ] = sanitize_text_field( (string) $value );
    }
  }

  return $clean;
}

/**
 * The post types the user has switched SEO fields on for.
 *
 * `wellweb-seo-post-types` is stored as a JSON STRING, not an array — the
 * settings screen posts it from a hidden textarea and the autosave handler
 * writes `wp_json_encode()`. Every consumer has to decode it, and the one that
 * did not is why the bulk sweeps and the title formulas offered Posts and Pages
 * and nothing else however many types were ticked: `(array) '["post","product"]'`
 * is an array holding one string, that string is not a post type, and the
 * fallback below then put `post` and `page` back.
 *
 * Tolerant of both shapes on the way in, because a site restored from an old
 * snapshot can hold either, and a fatal on a settings read is a worse answer
 * than a shrug.
 *
 * @param string $option 'wellweb-seo-post-types' | 'wellweb-seo-terms'
 * @return string[] Slugs, in the order they were stored.
 */
function wellweb_seo_enabled_slugs( $option ) {
    $raw = get_option( $option, '[]' );

    if ( is_array( $raw ) ) {
        $slugs = $raw;
    } else {
        $decoded = json_decode( (string) $raw, true );
        $slugs   = is_array( $decoded ) ? $decoded : array();
    }

    $out = array();
    foreach ( $slugs as $slug ) {
        if ( is_string( $slug ) && $slug !== '' ) {
            $out[] = $slug;
        }
    }

    return $out;
}


/**
 * The design system's icon set, as inline SVG.
 *
 * Design System v2.8 draws its icons as 24-viewBox strokes at currentColor,
 * not as Dashicons: a Dashicon is a font glyph at 20px with its own optical
 * weight, and next to a 1.6-stroke outline the two never sit level. The set is
 * small on purpose — every icon below appears in the design system itself.
 *
 * Returns trusted, static markup. There is no caller-supplied content in the
 * output beyond the size, which is cast to an int.
 *
 * @param string $name One of the keys below. Unknown names return ''.
 * @param int    $size Pixel size for width and height. Default 14.
 * @return string Inline SVG, or '' when the name is unknown.
 */
function wellweb_seo_icon( $name, $size = 14 ) {
  static $paths = array(
    // AI. The only icon that means AI, and the design system is explicit that
    // AI is this sparkle plus a word — never a purple emoji.
    'sparkle' => '<path d="M12 3l1.9 4.5L18 9l-4.1 1.5L12 15l-1.9-4.5L6 9l4.1-1.5z"/><path d="M19 14l.6 1.4L21 16l-1.4.6L19 18l-.6-1.4L17 16l1.4-.6z"/><path d="M5 17l.6 1.4L7 19l-1.4.6L5 21l-.6-1.4L3 19l1.4-.6z"/>',
    // The four notice channels.
    'info'    => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
    'check'   => '<circle cx="12" cy="12" r="10"/><polyline points="9 12 11 14 15 10"/>',
    'alert'   => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',
    'cross'   => '<circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>',
    // Row and toolbar actions.
    'edit'    => '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>',
    'copy'    => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
    'trash'   => '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/>',
    'refresh' => '<polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>',
    'plus'    => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
    'external'=> '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/>',
    // Keys and secrets.
    'key'     => '<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/>',
    'shield'  => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
    // Navigation and status.
    'search'  => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
    'chevron'  => '<polyline points="6 9 12 15 18 9"/>',
    'insert'   => '<path d="M12 5v14"/><path d="M5 12h14"/><rect x="3" y="3" width="18" height="18" rx="2"/>',
    'clock'   => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
    'download'=> '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
    'upload'  => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
  );

  if ( ! isset( $paths[ $name ] ) ) {
    return '';
  }

  $size = max( 8, (int) $size );

  return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '"'
    . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"'
    . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
    . $paths[ $name ]
    . '</svg>';
}


/**
 * A design system notice.
 *
 * The icon is not emitted here: `.wpds-notice` draws its channel's icon in
 * CSS, so the twenty-five notices written by hand across the admin get one
 * too. What this helper is for is the shape — title line, body, and a tone
 * that has to be one of the five. `$body` is passed through wp_kses_post() so
 * a caller can bold a phrase or link a word; `$title` is plain text.
 *
 * @param string $tone One of info | success | warn | error | ai.
 * @param string $body HTML body (kses-filtered).
 * @param string $title Optional bold first line.
 * @return string
 */
function wellweb_seo_notice_html( $tone, $body, $title = '' ) {
  static $tones = array( 'info', 'success', 'warn', 'error', 'ai' );

  $tone = in_array( $tone, $tones, true ) ? $tone : 'info';

  // No icon element: `.wpds-notice` draws the channel's icon itself, so every
  // notice in the plugin gets it, not only the ones built through here.
  $html  = '<div class="wpds-notice wpds-notice--' . esc_attr( $tone ) . '">';
  $html .= '<div>';
  if ( $title !== '' ) {
    $html .= '<div class="wpds-notice__title">' . esc_html( $title ) . '</div>';
  }
  $html .= '<div>' . wp_kses_post( $body ) . '</div>';
  $html .= '</div></div>';

  return $html;
}
