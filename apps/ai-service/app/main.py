import os
import secrets
import subprocess
import sys
from typing import Annotated

from fastapi import FastAPI, File, HTTPException, Request, UploadFile
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse

from .evaluation import mark_answer
from .ingestion import MAX_IMAGE_BYTES, MAX_PDF_BYTES, InvalidDocument, check_handwriting_attachment
from .questions import draft_questions
from .retrieval import tutor_answer
from .schemas import (
    DraftRequest,
    DraftResponse,
    HandwritingResponse,
    MarkRequest,
    MarkResponse,
    TextbookExtraction,
    TutorRequest,
    TutorResponse,
)

app = FastAPI(
    title="Mathematics LMS internal learning service",
    version="1.0.0",
    docs_url=None,
    redoc_url=None,
    openapi_url=None,
    max_body_size=4 * 1024 * 1024,
    form_limits={"max_files": 1, "max_fields": 0},
)
MULTIPART_OVERHEAD = 16 * 1024


@app.middleware("http")
async def authenticate_service(request: Request, call_next):
    if request.url.path == "/health" and request.method == "GET":
        return await call_next(request)
    token = os.getenv("AI_SERVICE_TOKEN", "")
    if not token:
        return JSONResponse({"detail": "Service authentication is not configured."}, status_code=503)
    authorization = request.headers.get("Authorization", "")
    if not secrets.compare_digest(authorization.encode("utf-8"), f"Bearer {token}".encode("utf-8")):
        return JSONResponse({"detail": "Service authentication required."}, status_code=401,
                            headers={"WWW-Authenticate": "Bearer"})
    response = await call_next(request)
    response.headers["Cache-Control"] = "no-store"
    return response


@app.exception_handler(RequestValidationError)
async def redact_validation_errors(_request: Request, error: RequestValidationError):
    errors = [{"loc": item["loc"], "type": item["type"]} for item in error.errors()]
    return JSONResponse({"detail": "Invalid internal request.", "errors": errors}, status_code=422)


@app.get("/health")
def health():
    return {"status": "ok"}


@app.post("/internal/v1/tutor")
def tutor(request: TutorRequest) -> TutorResponse:
    return tutor_answer(request)


@app.post("/internal/v1/mark")
def mark(request: MarkRequest) -> MarkResponse:
    return mark_answer(request)


@app.post("/internal/v1/questions/draft")
def questions(request: DraftRequest) -> DraftResponse:
    return draft_questions(request)


@app.post("/internal/v1/textbooks/extract", max_body_size=MAX_PDF_BYTES + MULTIPART_OVERHEAD)
def extract_textbook(file: Annotated[UploadFile, File()]) -> TextbookExtraction:
    data = file.file.read(MAX_PDF_BYTES + 1)
    if len(data) > MAX_PDF_BYTES:
        raise HTTPException(status_code=413, detail="The PDF exceeds 20 MB.")
    try:
        result = subprocess.run([sys.executable, "-m", "app.pdf_worker"], input=data, capture_output=True,
                                timeout=20, check=False)
    except subprocess.TimeoutExpired as error:
        raise HTTPException(status_code=422, detail="PDF extraction timed out. Try a smaller PDF.") from error
    if result.returncode == 2:
        raise HTTPException(status_code=422, detail=result.stdout.decode("utf-8"))
    if result.returncode != 0:
        raise HTTPException(status_code=502, detail="PDF extraction worker failed.")
    return TextbookExtraction.model_validate_json(result.stdout)


@app.post("/internal/v1/handwriting", max_body_size=MAX_IMAGE_BYTES + MULTIPART_OVERHEAD)
def handwriting(file: Annotated[UploadFile, File()]) -> HandwritingResponse:
    data = file.file.read(MAX_IMAGE_BYTES + 1)
    if len(data) > MAX_IMAGE_BYTES:
        raise HTTPException(status_code=413, detail="The answer attachment exceeds 10 MB.")
    try:
        check_handwriting_attachment(data)
    except InvalidDocument as error:
        raise HTTPException(status_code=422, detail=str(error)) from error
    return HandwritingResponse()
