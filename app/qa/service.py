import gc
import time
import logging
import concurrent.futures
from sqlalchemy.orm import Session

from app.indexing.embeddings import embed_text
from app.qa.retrieval import retrieve_chunks, load_episode_map
from app.qa.smart_citations import (
    retrieve_chunks_two_tier,
    select_citation_segments,
)
from app.qa.answer import compose_answer, sanitize_shareable_headline, _generate_degraded_answer
from app.qa.cache import get_answer_cache, normalize_question, _is_incomplete_answer
from app.storage.repository import log_qa

# Quality and reliability imports
from app.qa.quality import validate_answer_quality, should_retry_generation
from app.qa.resilience import CircuitBreakerOpenError, is_transient_error
from app.qa.preprocessing import preprocess_query, optimize_for_retrieval, build_low_match_rewrite
from app.qa.citation_validation import ensure_citation_quality
from app.qa.grounding import enforce_answer_grounding
from app.core.config import settings

logger = logging.getLogger(__name__)


def _looks_like_basic_fallback_answer(answer: str) -> bool:
    text = (answer or "").strip().lower()
    return text.startswith((
        "i found a few mirror talk moments",
        "here are grounded reflections",
        "the clearest thread is this:",
    ))


def _ensure_answer_status_fields(response: dict) -> dict:
    if not isinstance(response, dict):
        return response
    if _looks_like_basic_fallback_answer(response.get("answer", "")):
        from app.qa.answer import _generate_degraded_answer

        question = response.get("question") or "this question"
        response["answer"] = _generate_degraded_answer(str(question))
        response["answer_source"] = "basic_fallback"
        response["answer_status"] = "generation_failed"
        response.setdefault("fallback_reason", "cached_basic_fallback")
        return response
    if "answer_source" not in response or "answer_status" not in response:
        response.setdefault("answer_source", "openai")
        response.setdefault("answer_status", "generated")
    return response


def _is_degraded_cached_answer(response: dict | None) -> bool:
    if not isinstance(response, dict):
        return False
    return (
        response.get("answer_source") in {"basic_fallback", "no_match"}
        or response.get("answer_status") in {"generation_failed", "source_moments_only", "needs_refinement"}
    )


def _log_phase_timings(flow: str, question: str, timings_ms: dict[str, int], extra: dict | None = None):
    payload = {
        "flow": flow,
        "question_preview": question[:80],
        **timings_ms,
    }
    if extra:
        payload.update(extra)
    logger.info("QA phase timings: %s", payload)


def _retrieval_confidence(payloads: list[dict]) -> float:
    """Estimate retrieval confidence from top chunk similarities."""
    if not payloads:
        return 0.0
    sims = sorted((float(p.get("similarity", 0.0) or 0.0) for p in payloads), reverse=True)
    best = sims[0]
    top_avg = sum(sims[: min(3, len(sims))]) / min(3, len(sims))
    # Prioritize best-match strength while still rewarding consistency.
    return (best * 0.65) + (top_avg * 0.35)


def _should_retry_retrieval_with_rewrite(payloads: list[dict]) -> bool:
    if not payloads:
        return True
    best_similarity = max(float(p.get("similarity", 0.0) or 0.0) for p in payloads)
    confidence = _retrieval_confidence(payloads)
    return (
        best_similarity < settings.low_match_best_similarity_threshold
        or confidence < settings.low_match_retrieval_confidence_threshold
    )


