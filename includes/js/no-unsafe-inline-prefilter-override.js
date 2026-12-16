/**
 * Overrides jquery htmlPrefilter
 *
 * https://csplite.com/csp/test433/
 */
//jQuery.htmlPrefilter = function( html ) {
	// return ( html + '' ).replace( / style=/gi, ' data-style=' );
  // return ( html + '' ).replace( /(?<=<[^>]*?\s)\s*style\s*=\s*/gi, ' data-style=' );
//};

(function() {
    // Test per supporto lookbehind
    let supportsLookbehind = false;
    try {
        new RegExp("(?<=a)b"); // Se non lancia errore, lookbehind è supportato
        supportsLookbehind = true;
    } catch {
        supportsLookbehind = false;
    }

    // Definisci la regex in base al supporto
    const regex = supportsLookbehind
        ? /(?<=<[^>]*?\s)\s*style\s*=\s*/gi // Lookbehind: sicuro e preciso
        : /(<[^>]*?\s)\s*style\s*=\s*/gi;   // Fallback: usa gruppo di cattura

    // Override di jQuery.htmlPrefilter: style="" diventa data-nunil-style="", applicato come
    // stile inline da no-unsafe-inline-fix-style.js (fino alla 1.3.x data-style="").
    jQuery.htmlPrefilter = function(html) {
        if (supportsLookbehind) {
            return (html + '').replace(regex, ' data-nunil-style=');
        } else {
            return (html + '').replace(regex, '$1data-nunil-style=');
        }
    };
})();
