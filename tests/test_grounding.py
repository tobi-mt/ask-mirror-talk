from app.qa.grounding import enforce_answer_grounding


def test_named_guest_claim_is_removed_without_a_supporting_citation():
    answer = (
        "Ryan Zofay says rock bottom creates transformation. "
        "A difficult season can still reveal what matters most."
    )
    citations = [{
        "episode_id": 398,
        "episode_title": "Mark Owens on Overcoming Addiction",
        "text": "Your moment of greatness starts now. This breakthrough story can encourage anyone.",
    }]

    result = enforce_answer_grounding(answer, citations)

    assert "Ryan Zofay" not in result.answer
    assert "what matters most" in result.answer
    assert result.citations == []
    assert result.unsupported_names == ("Ryan Zofay",)


def test_named_guest_claim_requires_name_and_semantic_support():
    answer = "Victoria Volk explains that grief needs acknowledgment and patient care."
    citations = [{
        "episode_id": 712,
        "episode_title": "Victoria Volk: Moving Through Grief",
        "text": (
            "Victoria Volk explains that grief needs acknowledgment, patience, "
            "and compassionate care while a person learns to carry loss."
        ),
    }]

    result = enforce_answer_grounding(answer, citations)

    assert result.answer == answer
    assert len(result.citations) == 1
    assert result.unsupported_names == ()


def test_matching_name_does_not_rescue_an_unrelated_excerpt():
    answer = "Marty Simon teaches that releasing grief deepens our capacity for love."
    citations = [{
        "episode_id": 99,
        "episode_title": "A conversation with Marty Simon",
        "text": "Welcome back to the show. Subscribe and visit the website for more episodes.",
    }]

    result = enforce_answer_grounding(answer, citations)

    assert result.answer == ""
    assert result.citations == []
    assert result.unsupported_names == ("Marty Simon",)
