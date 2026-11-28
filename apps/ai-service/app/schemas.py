from typing import Annotated, Literal

from pydantic import BaseModel, Field, StringConstraints

Language = Literal["si", "en"]
Identifier = Annotated[str, StringConstraints(min_length=1, max_length=80)] | int
PromptText = Annotated[str, StringConstraints(min_length=1, max_length=500)]
MAX_CHUNKS = 60


class SourceReference(BaseModel):
    textbookVersionId: Identifier
    title: str = Field(min_length=1, max_length=250)
    chapter: str = Field(min_length=1, max_length=250)
    page: int = Field(gt=0, le=10_000)


class ApprovedChunk(SourceReference):
    text: str = Field(min_length=1, max_length=10_000)

    def reference(self) -> SourceReference:
        return SourceReference.model_validate(self.model_dump(exclude={"text"}))


class TutorRequest(BaseModel):
    question: PromptText
    chunks: list[ApprovedChunk] = Field(default_factory=list, max_length=MAX_CHUNKS)
    language: Language = "si"
    lessonScoped: bool = False


class TutorResponse(BaseModel):
    answer: str
    sourceRefs: list[SourceReference]
    status: Literal["grounded", "insufficient_evidence"]
    confidenceBand: Literal["medium", "low"]
    teacherReviewRequired: bool
    modelVersion: str


class MarkRequest(BaseModel):
    expectedAnswer: str = Field(min_length=1, max_length=2000)
    studentAnswer: str = Field(max_length=2000)
    answerKind: Literal["number", "choice", "text"]


class MarkResponse(BaseModel):
    status: Literal["provisional", "needs_teacher_review"]
    correct: bool | None = None
    confidenceBand: Literal["high", "low"]
    teacherReviewRequired: bool
    modelVersion: str


class HandwritingResponse(BaseModel):
    status: Literal["needs_teacher_review"] = "needs_teacher_review"
    recognizedExpression: None = None
    alternatives: list[str] = Field(default_factory=list)
    automatedMark: None = None
    confidenceBand: Literal["low"] = "low"
    teacherReviewRequired: Literal[True] = True
    reason: Literal["ocr_benchmark_required"] = "ocr_benchmark_required"
    modelVersion: str = "teacher-review-v1"


class PageExtraction(BaseModel):
    page: int
    text: str
    needsReview: bool
    extractionMethod: Literal["text_layer", "manual_review"]


class TextbookExtraction(BaseModel):
    checksum: str
    pageCount: int
    pages: list[PageExtraction]
    warnings: list[str]
    modelVersion: str


class DraftRequest(BaseModel):
    chunks: list[ApprovedChunk] = Field(default_factory=list, max_length=MAX_CHUNKS)
    language: Language = "si"
    limit: int = Field(default=3, ge=1, le=5)
    existingPrompts: list[PromptText] = Field(default_factory=list, max_length=100)


class QuestionDraft(BaseModel):
    prompt: str
    topic: str
    difficulty: Literal["beginner"] = "beginner"
    questionType: Literal["number", "text"]
    expectedAnswer: str
    workedSolution: str
    marks: int
    expectedMinutes: int
    sourceRefs: list[SourceReference]
    status: Literal["draft"] = "draft"
    modelVersion: str


class DraftResponse(BaseModel):
    questions: list[QuestionDraft]
    status: Literal["drafts_created", "no_drafts"]
    modelVersion: str
