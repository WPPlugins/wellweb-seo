=== Well Web SEO ===
Contributors: yelbaiev
Tags: seo, schema, structured data, sitemap, redirects
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 2.34.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Technical SEO for WordPress: meta titles and descriptions, JSON-LD schema with validation, sitemaps, redirects, and Search Console verdicts.

== Description ==

Well Web SEO covers the technical groundwork a site needs to be read correctly by
search engines — and tells you when something is wrong, rather than quietly
emitting markup that gets rejected.

**Titles and descriptions**

* Per-page meta title and description, with live length feedback
* Formula templates per post type, so a whole section can follow one pattern
* Open Graph and Twitter Card output, with a social image fallback chain
* Canonical URLs and robots directives per page

**Structured data (JSON-LD)**

* Organization, Person, WebSite, WebPage and BreadcrumbList schema, generated from your settings
* A validator that checks output against Google's documented Rich Results rules before it ships
* Mechanical repair for broken JSON-LD — markdown fences, trailing commas, truncated output, smart quotes
* Clear reporting of what is wrong and where, instead of a silent failure
* Optional aggregate rating on your Organization or Person schema, read from Google, Yelp or Trustpilot, or entered by hand

**Sitemaps and redirects**

* Works with the WordPress core sitemap, plus custom sitemaps for content it doesn't cover
* Redirect manager with 404 monitoring, so broken inbound links surface on their own

**Search Console**

* Connect a service account and see Google's own indexing verdict per URL
* Inspect any page on demand rather than waiting for the next crawl

**Bulk tools**

* Apply title and description formulas across a post type, previewing every change first
* Formula-based alt text across the media library
* An image audit that finds broken and oversized images

Everything above is free and has no usage limits.

= Well Web SEO Pro =

