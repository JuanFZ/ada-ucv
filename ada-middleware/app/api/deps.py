import logging
import secrets

from fastapi import Header, HTTPException, status

from app.config import service_token_is_secure, settings

logger = logging.getLogger("ada.middleware")


def verify_service_token(x_ada_token: str = Header(default="")) -> None:
    """Verifica el token compartido entre Moodle y el Middleware."""
    if not service_token_is_secure(settings.ada_service_token):
        logger.error("ADA_SERVICE_TOKEN no configurado o con valor de ejemplo; se rechazan las peticiones.")
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="Servicio no configurado.",
        )
    if not x_ada_token or not secrets.compare_digest(x_ada_token, settings.ada_service_token):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Token de servicio inválido o ausente.",
        )
