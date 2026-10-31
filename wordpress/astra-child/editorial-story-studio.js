(() => {
  'use strict';
  const externalMediaConsent = 'mt_external_media_consent_v1';
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const saveData = Boolean(navigator.connection && navigator.connection.saveData);
  const hasConsent = () => {
    try { return localStorage.getItem(externalMediaConsent) === 'granted'; } catch (_) { return false; }
  };
  const grantConsent = () => {
    try { localStorage.setItem(externalMediaConsent, 'granted'); } catch (_) {}
  };
  const report = (name, id, metadata = {}) => document.dispatchEvent(new CustomEvent('mt:intelligence-event', {
    detail: { name, metadata: { video_id: id, surface: 'story-studio', ...metadata } }
  }));
  const podcastIsPlaying = () => Array.from(document.querySelectorAll('audio')).some((audio) => !audio.paused && !audio.ended);
  const commandFrame = (iframe, func) => {
    if (!iframe || !iframe.contentWindow) return;
    iframe.contentWindow.postMessage(JSON.stringify({ event: 'command', func, args: [] }), 'https://www.youtube-nocookie.com');
  };

  document.querySelectorAll('[data-mt-story-video]').forEach((root) => {
    const button = root.querySelector('[data-mt-story-video-play]');
    const frame = root.querySelector('[data-mt-story-video-frame]');
    const id = root.dataset.videoId;
    if (!button || !frame || !/^[\w-]{11}$/.test(id || '')) return;
    let loaded = false;
    let iframe = null;

    const load = (autoplay, intentional = false) => {
      if (loaded) return;
      loaded = true;
      iframe = document.createElement('iframe');
      const startsMuted = autoplay && !reducedMotion && !saveData && (intentional || !podcastIsPlaying());
      const params = new URLSearchParams({
        autoplay: startsMuted ? '1' : '0', mute: '1', controls: '1', rel: '0',
        playsinline: '1', modestbranding: '1', enablejsapi: '1', origin: location.origin
      });
      iframe.src = `https://www.youtube-nocookie.com/embed/${id}?${params.toString()}`;
      iframe.title = button.getAttribute('aria-label') || 'Mirror Talk video';
      iframe.allow = 'accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; web-share';
      iframe.allowFullscreen = true;
      iframe.setAttribute('playsinline', '');
      frame.replaceChildren(iframe);
      root.classList.add('is-playing');
      button.hidden = true;
      if (intentional) document.querySelectorAll('audio').forEach((audio) => { if (!audio.paused) audio.pause(); });
      report('youtube_video_ready', id, { muted: true, autoplay_requested: startsMuted });
      if (startsMuted) report('youtube_autoplay_requested', id, { muted: true });
    };

    button.addEventListener('click', () => {
      grantConsent();
      report('youtube_media_allowed', id, { source: 'inline-video' });
      load(true, true);
    }, { once: true });

    const observer = new IntersectionObserver((entries) => {
      const visible = Boolean(entries[0] && entries[0].isIntersecting && entries[0].intersectionRatio >= 0.5);
      if (visible && hasConsent() && !loaded) load(true, false);
      else if (loaded && iframe) {
        if (visible && !podcastIsPlaying() && !document.hidden && !reducedMotion && !saveData) commandFrame(iframe, 'playVideo');
        else commandFrame(iframe, 'pauseVideo');
      }
    }, { threshold: [0, 0.5] });
    observer.observe(root);
    document.addEventListener('mt:podcast-play', () => commandFrame(iframe, 'pauseVideo'));
    document.addEventListener('visibilitychange', () => { if (document.hidden) commandFrame(iframe, 'pauseVideo'); });
  });

  document.querySelectorAll('[data-mt-story-audio]').forEach((audio) => {
    let completed = false;
    let engaged = false;
    audio.addEventListener('play', () => {
      document.dispatchEvent(new CustomEvent('mt:podcast-play'));
      document.dispatchEvent(new CustomEvent('mt:intelligence-event', { detail: { name: 'podcast_play', metadata: { episode_title: audio.dataset.episodeTitle || '' } } }));
    });
    audio.addEventListener('timeupdate', () => {
      const percent = audio.duration > 0 ? audio.currentTime / audio.duration * 100 : 0;
      if (!engaged && (audio.currentTime >= 60 || percent >= 25)) {
        engaged = true;
        document.dispatchEvent(new CustomEvent('mt:intelligence-event', { detail: { name: 'podcast_engaged', metadata: { episode_title: audio.dataset.episodeTitle || '', progress_bucket: Math.max(25, Math.round(percent)) } } }));
      }
      if (!completed && audio.duration > 0 && audio.currentTime / audio.duration >= 0.95) {
        completed = true;
        document.dispatchEvent(new CustomEvent('mt:intelligence-event', { detail: { name: 'podcast_complete', metadata: { episode_title: audio.dataset.episodeTitle || '', progress_bucket: 100 } } }));
      }
    });
    audio.addEventListener('ended', () => {
      if (completed) return;
      completed = true;
      document.dispatchEvent(new CustomEvent('mt:intelligence-event', { detail: { name: 'podcast_complete', metadata: { episode_title: audio.dataset.episodeTitle || '', progress_bucket: 100 } } }));
    });
  });
  document.addEventListener('click', (event) => {
    const outline = event.target.closest('.mt-composer-outline a');
    const newsletter = event.target.closest('.mt-story-newsletter [data-mt-open-dialog]');
    const follow = event.target.closest('.mt-story-follow a');
    if (!outline && !newsletter && !follow) return;
    const target = outline ? 'outline' : (newsletter ? 'newsletter' : 'listening-platform');
    const label = (outline || newsletter || follow).textContent.trim().slice(0, 120);
    document.dispatchEvent(new CustomEvent('mt:intelligence-event', {
      detail: { name: outline ? 'composer_outline_click' : 'composer_cta_click', metadata: { target, label } }
    }));
  });
})();
