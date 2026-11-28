import re
import unicodedata
from collections.abc import Iterator
from math import lcm

from .arithmetic import WorkedExample, question_problem, worked_examples
from .normalization import normalized_text
from .schemas import ApprovedChunk, TutorRequest, TutorResponse

MODEL_VERSION = "local-extractive-v1"
STOP_WORDS = set("""
    a an and are as at be but by can could did do does for from had has have how i
    in is it me my of on or please should show tell that the there this to was
    what when where which who why will with would you explain about give find
    lesson topic textbook learn example another math mathematics
    අද අපි ඇති ඒ එය එක එකේ එකක් ඔයා කුමක් කුමක්ද කුමන කර කරලා කරමු
    කරන්නේ කරන්න කරන්නේද කියලා කියන්න කියන්නේ කොහොමද ද දැනගන්න දෙන්න
    ගැන ගන්න මෙම මේ මොකද මොකක්ද මොන මොනවා මොනවාද මට මම නම් නැද්ද
    සහ සඳහා වේ වෙන වන විට විස්තර විස්තරයක් විදිහ පැහැදිලි තව නම් උදාහරණ
    උදාහරණයක් පුළුවන් පුලුවන්ද බැලීම පාඩම පාඩමේ පාඩමට පොතේ ගණිතය
""".split())
LESSON_PROMPTS = {
    "explain this lesson", "explain this topic", "please explain", "tell me about this lesson",
    "show me an example", "explain this", "මේ පාඩම පැහැදිලි කරන්න", "පැහැදිලි කරන්න",
    "තව පැහැදිලි කරන්න", "උදාහරණයක් දෙන්න", "මේ ගැන කියන්න",
}


def terms(text: str) -> set[str]:
    # Sinhala vowel and virama marks are separate Unicode code points.
    characters = (
        character if unicodedata.category(character)[0] in {"L", "M", "N"} else " "
        for character in normalized_text(text)
    )
    return {
        word for word in "".join(characters).split()
        if len(word) >= 2 and word not in STOP_WORDS and not word.isnumeric()
    }


def excerpts(text: str) -> Iterator[str]:
    for paragraph in re.split(r"\n\s*\n", text):
        cleaned = " ".join(paragraph.split())
        if len(cleaned) < 18:
            continue
        if len(cleaned) <= 540:
            yield cleaned
            continue
        for sentence in re.split(r"(?<=[.!?।])\s+", cleaned):
            if len(sentence) >= 18:
                yield sentence


def worked_answer(chunk: ApprovedChunk, example: WorkedExample, request: TutorRequest) -> TutorResponse:
    equation = f"{example.label} = {example.answer}"
    if request.language == "si":
        heading = f"'{chunk.chapter}' පාඩමේ {chunk.page} වැනි පිටුවේ මේ උදාහරණය තියෙනවා."
    else:
        heading = f"This worked example is from {chunk.chapter}, page {chunk.page}."

    x, operator, y = example.key
    if operator in {"+", "-"} and (x.denominator > 1 or y.denominator > 1):
        denominator = lcm(x.denominator, y.denominator)
        left = x.numerator * (denominator // x.denominator)
        right = y.numerator * (denominator // y.denominator)
        numerator = left + right if operator == "+" else left - right
        if request.language == "si":
            operation = "එකතු කරන්න" if operator == "+" else "අඩු කරන්න"
            steps = (f"1. භාග දෙකම හරය {denominator} වන ලෙස ලියන්න.\n"
                     f"   {left}/{denominator} {operator} {right}/{denominator}\n"
                     f"2. හරය එලෙසම තබා ලව {operation}.\n"
                     f"   ({left} {operator} {right})/{denominator} = {numerator}/{denominator}\n"
                     f"3. අවසාන පිළිතුර {example.result} යි.")
        else:
            operation = "Add" if operator == "+" else "Subtract"
            steps = (f"1. Write both fractions with denominator {denominator}.\n"
                     f"   {left}/{denominator} {operator} {right}/{denominator}\n"
                     f"2. {operation} the numerators and keep the denominator.\n"
                     f"   ({left} {operator} {right})/{denominator} = {numerator}/{denominator}\n"
                     f"3. The answer is {example.result}.")
        equation += f"\n\n{steps}"

    return TutorResponse(
        answer=f"{heading}\n\n{equation}", sourceRefs=[chunk.reference()], status="grounded",
        confidenceBand="medium", teacherReviewRequired=False, modelVersion=MODEL_VERSION,
    )


def tutor_answer(request: TutorRequest) -> TutorResponse:
    if problem := question_problem(request.question):
        for chunk in request.chunks:
            for example in worked_examples(chunk.text):
                if example.key == problem:
                    return worked_answer(chunk, example, request)

    query_terms = terms(request.question)
    general_lesson_question = (
        request.lessonScoped and normalized_text(request.question).rstrip("?!.") in LESSON_PROMPTS
    )
    best: tuple[ApprovedChunk, str] | None = None
    best_strength = 0

    for chunk in request.chunks:
        topic_matches = query_terms & terms(chunk.chapter)
        for excerpt in excerpts(chunk.text):
            excerpt_terms = terms(excerpt)
            matched_terms = query_terms & (topic_matches | excerpt_terms)
            sufficiently_relevant = bool(matched_terms) and len(matched_terms) * 2 >= len(query_terms)
            if not sufficiently_relevant and not general_lesson_question:
                continue
            strength = 1 + len(matched_terms) * 3 + len(query_terms & excerpt_terms) * 2 + len(topic_matches)
            if strength > best_strength:
                best = (chunk, excerpt)
                best_strength = strength

    if best is None:
        answer = (
            "මේ ප්‍රශ්නයට පිළිතුරක් තහවුරු කරන්න අනුමත පාඩම්වලින් ප්‍රමාණවත් තොරතුරු හමු වුණේ නැහැ. "
            "පාඩමේ මාතෘකාව එක් කර නැවත අහන්න. නැත්නම් ගුරුවරයාගෙන් අහන්න."
            if request.language == "si" else
            "I couldn't confirm an answer from the approved textbook. Try including the lesson topic, or ask your teacher."
        )
        return TutorResponse(
            answer=answer, sourceRefs=[], status="insufficient_evidence", confidenceBand="low",
            teacherReviewRequired=True, modelVersion=MODEL_VERSION,
        )

    chunk, excerpt = best
    if len(excerpt) > 540:
        excerpt = excerpt[:540].rsplit(" ", 1)[0] + "…"
    if request.language == "si":
        answer = (f"මේ ගැන කියවන්න පුළුවන් කොටසක් '{chunk.chapter}' පාඩමේ "
                  f"{chunk.page} වැනි පිටුවෙන් හමු වුණා.\n\n“{excerpt}”")
    else:
        answer = f"Here's a relevant passage from {chunk.chapter}, page {chunk.page}.\n\n“{excerpt}”"

    return TutorResponse(
        answer=answer, sourceRefs=[chunk.reference()], status="grounded", confidenceBand="medium",
        teacherReviewRequired=False, modelVersion=MODEL_VERSION,
    )
