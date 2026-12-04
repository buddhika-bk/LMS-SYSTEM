# Maths tutor

Students and teachers open **Math tutor** (`/tutor`), pick a grade (6–11) and a lesson, then ask in Sinhala, English or Singlish.

## How an answer is built

For each question, `app/Domain/Tutor/TutorKnowledge.php` gathers everything the system already holds for the chosen grade and lesson. It's like a notebook of sources:

| Source | Where it comes from |
|---|---|
| **Lesson** | Lesson name (English and Sinhala) and "you will be able to" objectives (`syllabus_chapters`, `topics`) |
| **Textbook pages** | Best-matching pages of the national textbook in **both** its Sinhala-medium and English-medium editions, chosen lesson first (`syllabus_pages`, via `SyllabusSearch`). A Sinhala or Singlish reply gets about half its pages from each book; an English reply uses the English book. |
| **Question bank** | The lesson's approved questions with checked answers and Sinhala/English explanations (`questions`) |
| **Tutes and assignments** | Teacher materials for the lesson: titles and instructions (`lesson_worksheets`, `lesson_assignments`) |
| **Web (Google Search)** | Only for questions of fact or concept that none of the above answers (for example famous mathematicians). Links appear as "Web" sources. |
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

## Textbooks (`textbooks/grade-N/`, not in git)

`php artisan tutor:import-syllabus` imports both editions:
- **English-medium:** `text/en-p*.txt`. When part 1 already holds every lesson (Grades 9–11), the later part files are skipped, because they repeat it.
- **Sinhala-medium:** the PDFs `g*-sinhala-part*.pdf` are typeset in the old FM fonts, whose text is Latin letters that only look Sinhala (`jD;a;` = වෘත්ත).
  - The importer extracts them with `pdftotext -raw -enc Latin1` into `text/si-p*.latin1.txt`, then `FmSinhala.php` converts them to Unicode Sinhala.
  - Lessons are found from "මෙම පාඩම ඉගෙනීමෙන් / අධ්‍යයනය කිරීමෙන් ඔබට" openings.
  - The conversion table was built from the fonts embedded in the books. About 99% of words convert cleanly, and 157 of 169 lesson names match the lesson list exactly.
  - English words and maths (`2x + 3`, `(a + b)`, `ABC`) are left as they are.

Each grade now has about the same number of Sinhala and English pages (Grades 6–11, about 4,300 pages in all).

## Speed

- **Streaming:** answers stream to the page (`POST /api/v1/tutor/ask/stream`, server-sent events), so the explanation appears while it is written. `POST /tutor/ask` still returns the whole answer at once.
- **Skipping failed models:** a model that just failed is tried last for a while: 60 minutes after running out of quota (429), 10 minutes after a timeout, 5 minutes when busy (503). Before this, every question waited out the same timeout. Answers that took about 50 seconds now take 3–7 seconds.
- **Thinking levels:** problems use `medium` thinking. Problems the system already solved exactly, and concept questions, use `low`.

## Settings (`apps/api/.env`)

```
TUTOR_PROVIDER=gemini          # or anthropic
GEMINI_API_KEY=
GEMINI_THINKING=low            # concept questions, and problems the system already solved
GEMINI_THINKING_SOLVE=medium   # other questions with numbers to calculate or solve
GEMINI_THINKING_TRANSLATE=low
GEMINI_MODEL_SECONDS=30        # longest wait for one model before trying the next
TUTOR_WEB_SEARCH=auto          # auto (only when the textbooks can't answer) | always | off
```

Without a key, or if every model fails, the tutor answers straight from the gathered material:
- the exact working for a calculation;
- otherwise a matching bank answer with its explanation;
- otherwise the lesson objectives and the textbook's key sentences.

## Limits

