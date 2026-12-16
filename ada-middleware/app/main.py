from fastapi import FastAPI

from app.api.routes_guidance import router as guidance_router
from app.api.routes_health import router as health_router
from app.api.routes_questions import router as questions_router
from app.api.routes_rubrics import router as rubrics_router
from app.config import settings


def create_app(enable_docs: bool = settings.ada_enable_docs) -> FastAPI:
    """Crea la app. /docs, /redoc y /openapi.json solo se exponen si ADA_ENABLE_DOCS=true."""
    application = FastAPI(
        title="ADA Middleware",
        description="Servicio desacoplado de inferencia, validación y exportación para el Agente ADA (UCV).",
        version="0.2.0",
        docs_url="/docs" if enable_docs else None,
        redoc_url="/redoc" if enable_docs else None,
        openapi_url="/openapi.json" if enable_docs else None,
    )
    application.include_router(health_router)
    application.include_router(questions_router)
    application.include_router(rubrics_router)
    application.include_router(guidance_router)
    return application


app = create_app()
