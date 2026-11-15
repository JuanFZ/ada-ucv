from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    """Configuración del Middleware ADA cargada desde variables de entorno."""

    model_config = SettingsConfigDict(env_file=".env", env_file_encoding="utf-8", extra="ignore")

    # Sin valor por defecto utilizable: si falta en .env, el Middleware rechaza todas
    # las peticiones (fail-closed) en lugar de aceptar un token conocido públicamente.
    ada_service_token: str = ""
    # Documentación interactiva (/docs, /redoc, /openapi.json): solo para desarrollo.
    ada_enable_docs: bool = False
    ada_primary_provider: str = "gemini"
    ada_fallback_provider: str = "openrouter"

    gemini_api_key: str = ""
    gemini_model: str = "gemini-3.5-flash-lite"

    openrouter_api_key: str = ""
    openrouter_model: str = "openrouter/free"

    sambanova_api_key: str = ""
    sambanova_model: str = "Meta-Llama-3.3-70B-Instruct"

    mistral_api_key: str = ""
    mistral_model: str = "mistral-small-latest"

    groq_api_key: str = ""
    groq_model: str = "llama-3.3-70b-versatile"

    # Tiempo máximo por llamada a un proveedor.
    ada_timeout_seconds: float = 20.0
    # Presupuesto total por petición (todos los intentos y fallbacks). Debe ser
    # menor que el timeout configurado en local_ada para que el docente reciba
    # siempre una respuesta del Middleware y no un corte de cURL.
    ada_total_budget_seconds: float = 40.0
    ada_max_retries: int = 1


# Valores de ejemplo que nunca deben aceptarse como token real.
INSECURE_SERVICE_TOKENS = frozenset({"", "dev-ada-token", "cambia-este-token-secreto-local"})


def service_token_is_secure(token: str) -> bool:
    return token.strip() not in INSECURE_SERVICE_TOKENS


settings = Settings()

