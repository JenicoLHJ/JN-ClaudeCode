/* ═══════════════════════════════════════════════════════════════
   JN-ClaudeCode · console.js — signed-in dashboard
   Account · OTA panel + heartbeat feed · config generator · logout
   ═══════════════════════════════════════════════════════════════ */
(function () {
  "use strict";

  function $(s) { return document.querySelector(s); }
  function t(k, v) { return window.JN ? JN.t(k, v) : k; }
  var beatData = null;

  function fmtDate(s) {
    if (!s) return "—";
    var d = new Date(String(s).replace(" ", "T"));
    if (isNaN(d.getTime())) return String(s);
    return d.toLocaleString();
  }

  /* ---------- session rendering ---------- */
  function renderSession(user) {
    var gate = $("#gateView"), dash = $("#dashView");
    if (!gate || !dash) return;
    if (!user) { gate.style.display = ""; dash.style.display = "none"; return; }
    gate.style.display = "none";
    dash.style.display = "";
    var name = user.name || user.email || "";
    var wn = $("#welcomeName");
    if (wn) wn.textContent = name ? " · " + name : "";
    $("#userName").textContent = name || "—";
    $("#userMeta").textContent = user.email || "";
    var av = $("#userAvatar");
    if (user.avatar) {
      av.textContent = "";
      var img = document.createElement("img");
      img.src = user.avatar;
      img.alt = "";
      img.referrerPolicy = "no-referrer";
      av.appendChild(img);
    } else {
      av.textContent = (name || "J").trim().charAt(0).toUpperCase();
    }
    $("#kvMethod").textContent = user.auth_type === "jnid" ? t("console.identity") : t("console.email_method");
    $("#kvSince").textContent = fmtDate(user.created_at);
    $("#kvLast").textContent = fmtDate(user.last_login_at);
    if (beatData) renderOta(beatData);
  }

  /* ---------- OTA panel ---------- */
  function renderOta(d) {
    if (!d) return;
    var cur = $("#otaCur"), lat = $("#otaLat");
    if (cur) cur.textContent = d.current ? "v" + d.current : "—";
    if (lat) lat.textContent = d.latest ? "v" + d.latest : "—";
  }

  function feedPlaceholder() {
    var feed = $("#otaFeed");
    if (!feed) return;
    if (!feed.children.length) {
      var d = document.createElement("div");
      d.className = "t";
      d.id = "feedEmpty";
      d.textContent = t("console.feed_empty");
      feed.appendChild(d);
    }
  }

  function feedLine(d) {
    var feed = $("#otaFeed");
    if (!feed) return;
    var empty = $("#feedEmpty");
    if (empty && empty.parentNode) empty.parentNode.removeChild(empty);
    var now = new Date();
    function p(n) { return ("0" + n).slice(-2); }
    var line = document.createElement("div");
    var ts = document.createElement("span");
    ts.className = "t";
    ts.textContent = p(now.getHours()) + ":" + p(now.getMinutes()) + ":" + p(now.getSeconds());
    var mark = document.createElement("span");
    var rest = document.createElement("span");
    if (d && d.ok) {
      if (d.latest && d.current && d.latest !== d.current) {
        mark.textContent = "▲ "; mark.className = "warn";
        rest.textContent = t("ota.update_available") + " v" + d.latest;
      } else if (d.status === "stale" || d.status === "unreachable") {
        mark.textContent = "! "; mark.className = "warn";
        rest.textContent = t("ota.stale");
      } else {
        mark.textContent = "✓ "; mark.className = "ok";
        rest.textContent = (d.current ? "v" + d.current : "") + " · " + t("ota.up_to_date");
      }
    } else {
      mark.textContent = "! "; mark.className = "warn";
      rest.textContent = t("err.network");
    }
    line.appendChild(ts);
    line.appendChild(mark);
    line.appendChild(rest);
    feed.insertBefore(line, feed.firstChild);
    while (feed.children.length > 60) feed.removeChild(feed.lastChild);
  }

  /* ---------- config generator ---------- */
  function bindConfig() {
    var sel = $("#cfgProvider");
    if (!sel) return;
    sel.addEventListener("change", function () {
      var custom = this.value === "custom";
      $("#cfgUrlField").style.display = custom ? "" : "none";
      $("#cfgTokenField").style.display = custom ? "" : "none";
    });
    $("#cfgGenBtn").addEventListener("click", function () {
      var obj;
      if (sel.value === "custom") {
        var url = ($("#cfgUrl").value || "").trim() || "https://your-gateway.example.com";
        var tok = ($("#cfgToken").value || "").trim() || "PASTE_YOUR_TOKEN";
        obj = { env: { ANTHROPIC_BASE_URL: url, ANTHROPIC_AUTH_TOKEN: tok } };
      } else {
        obj = { env: { ANTHROPIC_API_KEY: "PASTE_YOUR_ANTHROPIC_API_KEY" } };
      }
      $("#cfgCode").textContent = JSON.stringify(obj, null, 2);
      $("#cfgOut").style.display = "";
    });
    $("#cfgCopyBtn").addEventListener("click", function () {
      var text = $("#cfgCode").textContent;
      var btn = this;
      function done() {
        var old = btn.textContent;
        btn.textContent = t("console.copied");
        setTimeout(function () { btn.textContent = old; }, 1400);
      }
      function fallback() {
        try {
          var range = document.createRange();
          range.selectNodeContents($("#cfgCode"));
          var s = window.getSelection();
          s.removeAllRanges();
          s.addRange(range);
          document.execCommand("copy");
          done();
        } catch (e) {}
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(fallback);
      } else fallback();
    });
  }

  /* ---------- OTA check-now + logout ---------- */
  function bindOta() {
    var btn = $("#otaCheckBtn");
    if (!btn) return;
    btn.addEventListener("click", function () {
      btn.disabled = true;
      var p = window.JN ? JN.api("api/heartbeat.php") : fetch("api/heartbeat.php").then(function (r) { return r.json(); });
      p.then(function (d) { beatData = d; renderOta(d); feedLine(d); })
        .catch(function () { feedLine({ ok: false }); })
        .then(function () { btn.disabled = false; });
    });
  }

  function bindLogout() {
    var btn = $("#logoutBtn");
    if (!btn) return;
    btn.addEventListener("click", function () {
      var p = window.JN ? JN.api("api/logout.php", { method: "POST" }) : fetch("api/logout.php", { method: "POST" });
      p.then(function () { location.reload(); }).catch(function () { location.reload(); });
    });
  }

  /* ---------- events ---------- */
  document.addEventListener("jn:session", function (e) { renderSession(e.detail.user); });
  document.addEventListener("jn:beat", function (e) { beatData = e.detail; renderOta(e.detail); feedLine(e.detail); });
  document.addEventListener("jn:lang", function () {
    feedPlaceholder();
    if (window.JN && JN.session) renderSession(JN.session);
  });
  document.addEventListener("jn:ready", function () { feedPlaceholder(); });

  bindConfig();
  bindOta();
  bindLogout();
})();
