import logging

from fastapi import APIRouter, Depends, HTTPException, status

from app.agent.rubrics import RubricOrchestrator
from app.api.deps import verify_service_token
from app.providers.base import ProviderError
from app.schemas.rubrics import RubricGenerationRequest, RubricGenerationResponse
from app.validators.rubric_validator import RubricValidationError

logger = logging.getLogger("ada.middleware")
router = APIRouter(prefix="/v1/rubrics", tags=["rubrics"])


@router.post(
    "/generate",
    response_model=RubricGenerationResponse,
    dependencies=[Depends(verify_service_token)],
)
async def generate_rubric(payload: RubricGenerationRequest) -> RubricGenerationResponse:
    """Genera una rúbrica analítica validada, con puntajes calculados por el Middleware."""
    try:
        return await RubricOrchestrator().generate(payload)
    except RubricValidationError as exc:
        logger.warning("Rúbrica inválida: %s", exc)
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail="No se pudo generar una rúbrica válida. Intenta describir mejor qué se evalúa.",
        ) from exc
    except ProviderError as exc:
        logger.warning("Error de proveedor LLM (rúbrica): %s", exc)
        raise HTTPException(
            status_code=status.HTTP_502_BAD_GATEWAY,
            detail="El servicio de IA no está disponible temporalmente o alcanzó su cuota. Inténtalo de nuevo en unos momentos.",
        ) from exc
