import time
import hashlib

from fastapi import HTTPException

from app.core.config import settings

_rate_limit_bucket: dict[str, list[float]] = {}
_daily_limit_bucket: dict[str, list[float]] = {}
_question_burst_tracker: dict[str, dict[str, list[float]]] = {}  # {ip: {question_hash: [timestamps]}}
_question_daily_tracker: dict[str, dict[str, list[float]]] = {}  # {ip: {question_hash: [timestamps]}}
_global_minute_bucket: list[float] = []
_global_daily_bucket: list[float] = []
_action_buckets: dict[str, list[float]] = {}


def _enforce_global_budget(now: float):
    """Bound total spend even if a client rotates forwarded addresses."""
    global _global_minute_bucket, _global_daily_bucket
    _global_minute_bucket = [ts for ts in _global_minute_bucket if now - ts < 60]
    _global_daily_bucket = [ts for ts in _global_daily_bucket if now - ts < 86400]
    if len(_global_minute_bucket) >= settings.global_rate_limit_per_minute:
        raise HTTPException(
            status_code=429,
            detail="The service is handling a high volume right now. Please try again in a minute.",
            headers={"Retry-After": "60"},
        )
    if len(_global_daily_bucket) >= settings.global_rate_limit_per_day:
        raise HTTPException(
            status_code=429,
            detail="The daily service budget has been reached. Please try again tomorrow.",
            headers={"Retry-After": "3600"},
        )
    _global_minute_bucket.append(now)
    _global_daily_bucket.append(now)


def enforce_action_rate_limit(key: str, limit: int, window_seconds: int, label: str = "Request"):
    """Apply a bounded per-identity limit to expensive non-ask endpoints."""
    now = time.time()
    bucket = [ts for ts in _action_buckets.get(key, []) if now - ts < window_seconds]
    if len(bucket) >= max(1, int(limit)):
        raise HTTPException(
            status_code=429,
            detail=f"{label} limit reached. Please try again later.",
            headers={"Retry-After": str(int(window_seconds))},
        )
    bucket.append(now)
    _action_buckets[key] = bucket


def enforce_rate_limit(ip: str, question: str | None = None):
    """Enforce rate limits with bot/burst detection."""
    now = time.time()
    _enforce_global_budget(now)
    
    # Per-minute limit (prevents rapid bursts)
    minute_window = 60
    bucket = _rate_limit_bucket.get(ip, [])
    bucket = [timestamp for timestamp in bucket if now - timestamp < minute_window]
    if len(bucket) >= settings.rate_limit_per_minute:
        raise HTTPException(status_code=429, detail="Rate limit exceeded. Please wait a minute.")
    bucket.append(now)
    if bucket:
        _rate_limit_bucket[ip] = bucket
    elif ip in _rate_limit_bucket:
        del _rate_limit_bucket[ip]
    
    # Daily limit (prevents single IP dominating usage)
    day_window = 86400  # 24 hours
    daily_bucket = _daily_limit_bucket.get(ip, [])
    daily_bucket = [timestamp for timestamp in daily_bucket if now - timestamp < day_window]
    daily_limit = getattr(settings, 'rate_limit_per_day', 100)  # Default 100/day
    if len(daily_bucket) >= daily_limit:
        raise HTTPException(status_code=429, detail="Daily question limit reached. Please try again tomorrow.")
    daily_bucket.append(now)
    if daily_bucket:
        _daily_limit_bucket[ip] = daily_bucket
    elif ip in _daily_limit_bucket:
        del _daily_limit_bucket[ip]
    
    # Bot/burst detection: same question repeated rapidly
    if question:
        _check_suspicious_burst(ip, question, now)


def _check_suspicious_burst(ip: str, question: str, now: float):
    """Detect suspicious repeated question patterns (bot behavior)."""
    burst_threshold = getattr(settings, 'rate_limit_burst_threshold', 5)
    burst_window = getattr(settings, 'rate_limit_burst_window', 300)  # 5 minutes
    same_question_daily_limit = getattr(settings, 'rate_limit_same_question_per_day', 25)
    same_question_daily_window = 86400  # 24 hours
    
    # Hash question for tracking (normalize first)
    question_hash = hashlib.md5(question.lower().strip().encode()).hexdigest()[:8]
    
    if ip not in _question_burst_tracker:
        _question_burst_tracker[ip] = {}
    
    ip_tracker = _question_burst_tracker[ip]
    
    # Clean old timestamps
    if question_hash in ip_tracker:
        ip_tracker[question_hash] = [
            ts for ts in ip_tracker[question_hash] 
            if now - ts < burst_window
        ]
    else:
        ip_tracker[question_hash] = []
    
    # Check if burst threshold exceeded
    if len(ip_tracker[question_hash]) >= burst_threshold:
        raise HTTPException(
            status_code=429, 
            detail="Suspicious activity detected. Please vary your questions or wait a few minutes."
        )
    
    ip_tracker[question_hash].append(now)

    # Also enforce a softer same-question daily cap per IP.
    if ip not in _question_daily_tracker:
        _question_daily_tracker[ip] = {}
    daily_tracker = _question_daily_tracker[ip]
    daily_entries = daily_tracker.get(question_hash, [])
    daily_entries = [ts for ts in daily_entries if now - ts < same_question_daily_window]

    if len(daily_entries) >= same_question_daily_limit:
        raise HTTPException(
            status_code=429,
            detail="Too many repeats of the same question today. Please rephrase or try another angle.",
        )

    daily_entries.append(now)
    daily_tracker[question_hash] = daily_entries
    
    # Cleanup: remove empty trackers
    if not ip_tracker[question_hash]:
        del ip_tracker[question_hash]
    if not ip_tracker:
        del _question_burst_tracker[ip]


def clear_rate_limits():
    _rate_limit_bucket.clear()
    _daily_limit_bucket.clear()
    _question_burst_tracker.clear()
    _question_daily_tracker.clear()
    _global_minute_bucket.clear()
    _global_daily_bucket.clear()
    _action_buckets.clear()
