from collections.abc import Iterator

from .arithmetic import worked_examples
from .normalization import normalized_text
from .retrieval import excerpts
from .schemas import ApprovedChunk, DraftRequest, DraftResponse, QuestionDraft

MODEL_VERSION = "grounded-question-drafts-v1"


def arithmetic_questions(chunk: ApprovedChunk, request: DraftRequest) -> Iterator[QuestionDraft]:
    for example in worked_examples(chunk.text):
        prompt = f"{example.label} හි අගය සොයන්න." if request.language == "si" else f"Work out {example.label}."
        yield QuestionDraft(
            prompt=prompt, topic=chunk.chapter, questionType="number", expectedAnswer=str(example.result),
            workedSolution=f"{example.label} = {example.answer}", marks=1, expectedMinutes=2,
            sourceRefs=[chunk.reference()], modelVersion=MODEL_VERSION,
        )


def draft_questions(request: DraftRequest) -> DraftResponse:
    questions: list[QuestionDraft] = []
    existing = {normalized_text(prompt) for prompt in request.existingPrompts}

    def add(draft: QuestionDraft) -> None:
        key = normalized_text(draft.prompt)
        if key not in existing and len(questions) < request.limit:
            existing.add(key)
            questions.append(draft)

    for chunk in request.chunks:
        for draft in arithmetic_questions(chunk, request):
            add(draft)
            if len(questions) == request.limit:
                break
        if len(questions) == request.limit:
            break

    for chunk in request.chunks:
        if len(questions) == request.limit:
            break
        excerpt = next((part for part in excerpts(chunk.text) if 35 <= len(part) <= 440), None)
        if excerpt is None:
            continue
        if request.language == "si":
            prompt = f"'{chunk.chapter}' පාඩමේ {chunk.page} වැනි පිටුව කියවා, එහි ප්‍රධාන අදහස ඔබේ වචනවලින් ලියන්න."
        else:
            prompt = f"Read page {chunk.page} of {chunk.chapter} and explain the main idea in your own words."
        add(QuestionDraft(prompt=prompt, topic=chunk.chapter, questionType="text", expectedAnswer=excerpt,
                          workedSolution=excerpt, marks=2, expectedMinutes=4, sourceRefs=[chunk.reference()],
                          modelVersion=MODEL_VERSION))

    return DraftResponse(questions=questions, status="drafts_created" if questions else "no_drafts",
                         modelVersion=MODEL_VERSION)
