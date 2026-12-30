/* ═══════════════════════════════════════════════════════════════
   JN-ClaudeCode · ota.js — GitHub OTA heartbeat client
   Polls api/heartbeat.php every 60 seconds (server-side cached with
   ETag, so GitHub sees at most one request per minute). Renders the
   status strip and broadcasts "jn:beat" for the console feed.
   ═══════════════════════════════════════════════════════════════ */
(function () {
  "use strict";

  var INTERVAL_MS = 60000; /* 60-second heartbeat, per specification */
  var timer = null;
  var last = null;

  function $(s) { return document.querySelector(s); }
  function t(k, v) { return window.JN ? JN.t(k, v) : k; }
  function setText(el, s) { if (el) el.textContent = s; }

  function render(d) {
    var statusEl = $("#otaStatus");
    if (!statusEl) return;
    var curChip = $("#otaCurrentChip");
    var latChip = $("#otaLatestChip");
    var rel = $("#otaReleaseLink");
    var current = d.current || "";
    var latest = d.latest || "";
    setText(curChip, current ? "v" + current : "v?");
    var hasUpdate = latest && current && latest !== current;
    if (hasUpdate) {
      if (latChip) { latChip.hidden = false; latChip.textContent = "v" + latest; }
      if (rel) { rel.hidden = false; if (d.html_url) rel.href = d.html_url; }
      setText(statusEl, t("ota.update_available") + " · v" + latest);
      if (curChip) curChip.className = "ota-chip warn";
    } else {
      if (latChip) latChip.hidden = true;
      if (rel) rel.hidden = true;
      setText(statusEl, d.status === "stale" || d.status === "unreachable" ? t("ota.stale") : t("ota.up_to_date"));
      if (curChip) curChip.className = "ota-chip ok";
    }
    var title = t("ota.interval");
    if (d.checked_at) title += " · " + t("ota.last_check") + ": " + new Date(d.checked_at).toLocaleString();
    statusEl.title = title;
  }

  function beat() {
    setText($("#otaStatus"), t("ota.checking"));
    var p = window.JN ? JN.api("api/heartbeat.php") : fetch("api/heartbeat.php").then(function (r) { return r.json(); });
    return p.then(function (d) {
      last = d;
      if (d && d.ok) {
        render(d);
      } else {
        render({ current: (d && d.current) || "", latest: "", status: (d && d.status) || "stale" });
      }
      document.dispatchEvent(new CustomEvent("jn:beat", { detail: d || { status: "error" } }));
      return d;
    }).catch(function () {
      render({ current: "", latest: "", status: "stale" });
      document.dispatchEvent(new CustomEvent("jn:beat", { detail: { status: "error" } }));
    });
  }

  function start() {
    beat();
    if (timer) clearInterval(timer);
    timer = setInterval(beat, INTERVAL_MS);
  }

  document.addEventListener("jn:ready", start);
  document.addEventListener("jn:lang", function () { if (last) render(last); });

  /* Fallback: if jn:ready already fired before this script attached */
  if (window.__jnReadyFired) start();
})();
