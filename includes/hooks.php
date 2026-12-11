<?php
/**
 * Extension points.
 *
 * Every place this plugin lets another plugin add to it, in one list. The
 * separate Well Web SEO Pro add-on attaches only through these; this plugin
 * never calls an add-on function and never checks a licence. That is what
 * lets the free download ship without any paid code in it (WordPress.org
 * guideline 5: paid code must be absent, not present-but-locked).
 *
 * This file declares nothing; it is documentation, loaded first so the list
 * sits beside the code it describes.
 *
 * ## Navigation and screens
 *
 * `wellweb_seo_module_flags` (array $flags)
 *     Structural facts per module id: { optional, default_on }. A module an
 *     add-on registers needs an entry here to count as switched on. Runs before
 *     `init`, so return no translated strings.
 *
 * `wellweb_seo_modules` (array $modules)
 *     The module registry (see includes/modules.php for the fields). Applied
 *     before defaults are filled in, so a partial entry is fine; it must name
 *     `page` and `section`. Extra keys are kept: `hint` and `tools_label` are
 *     read by Home's "All tools" list, `interstitial` keeps a screen out of
 *     listings.
 *
 * `wellweb_seo_admin_sections` (array $sections)
 *     Sidebar sections: key => { label, order }. A section with no available
 *     screen is not shown.
 *
 * `wellweb_seo_module_available` (bool $available, string $id, array $module)
 *     Whether a module's screen is reachable on this request. Core answers
 *     true for every switched-on module.
 *
 * `wellweb_seo_admin_tabs` (array $tabs)
 *     The legacy tab map (see wellweb_seo_tabs_def()).
 *
 * `wellweb_seo_coverage_rows` (array $rows)
 *     Home's worklist rows (see wellweb_seo_coverage_rows()). Add a row, or
 *     point a row's action at another tool. A row marked `automatic` is shown
 *     as information; a tool that can do the work sets `automatic` false and
 *     `pooled` true to make it a job that counts in the headline.
 *
 * `wellweb_seo_home_primary_action` (array|null $action)
 *     The primary button in Home's header: { url, label }. Null (the default)
 *     shows no button.
 *
 * `wellweb_seo_settings_sections` (array $sections)
 *     Sections of the Settings screen: id => { label, intro, render }. A
 *     section whose `render` is not callable is dropped.
 *
 * `wellweb_seo_settings_footer` (action)
 *     The line at the foot of the Settings screen. When nothing is hooked,
 *     core prints one line naming the separate Pro add-on.
 *
 * `wellweb_seo_brand_section_cards` (action)
 *     Inside the Brand section's form, before the Reviews card. Settings an
 *     add-on renders here must be registered in WELLWEB_SEO_BRAND_GROUP.
 *
 * `wellweb_seo_wizard_steps` (array $steps)
 *     Setup wizard steps: id => { label, render, save }. Forms call
 *     wellweb_seo_wizard_form_fields( $id ); `save` runs after the nonce check.
 *
 * `wellweb_seo_setup_checklist` (array $items)
 *     The setup checklist on Home and the wizard.
 *
 * `wellweb_seo_encryption_key_material` (array|null $material)
 *     Key material for encrypting saved credentials: { key, salt, source,
 *     secure }. Null uses WELLWEB_SEO_ENCRYPTION_KEY, else a generated key.
 *
 * `wellweb_seo_encryption_notice` (action, WellWeb_Data_Encryption $enc)
 *     Admin notices about encryption, when OpenSSL is available.
 *
 * `wellweb_seo_secret_options` (string[] $options)
 *     Options holding an encrypted secret, which an empty submission keeps.
 *
 * `wellweb_seo_service_account_status` (action, array $data)
 *     On the Search Console service-account card, after the account's email,
 *     when one is configured. $data is the decoded key file.
 *
 * `wellweb_seo_wizard_google_api_links` (action)
 *     In the setup wizard's Google step, after "Enable Search Console API".
 *
 * `wellweb_seo_settings_advanced_end` (action)
 *     At the end of Settings → Advanced.
 *
 * `wellweb_seo_enqueue_design_system_styles` (action)
 *     Right after core enqueues its design-system stylesheets; enqueue styles
 *     that build on them here.
 *
 * `wellweb_seo_run_labels` (array $labels)
 *     Names for bulk-run kinds on Home's recent changes: kind => label.
 *
 * `wellweb_seo_telemetry_payload` (array $data)
 *     The opt-in telemetry payload before it is sent. Flags and counts only.
 *
 * `wellweb_seo_commerce_platform_label` (string $label)
 *     The resolved commerce platform shown under Advanced settings.
 *
 * `wellweb_seo_redirects_after_rules` (action)
 *     On the Traffic screen, after the status-code rules.
 *
 * ## Post editor (the SEO box)
 *
 * `wellweb_seo_editor_enqueue_scripts` (action, WP_Post|null $post)
 *     After the SEO box's scripts are enqueued. Core's schema editor exposes
 *     window.wellwebSchemaEditor = { apply, validate, setStatus, notify,
 *     openModal }; `apply( text )` puts schema text into the editor.
 *
 * `wellweb_seo_editor_script_data` (array $data, WP_Post|null $post)
 *     The editor data localized as window.wellwebAjax.
 *
 * `wellweb_seo_metabox_head_actions` (action, object $object, int|null $score)
 *     Buttons in the SEO box's head, beside the score.
 *
 * `wellweb_seo_metabox_before_tabs` (action, object $object)
 *     A panel directly under the head, above the tabs.
 *
 * `wellweb_seo_metabox_field_actions` (action, string $field, object $object)
 *     Controls beside the title or description label. $field: 'title' |
 *     'description'.
 *
 * `wellweb_seo_metabox_field_after_input` (action, string $field, object $object)
 *     Directly after the title input or description textarea.
 *
 * `wellweb_seo_metabox_schema_controls` (action, object $object, string $schema)
 *     In the JSON-LD card's control row, before "Add manually".
 *
 * `wellweb_seo_metabox_schema_after_controls` (action, object $object, string $schema)
 *     Under the JSON-LD card's control row.
 *
 * `wellweb_seo_gsc_verdict_fix_actions` (action, array $issues, int $post_id)
 *     Beside "Edit manually" on the Search Console verdict card.
 *
 * window.wellwebSchemaBlockFiller (JS)
 *     { label, busy, className, fill( type, postId ) → Promise<object|null> }.
 *     When set, a suggested schema block is drafted by fill() instead of being
 *     added as an empty skeleton.
 *
 * `wellweb_seo_page_facts_rows` (action, object $object)
 *     Rows at the foot of the Advanced tab's page facts.
 *
 * `wellweb_seo_metabox_summary_items` (action, object $object)
 *     Extra items in the SEO box's summary strip, each a
 *     `<span class="wpds-mb-summary__item">`.
 *
 * ## Front end
 *
 * `wellweb_seo_virtual_object` (object|null $object)
 *     A page served without a WP_Post may return a synthetic object carrying
 *     its SEO in a public `->seo` array (title, description, canonical,
 *     og_image, …). The head and JSON-LD then describe that object.
 *
 * `wellweb_seo_virtual_object_headers` (array|null $headers, object $object)
 *     The head tags for a virtual object.
 *
 * `wellweb_seo_virtual_object_schema` (array $nodes, object $object)
 *     The JSON-LD nodes for a virtual object, replacing the page node.
 *
 * ## Schema repair
 *
 * `wellweb_seo_schema_repair_fallback` (array $result, int $post_id, string $raw, array $opts)
 *     Called when mechanical repair could not recover a schema. Return a
 *     result of the same shape to offer a further repair.
 *
 * `wellweb_seo_schema_proposal` (array|null $result, int $post_id, string $current)
 *     A proposal for the review modal from an add-on instead of core's repair
 *     (the request has been nonce- and capability-checked). Null for core's.
 *
 * `wellweb_seo_schema_repair_tiers` (string[] $tiers)
 *     Repair steps a user may approve in the review modal (for the audit log).
 *     Core: 'mechanical'.
 *
 * window.wellwebSchemaReview (JS)
 *     { open( postId, extraRequestFields ), currentPostId() }. The modal fires
 *     `wellweb:schemaReviewOpen` and `wellweb:schemaReviewProposal` (with the
 *     proposal) on document.
 *
 * `wellweb_seo_schema_review_before_diff` / `wellweb_seo_schema_review_after_diff` (actions)
 *     Inside the review modal, around the diff.
 *
 * `wellweb_seo_schema_repair_tier_label` (string $label, string $tier)
 * `wellweb_seo_schema_repair_failure_message` (string $message, string $reason)
 *     Wording for repair steps and failure codes an add-on produces.
 *
 * ## Bulk screen
 *
 * `wellweb_seo_bulk_views` (array $views)
 *     Views of the bulk screen: ?tab= value => module tab id.
 *
 * `wellweb_seo_bulk_render_view` (action, string $view)
 *     Render a view added through `wellweb_seo_bulk_views`.
 *
 * `wellweb_seo_bulk_sources` (action, string $sweep)
 *     Extra radio options beside "Formula" on a sweep. $sweep: 'meta' | 'alt'.
 *
 * `wellweb_seo_bulk_source_rows` (action, string $sweep)
 *     Form rows for those options. A row shown only for one source carries
 *     data-ww-bulk-source="<value>" (meta) or data-ww-alt-source="<value>" (alt).
 *
 * `wellweb_seo_bulk_enqueue_scripts` (action, string $sweep)
 *     After the sweep's script is enqueued. A source registers itself on
 *     window.wellwebSeoBulkSources[ '<sweep>:<value>' ] =
 *     { action, extend( formData ), delay, barClass }.
 *
 * ## 404 log
 *
 * `wellweb_seo_not_found_before_list` (action, string $class)
 *     Above the log's filters.
 *
 * `wellweb_seo_not_found_row_path_after` (action, object $row)
 *     Under a row's path.
 *
 * `wellweb_seo_not_found_enqueue_scripts` (action)
 *     After the log's script. window.wellwebSeoNotFoundApi exposes
 *     { ajax, getRow, getInlineForm, root, cfg }.
 *
 * ## Other filters
 *
 * Documented where they are applied: `wellweb_seo_business_type`,
 * `wellweb_seo_commerce_facts`, `wellweb_seo_commerce_breadcrumb`,
 * `wellweb_seo_keep_search_action`,
 * `wellweb_seo_conflicting_plugins`,
 * `wellweb_seo_dashboard_attention`, `wellweb_seo_indexing_alert_email`,
 * `wellweb_seo_llms_txt_limit`, `wellweb_seo_llms_txt_post_types`,
 * `wellweb_seo_schema_type_groups`.
 *
 * @package WellWeb_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
