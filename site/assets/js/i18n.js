/* ═══════════════════════════════════════════════════════════════
   JN-ClaudeCode i18n engine
   12 languages · English default · strict full replacement:
   every UI string comes from the active pack (key parity is
   enforced by scripts/check_i18n.py — no mixed-language output).
   ═══════════════════════════════════════════════════════════════ */
(function () {
  "use strict";

  var LANGS = [
    { code: "en", name: "English" },
    { code: "zh-CN", name: "简体中文" },
    { code: "zh-TW", name: "繁體中文" },
    { code: "ja", name: "日本語" },
    { code: "ko", name: "한국어" },
    { code: "es", name: "Español" },
    { code: "fr", name: "Français" },
    { code: "de", name: "Deutsch" },
    { code: "pt", name: "Português" },
    { code: "ru", name: "Русский" },
    { code: "ar", name: "العربية" },
    { code: "id", name: "Bahasa Indonesia" }
  ];
  var RTL = { ar: true };
  var DEFAULT = "en";
  var cache = {};
  var current = DEFAULT;
  var dict = {};

  function detect() {
    var saved = null;
    try { saved = localStorage.getItem("jn-lang"); } catch (e) {}
    if (saved && LANGS.some(function (l) { return l.code === saved; })) return saved;
    var nav = String(navigator.language || "en").toLowerCase();
    for (var i = 0; i < LANGS.length; i++) {
      if (LANGS[i].code.toLowerCase() === nav) return LANGS[i].code;
    }
    var prefix = nav.split("-")[0];
    for (var j = 0; j < LANGS.length; j++) {
      if (LANGS[j].code.toLowerCase().split("-")[0] === prefix) return LANGS[j].code;
    }
    return DEFAULT;
  }

  function load(code) {
    if (cache[code]) return Promise.resolve(cache[code]);
    return fetch("assets/i18n/" + code + ".json", { cache: "no-cache" })
      .then(function (res) {
        if (!res.ok) throw new Error("i18n pack load failed: " + code + " (" + res.status + ")");
        return res.json();
      })
      .then(function (json) { cache[code] = json; return json; });
  }

  function t(key, vars) {
    var s = dict[key];
    if (s == null && current !== DEFAULT && cache[DEFAULT]) s = cache[DEFAULT][key];
    if (s == null) return key;
    if (vars) {
      s = String(s).replace(/\{(\w+)\}/g, function (m, k) {
        return vars[k] != null ? String(vars[k]) : m;
      });
    }
    return s;
  }

  function applyDom() {
    document.querySelectorAll("[data-i18n]").forEach(function (el) {
      el.textContent = t(el.getAttribute("data-i18n"));
    });
    document.querySelectorAll("[data-i18n-ph]").forEach(function (el) {
      el.setAttribute("placeholder", t(el.getAttribute("data-i18n-ph")));
    });
    document.querySelectorAll("[data-i18n-title]").forEach(function (el) {
      el.setAttribute("title", el.getAttribute("data-i18n-title"));
    });
    document.querySelectorAll("[data-i18n-aria]").forEach(function (el) {
      el.setAttribute("aria-label", t(el.getAttribute("data-i18n-aria")));
    });
    var page = document.body ? document.body.getAttribute("data-page") : "";
    if (page) {
      var tt = t("meta." + page + "_title");
      if (tt && tt !== "meta." + page + "_title") document.title = tt;
      var td = t("meta." + page + "_desc");
      var m = document.querySelector('meta[name="description"]');
      if (m && td) m.setAttribute("content", td);
    }
  }

  function setLang(code) {
    var ok = LANGS.some(function (l) { return l.code === code; });
    if (!ok) code = DEFAULT;
    return load(code).then(function (pack) {
      current = code;
      dict = pack;
      try { localStorage.setItem("jn-lang", code); } catch (e) {}
      document.documentElement.lang = code;
      document.documentElement.dir = RTL[code] ? "rtl" : "ltr";
      applyDom();
      document.dispatchEvent(new CustomEvent("jn:lang", { detail: { code: code } }));
    });
  }

  function init() {
    return setLang(detect());
  }

  window.JNI18N = {
    LANGS: LANGS,
    t: t,
    setLang: setLang,
    init: init,
    get lang() { return current; },
    get dict() { return dict; }
  };
})();
