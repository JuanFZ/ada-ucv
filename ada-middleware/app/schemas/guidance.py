from typing import Literal

from pydantic import BaseModel, Field


class GuidanceTurn(BaseModel):
    """Turno previo de la conversación (solo texto; nunca archivos generados)."""

    role: Literal["user", "assistant"]
    text: str = Field(..., min_length=1, max_length=1500)


class GuidanceRequest(BaseModel):
    """Consulta de orientación enviada desde Moodle."""

    moodle_version: Literal["4.5", "5.0"] = "5.0"
    question: str = Field(..., min_length=3, max_length=500)
    # Tipo de página de Moodle donde está el docente (p. ej. 'course-view-topics', 'mod-quiz-edit').
    page_type: str = Field(default="", max_length=100, pattern=r"^[a-z0-9_\-]*$")
    # Permisos del docente en el curso (nombre de capacidad -> tiene permiso). Sin datos personales.
    capabilities: dict[str, bool] = Field(default_factory=dict, max_length=20)
    # True si la administración habilitó que ADA guarde en Moodle lo que el docente confirma.
    publishing_enabled: bool = False
    history: list[GuidanceTurn] = Field(default_factory=list, max_length=6)
    language: str = Field(default="es", max_length=10)
    provider: Literal["auto", "gemini", "openrouter", "sambanova", "mistral", "groq"] = "auto"


class GuidanceLLMOutput(BaseModel):
    """Estructura que debe devolver el modelo."""

    in_scope: bool
    task_ids: list[str] = Field(default_factory=list, max_length=4)
    answer: str = Field(..., min_length=1, max_length=3000)


class GuidanceResponse(BaseModel):
    status: Literal["ok"] = "ok"
    answer: str
    in_scope: bool
    task_ids: list[str]
    task_titles: list[str]
    # True solo si todas las tareas citadas están verificadas en esta versión de Moodle.
    verified_for_version: bool
    missing_capabilities: list[str]
    catalog_version: str
    provider_used: str
    model_used: str
    latency_ms: int
