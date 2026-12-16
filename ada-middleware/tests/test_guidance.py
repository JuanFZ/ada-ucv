"""Pruebas de la orientación contextualizada (catálogo versionado + validación de salida)."""
import asyncio
import json

import pytest
from fastapi.testclient import TestClient

from app.agent.guidance import GuidanceError, GuidanceOrchestrator
from app.config import settings
from app.knowledge.catalog import load_catalog
from app.main import create_app
from app.providers.base import ProviderResult
from app.schemas.guidance import GuidanceRequest


class _ScriptedRouter:
    """Router falso que devuelve respuestas predefinidas y guarda los prompts recibidos."""

    def __init__(self, *raw_outputs: str) -> None:
        self._outputs = list(raw_outputs)
        self.prompts: list[str] = []

    async def generate_json(self, system_prompt, user_prompt, json_schema, requested_provider="auto", deadline=None):
        self.prompts.append(user_prompt)
        return ProviderResult(provider="fake", model="fake-1", raw_json=self._outputs.pop(0), latency_ms=5)


def _ask(router: _ScriptedRouter, **kwargs) -> object:
    req = GuidanceRequest(question="¿Cómo importo el archivo XML?", **kwargs)
    return asyncio.run(GuidanceOrchestrator(router=router).answer(req))


def test_catalog_loads_and_covers_both_versions() -> None:
    catalog = load_catalog()
    ids = {t.id for t in catalog.tasks}
    assert {"ada_uso", "importar_preguntas"} <= ids
    for task in catalog.tasks:
        assert set(task.versions) == {"4.5", "5.0"}, task.id


def test_prompt_uses_only_the_requested_version_steps() -> None:
    router = _ScriptedRouter(json.dumps({"in_scope": True, "task_ids": ["importar_preguntas"], "answer": "1. Paso"}))
    _ask(router, moodle_version="4.5", page_type="course-view-topics")
    prompt = router.prompts[0]
    assert "Moodle 4.5" in prompt
    assert "«Banco de preguntas»" in prompt          # ruta de 4.5
    assert "Crear banco de preguntas por defecto" not in prompt  # paso exclusivo de 5.0
    assert "página principal del curso" in prompt


def test_unknown_task_ids_are_dropped_and_scope_corrected() -> None:
    router = _ScriptedRouter(json.dumps({"in_scope": True, "task_ids": ["inventada"], "answer": "Algo"}))
    resp = _ask(router)
    assert resp.in_scope is False and resp.task_ids == [] and resp.verified_for_version is False


def test_verified_flag_and_missing_capabilities() -> None:
    router = _ScriptedRouter(json.dumps({"in_scope": True, "task_ids": ["ada_uso", "importar_preguntas"], "answer": "1. ..."}))
    resp = _ask(router, moodle_version="5.0", capabilities={"local/ada:use": True, "moodle/question:add": False})
    assert resp.task_titles[0] == "Cómo usar ADA para generar preguntas y rúbricas, y publicarlas en Moodle"
    # importar_preguntas aún no está verificada en 5.0 -> la respuesta completa no se marca como verificada.
    assert resp.verified_for_version is False
    assert resp.missing_capabilities == ["moodle/question:add"]


def test_invalid_json_is_repaired_once_then_fails(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(settings, "ada_max_retries", 1)
    ok = _ask(_ScriptedRouter("no es json", json.dumps({"in_scope": False, "task_ids": [], "answer": "Fuera de alcance"})))
    assert ok.answer == "Fuera de alcance"
    with pytest.raises(GuidanceError):
        _ask(_ScriptedRouter("nada", "tampoco"))


def test_guidance_endpoint_rejects_bad_page_type(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(settings, "ada_service_token", "un-token-largo-y-secreto-de-prueba")
    client = TestClient(create_app(enable_docs=False))
    resp = client.post(
        "/v1/guidance/ask",
        headers={"X-ADA-Token": "un-token-largo-y-secreto-de-prueba"},
        json={"question": "¿Cómo importo?", "page_type": "<script>"},
    )
    assert resp.status_code == 422


@pytest.mark.parametrize(("enabled", "label"), [(True, "habilitada"), (False, "deshabilitada")])
def test_prompt_tells_model_whether_publishing_is_enabled(enabled: bool, label: str) -> None:
    req = GuidanceRequest(question="¿Cómo guardo las preguntas?", publishing_enabled=enabled)
    prompt = GuidanceOrchestrator(router=object())._user_prompt(req)
    assert f"Publicación desde ADA: {label}\n" in prompt
