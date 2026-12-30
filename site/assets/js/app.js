/* ═══════════════════════════════════════════════════════════════
   JN-ClaudeCode · app.js
   Nav · language switcher · mobile drawer · auth modal · session
   All user-visible strings flow through JNI18N — no hard-coded text.
   ═══════════════════════════════════════════════════════════════ */
(function () {
  "use strict";

  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function t(k, v) { return window.JNI18N ? JNI18N.t(k, v) : k; }

  var session = null;
  var modal = null;
  var lastFocus = null;
  var cooldownTimer = null;

  /* ---------- tiny API helper ---------- */
  function api(path, opts) {
    opts = opts || {};
    var init = { method: opts.method || "GET", credentials: "same-origin", headers: {} };
    if (opts.body) {
      init.headers["Content-Type"] = "application/json";
      init.body = JSON.stringify(opts.body);
    }
    return fetch(path, init).then(function (res) {
      return res.json().catch(function () { return { ok: false, code: "err.server" }; });
    });
  }

  /* ---------- language ---------- */
  function buildLangMenu() {
    var menu = $("#langMenu");
    if (!menu) return;
    menu.innerHTML = "";
    JNI18N.LANGS.forEach(function (l) {
      var b = document.createElement("button");
      b.className = "lang-item" + (l.code === JNI18N.lang ? " active" : "");
      b.setAttribute("role", "menuitem");
      var nameSpan = document.createElement("span");
      nameSpan.textContent = l.name;
      var codeSpan = document.createElement("span");
      codeSpan.className = "code";
      codeSpan.textContent = l.code;
      b.appendChild(nameSpan);
      b.appendChild(codeSpan);
      b.addEventListener("click", function () {
        JNI18N.setLang(l.code).then(function () {
          closeLang();
          updateLangLabel();
        });
      });
      menu.appendChild(b);
    });
  }

  function updateLangLabel() {
    var el = $("#langCurrent");
    if (!el) return;
    var cur = null;
    JNI18N.LANGS.forEach(function (l) { if (l.code === JNI18N.lang) cur = l; });
    el.textContent = cur ? cur.name : JNI18N.lang;
  }

  function bindLang() {
    var wrap = $("#langWrap"), btn = $("#langBtn");
    if (!wrap || !btn) return;
    btn.addEventListener("click", function (e) {
      e.stopPropagation();
      var open = wrap.classList.toggle("open");
      btn.setAttribute("aria-expanded", open ? "true" : "false");
    });
    document.addEventListener("click", function () { closeLang(); });
  }

  function closeLang() {
    var wrap = $("#langWrap"), btn = $("#langBtn");
    if (wrap) wrap.classList.remove("open");
    if (btn) btn.setAttribute("aria-expanded", "false");
  }

  /* ---------- mobile drawer ---------- */
  function bindDrawer() {
    var burger = $("#navBurger"), drawer = $("#drawer"), overlay = $("#drawerOverlay"), close = $("#drawerClose");
    if (!burger || !drawer) return;
    function open() { drawer.classList.add("open"); if (overlay) overlay.classList.add("open"); }
    function shut() { drawer.classList.remove("open"); if (overlay) overlay.classList.remove("open"); }
    burger.addEventListener("click", open);
    if (overlay) overlay.addEventListener("click", shut);
    if (close) close.addEventListener("click", shut);
    $$("a", drawer).forEach(function (a) { a.addEventListener("click", shut); });
  }

  /* ---------- auth modal ---------- */
  function mapErr(code) {
    if (!code) return t("err.unknown");
    var key = String(code).indexOf("err.") === 0 ? String(code) : "err." + String(code);
    var v = t(key);
    return v === key ? t("err.unknown") : v;
  }

  function openModal(preset) {
    modal = modal || $("#authModal");
    if (!modal) return;
    lastFocus = document.activeElement;
    modal.classList.add("open");
    modal.setAttribute("aria-hidden", "false");
    document.body.style.overflow = "hidden";
    if (preset === "email") switchTab("email");
    var err = new URLSearchParams(location.search).get("auth_error");
    if (err) {
      switchTab("jnid");
      setMsg(err, "err");
      history.replaceState(null, "", location.pathname + location.search.replace(/[?&]auth_error=[^&]*/, "").replace(/[?&]&/, "?") + location.hash);
    }
    var email = $("#authEmail");
    if (email) setTimeout(function () { email.focus(); }, 240);
  }

  function closeModal() {
    if (!modal) modal = $("#authModal");
    if (!modal) return;
    modal.classList.remove("open");
    modal.setAttribute("aria-hidden", "true");
    document.body.style.overflow = "";
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  function switchTab(which) {
    $("#tabJnid").classList.toggle("active", which === "jnid");
    $("#tabEmail").classList.toggle("active", which === "email");
    $("#paneJnid").classList.toggle("active", which === "jnid");
    $("#paneEmail").classList.toggle("active", which === "email");
  }

  var lastMsgKey = null, lastMsgKind = null;

  /* Store the i18n KEY (not the rendered text) so a live language switch
     re-translates the visible message — never leaving a mixed-language UI. */
  function setMsg(key, kind) {
    lastMsgKey = key || null;
    lastMsgKind = kind || null;
    var el = $("#authMsg");
    if (!el) return;
    el.textContent = key ? mapErr(key) : "";
    el.className = "auth-msg" + (kind ? " " + kind : "");
  }

  function nextTarget() {
    return document.body.dataset.page === "console" ? "console.html" : "console.html";
  }

  function bindAuth() {
    var signIn = $("#navSignIn");
    var drawerSignIn = $("#drawerSignIn");
    var gateBtn = $("#gateSignIn");
    [signIn, drawerSignIn, gateBtn].forEach(function (b) {
      if (b) b.addEventListener("click", function (e) { if (b.tagName !== "A" || b.getAttribute("href") === "#" || !b.dataset.nav) { e.preventDefault(); openModal(); } });
    });
    var closeBtn = $("#authClose");
    if (closeBtn) closeBtn.addEventListener("click", closeModal);
    var overlay = $("#authModal");
    if (overlay) overlay.addEventListener("click", function (e) { if (e.target === overlay) closeModal(); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") { closeModal(); closeLang(); } });

    $("#tabJnid").addEventListener("click", function () { switchTab("jnid"); });
    $("#tabEmail").addEventListener("click", function () { switchTab("email"); });

    var jnidBtn = $("#jnidBtn");
    if (jnidBtn) jnidBtn.addEventListener("click", function () {
      location.href = "api/jnid_login.php?next=" + encodeURIComponent(nextTarget());
    });

    var sendBtn = $("#sendCodeBtn");
    if (sendBtn) sendBtn.addEventListener("click", sendCode);
    var verifyBtn = $("#verifyBtn");
    if (verifyBtn) verifyBtn.addEventListener("click", verifyCode);
    var codeInput = $("#authCode");
    if (codeInput) {
      codeInput.addEventListener("input", function () { verifyBtn.disabled = this.value.trim().length < 4; });
      codeInput.addEventListener("keydown", function (e) { if (e.key === "Enter") verifyCode(); });
    }
    var emailInput = $("#authEmail");
    if (emailInput) emailInput.addEventListener("keydown", function (e) { if (e.key === "Enter") sendCode(); });
  }

  function sendCode() {
    var input = $("#authEmail");
    var email = input.value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) { setMsg("err.invalid_email", "err"); return; }
    var key = "jn-code-at-" + email;
    var last = parseInt(localStorage.getItem(key) || "0", 10);
    var wait = Math.ceil((last + 60000 - Date.now()) / 1000);
    if (wait > 0) { setMsg("err.send_wait", "err"); startCooldown(wait); return; }

    var btn = $("#sendCodeBtn");
    btn.disabled = true;
    btn.textContent = t("auth.sending");
    api("api/send_code.php", { method: "POST", body: { email: email } }).then(function (res) {
      btn.disabled = false;
      btn.textContent = t("auth.send_code");
      if (res && res.ok) {
        try { localStorage.setItem(key, String(Date.now())); } catch (e) {}
        $("#codeField").style.display = "";
        $("#authCode").value = "";
        $("#verifyBtn").disabled = true;
        setMsg("auth.sent_ok", "ok");
        startCooldown(60);
        setTimeout(function () { $("#authCode").focus(); }, 80);
      } else {
        setMsg((res && res.code) || "err.unknown", "err");
        if (res && res.code === "err.send_wait") startCooldown(res.retry_after || 60);
      }
    }).catch(function () {
      btn.disabled = false;
      btn.textContent = t("auth.send_code");
      setMsg("err.network", "err");
    });
  }

  var cooldownLeft = 0;

  function paintCooldown() {
    var btn = $("#sendCodeBtn");
    if (!btn) return;
    if (cooldownLeft > 0) {
      btn.disabled = true;
      btn.textContent = t("auth.resend", { n: cooldownLeft });
    } else {
      btn.disabled = false;
      btn.textContent = t("auth.send_code");
    }
  }
  function refreshCooldownLabel() { paintCooldown(); }

  function startCooldown(sec) {
    if (cooldownTimer) clearInterval(cooldownTimer);
    cooldownLeft = Math.max(1, sec | 0);
    paintCooldown();
    cooldownLeft--;
    cooldownTimer = setInterval(function () {
      paintCooldown();
      if (cooldownLeft <= 0) { clearInterval(cooldownTimer); cooldownTimer = null; }
      cooldownLeft--;
    }, 1000);
  }

  function verifyCode() {
    var email = $("#authEmail").value.trim();
    var code = $("#authCode").value.trim();
    if (!code) { setMsg("err.code_required", "err"); return; }
    var btn = $("#verifyBtn");
    btn.disabled = true;
    btn.textContent = t("auth.verifying");
    api("api/verify_code.php", { method: "POST", body: { email: email, code: code } }).then(function (res) {
      if (res && res.ok) {
        location.href = nextTarget();
      } else {
        btn.disabled = false;
        btn.textContent = t("auth.verify");
        setMsg((res && res.code) || "err.unknown", "err");
      }
    }).catch(function () {
      btn.disabled = false;
      btn.textContent = t("auth.verify");
      setMsg("err.network", "err");
    });
  }

  /* ---------- session ---------- */
  function refreshSession() {
    return api("api/me.php").then(function (res) {
      session = res && res.ok ? res.user : null;
      renderAuthUI();
      document.dispatchEvent(new CustomEvent("jn:session", { detail: { user: session } }));
      return session;
    }).catch(function () {
      session = null;
      renderAuthUI();
      return null;
    });
  }

  function renderAuthUI() {
    var slot = $("#navAuthSlot");
    if (slot) {
      slot.innerHTML = "";
      if (session) {
        var acc = document.createElement("a");
        acc.className = "btn btn-ghost btn-sm";
        acc.href = "console.html";
        var label = session.name || session.email || "";
        acc.textContent = label + " · " + t("nav.console");
        slot.appendChild(acc);
        var out = document.createElement("button");
        out.className = "btn-text";
        out.style.marginInlineStart = "10px";
        out.textContent = t("nav.logout");
        out.addEventListener("click", function () {
          api("api/logout.php", { method: "POST" }).then(function () { location.reload(); });
        });
        slot.appendChild(out);
      } else {
        var b = document.createElement("button");
        b.className = "btn btn-ghost btn-sm";
        b.id = "navSignIn";
        b.textContent = t("nav.login");
        b.addEventListener("click", function () { openModal(); });
        slot.appendChild(b);
      }
    }
    var dsi = $("#drawerSignIn");
    if (dsi) {
      var nd = document.createElement("a");
      nd.id = "drawerSignIn";
      if (session) {
        nd.href = "console.html";
        nd.textContent = t("nav.console");
        nd.dataset.nav = "1";
      } else {
        nd.href = "#";
        nd.textContent = t("nav.login");
        nd.addEventListener("click", function (e) { e.preventDefault(); openModal(); });
      }
      dsi.parentNode.replaceChild(nd, dsi);
    }
  }

  /* ---------- gated links (downloads need a session) ---------- */
  function bindGated() {
    document.addEventListener("click", function (e) {
      var a = e.target && e.target.closest ? e.target.closest("a[data-gated]") : null;
      if (!a) return;
      if (session) return; /* signed in → api/download.php 302s to the real asset */
      e.preventDefault();
      openModal();
    });
  }

  /* ---------- active nav ---------- */
  function markActiveNav() {
    var page = document.body.dataset.page;
    var map = { home: "index.html", docs: "docs.html", console: "console.html" };
    var target = map[page];
    $$(".nav-link").forEach(function (a) {
      var href = (a.getAttribute("href") || "").split("#")[0];
      a.classList.toggle("active", href === target);
    });
  }

  /* ---------- boot ---------- */
  function boot() {
    bindLang();
    bindDrawer();
    bindAuth();
    bindGated();
    markActiveNav();
    JNI18N.init().then(function () {
      buildLangMenu();
      updateLangLabel();
      document.addEventListener("jn:lang", function () {
        buildLangMenu();
        updateLangLabel();
        renderAuthUI();
        if (lastMsgKey) setMsg(lastMsgKey, lastMsgKind); /* re-translate any visible message */
        if (typeof refreshCooldownLabel === "function") refreshCooldownLabel();
      });
      return refreshSession();
    }).then(function () {
      document.dispatchEvent(new CustomEvent("jn:ready"));
      if (new URLSearchParams(location.search).get("auth_error")) openModal();
    });
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot);
  else boot();

  window.JN = {
    api: api,
    t: t,
    openModal: openModal,
    closeModal: closeModal,
    refreshSession: refreshSession,
    get session() { return session; }
  };
})();
