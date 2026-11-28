(function () {
  "use strict";

  const thresholds = [25, 50, 75];
  const tracked = new WeakSet();

  function episodeReference(audio) {
    return String(
      audio.dataset.episodeId ||
      audio.closest("[data-episode-id]")?.dataset.episodeId ||
      audio.dataset.episodeTitle ||
      window.location.pathname
    ).trim().slice(0, 160);
  }

  function report(audio, eventName, extra = {}) {
    try {
      if (window.localStorage.getItem("amt_analytics_consent_v1") !== "granted") return;
    } catch (_) { return; }
    if (typeof window.gtag !== "function") return;
    window.gtag("event", eventName, {
      episode_reference: episodeReference(audio),
      player_location: window.location.pathname,
      transport_type: "beacon",
      ...extra,
    });
  }

  function instrument(audio) {
    if (!(audio instanceof HTMLAudioElement) || tracked.has(audio)) return;
    tracked.add(audio);

    let reached = new Set();
    let trackedSource = audio.currentSrc || audio.src || "";
    let completed = false;

    function reconcilePlayback() {
      const source = audio.currentSrc || audio.src || "";
      if (source !== trackedSource) {
        trackedSource = source;
        reached = new Set();
        completed = false;
        return true;
      }
      return false;
    }

    audio.addEventListener("play", () => {
      reconcilePlayback();
      if (completed && audio.currentTime < 1) {
        reached = new Set();
        completed = false;
      }
      report(audio, "audio_play");
    }, { passive: true });

    audio.addEventListener("pause", () => {
      const sourceChanged = reconcilePlayback();
      if (!sourceChanged && !audio.ended && audio.currentTime > 0) report(audio, "audio_pause");
    }, { passive: true });

    audio.addEventListener("timeupdate", () => {
      reconcilePlayback();
      if (!Number.isFinite(audio.duration) || audio.duration <= 0) return;
      const progress = audio.currentTime * 100 / audio.duration;
      thresholds.forEach((threshold) => {
        if (progress >= threshold && !reached.has(threshold)) {
          reached.add(threshold);
          report(audio, `audio_progress_${threshold}`, { progress_percent: threshold });
        }
      });
    }, { passive: true });

    audio.addEventListener("ended", () => {
      completed = true;
      report(audio, "audio_complete", { progress_percent: 100 });
    }, { passive: true });
  }

  function discover(root = document) {
    root.querySelectorAll("audio").forEach(instrument);
  }

  discover();
  new MutationObserver((mutations) => mutations.forEach((mutation) => mutation.addedNodes.forEach((node) => {
    if (!(node instanceof Element)) return;
    if (node.matches("audio")) instrument(node);
    discover(node);
  }))).observe(document.documentElement, { childList: true, subtree: true });
}());
