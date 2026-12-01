# Math tutor

Students (and teachers) ask maths questions in **Sinhala, English or Singlish** and get a step-by-step explanation based on the Grade 6–11 textbooks.

## How it works

1. **Syllabus knowledge base.** `php artisan tutor:import-syllabus` reads `textbooks/grade-6 … grade-11/text/en-p*.txt` and stores every page (`syllabus_pages`) and every chapter with its official lesson name and "By studying this lesson…" objectives (`syllabus_chapters`). Currently 169 lessons and 3,078 pages. Re-run it when textbook files change.
   - The Sinhala-medium text files use the old FM font encoding (not Unicode), so they cannot be searched. The English-medium books cover the same syllabus page for page; Sinhala lesson names come from the curriculum lessons (`topics`).
2. **Finding the right pages.** `SyllabusSearch` maps Sinhala and Singlish words to the textbook's terms (`MathGlossary`, about 100 maths terms), matches Sinhala/English lesson names, weights rare words higher, and looks in earlier grades for prerequisite topics. A lesson chosen in the chat narrows the search.
3. **Answering.**
   - **AI explanations (recommended):** the tutor sends the question, the best textbook pages and the grade's syllabus outline to the AI provider set by `TUTOR_PROVIDER`:
     - `gemini` (default): Google Gemini with `GEMINI_API_KEY`. Models in `GEMINI_MODELS` are tried in order; when one is busy (503), rate-limited (429) or unavailable, the next one answers.
     - `anthropic`: Claude with `ANTHROPIC_API_KEY` (`TUTOR_MODEL`, default `claude-opus-5-5`, effort `TUTOR_EFFORT`).
     It replies in the student's language and style, explains step by step, works through an example, gives a practice question, and cites the textbook pages.
   - **Textbook mode:** without a key (or if the AI service fails) it answers from the textbook: the lesson, what it teaches, key sentences, page references, and exact step-by-step working for number questions (fractions, order of operations, percentages, simple equations).
4. **Language.** "Auto" mirrors the question: Sinhala script → Sinhala, Singlish (Sinhala in English letters) → Singlish, otherwise English. Students can also choose the reply language, including **සිංහල + English**: the full explanation in Sinhala, then the same in English. Singlish replies are written the way students chat (for example "Mulinma denominators deka samana karanna one").
5. **History.** Each conversation is saved for its owner (`tutor_conversations`, `tutor_messages`); follow-up questions use the earlier turns as context.

## Turning on AI explanations

Add the key to `apps/api/.env` (git-ignored, never commit it):

```
TUTOR_PROVIDER=gemini
GEMINI_API_KEY=your-gemini-key
```

or, for Claude, `TUTOR_PROVIDER=anthropic` with `ANTHROPIC_API_KEY=your-key`. Restart the API server (`php artisan config:clear` if config is cached). The chat header then shows **AI explanations · Gemini** instead of **Textbook mode**. Answers can take 20–90 seconds when Google's models are busy; if every model fails, the student gets the textbook answer instead of an error.

Student questions and the matching textbook pages are sent to the chosen provider's API when AI explanations are on.

## API

| Method | Path | |
|---|---|---|
| GET | `/api/v1/tutor/status` | AI on/off, provider, grades, lesson and page counts |
| POST | `/api/v1/tutor/ask` | `message`, optional `conversationId`, `topicId`, `language` (`auto`/`si`/`en`/`singlish`/`both`), `grade` (teachers) |
| GET | `/api/v1/tutor/conversations` | the user's conversations |
| GET / DELETE | `/api/v1/tutor/conversations/{id}` | one conversation's messages / delete it |

Code: `apps/api/app/Domain/Tutor/*`, `app/Http/Controllers/MathTutorController.php`, `apps/web/src/hub/tutor.tsx`. Tests: `tests/Feature/MathTutorTest.php`.
