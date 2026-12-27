=== Astute SEO – Meta Tags, XML Sitemap, Schema & 301 Redirects ===
Contributors: shahidsstute
Tags: seo, xml sitemap, schema, redirects, meta description
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Light WordPress SEO plugin: titles and meta descriptions, XML sitemap, schema, 301 redirects and a 404 error monitor. Imports from Yoast.

== Description ==

Astute SEO is a lightweight WordPress SEO plugin that covers the basics every site needs, without slowing your pages down. It prints only the tags a page needs, loads no scripts on the front of your site (apart from an optional table of contents), and moves your settings across from Yoast SEO, Rank Math or All in One SEO in one click. It is made by [Write & Grow](https://writeandgrow.com/); the full guide is on the [Astute SEO page](https://writeandgrow.com/astute-seo/).

**Titles, descriptions and social previews**

* SEO title, meta description, canonical URL and noindex/nofollow for each post and page, in the block editor's sidebar or a classic meta box.
* Title templates for posts, pages, categories and the home page, with your choice of separator.
* Open Graph and X (Twitter) cards, with per-post overrides for the title, description and image.

**Sitemaps and indexing**

* XML sitemap index with posts, pages, categories and tags, and images, plus an optional Google News sitemap. It stands aside by itself if another plugin already provides a sitemap.
* IndexNow (optional, off until you switch it on): tells Bing, Yandex, Seznam, Naver and other participating search engines about a post the moment you publish or update it.
* Robots.txt editor, and verification tags for Google Search Console, Bing Webmaster Tools and others.
* llms.txt (optional): a plain-text index of your content for AI assistants, following the llmstxt.org convention.

**Structured data**

* Article (or BlogPosting / NewsArticle) schema with author, dates and image.
* Breadcrumb schema.
* Organization and WebSite schema with your logo and social profiles.

**Redirects and errors**

* A built-in WordPress redirect plugin: add 301 redirects, with import and export.
* A 404 monitor for WordPress 404 errors that lists the broken addresses visitors actually hit, ignoring bot noise, so you know which ones need a redirect.

**Content checks**

* Heading structure: missing H1, more than one H1, skipped levels.
* Duplicate H1s across your site.
* Broken internal links, found by a background scan.
* An optional table of contents for long posts.

**Works with what you already have**

If Yoast SEO, Rank Math or All in One SEO is active, Astute SEO leaves the titles and descriptions to it rather than printing them twice, and tells you so. When you are ready to switch, Astute SEO → Import Settings brings your titles, descriptions and focus keywords across.

**Astute Pro**

Astute Pro is the paid version of this plugin and of the free Astute Speed in one. It uses the same settings, so switching keeps everything. It adds a bulk SEO editor, more schema types, link tools, affiliate links, AI crawler reports and Astute Speed's page speed features. Astute SEO itself stays free and complete. Details: [Astute Pro](https://writeandgrow.com/astute-pro/)

== External services ==

Astute SEO contacts one outside service, and only when you switch it on.

**IndexNow** (api.indexnow.org). When IndexNow is switched on (Astute SEO → IndexNow), each time a post or page is published or updated, its address and your site's IndexNow key are sent to api.indexnow.org, which shares them with the participating search engines. Nothing about your visitors or users is sent. It is off by default. [IndexNow terms](https://www.indexnow.org/terms) — the documentation and privacy information of the participating search engines are linked from [indexnow.org](https://www.indexnow.org/)

The internal link checker requests pages of your own site, from your own server, to find broken links. Nothing is sent anywhere else.

== Installation ==

1. Install Astute SEO from Plugins → Add New, or upload the zip, and activate it.
2. Open Astute SEO → Overview to see what is switched on.
3. Coming from another SEO plugin? Open Astute SEO → Import Settings first.
4. Submit your sitemap (yoursite.com/sitemap.xml) in Google Search Console and Bing Webmaster Tools.

== Frequently Asked Questions ==

= Is Astute SEO free? =

Yes. Everything listed on this page is free, with no limits on posts or redirects. Astute Pro is a separate paid plugin.

= How do I switch from Yoast SEO, Rank Math or All in One SEO? =

Install Astute SEO, open Astute SEO → Import Settings to bring your titles, descriptions and focus keywords across, check a few posts, then deactivate the old plugin.

= Can it make a Google News sitemap? =

Yes. The Google News sitemap is an option on the XML sitemap settings.

= Can it redirect broken links and 404 pages? =

Yes. The 404 monitor lists the broken addresses visitors hit, and you can add a 301 redirect for each.

= Can I use it alongside Yoast SEO or Rank Math? =

Yes, though you only need one SEO plugin. While another one is active, Astute SEO leaves titles and descriptions to it, and its sitemap stands aside if the other plugin has one. Import your settings, then deactivate the other plugin.

= Where is my sitemap? =

At yoursite.com/sitemap.xml. Old addresses such as /sitemap_index.xml redirect there.

= Does it add anything to my pages that slows them down? =

Only the tags in the page head that search engines and social networks read. The table of contents, if you switch it on, adds one small stylesheet.

= What happens if I delete the plugin? =

Its settings, redirects and scan results are removed, unless Astute Pro is installed (it uses the same settings). The SEO titles, descriptions and social fields you wrote for each post are kept, because they are part of your content.

= I also use Astute Pro. =

Astute Pro already includes everything in Astute SEO, so Astute SEO stands down to avoid printing every tag twice. You only need one of them.

== Screenshots ==

1. Overview: which features are on, with a link to each one's settings.
2. The SEO sidebar in the block editor: search preview, SEO title and meta description.
3. The XML sitemap settings, including the optional Google News sitemap.
4. The 404 monitor: broken addresses visitors hit, with a one-click redirect for each.

== Changelog ==

= 0.1.1 =
* Fixed: a redirect now applies only to the exact address in the rule, not to addresses that rule merely contains.
* Fixed: a rule typed without a trailing slash, or as a full address, now works.
* Fixed: redirects to another domain now go there.

= 0.1.0 =
* First release.
