from abc import ABC, abstractmethod
from dataclasses import dataclass
from typing import Any


class ProviderError(RuntimeError):
    """Error base de comunicación con un proveedor de LLM."""


class ProviderRateLimitError(ProviderError):
    """Cuota o límite de tasa excedido (HTTP 429)."""


class ProviderAuthError(ProviderError):
    """Credencial ausente o inválida (HTTP 401/403)."""


class ProviderBudgetExceededError(ProviderError):
    """Se agotó el presupuesto de tiempo total de la petición."""


def parse_json_body(resp: Any, provider_name: str) -> Any:
    """Decodifica el cuerpo JSON de un proveedor; un cuerpo no JSON se trata como fallo del proveedor."""
    try:
        return resp.json()
    except ValueError as exc:
        content_type = resp.headers.get("content-type", "?")
        raise ProviderError(
            f"{provider_name} devolvió un cuerpo no JSON (HTTP {resp.status_code}, {content_type})."
        ) from exc


def require_text(content: Any, provider_name: str) -> str:
    """Exige que el contenido generado sea texto no vacío."""
    if not isinstance(content, str) or not content.strip():
        raise ProviderError(f"{provider_name} devolvió una respuesta vacía.")
    return content


@dataclass(frozen=True)
class ProviderResult:
    """Resultado crudo normalizado devuelto por un adaptador de LLM."""

    provider: str
    model: str
    raw_json: str
    latency_ms: int


class LLMProvider(ABC):
    """Puerto abstracto para desacoplar ADA de proveedores comerciales específicos."""

    name: str

    @abstractmethod
    def is_configured(self) -> bool:
        """Indica si el proveedor tiene API key configurada."""

    @abstractmethod
    async def generate_json(
        self,
        system_prompt: str,
        user_prompt: str,
        json_schema: dict[str, Any],
        timeout: float | None = None,
    ) -> ProviderResult:
        """Ejecuta inferencia y retorna una cadena JSON ajustada al esquema.

        `timeout` (segundos) permite al router recortar la espera al presupuesto
        restante de la petición; si es None se usa el timeout propio del adaptador.
        """

