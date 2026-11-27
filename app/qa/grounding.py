"""Deterministic answer/citation integrity checks.

The language model may only attribute an idea to a named person when a retained
citation both names that person and substantively overlaps the attributed
sentence. This module is intentionally model-independent so the trust boundary
does not depend on another generation call.
"""

from __future__ import annotations

import re
from dataclasses import dataclass

from app.qa.citation_validation import validate_citations


_NAME_RE = re.compile(
    r"\b(?:Dr\.\s+)?([A-Z][a-z]+(?:\s+[A-Z][a-z]+){1,3})(?:[’']s)?\b"
)
_NON_PERSON_NAMES = {
    "Mirror Talk",
    "Ask Mirror Talk",
    "Question Of The Day",
}


@dataclass(frozen=True)
class GroundingResult:
    answer: str
    citations: list[dict]
    unsupported_names: tuple[str, ...]


def _sentences(text: str) -> list[str]:
    return [part.strip() for part in re.split(r"(?<=[.!?])\s+", text or "") if part.strip()]


def _person_names(sentence: str) -> set[str]:
    names = {match.group(1).strip() for match in _NAME_RE.finditer(sentence or "")}
    return {name for name in names if name not in _NON_PERSON_NAMES}


def _citation_names(citation: dict) -> str:
    return " ".join(
        str(citation.get(key, ""))
        for key in ("episode_title", "title", "text")
    ).lower()


def _supports_named_sentence(name: str, sentence: str, citations: list[dict]) -> bool:
    named = [citation for citation in citations if name.lower() in _citation_names(citation)]
    if not named:
        return False
    supported, _ = validate_citations(sentence, named, min_relevance=60.0)
    return bool(supported)


def enforce_answer_grounding(answer: str, citations: list[dict]) -> GroundingResult:
    """Remove unsupported named attributions and reject irrelevant citations."""
    relevant, _ = validate_citations(answer, citations or [], min_relevance=60.0)
    kept_sentences: list[str] = []
    unsupported: set[str] = set()

    for sentence in _sentences(answer):
        names = _person_names(sentence)
        invalid = {
            name for name in names
            if not _supports_named_sentence(name, sentence, relevant)
        }
        if invalid:
            unsupported.update(invalid)
            continue
        kept_sentences.append(sentence)

    grounded_answer = " ".join(kept_sentences).strip()
    if grounded_answer:
        relevant, _ = validate_citations(grounded_answer, relevant, min_relevance=60.0)
    else:
        relevant = []

    return GroundingResult(
        answer=grounded_answer,
        citations=relevant,
        unsupported_names=tuple(sorted(unsupported)),
    )
