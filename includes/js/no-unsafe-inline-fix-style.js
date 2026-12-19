/**
 * Adding data-nunil-style parser for jquery and let script to use setAttribute('style') without breaking CSP
 *
 * https://csplite.com/csp/test433/
 * https://csplite.com/csp/test343/
 *
 *
 * Overriden methods ("direct" injection sinks)
 *  - Document.parseHTMLUnsafe()
 *  - Document.write()
 *  - Document.writeln()
 *  - Element.innerHTML setter
 *  - Element.insertAdjacentHTML
 *  - Element.outerHTML setter
 *  - Element.insertBefore
 *  - Element.setAttribute
 *  - Element.appendChild
 */

/**
 * Applies the data-nunil-style attributes as inline styles through CSSOM (allowed by the
 * policy) and removes them. The jQuery htmlPrefilter of no-unsafe-inline-prefilter-override.js
 * writes style="" as data-nunil-style="" in the HTML that jQuery inserts.
 * A style already set by scripts on the element wins over data-nunil-style.
 *
 * Until 1.3.x the prefilter wrote data-style="", an attribute that themes and plugins may
 * use for other purposes; it was read only once, when this script ran at the start of
 * <head> (before any such element existed), and the declarations were split with a RegExp
 * that wrapped every part in parentheses, so that nothing was applied.
 *
 * @param {Node} root - The element, fragment or document to look in (root included).
 */
function nunilApplyDataStyle(root) {
  if (!root || typeof root.querySelectorAll !== "function") {
    return;
  }
  var elements = Array.from(root.querySelectorAll("[data-nunil-style]"));
  if (root.nodeType === Node.ELEMENT_NODE && root.hasAttribute("data-nunil-style")) {
    elements.unshift(root);
  }
  elements.forEach(function(element) {
    var style = element.getAttribute("data-nunil-style");
    element.removeAttribute("data-nunil-style");
    element.style.cssText = style + ";" + element.style.cssText;
  });
}

nunilApplyDataStyle(document);
document.addEventListener("DOMContentLoaded", function() {
  nunilApplyDataStyle(document);
});

/**
 * RexExps used in HTML functions
 *
 * The first group holds the attributes with their leading space (or nothing): until 1.3.x
 * a space was required after the tag name, so <style>, <script> and <link> without
 * attributes did not receive the nonce.
 */
