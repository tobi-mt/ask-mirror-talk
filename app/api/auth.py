import ipaddress
import secrets

from fastapi import HTTPException, Request
from fastapi.security import HTTPBasic, HTTPBasicCredentials

from app.core.config import settings

security = HTTPBasic()


def _valid_ip(value: str) -> str:
    try:
        return str(ipaddress.ip_address((value or "").strip()))
    except ValueError:
        return ""


def get_client_ip(request: Request) -> str:
    """Return the visitor IP using the most trustworthy signal available.

    WordPress can present a signed visitor address. When the shared secret is
    configured and matches, that value wins. Otherwise fall back to the first
    valid X-Forwarded-For hop (Railway's edge normally sets it) and finally the
    direct socket address. Invalid values are never propagated into analytics.
    """
    proxy_secret = (settings.trusted_proxy_secret or "").strip()
    if proxy_secret:
        presented = request.headers.get("X-Mirror-Proxy-Secret", "")
        if secrets.compare_digest(presented, proxy_secret):
            signed_ip = _valid_ip(request.headers.get("X-Mirror-Visitor-IP", ""))
            if signed_ip:
                return signed_ip
    forwarded = request.headers.get("X-Forwarded-For")
    if forwarded:
        candidate = _valid_ip(forwarded.split(",")[0])
        if candidate:
            return candidate
    if request.client:
        return request.client.host
    return "unknown"


def ip_allowed(ip: str) -> bool:
    if not settings.admin_ip_allowlist:
        return True
    ranges = [entry.strip() for entry in settings.admin_ip_allowlist.split(",") if entry.strip()]
    if not ranges:
        return True
    try:
        ip_addr = ipaddress.ip_address(ip)
    except ValueError:
        return False
    for entry in ranges:
        try:
            if ip_addr in ipaddress.ip_network(entry, strict=False):
                return True
        except ValueError:
            if entry == ip:
                return True
    return False


def admin_auth(credentials: HTTPBasicCredentials | None, request: Request):
    if not settings.admin_enabled:
        raise HTTPException(status_code=404, detail="Not found")
    if not ip_allowed(get_client_ip(request)):
        raise HTTPException(status_code=403, detail="Forbidden")
    if credentials is None:
        raise HTTPException(status_code=401, detail="Unauthorized")
    is_user = secrets.compare_digest(credentials.username, settings.admin_user)
    is_pass = secrets.compare_digest(credentials.password, settings.admin_password)
    if not (is_user and is_pass):
        raise HTTPException(status_code=401, detail="Unauthorized")
