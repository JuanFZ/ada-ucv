"""Esquemas de rúbricas: lo que redacta el modelo y lo que recibe Moodle."""
from typing import Literal

from pydantic import BaseModel, Field

# Niveles de menor a mayor desempeño. Los fija el código, no el modelo, para que el orden
# y los puntajes sean siempre coherentes.
LEVEL_LABELS: dict[int, tuple[str, ...]] = {
    3: ("Insuficiente", "Aceptable", "Excelente"),
    4: ("Insuficiente", "Regular", "Bueno", "Excelente"),
    5: ("Deficiente", "Insuficiente", "Regular", "Bueno", "Excelente"),
}


class DraftLevel(BaseModel):
    """Nivel redactado por el modelo (sin puntaje)."""

    label: str = Field(..., min_length=1, max_length=40, description="Nombre exacto del nivel.")
    definition: str = Field(..., min_length=10, max_length=600, description="Qué se observa en ese nivel.")


class DraftCriterion(BaseModel):
    """Criterio redactado por el modelo, con su peso relativo."""

    name: str = Field(..., min_length=3, max_length=255, description="Aspecto que se evalúa.")
    weight: int = Field(..., ge=1, le=100, description="Peso relativo; todos los criterios suman 100.")
    levels: list[DraftLevel]


class GeneratedRubric(BaseModel):
    """Contenedor raíz devuelto por el LLM: textos y pesos, nunca puntajes."""

    title: str = Field(..., min_length=3, max_length=120)
    criteria: list[DraftCriterion] = Field(..., min_length=1)


class RubricLevel(BaseModel):
    label: str
    score: float
    definition: str


class RubricCriterion(BaseModel):
    description: str
    max_score: float
    levels: list[RubricLevel]


class Rubric(BaseModel):
    """Rúbrica lista para Moodle: niveles ordenados y puntajes calculados por el Middleware."""

    title: str
    max_score: int
    criteria: list[RubricCriterion]


class RubricGenerationRequest(BaseModel):
    """Solicitud enviada desde Moodle al Middleware."""

    moodle_version: Literal["4.5", "5.0"] = "5.0"
    course_shortname: str = Field(default="", max_length=100)
    activity_name: str = Field(default="", max_length=255)
    instructions: str = Field(..., min_length=3, max_length=500)
    criteria_count: int = Field(default=4, ge=3, le=6)
    level_count: int = Field(default=4, ge=3, le=5)
    # Con menos de 6 puntos no caben 6 criterios de 5 niveles en pasos de 0,25.
    max_score: int = Field(default=20, ge=6, le=1000)
    language: str = Field(default="es", max_length=10)
    provider: Literal["auto", "gemini", "openrouter", "sambanova", "mistral", "groq"] = "auto"


class RubricGenerationResponse(BaseModel):
    """Respuesta estructurada del Middleware hacia Moodle."""

    status: Literal["ok"] = "ok"
    provider_used: str
    model_used: str
    latency_ms: int
    retries: int
    rubric: Rubric
