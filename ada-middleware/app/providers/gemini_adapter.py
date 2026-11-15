import json
import time
from typing import Any
import httpx

from app.providers.base import (
    LLMProvider,
    ProviderAuthError,
    ProviderError,
    ProviderRateLimitError,
    ProviderResult,
    parse_json_body,
    require_text,
)


class GeminiAdapter(LLMProvider):
    """Adaptador para Google Gemini API (Google AI Studio / generativelanguage)."""

    name = "gemini"
    BASE_URL = "https://generativelanguage.googleapis.com/v1beta/models"

    def __init__(self, api_key: str, model: str, timeout: float = 30.0) -> None:
        self._api_key = api_key.strip()
        self._model = model.strip()
        self._timeout = timeout

    def is_configured(self) -> bool:
        return bool(self._api_key)

    async def generate_json(
        self,
        system_prompt: str,
        user_prompt: str,
        json_schema: dict[str, Any],
        timeout: float | None = None,
    ) -> ProviderResult:
        if not self.is_configured():
            raise ProviderAuthError("GEMINI_API_KEY no está configurada.")

        schema_hint = json.dumps(json_schema, ensure_ascii=False)
        full_system = (
            f"{system_prompt}\n\n"
            "Responde ÚNICAMENTE con un objeto JSON válido que cumpla exactamente este JSON Schema:\n"
            f"{schema_hint}"
        )

        # La API key va en cabecera y no en la URL, para que no quede en logs de httpx/proxies.
        url = f"{self.BASE_URL}/{self._model}:generateContent"
        headers = {"x-goog-api-key": self._api_key}
        payload = {
            "systemInstruction": {"parts": [{"text": full_system}]},
            "contents": [{"role": "user", "parts": [{"text": user_prompt}]}],
            "generationConfig": {
                "temperature": 0.4,
                "responseMimeType": "application/json",
            },
        }

        start = time.perf_counter()
        try:
            async with httpx.AsyncClient(timeout=timeout or self._timeout) as client:
                resp = await client.post(url, json=payload, headers=headers)
        except httpx.HTTPError as exc:
            raise ProviderError(f"Error de red con Gemini: {exc!r}") from exc

        latency_ms = int((time.perf_counter() - start) * 1000)

        if resp.status_code == 429:
            raise ProviderRateLimitError("Gemini alcanzó el límite de cuota/tasa (HTTP 429).")
        if resp.status_code in (401, 403):
            raise ProviderAuthError(f"Error de autenticación en Gemini (HTTP {resp.status_code}).")
        if resp.status_code >= 400:
            raise ProviderError(f"Gemini devolvió HTTP {resp.status_code}: {resp.text[:300]}")

        data = parse_json_body(resp, "Gemini")
        try:
            content = data["candidates"][0]["content"]["parts"][0]["text"]
        except (KeyError, IndexError, TypeError) as exc:
            raise ProviderError(f"Respuesta inesperada de Gemini: {str(data)[:300]}") from exc

        actual_model = data.get("modelVersion") if isinstance(data, dict) else None

        return ProviderResult(
            provider=self.name,
            model=actual_model or self._model,
            raw_json=require_text(content, "Gemini"),
            latency_ms=latency_ms,
        )
