"""Pruebas de regresión de la revisión de seguridad y robustez (noviembre 2026)."""
import asyncio
import time
import xml.etree.ElementTree as ET

import httpx
import pytest
from fastapi.testclient import TestClient

from app.config import settings
from app.exporters.gift import export_multichoice_to_gift
from app.exporters.moodle_xml import export_multichoice_to_moodle_xml
from app.main import create_app
from app.providers.base import (
    LLMProvider,
    ProviderBudgetExceededError,
    ProviderError,
    ProviderResult,
)
from app.providers.gemini_adapter import GeminiAdapter
from app.providers.openrouter_adapter import OpenRouterAdapter
from app.providers.router import ProviderRouter
from app.schemas.questions import MultipleChoiceQuestion, QuestionOption

MALICIOUS = '<p>Hola</p><img src=x onerror=alert(1)><script>alert(2)</script>'


def _question(text: str) -> MultipleChoiceQuestion:
    return MultipleChoiceQuestion(
        name="Pregunta de prueba",
        question_text=text,
        options=[
            QuestionOption(text="<b>A</b>", fraction=100, feedback="<i>ok</i>"),
            QuestionOption(text="B", fraction=0),
            QuestionOption(text="C", fraction=0),
        ],
        general_feedback="<svg onload=alert(3)>",
    )


# --- 1. El HTML generado por el LLM nunca llega sin escapar al Banco de preguntas ---

def test_moodle_xml_escapes_llm_html_even_if_it_starts_with_p() -> None:
    xml_str = export_multichoice_to_moodle_xml([_question(MALICIOUS)])
    root = ET.fromstring(xml_str)
    q = root.find("question")
    html_fields = [
        q.find("questiontext/text").text,
        q.find("generalfeedback/text").text,
        *[a.find("text").text for a in q.findall("answer")],
        *[a.find("feedback/text").text or "" for a in q.findall("answer")],
    ]
    for field in html_fields:
        assert "<img" not in field and "<script" not in field and "<svg" not in field
        assert "<b>" not in field and "<i>" not in field
    assert "&lt;img src=x onerror=alert(1)&gt;" in html_fields[0]


def test_moodle_xml_keeps_line_breaks_as_br() -> None:
    xml_str = export_multichoice_to_moodle_xml([_question("Línea 1\nx < 5 & y > 2")])
    text = ET.fromstring(xml_str).find("question/questiontext/text").text
    assert text == "<p>Línea 1<br>x &lt; 5 &amp; y &gt; 2</p>"


def test_gift_declares_html_format_and_escapes_tags() -> None:
    gift_str = export_multichoice_to_gift([_question(MALICIOUS)])
    assert "::Pregunta de prueba::[html]" in gift_str
    for tag in ("<img", "<script", "<svg", "<b>", "<i>"):
        assert tag not in gift_str
    assert "&lt;img src\\=x onerror\\=alert(1)&gt;" in gift_str


# --- 3. Documentación interactiva desactivada por defecto ---

def test_docs_disabled_by_default() -> None:
    client = TestClient(create_app(enable_docs=False))
    assert client.get("/docs").status_code == 404
    assert client.get("/openapi.json").status_code == 404


# --- Token de servicio fail-closed ---

@pytest.mark.parametrize("token", ["", "dev-ada-token", "cambia-este-token-secreto-local"])
def test_insecure_service_token_rejects_requests(monkeypatch: pytest.MonkeyPatch, token: str) -> None:
    monkeypatch.setattr(settings, "ada_service_token", token)
    client = TestClient(create_app(enable_docs=False))
    resp = client.post("/v1/questions/generate", headers={"X-ADA-Token": token}, json={"topic": "Grafos"})
    assert resp.status_code == 503


