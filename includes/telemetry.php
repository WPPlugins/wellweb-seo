<?php
/**
 * Well Web SEO - Telemetry System
 *
 * Collects opt-in usage data to help improve the plugin.
 *
 * NOT anonymous, despite the site_hash: collect_data() also sends site_url and
 * admin_email. Anything describing this as anonymous is wrong, and the readme's
 * External services section and the consent checkbox both say so explicitly —
 * keep all three in step if the payload changes.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WellWeb_Telemetry {

    const API_ENDPOINT = 'https://api.wellweb.marketing/telemetry/';
    const OPTION_CONSENT = 'wellweb-seo-telemetry-consent';
    const OPTION_SITE_HASH = 'wellweb-seo-site-hash';
    const OPTION_LAST_SENT = 'wellweb-seo-telemetry-last-sent';
    const OPTION_LAST_VERSION = 'wellweb-seo-telemetry-last-version';
    const OPTION_LAST_STATS = 'wellweb-seo-telemetry-last-stats';
    const CRON_HOOK = 'wellweb_seo_telemetry_cron';
    const CRON_REPORT_HOOK = 'wellweb_seo_telemetry_report';
    const SEND_INTERVAL = WEEK_IN_SECONDS;

    /**
     * The shape of the payload, not the plugin's version.
     *
     * Its whole job is to let the server tell "this site is too old to know
     * about that field" apart from "that field's answer is genuinely empty".
     * Those look identical over the wire and are opposite conclusions.
     *
     *   1  everything up to and including plugin 2.23.9 (implied — never sent)
     *   2  adds payload_version
     *   3  adds channel: which copy of the plugin is reporting
     *
     * Bump it when a field is ADDED or its meaning changes. Not when a value
     * changes: that is what the value is for.
     */
    const PAYLOAD_VERSION = 3;

    /** The payload of the most recent send this request, exactly as it went out. */
    private static $last_payload = null;

    /** @return array|null */
    public static function last_payload() {
        return self::$last_payload;
    }

    /**
     * Write-only key that authorises posting telemetry.
     *
     * Not a secret: it ships inside the plugin, so everyone has it. It is a
     * public identifier the telemetry server accepts for appending a usage row
     * (only ever sent with the site owner's consent) and for nothing else — it
     * opens no dashboard, endpoint or account.
     *
     * Overridable per site for anyone running their own endpoint.
     */
    public static function get_ingest_key() {
        if ( defined( 'WELLWEB_SEO_TELEMETRY_KEY' ) && is_string( WELLWEB_SEO_TELEMETRY_KEY ) ) {
            return WELLWEB_SEO_TELEMETRY_KEY;
        }
        return 'b11bc66c62642078a9ef8445f48ce57ab8730e664f0107fe419e944f6f520063';
    }

    /** Internal alias — every send goes through here. */
    private static function get_api_key() {
        return self::get_ingest_key();
    }


    /**
     * Initialize telemetry
     */
    public static function init() {
        // Register cron schedule
        add_action( self::CRON_HOOK, array( __CLASS__, 'send_telemetry' ) );

        // Add weekly schedule if not exists
        add_filter( 'cron_schedules', array( __CLASS__, 'add_cron_schedule' ) );

        self::sync_schedule();

        // Send on plugin activation (if consented)
        register_activation_hook( WELLWEB_SEO_PLUGIN_FILE, array( __CLASS__, 'on_activation' ) );
        register_deactivation_hook( WELLWEB_SEO_PLUGIN_FILE, array( __CLASS__, 'on_deactivation' ) );

        // Check for version change (plugin update)
        add_action( 'admin_init', array( __CLASS__, 'check_version_change' ) );

        // …and again the moment WordPress finishes an update, rather than
        // waiting for somebody to open wp-admin. A site updated by WP-CLI, by a
        // background auto-update, or from the Plugins screen of a site nobody
        // administers daily could otherwise go a week before saying so.
        add_action( 'upgrader_process_complete', array( __CLASS__, 'on_upgrade_complete' ), 10, 2 );
        add_action( self::CRON_REPORT_HOOK, array( __CLASS__, 'check_version_change' ) );

    }


    /**
     * The weekly report exists only while the site owner has opted in.
     *
     * Runs on every load, so ticking or unticking "Usage Analytics" takes
     * effect on the next request: opted in, the event is scheduled; not opted
     * in, there is no telemetry event on the site at all.
     */
    public static function sync_schedule() {
        $scheduled = wp_next_scheduled( self::CRON_HOOK );
        if ( self::has_consent() ) {
            if ( ! $scheduled ) {
                wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', self::CRON_HOOK );
            }
        } elseif ( $scheduled ) {
            wp_clear_scheduled_hook( self::CRON_HOOK );
        }
    }

    /**
     * WordPress has finished updating something. Was it us?
     *
     * Nothing is SENT from here, and that is the whole point of the method. This
     * request is still running the code that was just replaced on disk, so
     * WELLWEB_SEO_VERSION is the version being upgraded away from — reporting it
     * would file the old number under a new timestamp, which is worse than the
     * silence it is meant to fix. A single cron event fires on the next request,
     * which loads the new files and compares them properly.
     *
     * @param WP_Upgrader $upgrader
     * @param array       $hook_extra
     * @return void
     */
    public static function on_upgrade_complete( $upgrader, $hook_extra ) {
        if ( ! self::has_consent() ) {
            return;
        }
        if ( ! is_array( $hook_extra ) || ( $hook_extra['type'] ?? '' ) !== 'plugin' ) {
            return;
        }

        // Bulk updates report `plugins`, a single update reports `plugin`.
        $touched = array();
        if ( ! empty( $hook_extra['plugins'] ) ) {
            $touched = (array) $hook_extra['plugins'];
        } elseif ( ! empty( $hook_extra['plugin'] ) ) {
            $touched = array( $hook_extra['plugin'] );
        }

        foreach ( $touched as $file ) {
            if ( strpos( (string) $file, 'wellweb-seo' ) === false ) {
                continue;
            }
            if ( ! wp_next_scheduled( self::CRON_REPORT_HOOK ) ) {
                wp_schedule_single_event( time() + 5, self::CRON_REPORT_HOOK );
            }
            return;
        }
    }

    /**
     * What is installed here, as one comparable string: the plugin version,
     * then whatever another plugin adds (an add-on's own version), so that
     * updating either one is noticed.
     *
     * @return string
     */
    private static function version_fingerprint() {
        $core = defined( 'WELLWEB_SEO_VERSION' ) ? WELLWEB_SEO_VERSION : 'unknown';

        /**
         * Extra versions that should count as "this site was updated".
         *
         * @param string $extra
         */
        return $core . '|' . (string) apply_filters( 'wellweb_seo_telemetry_version_fingerprint', '' );
    }

    /**
     * Report an update as soon as one is noticed.
     *
     * Compares the version fingerprint with the last one reported, so an
     * update is reported when it happens rather than at the next weekly send.
     */
    public static function check_version_change() {
        if ( ! self::has_consent() ) {
            return;
        }

        $current = self::version_fingerprint();
        $stored  = (string) get_option( self::OPTION_LAST_VERSION, '' );

        // Before 2.24.0 this option held the core version on its own. Comparing
        // that against the pair would report an update from every site at once,
        // the first time each loaded an admin page — a fleet-wide event meaning
        // nothing, on the day the fleet is most worth reading. So a legacy value
        // is compared on the half it actually holds, and rewritten in the new
        // shape below either way.
        //
        // The cost, stated: on that one pass, an add-on-only change is still
        // missed, because the value being patched in is the version we are
        // looking at. It is caught on the next one, and the weekly heartbeat
        // carries it regardless. Missing one transition on one day is the
        // cheaper half of this trade.
        $comparable = $stored;
        if ( $comparable !== '' && strpos( $comparable, '|' ) === false ) {
            $comparable .= '|' . (string) apply_filters( 'wellweb_seo_telemetry_version_fingerprint', '' );
        }

        // An empty stored value is a first run, not a change. There is nothing
        // to have changed from, and reporting one would make every fresh install
        // look like an upgrade.
        if ( $comparable !== '' && $comparable !== $current ) {
            self::send_telemetry( 'update' );
        }

        if ( $stored !== $current ) {
            update_option( self::OPTION_LAST_VERSION, $current, false );
        }
    }

    /**
     * Add weekly cron schedule
     */
    public static function add_cron_schedule( $schedules ) {
        if ( ! isset( $schedules['weekly'] ) ) {
            $schedules['weekly'] = array(
                'interval' => WEEK_IN_SECONDS,
                // Not translated before init: see wellweb_seo_gsc_register_schedule().
                'display'  => did_action( 'init' ) ? __( 'Once Weekly', 'wellweb-seo' ) : 'Once Weekly'
            );
        }
        return $schedules;
    }

    /**
     * Get or generate anonymous site hash
     */
    public static function get_site_hash() {
        $hash = get_option( self::OPTION_SITE_HASH, '' );

        if ( empty( $hash ) ) {
            // Random, and stored: a value with no relation to any of the
            // site's secrets, so it neither reveals one nor outlives the
            // rotation of one. A site that already has an id keeps it, so its
            // row on the dashboard is not orphaned.
            $hash = hash( 'sha256', wp_generate_password( 64, false, false ) . microtime() );
            update_option( self::OPTION_SITE_HASH, $hash, false );
        }

        return $hash;
    }

    /**
     * Check if user has consented to telemetry
     * Consent is managed via the Usage Analytics checkbox in Settings
     */
    public static function has_consent() {
        $consent = get_option( self::OPTION_CONSENT, false );
        return ! empty( $consent );
    }




    /**
     * Get indexing status data
     */
    private static function get_indexing_status() {
        // Check if indexing monitor is available
        if ( class_exists( 'WellWeb_Indexing_Monitor' ) ) {
            return WellWeb_Indexing_Monitor::get_telemetry_data();
        }

        // Fallback: check blog_public directly
        $blog_public = get_option( 'blog_public', '1' );
        return array(
            'blog_public_disabled' => ( $blog_public === '0' || $blog_public === 0 ),
            'noindex_count' => 0,
            'robots_rules_count' => 0,
        );
    }

    /**
     * Collect telemetry data
     */
    public static function collect_data( $event = 'heartbeat' ) {
        global $wpdb;

        // Get plugin version from constant
        $plugin_version = defined( 'WELLWEB_SEO_VERSION' ) ? WELLWEB_SEO_VERSION : 'unknown';

        // Count content with schema
        // COUNT over serialised meta with two LIKE clauses; WP_Query cannot
        // count this without loading every matching post. Runs on the weekly
        // telemetry cron, and only when the site has opted in.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- weekly cron; a COUNT over serialised meta has no WP_Query form.
        $schema_count = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->postmeta}
             WHERE meta_key = 'wellweb-seo-fields'
             AND meta_value LIKE '%chatgpt_schema%'
             AND meta_value NOT LIKE '%chatgpt_schema\";s:0%'"
        );

        // Get active post types
        $active_post_types = json_decode( get_option( 'wellweb-seo-post-types', '[]' ), true );

        // Check feature status
        $has_gsc = ! empty( get_option( 'wellweb-seo-gsc-service-account', '' ) );

        $sitemap_settings = get_option( 'wellweb-seo-sitemap', array() );
        $sitemap_enabled = isset( $sitemap_settings['state'] ) ? (bool) $sitemap_settings['state'] : true;

        $tracking = get_option( 'wellweb-seo-tracking-codes', '' );
        $has_tracking = ! empty( $tracking ) && $tracking !== '[]';

        $redirects = get_option( 'wellweb-seo-redirects', array() );
        $redirect_count = is_array( $redirects ) ? count( $redirects ) : 0;

        $data = array(
            // Identifiers
            'site_hash'       => self::get_site_hash(),
            'site_url'        => home_url(),
            'admin_email'     => get_option( 'admin_email', '' ),
            'event'           => $event,
            'timestamp'       => gmdate( 'c' ),

            // How to read everything below. See PAYLOAD_VERSION.
            'payload_version' => self::PAYLOAD_VERSION,

            // Which copy this is: the one from WordPress.org, unless the
            // self-hosted copy's own file says otherwise (telemetry-remote.php).
            'channel'         => 'wporg',

            // Versions
            'plugin_version'  => $plugin_version,
            'wp_version'      => get_bloginfo( 'version' ),
            'php_version'     => PHP_VERSION,
            'mysql_version'   => $wpdb->db_version(),

            // Environment
            'multisite'       => is_multisite(),
            'locale'          => get_locale(),
            'timezone'        => wp_timezone_string(),

            // Plugin features (booleans only, no sensitive data)
            'features'        => array(
                'gsc_indexing'    => $has_gsc,
                'sitemap'         => $sitemap_enabled,
                'tracking_codes'  => $has_tracking,
            ),

            // Usage stats (counts only), each with how far it has moved since the
            // last confirmed report. See with_deltas().
            'stats'           => self::with_deltas( array(
                'schemas_generated' => (int) $schema_count,
                'redirects_count'   => $redirect_count,
                'post_types_count'  => is_array( $active_post_types ) ? count( $active_post_types ) : 0,
            ) ),

            // Indexing status
            'indexing_status' => self::get_indexing_status(),
        );

        /**
         * The payload, before it is sent (only with the site owner's consent).
         * Another plugin may add its own facts — flags and counts only.
         *
         * @param array $data
         */
        $filtered = apply_filters( 'wellweb_seo_telemetry_payload', $data );
        return is_array( $filtered ) ? $filtered : $data;
    }

    /**
     * The counts as they were at the last successful send, plus when that was.
     *
     * @return array{stats:array,at:int}|null
     */
    private static function stats_baseline() {
        $stored = get_option( self::OPTION_LAST_STATS, null );
        if ( ! is_array( $stored ) || empty( $stored['stats'] ) || ! is_array( $stored['stats'] ) ) {
            return null;
        }
        return array(
            'stats' => $stored['stats'],
            'at'    => isset( $stored['at'] ) ? (int) $stored['at'] : 0,
        );
    }

    /**
     * Strip the derived keys back out of a stats array.
     *
     * What gets stored as the next baseline must be the plain counts. Snapshotting
     * the array we sent — deltas and all — would have the next round computing
     * deltas of deltas, and the numbers would drift apart quietly.
     *
     * Done by filtering rather than by stashing the pre-delta array in a static,
     * so there is no hidden state to get out of step with what was actually sent.
     *
     * @param array $stats
     * @return array
     */
    private static function stats_without_derived( $stats ) {
        $clean = array();
        foreach ( (array) $stats as $key => $value ) {
            if ( $key === 'since' || substr( $key, -6 ) === '_delta' ) {
                continue;
            }
            $clean[ $key ] = $value;
        }
        return $clean;
    }

    /**
     * Add movement to a set of counts.
     *
     * `schemas_generated: 412` cannot say whether that happened last week or two
     * years ago. `+14 since 12 Aug` can.
     *
     * On the FIRST report there is no baseline, and the deltas are then ABSENT
     * rather than zero. Zero reads as "nothing happened", which is a claim; the
     * truth is "there is nothing to compare against", which is not.
     *
     * A count can legitimately go down — a redirect deleted, a post type turned
     * off — so a negative is reported as a negative rather than clamped.
     *
     * @param array $stats
     * @return array
     */
    private static function with_deltas( $stats ) {
        $baseline = self::stats_baseline();
        if ( $baseline === null ) {
            return $stats;
        }

        foreach ( $stats as $key => $value ) {
            if ( ! is_numeric( $value ) || ! array_key_exists( $key, $baseline['stats'] ) ) {
                continue;
            }
            if ( ! is_numeric( $baseline['stats'][ $key ] ) ) {
                continue;
            }
            $stats[ $key . '_delta' ] = (int) $value - (int) $baseline['stats'][ $key ];
        }

        if ( $baseline['at'] > 0 ) {
            $stats['since'] = $baseline['at'];
        }

        return $stats;
    }

    /**
     * Send telemetry data to API
     */
    public static function send_telemetry( $event = 'heartbeat' ) {
        // Check consent (skip for consent event since it was just enabled)
        if ( $event !== 'consent' && ! self::has_consent() ) {
            return false;
        }

        // Rate limit: don't send more than once per day for heartbeats
        if ( $event === 'heartbeat' ) {
            $last_sent = get_option( self::OPTION_LAST_SENT, 0 );
            if ( time() - $last_sent < DAY_IN_SECONDS ) {
                return false;
            }
        }

        $data = self::collect_data( $event );

        // Kept so a caller can read back exactly what went out. A
        // second collect_data() would be a second set of database queries and
        // could disagree with what was sent.
        self::$last_payload = $data;

        // Every send is blocking, and the heartbeat most of all.
        //
        // It used to be the one exception, on the reasoning that nobody is waiting
        // for it. But it runs on cron — a background request, where 15 seconds costs
        // nobody anything — and being unverified made it the one send that could
        // fail forever in silence. That is exactly what happened: telemetry stopped
        // arriving for days and no site knew, because a fire-and-forget POST cannot
        // tell success from a protection page.
        $blocking = true;

        $response = wp_remote_post( self::API_ENDPOINT, array(
            'timeout'     => 15,
            'redirection' => 5,
            'httpversion' => '1.1',
            'blocking'    => $blocking,
            'headers'     => array(
                'Content-Type' => 'application/json',
                'X-Plugin'     => 'wellweb-seo',
                'X-API-Key'    => self::get_api_key(),
            ),
            'body'        => wp_json_encode( $data ),
            'sslverify'   => true,
        ) );

        if ( is_wp_error( $response ) ) {
            self::record_send_failure( $response->get_error_message() );
            return false;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = (string) wp_remote_retrieve_body( $response );

        // A 2xx is NOT delivery. This is the bug that hid a fleet-wide outage: a
        // bot-protection interstitial answers 200 with an HTML page, so every
        // challenged site recorded a successful send, advanced its last-sent
        // timestamp, consumed its delta window, and reported nothing at all —
        // for days, with no error anywhere.
        //
        // The ingest says so explicitly on success. Believe that, not the status.
        $parsed = json_decode( $body, true );
        $ok     = $code >= 200 && $code < 300 && is_array( $parsed ) && ! empty( $parsed['success'] );

        if ( $ok ) {
            update_option( self::OPTION_LAST_SENT, time(), false );
            self::advance_stats_baseline( $data );
            return true;
        }

        self::record_send_failure( self::describe_send_failure( $code, $body ) );
        return false;
    }

    /**
     * Say what came back instead of an acknowledgement.
     *
     * The wording matters because the failure this exists for looks like success
     * everywhere else: HTTP 200, a full body, nothing in any log.
     *
     * @param int    $code
     * @param string $body
     * @return string
     */
    private static function describe_send_failure( $code, $body ) {
        $body = (string) $body;

        if ( trim( $body ) === '' ) {
            return sprintf( 'HTTP %d with an empty body.', (int) $code );
        }

        if ( stripos( $body, '<html' ) !== false || stripos( $body, '<!doctype' ) !== false ) {
            return sprintf(
                'HTTP %d, but the reply was an HTML page rather than an acknowledgement — '
                    . 'usually a bot-protection or firewall interstitial between this site and '
                    . 'the telemetry endpoint. Nothing was recorded.',
                (int) $code
            );
        }

        if ( json_decode( $body, true ) === null ) {
            return sprintf( 'HTTP %d, and the reply was not JSON: %s', (int) $code, substr( $body, 0, 200 ) );
        }

        // 401 is worth naming, because it is the one failure here that the
        // person reading this message cannot do anything about. It means the
        // endpoint rejected the key this plugin ships with — a configuration
        // problem at the receiving end, not a problem with this site, this
        // network, or anything an administrator can change. Left as a bare
        // "HTTP 401: Unauthorized" it reads like a broken install and invites
        // reinstalling the plugin, which cannot help.
        if ( (int) $code === 401 || (int) $code === 403 ) {
            return sprintf(
                'HTTP %d — the analytics endpoint rejected this plugin\'s key. That is a '
                    . 'setting at the receiving end rather than anything on this site, and '
                    . 'nothing here needs changing. Reports will start arriving once it is '
                    . 'corrected; nothing is lost in the meantime. (%s)',
                (int) $code,
                substr( $body, 0, 120 )
            );
        }

        return sprintf( 'HTTP %d: %s', (int) $code, substr( $body, 0, 200 ) );
    }

    /** Record a failed send where somebody might actually see it. */
    private static function record_send_failure( $message ) {
        set_transient( 'wellweb_telemetry_error', (string) $message, DAY_IN_SECONDS );
        update_option( 'wellweb-seo-telemetry-last-error', array(
            'message' => (string) $message,
            'at'      => time(),
        ), false );
    }

    /**
     * Move the delta window forward, having sent these counts.
     *
     * Called from exactly the two places OPTION_LAST_SENT is written, because the
     * two record the same fact and splitting them is how they come to disagree.
     * Both failure paths above return before reaching here, so a send that was
     * rejected or never got out leaves the baseline alone — the next successful
     * report then covers the whole gap instead of under-reporting it.
     *
     * The honest caveat: a NON-BLOCKING send is assumed delivered, because
     * nothing looked. A weekly heartbeat that vanished in transit therefore does
     * consume its window. The alternative — only advancing on a verified send —
     * would mean heartbeats never advanced it at all, since they are precisely
     * the non-blocking ones, and every delta would grow without bound. This is
     * the same assumption OPTION_LAST_SENT already makes.
     *
     * @param array $data The payload just sent.
     */
    private static function advance_stats_baseline( $data ) {
        if ( empty( $data['stats'] ) || ! is_array( $data['stats'] ) ) {
            return;
        }
        update_option( self::OPTION_LAST_STATS, array(
            'stats' => self::stats_without_derived( $data['stats'] ),
            'at'    => time(),
        ), false );
    }

    /**
     * On plugin activation
     */
    public static function on_activation() {
        self::sync_schedule();

        // Send activation event if consented
        if ( self::has_consent() ) {
            self::send_telemetry( 'activation' );
        }
    }

    /**
     * On plugin deactivation
     */
    public static function on_deactivation() {
        // Send deactivation event if consented
        if ( self::has_consent() ) {
            // Use blocking request since plugin is being deactivated
            $data = self::collect_data( 'deactivation' );
            wp_remote_post( self::API_ENDPOINT, array(
                'timeout'     => 5,
                'blocking'    => true,
                'headers'     => array(
                    'Content-Type' => 'application/json',
                    'X-Plugin'     => 'wellweb-seo',
                    'X-API-Key'    => self::get_api_key(),
                ),
                'body'        => wp_json_encode( $data ),
                'sslverify'   => true,
            ) );
        }

        // The one-off report an update may have queued. Nothing is going to
        // read it once this plugin is off, and leaving it behind means a stray
        // event firing against code that is no longer loaded.
        wp_clear_scheduled_hook( self::CRON_REPORT_HOOK );

        // Clear scheduled cron
        $timestamp = wp_next_scheduled( self::CRON_HOOK );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, self::CRON_HOOK );
        }
    }

    /**
     * Completely opt out and remove all telemetry data
     */
    public static function opt_out_and_clear() {
        delete_option( self::OPTION_CONSENT );
        delete_option( self::OPTION_SITE_HASH );
        delete_option( self::OPTION_LAST_SENT );
        delete_option( self::OPTION_LAST_VERSION );

        // Clear cron
        $timestamp = wp_next_scheduled( self::CRON_HOOK );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, self::CRON_HOOK );
        }
    }
}

// Initialize telemetry
add_action( 'init', array( 'WellWeb_Telemetry', 'init' ) );