- **Tute and assignment PDFs:** only their titles and instructions are read, not the text inside the PDF.
- **Grade 11, Lesson 7:** this lesson has no objectives in the imported textbook text.
- **Sinhala pages:** a few symbols in the converted text may be wrong (mostly inside equations). The prompt tells the AI to trust the English-medium page for the maths.
- **Sinhala-medium Grades 9–11:** only one Sinhala PDF per grade is in `textbooks/`, but it covers the whole year.
- **Web search:** Gemini decides whether it actually needs to search, and the free API key has a small quota for it. When that quota runs out, the tutor answers without searching.

Tests: `apps/api/tests/Feature/MathTutorTest.php`.

## Translating an answer

- **Translate buttons:** every AI answer has "සිංහලට පරිවර්තනය" and "Translate to English" buttons. The button for the answer's own language is hidden. "Original" switches back.
- **What's translated:** the explanation, the final answer and the follow-up questions. Numbers and working are kept exactly as they are.
- **Endpoint:** `POST /api/v1/tutor/messages/{id}/translate` with `to: si|en`, handled by `TutorTranslator.php`.
- **Saved translations:** each translation is stored on the message (`tutor_messages.translations`), so asking again or reopening the conversation is instant.
- **Speed:** translation uses `GEMINI_THINKING_TRANSLATE` (default `minimal`) and takes about 10 seconds.
- **Who can use it:** only the conversation's owner. It needs the AI tutor to be switched on.

## Step-by-step answers

Every AI answer comes as teacher-style steps, the way a teacher solves a problem on the board:

| Field | What it holds |
|---|---|
| **Intro** (`answer` in the AI's JSON, `intro` in the API) | One to three sentences: what is asked and the plan |
| **Steps** (`steps`) | One operation per step: a **title** (the rule, such as "Brackets"), the **work** line (the whole expression as it stands after this step, for example `10 + 3 × 9 − 4`) and a **note** (why, with the small calculation in symbols) |
| **Check** (`check`) | The result checked a second way, ending with ✔ |
| **Final answer** (`finalAnswer`) | Still replaced by the exact result when the AI's answer differs |
| **Try this** (`tryThis`) | One practice question |

How it fits together:
- **Page:** the steps are drawn as numbered cards joined by a line. While the answer streams in, finished steps appear one by one.
- **Plain text:** `content` keeps the whole answer as plain text. That copy feeds the conversation history, appears on older screens, and is what the no-AI fallback shows.
- **No AI:** without the AI, the exact solver's working is shown as steps too.
- **Translation:** translations translate every step and keep the maths unchanged.
- **Storage:** `tutor_messages.intro`, `steps`, `check_text` and `try_this`.

## Photos and PDFs

Students can attach up to **3** images (JPG, PNG, WebP, HEIC) or PDFs, 8 MB each:
- **How to attach:** the camera button, pasting a screenshot into the question box, or dragging files onto it.
- **Photo size:** large photos are shrunk in the browser to 1800 px before upload.
- **Typing is optional:** a file alone is enough, and the question becomes "solve the problem in the attached file".

What happens with an upload:
1. **Reading:** a quick Gemini call writes out the problem in the file: numbers, powers, units and the labels of any diagram.
2. **Looking it up:** that text is used to find the lesson, the textbook pages and the question bank, and the exact solver works on it.
3. **Answering:** the main answer gets the file itself plus that reading, and the prompt tells the AI to trust the image if the two differ. If the photo shows the student's own working, the tutor points out the first mistake.

Storage and access:
- **Where files go:** the private disk at `storage/app/private/tutor-attachments/<user>/`. They are listed on the question as `tutor_messages.attachments`, with the text read from them in `attachment_text`.
- **Who can open them:** only the owner, through `GET /api/v1/tutor/messages/{id}/attachments/{index}`.
- **Deleting:** deleting a conversation deletes its files.
- **Needs the AI:** without the AI tutor, the student is asked to type the problem instead.

Tests: `tests/Feature/MathTutorTest.php` covers steps, the no-AI steps, uploads (reading, the exact result, access, deletion, limits) and streamed steps.
