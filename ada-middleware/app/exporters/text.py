from html import escape


def plain_to_html(text: str) -> str:
    """Convierte texto del LLM en HTML seguro.

    Todo el contenido generado se trata como texto plano: se escapan &, < y >
    (sin comillas, para no introducir '#' de entidades numéricas que romperían GIFT)
    y los saltos de línea se convierten en <br>. Así ninguna etiqueta producida por
    el modelo (p. ej. <script> o <img onerror>) llega al Banco de preguntas.
    """
    stripped = text.strip()
    if not stripped:
        return ""
    lines = [escape(line, quote=False) for line in stripped.splitlines()]
    return "<br>".join(lines)