def _generate_answer_with_quality_checks(
    question: str,
    chunks: list[dict],
    citation_override: list[dict] = None,
    max_retries: int = 2,
    context: list[dict] | None = None,
) -> dict:
    """
    Generate answer with quality validation and retry logic.
    
    This wraps compose_answer with:
    - Quality scoring and validation
    - Automatic retry on poor quality
    - Circuit breaker protection
    - Enhanced error handling
    
    Args:
        question: User's question
        chunks: Retrieved chunks for context
        citation_override: Optional citation chunks
        max_retries: Maximum generation attempts
    
    Returns:
        Answer dict with quality metadata
    """
    from app.qa.answer import _generate_degraded_answer
    
    attempt = 0
    last_response = None
    last_quality = None
    
    while attempt < max_retries:
        try:
            logger.info("Answer generation attempt %d/%d", attempt + 1, max_retries)
            
            # Generate answer (with circuit breaker protection handled by compose_answer)
            response = compose_answer(
                question,
                chunks,
                citation_override=citation_override,
                include_followups=False,  # Add later to avoid regenerating
                context=context,
            )
            
            # Skip quality check for fallback answers
            if response.get("answer_source") == "basic_fallback":
                logger.info("Skipping quality check for fallback answer")
                return response
            
            # Validate answer quality
            quality = validate_answer_quality(
                question=question,
                answer=response["answer"],
                citations=response.get("citations", []),
                min_score=70.0
            )
            
            # Add quality metadata
            response["quality_score"] = quality.overall_score
            response["quality_grade"] = quality.grade
            response["generation_attempts"] = attempt + 1
            
            # Check if quality is acceptable
            if quality.passed:
                logger.info(
                    "Answer quality acceptable: %s (score=%.1f) on attempt %d",
                    quality.grade, quality.overall_score, attempt + 1
                )
                return response
            
            # Store for potential retry
            last_response = response
            last_quality = quality
            
            # Decide if we should retry
            if should_retry_generation(quality, attempt, max_retries):
                attempt += 1
                logger.warning(
                    "Answer quality insufficient: %s (score=%.1f, issues=%s). Retrying... (attempt %d/%d)",
                    quality.grade, quality.overall_score, quality.issues, attempt + 1, max_retries
                )
                time.sleep(0.5)  # Brief pause before retry
                continue
            else:
                # Quality not great but we've hit limit or it's acceptable enough
                logger.info(
                    "Accepting answer with grade %s (no more retries, attempt %d)",
                    quality.grade, attempt + 1
                )
                return response
                
        except CircuitBreakerOpenError as e:
            # Circuit breaker is open - fail fast
            logger.error("Circuit breaker open: %s", e)
            return {
                "answer": _generate_degraded_answer(question),
                "citations": [],
                "answer_source": "basic_fallback",
                "answer_status": "circuit_breaker_open",
                "fallback_reason": "circuit_breaker_open",
                "generation_attempts": attempt + 1,
            }
            
        except Exception as e:  # noqa: BLE001
            attempt += 1
            logger.error("Answer generation failed on attempt %d: %s", attempt, e, exc_info=True)
            
            # Check if error is transient and worth retrying
            if attempt < max_retries and is_transient_error(e):
                logger.info("Transient error detected, will retry (attempt %d)", attempt + 1)
                time.sleep(1.0 * attempt)  # Exponential backoff
                continue
            else:
                # Non-transient error or out of retries
                logger.error("Giving up after %d attempts", attempt)
                return {
                    "answer": _generate_degraded_answer(question),
                    "citations": [],
                    "answer_source": "basic_fallback",
                    "answer_status": "generation_failed",
                    "fallback_reason": type(e).__name__,
                    "generation_attempts": attempt,
                }
    
    # Fallback: return last response if we have one
    if last_response:
        grade = last_quality.grade if last_quality else 'unknown'
        logger.warning("Using best attempt (grade %s)", grade)
        return last_response
    
    # Should never reach here, but just in case
    return {
        "answer": _generate_degraded_answer(question),
        "citations": [],
        "answer_source": "basic_fallback",
        "answer_status": "generation_failed",
        "fallback_reason": "max_retries_exceeded",
        "generation_attempts": max_retries,
    }


def _maybe_log_qa(
    db: Session,
    *,
    question: str,
    answer: str,
    episode_ids: list[int],
    latency_ms: int,
    user_ip: str,
    is_cached: bool,
    is_answered: bool,
    log_interaction: bool,
):
    if not log_interaction:
        return None
    return log_qa(
        db,
        question=question,
        answer=answer,
        episode_ids=episode_ids,
        latency_ms=latency_ms,
        user_ip=user_ip,
        is_cached=is_cached,
        is_answered=is_answered,
    )


def _log_qa_with_fresh_session(
    *,
    question: str,
    answer: str,
    episode_ids: list[int],
    latency_ms: int,
    user_ip: str,
    is_cached: bool,
    is_answered: bool,
    log_interaction: bool,
    context: str,
):
    if not log_interaction:
        return None

    from app.core.db import get_session_local, safe_close_session

    SessionLocal = get_session_local()
    log_db = SessionLocal()
    try:
        qa_log = _maybe_log_qa(
            log_db,
            question=question,
            answer=answer,
            episode_ids=episode_ids,
            latency_ms=latency_ms,
            user_ip=user_ip,
            is_cached=is_cached,
            is_answered=is_answered,
            log_interaction=log_interaction,
        )
        return qa_log.id if qa_log else None
    except Exception as exc:
        logger.error("Failed to log QA during %s: %s", context, exc, exc_info=True)
        return None
    finally:
        safe_close_session(log_db, context=context)


def _select_citations_with_fresh_session(
    *,
    question: str,
    answer_text: str,
    candidate_episodes: list[dict],
    context: str,
):
    if not candidate_episodes:
        return []

    from app.core.db import get_session_local, safe_close_session

    SessionLocal = get_session_local()
    refine_db = SessionLocal()
    try:
        refined = select_citation_segments(
            refine_db,
            question=question,
            answer_text=answer_text,
            candidate_episodes=candidate_episodes,
        )
        return refined or []
    except Exception as exc:
        logger.error("Failed to select citation segments during %s: %s", context, exc, exc_info=True)
        return []
    finally:
        safe_close_session(refine_db, context=context)


