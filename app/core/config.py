from pydantic_settings import BaseSettings, SettingsConfigDict
from pydantic import field_validator, model_validator


class Settings(BaseSettings):
    model_config = SettingsConfigDict(
        env_file=".env",
        env_file_encoding="utf-8",
        extra="ignore"  # Ignore extra fields from .env
    )

    # Core
    app_name: str = "Ask Mirror Talk"
    environment: str = "dev"

    # Database
    database_url: str = "postgresql+psycopg://mirror:mirror@localhost:5432/mirror_talk"
    
    @field_validator("database_url")
    @classmethod
    def fix_database_url(cls, v: str) -> str:
        """
        Fix database URL for psycopg3 compatibility.
        
        We use psycopg3 (psycopg[binary]>=3.1.0), which requires the +psycopg dialect.
        
        Conversions:
        - postgres://...       → postgresql+psycopg://...
        - postgresql://...     → postgresql+psycopg://...  
        - postgresql+psycopg2://... → postgresql+psycopg://...
        - postgresql+psycopg://...  → postgresql+psycopg://... (no change)
        """
        import logging
        logger = logging.getLogger(__name__)
        
        original = v
        
        if v.startswith("postgres://"):
            #Render provides postgres://, convert to postgresql+psycopg://
            v = v.replace("postgres://", "postgresql+psycopg://", 1)
        elif v.startswith("postgresql+psycopg2://"):
            # Wrong dialect, we use psycopg3, not psycopg2
            v = v.replace("postgresql+psycopg2://", "postgresql+psycopg://", 1)
        elif v.startswith("postgresql://") and "+psycopg" not in v:
            # Missing dialect, add +psycopg for psycopg3
            v = v.replace("postgresql://", "postgresql+psycopg://", 1)
        
        if original != v:
            logger.info("Database URL converted for psycopg3 compatibility")
            logger.info("  From: %s://***", original.split('@')[0].split('//')[0])
            logger.info("  To:   %s://***", v.split('@')[0].split('//')[0])
        
        return v

    # Storage
    data_dir: str = "data"
    audio_dir: str = "data/audio"
    transcript_dir: str = "data/transcripts"

    # RSS
    rss_url: str = ""
    rss_poll_minutes: int = 60

    # Ingestion
    max_episodes_per_run: int = 3

    # Chunking
    max_chunk_chars: int = 1400
    min_chunk_chars: int = 300

    # Retrieval
    top_k: int = 6
    min_similarity: float = 0.15
    diversity_lambda: float = 0.7  # MMR: 0.0=max diversity, 1.0=max relevance
    max_cited_episodes: int = 5  # Maximum number of episodes to cite in response

    # Embeddings
    embedding_provider: str = "local"  # local | sentence_transformers | openai
    embedding_dim: int = 384
    # Keep this aligned with stored chunk vectors. Switch to text-embedding-3-large
    # only as part of a full re-embedding migration.
    embedding_model: str = "text-embedding-3-small"

    # Transcription
    transcription_provider: str = "openai"  # openai | faster_whisper | none
    whisper_model: str = "tiny"  # Only used if transcription_provider="faster_whisper"
    openai_api_key: str | None = None  # OpenAI API key for transcription (optional if using faster_whisper)

    # Answer Generation
    answer_generation_provider: str = "openai"  # openai | basic
    answer_generation_model: str = "gpt-6.2-sol"
    answer_followup_model: str = "gpt-6.2-sol"
    notification_generation_model: str = "gpt-6.2-sol"
    openai_reasoning_effort: str = "low"
    answer_max_tokens: int = 800  # Maximum tokens for generated answers
    answer_temperature: float = 0.7  # 0.0 = deterministic, 1.0 = creative
    low_match_retrieval_confidence_threshold: float = 0.42  # Trigger second-pass retrieval rewrite below this confidence
    low_match_best_similarity_threshold: float = 0.36  # Trigger second-pass retrieval when top chunk similarity is weak
    cache_similarity_threshold: float = 0.89  # Minimum cosine similarity for cache hits (lowered from 0.92 to improve hit rate)
    cache_ttl_seconds: int = 604800  # Cache TTL (default: 7 days) to improve repeat-question hit rate
    cache_namespace: str = "citations-v4-grounded"  # invalidate pre-grounding cached answers
    weak_match_prewarm_enabled: bool = True
    weak_match_prewarm_daily_limit: int = 12
    weak_match_prewarm_lookback_days: int = 30

    @field_validator(
        "answer_generation_model",
        "answer_followup_model",
        "notification_generation_model",
        mode="before",
    )
    @classmethod
    def migrate_retired_generation_models(cls, value: str) -> str:
        """Prevent stale deployment variables from selecting retired models."""
        import logging

        name = str(value or "").strip().lower()
        replacement = None
        if name in {"gpt-5-pro", "o3-pro"}:
            replacement = "gpt-6.2-astra"
        elif name.startswith("gpt-4o") or name.startswith("gpt-5") or name == "o3":
            replacement = "gpt-6.2-sol"
        if replacement:
            logging.getLogger(__name__).warning(
                "Configured retired model %s was migrated to %s", value, replacement
            )
            return replacement
        return str(value)

    @field_validator("openai_reasoning_effort")
    @classmethod
    def validate_reasoning_effort(cls, value: str) -> str:
        effort = str(value or "low").lower()
        if effort not in {"low", "medium", "high", "xhigh", "max"}:
            raise ValueError("OPENAI_REASONING_EFFORT must be low, medium, high, xhigh, or max")
        return effort

    # Persistent cache (optional Redis backend — survives restarts/deploys)
    redis_url: str | None = None  # e.g. redis://default:password@host:6379

    # Rate Limiting
    rate_limit_per_minute: int = 20
    rate_limit_per_day: int = 100  # Daily limit to prevent single IP domination
    rate_limit_burst_threshold: int = 5  # Identical questions in short time = suspicious
    rate_limit_burst_window: int = 300  # 5 minutes
    rate_limit_same_question_per_day: int = 25  # Cap repeated identical prompts per IP/day
    # Global ceilings protect OpenAI spend even if a client rotates forwarded IPs.
    global_rate_limit_per_minute: int = 120
    global_rate_limit_per_day: int = 3000
    media_rate_limit_per_hour: int = 30
    push_rate_limit_per_hour: int = 60

    # Conversation context is untrusted client input. Cap it and never use a
    # context-aware request to read or write the shared answer cache.
    max_context_turns: int = 8
    max_context_chars: int = 6000

    # Optional proxy verification. When set, the backend trusts the visitor IP
    # only if the WordPress proxy presents the shared secret.
    trusted_proxy_secret: str = ""
    allow_public_cache_bypass: bool = False
    debug_bypass_key: str = ""

    # API
    allowed_origins: str = ""  # comma-separated origins for CORS
    analytics_hash_salt: str = "change-this-analytics-salt"  # HMAC salt; set a private production value
    question_guardrails_enabled: bool = True

    # Admin dashboard
    admin_enabled: bool = True
    admin_user: str = "admin"
    admin_password: str = "change-me"
    admin_ip_allowlist: str = ""  # comma-separated CIDRs or IPs

    # Push Notifications (VAPID)
    vapid_public_key: str = ""  # Base64url-encoded public key for browser subscriptions
    vapid_private_key: str = ""  # PEM-encoded private key for signing push messages
    vapid_claim_email: str = ""  # Contact email for VAPID claims (e.g. mailto:you@example.com)
    notify_new_episode_after_ingest: bool = True
    notify_new_episode_max_age_days: int = 14

    # Quote selector safety and rollout controls
    quote_selector_advanced_enabled: bool = True
    quote_selector_tuning_enabled: bool = True
    quote_selector_model_enabled: bool = True
    quote_selector_ensemble_enabled: bool = False
    quote_selector_fallback_enabled: bool = True
    quote_selector_shadow_mode_enabled: bool = False
    quote_selector_max_weight_delta: float = 0.03
    quote_selector_min_weight: float = 0.1
    quote_selector_max_weight: float = 3.0
    quote_selector_rollback_min_feedback_score: float = 0.0

    # Card template A/B testing and variant controls
    card_template_ab_testing_enabled: bool = True
    card_template_bold_variant_enabled: bool = False  # Feature flag for bold/high-contrast variant
    card_template_bold_variant_rollout_pct: int = 0  # Percentage of users (0-100) to receive bold variant
    card_template_track_engagement_enabled: bool = True  # Enable tracking of template performance


    @field_validator("vapid_private_key")
    @classmethod
    def fix_vapid_pem(cls, v: str) -> str:
        """Ensure literal \\n in PEM env vars become real newlines."""
        if v and "\\n" in v:
            v = v.replace("\\n", "\n")
        return v

    @field_validator("admin_password")
    @classmethod
    def warn_default_admin_password(cls, v: str) -> str:
        import logging
        if v == "change-me":
            logging.getLogger(__name__).warning(
                "⚠️  admin_password is set to the default 'change-me'. "
                "Set ADMIN_PASSWORD in your environment before deploying."
            )
        return v

    @model_validator(mode="after")
    def enforce_production_safety(self):
        """Fail closed when production still uses placeholder secrets."""
        import logging

        logger = logging.getLogger(__name__)
        production = self.environment.strip().lower() in {"production", "prod"}
        weak_admin = (not self.admin_password) or self.admin_password.strip().lower() in {
            "change-me", "changeme", "admin", "password",
        }
        if production and weak_admin and self.admin_enabled:
            logger.critical(
                "Admin surface disabled: ADMIN_PASSWORD is a default/empty value in production."
            )
            self.admin_enabled = False
        if production and self.analytics_hash_salt in {"", "change-this-analytics-salt"}:
            logger.critical(
                "ANALYTICS_HASH_SALT is still the public default. Set a private production value."
            )
        return self


settings = Settings()
