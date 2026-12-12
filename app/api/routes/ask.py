import re
import secrets

from fastapi import APIRouter, Depends, HTTPException, Request, Query
from fastapi.responses import StreamingResponse
from pydantic import BaseModel, field_validator
from sqlalchemy.orm import Session

from app.api.auth import get_client_ip
from app.api.rate_limit import enforce_rate_limit
from app.core.config import settings
from app.core.db import get_db
from app.qa.guardrails import inspect_question, log_guardrail_block

router = APIRouter()

_PLACEHOLDER_PATTERNS = (
    re.compile(r"^\{\{\s*[a-z0-9_.-]+\s*\}\}$", re.IGNORECASE),
    re.compile(r"^\{\s*[a-z0-9_.-]+\s*\}$", re.IGNORECASE),
    re.compile(r"^\[\s*[a-z0-9_.-]+\s*\]$", re.IGNORECASE),
    re.compile(r"^<\s*[a-z0-9_.-]+\s*>$", re.IGNORECASE),
)


class AskRequest(BaseModel):
    question: str
    context: list[dict] | None = None

    @field_validator("context")
    @classmethod
    def validate_context(cls, value):
        """Treat conversation history as untrusted, bounded client input."""
        if not value:
            return []
        turns = []
        total_chars = 0
        for turn in value[-max(1, settings.max_context_turns):]:
            if not isinstance(turn, dict):
                continue
            role = str(turn.get("role", "")).strip().lower()
            if role not in {"user", "assistant"}:
                continue
            content = str(turn.get("content", "")).strip()[:2000]
            if not content:
                continue
            total_chars += len(content)
            if total_chars > settings.max_context_chars:
                break
            turns.append({"role": role, "content": content})
        return turns


def _cache_bypass_allowed(request: Request, requested: bool) -> bool:
    """Never let an anonymous caller force paid regeneration."""
    if not requested or not settings.allow_public_cache_bypass:
        return False
    expected = (settings.debug_bypass_key or "").strip()
    if not expected:
        return False
    presented = request.headers.get("X-Mirror-Debug-Key", "")
    return secrets.compare_digest(presented, expected)


def _normalize_incoming_question(raw_question: str) -> str:
    return re.sub(r"\s+", " ", raw_question).strip()


def _looks_like_placeholder_question(question: str) -> bool:
    normalized = question.strip()
    lowered = normalized.lower()
    if lowered in {"{{question}}", "{question}", "[question]", "<question>", "question"}:
        return True
    return any(pattern.fullmatch(normalized) for pattern in _PLACEHOLDER_PATTERNS)


@router.get("/health")
def health():
    """Health check endpoint - returns OK even if database is not ready."""
    return {"status": "ok"}


@router.options("/ask")
def ask_options():
    """Handle CORS preflight for /ask endpoint."""
    return {"status": "ok"}


@router.post("/ask")
def ask(
    payload: AskRequest,
    request: Request,
    db: Session = Depends(get_db),
    bypass_cache: bool = Query(default=False),
):
    ip = get_client_ip(request)
    question = _normalize_incoming_question(payload.question)
    enforce_rate_limit(ip, question)
    if not question:
        raise HTTPException(status_code=400, detail="Question cannot be empty")
    if _looks_like_placeholder_question(question):
        raise HTTPException(status_code=400, detail="Please send a real question instead of a template placeholder")
    if len(question) > 500:
        raise HTTPException(status_code=400, detail="Question must be 500 characters or fewer")
    if settings.question_guardrails_enabled:
        decision = inspect_question(question)
        if not decision.allowed:
            log_guardrail_block(question=question, user_ip=ip, decision=decision, route="/ask")
            raise HTTPException(status_code=400, detail=decision.message)

    from app.qa.service import answer_question

    allow_bypass = _cache_bypass_allowed(request, bypass_cache)
    return answer_question(
        db,
        question,
        user_ip=ip,
        context=payload.context or [],
        bypass_cache=allow_bypass,
    )


@router.post("/ask/stream")
def ask_stream(
    payload: AskRequest,
    request: Request,
    db: Session = Depends(get_db),
    bypass_cache: bool = Query(default=False),
):
    """Stream an answer using Server-Sent Events (SSE)."""
    ip = get_client_ip(request)
    question = _normalize_incoming_question(payload.question)
    enforce_rate_limit(ip, question)
    if not question:
        raise HTTPException(status_code=400, detail="Question cannot be empty")
    if _looks_like_placeholder_question(question):
        raise HTTPException(status_code=400, detail="Please send a real question instead of a template placeholder")
    if len(question) > 500:
        raise HTTPException(status_code=400, detail="Question must be 500 characters or fewer")
    if settings.question_guardrails_enabled:
        decision = inspect_question(question)
        if not decision.allowed:
            log_guardrail_block(question=question, user_ip=ip, decision=decision, route="/ask/stream")
            raise HTTPException(status_code=400, detail=decision.message)

    from app.qa.service import answer_question_stream

    allow_bypass = _cache_bypass_allowed(request, bypass_cache)
    stream = answer_question_stream(
        db,
        question,
        user_ip=ip,
        context=payload.context or [],
        bypass_cache=allow_bypass,
    )

    return StreamingResponse(
        stream,
        media_type="text/event-stream",
        headers={
            "Cache-Control": "no-cache",
            "Connection": "keep-alive",
            "X-Accel-Buffering": "no",
        },
    )


@router.get("/api/cache/stats")
def get_cache_stats():
    """Return answer cache statistics."""
    from app.qa.cache import get_answer_cache

    return get_answer_cache().stats()