def answer_question(
    db: Session,
    question: str,
    user_ip: str,
    use_smart_citations: bool = True,
    log_interaction: bool = True,
    bypass_cache: bool = False,
    context: list[dict] | None = None,
):
    """
    Answer a user's question with intelligent episode selection.
    
    DB session lifecycle:
      Phase 1 — Retrieval (DB-heavy): session open
      Phase 2 — Answer generation (OpenAI): session CLOSED to avoid idle-in-transaction timeout
      Phase 3 — Logging: fresh session
    """
    from app.core.db import safe_close_session

    start_time = time.time()
    embed_started_at = None
    retrieval_started_at = None
    answer_started_at = None
    citation_started_at = None
    logging_started_at = None
    cache = get_answer_cache()
    norm_q = normalize_question(question)
    cache_allowed = not bypass_cache and not context
    if cache_allowed:
        exact_cached_response = cache.get_exact(norm_q)
        if exact_cached_response:
            exact_cached_response = _ensure_answer_status_fields(exact_cached_response)
            if _is_degraded_cached_answer(exact_cached_response):
                logger.info("Ignoring degraded exact cache entry for '%.80s'; regenerating answer", question)
            else:
                latency_ms = int((time.time() - start_time) * 1000)
                exact_citations = exact_cached_response.get("citations", [])
                qa_log_id = _log_qa_with_fresh_session(
                    question=question,
                    answer=exact_cached_response["answer"],
                    episode_ids=[c["episode_id"] for c in exact_citations],
                    latency_ms=latency_ms,
                    user_ip=user_ip,
                    is_cached=True,
                    is_answered=len(exact_citations) > 0,
                    log_interaction=log_interaction,
                    context="qa_exact_cache_logging",
                )
                exact_cached_response["latency_ms"] = latency_ms
                exact_cached_response["qa_log_id"] = qa_log_id
                exact_cached_response["question"] = question
                return exact_cached_response

    embed_started_at = time.perf_counter()
    
    # ── Query Preprocessing for Better Retrieval ──
    processed_query = preprocess_query(question)
    
    # Log query insights
    if processed_query.key_terms:
        logger.info("Query key terms: %s, intent: %s", processed_query.key_terms, processed_query.intent)
    
    if not processed_query.is_clear:
        logger.warning("Vague query detected: %s", processed_query.suggestions)
        # Note: We still proceed with generation but log the issue
    
    # Use optimized query for retrieval (may include synonym expansion)
    retrieval_query = optimize_for_retrieval(processed_query)
    if retrieval_query != question:
        logger.info("Using expanded query for retrieval: '%s'", retrieval_query[:100])
    
    query_embedding = embed_text(retrieval_query)
    embed_ms = int((time.perf_counter() - embed_started_at) * 1000)

    if cache_allowed:
        # Check cache for near-identical questions (normalize for better matching)
        cached_response = cache.get(norm_q, query_embedding)
        if cached_response:
            cached_response = _ensure_answer_status_fields(cached_response)
            if _is_degraded_cached_answer(cached_response):
                logger.info("Ignoring degraded similarity cache entry for '%.80s'; regenerating answer", question)
            else:
                latency_ms = int((time.time() - start_time) * 1000)
                # Log the cached response too
                cached_citations = cached_response.get("citations", [])
                qa_log_id = _log_qa_with_fresh_session(
                    question=question,
                    answer=cached_response["answer"],
                    episode_ids=[c["episode_id"] for c in cached_citations],
                    latency_ms=latency_ms,
                    user_ip=user_ip,
                    is_cached=True,
                    is_answered=len(cached_citations) > 0,
                    log_interaction=log_interaction,
                    context="qa_similarity_cache_logging",
                )
                cached_response["latency_ms"] = latency_ms
                cached_response["qa_log_id"] = qa_log_id
                cached_response["question"] = question
                return cached_response

    # ── Phase 1: DB-heavy retrieval — keep session open ──
    retrieval_started_at = time.perf_counter()
    retrieval_rewrite_applied = False
    retrieval_query_used = retrieval_query

    if use_smart_citations:
        retrieval_result = retrieve_chunks_two_tier(db, query_embedding)
        answer_chunks = retrieval_result['answer_chunks']
        citation_episodes = retrieval_result['citation_episodes']
        
        all_episode_ids = list({chunk.episode_id for chunk, _ in answer_chunks})
        episode_map = load_episode_map(db, all_episode_ids)
        
        chunk_payloads = []
        for chunk, similarity in answer_chunks:
            episode = episode_map.get(chunk.episode_id)
            if not episode:
                continue
            chunk_payloads.append({
                "text": chunk.text,
                "start_time": chunk.start_time,
                "end_time": chunk.end_time,
                "episode": {
                    "id": episode.id,
                    "title": episode.title,
                    "audio_url": episode.audio_url or "",
                    "published_year": episode.published_at.year if episode.published_at else None,
                },
                "similarity": similarity,
            })
        
        citation_payloads = []
        for cit in citation_episodes:
            episode = episode_map.get(cit['episode_id'])
            if not episode:
                continue
            citation_payloads.append({
                "text": cit['chunk'].text,
                "start_time": cit['chunk'].start_time,
                "end_time": cit['chunk'].end_time,
                "episode": {
                    "id": episode.id,
                    "title": episode.title,
                    "audio_url": episode.audio_url or "",
                },
                "similarity": cit['similarity'],
                "relevance_score": cit['relevance_score'],
                "total_relevant_chunks": cit['total_relevant_chunks'],
            })

        if _should_retry_retrieval_with_rewrite(chunk_payloads):
            rewritten_query = build_low_match_rewrite(processed_query)
            if rewritten_query and rewritten_query.lower() != retrieval_query.lower():
                try:
                    rewrite_embedding = embed_text(rewritten_query)
                    rewritten_result = retrieve_chunks_two_tier(db, rewrite_embedding)
                    rewritten_answer_chunks = rewritten_result['answer_chunks']
                    rewritten_citation_episodes = rewritten_result['citation_episodes']

                    rewritten_episode_ids = list({chunk.episode_id for chunk, _ in rewritten_answer_chunks})
                    rewritten_episode_map = load_episode_map(db, rewritten_episode_ids)

                    rewritten_chunk_payloads = []
                    for chunk, similarity in rewritten_answer_chunks:
                        episode = rewritten_episode_map.get(chunk.episode_id)
                        if not episode:
                            continue
                        rewritten_chunk_payloads.append({
                            "text": chunk.text,
                            "start_time": chunk.start_time,
                            "end_time": chunk.end_time,
                            "episode": {
                                "id": episode.id,
                                "title": episode.title,
                                "audio_url": episode.audio_url or "",
                                "published_year": episode.published_at.year if episode.published_at else None,
                            },
                            "similarity": similarity,
                        })

                    rewritten_citation_payloads = []
                    for cit in rewritten_citation_episodes:
                        episode = rewritten_episode_map.get(cit['episode_id'])
                        if not episode:
                            continue
                        rewritten_citation_payloads.append({
                            "text": cit['chunk'].text,
                            "start_time": cit['chunk'].start_time,
                            "end_time": cit['chunk'].end_time,
                            "episode": {
                                "id": episode.id,
                                "title": episode.title,
                                "audio_url": episode.audio_url or "",
                            },
                            "similarity": cit['similarity'],
                            "relevance_score": cit['relevance_score'],
                            "total_relevant_chunks": cit['total_relevant_chunks'],
                        })

                    if _retrieval_confidence(rewritten_chunk_payloads) > _retrieval_confidence(chunk_payloads):
                        chunk_payloads = rewritten_chunk_payloads
                        citation_payloads = rewritten_citation_payloads
                        retrieval_rewrite_applied = True
                        retrieval_query_used = rewritten_query
                        logger.info("Applied low-match retrieval rewrite for question='%.80s'", question)
                except Exception as exc:  # noqa: BLE001
                    logger.warning("Low-match rewrite retrieval failed; continuing with original retrieval: %s", exc)
    else:
        retrieved = retrieve_chunks(db, query_embedding)
        episode_ids = list({chunk.episode_id for chunk, _ in retrieved})
        episode_map = load_episode_map(db, episode_ids)
        
        chunk_payloads = []
        for chunk, similarity in retrieved:
            episode = episode_map.get(chunk.episode_id)
            if not episode:
                continue
            chunk_payloads.append({
                "text": chunk.text,
                "start_time": chunk.start_time,
                "end_time": chunk.end_time,
                "episode": {
                    "id": episode.id,
                    "title": episode.title,
                    "audio_url": episode.audio_url or "",
                },
                "similarity": similarity,
            })
        citation_payloads = None

        if _should_retry_retrieval_with_rewrite(chunk_payloads):
            rewritten_query = build_low_match_rewrite(processed_query)
            if rewritten_query and rewritten_query.lower() != retrieval_query.lower():
                try:
                    rewrite_embedding = embed_text(rewritten_query)
                    rewritten_retrieved = retrieve_chunks(db, rewrite_embedding)
                    rewritten_episode_ids = list({chunk.episode_id for chunk, _ in rewritten_retrieved})
                    rewritten_episode_map = load_episode_map(db, rewritten_episode_ids)

                    rewritten_chunk_payloads = []
                    for chunk, similarity in rewritten_retrieved:
                        episode = rewritten_episode_map.get(chunk.episode_id)
                        if not episode:
                            continue
                        rewritten_chunk_payloads.append({
                            "text": chunk.text,
                            "start_time": chunk.start_time,
                            "end_time": chunk.end_time,
                            "episode": {
                                "id": episode.id,
                                "title": episode.title,
                                "audio_url": episode.audio_url or "",
                            },
                            "similarity": similarity,
                        })

                    if _retrieval_confidence(rewritten_chunk_payloads) > _retrieval_confidence(chunk_payloads):
                        chunk_payloads = rewritten_chunk_payloads
                        retrieval_rewrite_applied = True
                        retrieval_query_used = rewritten_query
                        logger.info("Applied low-match retrieval rewrite for question='%.80s'", question)
                except Exception as exc:  # noqa: BLE001
                    logger.warning("Low-match rewrite retrieval failed; continuing with original retrieval: %s", exc)
    retrieval_ms = int((time.perf_counter() - retrieval_started_at) * 1000)

    # ── Release DB session before long OpenAI call ──
    # Neon serverless kills idle-in-transaction connections after 30s;
    # OpenAI generation routinely takes 10-25s.
    safe_close_session(db, context="qa_retrieval_phase")

    # ── Phase 2: Answer generation (OpenAI) — no DB needed ──
    answer_started_at = time.perf_counter()
    
    # Use quality-checked answer generation with retries
    response = _generate_answer_with_quality_checks(
        question,
        chunk_payloads,
        citation_override=citation_payloads if use_smart_citations else None,
        max_retries=2,
        context=context,
    )
    
    answer_ms = int((time.perf_counter() - answer_started_at) * 1000)
    
    # ── Validate and improve citation quality ──
    if response.get("citations"):
        validated_citations, citations_ok = ensure_citation_quality(
            answer=response["answer"],
            citations=response["citations"],
            min_count=2,
            min_relevance=60.0
        )
        
        if citations_ok:
            logger.info("Citation validation passed: %d high-quality citations", len(validated_citations))
            response["citations"] = validated_citations
        else:
            logger.warning("Citation validation flagged quality issues")
            response["citations"] = validated_citations
            response["citations_validated"] = False

    citation_ms = 0
    if use_smart_citations and citation_payloads:
        citation_started_at = time.perf_counter()
        refined_citation_chunks = _select_citations_with_fresh_session(
            question=question,
            answer_text=response["answer"],
            candidate_episodes=citation_payloads,
            context="qa_citation_segment_selection",
        )
        if refined_citation_chunks:
            from app.qa.answer import _build_citations
            response["citations"] = _build_citations(refined_citation_chunks)
        else:
            response["citations"] = []
        citation_ms = int((time.perf_counter() - citation_started_at) * 1000)

    # Final trust boundary: citation selection happens after generation, so
    # validate the final pair together and remove unsupported person claims.
    grounded = enforce_answer_grounding(response["answer"], response.get("citations", []))
    response["answer"] = grounded.answer or _generate_degraded_answer(question)
    response["citations"] = grounded.citations
    if grounded.unsupported_names:
        response["grounding_filtered_names"] = list(grounded.unsupported_names)
    if not grounded.citations:
        response["answer_status"] = "needs_refinement"
        response["fallback_reason"] = "no_supported_citations"

    # Generate secondary metadata only from the grounded user-visible answer.
    from app.qa.answer import generate_follow_up_questions, generate_shareable_headline
    metadata_executor = concurrent.futures.ThreadPoolExecutor(max_workers=2)
    follow_up_future = metadata_executor.submit(
        generate_follow_up_questions,
        question,
        response["answer"],
        citation_payloads if citation_payloads is not None else chunk_payloads,
    )
    headline_future = metadata_executor.submit(
        generate_shareable_headline,
        question,
        response["answer"],
        citation_payloads if citation_payloads is not None else chunk_payloads,
    )

    # ── Phase 3: Log with a fresh DB session ──
    latency_ms = int((time.time() - start_time) * 1000)
    logging_started_at = time.perf_counter()
    qa_log_id = _log_qa_with_fresh_session(
        question=question,
        answer=response["answer"],
        episode_ids=[c["episode_id"] for c in response["citations"]],
        latency_ms=latency_ms,
        user_ip=user_ip,
        is_cached=False,
        is_answered=len(response["citations"]) > 0,
        log_interaction=log_interaction,
        context="qa_logging_phase",
    )
    logging_ms = int((time.perf_counter() - logging_started_at) * 1000)
    _log_phase_timings(
        "answer_question",
        question,
        {
            "embed_ms": embed_ms,
            "retrieval_ms": retrieval_ms,
            "answer_ms": answer_ms,
            "citation_ms": citation_ms,
            "logging_ms": logging_ms,
            "total_ms": latency_ms,
        },
        {
            "citations": len(response["citations"]),
            "cached": False,
            "retrieval_rewrite_applied": retrieval_rewrite_applied,
            "retrieval_query_used_preview": retrieval_query_used[:80],
        },
    )

    # Collect follow-up questions and shareable headline from parallel tasks
    try:
        response["follow_up_questions"] = follow_up_future.result(timeout=15)
    except Exception as exc:
        logger.warning("Follow-up generation failed in non-stream flow: %s", exc)
        response["follow_up_questions"] = []
    
    try:
        response["shareable_headline"] = headline_future.result(timeout=15)
    except Exception as exc:
        logger.warning("Headline generation failed in non-stream flow: %s", exc)
        response["shareable_headline"] = ""
    finally:
        metadata_executor.shutdown(wait=False)

    # Cache this response for future similar questions
    result = {
        "question": question,
        "answer": response["answer"],
        "citations": response["citations"],
        "follow_up_questions": response.get("follow_up_questions", []),
        "shareable_headline": response.get("shareable_headline", ""),
        "latency_ms": latency_ms,
        "qa_log_id": qa_log_id,
        "answer_source": response.get("answer_source", "openai"),
        "answer_status": response.get("answer_status", "generated"),
    }
    if response.get("fallback_reason"):
        result["fallback_reason"] = response["fallback_reason"]
    
    if not cache_allowed:
        logger.info("Skipping cache PUT for context-aware request to '%.80s'", question)
    elif _is_degraded_cached_answer(result):
        logger.info("Skipping cache PUT for degraded answer to '%.80s'", question)
    elif _is_incomplete_answer(result.get("answer", "")):
        logger.warning("Skipping cache PUT for incomplete answer to '%.80s' (answer ends: '...%.50s')",
                      question, result.get("answer", "")[-50:])
    else:
        cache.put(norm_q, query_embedding, result)

    # Explicit garbage collection to free up memory
    gc.collect()

    return result


