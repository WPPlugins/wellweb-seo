<?php
/**
 * Well Web SEO - Indexing Monitor
 *
 * Monitors site indexing status and alerts when issues are detected:
 * - Hourly: Check if "Discourage search engines" is enabled (blog_public)
 * - Daily: List URLs closed for indexing via robots.txt or noindex tag
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WellWeb_Indexing_Monitor {

    const CRON_HOOK_HOURLY = 'wellweb_indexing_monitor_hourly';
    const CRON_HOOK_DAILY = 'wellweb_indexing_monitor_daily';
    const OPTION_LAST_ALERT = 'wellweb-seo-indexing-alert-sent';
    const OPTION_NOINDEX_URLS = 'wellweb-seo-noindex-urls';
    const OPTION_INDEXING_STATUS = 'wellweb-seo-indexing-status';
    const OPTION_ALERT_EMAIL = 'wellweb-seo-monitor-alert-email';

    /**
     * Resolve the alert recipient. Defaults to the site admin email so the
     * plugin works out of the box on any install. The user can override via
     * the OPTION_ALERT_EMAIL option (set on the General tab).
     *
     * Filter: wellweb_seo_indexing_alert_email — final escape hatch for
     * downstream code that wants to route the alert elsewhere.
     */
    public static function get_alert_email() {
        $email = (string) get_option( self::OPTION_ALERT_EMAIL, '' );
        if ( $email === '' ) {
            $email = (string) get_option( 'admin_email', '' );
        }
        return apply_filters( 'wellweb_seo_indexing_alert_email', $email );
    }

    /**
     * Initialize the monitoring system
     */
    public static function init() {
        // Register cron hooks
        add_action( self::CRON_HOOK_HOURLY, array( __CLASS__, 'check_blog_public' ) );
        add_action( self::CRON_HOOK_DAILY, array( __CLASS__, 'scan_noindex_urls' ) );

        // Schedule crons if not scheduled
        if ( ! wp_next_scheduled( self::CRON_HOOK_HOURLY ) ) {
            wp_schedule_event( time(), 'hourly', self::CRON_HOOK_HOURLY );
        }

        if ( ! wp_next_scheduled( self::CRON_HOOK_DAILY ) ) {
            wp_schedule_event( time(), 'daily', self::CRON_HOOK_DAILY );
        }

        // Run check on admin_init as well (for immediate feedback after settings change)
        add_action( 'admin_init', array( __CLASS__, 'check_blog_public' ) );

        // Clean up on plugin deactivation
        register_deactivation_hook( WELLWEB_SEO_PLUGIN_FILE, array( __CLASS__, 'on_deactivation' ) );
    }

    /**
     * Check if "Discourage search engines from indexing this site" is enabled
     * This is the WordPress setting: Settings > Reading > Search engine visibility
     */
    public static function check_blog_public() {
        $blog_public = get_option( 'blog_public', '1' );
        $is_discouraged = ( $blog_public === '0' || $blog_public === 0 );

        // Get previous status
        $status = get_option( self::OPTION_INDEXING_STATUS, array() );
        $was_discouraged = isset( $status['blog_public_disabled'] ) ? $status['blog_public_disabled'] : false;

        // Update status
        $status['blog_public_disabled'] = $is_discouraged;
        $status['blog_public_checked'] = current_time( 'mysql' );
        update_option( self::OPTION_INDEXING_STATUS, $status, false );

        // Send alert if site is now discouraged (and wasn't before, or hasn't been alerted recently)
        if ( $is_discouraged ) {
            $last_alert = get_option( self::OPTION_LAST_ALERT, 0 );
            $alert_interval = DAY_IN_SECONDS; // Don't spam - max once per day

            if ( time() - $last_alert > $alert_interval ) {
                self::send_alert_email();
                update_option( self::OPTION_LAST_ALERT, time(), false );
            }
        }

        // Send telemetry update if status changed
        if ( $is_discouraged !== $was_discouraged ) {
            self::send_indexing_telemetry( 'blog_public_changed' );
        }

        return $is_discouraged;
    }

    /**
     * Scan for URLs with noindex tag or blocked by robots.txt
     * Runs daily to build a list of non-indexed URLs
     */
    public static function scan_noindex_urls() {
        global $wpdb;

        $noindex_urls = array(
            'noindex_meta' => array(),
            'robots_txt_blocked' => array(),
            'scan_date' => current_time( 'mysql' ),
        );

        // Get active post types from plugin settings
        $active_post_types = json_decode( get_option( 'wellweb-seo-post-types', '["post", "page"]' ), true );
        if ( empty( $active_post_types ) ) {
            $active_post_types = array( 'post', 'page' );
        }

        // Find posts with noindex in their SEO settings
        $active_post_types = array_values( array_map( 'sanitize_key', (array) $active_post_types ) );
        $type_placeholders = implode( ',', array_fill( 0, count( $active_post_types ), '%s' ) );

        // REGEXP has no WP_Query equivalent — meta_query cannot express it —
        // and this runs once per Indexing Monitor page view.
        // $type_placeholders is only a run of %s, one per post type bound below.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- REGEXP on meta_value is not expressible via WP_Query; one read per admin page view.
        $results = $wpdb->get_results( $wpdb->prepare(
            "SELECT p.ID, p.post_title, p.post_type, pm.meta_value
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
             WHERE pm.meta_key = 'wellweb-seo-fields'
             AND pm.meta_value REGEXP %s
             AND p.post_status = 'publish'
             AND p.post_type IN ({$type_placeholders})
             ORDER BY p.post_date DESC
             LIMIT 500",
            array_merge( array( 's:6:"robots";s:[0-9]+:"[^"]*noindex[^"]*"' ), $active_post_types )
        ), ARRAY_A );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

        foreach ( $results as $row ) {
            $noindex_urls['noindex_meta'][] = array(
                'id' => $row['ID'],
                'title' => $row['post_title'],
                'url' => get_permalink( $row['ID'] ),
                'post_type' => $row['post_type'],
            );
        }

        // Check robots.txt rules
        $robots_txt = get_option( 'wellweb-seo-robots', '' );
        if ( ! empty( $robots_txt ) ) {
            $noindex_urls['robots_txt_rules'] = self::parse_robots_txt( $robots_txt );
        }

        // Store the results
        update_option( self::OPTION_NOINDEX_URLS, $noindex_urls, false );

        // Update indexing status
        $status = get_option( self::OPTION_INDEXING_STATUS, array() );
        $status['noindex_count'] = count( $noindex_urls['noindex_meta'] );
        $status['noindex_scanned'] = current_time( 'mysql' );
        update_option( self::OPTION_INDEXING_STATUS, $status, false );

        // Send telemetry
        self::send_indexing_telemetry( 'noindex_scan' );

        return $noindex_urls;
    }

    /**
     * Parse robots.txt to extract disallow rules
     */
    private static function parse_robots_txt( $robots_txt ) {
        $rules = array();
        $lines = explode( "\n", $robots_txt );
        $current_agent = '*';

        foreach ( $lines as $line ) {
            $line = trim( $line );

            // Skip comments and empty lines
            if ( empty( $line ) || strpos( $line, '#' ) === 0 ) {
                continue;
            }

            // Check for User-agent directive
            if ( stripos( $line, 'User-agent:' ) === 0 ) {
                $current_agent = trim( substr( $line, 11 ) );
                continue;
            }

            // Check for Disallow directive
            if ( stripos( $line, 'Disallow:' ) === 0 ) {
                $path = trim( substr( $line, 9 ) );
                if ( ! empty( $path ) ) {
                    $rules[] = array(
                        'agent' => $current_agent,
                        'path' => $path,
                    );
                }
            }
        }

        return $rules;
    }

    /**
     * Send alert email when site is closed for indexing
     */
    private static function send_alert_email() {
        $site_url = home_url();
        $site_name = get_bloginfo( 'name' );
        $admin_email = get_option( 'admin_email' );

        $subject = "[ALERT] {$site_name} - Search Engine Indexing Disabled";

        $message = "Warning: The WordPress site '{$site_name}' has search engine indexing disabled.\n\n";
        $message .= "Site URL: {$site_url}\n";
        $message .= "Admin Email: {$admin_email}\n\n";
        $message .= "The 'Discourage search engines from indexing this site' option is currently ENABLED.\n\n";
        $message .= "This means:\n";
        $message .= "- A 'noindex' meta tag is being added to all pages\n";
        $message .= "- Search engines like Google will NOT index this site\n";
        $message .= "- The site will be removed from search results\n\n";
        $message .= "To fix this:\n";
        $message .= "1. Go to WordPress Admin > Settings > Reading\n";
        $message .= "2. Uncheck 'Discourage search engines from indexing this site'\n";
        $message .= "3. Save Changes\n\n";
        $message .= "---\n";
        $message .= "This alert was sent by the Well Web SEO plugin.\n";
        $message .= "Detected at: " . current_time( 'mysql' ) . "\n";

        // No From header: the alert goes out as the site itself, from the
        // address WordPress (or the site's mail plugin) is set up to send as.
        $headers = array(
            'Content-Type: text/plain; charset=UTF-8',
        );

        // Send to alert email (defaults to site admin; overridable via option +
        // filter — see self::get_alert_email).
        $alert_email = self::get_alert_email();
        if ( $alert_email && is_email( $alert_email ) ) {
            wp_mail( $alert_email, $subject, $message, $headers );
        }

        // Also notify site admin if it's a different address than the alert recipient.
        if ( $admin_email && is_email( $admin_email ) && $admin_email !== $alert_email ) {
            wp_mail( $admin_email, $subject, $message, $headers );
        }
    }

    /**
     * Send indexing status to telemetry API
     */
    private static function send_indexing_telemetry( $event = 'indexing_check' ) {
        // Only send if telemetry consent is given
        if ( ! class_exists( 'WellWeb_Telemetry' ) || ! WellWeb_Telemetry::has_consent() ) {
            return;
        }

        $status = get_option( self::OPTION_INDEXING_STATUS, array() );
        $noindex_data = get_option( self::OPTION_NOINDEX_URLS, array() );

        $data = array(
            'site_hash' => WellWeb_Telemetry::get_site_hash(),
            'site_url' => home_url(),
            'admin_email' => get_option( 'admin_email', '' ),
            'event' => $event,
            'timestamp' => gmdate( 'c' ),
            'plugin_version' => defined( 'WELLWEB_SEO_VERSION' ) ? WELLWEB_SEO_VERSION : 'unknown',
            'indexing_status' => array(
                'blog_public_disabled' => isset( $status['blog_public_disabled'] ) ? $status['blog_public_disabled'] : false,
                'noindex_count' => isset( $status['noindex_count'] ) ? $status['noindex_count'] : 0,
                'last_checked' => isset( $status['blog_public_checked'] ) ? $status['blog_public_checked'] : null,
                'last_scanned' => isset( $status['noindex_scanned'] ) ? $status['noindex_scanned'] : null,
            ),
        );

        // Send to telemetry API
        wp_remote_post( WellWeb_Telemetry::API_ENDPOINT, array(
            'timeout' => 15,
            'blocking' => false,
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-Plugin' => 'wellweb-seo',
                'X-API-Key' => self::get_api_key(),
            ),
            'body' => wp_json_encode( $data ),
            'sslverify' => true,
        ) );
    }

    /**
     * Get the telemetry ingest key.
     *
     * Delegated rather than duplicated. This file held its own copy of the key,
     * so rotating it in one place silently left the other behind — and a copy
     * that drifts is a copy that starts failing authentication for reasons
     * nobody can see from either file.
     */
    private static function get_api_key() {
        if ( ! class_exists( 'WellWeb_Telemetry' ) ) {
            return '';
        }
        return WellWeb_Telemetry::get_ingest_key();
    }

    /**
     * Get current indexing status for display
     */
    public static function get_status() {
        $status = get_option( self::OPTION_INDEXING_STATUS, array() );
        $noindex_data = get_option( self::OPTION_NOINDEX_URLS, array() );

        return array(
            'blog_public_disabled' => isset( $status['blog_public_disabled'] ) ? $status['blog_public_disabled'] : ( get_option( 'blog_public', '1' ) === '0' ),
            'blog_public_checked' => isset( $status['blog_public_checked'] ) ? $status['blog_public_checked'] : null,
            'noindex_count' => isset( $status['noindex_count'] ) ? $status['noindex_count'] : 0,
            'noindex_scanned' => isset( $status['noindex_scanned'] ) ? $status['noindex_scanned'] : null,
            'noindex_urls' => isset( $noindex_data['noindex_meta'] ) ? $noindex_data['noindex_meta'] : array(),
            'robots_rules' => isset( $noindex_data['robots_txt_rules'] ) ? $noindex_data['robots_txt_rules'] : array(),
        );
    }

    /**
     * Clean up on plugin deactivation
     */
    public static function on_deactivation() {
        // Clear scheduled crons
        $timestamp = wp_next_scheduled( self::CRON_HOOK_HOURLY );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, self::CRON_HOOK_HOURLY );
        }

        $timestamp = wp_next_scheduled( self::CRON_HOOK_DAILY );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, self::CRON_HOOK_DAILY );
        }
    }

    /**
     * Get data for telemetry collection (called by WellWeb_Telemetry::collect_data)
     */
    public static function get_telemetry_data() {
        $status = self::get_status();

        return array(
            'blog_public_disabled' => $status['blog_public_disabled'],
            'noindex_count' => $status['noindex_count'],
            'robots_rules_count' => count( $status['robots_rules'] ),
        );
    }
}

// Initialize
add_action( 'init', array( 'WellWeb_Indexing_Monitor', 'init' ) );
