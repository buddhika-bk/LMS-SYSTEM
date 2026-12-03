# Maths tutor

Students and teachers open **Math tutor** (`/tutor`), pick a grade (6–11) and a lesson, then ask in Sinhala, English or Singlish.

## How an answer is built

For each question, `app/Domain/Tutor/TutorKnowledge.php` gathers everything the system already holds for the chosen grade and lesson. It's like a notebook of sources:

| Source | Where it comes from |
|---|---|
| **Lesson** | Lesson name (English and Sinhala) and "you will be able to" objectives (`syllabus_chapters`, `topics`) |
| **Textbook pages** | Best-matching pages of the national textbook, chosen lesson first (`syllabus_pages`, via `SyllabusSearch`) |
| **Question bank** | The lesson's approved questions with checked answers and Sinhala/English explanations (`questions`) |
| **Tutes and assignments** | Teacher materials for the lesson: titles and instructions (`lesson_worksheets`, `lesson_assignments`) |
| **Exact result** | For calculations (fractions, mixed numbers, brackets, percentages, `ax + b = c`), `LocalSolver` works out the answer exactly |

The question bank and the exact result count as checked answers:
- **Same question as the bank:** if the student asks a question that matches a bank question, the bank's answer is passed on as checked.
- **The AI must agree:** the AI is told its final answer must match the checked answer.
- **Wrong answers are replaced:** if the AI's final answer differs from the exact result, the exact result replaces it.

## Prompt and languages

- **Instructions:** `app/Domain/Tutor/TutorPrompt.php` sets the rules: solve, check a second way, show every step, and give one answer line.
- **Style guide:** only the guide for the reply language is sent, with a full worked example, so the AI copies one clear style.
  - **Sinhala:** Sinhala-medium textbook terms, in natural Sinhala word order.
  - **Singlish:** Sinhala written in English letters, WhatsApp style, with no Sinhala letters anywhere.
  - **English.**
  - **Sinhala then English.**
- **Terms list:** the Sinhala/Singlish maths terms come from `MathGlossary.php`. Add a term there and it's used both for search and in the prompt.
- **Choosing the reply language:** on Auto, the tutor replies in the language of the question. A short follow-up like "ok next" keeps the language the student was already using.

## Settings (`apps/api/.env`)

```
TUTOR_PROVIDER=gemini          # or anthropic
GEMINI_API_KEY=
GEMINI_THINKING=low            # concept questions
GEMINI_THINKING_SOLVE=high     # questions with numbers to calculate or solve
```

Without a key, or if every model fails, the tutor answers straight from the gathered material:
- the exact working for a calculation;
- otherwise a matching bank answer with its explanation;
- otherwise the lesson objectives and the textbook's key sentences.

## Limits

- **Tute and assignment PDFs:** only their titles and instructions are read, not the text inside the PDF.
- **Grade 11, Lesson 7:** this lesson has no objectives in the imported textbook text.

Tests: `apps/api/tests/Feature/MathTutorTest.php`.

## Translating an answer

- **Translate buttons:** every AI answer has "සිංහලට පරිවර්තනය" and "Translate to English" buttons. The button for the answer's own language is hidden. "Original" switches back.
- **What's translated:** the explanation, the final answer and the follow-up questions. Numbers and working are kept exactly as they are.
- **Endpoint:** `POST /api/v1/tutor/messages/{id}/translate` with `to: si|en`, handled by `TutorTranslator.php`.
- **Saved translations:** each translation is stored on the message (`tutor_messages.translations`), so asking again or reopening the conversation is instant.
- **Speed:** translation uses `GEMINI_THINKING_TRANSLATE` (default `minimal`) and takes about 10 seconds.
- **Who can use it:** only the conversation's owner. It needs the AI tutor to be switched on.
