import hashlib
import io
import unittest

from pypdf import PdfWriter
from pypdf.generic import DecodedStreamObject, DictionaryObject, NameObject

from app.evaluation import mark_answer
from app.ingestion import InvalidDocument, check_handwriting_attachment, extract_pdf
from app.questions import draft_questions
from app.retrieval import tutor_answer
from app.schemas import ApprovedChunk, DraftRequest, MarkRequest, TutorRequest


class LearningServiceTests(unittest.TestCase):
    def setUp(self):
        self.fractions = ApprovedChunk(
            textbookVersionId=5,
            title="Grade 6 Sample Mathematics",
            chapter="භාග",
            page=12,
            text="භාග එකතු කිරීමේදී හර සමාන කරන්න. උදාහරණයක්: 1/2 + 1/4 = 3/4."
        )

    def test_sinhala_tutor_quotes_approved_source(self):
        answer = tutor_answer(TutorRequest(question="භාග එකතු කරන්නේ කොහොමද?", chunks=[self.fractions]))
        self.assertEqual(answer.status, "grounded")
        self.assertIn("භාග එකතු කිරීමේදී", answer.answer)
        self.assertEqual(answer.sourceRefs[0].page, 12)
        self.assertEqual(answer.sourceRefs[0].textbookVersionId, 5)

    def test_tutor_requests_teacher_support_without_relevant_source(self):
        answer = tutor_answer(TutorRequest(question="What are dinosaurs?", chunks=[self.fractions], language="en"))
        self.assertEqual(answer.status, "insufficient_evidence")
        self.assertEqual(answer.sourceRefs, [])
        self.assertTrue(answer.teacherReviewRequired)

    def test_tutor_formats_steps_for_verified_textbook_equation(self):
        answer = tutor_answer(TutorRequest(question="1/2 + 1/4 = ?", chunks=[self.fractions]))
        self.assertEqual(answer.status, "grounded")
        self.assertIn("(2 + 1)/4 = 3/4", answer.answer)
        self.assertEqual(answer.sourceRefs[0].page, 12)
        unrelated = tutor_answer(TutorRequest(question="1/5 + 1/4 = ?", chunks=[self.fractions]))
        self.assertEqual(unrelated.status, "insufficient_evidence")

    def test_generic_tutor_question_requires_explicit_lesson_scope(self):
        request = TutorRequest(question="මේ පාඩම පැහැදිලි කරන්න", chunks=[self.fractions])
        self.assertEqual(tutor_answer(request).status, "insufficient_evidence")
        request.lessonScoped = True
        self.assertEqual(tutor_answer(request).status, "grounded")

    def test_number_marking_is_exact_and_unsupported_returns_for_review(self):
        for entry in ("0.75", "75%", "¾", "6/8"):
            with self.subTest(entry=entry):
                result = mark_answer(MarkRequest(expectedAnswer="3/4", studentAnswer=entry, answerKind="number"))
                self.assertEqual(result.status, "provisional")
                self.assertIs(result.correct, True)
        result = mark_answer(MarkRequest(expectedAnswer="3/4", studentAnswer="1/0", answerKind="number"))
        self.assertEqual(result.status, "needs_teacher_review")
        self.assertIsNone(result.correct)

    def test_generated_question_checks_math_and_remains_a_draft(self):
        invalid = self.fractions.model_copy(update={"text": "4 + 4 = 9. This answer needs a correction."})
        response = draft_questions(DraftRequest(chunks=[invalid, self.fractions], limit=1))
        question = response.questions[0]
        self.assertEqual(question.questionType, "number")
        self.assertEqual(question.expectedAnswer, "3/4")
        self.assertEqual(question.status, "draft")
        self.assertEqual(question.sourceRefs[0].page, 12)

    def test_pdf_preserves_physical_pages_and_flags_pages_with_no_text(self):
        writer = PdfWriter()
        page = writer.add_blank_page(width=200, height=200)
        page[NameObject("/Resources")] = DictionaryObject({
            NameObject("/Font"): DictionaryObject({
                NameObject("/F1"): DictionaryObject({
                    NameObject("/Type"): NameObject("/Font"),
                    NameObject("/Subtype"): NameObject("/Type1"),
                    NameObject("/BaseFont"): NameObject("/Helvetica"),
                })
            })
        })
        content = DecodedStreamObject()
        content.set_data(b"BT /F1 12 Tf 20 50 Td (Adding fractions) Tj ET")
        page.replace_contents(content)
        writer.add_blank_page(width=200, height=200)
        buffer = io.BytesIO()
        writer.write(buffer)

        result = extract_pdf(buffer.getvalue())
        self.assertEqual(result.checksum, hashlib.sha256(buffer.getvalue()).hexdigest())
        self.assertEqual(result.pageCount, 2)
        self.assertEqual(result.pages[0].page, 1)
        self.assertEqual(result.pages[0].text, "Adding fractions")
        self.assertTrue(result.pages[1].needsReview)
        self.assertEqual(result.pages[1].extractionMethod, "manual_review")

    def test_pdf_and_answer_attachment_signatures(self):
        with self.assertRaises(InvalidDocument):
            extract_pdf(b"This is not a PDF")
        with self.assertRaises(InvalidDocument):
            check_handwriting_attachment(b"This is not an image")
        check_handwriting_attachment(b"\x89PNG\r\n\x1a\n")


if __name__ == "__main__":
    unittest.main()
