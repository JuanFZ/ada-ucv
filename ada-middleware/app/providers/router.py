import asyncio
import logging
import time
from typing import Any

from app.config import settings
from app.providers.base import (
    LLMProvider,
    ProviderBudgetExceededError,
    ProviderError,
    ProviderResult,
)
from app.providers.gemini_adapter import GeminiAdapter
from app.providers.groq_adapter import GroqAdapter
from app.providers.mistral_adapter import MistralAdapter
from app.providers.openrouter_adapter import OpenRouterAdapter
from app.providers.sambanova_adapter import SambaNovaAdapter

logger = logging.getLogger("ada.middleware")

# No se inicia una llamada a un proveedor con menos de este margen restante.
MIN_ATTEMPT_SECONDS = 3.0


class ProviderRouter:
    """Enruta inferencias al proveedor primario y conmuta al fallback si hay cuota agotada o fallo."""

    def __init__(self) -> None:
        self._providers: dict[str, LLMProvider] = {
            "gemini": GeminiAdapter(
                api_key=settings.gemini_api_key,
                model=settings.gemini_model,
                timeout=settings.ada_timeout_seconds,
            ),
            "openrouter": OpenRouterAdapter(
                api_key=settings.openrouter_api_key,
                model=settings.openrouter_model,
                timeout=settings.ada_timeout_seconds,
            ),
            "sambanova": SambaNovaAdapter(
                api_key=settings.sambanova_api_key,
                model=settings.sambanova_model,
                timeout=settings.ada_timeout_seconds,
            ),
            "mistral": MistralAdapter(
                api_key=settings.mistral_api_key,
                model=settings.mistral_model,
                timeout=settings.ada_timeout_seconds,
            ),
            "groq": GroqAdapter(
                api_key=settings.groq_api_key,
                model=settings.groq_model,
                timeout=settings.ada_timeout_seconds,
            ),
        }

    def configured_providers(self) -> list[str]:
        return [name for name, prov in self._providers.items() if prov.is_configured()]

    def _resolve_order(self, requested: str) -> list[LLMProvider]:
        if requested != "auto":
            prov = self._providers.get(requested)
            if not prov:
                raise ProviderError(f"Proveedor desconocido: {requested}")
            return [prov]

        order: list[LLMProvider] = []
        for name in (settings.ada_primary_provider, settings.ada_fallback_provider):
            prov = self._providers.get(name)
            if prov and prov.is_configured() and prov not in order:
                order.append(prov)
        return order

    async def generate_json(
        self,
        system_prompt: str,
        user_prompt: str,
        json_schema: dict[str, Any],
        requested_provider: str = "auto",
        deadline: float | None = None,
    ) -> ProviderResult:
        """Prueba los proveedores en orden sin exceder `deadline` (instante de time.monotonic()).

        Cada llamada usa min(timeout del proveedor, tiempo restante), de modo que un
        proveedor lento no consume el tiempo que necesita el fallback.
        """
        candidates = self._resolve_order(requested_provider)
        if not candidates:
            raise ProviderError(
                "No hay proveedores de IA configurados. Define GEMINI_API_KEY u OPENROUTER_API_KEY en .env."
            )

        errors: list[str] = []
        for provider in candidates:
            timeout = settings.ada_timeout_seconds
            if deadline is not None:
                remaining = deadline - time.monotonic()
                if remaining < MIN_ATTEMPT_SECONDS:
                    errors.append(f"{provider.name}: omitido, presupuesto de tiempo agotado")
                    break
                timeout = min(timeout, remaining)
            try:
                # El timeout de httpx se aplica por fase (conexión, lectura de cada bloque...),
                # no al total: wait_for impone el límite de reloj de la llamada completa.
                return await asyncio.wait_for(
                    provider.generate_json(system_prompt, user_prompt, json_schema, timeout=timeout),
                    timeout=timeout,
                )
            except asyncio.TimeoutError:
                logger.warning("%s superó %.1f s; se intenta el siguiente proveedor.", provider.name, timeout)
                errors.append(f"{provider.name}: sin respuesta en {timeout:.1f} s")
                continue
            except ProviderError as exc:
                logger.warning("%s falló: %s", provider.name, exc)
                errors.append(f"{provider.name}: {exc}")
                continue

        if deadline is not None and deadline - time.monotonic() < MIN_ATTEMPT_SECONDS:
            raise ProviderBudgetExceededError(
                "Presupuesto de tiempo agotado: " + " | ".join(errors)
            )
        raise ProviderError("Todos los proveedores fallaron: " + " | ".join(errors))

