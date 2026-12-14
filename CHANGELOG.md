# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0]

Initial release of `crustum/ai-observability` (`Crustum\AiObservability`).

CakePHP 5 AI observability: records `crustum/cakephp-ai` SDK events as traces with spans and lifecycle events, with dashboard SPA, cost estimation, sampling, redaction, and retention. See `docs/index.md`.

### Added

- Plugin bootstrap, config (`config/ai_observability.php` / manifest install), Phinx migrations, Tables/Entities for `ai_observatory_traces`, `ai_observatory_spans`, and `ai_observatory_events`
- `AiObservabilityService` orchestration: `withContext()`, `tag()`, `feature()`, `authorizeUsing()`, `redactUsing()`, `registerEventAdapter()`
- SDK event adapters for agent, model/step, tool, provider failover, streaming, image, audio, transcription, embeddings, rerank, classification, vector store, and file events with SDK compatibility check
- Recording pipeline with sync, after-response, and queue (compressed `PersistRecordedEventsJob`) modes and isolated recorder failures
- Sampling with deterministic rate plus failure and slow-trace promotion and bounded promotion buffer
- Capture controls for prompts, responses, tool arguments/results, embeddings, and stack traces
- Redaction layer (keys, dot paths, custom callback) with payload size limiting applied before persistence, buffering, queue dispatch, and API output
- Pricing catalog with per-million rates, currency, version/effective-date metadata, and optional peak windows
- Dashboard SPA under `/ai-observability` with overview, traces, trace detail timeline, conversations, conversation detail, themes, sidebar/reports, and `/api` JSON API
- Authorization middleware with host authentication plus `authorizeUsing()` callback and status reporting
- Business context with scoped context, explicit user precedence, request identity resolution, and `PropagateAiTraceContextMiddleware` for queued jobs
- CLI: `ai observability status|prune|clear|recover-stale` with retention and stale recovery
- Frontend build (Vue); configurable `AiObservability.assets.path` / `dir`; manifest copies bundle to host webroot