Well Web SEO Pro is a separate, paid add-on sold on our own site
(https://wellweb.marketing/wellweb-seo-pro/). It adds AI writing, programmatic
pages, product feeds, Commerce7, GA4 eCommerce tracking and snapshots. None of
its code is in this plugin, and this plugin is fully functional without it.

== External services ==

This plugin can connect to the services below. Each is optional, off until you
configure it, and used only for the purpose described.

**Google Search Console API** — used only if you connect a Google service
account on the Settings screen. When you request an inspection, the URL being
inspected and your site's property URL are sent to Google so it can return its
indexing verdict. No page content is sent. Before each batch of inspections the
plugin signs in as that service account: it sends a token request signed with
the account's private key (the key itself is never sent) to Google's OAuth
server at oauth2.googleapis.com, which returns a short-lived access token.
Service: https://developers.google.com/webmaster-tools
Terms: https://developers.google.com/terms
Privacy: https://policies.google.com/privacy

**Google Places API** — used only if you choose Google as your reviews source
on the Settings screen and supply both a Place ID and your own Places API key.
About once a day, in the background, and when you press Refresh, the Place ID
and that key are sent to Google, which returns the place's average rating and
review count. A visitor loading a page never triggers the request. Those two
numbers become the aggregate rating on your schema. No page content and nothing
about your visitors is sent.
Service: https://developers.google.com/maps/documentation/places/web-service/details
Terms: https://cloud.google.com/maps-platform/terms
Privacy: https://policies.google.com/privacy

**Yelp Fusion API** — used only if you choose Yelp as your reviews source and
supply both a Yelp business ID and your own Yelp API key. Same schedule and same
exchange as above: the business ID and key are sent, a rating and a review count
come back. No page content and nothing about your visitors is sent.
Service: https://docs.developer.yelp.com/reference/v3_business_info
Terms: https://terms.yelp.com/tos/en_us/20200101_en_us/
Privacy: https://terms.yelp.com/privacy/en_us/20220831_en_us/

**Trustpilot Business Units API** — used only if you choose Trustpilot as your
reviews source and supply both a business unit ID and your own Trustpilot API
key. Same schedule and same exchange: the business unit ID and key are sent, a
TrustScore and a review count come back. No page content and nothing about your
visitors is sent.
Service: https://documentation-apidocumentation.trustpilot.com/business-units-api
Terms: https://legal.trustpilot.com/end-user-terms-and-conditions
Privacy: https://legal.trustpilot.com/end-user-privacy-terms

**Image audit: external images** — only if you tick "Also check external URLs"
when you run the image audit on the bulk screen. The plugin then sends a HEAD
request to each image URL in your content that is hosted on another domain
(typically your CDN or a media host you chose), to find broken images. Only the
request for the image's own address is sent. Images on your own site are checked
on disk, without any request.

**Well Web telemetry** — usage data sent to api.wellweb.marketing, a service run
by Well Web Marketing (the authors of this plugin), to help prioritise
development and answer support questions. **Off by default**: nothing is sent
unless you tick "Usage Analytics" on the Settings screen, and you can untick it
at any time.

*When it is sent:* when you tick the box; then once a week while it stays
ticked; when the plugin is activated, updated or deactivated; and when the
plugin's indexing check finds that search engines are discouraged or that pages
carry noindex.

*What is sent:* your site's URL, a random identifier the plugin made for
it, and its administrator email address; the plugin,
WordPress, PHP and MySQL versions; whether this copy of the plugin came from
WordPress.org; your locale and timezone; whether the site
is multisite; which features are switched on, as on/off flags only; and
counts — how many schemas have been generated, how many redirects exist, how
many post types are enabled, how many pages carry noindex, and whether search
engines are currently discouraged. If the separate Pro add-on is active it adds its own version and
whether each AI provider has a key (yes/no) to the same report.

*What is never sent:* page or post content, titles, descriptions, API keys or
credentials of any kind, and nothing whatsoever about your visitors.

The site URL and administrator email are what let us answer a support question
about a particular site, and they are why this is opt-in rather than on by
default. Untick the box and no further data is sent.

The service runs on Cloudflare, which stores and processes these reports on
our behalf (https://www.cloudflare.com/privacypolicy/).
Service: https://api.wellweb.marketing
Terms of Service: https://wellweb.marketing/tools/wellweb-seo/terms/
Privacy Policy: https://wellweb.marketing/privacy-policy/

This plugin contacts no other external service.

== Frequently Asked Questions ==

= Do I need an API key? =

Not for anything in this plugin, with one exception: pulling an aggregate rating
from Google, Yelp or Trustpilot needs a key for that service, which you get from
them and enter yourself. You can also type a rating in by hand and skip the keys
entirely. A Google service account is needed only if you want Search Console
verdicts.

= Will this conflict with another SEO plugin? =

Two plugins both writing meta tags and schema will produce duplicates, which is
worse than either alone. If Yoast SEO, Rank Math, All in One SEO or SEOPress is
active, Well Web SEO says so on its Home screen and in the setup wizard. Keep
one: deactivate the other plugin, or switch Well Web SEO's output off in its
Settings.

= What happens to my data if I deactivate? =

Nothing is deleted. Titles, descriptions, schema and redirects are stored in
your database as post meta and options, and stay there. Uninstalling through
Plugins → Delete removes the plugin's own settings (redirects included), its
404 log and its scheduled tasks; the SEO fields saved on your posts stay with
the posts.

= Where are saved API keys kept? =

In your own database, encrypted. The plugin creates a random encryption key the
first time it needs one and stores it as an option. To keep that key out of the
database, add `define( 'WELLWEB_SEO_ENCRYPTION_KEY', 'a long random string' );`
to wp-config.php before saving any keys (keys saved earlier must be entered
again). Saved keys are never shown back on screen and are sent only to the
service they belong to.

= Does the free version expire or limit anything? =

No. There is no trial, no page cap, no licence key and no feature that stops
working. The separate Pro add-on adds features of its own; nothing in this
plugin waits for it.

== Screenshots ==

1. Home: one list of what needs doing, with real counts from your site
2. The SEO box on a page: title, description and social image, with a live preview of the Google result
3. The Pages list: one SEO column showing what each page has saved
4. The 404 log: addresses visitors could not find, each one click from a redirect
5. Redirects: old addresses sent to the right page

== Changelog ==

= 2.34.2 =
* Fixed: a redirect whose source was typed without its leading slash (for example `old-post/`) could redirect the home page. Such sources are now saved as paths, and a rule whose source is on another domain no longer matches anything on this site

Earlier versions were not distributed through WordPress.org.
