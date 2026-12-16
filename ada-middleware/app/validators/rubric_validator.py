from app.schemas.rubrics import LEVEL_LABELS, GeneratedRubric


class RubricValidationError(ValueError):
    """Error determinista cuando la rúbrica generada no cumple la estructura pedida."""


def validate_rubric(rubric: GeneratedRubric, criteria_count: int, level_count: int) -> None:
    """Comprueba cantidad de criterios y niveles, nombres de nivel exactos y textos no repetidos."""
    if len(rubric.criteria) != criteria_count:
        raise RubricValidationError(
            f"Se solicitaron {criteria_count} criterios, pero el modelo devolvió {len(rubric.criteria)}."
        )

    names = [c.name.strip().casefold() for c in rubric.criteria]
    if any(not name for name in names):
        raise RubricValidationError("Hay un criterio con el nombre vacío.")
    if len(set(names)) != len(names):
        raise RubricValidationError("Hay criterios repetidos.")

    expected = sorted(label.casefold() for label in LEVEL_LABELS[level_count])
    for idx, criterion in enumerate(rubric.criteria, start=1):
        labels = sorted(level.label.strip().casefold() for level in criterion.levels)
        if labels != expected:
            raise RubricValidationError(
                f"Criterio {idx}: los niveles deben ser exactamente {', '.join(LEVEL_LABELS[level_count])}."
            )
        definitions = [level.definition.strip().casefold() for level in criterion.levels]
        if any(not text for text in definitions):
            raise RubricValidationError(f"Criterio {idx}: hay un nivel sin descripción.")
        if len(set(definitions)) != len(definitions):
            raise RubricValidationError(f"Criterio {idx}: dos niveles tienen la misma descripción.")
