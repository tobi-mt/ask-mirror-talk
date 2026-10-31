from pathlib import Path


THEME_DIR = Path(__file__).parents[1] / "wordpress" / "astra-child"


def test_rss_player_has_factual_hook_and_resume_presentation():
    php = (THEME_DIR / "inc" / "listen-and-connect.php").read_text()
    js = (THEME_DIR / "listen-connect.js").read_text()

    assert "mirrortalk_feed_episode_hook" in php
    assert "mirrortalk_format_episode_duration" in php
    assert "mirrortalk_normalize_episode_hook" in php
    assert "mirrortalk_refresh_podcast_feed_now" in php
    assert "<\\s*br\\s*\\/?\\s*>" in php
    assert "data-mt-player-hook" in php
    assert "data-mt-listen-launcher-title" in php
    assert "data-duration" in php and "data-hook" in php
    assert "Continue from ${formatTime" in js
    assert "navigationResumeKey" in js
    assert "recentNavigation && stored.playing" in js
    assert "const resumable = audio.currentTime >= 5" in js
    assert "audio.play().catch" in js


def test_youtube_and_podcast_never_compete():
    studio = (THEME_DIR / "youtube-studio.js").read_text()
    story = (THEME_DIR / "editorial-story-studio.js").read_text()

    assert "podcastAudios().forEach" in studio
    assert "[data-mt-story-audio]" in studio
    assert "enablejsapi: '1'" in story
    assert "commandFrame(iframe, 'pauseVideo')" in story
    assert "document.addEventListener('mt:podcast-play'" in story
    assert "youtube_autoplay_requested" in story
    assert "youtube_video_start" not in story


def test_youtube_does_not_claim_to_prepare_while_offscreen():
    studio = (THEME_DIR / "youtube-studio.js").read_text()

    assert "if (hasConsent()) showPreparingState();" not in studio
    assert "if (visible && hasConsent())" in studio


def test_playing_player_has_accessible_motion_safe_waveform():
    css = (THEME_DIR / "mirror-talk-site.css").read_text()

    assert ".mt-listen.is-playing .mt-listen__pulse" in css
    assert "@keyframes mtListenWave" in css
    assert ".mt-listen__hook" in css
    assert ".mt-listen__launcher:focus" in css
    assert "background: rgba(25, 18, 30, .98)" in css
    assert ".mt-listen__pulse i { animation: none !important; }" in css