const nunilStyleReg = /<style((?:[\s/][^<>]*)?)>(.*?)<\/style>/gims;
const nunilScriptReg = /<script((?:[\s/][^<>]*)?)>(.*?)<\/script>/gims;
const nunilLinkReg = /<link((?:[\s/][^<>]*)?)>/gim;
// A style attribute: preceded by a space, so that data-nunil-style= (jQuery htmlPrefilter)
// and data-style= are not rewritten as data-data-…= as until 1.3.x.
const nunilStyleAttrReg = /(\s)style\s*=/gim;
const nunilNonceReg = /\s*nonce\s*=\s*((?:'|")(.+?)(?:'|"))/sim;
const nunilSrcReg = /\s*src\s*=\s*((?:'|")(.+?)(?:'|"))/sim;
const nunilStylesheetReg = /stylesheet/sim;

/**
 * Store a reference to the native setAttribute method
 */
var nativeSetAttribute = Element.prototype.setAttribute;

/**
 * Override the setAttribute method to handle "style" attribute
 *
 * The value is set through CSSOM (style.cssText), which the policy allows: as with
 * setAttribute(), it replaces the inline style of the element.
 * Until 1.3.x the declarations were split with a RegExp that wrapped every part in
 * parentheses, so that nothing was applied.
 *
 * @param {string} attr - The attribute to set
 * @param {string} val - The value to assign to the attribute
 * @returns {undefined}
 */
Element.prototype.setAttribute = function(attr, val) {
  if (String(attr).toLowerCase() !== "style") {
    nativeSetAttribute.apply(this, [attr, val]);
  } else {
    this.style.cssText = String(val);
  }
};

/**
 * True if Nonce is used for external <script src="">
 *
 * @type {boolean}
 */
/**
 * The modes of the policy, from the data- attributes of this script (since 1.4.0)
 *
 * @type {DOMStringMap}
 */
const nunilModes = (document.currentScript && document.currentScript.dataset) ? document.currentScript.dataset : {};

const nunilUseExternalScriptNonce = nunilCheckExternalScriptNonce();




/**
 * The nonce used for <script>, or false if unused
 *
 * @type {(string | false)}
 */
const nunilScriptNonce = nunilGetScriptNonce();


/**
 * The nonce used for <link>, or false if unused
 *
 * @type {(string | false)}
 */
const nunilStyleNonce = nunilGetStyleNonce();

/**
 * True if integrity is used for <link> tags.
 *
 * @type {boolean}
 */
const nunilUseLinkIntegrity = nunilCheckLinkIntegrity();

/**
 * True if integrity is used for <script> tags.
 *
 * @type {boolean}
 */
const nunilUseScriptIntegrity = nunilCheckScriptIntegrity();

/**
 * Manipulates arguments of Node: appendChild() method
 * and Node: insertBefore() method
 */
function nunilNodeFunction() {
  // These should be non-"parser-inserted" script elements and should work without a nonce
  // when strict-dynamic is set in script-src (or default-src)
  const handleScriptElement = async (element) => {
    if (nunilUseExternalScriptNonce && nunilScriptNonce && element.hasAttribute("src")) {
      element.setAttribute("nonce", nunilScriptNonce);
    }
    if (nunilCheckInlineScriptNonce() && nunilScriptNonce && !(element.hasAttribute("src"))) {
      element.setAttribute("nonce", nunilScriptNonce);
    }
    if (element.hasAttribute("src") && nunilUseScriptIntegrity) {
      try {
        let scriptChild;
        scriptChild = await nunilRemoteDigest(element);
        return scriptChild;
      } catch (error) {
        console.log(error);
      }
    };
    // here returns only if not returned in the try/catch block
    return element;
  }

  const handleDocumentFragment = (fragment) => {
    let nodeList = fragment.querySelectorAll("[style]");
    nodeList.forEach((currentValue) => {
      let style = currentValue.getAttribute("style");
      if (style.trim() !== "") {
        currentValue.removeAttribute("style");
        currentValue.setAttribute("data-style-nunil-ac", style);
      }
    });

    nodeList = fragment.querySelectorAll("script");
    nodeList.forEach((currentValue) => {
      if (nunilUseExternalScriptNonce && nunilScriptNonce && currentValue.hasAttribute("src")) {
        currentValue.setAttribute("nonce", nunilScriptNonce);
      }
      if (nunilCheckInlineScriptNonce() && nunilScriptNonce && !(currentValue.hasAttribute("src"))) {
        currentValue.setAttribute("nonce", nunilScriptNonce);
      }
    });

    if (nunilUseScriptIntegrity) {
      nodeList.forEach(async (currentValue) => {
        if (currentValue.hasAttribute("src")) {
          try {
            let scriptChild;
            scriptChild = await nunilRemoteDigest(currentValue);
            return scriptChild;
          } catch (error) {
            console.log(error);
          }
        }
      });
    }

    if (nunilCheckStyleNonce() && nunilStyleNonce) {
      nodeList = fragment.querySelectorAll("style");
      nodeList.forEach((currentValue) => {
        currentValue.setAttribute("nonce", nunilStyleNonce);
      });
    }
    if (nunilCheckLinkNonce() && nunilStyleNonce) {
      nodeList = fragment.querySelectorAll("link");
      nodeList.forEach((currentValue) => {
        currentValue.setAttribute("nonce", nunilStyleNonce);
      });
    }
    if (nunilUseLinkIntegrity) {
      nodeList = fragment.querySelectorAll("link");
      nodeList.forEach(async (currentValue) => {
        if (currentValue.hasAttribute("href")) {
          try {
            let linkChild;
            linkChild = await nunilRemoteDigest(currentValue);
            return linkChild;
          } catch (error) {
            console.error("Error processing link integrity:", error);
          }
        }
      });
    }
  };

  const handleElement = async (element) => {
    if (element.getAttribute("style")) {
      let style = element.getAttribute("style");
      element.removeAttribute("style");
      element.setAttribute("data-style-nunil-ac", style);
    }

    if (element.nodeName === "STYLE") {
      if (nunilCheckStyleNonce() && nunilStyleNonce) {
        if (!element.hasAttribute("nonce")) {
          element.setAttribute("nonce", nunilStyleNonce);
        }
      }
    }

    if (element.nodeName === "LINK") {
      if (nunilCheckLinkNonce() && nunilStyleNonce && !element.hasAttribute("nonce")) {
        element.setAttribute("nonce", nunilStyleNonce);
      }
      if (nunilUseLinkIntegrity) {
        try {
          let scriptChild;
          scriptChild = await nunilRemoteDigest(element);
          return scriptChild;
        } catch (error) {
          console.log(error);
        }
      }
      return element;
    }
  };
  if (arguments[0] instanceof HTMLScriptElement) {
    handleScriptElement(arguments[0]);
  } else if (Object.prototype.isPrototypeOf.call(
      DocumentFragment.prototype, arguments[0])) {
    handleDocumentFragment(arguments[0]);
  } else if (Object.prototype.isPrototypeOf.call(
      Element.prototype, arguments[0])) {
    handleElement(arguments[0]);
  } else {
    // Handle other cases if needed
    // console.log("ELSE?");
  }
};

/**
 * Store a reference to the native appendChild method
 */
var nativeAppendChild = Element.prototype.appendChild;

/**
 * Overriding Node: appendChild() method
 *
 * @returns {Element.prototype.appendChild}
 */
Element.prototype.appendChild = function() {
  nunilNodeFunction.apply(this, arguments);
  nunilApplyDataStyle(arguments[0]);
  var child = nativeAppendChild.apply(this, arguments);
  nunilParseArgToStyle("data-style-nunil-ac");
  return child;
};

/**
 * Store a reference to the native insertBefore method
 */
var nativeInsertBefore = Element.prototype.insertBefore;

/**
 * Overriding Node: insertBefore() method
 *
 * @returns {Element.prototype.appendChild}
 */
Element.prototype.insertBefore = function() {
  nunilNodeFunction.apply(this, arguments);
  nunilApplyDataStyle(arguments[0]);
  var child = nativeInsertBefore.apply(this, arguments);
  nunilParseArgToStyle("data-style-nunil-ac");
  return child;
};

/**
 * Store a reference to the native parseHTMLUnsafe method
 */
var nativeparseHTMLUnsafe = Document.prototype.parseHTMLUnsafe;

/**
 * Overriding parseHTMLUnsafe()
 *
 * @returns {undefined}
 */
Document.prototype.parseHTMLUnsafe = function() {
  var input = arguments[0];
  var options = arguments[1];
  var replaced = input;

  if (!
    (typeof TrustedHTML !== 'undefined' && replaced instanceof TrustedHTML)
  ) {
    replaced = nunilHtmlReplace(replaced);
    replaced = replaced.replace(nunilStyleAttrReg, "$1data-style-nunil-phu=");
  }
  if (typeof options !== 'undefined') {
    nativeparseHTMLUnsafe.apply(this, [replaced, options]);
  } else {
    nativeparseHTMLUnsafe.apply(this, [replaced]);
  }
  nunilParseArgToStyle("data-style-nunil-phu");
}

/**
 * Store a reference to the native write method
 */
var nativeWrite = Document.prototype.write;

/**
 * Overrides Document.write
 */
Document.prototype.write = function() {
  var input = Array.from(arguments);
  let output = [];

  input.forEach(function(item) {
    let replaced;
    if (!
      (typeof TrustedHTML !== 'undefined' && item instanceof TrustedHTML)
    ) {
      replaced = nunilHtmlReplace(item);
      replaced = replaced.replace(nunilStyleAttrReg, "$1data-style-nunil-wln=");
      output.push(replaced);
    } else {
      output.push(item);
    }
  });
  nativeWrite.apply(this, output);
  nunilParseArgToStyle("data-style-nunil-wln");
  nunilApplyDataStyle(this);
}

/**
 * Store a reference to the native writeln method
 */
var nativeWriteln = Document.prototype.writeln;

/**
 * Overrides Document.writeln
 */
Document.prototype.writeln = function() {
  var input = Array.from(arguments);
  let output = [];

  input.forEach(function(item) {
    let replaced;
    if (!
      (typeof TrustedHTML !== 'undefined' && item instanceof TrustedHTML)
    ) {
      replaced = nunilHtmlReplace(item);
      replaced = replaced.replace(nunilStyleAttrReg, "$1data-style-nunil-w=");
      output.push(replaced);
    } else {
      output.push(item);
    }
  });
  nativeWriteln.apply(this, output);
  nunilParseArgToStyle("data-style-nunil-w");
  nunilApplyDataStyle(this);
}

/**
 * Store a reference to the native InsertAdjacentHTML method
 */
var nativeInsertAdjacentHTML = Element.prototype.insertAdjacentHTML;

/**
 * Overriding insertAdjacentHTML()
 *
 * @returns {undefined}
 */
Element.prototype.insertAdjacentHTML = function() {
  var position = arguments[0];
  var html = arguments[1];
  var replaced = html;

  if (!
    (typeof TrustedHTML !== 'undefined' && replaced instanceof TrustedHTML)
  ) {
    replaced = nunilHtmlReplace(replaced);
    replaced = replaced.replace(nunilStyleAttrReg, "$1data-style-nunil-iah=");
  }
  nativeInsertAdjacentHTML.apply(this, [position, replaced]);
  nunilParseArgToStyle("data-style-nunil-iah");
  nunilApplyDataStyle(this.parentNode || this);
};


/**
 * Element.innerHTML setter
 */
var innerHTMLSetter_ = Object.getOwnPropertyDescriptor(Element.prototype, "innerHTML").set;

Object.defineProperty(Element.prototype, "innerHTML", {
  set: function(value) {
    var replaced = value;
    if (!
      (typeof TrustedHTML !== 'undefined' && replaced instanceof TrustedHTML)
    ) {
      replaced = nunilHtmlReplace(replaced);
      replaced = replaced.replace(nunilStyleAttrReg, "$1data-style-nunil-inh=");
    }

    //Call the original setter
    innerHTMLSetter_.call(this, replaced);
    nunilApplyDataStyle(this);

    requestAnimationFrame(() => {
      nunilParseArgToStyle("data-style-nunil-inh");
    });
  }
});

/**
 * Element.outerHTML setter
 */
var outerHTMLSetter_ = Object.getOwnPropertyDescriptor(Element.prototype, "outerHTML").set;

Object.defineProperty(Element.prototype, "outerHTML", {
  set: function(value) {
    var replaced = value;
    if (!
      (typeof TrustedHTML !== 'undefined' && replaced instanceof TrustedHTML)
    ) {
      replaced = nunilHtmlReplace(replaced);
      replaced = replaced.replace(nunilStyleAttrReg, "$1data-style-nunil-ouh=");
    }

    var parent = this.parentNode;
    //Call the original setter
    outerHTMLSetter_.call(this, replaced);
    nunilApplyDataStyle(parent);

    requestAnimationFrame(() => {
      nunilParseArgToStyle("data-style-nunil-ouh");
    });
  }
});

/**
 * Retrieve the value of 'argString' attribute and set it to style attribute.
 *
 * @param {String} argString
 */
function nunilParseArgToStyle(argString) {
  var NodeList = document.querySelectorAll("[" + argString + "]");
  NodeList.forEach(function(currentValue) {
    var myStyle = currentValue.getAttribute(argString);
    currentValue.removeAttribute(argString);
    currentValue.setAttribute("style", myStyle);
    currentValue.style.cssText = myStyle;
  });
}

/**
 * Get the nonce used for <style> tags in the Document.
 *
 * The script runs at the start of <head>, before the internal stylesheet of the plugin
 * (appended at the end of <head>), so the nonce is read from the first <style> or <link>
 * with a nonce. If there is none yet, the nonce of the scripts is used: in nonce mode the
 * plugin uses the same nonce of the page for scripts and styles.
 * Until 1.3.x, without a <style> before this script, it stopped with a TypeError and
 * appendChild(), insertBefore() and the HTML setters were not replaced.
 *
 * @returns {(String | false)}
 */
function nunilGetStyleNonce() {
  var nunilStylesheet = document.getElementById("nunil-internal-stylesheet") ||
    document.querySelector("style[nonce], link[nonce]");
  if (nunilStylesheet && nunilStylesheet.hasAttribute("nonce")) {
    var styleNonce = nunilStylesheet.getAttribute("nonce");
    if ("" === styleNonce) {
      styleNonce = nunilStylesheet.nonce;
    }
    if (styleNonce) {
      return styleNonce;
    }
  }
  return nunilGetScriptNonce();
}

/**
 * Check if integrity is used for <link> tags
 *
 * @returns {boolean}
 */
function nunilCheckLinkIntegrity() {
  var nunilCss;
  if (document.getElementById("no-unsafe-inline-css")) { // only in admin pages
    nunilCss = document.getElementById("no-unsafe-inline-css");
  } else {
    nunilCss = document.querySelector("link");
  }
  if (nunilCss && nunilCss.hasAttribute("integrity")) {
    return true;
  }
  return false;
}

/**
 * Check if integrity is used for <script> tags
 *
 * @returns {boolean}
 */
function nunilCheckScriptIntegrity() {
  if (document.currentScript.hasAttribute("integrity")) {
    return true;
  }
  return false;
}

/**
 * Check if nonce is used for external <script>
 *
 * @returns {boolean}
 */
function nunilCheckExternalScriptNonce() {
  if (document.currentScript.hasAttribute("nonce")) {
    return true;
  }
  return false;
}

/**
 * Check if nonce is used for inline <script> and <style>
 *
 * The mode comes from the data-nunil-inline attribute of this script, written by the plugin
 * (inline_scripts_mode, the same for inline scripts and styles). Without it (for example
 * HTML of an old page cache) a single inline element with the nonce, when needed, is enough.
 * Until 1.3.x every inline element had to have the nonce when this script ran, at the
 * start of <head>: one inline content not yet whitelisted (for example during the capture)
 * stopped the nonce for all the elements added by scripts.
 *
 * @returns {boolean}
 */
function nunilCheckInlineScriptNonce() {
  if (nunilModes.nunilInline) {
    return "nonce" === nunilModes.nunilInline;
  }
  return null !== document.querySelector("script:not([src])[nonce], style[nonce]");
}

/**
 * Check if nonce is used for <link>
 *
 * The mode comes from the data-nunil-style-src attribute of this script (style-src_mode).
 * Without it, a single <link> with the nonce is enough: until 1.3.x every <link> had to have
 * it, but the links that load nothing to allow (rel=canonical, preconnect...) never have it.
 *
 * @returns {boolean}
 */
function nunilCheckLinkNonce() {
  if (nunilModes.nunilStyleSrc) {
    return "nonce" === nunilModes.nunilStyleSrc;
  }
  return null !== document.querySelector("link[nonce]");
}

/**
 * Check if nonce is used for <style>
 *
 * @returns {boolean}
 */
function nunilCheckStyleNonce() {
  return nunilCheckInlineScriptNonce();
}

/**
 * Get the nonce used for <script> tags in the Document.
 *
 * @returns {(String | false)}
 */
function nunilGetScriptNonce() {
  var scriptNonce = "";
  if (document.currentScript.hasAttribute("nonce")) {
    scriptNonce = document.currentScript.getAttribute("nonce");
    if ("" === scriptNonce) {
      scriptNonce = document.currentScript.nonce;
    }
  } else {
    var scriptList = document.querySelectorAll("script");
    scriptList.forEach(function(currentValue) {
      if (currentValue.nonce) {
        if ("" !== currentValue.nonce) {
          scriptNonce = currentValue.nonce;
        }
      }
    });
  }
  if ("" !== scriptNonce) {
    return scriptNonce;
  }
  return false;
}


/**
 * Adds nonce used for <style> and append it to <style> tags
 * if nonce is used for <style> tags in document
 *
 * @param {String} html
 * @returns {String}
 */
function nunilMaybeSetStyleNonce(html) {
  if (nunilStyleNonce && nunilCheckStyleNonce()) {
    var replacedStyle = html.replace(nunilStyleReg, function(match, args, content) {
      if (false === nunilNonceReg.test(args)) {
        return "<style nonce=\"" + nunilStyleNonce + "\"" + args + ">" + content + "</style>";
      } else {
        return match;
      }
    })
    return replacedStyle;
  }
  return html;
}


/**
 * Adds nonce used for <link> and append it to <link> tags
 * if nonce is used for <link> tags in document
 *
 * @param {String} html
 * @returns {String}
 */
function nunilMaybeSetLinkNonce(html) {
  if (nunilStyleNonce && nunilCheckLinkNonce()) {
    var replacedLink = html.replace(nunilLinkReg, function(match, args) {
      if (false === nunilNonceReg.test(args)) {
        return "<link nonce=\"" + nunilStyleNonce + "\"" + args + ">";
      } else {
        return match;
      }
    })
    return replacedLink;
  }
  return html;
}

/**
 * Appends nonce to <script> tags if nonce is used
 * for <script> tags in document
 *
 * @param {String} html
 * @returns {String}
 */
function nunilMaybeSetScriptNonce(html) {
  if (nunilScriptNonce) {
    var replacedScript = html.replace(nunilScriptReg, function(match, args, content) {
      if (false === nunilNonceReg.test(args)) { // se non c'è già il nonce tra gli args
        if (false === nunilSrcReg.test(args) && nunilCheckInlineScriptNonce()) {
          return "<script nonce=\"" + nunilScriptNonce + "\"" + args + ">" + content + "</script>";
        }
        if (nunilSrcReg.test(args) && nunilUseExternalScriptNonce) {
          return "<script nonce=\"" + nunilScriptNonce + "\"" + args + ">" + content + "</script>";
        }
      }
      return match;
    })
    return replacedScript;
  }
  return html;
}

/**
 * Calculates a base64 sha256 hash of message
 *
 * @async
 * @param {String} message
 * @returns {Promise}
 */
async function nunilDigestMessage(message) {
  const encoder = new TextEncoder();
  const msgUint8 = encoder.encode(message); // encode as (utf-8) Uint8Array
  const hashBuffer = await window.crypto.subtle.digest("SHA-256", msgUint8);
  const hashB64 = btoa(String.fromCharCode(...new Uint8Array(hashBuffer)));
  return hashB64;
}

/**
 * Fetch a remote resource
 *
 * @async
 * @param {String} url
 * @returns {Promise} resolves to string
 */
async function nunilRemoteFetch(url) {
  let response = await fetch(url);
  let text = await response.text(); // read response body as text
  return text;
}

/**
 * Adds integrity hash to appended Child Node
 *
 * @async
 * @param {Node} node
 * @returns {Promise} Resolves to node.
 */
async function nunilRemoteDigest(node) {
  if (node.tagName === "SCRIPT") {
    if (node.src) {
      let url = node.src;
      try {
        let responseText = await nunilRemoteFetch(url);
        //console.log(responseText );
        let sha256 = await nunilDigestMessage(responseText);
        //console.log(sha256);
        node.setAttribute("integrity", "sha256-" + sha256);
        node.setAttribute("crossorigin", "anonymous");
        return node;
      } catch (e) {
        console.log(e);
        throw e;
      }
    } else {
      try {
        let sha256 = await nunilDigestMessage(node.innerText);
        node.setAttribute("integrity", "sha256-" + sha256);
        node.setAttribute("crossorigin", "anonymous");
        return node;
      } catch (e) {
        console.log(e);
        throw e;
      }
    }
  } else {
    if (node.tagName === "LINK") {
      if (node.href && node.rel && nunilStylesheetReg.test(node.rel)) {
        let url = node.href;
        try {
          let responseText = await nunilRemoteFetch(url);
          let sha256 = await nunilDigestMessage(responseText);
          node.setAttribute("integrity", "sha256-" + sha256);
          node.setAttribute("crossorigin", "anonymous");
          return node;
        } catch (e) {
          console.log(e);
          throw e;
        }
      }
    }
  }
}

/**
 * Function used in injection sinks overriders.
 *
 * No integrity attribute is added to the <script> and <link> in the HTML: it would need
 * to fetch the resource, while the HTML has to be returned at once. Until 1.3.x
 * nunilMaybeSetScriptIntegrity() and nunilMaybeSetLinkIntegrity() passed an async
 * function to String.replace(), which wrote "[object Promise]" in place of every <script>
 * and stylesheet <link> of the HTML. Elements inserted with appendChild() and
 * insertBefore() still receive it (nunilRemoteDigest()).
 *
 * @param {string} replaced
 * @returns string
 */
function nunilHtmlReplace(replaced) {
  replaced = nunilMaybeSetStyleNonce(replaced);
  replaced = nunilMaybeSetLinkNonce(replaced);
  replaced = nunilMaybeSetScriptNonce(replaced);

  return replaced;
}