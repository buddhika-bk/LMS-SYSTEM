import re
from collections.abc import Iterator
from dataclasses import dataclass
from fractions import Fraction

from .evaluation import number_value

OPERAND = r"[−-]?\d{1,9}(?:\.\d{1,9}|/\d{1,9})?"
EXPRESSION = rf"(?<![\w./])({OPERAND})\s*([+−×÷*\-])\s*({OPERAND})"
WORKED_EQUATION = re.compile(rf"{EXPRESSION}\s*=\s*({OPERAND})(?![\w/%]|\.\d)")
BARE_PROBLEM = re.compile(rf"{EXPRESSION}(?![\w/%]|\.\d)")
MATH_OPERATORS = tuple("+-−×÷/*^=")
OPERATORS = {"−": "-", "*": "×"}


@dataclass(frozen=True)
class WorkedExample:
    left: str
    operator: str
    right: str
    answer: str
    left_value: Fraction
    right_value: Fraction
    result: Fraction

    @property
    def label(self) -> str:
        return f"{self.left} {self.operator} {self.right}"

    @property
    def key(self) -> tuple[Fraction, str, Fraction]:
        return self.left_value, OPERATORS.get(self.operator, self.operator), self.right_value


def equation_result(left: Fraction, operator: str, right: Fraction) -> Fraction | None:
    match OPERATORS.get(operator, operator):
        case "+":
            return left + right
        case "-":
            return left - right
        case "×":
            return left * right
        case "÷":
            return left / right if right else None
        case _:
            return None


def simple_matches(expression: re.Pattern[str], text: str) -> Iterator[re.Match[str]]:
    for match in expression.finditer(text):
        before = text[:match.start()].rstrip()
        after = text[match.end():].lstrip()
        if not before.endswith((*MATH_OPERATORS, "(")) and not after.startswith((*MATH_OPERATORS, ")")):
            yield match


def worked_examples(text: str) -> Iterator[WorkedExample]:
    for match in simple_matches(WORKED_EQUATION, text):
        left, operator, right, answer = match.groups()
        x, y, expected = (number_value(operand) for operand in (left, right, answer))
        if x is not None and y is not None and expected is not None and equation_result(x, operator, y) == expected:
            yield WorkedExample(left, operator, right, answer, x, y, expected)


def question_problem(text: str) -> tuple[Fraction, str, Fraction] | None:
    text = re.sub(r"=\s*\??\s*$", "", text)
    matches = list(simple_matches(BARE_PROBLEM, text))
    if len(matches) != 1:
        return None
    left, operator, right = matches[0].groups()
    x, y = number_value(left), number_value(right)
    if x is not None and y is not None:
        return x, OPERATORS.get(operator, operator), y
    return None
