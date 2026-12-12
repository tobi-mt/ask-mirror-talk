from contextlib import asynccontextmanager

from fastapi import FastAPI, Request
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse
import logging
import uuid

from app.core.config import settings
from app.core.db import get_session_local, safe_close_session
from app.core.logging import setup_logging
from app.api.routes.ask import router as ask_router
from app.api.routes.discovery import router as discovery_router, QOTD_POOL, TOPIC_CATALOG
from app.api.routes.analytics import router as analytics_router
from app.api.routes.push import router as push_router
from app.api.routes.interactions import router as interactions_router
from app.api.routes.system import router as system_router
from app.api.routes.media import router as media_router
from app.api.routes.ingest import router as ingest_router
from app.api.routes.admin import router as admin_router
from app.api.routes.intelligence import router as intelligence_router
from app.api.runtime import is_db_initialized, mark_db_initialized

# Setup logging BEFORE any other operations
setup_logging()
logger = logging.getLogger(__name__)

# Log startup immediately
logger.info("="*60)
logger.info("STARTING ASK MIRROR TALK API")
logger.info("="*60)

async def _init_db_background():
    """Initialize database in background without blocking startup."""
    import asyncio
    await asyncio.sleep(2)  # Give app time to start and pass healthcheck
    
    try:
        from app.core.db import init_db
        init_db()
        mark_db_initialized()
        logger.info("✓ Background database initialization complete")
    except Exception as e:
        logger.error(f"✗ Background database initialization failed: {e}", exc_info=True)
        logger.warning("⚠️  Some endpoints may not work until database is accessible")


async def _prewarm_cache():
    """Pre-warm the answer cache with QOTD and topic queries after DB is ready."""
    import asyncio

    # Wait for DB to be ready (poll every 2s, up to 60s)
    for _ in range(30):
        if is_db_initialized():
            break
        await asyncio.sleep(2)

    if not is_db_initialized():
        logger.warning("⚠️  Cache pre-warm skipped: DB not ready after 60s")
        return

    logger.info("🔥 Starting cache pre-warm...")

    from app.qa.cache import get_answer_cache, prewarm_from_db_history, _is_incomplete_answer, get_top_weak_match_questions

    cache = get_answer_cache()

    # ── Phase 0: Clean incomplete cached answers ──
    logger.info("  🧹 Cleaning incomplete cached answers...")
    
    incomplete_count = 0
    with cache._lock:
        entries_to_delete = []
        for entry in cache._entries:
            answer = entry.response.get("answer", "")
            if _is_incomplete_answer(answer):
                incomplete_count += 1
                entries_to_delete.append(entry.question)
                logger.info("  ✗ Found incomplete: '%.50s...' (ends: '...%.30s')", 
                           entry.question, answer[-30:] if answer else "")
    
    if incomplete_count > 0:
        deleted = 0
        for question in entries_to_delete:
            if cache.delete(question):
                deleted += 1
        logger.info("  ✓ Cleaned %d incomplete cached answers", deleted)
    else:
        logger.info("  ✓ No incomplete answers found - cache is clean")

    # ── Phase 1: restore top user questions from DB (no OpenAI cost) ──
    logger.info("  📚 Loading historical user questions from DB...")
    SessionLocal = get_session_local()
    hist_db = SessionLocal()
    try:
        n = prewarm_from_db_history(cache, hist_db, limit=40)
        logger.info("  ✓ DB history prewarm: %d entries loaded", n)
    except Exception as e:
        logger.warning("  ✗ DB history prewarm failed: %s", e)
    finally:
        safe_close_session(hist_db, context="cache_prewarm_history")

    # ── Phase 2: prewarm QOTD + topic queries via full answer pipeline ──
    # Collect unique questions: all QOTD + all topic queries
    questions: list[str] = []
    for entry in QOTD_POOL:
        questions.append(entry["question"])
    for topic in TOPIC_CATALOG:
        q = topic["query"]
        if q not in questions:
            questions.append(q)

    from app.qa.service import answer_question

    warmed = 0
    failed = 0

    for question in questions:
        try:
            db = SessionLocal()
            try:
                answer_question(db, question, user_ip="cache-prewarm", log_interaction=False)
                warmed += 1
                logger.info("  ✓ Pre-warmed (%d/%d): %.50s…", warmed, len(questions), question)
            finally:
                safe_close_session(db, context="cache_prewarm_question")
            # Small delay to avoid hammering the OpenAI API
            await asyncio.sleep(0.5)
        except Exception as e:
            failed += 1
            logger.warning("  ✗ Pre-warm failed for '%.50s…': %s", question, e)

    # ── Phase 3: analytics-driven weak-match prewarm ──
    if settings.weak_match_prewarm_enabled:
        logger.info("  🎯 Loading weak-match question prewarm set...")
        weak_questions = []
        weak_db = SessionLocal()
        try:
            weak_questions = get_top_weak_match_questions(
                weak_db,
                limit=settings.weak_match_prewarm_daily_limit,
                lookback_days=settings.weak_match_prewarm_lookback_days,
            )
            logger.info("  ✓ Weak-match question candidates: %d", len(weak_questions))
        except Exception as e:
            logger.warning("  ✗ Weak-match query failed: %s", e)
        finally:
            safe_close_session(weak_db, context="cache_prewarm_weak_match_query")

        weak_warmed = 0
        for question in weak_questions:
            try:
                db = SessionLocal()
                try:
                    answer_question(db, question, user_ip="cache-prewarm", log_interaction=False)
                    weak_warmed += 1
                finally:
                    safe_close_session(db, context="cache_prewarm_weak_question")
                await asyncio.sleep(0.5)
            except Exception as e:
                logger.warning("  ✗ Weak-match prewarm failed for '%.50s…': %s", question, e)

        logger.info("  ✓ Weak-match prewarm complete: %d warmed", weak_warmed)

    logger.info("🔥 Cache pre-warm complete: %d warmed, %d failed, %d total", warmed, failed, len(questions))