def answer_question_stream(
    db: Session,
    question: str,
    user_ip: str,
    context: list[dict] | None = None,
    log_interaction: bool = True,
    bypass_cache: bool = False,
):
    """
    Stream an answer using SSE. Yields JSON events:
      - {"type": "chunk", "text": "..."} for each text chunk
      - {"type": "citations", "citations": [...]} at the end
      - {"type": "follow_up", "questions": [...]} at the end
      - {"type": "done", "qa_log_id": ..., "latency_ms": ...} final event
    
    DB session is used only for retrieval and logging — released before
    the long-running OpenAI streaming to prevent idle-in-transaction timeouts.
    """
    import json
    from app.core.db import safe_close_session

    start_time = time.time()
    embed_started_at = None
    retrieval_started_at = None
    stream_answer_started_at = None
    citation_started_at = None
    logging_started_at = None

    # ── Immediately tell the client we're working ──
    yield f"data: {json.dumps({'type': 'status', 'message': 'Searching episodes…'})}\n\n"

    # Check cache first (normalize for better matching)
    cache = get_answer_cache()
    norm_q = normalize_question(question)
    cache_allowed = not bypass_cache and not context
    exact_cached_response = cache.get_exact(norm_q) if cache_allowed else None
    if exact_cached_response:
        exact_cached_response = _ensure_answer_status_fields(exact_cached_response)
        if _is_degraded_cached_answer(exact_cached_response):
            logger.info("Ignoring degraded stream exact cache entry for '%.80s'; regenerating answer", question)
        else:
            latency_ms = int((time.time() - start_time) * 1000)
            _exact_citations = exact_cached_response.get("citations", [])
            qa_log_id = _log_qa_with_fresh_session(
                question=question,
                answer=exact_cached_response["answer"],
                episode_ids=[c["episode_id"] for c in _exact_citations],
                latency_ms=latency_ms,
                user_ip=user_ip,
                is_cached=True,
                is_answered=len(_exact_citations) > 0,
                log_interaction=log_interaction,
                context="qa_stream_exact_cache_logging",
            )
            # Sanitize cached headline to fix legacy issues (fragments, questions, etc.)
            cached_headline = sanitize_shareable_headline(
                exact_cached_response.get('shareable_headline', ''),
                exact_cached_response['answer']
            )
            yield f"data: {json.dumps({'type': 'chunk', 'text': exact_cached_response['answer']})}\n\n"
            yield f"data: {json.dumps({'type': 'citations', 'citations': _exact_citations})}\n\n"
            yield f"data: {json.dumps({'type': 'follow_up', 'questions': exact_cached_response.get('follow_up_questions', [])})}\n\n"
            yield f"data: {json.dumps({'type': 'headline', 'text': cached_headline})}\n\n"
            yield f"data: {json.dumps({'type': 'done', 'qa_log_id': qa_log_id, 'latency_ms': latency_ms, 'cached': True, 'answer_source': exact_cached_response.get('answer_source', 'openai'), 'answer_status': exact_cached_response.get('answer_status', 'generated'), 'fallback_reason': exact_cached_response.get('fallback_reason')})}\n\n"
            return

    embed_started_at = time.perf_counter()
    
    # ── Query Preprocessing for Better Retrieval ──
    processed_query = preprocess_query(question)
    retrieval_query = optimize_for_retrieval(processed_query)
    
    if processed_query.key_terms:
        logger.info("Stream query key terms: %s", processed_query.key_terms)
    
    query_embedding = embed_text(retrieval_query)
    embed_ms = int((time.perf_counter() - embed_started_at) * 1000)

    cached_response = cache.get(norm_q, query_embedding) if cache_allowed else None
    if cached_response:
        cached_response = _ensure_answer_status_fields(cached_response)
        if _is_degraded_cached_answer(cached_response):
            logger.info("Ignoring degraded stream similarity cache entry for '%.80s'; regenerating answer", question)
        else:
            latency_ms = int((time.time() - start_time) * 1000)
            _cached_citations = cached_response.get("citations", [])
            qa_log_id = _log_qa_with_fresh_session(
                question=question,
                answer=cached_response["answer"],
                episode_ids=[c["episode_id"] for c in _cached_citations],
                latency_ms=latency_ms,
                user_ip=user_ip,
                is_cached=True,
                is_answered=len(_cached_citations) > 0,
                log_interaction=log_interaction,
                context="qa_stream_similarity_cache_logging",
            )
            # Stream the full cached answer as a single chunk for instant display
            # Sanitize cached headline to fix legacy issues (fragments, questions, etc.)
            cached_headline = sanitize_shareable_headline(
                cached_response.get('shareable_headline', ''),
                cached_response['answer']
            )
            yield f"data: {json.dumps({'type': 'chunk', 'text': cached_response['answer']})}\n\n"
            yield f"data: {json.dumps({'type': 'citations', 'citations': cached_response.get('citations', [])})}\n\n"
            yield f"data: {json.dumps({'type': 'follow_up', 'questions': cached_response.get('follow_up_questions', [])})}\n\n"
            yield f"data: {json.dumps({'type': 'headline', 'text': cached_headline})}\n\n"
            yield f"data: {json.dumps({'type': 'done', 'qa_log_id': qa_log_id, 'latency_ms': latency_ms, 'cached': True, 'answer_source': cached_response.get('answer_source', 'openai'), 'answer_status': cached_response.get('answer_status', 'generated'), 'fallback_reason': cached_response.get('fallback_reason')})}\n\n"
            return

    # ── Phase 1: DB-heavy work (retrieval) — keep session open ──
    retrieval_started_at = time.perf_counter()
    retrieval_rewrite_applied = False
    retrieval_query_used = retrieval_query
    retrieval_result = retrieve_chunks_two_tier(db, query_embedding)
    answer_chunks = retrieval_result['answer_chunks']
    citation_episodes = retrieval_result['citation_episodes']

    all_episode_ids = list({chunk.episode_id for chunk, _ in answer_chunks})
    episode_map = load_episode_map(db, all_episode_ids)

    chunk_payloads = []
    for chunk, similarity in answer_chunks:
        episode = episode_map.get(chunk.episode_id)
        if not episode:
            continue
        chunk_payloads.append({
            "text": chunk.text,
            "start_time": chunk.start_time,
            "end_time": chunk.end_time,
            "episode": {
                "id": episode.id,
                "title": episode.title,
                "audio_url": episode.audio_url or "",
                "published_year": episode.published_at.year if episode.published_at else None,
            },
            "similarity": similarity,
        })

    citation_payloads = []
    for cit in citation_episodes:
        episode = episode_map.get(cit['episode_id'])
        if not episode:
            continue
        citation_payloads.append({
            "text": cit['chunk'].text,
            "start_time": cit['chunk'].start_time,
            "end_time": cit['chunk'].end_time,
            "episode": {"id": episode.id, "title": episode.title, "audio_url": episode.audio_url or "", "published_year": episode.published_at.year if episode.published_at else None},
            "similarity": cit['similarity'],
            "relevance_score": cit['relevance_score'],
            "total_relevant_chunks": cit['total_relevant_chunks'],
        })

    if _should_retry_retrieval_with_rewrite(chunk_payloads):
        rewritten_query = build_low_match_rewrite(processed_query)
        if rewritten_query and rewritten_query.lower() != retrieval_query.lower():
            try:
                rewrite_embedding = embed_text(rewritten_query)
                rewritten_result = retrieve_chunks_two_tier(db, rewrite_embedding)
                rewritten_answer_chunks = rewritten_result['answer_chunks']
                rewritten_citation_episodes = rewritten_result['citation_episodes']

                rewritten_episode_ids = list({chunk.episode_id for chunk, _ in rewritten_answer_chunks})
                rewritten_episode_map = load_episode_map(db, rewritten_episode_ids)

                rewritten_chunk_payloads = []
                for chunk, similarity in rewritten_answer_chunks:
                    episode = rewritten_episode_map.get(chunk.episode_id)
                    if not episode:
                        continue
                    rewritten_chunk_payloads.append({
                        "text": chunk.text,
                        "start_time": chunk.start_time,
                        "end_time": chunk.end_time,
                        "episode": {
                            "id": episode.id,
                            "title": episode.title,
                            "audio_url": episode.audio_url or "",
                            "published_year": episode.published_at.year if episode.published_at else None,
                        },
                        "similarity": similarity,
                    })

                rewritten_citation_payloads = []
                for cit in rewritten_citation_episodes:
                    episode = rewritten_episode_map.get(cit['episode_id'])
                    if not episode:
                        continue
                    rewritten_citation_payloads.append({
                        "text": cit['chunk'].text,
                        "start_time": cit['chunk'].start_time,
                        "end_time": cit['chunk'].end_time,
                        "episode": {"id": episode.id, "title": episode.title, "audio_url": episode.audio_url or "", "published_year": episode.published_at.year if episode.published_at else None},
                        "similarity": cit['similarity'],
                        "relevance_score": cit['relevance_score'],
                        "total_relevant_chunks": cit['total_relevant_chunks'],
                    })

                if _retrieval_confidence(rewritten_chunk_payloads) > _retrieval_confidence(chunk_payloads):
                    chunk_payloads = rewritten_chunk_payloads
                    citation_payloads = rewritten_citation_payloads
                    retrieval_rewrite_applied = True
                    retrieval_query_used = rewritten_query
                    logger.info("Applied low-match retrieval rewrite for stream question='%.80s'", question)
            except Exception as exc:  # noqa: BLE001
                logger.warning("Low-match stream rewrite retrieval failed; continuing with original retrieval: %s", exc)
    retrieval_ms = int((time.perf_counter() - retrieval_started_at) * 1000)

    # ── Release the original DB session before the long streaming phase ──
    # This prevents Neon's idle-in-transaction timeout from killing the connection.
    safe_close_session(db, context="qa_stream_retrieval_phase")

    # ── Phase 2: OpenAI streaming — no DB needed ──
    from app.qa.answer import generate_intelligent_answer_stream, _generate_degraded_answer
    full_answer = ""
    answer_source = "openai"
    answer_status = "generated"
    fallback_reason = None
    ranked = sorted(chunk_payloads, key=lambda c: c.get("similarity", 0), reverse=True)
    stream_answer_started_at = time.perf_counter()
    if settings.answer_generation_provider == "openai":
        try:
            for text_chunk in generate_intelligent_answer_stream(question, ranked[:6], context=context or []):
                full_answer += text_chunk
        except Exception as e:
            logger.error("Streaming answer generation failed: %s", e, exc_info=True)
            full_answer = _generate_degraded_answer(question)
            answer_source = "basic_fallback"
            answer_status = "generation_failed"
            fallback_reason = type(e).__name__
    else:
        full_answer = _generate_degraded_answer(question)
        answer_source = "basic_fallback"
        answer_status = "generation_failed"
        fallback_reason = "provider_disabled"
    answer_ms = int((time.perf_counter() - stream_answer_started_at) * 1000)

    # ── Send citations immediately — no extra latency ──
    from app.qa.answer import _build_citations, generate_follow_up_questions, generate_shareable_headline

    citation_started_at = time.perf_counter()
    refined_citation_chunks = (
        _select_citations_with_fresh_session(
            question=question,
            answer_text=full_answer,
            candidate_episodes=citation_payloads,
            context="qa_stream_citation_segment_selection",
        )
        if citation_payloads else []
    )
    citations = _build_citations(refined_citation_chunks) if refined_citation_chunks else []
    grounded = enforce_answer_grounding(full_answer, citations)
    full_answer = grounded.answer or _generate_degraded_answer(question)
    citations = grounded.citations
    if grounded.unsupported_names:
        logger.warning(
            "Removed unsupported named attributions from stream answer: %s",
            ", ".join(grounded.unsupported_names),
        )
    if not citations:
        answer_status = "needs_refinement"
        fallback_reason = "no_supported_citations"
    citation_ms = int((time.perf_counter() - citation_started_at) * 1000)

    # ── Start follow-up and headline generation in background threads ──
    # These run concurrently while we yield citations and log to the DB,
    # saving ~1–3 s that would otherwise be blocking OpenAI calls after
    # the user has already seen the full answer and citations.
    _follow_up_ctx = citation_payloads or chunk_payloads
    _metadata_executor = concurrent.futures.ThreadPoolExecutor(max_workers=2)
    follow_up_future = _metadata_executor.submit(
        generate_follow_up_questions, question, full_answer, _follow_up_ctx
    )
    headline_future = _metadata_executor.submit(
        generate_shareable_headline, question, full_answer, _follow_up_ctx
    )

    # Buffering until this point prevents unsupported model text from reaching
    # the client before deterministic citation checks can retract it.
    yield f"data: {json.dumps({'type': 'chunk', 'text': full_answer})}\n\n"
    yield f"data: {json.dumps({'type': 'citations', 'citations': citations})}\n\n"

    # ── Phase 3: Log result with a fresh DB session ──
    latency_ms = int((time.time() - start_time) * 1000)
    logging_started_at = time.perf_counter()
    qa_log_id = _log_qa_with_fresh_session(
        question=question,
        answer=full_answer,
        episode_ids=[c["episode_id"] for c in citations],
        latency_ms=latency_ms,
        user_ip=user_ip,
        is_cached=False,
        is_answered=len(citations) > 0,
        log_interaction=log_interaction,
        context="qa_stream_logging_phase",
    )
    logging_ms = int((time.perf_counter() - logging_started_at) * 1000)
    _log_phase_timings(
        "answer_question_stream",
        question,
        {
            "embed_ms": embed_ms,
            "retrieval_ms": retrieval_ms,
            "answer_ms": answer_ms,
            "citation_ms": citation_ms,
            "logging_ms": logging_ms,
            "total_ms": latency_ms,
        },
        {
            "citations": len(citations),
            "cached": False,
            "retrieval_rewrite_applied": retrieval_rewrite_applied,
            "retrieval_query_used_preview": retrieval_query_used[:80],
        },
    )

    # ── Collect metadata (background threads should be done by now) ──
    # Important: Get headline BEFORE sending done event so frontend can use it immediately
    try:
        follow_ups = follow_up_future.result(timeout=15)
    except Exception as e:
        logger.warning("Follow-up generation failed in stream: %s", e)
        follow_ups = []
    
    try:
        shareable_headline = headline_future.result(timeout=15)
    except Exception as e:
        logger.warning("Headline generation failed in stream: %s", e)
        shareable_headline = ""
    finally:
        _metadata_executor.shutdown(wait=False)

    # ── Send metadata before "done" so they're available for card generation ──
    yield f"data: {json.dumps({'type': 'follow_up', 'questions': follow_ups})}\n\n"
    yield f"data: {json.dumps({'type': 'headline', 'text': shareable_headline})}\n\n"

    # ── Mark the answer complete AFTER metadata is ready ──
    # This ensures the frontend has all data it needs for card generation
    done_payload = {
        "type": "done",
        "qa_log_id": qa_log_id,
        "latency_ms": latency_ms,
        "answer_source": answer_source,
        "answer_status": answer_status,
    }
    if fallback_reason:
        done_payload["fallback_reason"] = fallback_reason
    yield f"data: {json.dumps(done_payload)}\n\n"

    # Cache for next time (normalized question for better hit rate)
    cache_payload = {
        "question": question,
        "answer": full_answer,
        "citations": citations,
        "follow_up_questions": follow_ups,
        "shareable_headline": shareable_headline,
        "latency_ms": latency_ms,
        "qa_log_id": qa_log_id,
        "answer_source": answer_source,
        "answer_status": answer_status,
    }
    if fallback_reason:
        cache_payload["fallback_reason"] = fallback_reason
    if _is_degraded_cached_answer(cache_payload):
        logger.info("Skipping cache PUT for degraded streaming answer to '%.80s'", question)
    elif _is_incomplete_answer(full_answer):
        logger.warning("Skipping cache PUT for incomplete streaming answer to '%.80s' (answer ends: '...%.50s')",
                      question, full_answer[-50:] if full_answer else "")
    else:
        if cache_allowed:
            cache.put(norm_q, query_embedding, cache_payload)

    gc.collect()
