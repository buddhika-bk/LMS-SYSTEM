# ගණිත මිතුරා · Ganitha Mithura

Grades 9–11 Sinhala- and English-medium mathematics learning platform with student, teacher, guardian, and administrator workspaces. The first curriculum follows the scope of the supplied software engineering architecture. Use the included synthetic data to try the workflows.

## Run with Docker Desktop

Start Docker Desktop. From the workspace root, run these commands in PowerShell.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\infra\docker\New-LocalEnvironment.ps1
docker compose --env-file .env.compose up -d --build --wait
docker compose --env-file .env.compose exec api php artisan db:seed --force
```

Open [http://localhost:8080](http://localhost:8080). The frontend and API share one origin. Compose runs the schema migration before the API and queue worker start. Run the seed command once for a fresh database. Use `docker compose --env-file .env.compose ps` to inspect service status and `docker compose --env-file .env.compose logs --tail 100 web api queue ai migrate` to diagnose startup errors. Use `docker compose --env-file .env.compose down` to stop the services and preserve demo data.

## Demo accounts

Each seeded account uses `MathpathDemo!26`. These credentials are for synthetic local data.

| Workspace | Email |
| --- | --- |
| Student | `student@demo.mathpath.lk` |
| Teacher | `teacher@demo.mathpath.lk` |
| Parent or guardian | `parent@demo.mathpath.lk` |
| Administrator | `admin@demo.mathpath.lk` |

Start as a student to open a lesson, ask a lesson-related question, complete practice, and view progress. Use the teacher account to manage class learning and review work. Use the guardian account to inspect the linked learner's progress.

The demo student is **Shanuli Tasindi** and the demo teacher is **Sarath C. Pathirana**. Run `php artisan migrate` from `apps/api` after updating an existing native installation. The migration updates the original demo names and preserves any names already customized in a profile.

## Profiles, lesson files, and messages

- Every role can open **My profile** from the sidebar, edit its display name and bio, upload a JPEG or PNG profile photo up to 2 MB, and choose Sinhala or English and light or dark mode. The sign-in page and account menu also have language and appearance controls.
- A teacher can upload and revisit textbooks under **Lesson files**. The uploading teacher can review and revise the extracted lesson text. Students can open approved originals from the linked lesson.
- Under **Lesson files → Tutes & quizzes**, choose a grade, class, and lesson to publish a separate PDF tute, quiz, or question paper. For a tute, number its exercises from 1 and enter the exercise count (1–50). Use **Assignments** for interactive, scored quizzes.
- Students can open each tute from its lesson or **My tutes** and submit a typed answer or attach their work as a PDF, JPG, or PNG (up to 8 MB) for each exercise. Tute progress shows submitted exercises divided by the total. Teachers can open **View class progress** on a published tute to see the class roster and review each student's work.
- **Messages** lets students and teachers in a shared class exchange messages and private PDF, JPEG, PNG, or UTF-8 text attachments up to 8 MB. Attachments are available to the conversation participants while they share an active class.

## Run on Windows without Docker

Install Node.js 22 (22.12 or later), PHP 8.2 or later with PDO SQLite, Composer 2, and Python 3.11 or later. Run this from the workspace root to create a local service token if you have not already generated one.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\infra\docker\New-LocalEnvironment.ps1
```

### API

In the first terminal, run these commands from the workspace root. Keep this terminal open.

```powershell
Set-Location apps/api
composer install
if (!(Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate
}
if (!(Test-Path database/database.sqlite)) {
    New-Item -ItemType File database/database.sqlite | Out-Null
}
$env:AI_SERVICE_URL = 'http://127.0.0.1:8001'
$env:AI_SERVICE_TOKEN = (Get-Content ../../.env.compose | Select-String '^AI_SERVICE_TOKEN=').Line -replace '^AI_SERVICE_TOKEN=', ''
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8000
```

### AI service

In a second terminal, run these commands from the workspace root. Keep this terminal open.

```powershell
Set-Location apps/ai-service
python -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r requirements.txt
$env:AI_SERVICE_TOKEN = (Get-Content ../../.env.compose | Select-String '^AI_SERVICE_TOKEN=').Line -replace '^AI_SERVICE_TOKEN=', ''
.\.venv\Scripts\python.exe -m uvicorn app.main:app --host 127.0.0.1 --port 8001
```

### Frontend

In a third terminal, run these commands from the workspace root.

```powershell
Set-Location apps/web
npm.cmd ci
npm.cmd run dev
```

Open [http://127.0.0.1:5173](http://127.0.0.1:5173). The development sign-in page includes buttons for each demo role. Vite forwards browser API requests to Laravel on port 8000. Laravel handles authentication, access checks, records, and private files. It calls FastAPI on port 8001 using the shared service token.

### Optional background worker

The native Windows setup processes uploads inline by default. To use a background worker with SQLite, set `QUEUE_CONNECTION=database` in `apps/api/.env`, restart the Laravel server, and run the following in an additional terminal.

```powershell
Set-Location apps/api
$env:AI_SERVICE_URL = 'http://127.0.0.1:8001'
$env:AI_SERVICE_TOKEN = (Get-Content ../../.env.compose | Select-String '^AI_SERVICE_TOKEN=').Line -replace '^AI_SERVICE_TOKEN=', ''
$env:DB_QUEUE_RETRY_AFTER = '150'
php artisan queue:work --tries=3 --timeout=120 --sleep=2
```

Docker starts a scheduler for the opt-in in-app guardian digest on Mondays at 07:00 Asia/Colombo. On native Windows, run `php artisan schedule:work` from `apps/api` in an additional terminal to enable the schedule, or run `php artisan learning:weekly-digests` once to generate the current digest.

## Project layout

| Path | Purpose |
| --- | --- |
| `apps/web` | React, TypeScript, and Vite UI |
| `apps/api` | Laravel 12 REST API, migrations, policies, and queue jobs |
| `apps/ai-service` | Internal FastAPI document and maths service |
| `infra` | Nginx and Docker build configuration |
| `compose.yaml` | Local full stack with MySQL 8.4, Redis, queue worker, and private upload volume |

## Pilot and rollout

The supplied PDF is an architecture blueprint. The demo uses original example content. To pilot the system with the intended curriculum, a teacher needs a Grade 9–11 maths textbook the institution is authorised to use and must review the extracted content before approval. Draft or uncertain material needs teacher review before it becomes official content or marks.

The local tutor retrieves approved text with page citations and explains supported numerical examples. Scanned pages require teacher transcription or correction. Photo submissions go to teacher review. Parent summaries, in-app digests, and preferences are available in the workspace. Password reset links and outbound email notifications require mail provider configuration.

The Docker configuration is for local use. A live deployment needs HTTPS, production-managed credentials, private object storage and scanning, backup and restore verification, approved guardian consent and retention procedures, and an accuracy evaluation against teacher-reviewed Sinhala textbook and answer samples. Automated handwriting marks require a representative benchmark.
