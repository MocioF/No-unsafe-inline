/**
 * Emulation of 'strict-dynamic' for the browsers that do not support it (since 1.4.0)
 *
 * Loaded only with the options use_strict-dynamic and emulate_strict-dynamic and with nonces
 * for the scripts. The browsers that support 'strict-dynamic' (CSP3) allow the <script> added
 * by allowed scripts without a nonce; the browsers that support only CSP2 (as Safari before
 * 15.4) ignore 'strict-dynamic' and need the nonce: this script gives it to the <script>
 * added with appendChild(), insertBefore(), append(), prepend(), before(), after(),
 * replaceWith(), replaceChildren(), replaceChild() and insertAdjacentElement() (alone, in a
 * fragment or in an element), the
 * external ones with nonces for external scripts (data-nunil-script-src="nonce"), the inline
 * ones with nonces for inline scripts (data-nunil-inline="nonce"). In the other browsers it
 * changes nothing. Not to the <script> written with document.write(), which 'strict-dynamic'
 * does not allow either (option nonce_document_write, in no-unsafe-inline-fix-style.js).
 *
 * It runs just after no-unsafe-inline-fix-style.js, when present, and wraps the methods that
 * the latter has already replaced.
 *
 * Until 1.3.x no-unsafe-inline-fix-style.js gave the nonce to these scripts also without
 * 'strict-dynamic', emulating it in every browser (and allowing what a script loaded from data
 * that an attacker controls).
 */
(function() {
  "use strict";
  const current = document.currentScript;
  const modes = (current && current.dataset) ? current.dataset : {};
  let nonce = current ? (current.nonce || current.getAttribute("nonce") || "") : "";
  if ("" === nonce) {
    // External scripts by hash and inline scripts by nonce: the nonce of the inline scripts.
    const withNonce = document.querySelector("script[nonce]");
    nonce = withNonce ? (withNonce.nonce || withNonce.getAttribute("nonce") || "") : "";
  }
  const external = "nonce" === modes.nunilScriptSrc;
  const inline = "nonce" === modes.nunilInline;
  if ("" === nonce || (!external && !inline)) {
    return;
  }

  /**
   * Gives the nonce to a <script>, if its kind uses nonces.
   *
   * @param {Element} script
   */
  function giveNonce(script) {
    if (script.hasAttribute("nonce")) {
      return;
    }
    if (script.hasAttribute("src") ? external : inline) {
      script.setAttribute("nonce", nonce);
    }
  }

  /**
   * The <script> in the inserted node (node included).
   *
   * @param {*} node
   */
  function handle(node) {
    if (node instanceof HTMLScriptElement) {
      giveNonce(node);
    } else if (node && typeof node.querySelectorAll === "function") {
      node.querySelectorAll("script").forEach(giveNonce);
    }
  }

  const nativeAppendChild = Element.prototype.appendChild;
  Element.prototype.appendChild = function() {
    handle(arguments[0]);
    return nativeAppendChild.apply(this, arguments);
  };

  const nativeInsertBefore = Element.prototype.insertBefore;
  Element.prototype.insertBefore = function() {
    handle(arguments[0]);
    return nativeInsertBefore.apply(this, arguments);
  };

  /**
   * The other methods that insert nodes: the nodes among their arguments.
   *
   * @param {Object} proto
   * @param {string} name
   * @param {function(Array): Array} inserted
   */
  function wrap(proto, name, inserted) {
    const native = proto && proto[name];
    if (typeof native !== "function") {
      return;
    }
    proto[name] = function() {
      inserted(Array.from(arguments)).forEach(handle);
      return native.apply(this, arguments);
    };
  }
  const all = function(args) {
    return args;
  };
  ["append", "prepend", "replaceChildren", "before", "after", "replaceWith"].forEach(function(name) {
    wrap(Element.prototype, name, all);
  });
  ["before", "after", "replaceWith"].forEach(function(name) {
    if (typeof CharacterData !== "undefined") {
      wrap(CharacterData.prototype, name, all);
    }
  });
  wrap(Node.prototype, "replaceChild", function(args) {
    return args.slice(0, 1);
  });
  wrap(Element.prototype, "insertAdjacentElement", function(args) {
    return args.slice(1, 2);
  });
})();
