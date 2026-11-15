"""Catálogo cerrado y versionado de tareas de orientación de Moodle.

ADA solo orienta sobre las tareas de este catálogo. Así las respuestas se basan en
pasos revisados por versión (4.5 / 5.0) y no en lo que el modelo "recuerde" de Moodle.
"""
import json
from functools import lru_cache
from pathlib import Path
from typing import Literal

from pydantic import BaseModel, Field

MoodleVersion = Literal["4.5", "5.0"]

CATALOG_PATH = Path(__file__).with_name("orientation_catalog.json")


class VersionedSteps(BaseModel):
    verified: bool = False
    verified_evidence: str = ""
    steps: list[str] = Field(..., min_length=1)
    notes: list[str] = Field(default_factory=list)


class OrientationTask(BaseModel):
    id: str = Field(..., pattern=r"^[a-z0-9_]+$")
    area: str
    title: str
    keywords: list[str] = Field(default_factory=list)
    required_capabilities: list[str] = Field(default_factory=list)
    versions: dict[MoodleVersion, VersionedSteps]


class OrientationCatalog(BaseModel):
    catalog_version: str
    note: str = ""
    tasks: list[OrientationTask] = Field(..., min_length=1)

    def by_id(self) -> dict[str, OrientationTask]:
        return {t.id: t for t in self.tasks}

    def for_version(self, version: MoodleVersion) -> list[OrientationTask]:
        return [t for t in self.tasks if version in t.versions]

    def all_capabilities(self) -> set[str]:
        return {cap for t in self.tasks for cap in t.required_capabilities}


@lru_cache(maxsize=1)
def load_catalog(path: Path = CATALOG_PATH) -> OrientationCatalog:
    """Carga y valida el catálogo (falla al arrancar si el JSON es inválido)."""
    data = json.loads(path.read_text(encoding="utf-8"))
    catalog = OrientationCatalog.model_validate(data)
    ids = [t.id for t in catalog.tasks]
    if len(ids) != len(set(ids)):
        raise ValueError("El catálogo de orientación contiene ids duplicados.")
    return catalog


def catalog_prompt_block(catalog: OrientationCatalog, version: MoodleVersion) -> str:
    """Serializa las tareas de una versión para incluirlas en el prompt."""
    tasks = []
    for t in catalog.for_version(version):
        v = t.versions[version]
        tasks.append({
            "id": t.id,
            "titulo": t.title,
            "palabras_clave": t.keywords,
            "permisos_requeridos": t.required_capabilities,
            "pasos": v.steps,
            "notas": v.notes,
        })
    return json.dumps(tasks, ensure_ascii=False, indent=1)
