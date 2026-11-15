import logging

from fastapi import APIRouter, Depends, HTTPException, status

from app.agent.guidance import GuidanceError, GuidanceOrchestrator
from app.api.deps import verify_service_token
from app.providers.base import ProviderError
from app.schemas.guidance import GuidanceRequest, GuidanceResponse

logger = logging.getLogger("ada.middleware")
router = APIRouter(prefix="/v1/guidance", tags=["guidance"])


@router.post(
    "/ask",
    response_model=GuidanceResponse,
    dependencies=[Depends(verify_service_token)],
)
async def ask_guidance(payload: GuidanceRequest) -> GuidanceResponse:
    """Orientación contextualizada basada en el catálogo de tareas de la versión de Moodle."""
    try:
        return await GuidanceOrchestrator().answer(payload)
    except GuidanceError as exc:
        logger.warning("Orientación inválida: %s", exc)
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail="No se pudo generar una orientación válida.",
        ) from exc
    except ProviderError as exc:
        logger.warning("Error de proveedor LLM (orientación): %s", exc)
        raise HTTPException(
            status_code=status.HTTP_502_BAD_GATEWAY,
            detail="El servicio de IA no está disponible temporalmente.",
        ) from exc
