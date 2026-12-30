# Browser tests

Checks, in a headless browser, what the plugin injects in the pages and what PHPUnit
cannot verify on the HTML alone: the scripts that replace the event handlers and apply the
style attributes.

```sh
npm install                      # Playwright (devDependency)
npx playwright install chromium  # once; or NUNIL_CHROME=/usr/bin/google-chrome
make browser-test                # PHP=... to choose the PHP binary
```

Chromium is the default. To run the same checks in Firefox or in WebKit (the engine of
Safari: the closest check available without a Mac, not Safari itself):

```sh
npx playwright install firefox webkit   # once
NUNIL_BROWSER=firefox make browser-test
NUNIL_BROWSER=webkit make browser-test
```

`NUNIL_BROWSER_PATH` uses another executable instead of the browser of Playwright: an
installed Chrome or Chromium. Firefox and WebKit work only with the builds of Playwright,
patched for its protocol: an installed Firefox, Epiphany or other WebKitGTK browser cannot
be used. On distributions that Playwright does not support, its WebKit build may miss
system libraries: run it in the Playwright image for Ubuntu
(`mcr.microsoft.com/playwright:v<version>-noble`) after building the pages on the host.

1. `build-pages.php` runs the plugin, as the mu-plugin does, on every page in `pages/`,
   with all its event handlers, inline scripts, `<style>` elements, style attributes and
   scripts of the plugin whitelisted, once with nonces (`protect-nonce`) and once
   with hashes (`protect-sha256`). It writes the page and its CSP header in `out/`
   (ignored by git). It uses the WordPress test library and database of PHPUnit
   (`WP_TESTS_DIR`), like the benchmarks: run PHPUnit once before, to install them.
2. `run.cjs` serves `out/` and `static/` with the CSP header and runs the checks; it
   exits with 1 if one fails. A script defined with `addInitScript()` (not subject to the
   CSP of the page) provides `log()` and collects the CSP violations.

`pages/event-handlers.html` covers: handlers attached to the right element with
duplicated ids, `this` and `event`, `return false`, the scope chain of the attributes
(element, form, document), window events written on `<body>` (`onload`, `onerror` with
its five arguments), load and error events that happen before the injected script runs
(preloaded stylesheet, image, script), `this.onload = null`, tokens already in the
markup, no CSP violations.

`pages/inline-styles.html` covers: style attributes that win over id selectors and
`!important` rules of the theme (`static/theme.css`), the same style on more elements, own
classes kept, `style.display` readable and changeable by scripts, a change made by a script
before the injected one, `</style>` inside a style, the first rendering without JavaScript.

`pages/mutation-xss.html` covers mutation XSS: images that are text for the browsers (CDATA
sections in `<svg>` and `<math>`, `<math>` with `<mglyph>` and `<style>`, nested forms with
`<math>`, `<xmp>` closed by a table) must not be active elements in the page written by the
plugin, with the parser in use; the page is complete; a `javascript:` URL with a space
(written percent-encoded by libxml) is not taken for a divergence. The images are compared in
the page as written (JavaScript disabled) and in the page written by the plugin.

`pages/fix-style.html` covers `no-unsafe-inline-fix-style.js` (option `fix_setattribute_style`)
without a `<style>` before it: no errors, `appendChild()` and `insertBefore()` replaced, a
`<style>` added by a script receives the nonce of the page (also without attributes, with
`insertAdjacentHTML()`), `setAttribute('style')` with a `;` inside a URL, `data-nunil-style`
(written by the jQuery htmlPrefilter of the plugin) applied with `appendChild()` and
`innerHTML` while `data-style` of others is left as it is, style attributes in HTML set with
`innerHTML`, `<script>` in inserted HTML kept with SRI (no `[object Promise]`). The scripts of the plugin
(`/js/`, served from `includes/js/`) are allowed in the pages, as on a site.
