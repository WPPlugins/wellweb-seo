<?php
/**
 * Uninstall cleanup: what Well Web SEO itself stored.
 *
 * Removes the plugin's own settings, its 404 log table, its scheduled events
 * and its cached values, on every site of a multisite network. Per-page SEO fields (titles, descriptions, schema)
 * are post meta and stay with the posts, as the readme says. Data the
 * separate Pro add-on stores is the add-on's to remove when it is deleted.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$wellweb_seo_options = array(
	// Settings.
	'wellweb-seo-toggle',
	'wellweb-seo-post-types',
	'wellweb-seo-terms',
	'wellweb-seo-robots',
	'wellweb-seo-gsc-service-account',
	'wellweb-seo-commerce-platform',
	'wellweb-seo-title-formulas',
	'wellweb-seo-alt-formula',
	'wellweb-seo-last-score',
	// Brand and reviews.
	'wellweb-seo-schema-is-person',
	'wellweb-seo-person',
	'wellweb-seo-company',
	'wellweb-seo-website',
	'wellweb-seo-reviews',
	'wellweb-seo-social-image',
	'wellweb-seo-google-places-api-key',
	'wellweb-seo-yelp-api-key',
	'wellweb-seo-trustpilot-api-key',
	// Sitemaps, redirects, tracking, llms.txt.
	'wellweb-seo-sitemap',
	'wellweb-seo-custom-sitemaps',
	'wellweb-seo-redirects',
	'wellweb-seo-shop',
	'wellweb-seo-status-codes',
	'wellweb-seo-tracking',
	'wellweb-seo-tracking-codes',
	'wellweb-seo-llms-txt-enabled',
	// 404 log.
	'wellweb_seo_not_found_settings',
	'wellweb_seo_not_found_db_version',
	// Indexing monitor.
	'wellweb-seo-indexing-alert-sent',
	'wellweb-seo-noindex-urls',
	'wellweb-seo-indexing-status',
	'wellweb-seo-monitor-alert-email',
	// Telemetry.
	'wellweb-seo-telemetry-consent',
	'wellweb-seo-site-hash',
	'wellweb-seo-telemetry-last-sent',
	'wellweb-seo-telemetry-last-version',
	'wellweb-seo-telemetry-last-stats',
	'wellweb-seo-telemetry-last-error',
	// State.
	'wellweb_seo_install_completed',
	'wellweb_seo_redirects_normalized',
	'wellweb_seo_scan_state',
	'wellweb_seo_gsc_site_form',
	'wellweb_seo_runs_index',
	// The generated encryption key (the values it protected are removed above).
	'wellweb_seo_encryption_key',
	'wellweb_seo_key_migrated',
	'wellweb_seo_key_migration_backup',
	'wellweb_seo_bridge_log',
	// A half-finished self-hosted update.
	'wellweb_seo_update_lock',
);


/**
 * Remove everything this plugin stored on the current site.
 *
 * @param string[] $options Option names to delete.
 */
function wellweb_seo_uninstall_site( $options ) {
	global $wpdb;

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Bulk-run records (wellweb_seo_run_<id> and its _<n> chunks) and cached
	// values: every transient this plugin names starts with one of these.
	$patterns = array( 'wellweb_seo_run_' );
	foreach ( array( 'wellweb_seo_', 'wellweb_google_token_', 'wellweb_telemetry_', 'wellweb_github_' ) as $name ) {
		foreach ( array( '_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_' ) as $kind ) {
			$patterns[] = $kind . $name;
		}
	}
	foreach ( $patterns as $pattern ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- options deleted by name pattern; there is no core API for a LIKE sweep.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $pattern ) . '%' ) );
	}

	// The 404 log.
	$table = $wpdb->prefix . 'wellweb_seo_not_found';
	// A table this plugin created, named from $wpdb->prefix and a literal — DROP
	// TABLE cannot take a placeholder for an identifier.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- dropping our own table on uninstall; identifier cannot be bound.
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

	// Scheduled events.
	foreach ( array(
		'wellweb_seo_gsc_drain',
		'wellweb_seo_telemetry_cron',
		'wellweb_seo_telemetry_report',
		'wellweb_seo_not_found_prune',
		'wellweb_indexing_monitor_hourly',
		'wellweb_indexing_monitor_daily',
		'wellweb_seo_reviews_refresh',
	) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
}

if ( is_multisite() ) {
	$wellweb_seo_sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $wellweb_seo_sites as $wellweb_seo_site_id ) {
		switch_to_blog( $wellweb_seo_site_id );
		wellweb_seo_uninstall_site( $wellweb_seo_options );
		restore_current_blog();
	}

	// Network-wide cached values live in sitemeta on multisite.
	foreach ( array( 'wellweb_seo_', 'wellweb_github_' ) as $wellweb_seo_name ) {
		foreach ( array( '_site_transient_', '_site_transient_timeout_' ) as $wellweb_seo_kind ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- network transients deleted by name pattern; there is no core API for a LIKE sweep.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $wpdb->esc_like( $wellweb_seo_kind . $wellweb_seo_name ) . '%' ) );
		}
	}
} else {
	wellweb_seo_uninstall_site( $wellweb_seo_options );
}

// The dismissed "define your own encryption key" hint.
delete_metadata( 'user', 0, 'wellweb_seo_key_hint_dismissed', '', true );
