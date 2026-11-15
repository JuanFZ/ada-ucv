from app.exporters.text import plain_to_html
from app.schemas.questions import MultipleChoiceQuestion


def _escape_gift(text: str) -> str:
    """Escapa caracteres reservados de la sintaxis GIFT de Moodle."""
    escaped = text.strip().replace("\\", "\\\\")
    for ch in ("~", "=", "#", "{", "}", ":"):
        escaped = escaped.replace(ch, f"\\{ch}")
    return escaped.replace("\n", "\\n")


def _gift_html(text: str) -> str:
    """Texto del LLM -> HTML seguro -> escapado GIFT.

    La pregunta se declara con el marcador [html], por lo que enunciado, opciones y
    retroalimentación se importan como HTML; escapar < y > evita que etiquetas
    generadas por el modelo se interpreten.
    """
    return _escape_gift(plain_to_html(text))


def export_multichoice_to_gift(questions: list[MultipleChoiceQuestion]) -> str:
    """Serializa de forma determinista preguntas de opción múltiple a formato GIFT."""
    blocks: list[str] = []

    for q in questions:
        title = _escape_gift(q.name)
        stem = _gift_html(q.question_text)
        lines = [f"::{title}::[html]{stem} {{"]

        for opt in q.options:
            prefix = "=" if opt.fraction == 100 else "~"
            opt_text = _gift_html(opt.text)
            fb = _gift_html(opt.feedback)
            if fb:
                lines.append(f"    {prefix}{opt_text} #{fb}")
            else:
                lines.append(f"    {prefix}{opt_text}")

        if q.general_feedback.strip():
            lines.append(f"    ####{_gift_html(q.general_feedback)}")

        lines.append("}")
        blocks.append("\n".join(lines))

    return "\n\n".join(blocks) + "\n"
