import re
import unicodedata
from fractions import Fraction

from .normalization import normalized_text
from .schemas import MarkRequest, MarkResponse

MODEL_VERSION = "deterministic-marking-v1"
NATURAL_NUMBER = r"[0-9]{1,18}"
DECIMAL_NUMBER = rf"(?:{NATURAL_NUMBER}(?:\.{NATURAL_NUMBER})?|\.{NATURAL_NUMBER})"
MIXED = re.compile(rf"([+-]?)(?P<whole>{NATURAL_NUMBER}) (?P<numerator>{NATURAL_NUMBER})\s*/\s*(?P<denominator>{NATURAL_NUMBER})")
RATIO = re.compile(rf"([+-]?{NATURAL_NUMBER})\s*/\s*({NATURAL_NUMBER})")
DECIMAL = re.compile(rf"([+-]?{DECIMAL_NUMBER})(?:\s*(%))?")


def number_value(answer: str) -> Fraction | None:
    text = re.sub(r"(?<=\d)(?=[¼½¾⅐-⅞])", " ", answer)
    text = normalized_text(text).replace("−", "-").replace("⁄", "/")
    text = "".join(str(unicodedata.decimal(c)) if c.isdecimal() else c for c in text)
    if result := MIXED.fullmatch(text):
        sign, whole, numerator, denominator = result.groups()
        if int(denominator) == 0 or int(numerator) >= int(denominator):
            return None
        value = int(whole) + Fraction(int(numerator), int(denominator))
        return -value if sign == "-" else value
    if result := RATIO.fullmatch(text):
        numerator, denominator = map(int, result.groups())
        return Fraction(numerator, denominator) if denominator else None
    if result := DECIMAL.fullmatch(text):
        value, percent = result.groups()
        return Fraction(value) / (100 if percent else 1)
    return None


def mark_answer(request: MarkRequest) -> MarkResponse:
    expected = normalized_text(request.expectedAnswer)
    answer = normalized_text(request.studentAnswer)
    correct = None
    if request.answerKind == "number":
        expected_number = number_value(request.expectedAnswer)
        answer_number = number_value(request.studentAnswer)
        if expected_number is not None and answer_number is not None:
            correct = answer_number == expected_number
    elif request.answerKind == "choice" and answer and expected:
        correct = answer == expected
    elif answer and answer == expected:
        correct = True

    if correct is None:
        return MarkResponse(status="needs_teacher_review", confidenceBand="low",
                            teacherReviewRequired=True, modelVersion=MODEL_VERSION)
    return MarkResponse(status="provisional", correct=correct, confidenceBand="high",
                        teacherReviewRequired=False, modelVersion=MODEL_VERSION)
