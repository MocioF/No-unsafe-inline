=== No unsafe-inline ===
Contributors: mociofiletto
Donate link: https://paypal.me/GiuseppeF77
Tags: Content Security Policy, unsafe-inline, security, multisite, CSP
Requires at least: 5.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

No unsafe-inline helps you to build a Content Security Policy avoiding to use 'unsafe-inline' and 'unsafe-hashes'.

== Description ==

Content Security Policy (CSP) is a computer security standard introduced to prevent cross-site scripting (XSS), clickjacking and other code injection attacks resulting from execution of malicious content in the trusted web page context.
Cross-site scripting (XSS) is a type of security vulnerability that can be found in some web applications.
XSS attacks enable attackers to inject client-side scripts into web pages viewed by other users.
A cross-site scripting vulnerability may be used by attackers to bypass access controls like the same-origin policy.
Looking at National Vulnerability Database run by US NIST, *more than 1200 (December 2026) vulnerabilities* are reported as [XSS for Wordpress' plugins and themes](https://nvd.nist.gov/vuln/search#/nvd/home?vulnRevisionStatusList=published&keyword=XSS%20Wordpress&resultType=records).

*Keeping your site up-to-date* with the latest versions of plugins and themes is the **first** line of defense to ensure your site's security.

The second thing to do, is to **deploy a strict Content Security Policy**.

== The main problem ==
The main problem with Content Security Policies implemented in the real world is that [they are too weak to really protect your site](https://research.google/pubs/pub45542/) and that many of them can be trivially bypassed by an attacker.

== The proposed solution ==
Google researchers recommend, instead of whole host whitelisting, to activate individual scripts via a CSP nonces approach.
In addition, in order to facilitate the adoption of nonce-based CSP, they proposed the ’strict-dynamic’ keyword.

== The problem(s) with CSP in Wordpress ==
1. Manual creation of a policy

	Usually, a WordPress project is a mix of code written by different authors who contributed to the Core and or wrote plugins and themes.
	If it is possible to whitelist every external script loaded from a `<script src="">`, the real truth is that in a WordPress project you can have dozens of those scripts included with your plugins and calculate a cryptographic hash for each of them to be included in your CSP header can be a frustrating job. However, there are many browser extensions and WordPress' plugins that can help you in this job.

2. Inline scripts

	WordPress core, and plugins, use inline scripts. For these scripts, you can compute hashes to be inserted manually into your policy, only if these scripts do not change at any page load. Unfortunately, this is not very common, as it is frequent to include variable values calculated server side in inline scripts. And it means that your inline scripts change too frequently to manually add their hashes to your policy.
	This commonly happens when scripts are ["localized"](https://github.com/WordPress/WordPress/blob/a793be201b9c23dbe8b90a6ecd53ab52336f0f91/wp-includes/script-loader.php#L636).

3.	WordPress has no API to implement nonces for CSP

	Even if it is easy to generate a nonce for each page view, this nonce has to be inserted in every script tag used to embed inline scripts in your page as

		<script nonce="rAnd0m">
			doWhatever();
		</script>

	and in your script-src directive:

		script-src 'nonce-rAnd0m';

	And, of course, a nonce must be unique for each HTTP response.
4. Unsafe hashes / Inline styles

	Sometimes, HTML elements as images or buttons use HTML Event Attributes (onclick, onsubmit...) to let events trigger actions in a browser.
	You cannot use hashes or nonces for script included in event attributes and, adopting a strict CSP, requires refactoring those patterns into safer alternatives or to use 'unsafe-hashes'.
	You got a similar problem when inline styles are used in HTML tags:

		<h1 style="color:blue;text-align:center;">This is a heading</h1>
		<p style="color:red;">This is a paragraph.</p>

	CSP Level 2 browsers may be ok with just putting the hash in your style-src directive. However, to allow hashes in the style attribute on inline CSS on browsers that support CSP Level 3, you may get an error like this

		`Refused to apply inline style because it violates the following Content Security Policy directive: "style-src 'self' 'sha256-nMxMqdZhkHxz5vAuW/PAoLvECzzsmeAxD/BNwG15HuA='". Either the 'unsafe-inline' keyword, a hash ('sha256-nMxMqdZhkHxz5vAuW/PAoLvECzzsmeAxD/BNwG15HuA='), or a nonce ('nonce-...') is required to enable inline execution.`

	To allow inline styles you need to use 'unsafe-hashes' in your style-src directive (that is, in facts, unsafe).
^
== This plugin approach ==
This plugin affords those problems in this way:

1.  During a capture phase, it detects the scripts, styles and other embedded content present in the pages of your site and stores them in the database.
2.  Then you have to whitelist these contents from plugin admin.
3.  The plugin uses machine learning to cluster inline scripts trying to aggregate scripts generated by the same server side (PHP) code. So, you can authorize one script example to authorize all scripts that the classifier predicts to label as whitelisted clusters.
4.  You can choose to use hashes to authorize external scripts (and the plugin will allow you to include Subresource Integrity in your `<script>` and `<link>`)
5.  You can use hashes or nonces to authorize inline scripts.
6.  You can ask the plugin to refactor your page to not use event attributes (converted in a inline script) and inline styles (converted in an internal CSS).
7.  You can set one or more violations' report endpoints.

The plugin supports multisite installations and has (too) many options documented in inline help.

== Installation ==

= Automatic installation =

1. Plugin admin panel and `add new` option.
2. Search in the text box `No unsafe-inline`.
3. Position yourself on the description of this plugin and select install.
4. Activate the plugin from the WordPress admin panel.

= Manual installation of ZIP file =

1. Download the .ZIP file from this screen.
2. Select add plugin option from the admin panel.
3. Select `upload` option at the top and select the file you downloaded.
4. Confirm installation and activation of the plugin from the administration panel.

= Manual FTP installation =

1. Download the .ZIP file from this screen and unzip it.
2. FTP access to your folder on the web server.
3. Copy the whole `no-unsafe-inline` folder to the `/wp-content/plugins/` directory
4. Activate the plugin from the WordPress admin panel.

== Creating a Content Security Policy ==

After plugin activation, go to Settings menu and search for CSP Settings submenu.
The steps you are supposed to do are the following.

1.  From the Tools tab, activate the capture of the tags and use your site by visiting all the pages or having your users visit them for a long time long period based on the use of your site (hours or days).
2.  From the Tools tab, perform the data clustering in the database (it can use many server resources).
3.  Go to the Base rules tab and include in the CSP directives the desired values ​​(help you with the table at the bottom of the page).
4.  Go to the external scripts tab, inline scripts tab and scripts invoked by event handlers tab and authorize the execution of all the legitimate scripts present on the pages of your site.
5.  Leaving the tag capture active, activate the policy test (at this stage the plugin will generate some violations of the temporary policy used to record additional values to be included in the directives of your "content security policy").
6.  After visiting again your site pages, disable the capture of the tags and repeat the previous steps 2, 3 and 4. The violations of the test policy add the resources that the scripts of your pages add, with tag "v-capt" in the tables: with hashes for external scripts and without 'strict-dynamic', after whitelisting the external scripts with tag "v-capt" also calculate their hashes (Hash action), which the violation reports never calculate.
7.  Enable site protection.

N.B. When you update plugins or themes, if something doesn't work properly on your site pages, temporarily deactivate the protection and repeat steps 1 to 7.

== Plugin hooks ==

= Filters =

* [nunil_output_csp_headers_header_csp](https://github.com/MocioF/No-unsafe-inline/blob/d068711d56c2d7b228b524f640f5e13af3327097/public/class-no-unsafe-inline-public.php#L419)
nunil_output_csp_headers_header_csp is available since version 1.2.3 and can be used to modify the Content-Security-Policy header before it is sent to browser
* [no_unsafe_inline_not_sri_sources](https://github.com/MocioF/No-unsafe-inline/blob/d068711d56c2d7b228b524f640f5e13af3327097/src/Nunil_Manipulate_DOM.php#L930)
no_unsafe_inline_not_sri_sources can be used to modify the list of external resources that do not support SRI (Subresource Integrity). Since version 1.4.0 an entry is compared with the host of the address, without case and at the dots between its labels ("fonts.googleapis" matches fonts.googleapis.com, not myfonts.googleapis.com nor an address that has it only in its path or query); an entry with "/" (as "example.com/static/") is a prefix of the host followed by the path
* [no_unsafe_inline_violation_reports_per_minute](https://github.com/MocioF/No-unsafe-inline/blob/c3ad8fd1275ffc4bb8a3a31576f4af7ead0296de/src/Nunil_Capture_CSP_Violations.php#L355)
no_unsafe_inline_violation_reports_per_minute is available since version 1.3.1 and sets how many requests a minute the endpoint that receives the CSP violation reports, while capturing, accepts from each IP address (each /64 network for IPv6); 0 disables the limit. Since version 1.4.0 the limit is the option "Reports accepted from each client in a minute" (violation_reports_per_minute, default 300) and the filter receives its value, so it can still change it (for example to set the same value on every site of a network). The address is taken from REMOTE_ADDR: behind a reverse proxy or a CDN all visitors share the address of the proxy, so you may need a higher limit:

	add_filter( 'no_unsafe_inline_violation_reports_per_minute', function ( $limit ) {
		return 1000;
	} );

* no_unsafe_inline_violation_report_client
no_unsafe_inline_violation_report_client is available since version 1.4.0 and filters the IP address of the client whose requests with CSP violation reports are counted for the limit above (default: REMOTE_ADDR; a value that is not a valid IP address is ignored; IPv6 addresses are then counted per /64 network). Behind a reverse proxy or a CDN, the best solution is to configure the web server so that REMOTE_ADDR is the address of the visitor (mod_remoteip for Apache, the real_ip module for nginx, or the settings of the host or of the CDN). Otherwise, read a forwarded header only when the request comes from your proxy, as clients can forge these headers, and take the address added by the proxy:

	add_filter( 'no_unsafe_inline_violation_report_client', function ( $ip ) {
		// The address of your reverse proxy.
		if ( '10.0.0.5' === $ip && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			// The last address of the list is the one added by the proxy.
			$list = array_map( 'trim', explode( ',', wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			return end( $list );
		}
		return $ip;
	} );

IPv6 addresses are counted per /64 network because a host usually has a whole /64 and can send every request from a different address of it. To count them per a wider network, for example the /56 that many providers assign to each customer, return the address of that network (its first 56 bits, the others set to zero); a network narrower than /64 cannot be counted:

	add_filter( 'no_unsafe_inline_violation_report_client', function ( $ip ) {
		$packed = inet_pton( $ip );
		if ( false === $packed || 16 !== strlen( $packed ) ) {
			return $ip; // IPv4: unchanged.
		}
		// /56: the first 7 bytes, the other 9 set to zero.
		return inet_ntop( substr( $packed, 0, 7 ) . str_repeat( "\0", 9 ) );
	} );

* [no_unsafe_inline_public_suffix_list](https://github.com/MocioF/No-unsafe-inline/blob/main/src/Nunil_Public_Suffix.php)
no_unsafe_inline_public_suffix_list is available since version 1.3.1 and adds rules to the Public Suffix List used when external hosts are grouped by domain (external_host_mode = domain). Use it for a domain under which different owners have their sites and that is not in the list, so that no wildcard covering all of them is suggested. Rules use the syntax of the list ('example.net', '*.example.net', '!www.example.net'):

	add_filter( 'no_unsafe_inline_public_suffix_list', function ( $rules ) {
		$rules[] = 'sites.example.net';
		return $rules;
	} );

* [no_unsafe_inline_finish_request](https://github.com/MocioF/No-unsafe-inline/blob/main/mu-plugin/no-unsafe-inline-output-buffering.php)
no_unsafe_inline_finish_request is available since version 1.4.0. The capture of the page and the insertion in the database of the contents whitelisted by cluster run after the page is generated; on PHP-FPM and LiteSpeed the response is closed before running them, so the visitor doesn't wait for the database writes. After the response is closed, the output of callbacks hooked on shutdown with a priority higher than 200 is no longer sent to the browser: if another plugin needs it, return false to keep the response open until the end:

	add_filter( 'no_unsafe_inline_finish_request', '__return_false' );

* [no_unsafe_inline_tracking_params](https://github.com/MocioF/No-unsafe-inline/blob/main/src/Nunil_Lib_Utils.php)
no_unsafe_inline_tracking_params is available since version 1.4.0 and sets the query parameters removed from the page URLs recorded in the occurrences (the pages where each content was seen), so that the visits from campaigns and social networks are recorded as the same page. A name ending with * is a prefix; names are compared without distinguishing case:

	add_filter( 'no_unsafe_inline_tracking_params', function ( $params ) {
		$params[] = 'ref';
		$params[] = 'pk_*';
		return $params;
	} );

* [no_unsafe_inline_page_url](https://github.com/MocioF/No-unsafe-inline/blob/main/src/Nunil_Lib_Utils.php)
no_unsafe_inline_page_url is available since version 1.4.0 and filters the normalized page URL recorded in the occurrences (second argument: the URL before the normalization).

* [no_unsafe_inline_normalized_tokens](https://github.com/MocioF/No-unsafe-inline/blob/main/src/Nunil_Lib_Utils.php)
no_unsafe_inline_normalized_tokens is available since version 1.4.0 and sets the forms of the tokens replaced before comparing the inline contents with the option normalize_tokens (regular expressions without delimiters; by default 10 hexadecimal characters, the nonces of WordPress, and 9 or 10 digits, the times). A token is replaced only when it is a whole string between quotes and it contains only letters, digits and `_+/=-`. Add the filter on every request (in a plugin or in the functions.php of the theme, not only in the public pages or only in the administration): when the forms change, the normalized hashes of the contents already recorded are computed again at the next page of the administration. Add only values that are random at every visit, never values that change what a script does:

	add_filter( 'no_unsafe_inline_normalized_tokens', function ( $forms ) {
		$forms[] = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'; // UUID.
		return $forms;
	} );

* [no_unsafe_inline_base_url](https://github.com/MocioF/No-unsafe-inline/blob/main/src/Nunil_Capture.php)
no_unsafe_inline_base_url is available since version 1.4.0 and filters the base URL used to resolve the relative URLs of the external resources found in the page (by default the href of the first <base> element, or the URL of the request; second argument: the URL of the request).

* [no_unsafe_inline_event_attributes](https://github.com/MocioF/No-unsafe-inline/blob/main/src/Nunil_Event_Attributes.php)
no_unsafe_inline_event_attributes is available since version 1.4.0 and filters the event handler attributes captured and moved to the injected script. Each item is an array with the keys object (a group name) and attr (the attribute, e.g. onmyevent):

	add_filter( 'no_unsafe_inline_event_attributes', function ( $attributes ) {
		$attributes[] = array( 'object' => 'custom', 'attr' => 'onmyevent' );
		return $attributes;
	} );

* [no_unsafe_inline_final_output](https://github.com/MocioF/No-unsafe-inline/blob/d068711d56c2d7b228b524f640f5e13af3327097/mu-plugin/no-unsafe-inline-output-buffering.php#L100)
no_unsafe_inline_final_output is an internal filter used to manipulate the output of the WordPress process just before the output is sent to the browser.
* [no_unsafe_inline_meta_injector](https://github.com/MocioF/No-unsafe-inline/blob/d068711d56c2d7b228b524f640f5e13af3327097/mu-plugin/no-unsafe-inline-output-buffering.php#L107)
no_unsafe_inline_meta_injector is an internal filter hook used to inject meta http-equiv="Content-Security-Policy" if variable is set
* no_unsafe_inline_page_caches
no_unsafe_inline_page_caches is available since version 1.4.0 and filters the page caches found by the plugin (an array of names), used to warn about nonces in the page of the plugin. Add a cache that is not found (for example of the server or of a CDN), or remove one that does not cache the protected pages:

	add_filter( 'no_unsafe_inline_page_caches', function ( $caches ) {
		$caches[] = 'Varnish';
		return $caches;
	} );

* no_unsafe_inline_csp_meta_for_page_cache
no_unsafe_inline_csp_meta_for_page_cache is available since version 1.4.0 and filters whether the policy is also put in the page, with <meta http-equiv>, when a page cache is found and nonces are not used. Return false if the cache keeps the headers of the pages, true to add the <meta> also when no page cache is found. With nonces the <meta> is never added.
* no_unsafe_inline_page_cache_check_url
no_unsafe_inline_page_cache_check_url is available since version 1.4.0 and filters the address of the page requested by the check of the page cache (default: the home page).
* no_unsafe_inline_processing_hooks
no_unsafe_inline_processing_hooks is available since version 1.4.0 and filters the filters of page caches on which the plugin processes the page (filter name => cache name; default: w3tc_processed_content of W3 Total Cache, wphb_cache_content of Hummingbird and wpfc_buffer_callback_filter of WP Fastest Cache, only with its second argument 'cache', wpo_pre_cache_buffer of WP-Optimize and wpsupercache_buffer of WP Super Cache). A cache that stores the page in the callback of its own output buffer stores it before the plugin processes it: if the cache passes the final HTML to a filter just before storing it, add that filter (before the init action, for example in a mu-plugin) and the cache stores the processed page:

	add_filter( 'no_unsafe_inline_processing_hooks', function ( $hooks ) {
		$hooks['my_cache_before_store'] = 'My cache';
		return $hooks;
	} );

* no_unsafe_inline_script_delayers
no_unsafe_inline_script_delayers is available since version 1.4.0 and filters the optimization plugins found that delay the scripts in a way that the policy blocks (an array of names; default: LiteSpeed Cache with "Load JS Deferred" set to "Delayed"), shown in a notice in the page of the plugin.

* no_unsafe_inline_check_output
no_unsafe_inline_check_output is available since version 1.4.0 and filters whether the page written by the plugin is checked against mutation XSS: active content (event handlers, scripts, javascript: URLs, srcdoc and others) that the browsers would not see in the page generated by WordPress. If the check fails, that content is removed from the page written by the plugin (or, if it cannot be removed, the page is sent as it came, without nonces) and the error is logged. By default the check runs only on the pages with <math>, where the known cases are (it costs one more parsing of the page); the filter is applied to the page and to each srcdoc document of its iframes; second argument: the HTML parser in use (PHP_DOM_HTMLDOC or MASTERMINDS). To check every page:

	add_filter( 'no_unsafe_inline_check_output', '__return_true' );

To check also some pages without <math>, for example the posts of a type that receives content from other sites (the conditional tags of WordPress work in the filter):

	add_filter(
		'no_unsafe_inline_check_output',
		function ( $needed, $parser ) {
			return $needed || is_singular( 'submission' );
		},
		10,
		2
	);

When your condition does not apply, return the value received ($needed): returning false would skip the check also on the pages with <math>. Skip it (false) only for pages whose content comes from trusted authors: with PHP 8.4 the known cases with <math> would be written as active content.

= Actions =

* [nunil_upgrade](https://github.com/MocioF/No-unsafe-inline/blob/d068711d56c2d7b228b524f640f5e13af3327097/includes/class-no-unsafe-inline.php#L213-L217) Functions hooked on nunil_upgrade will run when the plugin is upgraded

* [nunil_output_csp_headers](https://github.com/MocioF/No-unsafe-inline/blob/d068711d56c2d7b228b524f640f5e13af3327097/includes/class-no-unsafe-inline.php#L254) Functions hooked to nunil_output_csp_headers will run when the plugin output the CSP HTTP response header

== Frequently Asked Questions ==

= Is this plugin easy to use? =

This is not a click and go tool, but you can follow the instructions and implement a strict CSP.

= Has this plugin been widely tested? =

No.

= Will this plugin impact the site's performance? =

During capturing phase this plugin needs to write many data to database, so your site can slow down.
When the plugin enforces the CSP, it uses a mu-plugin to capture the output of the WordPress process, manipulate it and then send to browser.
I don't have any measure of inherent overhead.

= Can I use this plugin with a page cache? =

Yes, with hashes. A nonce has to change at every response, while a page cache sends the same HTML to many visitors: the cached nonces no longer match the policy of a new response (scripts and styles are blocked), or, if the policy is cached too, every visitor receives the same nonce, which loses its protection.
With a page cache, use the "Use hashes" button of the notice in the page of the plugin, or choose a hash (sha256, sha384 or sha512) as "Inline script mode" and "hash" for external scripts in the settings. With hashes, the styles and scripts added by the scripts of the page no longer receive a nonce: with the option fix_setattribute_style the styles are applied anyway, the external scripts found by the violation reports are allowed once whitelisted and hashed with the Hash action, the inline scripts are blocked unless their content is already allowed or 'strict-dynamic' is used; whitelisted external scripts without a hash are blocked until you use the Rehash action (the notice lists them). To keep nonces, exclude from the cache the pages protected by the plugin. The admin area, which is never cached, keeps nonces with the option "Use nonces in admin" (admin_nonces, enabled by default and by the button). The page of the plugin warns you when it finds a page cache (plugins as WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache and others, the advanced-cache.php drop-in, some hosts) and nonces are in use.
Many page caches serve the cached pages without the headers sent by WordPress: with a page cache and without nonces, the plugin also puts the policy in the page, with <meta http-equiv>, so that it is cached with the page (without report-uri, report-to and frame-ancestors, which <meta> does not support). This works only if the cache stores the page after the plugin has processed it: some caches store it in the callback of their own output buffer, before. For these caches the plugin processes the page on a filter of the cache, just before it stores the page and after its optimizations (see "Which page caches have been tested?"); for other caches with a similar filter, see no_unsafe_inline_processing_hooks. Caches that start from the advanced-cache.php drop-in before WordPress loads the plugins, and caches of the web server, receive the page already processed.
The cached pages keep the policy they were stored with: empty the page cache after updating the plugin and after changing its settings, the whitelists or the base rules.
The "Check page cache" button, in the Tools tab, and a test of Site Health request the home page three times as an anonymous visitor and tell whether the pages served by a page cache, a proxy or a CDN reach the visitors with the policy, or with a nonce that repeats, and whether with hashes their inline scripts and styles still match the policy. A positive result means that no response of the check was without the policy: also when no cached page was served, for example because the cache stores a page only after more visits, or does not serve the requests of the server to itself, or its rewrite rules are missing. To be sure, look at the headers and the HTML of a page as an anonymous visitor (most caches add a comment or a header to the pages they serve).

= Which page caches have been tested? =

These page caches have been tested with version 1.4.0 (with hashes, and with nonces to see whether they keep the headers):

* W3 Total Cache, Hummingbird, WP Fastest Cache, WP-Optimize, WP Super Cache: they store the page in the callback of their own output buffer; the plugin processes the page on their filters (w3tc_processed_content, wphb_cache_content, wpfc_buffer_callback_filter, wpo_pre_cache_buffer, wpsupercache_buffer). Their cached pages are served without the policy header, so the policy is in <meta>; Hummingbird with its "cache headers" option and the legacy files of WP Super Cache (for visitors with cookies) keep the headers, also the nonce. WP Fastest Cache serves the cached pages also without its rewrite rules (from PHP, before the plugins are loaded): they are served as stored, with the <meta>.
* Breeze, Cache Enabler, Comet Cache, Powered Cache, Super Page Cache (cache on disk): they start from the advanced-cache.php drop-in and receive the page already processed. Comet Cache, Powered Cache (when it serves the page from PHP) and Super Page Cache with "save headers" keep the headers, also the nonce. Comet Cache does not serve the requests of the server to itself, as the check of the page cache: to check it, add define( 'LOCALHOST', true ); to wp-config.php while you run the check.
* LiteSpeed Cache: the cache is in the web server and keeps the headers, also the nonce. See also "Can I use this plugin with optimization plugins?".

Known problems:

* SiteGround Speed Optimizer, with File-Based Caching, stores the page before the plugin processes it and has no filter for it: the cached pages have no policy. Disable File-Based Caching or exclude from it the pages protected by the plugin.
* Powered Cache writes wp-content/cache/.htaccess with the syntax of Apache 2.2 (Order Allow,Deny): on Apache 2.4 without mod_access_compat the cached pages served by the web server give an error 500. The file stays also after Powered Cache is uninstalled, and other caches that use wp-content/cache/ get the same error: remove it or replace it with "Require all denied".
* Cache Enabler with "Minify HTML including inline CSS and JavaScript" changes the inline scripts and styles after the plugin computed their hashes (see the next question).
* WP Rocket, FlyingPress, NitroPack and Swift Performance have not been tested: use the check of the page cache and look at the console of the browser.

= Can I use this plugin with optimization plugins? =

Yes, but some optimizations change the page after the plugin computed its hashes, or load scripts in a way that the policy blocks. Many page caches have these optimizations too. Look at the console of the browser, as an anonymous visitor, after enabling each of them.

* Minification: with hashes, do not let a plugin minify inline scripts and styles: it changes them after the plugin computed their hashes, and the browser blocks them. For example, in Cache Enabler use "Minify HTML" without "including inline CSS and JavaScript". The minification of the HTML outside scripts and styles, and of external files, is not a problem; the check of the page cache finds the changed inline scripts and styles.
* Combined files: the combined CSS and JavaScript files (in LiteSpeed Cache also with the inline scripts and styles) have new names when their content changes, and have no integrity attribute: they are allowed by their host, so keep 'self' in script-src and style-src.
* CDN: an optimization that rewrites the addresses of scripts, styles and images to a CDN changes the sources of the page: capture the pages again, or add the host of the CDN to the base rules.
* Lazy loading: images with a placeholder as data: URL need data: in img-src.
* Delayed scripts: LiteSpeed Cache with "Load JS Deferred" set to "Delayed" changes the type of the scripts and loads them at the first interaction of the visitor: the delayed inline scripts run as blob: URLs, which the policy blocks, and the delayed external scripts lose their integrity attribute. Use "Deferred" (it only adds defer to the external scripts). Do not add blob: or 'strict-dynamic' to script-src to make it work: the loader of LiteSpeed Cache runs any delayed script found in the page, also an injected one. The page of the plugin warns when this option is set. Similar options of other plugins (for example "Delay JavaScript" of WP-Optimize, WP Rocket and FlyingPress) have not been tested.
* Contents added after the processing: WP-Optimize adds to the end of the page the contents of its filter wpo_cache_add_to_footer after the plugin processed it, so inline scripts or styles added there have no hash.

= Why can't the plugin compute the hashes of the files of my site? =

The plugin computes the hashes of the external scripts and styles by fetching them from the server, also the files of the site, and always verifies the certificate: the browser then trusts the hash of the file fetched. If the server does not trust the certificate of the site (self-signed, or issued by a private authority, as on many test sites), the files cannot be fetched and the log of the plugin shows an error as "cURL error 60". Install a certificate that the server trusts, or add the private authority to the certificates of the server.
Only on a local test site, you can disable the verification for the host of the site with a mu-plugin (the help of the option "Use Subresource Integrity" shows an example). Never do it on a site in production: without the verification, whoever is between the server and the address of the site (for example a proxy or a CDN in front of the site) can send a modified file, whose hash the plugin would then allow.

= Which versions of PHP and WordPress are supported? =

The 1.4 releases require PHP 7.4 and WordPress 5.9, as the previous ones. They are the last releases for PHP older than 8.3 and WordPress older than 6.4: the next release will require PHP 8.3 and WordPress 6.4.
WordPress.org offers only the latest release as an update. On a site that does not meet the new requirements, WordPress shows the new release as not compatible and does not install it, and the site receives no more updates of the plugin, security fixes included. If the site does not meet them, the page of the plugin shows a notice. Update PHP and WordPress to keep receiving the updates.

= Is there another way to implement a strict content security policy in WordPress? =

Not in my knowledge.

= Do you offer professional support for this plugin? =

No. But I do my best to offer free support on wordpress.org support forum in my spare time.

= Do you offer professional support for CSP? =

No.

== Screenshots ==

1. Plugin's tools tab in a multisite enviroment.
2. External scripts tab.
3. Inline scripts/styles tab.
4. List of CSP directives managed in Settings tab.
5. A database summary table at the bottom of tools tab.

== Changelog ==
= 1.4.0 =
* Fixed: saving the settings with "Use reports" disabled deleted the reporting endpoints and turned off report-uri, report-to, Report-To and Reporting-Endpoints (the disabled fields are not sent by the browser): their values are now kept until "Use reports" is enabled again
* Base rules of the admin area: each directive has a second field with sources added only in the admin area (option no-unsafe-inline-base-rule-admin), for example 'unsafe-eval' for wp.template in the media library, so that the public pages do not allow them. The table of the suggestions in the Base rules tab tells whether a source was seen in public pages, admin pages or both (recorded by the capture in the new column pages of the external resources, DB version 1.1; for the sources captured before, filled from the occurrences of scripts and stylesheets), and ticks the sources seen only in admin pages in the field of the admin area
* Added: the settings page shows the name of each option under its title, to find it in the database or in the support requests; the border of the boxes in the Tools tab uses the color of the admin color scheme
* New option normalize_tokens ("Normalize the tokens of inline scripts", enabled by default, also on update): the nonces of WordPress (10 hexadecimal characters, they change every 12 hours and at every login) and the times (9 or 10 digits) that are a whole string between quotes are replaced before comparing the inline scripts, styles and event handlers. A variant of a whitelisted script that differs only in these values is allowed even after a single capture (before, it was blocked when its nonce changed, until three variants were captured and clustered), it is not added to the database, and the capture records it as an occurrence of the row already recorded. Numbers in the code and parts of longer strings are never replaced. DB version 1.2: new column normalized_sha256, computed for the rows already recorded by the update, and again when the forms of the tokens change (filter no_unsafe_inline_normalized_tokens or a new version of the plugin)
* New option admin_nonces ("Use nonces in admin", enabled by default, also on update): in the admin area inline scripts and styles, external scripts and external styles use nonces, also when the public pages use hashes for a page cache. The admin area is never cached, and with nonces the many `<style>` elements added by the scripts of WordPress receive the nonce. The "Use hashes" button changes only the public pages
* Notice: the 1.4 releases are the last ones for PHP older than 8.3 and WordPress older than 6.4; the next release will require PHP 8.3 and WordPress 6.4. The page of the plugin shows a notice on the sites that do not meet these requirements
* Performance: the distance between Nilsimsa digests, used to classify the inline scripts, styles and event handlers not in the whitelist and to build the clusters, is computed on integers instead of hex strings. The classification is about five times faster; the results do not change
* Performance: when contents are whitelisted by classification and added to the database (option add_wl_by_cluster_to_db), each AI model is trained again and saved once at the end of the request, instead of twice for every content. The saved models do not change. The model file is written to a temporary file and then renamed, so a concurrent request never reads a partially written file
* Performance: during the capture the rows already in the database are looked up in memory, loaded once, instead of a query for every element, and the last-seen times of the elements are updated with one query at the end of the capture. The content of the database does not change
* Performance: on PHP-FPM and LiteSpeed the response is sent to the browser before the capture of the page and the other database writes (PHP 8.1 or later), so the time the visitor waits no longer depends on the capture (filter no_unsafe_inline_finish_request). The mu-plugin is updated with the plugin
* Performance: a content repeated in the page (inline script or style, event handler, style attribute) is hashed and classified once, and a content whitelisted by classification is added to the database once. The page and the policy do not change
* Performance: the whitelist of inline contents, event handlers and external resources is looked up through indexes built in memory once per request (by hash, by cluster and by URL), instead of scanning all the rows for every content. The page and the policy do not change
* Performance: while the page is manipulated only the hash of the algorithm in use (inline_scripts_mode) is calculated for each content, instead of all three. The page and the policy do not change
* Performance: the output is recognized as HTML by looking for its first tag, instead of removing all the tags of the page twice for every request. The result does not change
* Performance: the classification of the contents not whitelisted by hash computes the distances from the samples of the model in a single loop and lets the k-NN classifier decide only on the nearest ones. The predicted cluster does not change
* Performance: the occurrences table (the pages where each inline content, event handler and external resource was seen) is indexed by a SHA-256 hash of the page URL and by item, so the lookups for a page and for an item no longer scan the whole table. Database version 1.1: the table is updated, and the hashes of the existing rows are calculated, the first time an administration page is loaded after the update of the plugin
* Changed: the URLs of the pages are compared exactly, also in the letter case (/Page and /page are two pages), and URLs longer than 255 characters are now recorded in the occurrences table
* Fixed: pruning the database (Tools) never deleted the occurrences not seen for more than 180 days, because their last-seen date was compared with a Unix timestamp. The first pruning after the update deletes all the old occurrences accumulated until then. The report of the pruning tells apart no occurrence found and a database error
* Changed: the page URLs recorded in the occurrences are normalized: scheme and host in lowercase, without the default port, the fragment and the tracking parameters (utm_*, fbclid, gclid, msclkid and others), so that visits from campaigns and social networks are recorded as the same page. The list of parameters can be changed with the filter no_unsafe_inline_tracking_params, the resulting URL with the filter no_unsafe_inline_page_url. The occurrences already recorded do not change
* Added: the Software version table (Tools, support box) shows the DB version of the plugin tables, checked against the version expected by the plugin and against the structure of the tables (missing tables, columns or indexes, occurrences without the hash of the page URL). The new DB version is registered only if the update of the tables succeeded: otherwise the error is logged, the plugin keeps using the tables as before and tries the update again after 10 minutes
* Fixed: the relative URLs of the external resources are resolved as browsers do: against the URL in <base href>, if the page has one, otherwise against the URL of the request. Until now they were resolved against the home URL plus the path of the request without its trailing slash, so js/a.js in /blog/post/ was recorded as /blog/js/a.js, and <base href> was ignored. Resources with a relative path (not starting with / or with a scheme) already in the database with the wrong URL are captured again with the right one and have to be allowed again. The base URL can be changed with the filter no_unsafe_inline_base_url
* Changed: the script that replaces the whitelisted event handlers runs them as the browsers run the attributes. The handler is assigned to the event handler property of the element (el.onclick), so it receives the event in event, returning false cancels the event and this.onload = null removes it; names are looked up on the element, on its form and on the document (value is this.value, as in the attribute); the window events written on <body> or <frameset> (onload, onresize, onbeforeunload, onhashchange…) are attached to window. Elements are found through a data-nunil-evh attribute with a random token for each page, instead of their id: no id is added to the elements, and a duplicated id no longer attaches the handler to another element
* Fixed: load and error handlers of stylesheets, preloads, images and scripts did not run when the event happened before the end of the page, e.g. the common <link rel="preload" as="style" onload="this.rel='stylesheet'"> left the stylesheet not applied. A small script at the start of <head> records these events, and the handlers run at once
* Fixed: onerror was read twice from the same element (it is both a window and a media event)
* Fixed: many event handler attributes were neither captured nor allowed, so the policy blocked them without listing them in the administration: onmouseenter, onmouseleave, onauxclick, onbeforeinput, onbeforetoggle, oncancel, onclose, onscrollend, the pointer events (onpointerdown…), the touch events (ontouchstart…), the CSS animation and transition events (onanimationend, ontransitionend…), onselectstart, onfullscreenchange and other window events (onunhandledrejection…). The list can be changed with the filter no_unsafe_inline_event_attributes
* Performance: the elements with event handlers are found with one XPath condition (an attribute whose name starts with on) instead of one condition for each event attribute (~0.5 ms instead of ~10 ms on a page of 1 300 elements, twice per request when capturing)
* Changed: whitelisted style attributes are still moved to the internal stylesheet, where they apply from the first rendering, and then the injected script sets them back as inline styles of the elements through CSSOM (allowed by the policy). They win over id selectors and !important rules of the theme, keep their own !important, and scripts can read and change them (el.style.display). Elements with the same style share one class and one rule (data-nunil-ils attribute with a random token for each page). The stylesheet escapes </ so that a style cannot close it
* Fixed: with PHP 8.4 (Dom\HTMLDocument parser) the style attributes of SVG and MathML elements (e.g. <svg style="fill: none"> in the icons of the WordPress administration) were neither captured nor allowed, and <style>, <script> and external resources inside <svg> were captured but not allowed: the queries looked only in the HTML namespace. The other parsers were not affected
* Changed: with add_wl_by_cluster_to_db enabled, a content whitelisted by classification also counts at once for the next elements of the same page (it is added to the classifier and to the rows used in the page), instead of only from the next request: a chain of variants, each within the radius of the previous one, is whitelisted at the first visit. The help of the option describes the risk
* Removed: no-unsafe-inline-mutation-observer.js, no longer needed: the elements keep no nunil-fly- class once the injected script has run. Its row in the external resources is deleted when the plugin is updated
* Fixed: the global settings saved in the option no-unsafe-inline-global-settings replaced all the defaults, so an option with only some settings left the others unset (and unknown keys became dynamic properties, deprecated in PHP 8.2). Now each setting missing or not valid (not a non-negative integer) in the option takes its default, also inside expire_secs, and unknown keys are ignored
* Fixed: with the option fix_setattribute_style, no-unsafe-inline-fix-style.js stopped with a TypeError when no <style> element came before it in the page: appendChild(), insertBefore() and the HTML setters were not replaced, and the styles added by scripts were blocked by the policy. The nonce of the styles is now taken from the first <style> or <link> with a nonce or, if there is none, from the scripts (the plugin uses the same nonce of the page for both)
* Fixed: with the option fix_setattribute_style, setAttribute('style', …) applied nothing (the declarations were split wrongly). The value is now set through CSSOM (style.cssText), which the policy allows, and it replaces the inline style as setAttribute() does
* Fixed: with the option fix_setattribute_style, the style attributes that the jQuery htmlPrefilter of the plugin moves out of the inserted HTML were never applied, and in HTML set with innerHTML they were renamed again (data-data-style-…). The prefilter now writes them as data-nunil-style (until 1.3.x data-style, an attribute that themes and plugins may use for other purposes), applied as inline styles when the elements are inserted with appendChild(), insertBefore() or the HTML setters
* Fixed: with the option fix_setattribute_style, <style>, <script> and <link> without attributes, inserted with innerHTML, outerHTML, insertAdjacentHTML() or document.write(), did not receive the nonce
* Fixed: with the option fix_setattribute_style and SRI for scripts or stylesheets, every <script> and stylesheet <link> inserted with innerHTML, outerHTML, insertAdjacentHTML() or document.write() was replaced by the text [object Promise]. No integrity attribute is added to the scripts and stylesheets added by other scripts: the one set to the elements inserted with appendChild() and insertBefore() was the hash of the file downloaded a second time by the page, set after the insertion, when the browser had already requested the file, so it had no effect
* Security: the inline contents found by the CSP violation reports (tag v-capt), which anyone can send while the capture is enabled, are no longer used to train the classifiers or grouped in clusters until they are whitelisted, and they are whitelisted one by one: many reports near a whitelisted cluster could block its new variants, and whitelisting one of them whitelisted the others in its cluster. On update, the report rows not whitelisted leave their clusters and the classifiers are trained again (only if some rows changed: a development version updated to the release does not train them again)
* The limit of the requests with CSP violation reports accepted from each client in a minute, while capturing, is now an option (violation_reports_per_minute, in the violations report options; default 300, 0 disables it), also added on update. The filter no_unsafe_inline_violation_reports_per_minute receives the value of the option
* Security: the limit of the CSP violation reports counts IPv6 addresses by their /64 network: before, a client with a /64 could send each request from a different address and so avoid the limit. IPv4 addresses mapped in IPv6 are counted as IPv4
* The support box (Tools tab) and the system information for issue reports show the HTML parser in use, with the version of its library and why it has been chosen (it depends on the versions of PHP and libxml)
* The page of the plugin warns when nonces are used and a page cache is found (known cache plugins, the advanced-cache.php drop-in, WP Engine, Kinsta, Pantheon): a cached page keeps the nonces of another response. New filter no_unsafe_inline_page_caches and a FAQ about page caches
* With a page cache and without nonces, the policy is also put in the page with <meta http-equiv>, so that it is cached with the page: many caches serve the cached pages without the headers sent by WordPress. New filter no_unsafe_inline_csp_meta_for_page_cache
* Check of the page cache (button in the Tools tab and test of Site Health): three anonymous requests of the home page show whether the pages served by a page cache, a proxy or a CDN lose the policy or repeat the nonce, or, with hashes, serve inline scripts and styles changed after the plugin computed their hashes (for example minified by the cache); a failed check is shown in the page of the plugin. New filter no_unsafe_inline_page_cache_check_url
* Fixed: W3 Total Cache stored the page before the plugin processed it (its output buffer is flushed by the mu-plugin before the processing), so the cached pages reached the visitors without policy, integrity attributes and conversion of the inline styles and event handlers. The page is now processed on the filter w3tc_processed_content, just before the cache stores it, and only once in a request. New filter no_unsafe_inline_processing_hooks for other caches. The mu-plugin is updated: it is copied again when it differs from the one of the plugin, also without a change of version
* Fixed: Hummingbird stored the page before the plugin processed it, like W3 Total Cache. The page is now processed on its filter wphb_cache_content; the visitor who generates the page receives the processed page too, although Hummingbird returns its original buffer
* Fixed: WP Fastest Cache stored the page before the plugin processed it, like W3 Total Cache. The page is now processed on its filter wpfc_buffer_callback_filter when it is applied just before storing the page, after the optimizations of WP Fastest Cache; not when it is applied before them or to the minified files
* Fixed: WP-Optimize stored the page before the plugin processed it, like W3 Total Cache. The page is now processed on its filter wpo_pre_cache_buffer, applied only to the pages that WP-Optimize stores, after its optimizations
* Fixed: WP Super Cache stored the page before the plugin processed it: it opens its output buffer in wp_cache_postload(), after the one of the mu-plugin, also without Late init. The page is now processed on its filter wpsupercache_buffer, applied just before writing the cache files
* The notice about nonces and page caches has a "Use hashes" button, which sets hashes for inline scripts and styles and for external scripts (with Subresource Integrity) and allows external styles by their host; it explains what changes and lists the whitelisted external scripts without a hash, which hashes would block (with a confirmation before the change). The notice also appears when the check of the page cache finds a cache that the plugin cannot detect. The External scripts tab marks the missing hashes
* Security: the bulk actions of the whitelist tables (whitelist, blacklist, delete, hash, rehash) ran without verifying the nonce when the action was in the URL, so a form on another site could change the whitelist of an administrator who visited it (CSRF); now they need the nonce of the form
* Security: an external resource whitelisted for a directive (img-src, connect-src, form-action…) gave the nonce and the integrity to a script or a stylesheet with the same URL; now a resource is checked only with the whitelist of the directive of its tag
* Security: in hash mode, the values of an integrity attribute already in the page went in the policy as they were, so an injected element could allow any script with that integrity, from any host; now only the values that are hashes stored for the whitelisted resource go in the policy
* Security: the bulk actions Hash and Rehash of the external resources wrote the whitelist inherited by a row (same hashes of a whitelisted row of the same directive) also on the next selected rows, with a different content: a file never whitelisted could be whitelisted
* Fixed: in the bulk actions Hash and Rehash, the first resource that could not be fetched stopped the next ones, without any message. Now every selected row is processed, and a notice above the table says how many resources have been hashed, how many skipped (their hashes are not used) and which could not be fetched, with the reason
* Fixed: with the option fix_setattribute_style, the <style> and <link> elements, the style attributes and the scripts inserted with append(), prepend(), before(), after(), replaceWith(), replaceChildren(), replaceChild() or insertAdjacentElement() were not handled as with appendChild() and insertBefore() (the styles were blocked or not applied; a style attribute of an element first added to a detached element was lost). Also the emulation of 'strict-dynamic' handles these methods
* Changed: with the option fix_setattribute_style, no-unsafe-inline-fix-style.js no longer gives the nonce to the <script> added by other scripts, with or without 'strict-dynamic' (until 1.3.x it emulated 'strict-dynamic' in every browser, also when it was not chosen). New options: "Emulate strict-dynamic in the browsers that do not support it" (emulate_strict-dynamic, only with 'strict-dynamic' and nonces: no-unsafe-inline-strict-dynamic.js gives the nonce to the scripts added with appendChild() and insertBefore() for the browsers that support only CSP2) and "Allow the scripts written with document.write() and in the documents created by scripts" (nonce_document_write). 'strict-dynamic' is enabled by default on the new installations. On update the two options are enabled where they keep the behaviour of the site (with fix_setattribute_style and nonces for the scripts; the emulation only with 'strict-dynamic'); without 'strict-dynamic', the scripts added with appendChild() no longer receive the nonce, and a notice in the page of the plugin explains what to do
* New: in hash mode without 'strict-dynamic', the external scripts added by other scripts are allowed by their hash: no-unsafe-inline-fix-style.js sets their integrity attribute before they are added, from the whitelisted scripts with tag v-capt (found by the violation reports) reported in the page, and their hashes go in script-src. Their hashes are calculated by the Hash/Rehash actions, never when a report arrives; the table now shows them
* Fixed: when the CSP header was too long, img-src was reduced to * alone, which does not allow the images data: and blob: (for example the check mark of the checkboxes of the WordPress administration) allowed by the base rule. Now img-src is reduced to * and the scheme sources it had (data:, blob:…); a directive with 'none' is no longer reduced to *
* Fixed: with the inline styles allowed by hash, the <style> elements added by scripts were blocked (they cannot receive the nonce, and their hash is not in the policy). With the option fix_setattribute_style they are now inserted empty and their rules are added through CSSOM, and the hash of the empty <style> is added to style-src (this also stops the reports of the empty <style> elements of the page)
* Fixed: when the same URL had a whitelisted row captured in the pages and one added by the violation reports (tag v-capt, without hashes), the external resource could use the row of the reports, depending on the order of the rows in the database: the script got no integrity attribute and, in hash mode, its hashes were not in the policy. The row captured in the pages, and the row with hashes, are now preferred
* Fixed: with PHP 8.5 every save and load of a model raised deprecations of Rubix ML (ReflectionProperty::setAccessible()): with the errors on screen they ended in the pages and broke the answer of "Test classifier". The models are written and read by the plugin in the same RBX format (the saved models stay valid)
* Changed: the Tools tab no longer asks WordPress.org for the latest version of the plugin at every view: the answer is kept for 12 hours (a failed request for an hour)
* Fixed: "Test classifier" tested the inline styles without the style attributes (the samples were chosen by tag, the models are trained by directive); now it tests the same samples the models are trained on, and says that the accuracy is measured on the training set. The messages of the actions of the Tools tab are shown only to the administrator who ran them. The first change of a table no longer marks every table as modified (all the models were trained again)
* Fixed: the tables of the inline scripts and of the event handlers gave PHP deprecations (PHP 8.1 and later) for the rows without occurrences (from the violation reports, or after 180 days); the Logs tab had no inline help
* Fixed: Hash and Rehash of the external resources gave the whitelist of any row with the same content, also of another directive (a whitelisted stylesheet or image with the same content whitelisted a script), or none, depending on the order of the database; now only a whitelisted row of the same directive gives its whitelist (e.g. to a new ?ver= of a whitelisted file). The bulk actions hashed also the rows whose hashes are not used (images, rows from the violation reports), which the table showed without hashes; now they are skipped, as by the single actions
* Fixed: with PHP 8.4 the content of the <template> elements was not seen: the <style> and <script> elements of the declarative shadow roots (<template shadowrootmode="open">) and of the templates cloned by scripts were neither captured nor given the nonce or the hash, and the policy blocked them. The style and event handler attributes inside a template are no longer moved with any HTML parser (the moved attributes were lost: the injected stylesheet and script do not reach a shadow root, nor a template cloned later): they are left in place, and the policy blocks them
* Fixed: no-unsafe-inline-fix-style.js (option fix_setattribute_style) did not handle the shadow roots of the web components: the <style>, <link> and style attributes inserted at the top of a shadow root (shadow.innerHTML = "<style>…</style>…", appendChild(), insertBefore(), append(), prepend(), replaceChildren(), setHTMLUnsafe()) were blocked, and the style attributes set with innerHTML inside an element of a shadow root were not applied. setHTMLUnsafe() of the elements is handled too, also the styles of the open declarative shadow roots in its HTML (<template shadowrootmode="open">, nested too; the closed ones are not reachable by scripts)
* Fixed: no-unsafe-inline-fix-style.js (option fix_setattribute_style) prepared an empty iframe only when a script read its contentWindow or contentDocument: the styles added inside an iframe reached through window.frames or by name were blocked. The empty iframes are now prepared also when they are inserted in the document (appendChild(), insertBefore(), append(), innerHTML, insertAdjacentHTML(), outerHTML, setHTMLUnsafe()…) or are in the HTML of the page
* Security: the endpoint of the violation reports, which is public, wrote document-uri, line-number and column-number of a report of a blocked inline script in the log as they were, during the capture and with a log level of warning or lower, and the Logs tab printed the messages without escaping: anyone could store HTML and scripts run in the Logs tab by an administrator. The values are now escaped (numbers kept only as numbers) and the Logs tab prints only a few formatting tags of the messages
* Fixed: the report of the clustering and a message of the log contained values of the captured rows (tag name, directive, event attribute, database error) without escaping
* Fixed: with PHP older than 8.4 and libxml 2.14 (HTML parser masterminds/html5) the non-ASCII characters in the page were written as named entities, also inside <script> and <style>, where browsers do not decode them: the code sent was not the captured one ("città" became "citt&agrave;"), and its hash did not match the whitelisted one, so the policy blocked it. The page is now written in UTF-8 (when the charset of the site is UTF-8)
* Security: no-unsafe-inline-fix-style.js applies through the CSSOM the attributes data-nunil-style, data-style-nunil-*, data-nunil-css and data-nunil-blob-css that it writes in the HTML inserted by scripts, and looks for them also in the elements already in the page: injected in the HTML of a page, they set inline styles not allowed by style-src. The plugin now removes them from the pages (with a warning in the log)
* Fixed: whitelist by cluster: a content near a small whitelisted cluster was rejected when a large cluster farther away had more samples among its k nearest neighbours (the far samples outweighed the near ones, then the radius check rejected the label). Only the samples within the radius of the clusters (dbscan_epsilon) vote now. Seen in the block editor with the script of the meta boxes, near the 4 captured variants and outvoted by the many variants of another short script. With add_wl_by_cluster_to_db, a content allowed only by a content learned in the same page is allowed but not learned: a chain of variants advances by one link in a page
* Fixed: in hash mode the <style> elements inside a document fragment inserted by a script (jQuery append() and html() insert a fragment) were inserted empty and their rules never applied. The Rehash of no-unsafe-inline-fix-style.js is needed on the sites that use SRI and were already on 1.4.0-dev
* Fixed: "upgrade-insecure-requests" was enabled on activation also on the sites served with http, where the browser then requested every resource with https and none loaded: now it is enabled on activation only if the home URL starts with https. The existing settings are not changed
* Fixed: the rows of the files of the plugin added in 1.4.0 (no-unsafe-inline-strict-dynamic.js) were not renewed by the updates (new version and hashes, whitelist kept) nor deleted with the old versions: the file was blocked again after every update. On the update from 1.3.x, when emulate_strict-dynamic is enabled and no-unsafe-inline-fix-style.js is whitelisted, the new file is added, hashed and whitelisted with the same trust as the other files of the plugin
* Fixed: the sources suggested in Base rules lost the port of the resources: http://localhost:8080/a.js was suggested as http://localhost (in CSP a source without port allows only the default port of the scheme, so it allowed nothing), and https://cdn.example.com:8443 as https://cdn.example.com. The port is now kept when it is not the default one, in every mode of "External host mode". The resources of the site are also recognized as 'self' when the home URL has a port or a path (WordPress in a subfolder)
* Fixed: with masterminds/html5 (PHP older than 8.4) the check against mutation XSS treated as divergent a javascript: URL with spaces (written percent-encoded by libxml): pages with <math> and, for example, <a href="javascript: void(0)"> were sent without nonces
* Fixed: no-unsafe-inline-fix-style.js stopped with a TypeError when document.currentScript was null (the file run as a module, through eval() by tools that delay or combine the scripts, or in a shadow root): no inline style set by the scripts was applied
* Security: with PHP older than 8.4 the HTML is always parsed with masterminds/html5; ivopetkov/html5-dom-document-php (used with libxml 2.13.9 or earlier) has been removed. It parsed with the HTML 4 parser of libxml, which builds a different tree from the browsers (CDATA sections in <svg> and <math>, <xmp>, <title> and <style> closed by other tags): when the page was written again, markup that the browsers read as text could become active elements (mutation XSS), and the HTML of the page could be changed (closing tags written as text after a "<script" inside an attribute). The output of the pages changes on these sites: the policy and the whitelist are not affected
* Security: the page written again by the plugin could contain active content that the browsers see as text in the page generated by WordPress (mutation XSS): with Dom\HTMLDocument (PHP 8.4) <math><mtext><table><mglyph><style><img onerror> became an active image, with masterminds/html5 the CDATA sections of <svg> and <math> were written as they were. Such content, inert without the plugin, ran with the test policy (report-only) and, with the protection, was blocked only if its handler was not whitelisted. The CDATA sections are now written as text, and on the pages with <math> the active content of the output is compared with the page generated by WordPress: if they differ, the content that differs is removed from the page written by the plugin (if it cannot be removed, the page is sent as it came, without nonces) and the error is logged (filter no_unsafe_inline_check_output). The srcdoc documents of the iframes with <math> are checked in the same way. The help of the test policy now says that a report-only policy blocks nothing
* Fixed: with HTML5DOMDocument (libxml 2.13.9 or earlier, PHP < 8.4, no longer used) the character references in the event handler and style attributes were decoded with the default flags of html_entity_decode(): until PHP 8.0 &#039;, written by esc_attr() for a single quote, stayed in the value (with every PHP version &apos;), so the handlers and styles with quotes were captured and hashed with the reference and moved with it in their code, a syntax error in the injected script
* Fixed: the documents of the srcdoc attributes of the iframes were not processed: their <script>, <style>, event handlers and style attributes were blocked, also when whitelisted (the injected script and stylesheet do not reach them). Their contents are now captured as those of the page; the whitelisted <script> and <style> get the nonce or the hash, the whitelisted event handlers and style attributes stay in place and are allowed by their hashes, with 'unsafe-hashes' in script-src and style-src
* Fixed: the option use_unsafe-hashes added 'unsafe-hashes' to script-src and style-src without any hash, and the event handlers and style attributes were not captured: the policy blocked all of them. With the option the whitelisted event handlers and style attributes now stay in place and are allowed by their hashes; the others are blocked. The option is still not recommended: the policy grows with every different value and a whitelisted handler can be reused by injected HTML. Its label and help explain when to enable it
* The event handler and style attributes inside the <template> elements (declarative shadow roots, templates cloned by scripts) are now captured and, when whitelisted, allowed by their hashes with 'unsafe-hashes': the injected script and stylesheet do not reach them, and the policy blocked them
* Fixed: 'strict-dynamic' is added only to script-src, no longer to default-src. There it acted only with the directive script-src disabled, where the plugin puts no nonce or hash: every script was blocked, also those of the site ('self' is ignored with 'strict-dynamic')
* Changed: added to the sources that do not support Subresource Integrity: Google Tag Manager and gtag.js, Google Analytics (analytics.js), reCAPTCHA (www.google.com/recaptcha/ and www.recaptcha.net/recaptcha/), the Google Maps JavaScript API, Stripe.js, the PayPal JavaScript SDK, Font Awesome Kits and Adobe Fonts. Their files change at the same address (and some are served without CORS, so any integrity attribute blocks them): their scripts and style sheets get no integrity attribute, and in nonce mode they receive the nonce
* Changed: the list of the sources that do not support Subresource Integrity (filter no_unsafe_inline_not_sri_sources) is compared with the host of the address: before, an entry found anywhere in the address (path, query) removed the integrity attribute of a whitelisted resource, and an address with capital letters was not recognized
* Changed: the hash of the empty string is in style-src whenever the plugin puts a nonce or a hash there (before only with the inline styles by hash and fix_setattribute_style): an empty <style> applies nothing, and the empty <style> elements of the pages (for example the one of the Customizer) are no longer reported
* Added: when the base rules are saved, a warning lists the sources that have no effect in their directive (for example a hash in font-src, 'unsafe-eval' in style-src, 'none' with other sources)
* Fixed: with the option fix_setattribute_style, the empty iframes whose HTML is written by scripts with document.write(), as the editor of the classic editor (TinyMCE), inherit the policy of the page but not the methods replaced by no-unsafe-inline-fix-style.js: their <style> were blocked. The script is now installed in such an iframe at its first open() or write(), or at once if the iframe has neither src nor srcdoc (iframes filled with the methods of the DOM)
* Changed: while capturing, the reports go to the internal endpoint with report-uri only (no report-to, Report-To and Reporting-Endpoints). The documents created by scripts as blob: URLs, as the canvas and the block previews of the block editor, inherit the policy but not the Reporting-Endpoints header, and the browsers ignore report-uri when report-to is present: their violations were never reported. The reports with a whole blob: URL of the site as document are accepted too
* Fixed: with the option fix_setattribute_style, the HTML documents created by scripts as blob: URLs, which inherit the policy of the page, were not handled: in the canvas of the block editor (an iframe whose HTML is built by the editor) the <style> of its HTML and the <style> added later by the components of WordPress and by React were blocked, as the scripts of the themes and plugins for the editor. Now their <style> and <link> receive the nonce (with the inline styles by hash their <style> are applied through the CSSOM), their style attributes are applied through the CSSOM, a copy of no-unsafe-inline-fix-style.js runs in them, and their <script> receive the nonce with the option nonce_document_write
* Fixed: inline scripts and event handlers longer than 65,535 bytes (for example some inline scripts of the block editor, with preloaded data or translations) were not inserted in the database, without any message, so they could not be whitelisted and the policy always blocked them. The script column of the tables of the inline scripts and of the event handlers is now a LONGTEXT (DB version 1.1); a script that cannot be inserted is logged as an error. The tables of the administration show the first 20,000 characters of a longer script
* Fixed: on networks with more than 100 sites, the network activation and deactivation handled only the first 100 sites (and the mu-plugin could be removed while a later site still used the plugin). Creating a site from the front end (wp-signup.php) with the plugin network active gave a fatal error. The network deactivation now honors "remove tables" and "remove options" of each site where the plugin is not active
* Fixed: when the mu-plugin could not be installed, the activation went on without it (only a line in the log); now it stops with the error
* Fixed: uninstalling the plugin left its main options (no-unsafe-inline, -tools, -base-rule, -global-settings, -dbtables-mtime), the logs table, the transients and the models in uploads/no-unsafe-inline; now everything is removed. The deactivation with "remove options" and "remove tables" removes the same data (also the notices dismissed by the users and the models)
* Fixed: after the update of a plugin, a theme or WordPress, the URLs of the external resources were updated replacing the old version everywhere in the URL (ver=11.2 became ver=11.3 with 1.2 → 1.3); now only the ver parameter changes. The resources were searched with the slug anywhere in the URL ("fo" found the files of "foo", a single-file plugin all of them): now in the folder of the plugin or theme. With a WordPress update the URLs were never updated (the new version was read from the global variable, still the old one during the update). A file that cannot be downloaded after the update is deleted only if the server answers 404 or 410; otherwise it is kept without the hashes of the old file (before, the old hashes blocked the new file, and the resources without hashes were checked at the old URL and deleted after a network error). No PHP warnings with WordPress before 6.3
* Fixed: the maintenance of the database marked the occurrences as modified only after deletions in the last table, and the external scripts also without deletions
* Fixed: pruning the external resources treated the same URL in two directives (e.g. a script and a preload) as a duplicate and deleted one of them, also if it was whitelisted; now each directive and tag is pruned on its own, and of two identical rows the whitelisted one is kept. The occurrences of a duplicate were deleted and those of the row kept were moved to the deleted ID; now they all go to the row kept
* Fixed: deleting, unclustering or whitelisting more rows of the same cluster gave PHP warnings (and, deleting, an SQL error) from the second row on
* Fixed: every view of the tab of the external resources marked the inline scripts as modified, and every view of the tab of the event handlers the event handlers, so their models were trained again at the next request; the inline scripts were never marked after a change in their tab. Now a table is marked only when an action changed its rows
* Fixed: the summary tables of the Tools tab put the values of the database (tag names, directives, clusters) in the page without escaping them; a tag name of a captured page can contain < and "
* Fixed: the actions of the Tools tab answered a nonce not valid with status 200 (now 403, and the button is enabled again with a message); without JavaScript they sent back to the referer as it was, with status 200 (now a safe redirect)
* Fixed: the reporting endpoints accepted ftp:// on localhost, and refused http://[::1], http://*.localhost and http://127.0.0.0/8, that browsers consider potentially trustworthy
* Fixed: sanitizing a partial input of the settings (another plugin, WP-CLI) gave PHP warnings and reset the radio options to their defaults; now they keep the saved value. The tools accept "1" as a string; a max_age or a maximum header size not valid now gives a message
* Fixed: the base rules and trusted-types accepted ; and , that go as they are in the policy ("'self'; object-src *" added a directive, a comma splits the policy in two); now these sources are removed when saving, with a message. The base rules and the URLs of the reporting endpoints lost the percent-encoded octets (https://example.org/a%20b became /ab)
* Fixed: the group name and the names of the reporting endpoints were not checked, but a name that is not valid makes the whole Reporting-Endpoints header not valid; now they are made valid (lower case, only a-z 0-9 _ - . *) and duplicated names get a suffix, with a message. Endpoint URLs with ; or , are not saved
* Fixed: with add_wl_by_cluster_to_db ("Add auto-authorized scripts in db."), the style attributes whitelisted by cluster were not added to the database (scripts, styles and event handlers were)
* Fixed: a whitelisted external resource without stored hashes got an empty integrity attribute (and, in hash mode, an empty source could go in the policy); in hash mode the hashes of the external scripts went in the policy also when the script did not get the integrity attribute (Subresource Integrity disabled, or an API that does not support it), where they have no effect
* Fixed: with 'strict-dynamic' enabled, a base rule 'none' of script-src or default-src got 'strict-dynamic' and the nonces and hashes of the whitelist, so browsers ignored 'none' and ran the whitelisted scripts; now nothing is added to a base rule 'none'
* Fixed: with more than one reporting endpoint and the Reporting-Endpoints header, the report-to directive named the group, that was the name of no endpoint, so the browsers that use Reporting-Endpoints sent no report. Now the group name is added in Reporting-Endpoints for the first endpoint, as written in the help; the help says that only this endpoint receives these reports
* Fixed: a space at the beginning of the Reporting-Endpoints header and before the semicolon of report-uri
* Fixed: in the CSP violation reports, the resources that browsers report with the scheme only (blob, data) were recorded as addresses of the site (https://example.org/blob), so blob: and data: were never suggested in the base rules; now they are recorded as blob: and data:
* Fixed: the external scripts and styles added by the scripts of the page were not recorded from the CSP violation reports while capturing; now they are recorded (not whitelisted) under script-src and style-src, and suggested in the base rules. Also the reports for media-src, object-src and base-uri are recorded
* New filter no_unsafe_inline_violation_report_client: the address of the client counted by the limit of the CSP violation reports, for sites behind a reverse proxy or a CDN that cannot set REMOTE_ADDR in the web server, or to count IPv6 addresses per a network wider than /64 (example in the description of the filter). Forwarded headers are still never read by the plugin
* Fixed: the hashes of an external script or style were computed also when the server answered with an error page (404, 403, a login page): the integrity attribute did not match the file and the browser blocked it. Only a response with status 200 is used; the other ones are logged as files that cannot be fetched, with the status
* The error of a file that cannot be fetched to compute its hashes shows the error of the request and, when the server does not trust the certificate of the site, what to do (FAQ and help of the option "Use Subresource Integrity"). The verification of the certificate is never disabled, also for the files of the site
* Documentation: the page caches and optimization plugins tested with this version, their known problems and the options to avoid with hashes (FAQ)
* The page of the plugin warns when an optimization plugin delays the scripts in a way that the policy blocks: LiteSpeed Cache with "Load JS Deferred" set to "Delayed" runs the delayed inline scripts as blob: URLs. New filter no_unsafe_inline_script_delayers
* The notices about page caches can be dismissed: each user dismisses them for the situation they show, and they appear again when it changes (another cache, other modes, a new check of the page cache that finds a problem)
* The prefetch-src directive is no longer emitted: it has been removed from CSP3 (Chrome reports it as unrecognized), and browsers allow a prefetch if any fetch directive allows its URL. Its option and base rule are removed on update; the sources already captured under prefetch-src stay in the database, without effect. `<link rel="prefetch">` without "as" and `<link rel="prerender">` are now captured under connect-src (with "as" they are captured under the directive of their type, as before)
* Fixed: with the option fix_setattribute_style, the `<style>`, inline `<script>` and `<link>` added by scripts did not receive the nonce if one `<style>` (or inline script) of the page had no nonce when no-unsafe-inline-fix-style.js ran, for example a content not yet whitelisted during the capture, or if any `<link>` had no nonce, as rel="canonical" or rel="preconnect". The modes of the policy are now written by the plugin on the `<script>` of no-unsafe-inline-fix-style.js (data-nunil-inline, data-nunil-style-src, data-nunil-script-src)
* Tests: browser tests of the injected scripts (make browser-test, Playwright with Chromium)
* Development: Grunt removed (npm audit warnings in its dependencies); npm run build, npm run watch and npm run i18n minify the JavaScript and CSS files and make the .pot file with the same libraries

= 1.3.1 =
* Fixed the CSP not being applied when PHP output_buffering is off
* Fixed the plugin's own scripts and styles being removed from the whitelist after an update made without the WordPress updater (zip upload, file copy)
* Fixed an SQL injection in the level and date filters of the logs table (reachable only from the plugin's admin page), and the logs search
* All admin AJAX actions now require the manage_options capability
* Removed jQuery UI from the admin page, replaced by native HTML elements: this fixes the missing jQuery UI stylesheet on WordPress versions that ship jQuery UI 1.14
* Fixed duplicate requests to update the database summary while capturing
* Fixed the handling of empty CSP violation reports
* The public endpoint that receives CSP violation reports while capturing now accepts only reports sent by browsers from pages of the site, with a limit of 300 requests a minute for each IP address (filter no_unsafe_inline_violation_reports_per_minute)
* Values shown in the admin lists are now escaped
* Security: a script, style or event handler not in the database is authorized by classification only if it is near (within the DBSCAN radius) to a script of the whitelisted cluster; before, the classifier authorized also contents unrelated to every cluster
* The option "Add auto-authorized scripts in db" (add_wl_by_cluster_to_db) is now disabled by default on new installations; existing settings are not changed. Scripts added to the database by this option are recorded in the logs
* When the CSP is too long for the response header, a report-only policy (test policy) is no longer turned into an enforced policy via `<meta http-equiv>`: it is not sent, and a warning is logged. The `<meta>` of an enforced policy is now inserted at the beginning of `<head>` (after `<meta charset>`), so that it applies to the whole page, and its content is escaped
* Fixed the removal of the random parameters (rand, random) from the URLs of external resources: only "random" was removed
* Fixed an external script or stylesheet that is not whitelisted getting the integrity attribute of another resource, which made the browser block it
* When hashes are used for external scripts (script-src_mode = hash), Subresource Integrity for scripts is enabled automatically: browsers allow an external script by hash only if it has an integrity attribute
* Security: with external_host_mode = domain, the domain of a host is now found with the Public Suffix List: before, the last two labels of the host were used, so a resource on sub.example.co.uk suggested *.co.uk (every site under co.uk) and one on someone.github.io suggested *.github.io. IP addresses, hosts without dots and public suffixes are suggested without wildcard, and the domain itself is suggested together with its subdomains (example.org and *.example.org). New filter no_unsafe_inline_public_suffix_list to add suffixes
* Security: in the script that replaces the event handlers, element ids and event names are now escaped, and the code of the handlers can no longer close the `<script>` element
* Fixed the capture of prefetch-src: the URL was read from the src attribute of `<link rel="prefetch|prerender">`, that has none, instead of href
* The rel attribute of `<link>` is now matched by keyword and without regard to case, as browsers do: `<link rel="shortcut icon">` (img-src) and `<link rel="alternate stylesheet">` (style-src) are now captured
* New captured tags: `<link rel="modulepreload">` for script-src (WordPress 6.5+ uses it for script modules), `<link rel="preload" as="fetch">` for connect-src and `<input type="image">` for img-src
* A tag is now captured once for each directive that uses it: before, a tag captured for a directive was skipped by the others. So `<iframe>` and `<frame>` are now captured for child-src too (they were captured only for frame-src), and the new captured attribute poster of `<video>` (img-src) is captured also when the video has a source
* Fixed the capture of the ping attribute (connect-src): it is a list of URLs separated by spaces, that was stored as a single source. Each URL is now captured and checked on its own. The ping attribute of `<area>` is now captured too
* New captured tags for the form-action directive (`<form action>`, `<button formaction>`, `<input formaction>`) and for the base-uri directive (`<base href>`): before, the sources of these directives were found only by the CSP violation reports (form-action) or not found (base-uri)
* javascript: URLs are no longer captured as sources: they run inline code, that is governed by script-src
* `<script>` data blocks (a type that is not JavaScript, module, importmap or speculationrules, e.g. application/ld+json or text/template) are no longer captured nor get a nonce or hash: browsers do not run them and the CSP does not apply to them. Before, only text/html and text/template were left out
* Fixed the table of suggested sources in the "Base rules" tab: with the table markup of recent WordPress versions the sources already set were not checked and ticking a source did not change the base rules; the sources already set were not checked for child-src and prefetch-src, a disabled directive stopped the check for all the others, and removing a source could delete part of another one. Updated the help of the capture, base rules, external and inline tabs
* Tested up to WordPress 7.2 and PHP 8.6
* Development: replaced JSHint with ESLint; CI now runs PHPCS, PHPStan, ESLint and the multisite tests; updated npm dependencies
* Development: added benchmarks (deterministic counters and PHPBench) and a golden master test of the output, see tests/benchmark/README.md

= 1.3.0 =
* Add management of trusted-types' API directives
* Bug fix for PHP 8.4
* Avoid using replace on TrustedHTML
* Improve js to fix-style and prefilter override

= 1.2.5 =
* Bug fix for PHP 8.4

= 1.2.4 =
* Added a support box in tools' panel
* Updated the HTML5 parser to work with libxml>2.13.09 and with the new \Dom\ namespaced class on PHP>=8.4
* Added rel="noopener noreferrer" in external links with _blank target

= 1.2.3 =
* Added a filter on no_unsafe_inline_not_sri_sources (thanks [@jkirrane](https://github.com/jkirrane))
* Added a filter for $header_csp (nunil_output_csp_headers_header_csp) (thanks [@tripflex](https://github.com/tripflex))
* Fixed a fatal error if training estimator fails (thanks [@tripflex](https://github.com/tripflex))
* Fixed processing multiple reports while capturing by violations
* Improved the user interface for settings
* Added an option to manage Reporting API v.1 and the Reporting-Endpoints HTTP response header field
* Added options to exclude protection and script capture on administration pages
* Bug fixes

= 1.2.2 =
* Update mu-plugin to run callbacks attached to lower buffer levels and to the shutdown hook
* Extend overriding of native js functions
* Adding jqueryui v. 1.13.3 theme
* Remove legacy dependencies from distribution package
* Bug fixes

= 1.2.1 =
Bug fixes

= 1.2.0 =
* Added persistence and online (partial) training to Knn classifiers
* Added checks on startup for PHP build options
* Fixed error thrown when malfromed URL are parsed while capture is enabled
* Modified classificators tests
* Improvements at the UI

= 1.1.5 =
* Update external scripts table on plugin/theme/core update
* Added a check for PHP extension requirements on startup
* Added a polyfill to be used when PHP is built with --disable-mbregex

= 1.1.4 =
* Fix src_attrib field size for long URLs
* Remove spatie\async from codebase and use fibers to execute long processes after page output
* Fix summary report

= 1.1.3 =
* Reduce the number of capture occurences
* (dev) adding support for SCRIPT_DEBUG
* Update composer and npm dependencies
* Fix admin js for jquery deprecations
* Adding some cookie scripts to the list of scripts that do not support SRI

= 1.1.2 =
* Removed the use of 'hash-value' to allow external styles - not supported by CSP
* Removed the use of 'hash-value' to allow external images - not supported by CSP
* Added code to prune legacy external assets when pruning db
* Forced synchronous code execution

= 1.1.1 =
* Bug fixes
* Improved compatibility with PHP 8.2

= 1.1.0 =
* Moving to RubixML lib for machine-learning.
* Fixed bug in capturing tags.
* Fixed bug in pruning clusters.
* Added a mutation observer for inline styles transfered to the internal css.

= 1.0.2 =
* Fix results count error and default order in list_tables.
* Avoid sending CSP on not HTML or XML Document responses.
* Include page capture in asyncronous execution.
* Removing double conversion of nilsimsa, while clustering.

= 1.0.1 =
* Lowered priority for action and filter called on shutdown hook.
* Moved default value for inline_scripts_mode option to 'nonce'.
* Fixed server error when csp header is too long.
* Added setting to define HTTP Response Header Limit.
* Added a waiting spinner on tools' page of admin interface.

= 1.0.0 =
* First plugin submission to WordPress.org

== Upgrade Notice ==
= 1.4.0 =
Security fixes. With PHP older than 8.4 the HTML is now always parsed with masterminds/html5: on the sites with libxml 2.13.9 or earlier the HTML written in the pages changes, the policy and the whitelist do not.
Last releases for PHP < 8.3 and WordPress < 6.4: the next release will require PHP 8.3 and WordPress 6.4, and sites below these versions will receive no more updates of the plugin, security fixes included.

= 1.1.0 =
* Compatible with PHP 8.0
* Added option to use nonces for external scripts and styles.
	This is the default setting on new install.
	If you are upgrading from previous versions and you were using hashes, you need to set the new options to 'nonce' in settings tab.
* Improved compatibility for third-party plugin javascript

= 1.0.0 =
Give it a try!

== Code and libraries ==
This version of the plugin uses:
* to parse HTML:
  * [Masterminds\HTML5](https://github.com/Masterminds/html5-php) on PHP<8.4 ***from version 1.4.0*** - _[ivopetkov/HTML5DOMDocument](https://github.com/ivopetkov/html5-dom-document-php) was used until version 1.3.x on PHP<8.4 and libxml<=2.13.09_
  * [\Dom\HTMLDocument](https://www.php.net/manual/en/migration84.new-features.php#migration84.new-features.dom): The new ext-dom features with HTML5 support on PHP>8.4
* [RubixML](https://rubixml.com/) for machine learning ***from version 1.1.0*** - _[PHP-ML](https://php-ml.readthedocs.io/en/latest/) was used in versions 1.0.x_;
* [opctim/php-nilsimsa](https://github.com/opctim/php-nilsimsa) to calculate and compare Nilsimsa digests;
* the [Public Suffix List](https://publicsuffix.org/) maintained by Mozilla, to find the registrable domain of external hosts. It is distributed under the [Mozilla Public License 2.0](https://mozilla.org/MPL/2.0/); a copy of the rules, converted to PHP, is in src/data/public-suffix-list.php ***from version 1.3.1***.

The log functions have been taken from
* [perfectyorg/perfecty-push-wp](https://github.com/perfectyorg/perfecty-push-wp), ***something you should [really try](https://wordpress.org/plugins/perfecty-push-notifications/) if you want to implement web Push notifications in your site.***

The **complete list of dependencies** used in this plugin can be seen in [dependency graph](https://github.com/MocioF/No-unsafe-inline/network/dependencies) on GitHub.

== Contributions, Issues, Bugs ==
Plugin code is hosted on a public repository on [GitHub](https://github.com/MocioF/No-unsafe-inline).
Reach me over there to help and suggest.