async def _daily_weak_match_prewarm_loop():
    """Run weak-match cache prewarm every 24h to keep hard questions warm."""
    import asyncio

    if not settings.weak_match_prewarm_enabled:
        logger.info("Weak-match daily prewarm disabled")
        return

    # Wait for initial startup prewarm work to settle.
    await asyncio.sleep(180)

    from app.qa.cache import get_top_weak_match_questions
    from app.qa.service import answer_question

    SessionLocal = get_session_local()

    while True:
        try:
            if not is_db_initialized():
                logger.warning("Skipping daily weak-match prewarm: DB not initialized")
            else:
                logger.info("🔁 Running daily weak-match cache prewarm...")
                query_db = SessionLocal()
                try:
                    weak_questions = get_top_weak_match_questions(
                        query_db,
                        limit=settings.weak_match_prewarm_daily_limit,
                        lookback_days=settings.weak_match_prewarm_lookback_days,
                    )
                finally:
                    safe_close_session(query_db, context="daily_weak_match_query")

                warmed = 0
                for question in weak_questions:
                    worker_db = SessionLocal()
                    try:
                        answer_question(worker_db, question, user_ip="cache-prewarm", log_interaction=False)
                        warmed += 1
                    except Exception as exc:  # noqa: BLE001
                        logger.warning("Daily weak-match prewarm failed for '%.50s…': %s", question, exc)
                    finally:
                        safe_close_session(worker_db, context="daily_weak_match_prewarm")
                    await asyncio.sleep(0.5)

                logger.info("✅ Daily weak-match prewarm complete: %d/%d", warmed, len(weak_questions))
        except Exception as exc:  # noqa: BLE001
            logger.error("Daily weak-match prewarm loop failed: %s", exc, exc_info=True)

        await asyncio.sleep(24 * 60 * 60)


@asynccontextmanager
async def _lifespan(_app: FastAPI):
    """Application lifespan: initialize DB on startup."""
    import asyncio
    logger.info("="*60)
    logger.info("STARTUP EVENT TRIGGERED")
    logger.info(f"Environment: {settings.environment}")
    logger.info(f"App name: {settings.app_name}")
    logger.info("="*60)
    logger.info("✓ Application startup complete (DB init deferred)")
    logger.info("Starting background DB initialization task...")
    asyncio.create_task(_init_db_background())
    asyncio.create_task(_prewarm_cache())
    asyncio.create_task(_daily_weak_match_prewarm_loop())
    yield
    logger.info("Application shutting down")