def test_wrong_token_is_unauthorized(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(settings, "ada_service_token", "un-token-largo-y-secreto-de-prueba")
    client = TestClient(create_app(enable_docs=False))
    resp = client.post("/v1/questions/generate", headers={"X-ADA-Token": "otro"}, json={"topic": "Grafos"})
    assert resp.status_code == 401


# --- 7. Respuestas no JSON / vacías del proveedor son ProviderError (permiten fallback) ---

def _mock_httpx(monkeypatch: pytest.MonkeyPatch, handler) -> None:
    original = httpx.AsyncClient

    def factory(**kwargs):
        return original(transport=httpx.MockTransport(handler), **kwargs)

    monkeypatch.setattr(httpx, "AsyncClient", factory)


def test_openrouter_non_json_body_raises_provider_error(monkeypatch: pytest.MonkeyPatch) -> None:
    _mock_httpx(monkeypatch, lambda req: httpx.Response(200, text="<html>Bad gateway</html>"))
    adapter = OpenRouterAdapter(api_key="k", model="openrouter/free")
    with pytest.raises(ProviderError, match="no JSON"):
        asyncio.run(adapter.generate_json("s", "u", {}))


def test_openrouter_null_content_raises_provider_error(monkeypatch: pytest.MonkeyPatch) -> None:
    body = {"model": "x", "choices": [{"message": {"content": None}}]}
    _mock_httpx(monkeypatch, lambda req: httpx.Response(200, json=body))
    adapter = OpenRouterAdapter(api_key="k", model="openrouter/free")
    with pytest.raises(ProviderError, match="vacía"):
        asyncio.run(adapter.generate_json("s", "u", {}))


def test_openrouter_reports_actual_model(monkeypatch: pytest.MonkeyPatch) -> None:
    body = {"model": "meta-llama/llama-3.3-70b-instruct:free", "choices": [{"message": {"content": "{}"}}]}
    _mock_httpx(monkeypatch, lambda req: httpx.Response(200, json=body))
    result = asyncio.run(OpenRouterAdapter(api_key="k", model="openrouter/free").generate_json("s", "u", {}))
    assert result.model == "meta-llama/llama-3.3-70b-instruct:free"


def test_gemini_sends_key_in_header_not_url(monkeypatch: pytest.MonkeyPatch) -> None:
    seen: dict[str, httpx.Request] = {}

    def handler(req: httpx.Request) -> httpx.Response:
        seen["req"] = req
        return httpx.Response(200, json={"candidates": [{"content": {"parts": [{"text": "{}"}]}}]})

    _mock_httpx(monkeypatch, handler)
    asyncio.run(GeminiAdapter(api_key="secreto123", model="gemini-test").generate_json("s", "u", {}))
    assert "secreto123" not in str(seen["req"].url)
    assert seen["req"].headers["x-goog-api-key"] == "secreto123"


# --- 6. Presupuesto de tiempo único: el fallback recibe tiempo y nunca se excede ---

class _FakeProvider(LLMProvider):
    def __init__(self, name: str, fail: bool) -> None:
        self.name = name
        self._fail = fail
        self.timeouts: list[float | None] = []

    def is_configured(self) -> bool:
        return True

    async def generate_json(self, system_prompt, user_prompt, json_schema, timeout=None) -> ProviderResult:
        self.timeouts.append(timeout)
        if self._fail:
            raise ProviderError("caído")
        return ProviderResult(provider=self.name, model="m", raw_json="{}", latency_ms=1)


def _router_with(monkeypatch: pytest.MonkeyPatch, primary: _FakeProvider, fallback: _FakeProvider) -> ProviderRouter:
    monkeypatch.setattr(settings, "ada_primary_provider", primary.name)
    monkeypatch.setattr(settings, "ada_fallback_provider", fallback.name)
    monkeypatch.setattr(settings, "ada_timeout_seconds", 20.0)
    router = ProviderRouter()
    router._providers = {primary.name: primary, fallback.name: fallback}
    return router


def test_router_caps_provider_timeout_to_remaining_budget(monkeypatch: pytest.MonkeyPatch) -> None:
    primary, fallback = _FakeProvider("p", fail=True), _FakeProvider("f", fail=False)
    router = _router_with(monkeypatch, primary, fallback)
    result = asyncio.run(router.generate_json("s", "u", {}, deadline=time.monotonic() + 10))
    assert result.provider == "f"
    assert primary.timeouts[0] <= 10 and fallback.timeouts[0] <= 10


class _SlowProvider(_FakeProvider):
    """Ignora el timeout recibido (como httpx cuando el servidor envía datos lentamente)."""

    async def generate_json(self, system_prompt, user_prompt, json_schema, timeout=None) -> ProviderResult:
        self.timeouts.append(timeout)
        await asyncio.sleep(10)
        return ProviderResult(provider=self.name, model="m", raw_json="{}", latency_ms=1)


def test_router_enforces_wall_clock_timeout_and_falls_back(monkeypatch: pytest.MonkeyPatch) -> None:
    slow, fallback = _SlowProvider("lento", fail=False), _FakeProvider("f", fail=False)
    router = _router_with(monkeypatch, slow, fallback)
    monkeypatch.setattr(settings, "ada_timeout_seconds", 0.2)
    start = time.monotonic()
    result = asyncio.run(router.generate_json("s", "u", {}, deadline=time.monotonic() + 30))
    assert result.provider == "f"
    assert time.monotonic() - start < 2


def test_router_stops_when_budget_is_exhausted(monkeypatch: pytest.MonkeyPatch) -> None:
    primary, fallback = _FakeProvider("p", fail=False), _FakeProvider("f", fail=False)
    router = _router_with(monkeypatch, primary, fallback)
    with pytest.raises(ProviderBudgetExceededError):
        asyncio.run(router.generate_json("s", "u", {}, deadline=time.monotonic() + 1))
    assert primary.timeouts == [] and fallback.timeouts == []
