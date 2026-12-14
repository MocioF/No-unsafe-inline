# Browser tests

Checks, in headless Chromium, what the plugin injects in the pages and what PHPUnit
cannot verify on the HTML alone: today the script that replaces the event handlers.

```sh
npm install                      # Playwright (devDependency)
npx playwright install chromium  # once; or NUNIL_CHROME=/usr/bin/google-chrome
make browser-test                # PHP=... to choose the PHP binary
```

1. `build-pages.php` runs the plugin, as the mu-plugin does, on every page in `pages/`,
   with all its event handlers whitelisted, once with nonces (`protect-nonce`) and once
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
