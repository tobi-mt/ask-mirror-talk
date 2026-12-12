import importlib.util
import time

from fastapi import APIRouter, BackgroundTasks, Depends, HTTPException, Request
from fastapi.security import HTTPBasicCredentials

from app.api.auth import admin_auth, security
from app.core.db import SessionLocal

router = APIRouter()
_ingest_started_at = 0.0


def _ingestion_dependencies_available() -> bool:
    """The lightweight API image intentionally omits worker-only packages."""
    return importlib.util.find_spec("feedparser") is not None


def _run_ingestion_bg() -> None:
    from app.ingestion.pipeline import run_ingestion

    db = SessionLocal()
    try:
        run_ingestion(db)
    finally:
        db.close()


@router.post("/ingest")
def ingest(
    background_tasks: BackgroundTasks,
    request: Request,
    credentials: HTTPBasicCredentials = Depends(security),
):
    admin_auth(credentials, request)
    if not _ingestion_dependencies_available():
        raise HTTPException(
            status_code=503,
            detail="Ingestion runs in the worker service. Use the scheduler, the GitHub workflow, or the worker service to ingest episodes.",
        )
    global _ingest_started_at
    now = time.time()
    if now - _ingest_started_at < 600:
        raise HTTPException(status_code=409, detail="An ingestion run is already active.")
    _ingest_started_at = now
    background_tasks.add_task(_run_ingestion_bg)
    return {"status": "accepted"}
