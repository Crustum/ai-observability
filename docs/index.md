# CakePHP AiObservability Plugin

- [Introduction](#introduction)
- [Requirements](#requirements)
- [Installation](#installation)
    - [Install the Plugin](#install-the-plugin)
    - [Publish the Configuration](#publish-the-configuration)
    - [Run the Migrations](#run-the-migrations)
    - [Verify the Installation](#verify-the-installation)
    - [Frontend Assets](#frontend-assets)
- [Recording Your First Trace](#recording-your-first-trace)
    - [Confirm Recording Is Enabled](#confirm-recording-is-enabled)
    - [Standalone Operations](#standalone-operations)
    - [If the Operation Fails Before Completion](#if-the-operation-fails-before-completion)
- [Adding Application Context](#adding-application-context)
    - [Scoped Context](#scoped-context)
    - [Direct Helpers](#direct-helpers)
    - [Add Context Before the Trace Starts](#add-context-before-the-trace-starts)
- [User Discovery](#user-discovery)
    - [Explicit Context Wins](#explicit-context-wins)
    - [Request Identity Resolution](#request-identity-resolution)
    - [Consoles Record No User](#consoles-record-no-user)
- [Traces, Spans, and Events](#traces-spans-and-events)
    - [Agent, Model, and Tool Spans](#agent-model-and-tool-spans)
    - [Streaming and Provider Failover](#streaming-and-provider-failover)
    - [Token Usage and Costs](#token-usage-and-costs)
- [Recording Modes](#recording-modes)
    - [Sync Mode](#sync-mode)
    - [After Response Mode](#after-response-mode)
    - [Queue Mode](#queue-mode)
- [Event Adapters](#event-adapters)
- [Sampling Traces](#sampling-traces)
    - [Failure and Slow Trace Promotion](#failure-and-slow-trace-promotion)
    - [Incomplete Traces](#incomplete-traces)
- [Capture Controls](#capture-controls)
    - [Prompts](#prompts)
    - [Responses](#responses)
    - [Tool Data](#tool-data)
    - [Stack Traces](#stack-traces)
    - [Embeddings](#embeddings)
    - [Redacting Sensitive Data](#redacting-sensitive-data)
    - [Using a Custom Redactor](#using-a-custom-redactor)
    - [Limiting Payload Size](#limiting-payload-size)
- [Pricing Catalog](#pricing-catalog)
    - [Peak Windows](#peak-windows)
- [Dashboard](#dashboard)
    - [Overview](#overview)
    - [Traces](#traces)
    - [Trace Detail](#trace-detail)
    - [Conversations](#conversations)
    - [Conversation Detail](#conversation-detail)
    - [Dashboard Themes](#dashboard-themes)
    - [Sidebar and Report Views](#sidebar-and-report-views)
    - [Dashboard API](#dashboard-api)
- [Authorizing the Dashboard](#authorizing-the-dashboard)
    - [Authentication](#authentication)
    - [Authorization Callback](#authorization-callback)
- [Queue Context Propagation](#queue-context-propagation)
    - [Long-Running Processes](#long-running-processes)
    - [Nested AI Operations](#nested-ai-operations)
- [Configuration Reference](#configuration-reference)
- [Console Commands](#console-commands)
    - [Retention and Recovery Scheduling](#retention-and-recovery-scheduling)
- [Production Checklist](#production-checklist)
- [Troubleshooting](#troubleshooting)
- [Database Schema](#database-schema)
    - [Using a Dedicated Database](#using-a-dedicated-database)
- [SDK Compatibility](#sdk-compatibility)
- [Upgrading](#upgrading)

<a name="introduction"></a>
## Introduction

The [CakePHP AiObservability Plugin](https://github.com/crustum/ai-observability) records and displays the AI operations performed by applications using the `crustum/ai` plugin. Once installed, it listens to supported `Crustum\Ai` SDK events and records AI operations without requiring you to replace the SDK API. You can keep prompting agents exactly as you do today, and the plugin observes the events emitted around each call to build a trace of the agent run with its model steps, tool calls, streaming lifecycle, token usage, latency, errors, and provider failover information.

The dashboard shows which agent, provider, and model handled each request, the prompt and response that were recorded, the tools that were called with their arguments and results, the tokens consumed and their estimated cost, the duration of the trace and its operations, and whether streaming, approval, or provider failover events occurred. Every trace also carries the user and the application feature that initiated the work, so you can slice operations by who ran them and why.

AiObservability also records embeddings, reranking, image generation, audio generation, and transcription operations when the installed SDK emits their supported events. Each of these standalone operations creates its own trace, so work that happens outside an agent run stays visible in the same trace list and overview.

AiObservability is not an AI framework. It does not provide agents, prompts, tools, provider clients, or model routing, and you should continue using `crustum/ai` directly for all of that. It records only provider visible data that the SDK legitimately exposes, so it never captures hidden model reasoning. Recorder failures are isolated from your application, which means a persistence problem can never interrupt or replace an AI response. This plugin is responsible only for capturing, storing, and presenting observability data.

Prompts, responses, tool arguments, and tool results may contain credentials, personal information, and internal business data. You should review capture controls, redaction rules, authorization, and retention before enabling recording outside a local environment.

<a name="requirements"></a>
## Requirements

The plugin requires PHP 8.4 or newer, CakePHP 5.4 or newer, and `crustum/cakephp-ai` 2.2 or newer. Migrations are published through `cakephp/migrations` 4.0 or newer, and the schema runs on SQLite, MySQL, and PostgreSQL. The default sync recording mode needs no queue infrastructure, while queue mode requires a configured CakePHP Queue connection with an active worker consuming the configured queue. The compiled dashboard bundle ships with the package, so host applications need no Node toolchain to serve it.

<a name="installation"></a>
## Installation

You can install the CakePHP AiObservability Plugin via Composer:

```shell
composer require crustum/ai-observability
```

> [!NOTE]
> This plugin should be registered in your `config/plugins.php` file.

```shell
bin/cake plugin load Crustum/AiObservability
```

Alternatively, you can load the plugin in your `Application.php`:

```php
// In src/Application.php
public function bootstrap(): void
{
    parent::bootstrap();

    $this->addPlugin('Crustum/AiObservability');
}
```

Loading the plugin registers its console commands, its dependency injection services, and its SDK event listener wiring. Recording itself remains gated by configuration, so loading the plugin alone does not start persisting traces until you enable it.

Recording is enabled when `AiObservability.enabled` is `true`. By default it follows the application debug mode, so local environments record without further setup. In any other environment, you should enable recording explicitly:

```ini
AI_OBSERVABILITY_ENABLED=true
```

<a name="install-the-plugin"></a>
### Install the Plugin

Install via Composer, then register the plugin with the command above or in `Application.php`. The SDK event listener is attached in the plugin bootstrap only when recording is enabled, so prompting an agent leaves no trace on environments where observability data must not be stored. You do not need to replace any `crustum/ai` calls.

<a name="publish-the-configuration"></a>
### Publish the Configuration

> [!TIP]
> **After the plugin registers itself**, it's recommended to install the configuration with the manifest system:

```shell
bin/cake manifest install --plugin Crustum/AiObservability
```

The AiObservability plugin will create the `config/ai_observability.php` configuration file where you may register your recording, capture, redaction, sampling, pricing, retention, recovery, queue, assets, and dashboard settings. The manifest also copies the migrations into the application's migrations directory and the compiled dashboard bundle into the application webroot, and it appends the configuration loading snippet to the application bootstrap file. The manifest runner never overwrites customized files, so re running install after you edited the published configuration leaves your settings intact.

The published configuration file documents every available option with comments and is the source of truth for plugin settings. Keys are read as `Configure::read('AiObservability.*')`, and environment variables override the published defaults for the most commonly changed values:

```ini
AI_OBSERVABILITY_ENABLED=true
AI_OBSERVABILITY_DEBUG=false
AI_OBSERVABILITY_PATH=ai-observability
AI_OBSERVABILITY_RECORDING_MODE=sync
```

<a name="run-the-migrations"></a>
### Run the Migrations

Run the migrations to create the tables that the plugin uses to store traces:

```shell
bin/cake migrations migrate
```

This creates the `ai_observatory_traces`, `ai_observatory_spans`, and `ai_observatory_events` tables that power the trace list, the timeline, and the chats view. If you use a separate database connection for observability data, you should configure it before running the migrations, as described in [Using a Dedicated Database](#using-a-dedicated-database).

<a name="verify-the-installation"></a>
### Verify the Installation

Run the status command to confirm the installation is healthy:

```shell
bin/cake ai observability status
```

The report covers enablement, migrations, SDK compatibility, recording mode, queue, retention, recovery, dashboard path, and authorization. When something is misconfigured, the output points at the setting to fix before you record your first trace. Once the report is clean, you may visit `/ai-observability` in a local environment. The root route redirects to the overview, traces live under `/traces`, conversations under `/conversations`, and the JSON API under `/api`.

<a name="frontend-assets"></a>
### Frontend Assets

The dashboard is a Vue single page application whose compiled bundle ships with the plugin. The manifest install copies that bundle into the application webroot at `ai-observability-frontend`, and the dashboard shell serves versioned stylesheets and the application script from that location. You may relocate the served assets with the `AiObservability.assets` configuration, where `path` controls the web path under the host webroot and `dir` controls the disk directory holding the build output. When the dashboard shows stale behavior after a plugin update, you should re run the manifest install so the application webroot copy picks up the fresh files, then reload with a cache bypass.

<a name="recording-your-first-trace"></a>
## Recording Your First Trace

AiObservability begins listening to supported `Crustum\Ai` events when the plugin is loaded and recording is enabled. You can run an agent exactly as you normally would and the plugin records the operation around it:

```php
$response = (new SupportAgent)->prompt('Summarize the latest customer message.');
```

No observability facade or custom agent base class is required. Open `/ai-observability/traces` after prompting to see one trace for the complete invocation, with its root agent span, its model steps, its tool spans when the agent invoked tools, and instant events for failover, approval, and streaming lifecycle activity.

<a name="confirm-recording-is-enabled"></a>
### Confirm Recording Is Enabled

Local environments record by default because the published configuration follows the application debug flag. In any other environment, you should enable recording explicitly:

```ini
AI_OBSERVABILITY_ENABLED=true
```

You may use `bin/cake ai observability status` to verify the setting together with SDK compatibility, migrations, and the database connection.

<a name="standalone-operations"></a>
### Standalone Operations

Supported embedding, reranking, image, audio, transcription, and classification operations create their own traces. These traces do not require an enclosing agent, so background jobs that embed documents or transcribe uploads remain observable even when no conversational agent is involved. Each standalone trace carries the same timing, usage, cost, and error shape as an agent trace.

<a name="if-the-operation-fails-before-completion"></a>
### If the Operation Fails Before Completion

Terminal agent and tool failures are recorded immediately with their error type and message, so a failed trace tells you exactly where the run stopped. Some failures never dispatch a completion event, for example when a client disconnects mid stream or a process is interrupted before the SDK finishes. A trace affected by such an interruption may remain `running` after the exception. You may use the stale recovery command to mark abandoned operations as cancelled:

```shell
bin/cake ai observability recover-stale
bin/cake ai observability recover-stale --minutes 30 --chunk 500
```

Recovered records are marked `cancelled` rather than `failed`, which preserves the distinction between work the provider reported as failed and work the application never saw complete.

<a name="adding-application-context"></a>
## Adding Application Context

Business context makes traces searchable by the feature, user, or application specific values that initiated an AI operation. You may attach that context around any agent call or standalone operation, and the plugin captures it when the SDK emits the trace start event. Context set this way flows through the same redaction and payload limiting pipeline as every other stored payload, so sensitive tag values are masked before they reach the database.

<a name="scoped-context"></a>
### Scoped Context

You may wrap an operation with `withContext()` on the dependency injection service. The service is shared in the application container, so you can resolve `Crustum\AiObservability\Service\AiObservabilityService` wherever you need it and scope attributes to a single callback:

```php
use Crustum\AiObservability\Service\AiObservabilityService;

$service = $container->get(AiObservabilityService::class);

$response = $service->withContext([
    'feature' => 'ticket-reply',
    'ticket_id' => $ticket->getKey(),
], function () use ($message) {
    return (new SupportAgent)->prompt($message);
});
```

The previous context is restored after the callback runs, including when the callback throws, so scoped attributes never leak into unrelated operations that happen to share the same process.

<a name="direct-helpers"></a>
### Direct Helpers

Context can also be added before an operation with the direct helpers. You may tag an arbitrary key and you may set the feature that populates the indexed trace feature column:

```php
$service->tag('ticket_id', $ticket->getKey());
$service->feature('ticket-reply');
```

Tags apply to the current scoped context. The feature helper is a focused alias that writes the same key the scoped form would write, which keeps one off reads and filtered searches consistent.

<a name="add-context-before-the-trace-starts"></a>
### Add Context Before the Trace Starts

Context is captured when the SDK emits the trace start event, so you should set it before calling the agent or the standalone AI operation. Context added after the trace has started does not retroactively attach to that trace, although it remains available for later traces in the same scope. For queued application jobs, you should use the [trace context middleware](#queue-context-propagation) so the context established before dispatch is restored before the job runs and cleared afterward.

<a name="user-discovery"></a>
## User Discovery

Every trace is attributed to the user who initiated it when an identity is available. Unlike the upstream package, this port has no tenant concept. There is no tenant column, filter, or configuration. User and feature values carry the searchable identity, and everything else lives in the tags payload.

<a name="explicit-context-wins"></a>
### Explicit Context Wins

Values passed through `withContext()` take precedence over anything discovered from the request. When you set a `user` key in scoped context, the plugin normalizes it first. An entity value contributes its primary key as the user id and its table source as the user type. A string or integer value becomes the user id without a type. An array value with `id` and `type` entries maps those entries onto the user id and user type:

```php
$response = $service->withContext([
    'feature' => 'ticket-reply',
    'user' => $user,
], function () use ($message) {
    return (new SupportAgent)->prompt($message);
});
```

This precedence lets background code and administrative actions attribute work to the correct subject even when the HTTP request belongs to someone else.

<a name="request-identity-resolution"></a>
### Request Identity Resolution

When no explicit user context is set, the plugin resolves the acting user from the request identity without depending on any authentication package. It reads the identifier your authentication layer already provides, so it works with whatever identity object your application uses. Integer and string identifiers become the user id directly, array identifiers are encoded so composite identities stay traceable, and entity data contributes its source as the user type. Unknown shapes resolve to nulls so recording never fails because of an unfamiliar identity object.

<a name="consoles-record-no-user"></a>
### Consoles Record No User

Outside HTTP, there is no request identity to discover. Console commands and workers that prompt agents therefore record no user unless the command sets explicit context around the operation:

```php
$response = $service->withContext(['user' => $user->id], function () use ($job) {
    return (new ReportAgent)->prompt($job->payload);
});
```

This keeps scheduled work and manual maintenance runs distinguishable from interactive user traffic in the trace list. You can read the stored user on each trace, on each conversation header, and through the user filters in both lists.

<a name="traces-spans-and-events"></a>
## Traces, Spans, and Events

A trace represents one complete AI workflow. An agent prompt is one trace even when it performs several model requests and tool calls, and a standalone operation such as embedding generation or transcription is likewise one trace. Trace statuses are `running` while the operation is in flight, `successful` when it completes, `failed` when the SDK reports a terminal failure, and `cancelled` when stale recovery marks an abandoned run.

A span is a timed operation within a trace, carrying its own status and timing together with its parent span reference, provider and model metadata, payloads, token usage, estimated cost, and error fields when applicable. An event is an instant occurrence rather than a timed operation, covering provider failover, approval requests and resolutions, and streaming lifecycle milestones. Events may refer to a trace, a span, or both, which lets the dashboard show workflow milestones without storing every streamed token as a database record.

<a name="agent-model-and-tool-spans"></a>
### Agent, Model, and Tool Spans

An agent trace starts when `Crustum\Ai` dispatches its prompting or streaming events. The root span uses the SDK invocation id for both the trace id and the root span id, and it stores the user prompt, so the trace detail can always show what the run was asked to do.

Model spans are created from live step events. Each attempt receives a distinct span id even when the SDK restarts its step numbering, so retries and failover attempts remain visible as separate operations. Usage is taken from the individual step and is never added again from the aggregate agent response, which prevents double counting when a run fans out across several steps. Step requests store the step number rather than a second copy of conversation history, and reasoning text is not recorded.

Tool spans start on tool invocation and complete on the matching completion event using the SDK tool invocation id. MCP tools receive the MCP type while other tools receive the tool type, so the dashboard separates model context protocol tools from local tools. Terminal tool and agent failures close failed spans and traces immediately with their error information attached.

<a name="streaming-and-provider-failover"></a>
### Streaming and Provider Failover

AiObservability aggregates streaming lifecycle data from the completed streamed response instead of creating one record per token. When the response includes the required stream events, the recorded data covers request start, first token time, completion time, time to first token, final text and finish reason, aggregate usage, and any non recoverable stream error.

If the client disconnects before the SDK dispatches a completion event, the trace remains running until stale recovery marks it cancelled:

```shell
bin/cake ai observability recover-stale
```

Provider failover events include the invocation id and are attached to that trace. Failed model attempts remain visible alongside the successful fallback. The plugin records failover information exposed by SDK events and does not infer retries or provider switches that the SDK does not dispatch.

<a name="token-usage-and-costs"></a>
### Token Usage and Costs

AiObservability normalizes provider usage into independent nullable categories for input tokens, output tokens, cached input tokens, cache write input tokens, reasoning tokens, and total tokens. Unavailable values remain null, so a missing measurement is never confused with zero. Inclusive input and output totals have cache subsets subtracted once to store uncached input separately, while reasoning tokens are already included in output and are not added again.

For agent traces, totals are aggregated from model spans only, since agent level usage is not added again and double counting is avoided. For standalone AI operations, totals are aggregated from the spans that report usage. Costs are calculated only when the local pricing catalog contains a matching provider and model with every rate required by the reported usage categories. Unknown, incomplete, invalid, or mixed currency pricing produces null, and unpriced usage is never shown as free usage. See [Pricing Catalog](#pricing-catalog) for a complete example.

<a name="recording-modes"></a>
## Recording Modes

AiObservability supports three persistence modes. You may select the mode with the recording mode configuration value, and the same redaction, limiting, and sampling apply in every mode so stored data looks identical whichever path persists it.

```ini
AI_OBSERVABILITY_RECORDING_MODE=sync
```

<a name="sync-mode"></a>
### Sync Mode

Sync mode persists each normalized event during the AI operation. It is the local default and the simplest mode for development because it needs no queue infrastructure. Database write time is part of the request or job executing the AI operation, and recorder exceptions are caught so a persistence problem does not replace the SDK result.

<a name="after-response-mode"></a>
### After Response Mode

After response mode buffers normalized internal events and persists them after the main response work completes:

```ini
AI_OBSERVABILITY_RECORDING_MODE=after_response
```

Payloads and business context are captured, redacted, and limited before they are buffered, so sensitive values never sit in the buffer in raw form. This mode avoids queue infrastructure while moving persistence out of the critical response path.

<a name="queue-mode"></a>
### Queue Mode

Queue mode dispatches one compressed job containing serialized internal event arrays:

```ini
AI_OBSERVABILITY_RECORDING_MODE=queue
AI_OBSERVABILITY_QUEUE_CONNECTION=default
AI_OBSERVABILITY_QUEUE=observatory
```

Queue mode never queues SDK event objects. You may run a CakePHP Queue worker for the configured queue to persist the batch. Malformed serialized events are ignored safely while persistence failures are retried. If a compressed batch still exceeds the configured payload ceiling, the pipeline persists it locally instead, which preserves ordering and avoids silently losing a large trace.

When queue mode records nothing, you should confirm a worker consumes the configured connection and queue. You may temporarily switch to sync mode with debug logging enabled to separate dispatch problems from persistence problems:

```ini
AI_OBSERVABILITY_RECORDING_MODE=sync
AI_OBSERVABILITY_DEBUG=true
```

<a name="event-adapters"></a>
## Event Adapters

The plugin consumes `Crustum\Ai` SDK events through a registry of adapters, where each adapter translates one family of SDK events into normalized internal events. The default registry mirrors the operation kinds the dashboard renders, so every recorded span has a matching presentation. When the installed SDK version changes what it emits, the status command reports the detected SDK version together with the active adapter, which tells you whether the running combination is one the plugin understands.

You may register an additional adapter when you need to observe an event family that the defaults do not cover. Registration accepts an adapter class name or an adapter instance:

```php
$service->registerEventAdapter(MyEventAdapter::class);
```

The adapter class must implement the `AiSdkEventAdapter` contract and return normalized internal events rather than SDK event objects, so custom adapters participate in the same redaction, limiting, sampling, and persistence path as built in ones. Unknown events are ignored safely, and a class that does not implement the contract is rejected.

<a name="sampling-traces"></a>
## Sampling Traces

Sampling controls how many traces are stored. You may configure the deterministic rate together with promotion rules for failures and slow traces:

```ini
AI_OBSERVABILITY_SAMPLE_RATE=1.0
AI_OBSERVABILITY_ALWAYS_RECORD_FAILURES=true
AI_OBSERVABILITY_ALWAYS_RECORD_SLOW_TRACES_MS=10000
AI_OBSERVABILITY_MAX_BUFFERED_EVENTS=100
```

A rate of `1.0` records every trace, while `0.1` deterministically records approximately ten percent and `0.0` records none unless a promotion rule applies. The decision is made once from the trace id, and every child span and event follows the same decision so sampled traces stay complete.

<a name="failure-and-slow-trace-promotion"></a>
### Failure and Slow Trace Promotion

When an unsampled trace may be promoted, AiObservability temporarily buffers its already redacted and size limited internal events. The trace is persisted when it finishes as failed or cancelled and recording of failures is enabled, or when its duration reaches the slow trace threshold. If both promotion rules are disabled, unsampled events are discarded without buffering. The promotion buffer is bounded by `sampling.max_buffered_events`, so a trace that reaches the limit is recorded after its buffered events are flushed and memory stays bounded.

<a name="incomplete-traces"></a>
### Incomplete Traces

Promotion is evaluated when a trace finishes, so an interrupted unsampled trace that never receives a completion event cannot be promoted. Interrupted sampled traces remain recoverable through the stale recovery command, while interrupted unsampled traces simply expire from the buffer.

<a name="capture-controls"></a>
## Capture Controls

Capture controls are configured in `config/ai_observability.php`. You may disable any payload category your application does not need, and disabled categories are removed before persistence so they never reach the database:

```php
'capture' => [
    'prompts' => true,
    'responses' => true,
    'tool_arguments' => true,
    'tool_results' => true,
    'embeddings' => false,
    'stack_traces' => false,
],
```

<a name="prompts"></a>
### Prompts

When prompt capture is disabled, prompt like request fields used by supported adapters are removed before persistence. The trace still records that an operation ran, with its timing, status, provider, model, and usage, but the stored request no longer contains the prompt text.

<a name="responses"></a>
### Responses

When response capture is disabled, response text is removed while structural metadata such as finish reason and counts may remain. This lets you keep aggregate debugging value while excluding generated content from storage.

<a name="tool-data"></a>
### Tool Data

Disabling tool arguments removes them from tool span requests and from model response tool calls. Disabling tool results removes tool result payloads. You may disable either side independently when only one direction carries sensitive material.

<a name="stack-traces"></a>
### Stack Traces

Stack traces are disabled by default. When enabled, they are still passed through redaction and payload limiting before storage, so exception internals receive the same protections as every other payload.

<a name="embeddings"></a>
### Embeddings

Raw embedding vectors are never stored. The plugin records input metadata, token count, embedding count, and explicitly reports that vectors were not recorded. You should keep `capture.embeddings` disabled, since the reserved control exists to guarantee that vectors stay out of the database.

<a name="redacting-sensitive-data"></a>
### Redacting Sensitive Data

Redaction runs before synchronous, deferred, or queued persistence, so sensitive values are removed before a queue payload leaves the application process. Matching is recursive and case insensitive, and the defaults cover authorization headers, API keys, access and refresh tokens, passwords, cookies, client secrets, and private keys:

```php
'redaction' => [
    'replacement' => '[REDACTED]',
    'keys' => [
        'authorization',
        'api_key',
        'password',
        'customer_secret',
    ],
    'paths' => [],
],
```

Replacing the `keys` array replaces the published defaults, so you should retain every default your application still needs when you add application specific keys.

Paths can target a specific location and use `*` for one wildcard segment:

```php
'paths' => [
    'request.headers.authorization',
    'request.tools.*.arguments.password',
    'response.customer.email',
    'tags.internal_reference',
],
```

Trace metadata, context tags, span requests and responses, event payloads, and error fields all pass through the redaction pipeline before database persistence. You should test your rules with realistic nested payloads before enabling production recording.

<a name="using-a-custom-redactor"></a>
### Using a Custom Redactor

You may register a callback for application specific masking that keys and dot paths cannot express. Register it during application boot, and it runs after the built in rules:

```php
$service->redactUsing(function ($value) {
    if (!is_array($value)) {
        return $value;
    }

    // Apply application-specific masking.
    return $value;
});
```

The callback receives a normalized payload wrapped by its root and should return an array, string, or null. Other return values are ignored and the previous redacted value is retained. Custom redaction still runs before payload limiting and before any deferred or queued persistence.

<a name="limiting-payload-size"></a>
### Limiting Payload Size

Each normalized payload is bounded by the configured byte ceiling, checked after redaction:

```php
'payloads' => [
    'max_bytes' => 100_000,
],
```

Oversized content is replaced with a truncation marker carrying the original byte count, and the discarded content is intentionally unrecoverable. The limit applies per payload rather than per trace, so lowering it reduces database growth and dashboard rendering work while raising it preserves more debugging detail. When payloads look unexpectedly truncated, this ceiling is the first setting to inspect alongside capture switches and redaction rules.

<a name="pricing-catalog"></a>
## Pricing Catalog

AiObservability never downloads provider pricing. You may define estimates in `config/ai_observability.php` as amounts per one million tokens with a three character currency, and the catalog version and effective date are stored in span pricing metadata so every displayed amount stays traceable to the table that produced it:

```php
'pricing' => [
    '_meta' => [
        'version' => 'internal-2026-07',
        'effective_date' => '2026-07-01',
    ],
    'provider-name' => [
        'model-name' => [
            'input_per_million' => 10,
            'output_per_million' => 30,
            'cached_input_per_million' => 1,
            'cache_write_input_per_million' => 12.5,
            'currency' => 'USD',
        ],
    ],
],
```

Provider and model keys must match the normalized values stored on the span. Input usage is required, and output usage with its rate is required for operations where output tokens apply, while input only operations such as embeddings can still be estimated. Cached read and cache write rates are required only when their corresponding usage is greater than zero. Negative or contradictory usage, invalid rates, or incomplete entries produce no estimate, and every displayed amount is an estimate rather than a billed figure. When costs show as unknown, the pricing entry is the cause, since unpriced usage is never treated as free and mixed currencies aggregate to null rather than a combined total.

<a name="peak-windows"></a>
### Peak Windows

Optional peak windows apply alternate rates during provider peak hours with fallback to the base rates. Without a peak section, base rates always apply. Days use ISO 8601 numbers where 1 is Monday through 7 is Sunday, and windows with end before start span midnight:

```php
// Inside a model entry...
'peak' => [
    'timezone' => 'UTC',
    'windows' => [
        ['days' => [1, 2, 3, 4, 5], 'start' => '01:00', 'end' => '04:00'],
    ],
    'peak_input_per_million' => 20,
    'peak_output_per_million' => 60,
],
```

When usage falls inside a configured window, the peak rates apply with fallback to the base rates for any peak rate you did not set. The matched tier is recorded in span pricing metadata.

<a name="dashboard"></a>
## Dashboard

You may visit the configured dashboard path to inspect recorded activity. The default path is `ai-observability`, and you may change it through the `AiObservability.ui.path` configuration value:

```text
/ai-observability
```

The root route redirects to the overview. Traces are available at `/ai-observability/traces`, conversations at `/ai-observability/conversations`, and the JSON API under `/ai-observability/api` serving the same data the single page application renders.

<a name="overview"></a>
### Overview

The overview summarizes traces recorded since the start of the current day in the application timezone. It displays the trace count and failure rate, the total token usage, and the estimated cost when all priced traces use one currency. It also shows average and P95 trace duration, top agents, top provider and model combinations, top tools and MCP tools, and recent failed traces.

Token and cost cards remain unavailable when the underlying values cannot be calculated safely. Mixed currencies produce a null aggregate instead of an incorrect combined amount, and unpriced usage is excluded rather than treated as free. The overview is intended for orientation, so you may use the trace list and the trace detail timeline for payload level debugging.

<a name="traces"></a>
### Traces

The trace list is the main debugging view. It displays the status, agent, provider and model, tool count, token usage, estimated cost, duration, user, and feature context for every stored trace. You may open any row to inspect the full run.

The trace explorer supports free text search across trace identifiers and names, agent classes, providers and models, feature and user values, conversation ids, span names and error messages, and stored request and response payload text. Search escapes database wildcard characters before querying, so literal percent and underscore characters in your input do not widen the match.

Filters cover status, provider, model, agent class, span type, feature, user id, conversation id, error presence, tool call presence, minimum duration, and start and end dates, with choices derived from stored data. You may combine the conversation id filter with any other filter when you need every trace that belongs to one chat. Results are ordered by newest start time and paginated. Search may inspect JSON payload columns, so on a large production dataset you may combine sampling, retention, and selective capture to keep those queries practical.

<a name="trace-detail"></a>
### Trace Detail

The trace detail view combines the trace summary and business context with the parent child span timeline. For each operation it shows the provider, model, usage, and duration, together with request and response payloads, tool arguments and results, metadata and error information, and streaming, approval, and failover events. Spans are ordered by recorded sequence, so a tool calling run reads naturally from the agent through each model step and tool call. Selecting a span reveals its timing, payloads, usage and cost, metadata, and error information when present, and failed operations remain visible alongside successful ones so you can see where the workflow stopped.

Stored payloads are redacted and size limited before persistence, then passed through the same protections again before the API returns them, so the detail view never exposes more than the stored record allows. Masked values stay visibly marked with the configured replacement, and oversized payloads show truncation markers instead of content that was intentionally never retained. When the trace carries a conversation id, the view links back to the owning conversation.

<a name="conversations"></a>
### Conversations

The conversations view groups traces into user chats by conversation id and presents every chat as a single inspectable unit. The adapter reads the current conversation at trace start and the response conversation id at finish, so new dialogs gain their id at finish time while continued dialogs carry it from the start. The recorder writes the resolved value into the trace column and backfills it where the start arrived without one, which keeps multi turn histories together even when the first turn began before the store assigned an id.

The conversation list shows one row per chat with its status, turn count, token usage, estimated cost, owning user, and last activity time. The list supports search across prompts, responses, and conversation ids, with the same provider, model, agent, feature, user, and date filters as the trace list scoped to conversation members. You may use this view to follow a multi turn dialogue from the first prompt through the latest reply, and you may use the trace list when you need per span timing, usage, and cost.

<a name="conversation-detail"></a>
### Conversation Detail

The conversation detail route renders one chat as a chronological timeline of turns. Each turn corresponds to one trace and shows its status, provider and model, token usage, duration, and relative start time, with a link that opens the underlying trace when you need span level internals. Turns appear oldest first so the exchange reads naturally from top to bottom.

Each turn shows the full user prompt as plain text without truncation, followed by the assistant reply rendered from Markdown. When prompt or response capture is disabled, the affected side explains that nothing was recorded instead of rendering an empty bubble. Step and finish reason chips, tool calls with their arguments, and tool results with JSON parsing appear alongside the messages. The header summarizes the whole chat with its turn count, aggregate tokens, estimated cost, owning user, status, and last activity, and a friendly not found message appears when the requested conversation does not exist.

<a name="dashboard-themes"></a>
### Dashboard Themes

The dashboard offers light, dark, and system themes through a switcher at the bottom of the sidebar, above the recording status, so it stays reachable from every screen. You may choose light for a fixed light appearance, dark for a fixed dark appearance, or system to follow the operating system preference reported by the browser. Your choice is remembered between visits and applied before the application paints, so the dashboard never flashes the wrong theme on load.

<a name="sidebar-and-report-views"></a>
### Sidebar and Report Views

The sidebar organizes navigation into an observe group and a reports group so routine debugging and focused triage stay one click apart. The observe group links the overview, conversations, and traces screens, while the reports group links filtered trace views for failures, tool calls, and slow traces. Each report link opens the trace list with a preset view that applies the matching filters, which means reports share the same search, pagination, and detail drill down as the unfiltered list.

<a name="dashboard-api"></a>
### Dashboard API

The JSON API under `/ai-observability/api` serves the same envelopes that the single page application renders, so you may build custom views or external monitors on top of it. Every list response carries a data array with pagination metadata, while every detail response carries the full record with its nested turns, spans, or events. Stored payloads pass through redaction and size limiting again before the API returns them, so API consumers never receive more than the dashboard itself would render.

The trace list endpoint accepts search text with the same filters the trace list screen offers, plus page, per page, and a filter options flag. Invalid booleans and inverted date ranges return validation errors instead of empty results. The trace detail endpoint returns the trace with its spans in sequence order and its lifecycle events bounded by the dashboard safety limits. The conversation endpoints mirror this shape for chats and their turns, and the overview endpoint returns the day scoped aggregates with no filters. Unknown trace or conversation ids return a not found status that the frontend renders as a dedicated empty state.

<a name="authorizing-the-dashboard"></a>
## Authorizing the Dashboard

Dashboard and API routes always pass through the plugin authorization middleware. The host application owns authentication through its own `Application::middleware()` queue, which already runs before these routes, and the plugin contributes only the final authorization check inside that scope.

<a name="authentication"></a>
### Authentication

Authentication lives entirely in the host application. You should add your authentication middleware (for example, `AuthenticationMiddleware` from `cakephp/authentication`) to your `Application::middleware()` queue as usual, and it protects the dashboard and API paths with no plugin configuration needed since the plugin never registers host authentication itself.

You should ensure authentication is in place whenever the dashboard is reachable beyond a local machine, since the plugin does not ship an opinionated login flow.

<a name="authorization-callback"></a>
### Authorization Callback

You may additionally guard access with an authorization callback on the dependency injection service. You may register the callback during application boot, and it receives the incoming server request and returns whether the request may view observability data:

```php
use Crustum\AiObservability\Service\AiObservabilityService;
use Psr\Http\Message\ServerRequestInterface;

$service = $container->get(AiObservabilityService::class);

$service->authorizeUsing(function (ServerRequestInterface $request): bool {
    // Return true when the request may view observability data...
    return true;
});
```

Without a custom callback the middleware allows all authenticated requests, so in debug mode the dashboard is effectively local only through your own routing. You should never expose the dashboard without host authentication in an environment that records sensitive payloads, and the status command reports the active authorization mode so you can confirm the guard before sharing a URL.

<a name="queue-context-propagation"></a>
## Queue Context Propagation

You may use `PropagateAiTraceContextMiddleware` on application jobs that perform AI work and need context established before dispatch. The plugin registers a queue data mutator on boot, so every dispatched job payload automatically carries the current context snapshot under `TraceContext::CONTEXT_KEY`. The middleware reads that snapshot from the queue message and restores it before the job runs, then restores the previous worker scope afterward, so queued work inherits the feature, user, and tags active at dispatch time without leaking them into later jobs on the same worker:

```php
use Cake\Queue\Job\Message;
use Crustum\AiObservability\Queue\Middleware\PropagateAiTraceContextMiddleware;
use Crustum\Queue\Job\MiddlewareJob;

final class SummarizeTicketJob extends MiddlewareJob
{
    public function middleware(Message $message): array
    {
        // Null resolves the shared container context on the worker.
        return [new PropagateAiTraceContextMiddleware()];
    }

    protected function doExecute(Message $message): ?string
    {
        // TraceContext here already carries the dispatch-time snapshot...
        return null;
    }
}
```

The middleware is a Crustum Queue middleware (`Crustum\Queue\Contract\MiddlewareInterface`), so the host queue must run a processor with the middleware pipeline, such as `MiddlewareProcessor`:

```php
'Queue' => ['default' => [
    'processor' => \Crustum\Queue\Processor\MiddlewareProcessor::class,
]],
```

The same pipeline runs in sync dispatch mode (`CrustumQueue.sync`), which is how you may test propagation without a worker: dispatch the job in a test and assert the recorded trace carries the dispatch-time feature and tags.

Context values are normalized, redacted, and size limited before they enter the queue payload, and values that cannot be serialized are omitted while trace and parent span correlation are preserved. This middleware propagates application trace context into a queued job, which is separate from queue recording mode that controls how AiObservability itself persists captured events. You should always add the middleware to jobs that need propagation, since selecting queue recording mode does not add it to application jobs automatically.

<a name="long-running-processes"></a>
### Long-Running Processes

For queue workers and other long running processes, you should keep context inside `withContext()` around the work rather than setting global context once at boot, and you should tag close to the AI operation the values describe. Direct tag calls apply to the current scope, so a value set during worker boot would leak across unrelated jobs. You should run stale recovery for operations that can end without an SDK completion event, since interrupted streams and killed processes otherwise linger in the running state.

<a name="nested-ai-operations"></a>
### Nested AI Operations

When a new AI trace starts while another trace is active, the context manager preserves the parent snapshot and restores it when the child finishes, so later events keep correlating correctly. The child trace stores propagated metadata referencing its parent, while each operation remains its own database trace rather than being rewritten into one. You may wrap the outer workflow in `withContext()` so user, feature, and custom tags are available to every nested operation:

```php
$response = $service->withContext(['feature' => 'nested-review'], function () {
    $summary = (new TriageAgent)->prompt($message);
    $grade = (new GradingAgent)->prompt($summary);

    return $grade;
});
```

<a name="configuration-reference"></a>
## Configuration Reference

The published `config/ai_observability.php` file is the source of truth for plugin configuration. Keys are read as `Configure::read('AiObservability.*')`, and the published file documents every available option with comments, so you should consult it when you need the full list. Environment variables override the published defaults for the most commonly changed values.

General settings control whether recording is enabled, whether diagnostic logging is on, which persistence mode is used, and under which path the dashboard is served. Queue settings control where persistence jobs are dispatched and how large a compressed batch may grow before local fallback. Capture settings control which payload categories reach the database. Payload and redaction settings bound the stored size per payload and define the replacement text, the sensitive keys, and the dot paths used for masking. Sampling settings bound the stored volume while keeping failures and slow traces visible through promotion. Maintenance settings control how long data lives and when abandoned runs are recovered. Pricing settings carry the catalog version and the per model rates that cost calculation reads. Dashboard, interface, and asset settings bound API responses, set the served dashboard path, and locate the served frontend bundle.

The commonly used environment variables are:

```ini
AI_OBSERVABILITY_ENABLED=true
AI_OBSERVABILITY_DEBUG=false
AI_OBSERVABILITY_PATH=ai-observability
AI_OBSERVABILITY_RECORDING_MODE=sync
AI_OBSERVABILITY_QUEUE_CONNECTION=
AI_OBSERVABILITY_QUEUE=observatory
AI_OBSERVABILITY_SAMPLE_RATE=1.0
AI_OBSERVABILITY_RETENTION_DAYS=14
AI_OBSERVABILITY_STALE_AFTER_MINUTES=15
```

<a name="console-commands"></a>
## Console Commands

The plugin registers its commands under the `ai observability` namespace. You may run the status command to verify enablement, installation, SDK compatibility, adapter, database status, recording mode, queue, retention, recovery, dashboard path, and authorization:

```shell
bin/cake ai observability status
```

You may delete expired traces with the prune command. Days may be zero or greater and chunk must be greater than zero, and the command deletes in bounded transactions so large retentions do not hold long locks:

```shell
bin/cake ai observability prune
bin/cake ai observability prune --days 30 --chunk 500
```

You may delete all observability traces with the clear command, which removes child records first. Confirmation is required unless force is provided, so routine invocations stay safe while disposable environments and intentional automation can still wipe cleanly:

```shell
bin/cake ai observability clear
bin/cake ai observability clear --force --chunk 500
```

You may mark running traces and spans older than the threshold as cancelled with the recover stale command. Minutes and chunk must be greater than zero, and recovered records are marked cancelled rather than failed to preserve the reason the run never completed:

```shell
bin/cake ai observability recover-stale
bin/cake ai observability recover-stale --minutes 30 --chunk 500
```

<a name="retention-and-recovery-scheduling"></a>
### Retention and Recovery Scheduling

Pruning and stale recovery are designed to run unattended on a schedule suited to your data volume. A compact production crontab keeps one pruning pass per day and one recovery pass every quarter hour, so expired traces leave on time and interrupted runs stop lingering in the running state. You may raise the recovery frequency on applications with heavy streaming traffic and lower the pruning chunk size on shared database hosts. The clear command does not belong on a schedule and exists for disposable environments and intentional automation only.

<a name="production-checklist"></a>
## Production Checklist

Recording stays disabled outside local environments unless explicitly enabled, and before enabling it you should verify access, data capture, storage, and operations. Access means host application authentication plus an authorization callback, with unauthorized requests confirmed rejected. Data capture means disabling unneeded payload categories, adding application specific redaction keys and paths, testing redaction against realistic nested payloads, and choosing a payload size fitting your data classification. Storage means considering a dedicated connection, choosing deferred or queued persistence when synchronous write latency is unacceptable, and verifying the worker and queue name for queue mode. Operations means scheduling pruning and stale recovery, watching database growth and queue failures, keeping debug logging off unless diagnosing, and running the status command after deployments and SDK upgrades. Observability failures are isolated from AI execution, but privacy and capacity remain your responsibility.

<a name="troubleshooting"></a>
## Troubleshooting

When no traces appear, you should confirm recording is enabled, the SDK version is supported, migrations exist, and the database connection is reachable, starting from the status command output. You should also confirm the operation used an SDK event family the installed adapter covers, since unknown events are ignored safely. When queue mode records nothing, you should confirm a worker consumes the configured connection and queue, and temporarily switch to sync mode with debug logging to separate dispatch from persistence problems.

When a streaming trace stays running, the SDK likely never dispatched its completion event after an interrupted connection, and stale recovery with a scheduled interval resolves it. When payloads look unexpectedly masked or truncated, you should inspect redaction keys and paths, capture switches, and the payload ceiling, keeping in mind truncation is irreversible by design. When costs show as unknown, the pricing entry is missing, incomplete, or in a conflicting currency, since unpriced usage is never treated as free. When the dashboard returns forbidden responses, authorization needs the host application authentication or callback corrected for that environment. When migration errors appear, you should install through the manifest and run the host migration command without renaming published files, since their ordered prefixes keep parent tables ahead of dependents. You may enable debug logging temporarily to surface adapter, dispatch, and persistence failures, and disable it afterward to avoid unnecessary log volume:

```ini
AI_OBSERVABILITY_DEBUG=true
```

<a name="database-schema"></a>
## Database Schema

AiObservability stores one row per workflow in the traces table, one row per timed operation in the spans table, and one row per instant occurrence in the events table. Span and event foreign keys restrict deletion, so maintenance commands remove children before parents in bounded transactions. The schema runs on SQLite, MySQL, and PostgreSQL, keeping local development and production on the same shape.

<a name="using-a-dedicated-database"></a>
### Using a Dedicated Database

By default the plugin uses the application default database connection. You may isolate observability data by configuring the `AiObservability.connection` name, and every table, query, and maintenance command will use it:

```php
'AiObservability' => [
    'connection' => env('AI_OBSERVABILITY_DB_CONNECTION', null),
],
```

You should configure the connection before running the migrations so the tables land where the plugin expects them.

<a name="sdk-compatibility"></a>
## SDK Compatibility

Event mapping behind version specific adapters isolates the plugin from SDK changes. The status command reports the detected `crustum/ai` version together with the active adapter, so you should check it whenever you upgrade the SDK and never assume a new release is compatible:

```shell
bin/cake ai observability status
```

Unknown events are ignored safely rather than guessed, with debug logging available while diagnosing a change. If a new SDK release exposes events the plugin does not cover, you may register a custom adapter through the dependency injection service, as described in [Event Adapters](#event-adapters).

<a name="upgrading"></a>
## Upgrading

You may update the package through Composer, then re run the manifest install and the application migrations before checking status:

```shell
composer update crustum/ai-observability
bin/cake manifest install --plugin Crustum/AiObservability
bin/cake migrations migrate
bin/cake ai observability status
```

The manifest install never overwrites your customized configuration or duplicates published migrations. You should compare the published configuration with the package defaults when new settings arrive rather than copying files blindly, and you should restart queue workers after deploying so they pick up the new code.
