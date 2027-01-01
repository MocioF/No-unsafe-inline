/**
 * Adding data-nunil-style parser for jquery and let script to use setAttribute('style') without breaking CSP
 *
 * https://csplite.com/csp/test433/
 * https://csplite.com/csp/test343/
 *
 *
 * Since 1.4.0 this script does the original jobs: the inline styles set by scripts
 * (setAttribute('style'), style attributes in inserted HTML, jQuery htmlPrefilter) through
 * CSSOM, and the <style>/<link> added by scripts (nonce, or CSSOM with the hashes). For the
 * scripts it only sets the integrity of the whitelisted ones in hash mode and, with the option
 * nonce_document_write, gives the nonce to the <script> written with document.write() and to
 * those of the HTML documents created as blob: (where a copy of this script runs). The
 * nonce to the <script> added with appendChild()/insertBefore() is in
 * no-unsafe-inline-strict-dynamic.js (option emulate_strict-dynamic).
 *
 * Overriden methods ("direct" injection sinks)
 *  - Element.append(), prepend(), before(), after(), replaceWith(), replaceChildren(),
 *    insertAdjacentElement(); CharacterData before(), after(), replaceWith(); Node.replaceChild()
 *  - Document.parseHTMLUnsafe()
 *  - Document.write()
 *  - Document.writeln()
 *  - Element.innerHTML setter
 *  - Element.insertAdjacentHTML
 *  - Element.outerHTML setter
 *  - Element.insertBefore
 *  - Element.setAttribute
 *  - Element.appendChild
 *  - the constructor Blob, for the HTML documents created as blob: (since 1.4.0)
 *  - contentWindow and contentDocument of iframes, for the same-origin iframes written with
 *    document.write() (since 1.4.0)
 */

/**
 * Installs this script in a window (since 1.4.0): in the page, and in the same-origin
 * about:blank iframes written by the scripts of the page (nunilPrepareFrame()). The globals
 * are those of that window, so that the replaced methods are its own; the modes and the nonce
 * come from the <script> of this file in the page.
 *
 * @param {Window} window The window.
 * @param {(HTMLScriptElement|null)} nunilScript The <script> of this file in the page.
 */
