=== Smart Affiliate Links ===
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

Short branded affiliate links (/go/product/), click tracking, link health checks and a one-click importer from ThirstyAffiliates.

== Features ==

* Short links such as https://yoursite.com/go/product-name/ that redirect to your affiliate offer.
* 301, 302 or 307 redirects (302 recommended), globally or per link.
* nofollow, sponsored and open-in-new-tab settings, globally or per link.
* Pass query strings through to the offer (e.g. ?subid=facebook).
* Click tracking with daily chart, top links, top referring pages and devices. Bots and logged-in admins are ignored. IP addresses are never stored.
* Destination health check: one link or all links at once.
* Link categories, copy button, sortable click column.
* [afflink] shortcode and sal_get_link_url() PHP helper.
* Adds the correct rel/target attributes to short links pasted into posts (WordPress 6.2+).
* Import links, categories and click history from ThirstyAffiliates. ThirstyAffiliates data is never changed.
* CSV export of click data.

== Installation ==

1. Take a backup of your site (e.g. with UpdraftPlus).
2. Plugins > Add New > Upload Plugin > choose smart-affiliate-links.zip > Install > Activate.
3. Go to Affiliate Links > Tools & Import and click "Import links now".
4. Open a few short links (/go/your-product/) to check they redirect correctly.
5. Deactivate ThirstyAffiliates. Keep it installed for a week, then delete it if everything works.
6. If you use a caching plugin or Cloudflare, exclude /go/* from caching.

== Shortcode ==

[afflink slug="product-name"]Buy now[/afflink]
[afflink slug="product-name" class="button"]Visit Official Website[/afflink]
[afflink id="123"]Link text[/afflink]
[afflink slug="product-name" url_only="yes"]

== Developer hooks ==

* Filter `sal_redirect_url` ( $url, $link_post ) – change the destination before redirecting.
* Action `sal_before_redirect` ( $link_post, $url ) – runs before each redirect.

== Changelog ==

= 1.0.0 =
* First release.
