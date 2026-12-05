# Architecture & Design Decisions

This document explains how **AI Builds My Website** is designed under the hood, the engineering trade-offs made to keep it fast and reliable, what was intentionally left out for v1, and where it goes next.

---

## 1. Key System Design Concepts

### Grounded Retrieval Before Generation (Anti-Hallucination Pipeline)
Most AI website builders take a one-line prompt and immediately hallucinate phone numbers, street addresses, fake reviews, and stock photos. For a real local business, a wrong phone number on a published site is worse than having no site at all.

To enforce the **Golden Rule ("Never invent facts. If unsure, ask the user")**, generation is split into a **Research & Verification** stage (`BusinessResearchService`) before any UI code is written:
1. **Local Document & Asset Ingestion**: Uploaded PDFs are parsed with `smalot/pdfparser`, price lists (`.csv`, `.txt`, `.json`) are normalized into plain text, and uploaded photos are stored on Laravel's public disk so the generator can reference the business's actual images via `/storage/...` URLs.
2. **Graceful Link & Web Research**: Provided URLs (Google Business listings, websites, social profiles) are fetched with browser-like headers. When a social platform returns `401`/`403`/`429` or a login wall, the system does **not** crash or guess—it records the URL in `blockedSources` and informs the user.
3. **Cross-Source Conflict & Ambiguity Detection**: Phone numbers and emails are extracted across every source and normalized. If two sources disagree (e.g., an old number in a PDF vs. a new number on a web snippet), or if web search returns multiple distinct businesses with the same name in the same city, the pipeline halts at a `needs_clarification` state.

### Finite-State Machine for Long-Running Builds
Website generation involves multiple LLM calls and external HTTP requests, which would time out a standard synchronous HTTP request. Instead, each project moves through an explicit state machine persisted in MySQL:

`pending` → `researching` → (`needs_clarification` ↺) → `generating` → `completed` / `failed`

- `POST /api/projects` persists the project and uploaded assets immediately, spawns a detached `php artisan project:generate {id}` worker process, and returns `201 Created` in milliseconds.
- The React client polls `GET /api/projects/{id}` every 2 seconds while the status is active, rendering live file-by-file progress (`filesPlanned`, `filesGenerated`, `currentFile`) or switching to the `ClarificationPanel` if user confirmation is required.

### Two-Phase AI Generation (Plan → Build)
Generating an entire multi-file React application in one giant JSON response frequently hits token limits or produces broken cross-file imports. Instead, `WebsiteGeneratorService` uses a two-phase approach with structured JSON schemas:
1. **Phase 1 (Architect)**: Generates a file manifest (`FilePlanSchema`) defining each file's path, purpose, exports, and relative imports.
2. **Phase 2 (Builder)**: Generates each file individually with full visibility into already-generated files so component names, props, and import paths stay consistent. Failed files are retried automatically up to two rounds.

### Post-Generation Code Validation & Auto-Repair
Even strong models occasionally emit `class=` instead of `className=`, unclosed `<img />` tags, stray TypeScript annotations, or mismatched relative import paths. Before saving any generated file to MySQL, `CodeValidator` runs deterministic regex passes to strip markdown fences, fix JSX attributes, self-close void elements, ensure a single `default` export, and rewrite broken relative imports against the planned file tree.

### Token-Efficient Revisions via Search/Replace Diffs
When a user asks for a change in chat or clicks **Regenerate Section**, re-generating the entire project from scratch is slow and risks breaking untouched sections. Instead, `DiffService` applies targeted `create`, `update`, and `delete` operations returned by the AI. The `update` operation performs an exact substring match first and falls back to a whitespace-normalized line-by-line match, incrementing the project `version` in MySQL on each revision.

### Stateless Cookie Auth + Single-Origin Serving
Authentication uses HMAC-SHA256 JWTs stored in `HttpOnly`, `SameSite=Lax` cookies (`JwtAuthMiddleware`), keeping API requests stateless while avoiding `localStorage` token exposure. The Vite-built React bundle is served directly from `laravel/public/` via a catch-all web route, so the entire app runs on a single origin (`http://127.0.0.1:8000`) with zero CORS friction.

---

## 2. Key Choices

- **Laravel + MySQL with JSON columns**: Storing `files`, `messages`, `files_planned`, `business_inputs`, and `business_context` as MySQL `JSON` columns gives relational integrity for users, projects, and uploaded assets (`project_assets`) while keeping flexible schema evolution for progressive AI state.
- **Gemini 2.5 Flash with Structured JSON Output**: Chosen for its free-tier accessibility, speed, and native `responseMimeType: "application/json"` + `responseSchema` support, with an OpenRouter fallback built into `GeminiClient`.
- **In-Browser Sandpack Preview**: Lets business owners see a live, interactive React + Tailwind site immediately without provisioning separate container sandboxes per user.
- **Detached Artisan Process for Background Jobs**: Spawning `php artisan project:generate` asynchronously works out of the box on local Windows/Linux setups without requiring a separate `queue:work` daemon, while keeping the job logic cleanly isolated for a future Redis/Supervisor queue.

---

## 3. What Was Cut (v1 Scope)

- **Headless Browser Scraping (Playwright/Puppeteer)**: Intentionally omitted to keep the server lightweight and avoid fighting anti-bot walls on Instagram/Facebook/LinkedIn; blocked sites are surfaced honestly to the user instead.
- **OCR / Vision Parsing for Scanned Image Price Lists**: Text extraction covers text-based PDFs and structured files (CSV/TXT/JSON). Scanned image-only menus would require passing images through Gemini Vision.
- **Custom Domain Mapping & SSL Provisioning**: Publishing generates a shareable public URL (`/publish/{id}` or slug) served by the app rather than automating DNS/TLS setup.
- **Real-Time WebSockets**: Replaced with 2-second short polling during active generation states, which is simpler to deploy and debug with zero extra infrastructure.

---

## 4. What's Next

1. **Multimodal Vision Extraction**: Send uploaded photos and scanned menu images to Gemini Vision so handwritten/printed price lists can be extracted automatically and photos get accurate alt-text and section placement.
2. **Queue Workers & SSE Streaming**: Move background generation onto a dedicated Laravel queue worker (Redis) and stream file progress over Server-Sent Events (SSE) instead of 2-second polling.
3. **Inline Visual Editing**: Allow clicking any text or image directly inside the preview to edit copy or swap uploaded photos without typing a chat prompt.
4. **Static HTML Export & Custom Domains**: Compile the published React site into static HTML/CSS for faster public page loads, SEO meta tags, and custom domain CNAME support.
