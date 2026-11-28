(function () {
  "use strict";

  const config = window.MirrorTalkGA4Config || {};
  const measurementId = String(config.measurementId || "").trim();
  const consentKey = "amt_analytics_consent_v1";
  let enabled = false;

  if (!/^G-[A-Z0-9]+$/i.test(measurementId)) return;

  function consent() {
    try { return window.localStorage.getItem(consentKey) || "unset"; }
    catch (_) { return "unset"; }
  }

  function enable() {
    if (enabled || consent() !== "granted") return;
    enabled = true;
    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
    window.gtag("consent", "default", {
      analytics_storage: "granted",
      ad_storage: "denied",
      ad_user_data: "denied",
      ad_personalization: "denied",
    });
    window.gtag("js", new Date());
    window.gtag("config", measurementId, {
      allow_google_signals: false,
      allow_ad_personalization_signals: false,
      send_page_view: true,
    });

    const script = document.createElement("script");
    script.async = true;
    script.src = `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(measurementId)}`;
    script.referrerPolicy = "strict-origin-when-cross-origin";
    document.head.appendChild(script);
  }

  function deny() {
    if (typeof window.gtag !== "function") return;
    window.gtag("consent", "update", {
      analytics_storage: "denied",
      ad_storage: "denied",
      ad_user_data: "denied",
      ad_personalization: "denied",
    });
  }

  window.addEventListener("mt:analytics-consent", (event) => {
    if (event.detail?.status === "granted") enable();
    else if (event.detail?.status === "denied") deny();
  });
  window.addEventListener("storage", (event) => {
    if (event.key !== consentKey) return;
    if (event.newValue === "granted") enable();
    else deny();
  });

  enable();
}());