app = FastAPI(title=settings.app_name, lifespan=_lifespan)
app.include_router(ask_router)
app.include_router(discovery_router)
app.include_router(analytics_router)
app.include_router(intelligence_router)
app.include_router(push_router)
app.include_router(interactions_router)
app.include_router(system_router)
app.include_router(media_router)
app.include_router(ingest_router)
app.include_router(admin_router)


# Configure CORS - allows your WordPress site to call the API
# For maximum compatibility across ALL browsers (Safari, Chrome, Firefox, mobile browsers)
# We use the most permissive CORS configuration that works universally
if settings.allowed_origins:
    origins = [origin.strip() for origin in settings.allowed_origins.split(",") if origin.strip()]
    # Add both http and https variants, with and without www
    expanded_origins = []
    for origin in origins:
        expanded_origins.append(origin)
        # Add www variant if not present
        if "://www." not in origin and "://" in origin:
            expanded_origins.append(origin.replace("://", "://www."))
        # Add non-www variant if www is present
        if "://www." in origin:
            expanded_origins.append(origin.replace("://www.", "://"))
    origins = expanded_origins
    logger.info(f"CORS enabled for specific origins: {origins}")
else:
    if settings.environment.strip().lower() in {"production", "prod"}:
        origins = ["https://mirrortalkpodcast.com", "https://www.mirrortalkpodcast.com"]
        logger.warning("ALLOWED_ORIGINS was empty; using the Mirror Talk production origins.")
    else:
        origins = ["http://localhost:3000", "http://localhost:8000"]
        logger.warning("ALLOWED_ORIGINS was empty; using local development origins.")

# Always use allow_credentials=False for maximum browser compatibility
# When credentials=False, browsers don't send cookies/auth headers, avoiding CORS issues
allow_credentials = False

app.add_middleware(
    CORSMiddleware,
    allow_origins=origins,
    allow_credentials=allow_credentials,
    allow_methods=["GET", "POST", "PUT", "DELETE", "OPTIONS"],  # Explicit methods
    allow_headers=["*"],  # Allow all headers
    expose_headers=["*"],  # Expose all headers
)
logger.info(f"✓ CORS middleware configured (origins: {len(origins)}, credentials: {allow_credentials})")


@app.middleware("http")
async def request_id_middleware(request: Request, call_next):
    """Attach a stable request id to every response for support and logs."""
    request_id = (request.headers.get("X-Request-ID") or uuid.uuid4().hex)[:64]
    response = await call_next(request)
    response.headers["X-Request-ID"] = request_id
    return response


@app.get("/health/ready")
def health_ready():
    """Readiness probe: database, vector dimension and cache contract."""
    from sqlalchemy import text

    db = None
    try:
        SessionLocal = get_session_local()
        db = SessionLocal()
        db.execute(text("SELECT 1"))
        dimensions = db.execute(
            text("SELECT vector_dims(embedding) FROM chunks WHERE embedding IS NOT NULL LIMIT 1")
        ).scalar()
        if dimensions is not None and int(dimensions) != int(settings.embedding_dim):
            return JSONResponse(
                status_code=503,
                content={
                    "status": "not_ready",
                    "db_ready": True,
                    "reason": "embedding_dimension_mismatch",
                    "stored_dimension": int(dimensions),
                    "configured_dimension": int(settings.embedding_dim),
                },
            )
        return {
            "status": "ready",
            "db_ready": True,
            "embedding_provider": settings.embedding_provider,
            "embedding_model": settings.embedding_model,
            "embedding_dimension": int(settings.embedding_dim),
            "stored_dimension": int(dimensions) if dimensions is not None else None,
        }
    except Exception as error:
        logger.error("Readiness check failed: %s", error)
        return JSONResponse(status_code=503, content={"status": "not_ready", "db_ready": False})
    finally:
        if db is not None:
            safe_close_session(db, context="health_ready")
