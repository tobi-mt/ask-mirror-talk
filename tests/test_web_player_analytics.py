from pathlib import Path
import subprocess


ROOT = Path(__file__).resolve().parents[1]
THEME = ROOT / "wordpress" / "astra-child"
TRACKER = THEME / "assets" / "js" / "web-player-analytics.js"
GA4_CONSENT = THEME / "assets" / "js" / "ga4-consent.js"


def test_tracker_contract_and_safe_ga4_payload():
    source = TRACKER.read_text()
    for event in (
        "audio_play",
        "audio_pause",
        "audio_progress_25",
        "audio_progress_50",
        "audio_progress_75",
        "audio_complete",
    ):
        assert event in source or "`audio_progress_${threshold}`" in source
    assert 'typeof window.gtag !== "function"' in source
    assert 'localStorage.getItem("amt_analytics_consent_v1") !== "granted"' in source
    assert 'window.gtag("event", eventName' in source
    assert "episode_reference" in source
    assert "player_location" in source
    assert "email" not in source.lower()


def test_theme_self_hosts_tracker_and_identifies_owned_players():
    functions = (THEME / "functions.php").read_text()
    assert "assets/js/web-player-analytics.js" in functions
    assert "wp_script_add_data('mirror-talk-web-player-analytics', 'strategy', 'defer')" in functions
    assert "mirrortalk_episode_reference" in functions
    assert "G-QESXHCP1J5" in functions
    assert "assets/js/ga4-consent.js" in functions

    player_templates = (
        "listen.php",
        "link-hub.php",
        "player-window.php",
        "inc/listen-and-connect.php",
        "inc/editorial-story-studio.php",
    )
    for relative in player_templates:
        assert "data-episode-id" in (THEME / relative).read_text(), relative

    ask_player = (THEME / "ask-mirror-talk.js").read_text()
    assert "audio.dataset.episodeId = citationItem.dataset.episodeId" in ask_player


def test_ga4_loader_is_consent_gated_and_disables_advertising_signals():
    source = GA4_CONSENT.read_text()
    assert 'consent() !== "granted"' in source
    assert 'analytics_storage: "granted"' in source
    assert 'ad_storage: "denied"' in source
    assert 'ad_user_data: "denied"' in source
    assert 'ad_personalization: "denied"' in source
    assert "allow_google_signals: false" in source
    assert "allow_ad_personalization_signals: false" in source
    assert "googletagmanager.com/gtag/js" in source


def test_runtime_fires_milestones_once_and_resets_for_a_new_episode(tmp_path):
    harness = tmp_path / "tracker-harness.js"
    harness.write_text(
        r'''const fs = require("fs");
const vm = require("vm");
const events = [];
class Element {}
class Audio extends Element {
  constructor() { super(); this.dataset={episodeId:"episode-one"}; this.src="one.mp3"; this.currentSrc=""; this.currentTime=0; this.duration=100; this.ended=false; this.handlers={}; }
  addEventListener(name, fn) { (this.handlers[name] ||= []).push(fn); }
  emit(name) { (this.handlers[name] || []).forEach((fn) => fn()); }
  closest() { return null; }
  matches(value) { return value === "audio"; }
  querySelectorAll() { return []; }
}
const audio = new Audio();
const document = { documentElement: new Element(), querySelectorAll: (selector) => selector === "audio" ? [audio] : [] };
class Observer { constructor(fn) { this.fn=fn; } observe() {} }
const context = { window: { location:{pathname:"/listen/"}, localStorage:{getItem:()=>"granted"}, gtag:(...args)=>events.push(args) }, document, HTMLAudioElement:Audio, Element, MutationObserver:Observer, WeakSet, Set, Number };
vm.runInNewContext(fs.readFileSync(process.argv[2], "utf8"), context);
audio.emit("play");
audio.currentTime=25; audio.emit("timeupdate"); audio.emit("timeupdate");
audio.currentTime=75; audio.emit("timeupdate");
audio.emit("pause");
audio.ended=true; audio.currentTime=100; audio.emit("ended");
audio.ended=false; audio.currentTime=0; audio.dataset.episodeId="episode-two"; audio.src="two.mp3"; audio.emit("play");
audio.currentTime=50; audio.emit("timeupdate");
const names=events.map((entry)=>entry[1]);
const count=(name)=>names.filter((value)=>value===name).length;
if (count("audio_play") !== 2 || count("audio_pause") !== 1 || count("audio_progress_25") !== 2 || count("audio_progress_50") !== 2 || count("audio_progress_75") !== 1 || count("audio_complete") !== 1) {
  throw new Error(JSON.stringify(names));
}
const secondPlay=events.filter((entry)=>entry[1]==="audio_play")[1];
if (secondPlay[2].episode_reference !== "episode-two" || secondPlay[2].player_location !== "/listen/") throw new Error(JSON.stringify(secondPlay));
'''
    )
    subprocess.run(["node", str(harness), str(TRACKER)], check=True)
