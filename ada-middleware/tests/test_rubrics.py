import asyncio
import itertools
import json

import pytest
from fastapi.testclient import TestClient

from app.agent.orchestrator import QuestionOrchestrator
from app.agent.rubrics import RubricOrchestrator, build_rubric
from app.config import settings
from app.main import create_app
from app.providers.base import ProviderResult
from app.schemas.questions import QuestionGenerationRequest
from app.schemas.rubrics import LEVEL_LABELS, GeneratedRubric, RubricGenerationRequest
from app.validators.rubric_validator import RubricValidationError, validate_rubric


def _draft(weights: list[int], level_count: int) -> dict:
    return {
        "title": "Rúbrica del trabajo de investigación",
        "criteria": [
            {
                "name": f"Criterio {i}",
                "weight": weight,
                "levels": [
                    {"label": label, "definition": f"Evidencia observable {i}-{k} del trabajo."}
                    for k, label in enumerate(LEVEL_LABELS[level_count])
                ],
            }
            for i, weight in enumerate(weights, start=1)
        ],
    }


class _FakeRouter:
    """Devuelve respuestas preparadas y guarda los prompts recibidos."""

    def __init__(self, *outputs: dict | str) -> None:
        self._outputs = list(outputs)
        self.prompts: list[str] = []

    async def generate_json(self, system_prompt, user_prompt, json_schema, requested_provider="auto", deadline=None):
        self.prompts.append(user_prompt)
        out = self._outputs.pop(0)
        raw = out if isinstance(out, str) else json.dumps(out, ensure_ascii=False)
        return ProviderResult(provider="falso", model="m", raw_json=raw, latency_ms=5)


def _request(**kwargs) -> RubricGenerationRequest:
    return RubricGenerationRequest(**({"instructions": "Claridad, método y fuentes", "criteria_count": 3, "level_count": 3} | kwargs))


def test_scores_follow_weights_and_add_up() -> None:
    rubric = build_rubric(GeneratedRubric.model_validate(_draft([40, 30, 20, 10], 3)), level_count=3, max_score=20)
    assert [c.max_score for c in rubric.criteria] == [8, 6, 4, 2]
    assert [lv.score for lv in rubric.criteria[0].levels] == [0, 4, 8]


def test_scores_always_add_up_and_increase() -> None:
    """En todas las combinaciones: los máximos suman el total, cada criterio parte de 0 y los niveles crecen."""
    weight_sets = {3: [[1, 1, 98], [33, 33, 34]], 4: [[25, 25, 25, 25], [97, 1, 1, 1]], 5: [[20] * 5], 6: [[5, 5, 5, 5, 5, 75]]}
    for count, level_count, max_score in itertools.product((3, 4, 5, 6), (3, 4, 5), (6, 7, 10, 20, 33, 100)):
        for weights in weight_sets[count]:
            rubric = build_rubric(GeneratedRubric.model_validate(_draft(weights, level_count)), level_count, max_score)
            assert sum(c.max_score for c in rubric.criteria) == max_score
            for criterion in rubric.criteria:
                scores = [lv.score for lv in criterion.levels]
                assert scores[0] == 0 and scores[-1] == criterion.max_score
                assert all(a < b for a, b in zip(scores, scores[1:])), (weights, level_count, max_score, scores)


def test_levels_are_ordered_even_if_model_shuffles_them() -> None:
    draft = _draft([50, 30, 20], 4)
    draft["criteria"][0]["levels"].reverse()
    rubric = build_rubric(GeneratedRubric.model_validate(draft), level_count=4, max_score=20)
    assert [lv.label for lv in rubric.criteria[0].levels] == list(LEVEL_LABELS[4])
    assert rubric.criteria[0].levels[0].definition.startswith("Evidencia observable 1-0")


@pytest.mark.parametrize(
    ("change", "message"),
    [
        (lambda d: d["criteria"].pop(), "Se solicitaron 3 criterios"),
        (lambda d: d["criteria"][1].update(name=" criterio 1 "), "criterios repetidos"),
        (lambda d: d["criteria"][0]["levels"].pop(), "los niveles deben ser exactamente"),
        (lambda d: d["criteria"][0]["levels"][0].update(label="Pésimo"), "los niveles deben ser exactamente"),
        (
            lambda d: d["criteria"][0]["levels"][0].update(definition=d["criteria"][0]["levels"][1]["definition"]),
            "misma descripción",
        ),
    ],
)
def test_validator_rejects_bad_structure(change, message: str) -> None:
    draft = _draft([40, 30, 30], 3)
    change(draft)
    with pytest.raises(RubricValidationError, match=message):
        validate_rubric(GeneratedRubric.model_validate(draft), criteria_count=3, level_count=3)


def test_orchestrator_repairs_once_and_reports_retry() -> None:
    router = _FakeRouter(_draft([50, 50], 3), _draft([40, 30, 30], 3))
    resp = asyncio.run(RubricOrchestrator(router).generate(_request()))
    assert resp.retries == 1 and resp.latency_ms == 10
    assert "CORRECCIÓN REQUERIDA" in router.prompts[1] and "Se solicitaron 3 criterios" in router.prompts[1]
    assert sum(c.max_score for c in resp.rubric.criteria) == 20


def test_orchestrator_fails_after_bounded_retries() -> None:
    with pytest.raises(RubricValidationError, match="tras 2 intento"):
        asyncio.run(RubricOrchestrator(_FakeRouter("no es json", "tampoco")).generate(_request()))


def test_rubric_endpoint_requires_token(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(settings, "ada_service_token", "un-token-largo-y-secreto-de-prueba")
    client = TestClient(create_app(enable_docs=False))
    assert client.post("/v1/rubrics/generate", json={"instructions": "Informe"}).status_code == 401


def test_questions_response_always_includes_moodle_xml() -> None:
    """Aunque el docente pida GIFT, Moodle recibe también el XML que se publicará en el Banco de preguntas."""
    question = {
        "name": "Altura de un árbol",
        "question_text": "¿Cuál es la altura de un árbol binario balanceado con n nodos?",
        "options": [{"text": t, "fraction": f} for t, f in (("O(log n)", 100), ("O(n)", 0), ("O(1)", 0), ("O(n²)", 0))],
    }
    req = QuestionGenerationRequest(topic="Árboles", count=1, export_format="gift")
    resp = asyncio.run(QuestionOrchestrator(_FakeRouter({"questions": [question]})).generate_multichoice_xml(req))
    assert resp.exported_content.startswith("::Altura de un árbol::")
    assert resp.moodle_xml.startswith("<?xml") and "<quiz>" in resp.moodle_xml
