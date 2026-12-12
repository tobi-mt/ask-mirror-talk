#!/usr/bin/env python3
"""Add reviewed performance indexes without blocking reads or writes.

Run with the production DATABASE_URL sourced from the environment:

    source .env && python scripts/migrate_add_performance_indexes.py --dry-run
    source .env && python scripts/migrate_add_performance_indexes.py

Every statement uses CREATE INDEX CONCURRENTLY IF NOT EXISTS and is safe to
re-run. No table data is changed.
"""
from __future__ import annotations

import argparse
import os
import sys

from sqlalchemy import create_engine, text


INDEXES = (
    (
        "idx_citation_clicks_clicked_at",
        "CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_citation_clicks_clicked_at "
        "ON citation_clicks (clicked_at)",
    ),
    (
        "idx_user_feedback_created_at",
        "CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_user_feedback_created_at "
        "ON user_feedback (created_at)",
    ),
    (
        "idx_product_events_created_at",
        "CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_product_events_created_at "
        "ON product_events (created_at)",
    ),
    (
        "idx_transcripts_episode_id",
        "CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_transcripts_episode_id "
        "ON transcripts (episode_id)",
    ),
    (
        "idx_transcript_segments_transcript_id",
        "CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_transcript_segments_transcript_id "
        "ON transcript_segments (transcript_id)",
    ),
    (
        "idx_qa_logs_question_norm",
        "CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_qa_logs_question_norm "
        "ON qa_logs (LOWER(TRIM(question)))",
    ),
    (
        "idx_search_performance_engine_date",
        "CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_search_performance_engine_date "
        "ON search_performance_metrics (engine, metric_date)",
    ),
)


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--dry-run", action="store_true")
    args = parser.parse_args()

    url = (os.getenv("DATABASE_URL") or "").strip()
    if not url:
        print("DATABASE_URL is not set. Source the environment first.", file=sys.stderr)
        return 2

    engine = create_engine(url, pool_pre_ping=True)
    with engine.connect() as connection:
        connection = connection.execution_options(isolation_level="AUTOCOMMIT")
        for name, statement in INDEXES:
            if args.dry_run:
                print(statement)
                continue
            print(f"Creating {name} ...", flush=True)
            connection.execute(text(statement))
            print(f"  {name} ready")
    print("Performance index migration complete.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
