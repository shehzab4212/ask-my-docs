# Ask My Docs

[![CI](https://github.com/shehzab4212/ask-my-docs/actions/workflows/ci.yml/badge.svg)](https://github.com/shehzab4212/ask-my-docs/actions/workflows/ci.yml)

Upload PDFs, text or Markdown files, ask questions in plain language, and get answers that cite the exact passages they came from.

Built with **Laravel 12, Vue 3, MySQL and Claude**. It is a small, complete example of retrieval-augmented generation (RAG) done the way I would ship it at work: a clear service layer, background processing, tests for every part, static analysis, CI and Docker.

![Ask My Docs answering a question about a sample handbook](docs/screenshot.png)

*The screenshot shows passages-only mode, which runs without an API key. With a key, Claude writes the answer and each sentence links to its sources.*

## What it does

- **Upload** PDF, TXT or Markdown files (up to 10 MB). A queued job extracts the text and splits it into overlapping passages.
- **Ask** a question about all documents or only the ones you tick.
- **Read the answer with sources.** Claude cites passages through the API's search-result citations, so the numbered sources under each answer are real quotes, not guesses.
- **No API key? Still useful.** Without a key, the app returns the best-matching sentences instead of a written answer, so you can try it in one minute.

## How it works

```mermaid
flowchart LR
    U[Upload] --> J[IngestDocument job]
    J --> X[TextExtractor<br/>PDF, TXT, Markdown]
    X --> C[Chunker<br/>overlapping passages]
    C --> DB[(chunks table<br/>FULLTEXT index)]
    Q[Question] --> R[Retriever<br/>BM25 / MySQL FULLTEXT]
    DB --> R
    R -->|top passages| G[AnswerGenerator]
    G -->|search_result blocks<br/>with citations| CL[Claude API]
    CL --> A[Answer + numbered sources]
```

| Step | Code |
| --- | --- |
| Upload and queue | [`DocumentController`](app/Http/Controllers/Api/DocumentController.php), [`IngestDocument`](app/Jobs/IngestDocument.php) |
| Text extraction | [`TextExtractor`](app/Services/Ingestion/TextExtractor.php) |
| Splitting into passages | [`Chunker`](app/Services/Ingestion/Chunker.php) |
| Retrieval | [`FullTextRetriever`](app/Services/Retrieval/FullTextRetriever.php) on MySQL, [`KeywordRetriever`](app/Services/Retrieval/KeywordRetriever.php) elsewhere |
| Answering | [`QuestionAnswerer`](app/Services/Answering/QuestionAnswerer.php), [`ClaudeAnswerGenerator`](app/Services/Answering/ClaudeAnswerGenerator.php) |

## Design decisions

- **Full-text search instead of a vector database.** For document Q&A on a few thousand pages, keyword ranking (BM25 or MySQL FULLTEXT) finds the right passages and needs no extra service, no embedding costs and no re-indexing. Retrieval sits behind a `Retriever` interface, so a vector store can be added later without touching the rest.
- **Citations from the API, not from the prompt.** Passages are sent as `search_result` content blocks with citations enabled. Claude's reply comes back with `search_result_location` citations that point to the exact passage, which the app turns into numbered sources. Asking a model to "add [1] markers" in plain text is less reliable.
- **No paid call when nothing matches.** If retrieval finds no passage, the app says so without calling the model.
- **Failure is explicit.** Rejected keys, rate limits and outages return a clear 503 message. Unreadable files are marked failed with the reason, and are not retried.
- **Safe defaults.** Uploads are validated by extension and MIME type, questions are rate limited per IP, and the model's refusals fall back to the API's default fallback model.

## Run it locally

Needs PHP 8.2+, Composer and Node 20+. SQLite is used by default, so no database server is needed.

```bash
git clone https://github.com/shehzab4212/ask-my-docs.git
cd ask-my-docs
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan askdocs:demo     # loads a sample handbook
composer run dev             # web server, queue worker and Vite together
```

Open http://localhost:8000 and ask *"How much is the home office budget?"*

To get written answers, add your key to `.env`:

```bash
ANTHROPIC_API_KEY=sk-ant-...
```

### With Docker

Runs the app on FrankenPHP with MySQL and a queue worker:

```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)" > .env
echo "ANTHROPIC_API_KEY=sk-ant-..." >> .env   # optional
docker compose up --build
```

Then open http://localhost:8080.

## Configuration

| Variable | Default | Meaning |
| --- | --- | --- |
| `ANTHROPIC_API_KEY` | empty | Claude API key. Empty means passages-only mode. |
| `ASKDOCS_MODEL` | `claude-opus-5-5` | Model used for answers. |
| `ASKDOCS_EFFORT` | `medium` | How much effort the model spends: `low`, `medium`, `high`, `xhigh` or `max`. |
| `ASKDOCS_TOP_K` | `6` | Passages sent to the model per question. |
| `ASKDOCS_CHUNK_SIZE` | `800` | Maximum passage length, in characters. |
| `ASKDOCS_CHUNK_OVERLAP` | `150` | Characters repeated between passages. |
| `ASKDOCS_MAX_UPLOAD_KB` | `10240` | Upload size limit. |

## API

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/documents` | List documents and their processing status |
| `POST` | `/api/documents` | Upload a file (`file`, optional `title`) |
| `GET` | `/api/documents/{id}` | One document |
| `DELETE` | `/api/documents/{id}` | Delete a document, its file and its passages |
| `POST` | `/api/questions` | Ask (`question`, optional `document_ids[]`), 10 per minute |
| `GET` | `/api/questions` | The 20 most recent questions and answers |

## Tests and quality checks

```bash
php artisan test            # 39 tests: unit, API and Claude integration
vendor/bin/pint --test      # code style
vendor/bin/phpstan analyse  # static analysis, level 8
```

The Claude integration is tested against the real Anthropic PHP SDK with a mocked HTTP connection, so the tests check the exact request sent and how citations in the response are handled, without an API key. CI runs the suite on PHP 8.2, 8.3 and 8.4 with SQLite, again on MySQL for the full-text search, and also builds the front end and the Docker image.

## Limitations and next steps

- No user accounts: it is a single-user app. Adding Sanctum and scoping documents per user is the next step.
- Scanned PDFs need OCR before upload.
- Answers are returned in one piece. Streaming them would make long answers feel faster.

## About

Built by [Shehzab Ahmed](https://www.linkedin.com/in/shehzab-ahmed), Lead Software Engineer working with PHP, Laravel, Vue.js and AWS. I used AI-assisted development (Claude Code) while building it, and reviewed and tested all of the code.

MIT licensed.