function nunilFixStyle(window, nunilScript) {
  const document = window.document;
  const Node = window.Node;
  const Element = window.Element;
  const HTMLElement = window.HTMLElement;
  const HTMLStyleElement = window.HTMLStyleElement;
  const HTMLScriptElement = window.HTMLScriptElement;
  const HTMLIFrameElement = window.HTMLIFrameElement;
  const CharacterData = window.CharacterData;
  const Text = window.Text;
  const Document = window.Document;
  const DocumentFragment = window.DocumentFragment;
  const ShadowRoot = window.ShadowRoot;
  const CSSStyleSheet = window.CSSStyleSheet;
  const MutationObserver = window.MutationObserver;
  window.nunilFixStyleInstalled = true;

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
  const nunilModes = (nunilScript && nunilScript.dataset) ? nunilScript.dataset : {};

  const nunilUseExternalScriptNonce = nunilCheckExternalScriptNonce();

  /**
   * Integrity of the scripts added by scripts, by URL (since 1.4.0)
   *
   * In hash mode without 'strict-dynamic' an external script added by a script is allowed
   * only by a host source or by a hash in script-src with its integrity attribute. The plugin
   * writes in data-nunil-integrity, on the <script> of this file, the integrity values of the
   * whitelisted scripts added by scripts (rows v-capt of the violation reports) seen in the page,
   * with hashes computed by the Hash/Rehash actions of the administration, and puts the same
   * hashes in script-src. The attribute is set before the insertion: the browser reads it when
   * the request starts.
   *
   * @type {Object<string, string>}
   */
  const nunilScriptIntegrity = (function() {
    try {
      const map = JSON.parse(nunilModes.nunilIntegrity || "{}");
      return (map && typeof map === "object") ? map : {};
    } catch (e) {
      console.log(e);
      return {};
    }
  })();

  /**
   * The URL of a script as the plugin stores it: absolute, without the parameters rand and random.
   *
   * @param {string} src
   * @returns {string}
   */
  function nunilStoredUrl(src) {
    const url = new URL(src, document.baseURI);
    if ("" !== url.search) {
      const kept = url.search.slice(1).split("&").filter(function(pair) {
        const name = pair.split("=")[0];
        return "rand" !== name && "random" !== name;
      });
      url.search = kept.length ? "?" + kept.join("&") : "";
    }
    return url.href;
  }

  /**
   * Sets integrity (and crossorigin for another origin) on a <script src> added by a script.
   *
   * @param {Element} element
   */
  function nunilSetScriptIntegrity(element) {
    if (!element.hasAttribute("src") || element.hasAttribute("integrity") || 0 === Object.keys(nunilScriptIntegrity).length) {
      return;
    }
    let key;
    try {
      key = nunilStoredUrl(element.getAttribute("src"));
    } catch {
      return; // Not a valid URL: the browser will not load it.
    }
    if (Object.prototype.hasOwnProperty.call(nunilScriptIntegrity, key)) {
      element.setAttribute("integrity", nunilScriptIntegrity[key]);
      if (!element.hasAttribute("crossorigin") && new URL(key).origin !== window.location.origin) {
        element.setAttribute("crossorigin", "anonymous");
      }
    }
  }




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
   * Styles added by scripts with the inline styles allowed by hash (since 1.4.0)
   *
   * With the hashes a <style> added by a script cannot receive the nonce, and its hash is not in
   * the policy (the policy only has the hashes of the contents in the page): the browser blocked
   * it. Here such a <style> is inserted empty and its rules are added through CSSOM
   * (sheet.insertRule()), which the policy does not govern, as for the style attributes. The
   * plugin adds the hash of the empty string to style-src, so that the empty element is allowed
   * and has its own sheet: the element keeps its place in the cascade. Without the sheet (old
   * page in a cache, without that hash) the rules go in a constructed stylesheet adopted by the
   * document. This gives the styles added by the scripts the same trust as in nonce mode, where
   * they receive the nonce.
   *
   * Converted: the <style> not yet in the document when inserted with appendChild(),
   * insertBefore() or the other methods of nunilWrapInsertion() (alone or in a fragment or
   * element), those in the HTML given to innerHTML, outerHTML, insertAdjacentHTML(),
   * document.write() and parseHTMLUnsafe(), and the text set by scripts with textContent,
   * innerText, innerHTML, append()/prepend()/replaceChildren() or appendChild() of a text node
   * on a <style>. Never a <style> of the page moved by a script: it is allowed by its hash or
   * not. Not covered: the <style> added in a shadow root, and @import rules in browsers without
   * constructed stylesheets.
   */

  /**
   * True if the styles added by scripts are converted: inline styles allowed by hash.
   *
   * @type {boolean}
   */
  const nunilConvertStyles = typeof nunilModes.nunilInline === "string" && "nonce" !== nunilModes.nunilInline;

  /**
   * The CSS text of the converted <style> elements, as the scripts set it.
   *
   * @type {WeakMap<HTMLStyleElement, string>}
   */
  const nunilStyleCss = new WeakMap();

  /**
   * The constructed stylesheets used without the sheet of the element.
   *
   * @type {WeakMap<Element, CSSStyleSheet>}
   */
  const nunilAdoptedCss = new WeakMap();

  /**
   * The CSS of the <style> found in the HTML of the injection sinks, by marker.
   *
   * @type {Map<string, string>}
   */
  const nunilHtmlCss = new Map();

  /**
   * Prefix of the markers of the <style> found in the HTML (not guessable by the page).
   *
   * @type {string}
   */
  const nunilCssMarker = "c" + Math.random().toString(36).slice(2) + "-";

  let nunilCssCounter = 0;

  /**
   * Native accessors of textContent and innerText.
   */
  const nunilNativeTextContent = Object.getOwnPropertyDescriptor(Node.prototype, "textContent");
  const nunilNativeInnerText = Object.getOwnPropertyDescriptor(HTMLElement.prototype, "innerText");

  /**
   * True for a <style> element whose content the policy checks (no nonce).
   *
   * @param {*} node
   * @returns {boolean}
   */
  function nunilIsConvertibleStyle(node) {
    return nunilConvertStyles && node instanceof Element && "STYLE" === node.nodeName.toUpperCase() && !node.hasAttribute("nonce");
  }

  /**
   * The rules of a CSS text, as strings for insertRule(): @import first.
   *
   * @param {string} css
   * @returns {string[]}
   */
  function nunilCssRules(css) {
    const rules = css.match(/@import\s[^;]*;/gi) || [];
    if (typeof CSSStyleSheet === "function" && "replaceSync" in CSSStyleSheet.prototype) {
      try {
        const parsed = new CSSStyleSheet();
        parsed.replaceSync(css); // @import rules are left out by replaceSync().
        Array.from(parsed.cssRules).forEach(function(rule) {
          rules.push(rule.cssText);
        });
      } catch (e) {
        console.log(e);
      }
    }
    return rules;
  }

  /**
   * Applies the CSS text of a converted <style> in the document.
   *
   * @param {Element} style
   */
  function nunilRenderStyle(style) {
    if (!nunilStyleCss.has(style) || !style.isConnected) {
      return;
    }
    const css = nunilStyleCss.get(style);
    const sheet = style.sheet;
    // The document or the shadow root of the <style> (since 1.4.0: until then the document).
    const root = style.getRootNode();
    const adopted = nunilAdoptedCss.get(style);
    if (adopted) {
      adopted[0].adoptedStyleSheets = adopted[0].adoptedStyleSheets.filter(function(item) {
        return item !== adopted[1];
      });
      nunilAdoptedCss.delete(style);
    }
    if (sheet) {
      while (sheet.cssRules.length > 0) {
        sheet.deleteRule(0);
      }
      nunilCssRules(css).forEach(function(rule) {
        try {
          sheet.insertRule(rule, sheet.cssRules.length);
        } catch {
          // A rule that the browser does not accept is left out, as in a stylesheet.
        }
      });
    } else if (typeof CSSStyleSheet === "function" && "replaceSync" in CSSStyleSheet.prototype && "adoptedStyleSheets" in root) {
      const constructed = new CSSStyleSheet();
      try {
        constructed.replaceSync(css);
      } catch (e) {
        console.log(e);
      }
      nunilAdoptedCss.set(style, [root, constructed]);
      root.adoptedStyleSheets = root.adoptedStyleSheets.concat([constructed]);
    }
  }

  /**
   * Sets the CSS text of a converted <style>: the element is left empty.
   *
   * @param {Element} style
   * @param {*} css
   */
  function nunilSetStyleText(style, css) {
    nunilNativeTextContent.set.call(style, "");
    nunilStyleCss.set(style, String(css));
    nunilRenderStyle(style);
  }

  /**
   * Before an insertion: takes the CSS out of the <style> to convert in node (node included).
   *
   * @param {Node} node
   */
  function nunilCollectStyles(node) {
    if (!nunilConvertStyles || !node || typeof node.querySelectorAll !== "function") {
      return;
    }
    const styles = Array.from(node.querySelectorAll("style"));
    if (node instanceof Element && "STYLE" === node.nodeName.toUpperCase()) {
      styles.unshift(node);
    }
    styles.forEach(function(style) {
      if (!nunilIsConvertibleStyle(style) || nunilStyleCss.has(style)) {
        return;
      }
      const marker = style.getAttribute("data-nunil-css");
      if (null !== marker) {
        if (nunilHtmlCss.has(marker)) {
          style.removeAttribute("data-nunil-css");
          nunilStyleCss.set(style, nunilHtmlCss.get(marker));
          nunilHtmlCss.delete(marker);
        }
        return;
      }
      if (style.isConnected) {
        return; // A <style> of the page moved by a script.
      }
      const css = nunilNativeTextContent.get.call(style);
      if ("" !== css.trim()) {
        nunilNativeTextContent.set.call(style, "");
        nunilStyleCss.set(style, css);
      }
    });
  }

  /**
   * After an insertion: applies the converted <style> in node (node included).
   *
   * @param {Node} node
   */
  function nunilRenderStyles(node) {
    nunilStylesIn(node).forEach(nunilRenderStyle);
  }

  /**
   * The <style> elements in node (node included), to render after an insertion.
   *
   * Read before the insertion: a document fragment is empty after it, and until 1.4.0 its
   * converted <style> (jQuery append() inserts a fragment) were inserted empty and never
   * rendered.
   *
   * @param {Node} node
   * @returns {Element[]}
   */
  function nunilStylesIn(node) {
    if (!nunilConvertStyles || !node || typeof node.querySelectorAll !== "function") {
      return [];
    }
    const styles = Array.from(node.querySelectorAll("style"));
    if (node instanceof Element && "STYLE" === node.nodeName.toUpperCase()) {
      styles.unshift(node);
    }
    return styles;
  }

  /**
   * The <style> elements in the HTML of an injection sink: empty, with a marker of their CSS.
   *
   * @param {string} html
   * @returns {string}
   */
  function nunilMarkHtmlStyles(html) {
    if (!nunilConvertStyles) {
      return html;
    }
    return html.replace(nunilStyleReg, function(match, args, content) {
      if (nunilNonceReg.test(args) || "" === content.trim()) {
        return match;
      }
      const marker = nunilCssMarker + (++nunilCssCounter);
      nunilHtmlCss.set(marker, content);
      return "<style data-nunil-css=\"" + marker + "\"" + args + "></style>";
    });
  }

  /**
   * Converts the marked <style> inserted by an injection sink in node.
   *
   * @param {Node} node
   */
  function nunilApplyHtmlStyles(node) {
    nunilCollectStyles(node);
    nunilRenderStyles(node);
  }

  if (nunilConvertStyles) {
    [["textContent", nunilNativeTextContent], ["innerText", nunilNativeInnerText]].forEach(function(item) {
      if (!item[1] || !item[1].get || !item[1].set) {
        return;
      }
      Object.defineProperty(HTMLStyleElement.prototype, item[0], {
        configurable: true,
        enumerable: true,
        get: function() {
          return nunilStyleCss.has(this) ? nunilStyleCss.get(this) : item[1].get.call(this);
        },
        set: function(value) {
          if (nunilIsConvertibleStyle(this)) {
            nunilSetStyleText(this, value);
          } else {
            item[1].set.call(this, value);
          }
        }
      });
    });
  }


  /**
   * Manipulates arguments of Node: appendChild() method
   * and Node: insertBefore() method
   */
  function nunilNodeFunction() {
    // Since 1.4.0 the <script> added by scripts receive no nonce here: with 'strict-dynamic'
    // the browser allows them, and for the browsers that do not support it the option
    // emulate_strict-dynamic loads no-unsafe-inline-strict-dynamic.js. Here only their
    // integrity, in hash mode without 'strict-dynamic' (data-nunil-integrity).
    const handleScriptElement = (element) => {
      nunilSetScriptIntegrity(element);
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
      nodeList.forEach(nunilSetScriptIntegrity);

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
    };

    const handleElement = (element) => {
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
  function nunilAppendChild() {
    if (arguments[0] instanceof Text && nunilIsConvertibleStyle(this)) {
      // Text added to a <style> (emotion and other CSS-in-JS libraries in development mode).
      nunilSetStyleText(this, (nunilStyleCss.has(this) ? nunilStyleCss.get(this) : nunilNativeTextContent.get.call(this)) + arguments[0].data);
      return arguments[0];
    }
    nunilNodeFunction.apply(this, arguments);
    nunilApplyDataStyle(arguments[0]);
    nunilCollectStyles(arguments[0]);
    // Before the insertion: a document fragment is empty after it.
    var frames = nunilFramesIn(arguments[0]);
    var styles = nunilStylesIn(arguments[0]);
    var child = nativeAppendChild.apply(this, arguments);
    styles.forEach(nunilRenderStyle);
    nunilParseArgToStyle("data-style-nunil-ac", this);
    nunilPrepareFrames(frames);
    return child;
  }
  Element.prototype.appendChild = nunilAppendChild;

  /**
   * Store a reference to the native insertBefore method
   */
  var nativeInsertBefore = Element.prototype.insertBefore;

  /**
   * Overriding Node: insertBefore() method
   *
   * @returns {Element.prototype.appendChild}
   */
  function nunilInsertBefore() {
    if (arguments[0] instanceof Text && nunilIsConvertibleStyle(this)) {
      nunilSetStyleText(this, (nunilStyleCss.has(this) ? nunilStyleCss.get(this) : nunilNativeTextContent.get.call(this)) + arguments[0].data);
      return arguments[0];
    }
    nunilNodeFunction.apply(this, arguments);
    nunilApplyDataStyle(arguments[0]);
    nunilCollectStyles(arguments[0]);
    var frames = nunilFramesIn(arguments[0]);
    var styles = nunilStylesIn(arguments[0]);
    var child = nativeInsertBefore.apply(this, arguments);
    styles.forEach(nunilRenderStyle);
    nunilParseArgToStyle("data-style-nunil-ac", this);
    nunilPrepareFrames(frames);
    return child;
  }
  Element.prototype.insertBefore = nunilInsertBefore;

  /**
   * The other methods that insert nodes (since 1.4.0)
   *
   * append(), prepend(), before(), after(), replaceWith(), replaceChildren() (Element, and
   * before(), after(), replaceWith() of the text nodes), replaceChild() (Node) and
   * insertAdjacentElement() (Element) insert nodes as appendChild() and insertBefore(): until
   * 1.4.0 the <style>, <link>, style attributes and <script> inserted with them were not
   * handled (blocked, or the style not applied). The strings passed to append() & co. become
   * text nodes: on a <style> converted through CSSOM they are its CSS.
   *
   * @param {Object} proto The prototype.
   * @param {string} name The method.
   * @param {function(Array): Array} inserted The nodes inserted, from the arguments.
   * @param {string} [text] How the text given to a <style> is added: "append", "prepend" or "replace".
   */
  function nunilWrapInsertion(proto, name, inserted, text) {
    const native = proto && proto[name];
    if (typeof native !== "function") {
      return;
    }
    proto[name] = function() {
      const args = Array.from(arguments);
      if (text && nunilIsConvertibleStyle(this) && args.length > 0 && args.every(function(arg) {
          return typeof arg === "string" || arg instanceof Text;
        })) {
        const added = args.map(function(arg) {
          return typeof arg === "string" ? arg : arg.data;
        }).join("");
        const current = nunilStyleCss.has(this) ? nunilStyleCss.get(this) : nunilNativeTextContent.get.call(this);
        nunilSetStyleText(this, "replace" === text ? added : ("prepend" === text ? added + current : current + added));
        return undefined;
      }
      const nodes = inserted(args).filter(function(node) {
        return node instanceof Node;
      });
      nodes.forEach(function(node) {
        nunilNodeFunction.call(this, node);
        nunilApplyDataStyle(node);
        nunilCollectStyles(node);
      }, this);
      const frames = nodes.reduce(function(list, node) {
        return list.concat(nunilFramesIn(node));
      }, []);
      const styles = nodes.reduce(function(list, node) {
        return list.concat(nunilStylesIn(node));
      }, []);
      const result = native.apply(this, args);
      styles.forEach(nunilRenderStyle);
      nunilParseArgToStyle("data-style-nunil-ac", this);
      nunilPrepareFrames(frames);
      return result;
    };
  }

  (function() {
    const all = function(args) {
      return args;
    };
    ["append", "prepend", "replaceChildren"].forEach(function(name) {
      nunilWrapInsertion(Element.prototype, name, all, "replaceChildren" === name ? "replace" : name);
    });
    ["before", "after", "replaceWith"].forEach(function(name) {
      nunilWrapInsertion(Element.prototype, name, all);
      if (typeof CharacterData !== "undefined") {
        nunilWrapInsertion(CharacterData.prototype, name, all);
      }
    });
    nunilWrapInsertion(Node.prototype, "replaceChild", function(args) {
      return args.slice(0, 1);
    });
    nunilWrapInsertion(Element.prototype, "insertAdjacentElement", function(args) {
      return args.slice(1, 2);
    });
  })();

  /**
   * Shadow roots (since 1.4.0)
   *
   * A shadow root (element.attachShadow()) is not an element: it inherits appendChild() and
   * insertBefore() from Node, append(), prepend() and replaceChildren() from DocumentFragment,
   * and has its own innerHTML and setHTMLUnsafe(). Until 1.4.0 the <style>, <link> and style
   * attributes inserted with them at the top of a shadow root (the usual way of the web
   * components without libraries: shadow.innerHTML = "<style>…</style>…") were not handled,
   * and the policy blocked them; inside an element of a shadow root the style attributes
   * were looked for in the document, which does not contain them. The same functions are set
   * on ShadowRoot.prototype. The styles of the components that use constructed stylesheets
   * (adoptedStyleSheets, as Lit) are not governed by the policy.
   */
  if (typeof ShadowRoot === "function") {
    ShadowRoot.prototype.appendChild = nunilAppendChild;
    ShadowRoot.prototype.insertBefore = nunilInsertBefore;
    ["append", "prepend", "replaceChildren"].forEach(function(name) {
      nunilWrapInsertion(ShadowRoot.prototype, name, function(args) {
        return args;
      });
    });
  }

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
        replaced = nunilWriteScriptNonce(nunilHtmlReplace(item));
        replaced = replaced.replace(nunilStyleAttrReg, "$1data-style-nunil-wln=");
        output.push(replaced);
      } else {
        output.push(item);
      }
    });
    nativeWrite.apply(this, output);
    nunilParseArgToStyle("data-style-nunil-wln");
    nunilApplyDataStyle(this);
    nunilApplyHtmlStyles(this);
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
        replaced = nunilWriteScriptNonce(nunilHtmlReplace(item));
        replaced = replaced.replace(nunilStyleAttrReg, "$1data-style-nunil-w=");
        output.push(replaced);
      } else {
        output.push(item);
      }
    });
    nativeWriteln.apply(this, output);
    nunilParseArgToStyle("data-style-nunil-w");
    nunilApplyDataStyle(this);
    nunilApplyHtmlStyles(this);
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
    nunilParseArgToStyle("data-style-nunil-iah", this);
    nunilApplyDataStyle(this.parentNode || this);
    nunilApplyHtmlStyles(this.parentNode || this);
    nunilPrepareFramesIn(this.parentNode || this);
  };


  /**
   * Element.innerHTML setter
   */
  var innerHTMLSetter_ = Object.getOwnPropertyDescriptor(Element.prototype, "innerHTML").set;

  /**
   * A replacement of a setter of HTML (innerHTML, setHTMLUnsafe()) of elements and shadow roots.
   *
   * @param {function} native The native setter or method.
   * @param {string} attr The attribute that holds the style attributes until they are applied.
   * @returns {function}
   */
  /**
   * Calls fn for every open shadow root under node, also nested (since 1.4.0).
   *
   * setHTMLUnsafe() parses the declarative shadow roots of the HTML (<template
   * shadowrootmode>), and querySelectorAll() does not look into them. The closed shadow roots
   * are not reachable from scripts: their style attributes and, with hashes, their <style>
   * elements are left without styles.
   *
   * @param {Node} node An element or a shadow root.
   * @param {function} fn Called with each shadow root.
   */
  function nunilEachShadowRoot(node, fn) {
    if (!node || typeof node.querySelectorAll !== "function") {
      return;
    }
    node.querySelectorAll("*").forEach(function(element) {
      if (element.shadowRoot) {
        fn(element.shadowRoot);
        nunilEachShadowRoot(element.shadowRoot, fn);
      }
    });
  }

  function nunilHtmlSetter(native, attr) {
    var declarative = "data-style-nunil-shu" === attr;
    return function(value) {
      if (nunilIsConvertibleStyle(this)) {
        // The CSS of a <style>.
        nunilSetStyleText(this, value);
        return;
      }
      var replaced = value;
      if (!
        (typeof TrustedHTML !== 'undefined' && replaced instanceof TrustedHTML)
      ) {
        replaced = nunilHtmlReplace(replaced);
        replaced = replaced.replace(nunilStyleAttrReg, "$1" + attr + "=");
      }

      //Call the original setter
      native.apply(this, [replaced].concat(Array.prototype.slice.call(arguments, 1)));
      nunilApplyDataStyle(this);
      nunilApplyHtmlStyles(this);
      nunilPrepareFramesIn(this);
      // setHTMLUnsafe(): the same in the declarative shadow roots of the HTML.
      var roots = [];
      if (declarative) {
        nunilEachShadowRoot(this, function(root) {
          nunilApplyDataStyle(root);
          nunilApplyHtmlStyles(root);
          roots.push(root);
        });
      }

      const node = this;
      requestAnimationFrame(() => {
        nunilParseArgToStyle(attr, node);
        roots.forEach(function(root) {
          nunilParseArgToStyle(attr, root);
        });
      });
    };
  }

  Object.defineProperty(Element.prototype, "innerHTML", {
    set: nunilHtmlSetter(innerHTMLSetter_, "data-style-nunil-inh")
  });

  [Element, ShadowRoot].forEach(function(type) {
    if (typeof type !== "function") {
      return;
    }
    if (type === ShadowRoot) {
      const descriptor = Object.getOwnPropertyDescriptor(type.prototype, "innerHTML");
      if (descriptor && descriptor.set) {
        Object.defineProperty(type.prototype, "innerHTML", {
          set: nunilHtmlSetter(descriptor.set, "data-style-nunil-inh")
        });
      }
    }
    // setHTMLUnsafe() (since 1.4.0): as innerHTML, it also parses declarative shadow roots.
    if (typeof type.prototype.setHTMLUnsafe === "function") {
      type.prototype.setHTMLUnsafe = nunilHtmlSetter(type.prototype.setHTMLUnsafe, "data-style-nunil-shu");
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
      nunilApplyHtmlStyles(parent);
      nunilPrepareFramesIn(parent);

      requestAnimationFrame(() => {
        nunilParseArgToStyle("data-style-nunil-ouh", parent);
      });
    }
  });

  /**
   * Retrieve the value of 'argString' attribute and set it to style attribute.
   *
   * Looked for in the document or, if node is in a shadow root, in the shadow root (since
   * 1.4.0: the document does not contain the elements of the shadow roots).
   *
   * @param {String} argString
   * @param {Node} [node] The node where the HTML was inserted.
   */
  function nunilParseArgToStyle(argString, node) {
    var scope = document;
    if (node && typeof node.getRootNode === "function" && typeof ShadowRoot === "function") {
      var root = node.getRootNode();
      if (root instanceof ShadowRoot) {
        scope = root;
      }
    }
    var NodeList = scope.querySelectorAll("[" + argString + "]");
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
   * Check if nonce is used for external <script>
   *
   * @returns {boolean}
   */
  function nunilCheckExternalScriptNonce() {
    if (nunilScript && nunilScript.hasAttribute("nonce")) {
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
    // document.currentScript is null when this file runs as a module, through eval() (some
    // tools that delay or combine the scripts) or in a shadow root: until 1.4.0 the script
    // stopped here with a TypeError, and no inline style set by the scripts was applied.
    if (nunilScript && nunilScript.hasAttribute("nonce")) {
      scriptNonce = nunilScript.getAttribute("nonce");
      if ("" === scriptNonce) {
        scriptNonce = nunilScript.nonce;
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
   * The nonce to the <script> written with document.write() and writeln(), with the option
   * nonce_document_write (data-nunil-write-nonce="1"; since 1.4.0)
   *
   * These scripts are inserted by the parser: 'strict-dynamic' does not allow them, so they
   * run only with a nonce. Until 1.4.0 they always received it, as the <script> in the HTML of
   * innerHTML, outerHTML and insertAdjacentHTML(), which the browser never runs (jQuery runs
   * them again by creating new elements with appendChild(): with 'strict-dynamic' the browser
   * allows them, and no-unsafe-inline-strict-dynamic.js gives them the nonce for the browsers
   * that do not support it).
   *
   * @param {string} html
   * @returns {string}
   */
  function nunilWriteScriptNonce(html) {
    if ("1" !== nunilModes.nunilWriteNonce) {
      return html;
    }
    return nunilMaybeSetScriptNonce(html);
  }

  /**
   * Function used in injection sinks overriders.
   *
   * No integrity attribute is added to the <script> and <link> added by the scripts. Until
   * 1.3.x nunilMaybeSetScriptIntegrity() and nunilMaybeSetLinkIntegrity() passed an async
   * function to String.replace(), which wrote "[object Promise]" in place of every <script>
   * and stylesheet <link> of the HTML. Until 1.4.0 nunilRemoteDigest() downloaded again the
   * scripts and stylesheets inserted with appendChild() and insertBefore() and set the hash
   * of what it received as their integrity, after the insertion: the browser had already
   * started the request, so the attribute had no effect (with a hash in the policy the script
   * was blocked anyway), and a hash computed in the page on the downloaded file checks nothing.
   *
   * @param {string} replaced
   * @returns string
   */
  function nunilHtmlReplace(replaced) {
    replaced = nunilMarkHtmlStyles(String(replaced));
    replaced = nunilMaybeSetStyleNonce(replaced);
    replaced = nunilMaybeSetLinkNonce(replaced);

    return replaced;
  }

  /**
   * HTML documents created by scripts as blob: URLs (since 1.4.0)
   *
   * A document loaded from a blob: URL (for example the canvas of the block editor, an iframe
   * whose HTML is built by @wordpress/block-editor with new Blob([html], {type: "text/html"}))
   * inherits the policy of the page that created it, but its HTML does not pass through the
   * plugin, and the methods replaced here belong to the window of the page, not to the window
   * of the iframe. So the <style>, <link> and <script> of its HTML had no nonce, and the <style>
   * added later to the iframe by the scripts of the page (the components, React) were blocked.
   *
   * The constructor Blob is wrapped: in a text/html Blob made only of strings, the <style> and
   * <link> receive the nonce as in the HTML of document.write(), the <script> only with the
   * option nonce_document_write (they are written by a script in a new document, as with
   * document.write(); 'strict-dynamic' does not allow them), and a copy of this script (and of
   * no-unsafe-inline-strict-dynamic.js, if loaded) is put at the start of <head>, with the
   * attributes of their tags in the page: it runs first in the new document and replaces its
   * methods. URL.createObjectURL() cannot be used: the content of a Blob cannot be read
   * synchronously.
   *
   * The policy checks also the inline styles of that HTML, and no nonce can allow its style
   * attributes. So the style attributes become data-nunil-style and, with the inline styles by
   * hash, the <style> are left empty (allowed by the hash of the empty string) with their CSS in
   * data-nunil-blob-css: the copy of this script applies both through the CSSOM while the
   * document is parsed (nunilApplyBlobStyles()).
   */

  /**
   * The <script> of this file, for the documents created as blob: (attributes and nonce now:
   * the browser hides the nonce attribute after the start).
   *
   * @type {string}
   */
  const nunilSelfTag = nunilScriptTag(nunilScript);

  /**
   * A <script> tag with the attributes of a script of the page and its nonce.
   *
   * @param {(HTMLScriptElement|null)} script
   * @returns {string} "" without the script.
   */
  function nunilScriptTag(script) {
    if (!script || !script.src) {
      return "";
    }
    const escape = nunilEscapeAttribute;
    let tag = "<script src=\"" + escape(script.src) + "\"";
    Array.from(script.attributes).forEach(function(attribute) {
      const name = attribute.name.toLowerCase();
      if ("src" !== name && "nonce" !== name) {
        tag += " " + attribute.name + "=\"" + escape(attribute.value) + "\"";
      }
    });
    const nonce = script.nonce || script.getAttribute("nonce");
    if (nonce) {
      tag += " nonce=\"" + escape(nonce) + "\"";
    }
    return tag + "></script>";
  }

  /**
   * The HTML of a document created as blob:, with the nonces and the scripts of the plugin.
   *
   * @param {string} html
   * @returns {string}
   */
  function nunilBlobHtml(html) {
    html = nunilBlobParts(html, "" !== nunilSelfTag);
    return nunilWithCopy(html);
  }

  /**
   * The tags of the copy of this script (and of the emulation of 'strict-dynamic', if loaded) for
   * a new document; data-nunil-copy tells the copy to apply the styles moved to attributes.
   *
   * @returns {string} "" without the tag of this script.
   */
  function nunilCopyTags() {
    if ("" === nunilSelfTag) {
      return "";
    }
    const self = /\sdata-nunil-copy=/.test(nunilSelfTag) ? nunilSelfTag : nunilSelfTag.replace(/^<script/, "<script data-nunil-copy=\"1\"");
    return self + nunilScriptTag(document.getElementById("no-unsafe-inline_strict_dynamic-js"));
  }

  /**
   * HTML with the copy of this script at its start.
   *
   * @param {string} html
   * @returns {string}
   */
  function nunilWithCopy(html) {
    const scripts = nunilCopyTags();
    if ("" === scripts) {
      return html;
    }
    // After <meta charset>, which must stay in the first 1024 bytes; otherwise after <head>,
    // after <html> or at the start (after the doctype).
    const places = [/<meta\s[^>]*charset[^>]*>/i, /<head(?:\s[^>]*)?>/i, /<html(?:\s[^>]*)?>/i, /<!doctype[^>]*>/i];
    for (let i = 0; i < places.length; i++) {
      const match = places[i].exec(html);
      if (match) {
        const end = match.index + match[0].length;
        return html.slice(0, end) + scripts + html.slice(end);
      }
    }
    return scripts + html;
  }

  /**
   * Escapes a value for a double-quoted attribute.
   *
   * @param {string} value
   * @returns {string}
   */
  function nunilEscapeAttribute(value) {
    return String(value).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
  }

  /**
   * A start tag with its attributes (values may contain ">").
   */
  const nunilStartTagSource = "<[a-zA-Z][^\\s/>]*(?:\\s+[^\\s\"'>/=]+(?:\\s*=\\s*(?:\"[^\"]*\"|'[^']*'|[^\\s\"'=<>`]+))?)*\\s*/?>";

  /**
   * The parts of an HTML document: <script> elements, <style> elements, comments, start tags.
   */
  const nunilBlobPartsReg = new RegExp("(<script\\b[\\s\\S]*?</script\\s*>)|(<style\\b[^>]*>)([\\s\\S]*?)(</style\\s*>)|(<!--[\\s\\S]*?-->)|(" + nunilStartTagSource + ")", "gi");

  /**
   * The attributes of a start tag.
   */
  const nunilAttributeReg = /(\s+)([^\s"'>/=]+)(\s*=\s*(?:"[^"]*"|'[^']*'|[^\s"'=<>`]+))?/g;

  /**
   * The HTML of a document created as blob:, part by part (the content of <script>, <style> and
   * comments is never read as tags): nonces of <script> (option nonce_document_write), <style> and
   * <link>; with the copy of this script, the style attributes and, with the inline styles by hash,
   * the content of the <style> moved to attributes.
   *
   * @param {string} html
   * @param {boolean} convert Whether the copy of this script will apply the moved styles.
   * @returns {string}
   */
  function nunilBlobParts(html, convert) {
    return html.replace(nunilBlobPartsReg, function(match, script, styleOpen, styleContent, styleClose, comment, tag) {
      if (script) {
        return nunilWriteScriptNonce(script);
      }
      if (styleOpen) {
        if (convert && nunilConvertStyles && !nunilNonceReg.test(styleOpen) && "" !== styleContent.trim()) {
          return styleOpen.replace(/^<style/i, "<style data-nunil-blob-css=\"" + nunilEscapeAttribute(styleContent) + "\"") + styleClose;
        }
        return nunilMaybeSetStyleNonce(match);
      }
      if (tag) {
        if (convert) {
          tag = tag.replace(nunilAttributeReg, function(attribute, space, name, value) {
            return "style" === name.toLowerCase() && value ? space + "data-nunil-style" + value : attribute;
          });
        }
        return /^<link[\s/>]/i.test(tag) ? nunilMaybeSetLinkNonce(tag) : tag;
      }
      return match;
    });
  }

  /**
   * In a document created by a script (this script is its copy), applies the styles moved to
   * attributes by nunilBlobParts(), in root (root included).
   *
   * @param {Node} root
   */
  function nunilApplyBlobStyles(root) {
    if (!root || typeof root.querySelectorAll !== "function") {
      return;
    }
    const styles = Array.from(root.querySelectorAll("style[data-nunil-blob-css]"));
    if (root.nodeType === Node.ELEMENT_NODE && root.matches("style[data-nunil-blob-css]")) {
      styles.unshift(root);
    }
    styles.forEach(function(style) {
      const css = style.getAttribute("data-nunil-blob-css");
      style.removeAttribute("data-nunil-blob-css");
      if (nunilIsConvertibleStyle(style)) {
        nunilSetStyleText(style, css);
      }
    });
    nunilApplyDataStyle(root);
  }

  if (nunilScript && "1" === nunilScript.getAttribute("data-nunil-copy") && nunilScript.ownerDocument === document && typeof MutationObserver === "function") {
    // The elements are applied as the parser adds them, before the first rendering.
    const nunilBlobObserver = new MutationObserver(function(records) {
      records.forEach(function(record) {
        record.addedNodes.forEach(function(node) {
          if (node.nodeType === Node.ELEMENT_NODE) {
            nunilApplyBlobStyles(node);
          }
        });
      });
    });
    nunilBlobObserver.observe(document, { childList: true, subtree: true });
    document.addEventListener("DOMContentLoaded", function() {
      nunilApplyBlobStyles(document);
      nunilBlobObserver.disconnect();
    });
  }

  /**
   * Same-origin iframes written with document.write() (since 1.4.0)
   *
   * An iframe without src (about:blank) inherits the policy of the page, and a script of the page
   * can write its HTML: TinyMCE, the classic editor of WordPress, writes the HTML of its iframe
   * with doc.open(); doc.write(editor.iframeHTML); doc.close() and then adds its <style> with
   * the methods of that document, which are not the ones replaced in the page. The first time a
   * script reads contentWindow or contentDocument of an iframe whose document is about:blank and
   * of the same origin, open(), write() and writeln() of that document are replaced: the first
   * call installs this script in the window of the iframe (nunilFixStyle() with its globals) and
   * then runs the method, now replaced. A script loaded in the iframe could not do it: an external
   * script written with document.write() runs only after it is loaded, while the page reads the
   * written document at once. Waiting for the first open()/write() leaves alone the iframes that
   * load a page (that page has its own policy and its own copy of this script): document.open()
   * ends the initial about:blank, so a later navigation gets a new window.
   *
   * An iframe without src (or with src="about:blank") and without srcdoc will never load a page:
   * it is installed at once, so that also the iframes filled only with the methods of the DOM
   * are covered. Left: a script that reads the iframe and only then sets its src to a page of
   * the same origin (the window of the initial about:blank is kept by that navigation).
   *
   * The iframes are prepared also when they are inserted in the document (by the methods
   * replaced here, or in the HTML of the page at DOMContentLoaded): a script can reach their
   * window through window.frames or by name, which cannot be intercepted (since 1.4.0).
   *
   * Not covered: srcdoc, the emulation of 'strict-dynamic' in the iframes.
   */

  /**
   * The documents of the iframes already prepared.
   *
   * @type {WeakSet<Document>}
   */
  const nunilFrameDocuments = new WeakSet();

  /**
   * Prepares the document of a same-origin about:blank iframe.
   *
   * @param {(Window|null)} frame
   * @param {Element} iframe The <iframe> element.
   */
  function nunilPrepareFrame(frame, iframe) {
    const doc = frame ? frame.document : null;
    if (!doc || doc === document || nunilFrameDocuments.has(doc) || "about:blank" !== doc.URL) {
      return;
    }
    nunilFrameDocuments.add(doc);
    const src = iframe.getAttribute("src");
    if (!iframe.hasAttribute("srcdoc") && (null === src || "" === src.trim() || "about:blank" === src.trim().toLowerCase())) {
      if (!frame.nunilFixStyleInstalled) {
        nunilFixStyle(frame, nunilScript);
      }
      return;
    }
    const names = ["open", "write", "writeln"];
    names.forEach(function(name) {
      Object.defineProperty(doc, name, {
        configurable: true,
        writable: true,
        value: function() {
          names.forEach(function(item) {
            delete doc[item];
          });
          if (frame.document === doc && !frame.nunilFixStyleInstalled) {
            nunilFixStyle(frame, nunilScript);
          }
          return doc[name].apply(doc, arguments);
        }
      });
    });
  }

  /**
   * Prepares the iframes of a node just inserted (the node itself or its descendants).
   *
   * Reading contentWindow runs nunilPrepareFrame() (replaced getter below).
   *
   * @param {Node} node
   */
  function nunilPrepareFramesIn(node) {
    nunilPrepareFrames(nunilFramesIn(node));
  }

  /**
   * The iframes of a node: the node itself or its descendants.
   *
   * @param {Node} node
   * @returns {Element[]}
   */
  function nunilFramesIn(node) {
    if (!node || typeof node.querySelectorAll !== "function") {
      return [];
    }
    return "iframe" === node.localName ? [node] : Array.prototype.slice.call(node.querySelectorAll("iframe"));
  }

  /**
   * Prepares the iframes in the document.
   *
   * @param {Element[]} frames
   */
  function nunilPrepareFrames(frames) {
    frames.forEach(function(iframe) {
      if (iframe.isConnected) {
        void iframe.contentWindow;
      }
    });
  }

  if ("loading" === document.readyState) {
    document.addEventListener("DOMContentLoaded", function() {
      nunilPrepareFramesIn(document);
    });
  } else {
    setTimeout(function() {
      nunilPrepareFramesIn(document);
    }, 0);
  }

  [["contentWindow", function(value) {
    return value;
  }], ["contentDocument", function(value) {
    return value ? value.defaultView : null;
  }]].forEach(function(item) {
    const descriptor = Object.getOwnPropertyDescriptor(HTMLIFrameElement.prototype, item[0]);
    if (!descriptor || typeof descriptor.get !== "function") {
      return;
    }
    Object.defineProperty(HTMLIFrameElement.prototype, item[0], {
      configurable: true,
      enumerable: descriptor.enumerable,
      get: function() {
        const value = descriptor.get.call(this);
        try {
          nunilPrepareFrame(item[1](value), this);
        } catch {
          // An iframe of another origin.
        }
        return value;
      }
    });
  });

  if (typeof window.Blob === "function" && typeof Proxy === "function" && typeof Reflect === "object") {
    window.Blob = new Proxy(window.Blob, {
      construct: function(target, args, newTarget) {
        const parts = args[0];
        const options = args[1];
        const type = (options && typeof options === "object" && typeof options.type === "string") ? options.type.toLowerCase() : "";
        if (/^text\/html(?:\s*;|$)/.test(type) && Array.isArray(parts) && parts.length > 0 && parts.every(function(part) {
          return typeof part === "string";
        })) {
          args = [[nunilBlobHtml(parts.join(""))]].concat(Array.prototype.slice.call(args, 1));
        }
        return Reflect.construct(target, args, newTarget);
      }
    });
  }

  // Kept as globals of the window, as before 1.4.0 (used by the browser tests).
  window.nativeAppendChild = nativeAppendChild;
  window.nativeInsertBefore = nativeInsertBefore;
  window.nativeSetAttribute = nativeSetAttribute;
  window.nunilWriteScriptNonce = nunilWriteScriptNonce;
}

nunilFixStyle(window, document.currentScript);
