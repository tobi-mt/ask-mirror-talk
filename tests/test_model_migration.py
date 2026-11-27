from app.core.config import Settings


def test_retired_deployment_models_are_migrated_even_when_env_is_stale():
    settings = Settings(
        answer_generation_model="gpt-4o-mini",
        answer_followup_model="gpt-5-mini",
        notification_generation_model="o3-pro",
    )

    assert settings.answer_generation_model == "gpt-6.2-sol"
    assert settings.answer_followup_model == "gpt-6.2-sol"
    assert settings.notification_generation_model == "gpt-6.2-astra"
