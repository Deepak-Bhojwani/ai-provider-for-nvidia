# Master Plan — "AI Provider for NVIDIA"

> A WordPress.org-bound provider plugin for the PHP AI Client SDK, modeled 1:1 on
> the official `ai-provider-for-anthropic`, `ai-provider-for-google`, and
> `ai-provider-for-openai` plugins. Free NVIDIA NIM API keys (from
> https://build.nvidia.com) work across many hosted models.
>
> Author: Deepak Bhojwani — https://deepakbhojwani.online
> Plugin site: https://dbplugins.online

---

## 0. The one critical finding (read this first)

The three reference plugins are **not standalone**. They are thin "provider"
adapters for the **PHP AI Client SDK** (`WordPress\AiClient\…`, the
[WordPress/php-ai-client](https://github.com/WordPress/php-ai-client) library,
shipped by the WordPress **AI** plugin / WP 7.0 core). This plugin contains
**no business logic and no vendored SDK** — only the NVIDIA-specific glue,
registered on the `init` hook.

The decisive difference from the OpenAI plugin: **NVIDIA's API is OpenAI
*Chat Completions*-compatible, NOT OpenAI *Responses*-compatible.**

| Provider           | Base URL                          | Text endpoint        | Auth header              | `/models` shape           |
|--------------------|-----------------------------------|----------------------|--------------------------|---------------------------|
| OpenAI plugin      | `api.openai.com/v1`               | `POST /responses`    | `Authorization: Bearer`  | `{data:[{id}]}`           |
| Anthropic plugin   | `api.anthropic.com/v1`            | `POST /messages`     | `x-api-key` + version    | `{data:[{id,display_name}]}` |
| **NVIDIA (this)**  | `integrate.api.nvidia.com/v1`     | `POST /chat/completions` | `Authorization: Bearer` | `{data:[{id}]}`        |

Therefore we **cannot copy `OpenAiTextGenerationModel` verbatim** — it builds
`input` / `instructions` / `output` for the Responses API. The
`NvidiaTextGenerationModel` must build the **Chat Completions** shape
(`messages[]` with `role`+`content`, `max_tokens`, `tools[].function`, response
`choices[].message`, `usage.prompt_tokens/completion_tokens`).

Auth and the `/models` directory copy cleanly from OpenAI (both use Bearer auth
and a `{data:[{id}]}` model list).

**Recommendation:** write the text-generation model from scratch against Chat
Completions (self-contained, no reliance on an SDK base class that may not exist
in the installed version), while copying the Provider, autoload, and Metadata
directory structure from the OpenAI plugin almost 1:1.

---

## 1. Plugin identity & metadata

| Field                | Value                                                        |
|----------------------|--------------------------------------------------------------|
| Plugin Name          | AI Provider for NVIDIA                                        |
| Slug / folder        | `ai-provider-for-nvidia`                                     |
| Text Domain          | `ai-provider-for-nvidia`                                     |
| Namespace            | `WordPress\NvidiaAiProvider`                                  |
| Provider ID          | `nvidia` → API key env var/constant `NVIDIA_API_KEY`         |
| Bootstrap file       | `ai-provider-for-nvidia.php` (match the slug for wp.org)     |
| Author               | Deepak Bhojwani                                              |
| Author URI           | `https://deepakbhojwani.online`                             |
| Plugin URI           | `https://dbplugins.online`                                  |
| License              | GPL-2.0-or-later                                             |
| Requires at least    | 6.9                                                          |
| Tested up to         | 7.0                                                         |
| Requires PHP         | 7.4                                                         |
| Get-API-key URL      | `https://build.nvidia.com`                                  |

**Trademark decision (confirmed):** keep the display name "AI Provider for
NVIDIA" to mirror the official naming pattern, and add a trademark disclaimer in
`readme.txt`:

> "NVIDIA is a trademark of NVIDIA Corporation. This plugin is an independent
> integration and is not affiliated with, endorsed by, or sponsored by NVIDIA
> Corporation."

This is still the most likely point wp.org review may push back on — be ready to
rename (internal slug/namespace can remain `nvidia`) if they require it.

---

## 2. File structure (mirrors the OpenAI/Anthropic layout)

```
ai-provider-for-nvidia/
├── ai-provider-for-nvidia.php          # Bootstrap: autoload + register on init
├── readme.txt                          # wp.org readme (with trademark disclaimer)
├── README.md                           # GitHub-style readme
├── LICENSE                             # GPL-2.0-or-later (copy verbatim)
├── assets/
│   └── images/
│       └── nvidia.svg                  # Provider logo (used if AiClient >= 1.3.0)
└── src/
    ├── autoload.php                    # PSR-4 autoloader, prefix WordPress\NvidiaAiProvider\
    ├── Provider/
    │   └── NvidiaProvider.php          # extends AbstractApiProvider
    ├── Metadata/
    │   └── NvidiaModelMetadataDirectory.php   # extends AbstractOpenAiCompatibleModelMetadataDirectory
    └── Models/
        └── NvidiaTextGenerationModel.php      # extends AbstractApiBasedModel, Chat Completions
```

No `Authentication/` class is needed (NVIDIA uses standard Bearer auth, same as
OpenAI — the SDK's default `ApiKeyRequestAuthentication` handles it). Anthropic
needed one only because of its `x-api-key` / version headers.

---

## 3. File-by-file specification

### 3.1 `ai-provider-for-nvidia.php` (bootstrap)
Copy the Anthropic `plugin.php` 1:1, swapping:
- Header block → values from §1 (Author / Author URI / Plugin URI / Text Domain /
  `@package WordPress\NvidiaAiProvider`).
- `namespace WordPress\NvidiaAiProvider;`
- `use WordPress\NvidiaAiProvider\Provider\NvidiaProvider;`
- `register_provider()` registers `NvidiaProvider::class`, guarded by
  `class_exists(AiClient::class)` and `$registry->hasProvider()`, hooked
  `add_action('init', …, 5)`.

### 3.2 `src/autoload.php`
Copy the OpenAI `src/autoload.php`; change `$prefix = 'WordPress\\NvidiaAiProvider\\';`.

### 3.3 `src/Provider/NvidiaProvider.php`
Copy `OpenAiProvider.php`, change:
- `baseUrl()` → `'https://integrate.api.nvidia.com/v1'`
- `createModel()` → return `NvidiaTextGenerationModel` for `isTextGeneration()`;
  throw `RuntimeException` for unsupported capabilities (drop the image/TTS
  branches for v1).
- `createProviderMetadata()` args:
  `['nvidia', 'NVIDIA', ProviderTypeEnum::cloud(), 'https://build.nvidia.com', RequestAuthenticationMethod::apiKey()]`;
  description (>= 1.2.0):
  `__('Text generation with NVIDIA NIM models (Llama, Nemotron, Mistral, DeepSeek, and more).', 'ai-provider-for-nvidia')`;
  logo (>= 1.3.0): `…/assets/images/nvidia.svg`.
- `createProviderAvailability()` → `ListModelsApiBasedProviderAvailability`
  (unchanged — validates the key by hitting `/models`).
- `createModelMetadataDirectory()` → `new NvidiaModelMetadataDirectory()`.

### 3.4 `src/Metadata/NvidiaModelMetadataDirectory.php`
Structurally identical to `OpenAiModelMetadataDirectory.php` (extends
`AbstractOpenAiCompatibleModelMetadataDirectory`, `createRequest()` via
`NvidiaProvider::url($path)`, `parseResponseToModelMetadataList()` reads
`{data:[{id}]}`). NVIDIA-specific changes:
- **Capabilities are not returned by `/models`** → hard-code like the others.
  Treat essentially all chat models as `textGeneration` + `chatHistory`.
- **Options (base set):** systemInstruction, maxTokens, temperature, topP,
  stopSequences, presencePenalty, frequencyPenalty, outputMimeType
  `['text/plain','application/json']`, functionDeclarations, customOptions.
  (NVIDIA Chat Completions supports JSON mode + tool calling on most models;
  no `top_k`, no native web-search tool → omit `webSearch`.)
- **Modalities:** default text-in / text-out. Detect **vision** models (id
  contains `vision`, `-vl`, `llava`, `phi-3.5-vision`, `llama-3.2-*-vision`) →
  add image input modality combos like the Anthropic directory does.
- **`modelSortCallback()`:** rewrite for NVIDIA's namespaced IDs
  (`vendor/model`). Suggested preference order: `nvidia/*` (Nemotron) →
  `meta/llama-*` → `mistralai/*` → `deepseek-ai/*` → `qwen/*` → others; prefer
  higher version numbers and `-instruct` variants; alphabetical fallback. (This
  only controls display ordering, not gating.)

### 3.5 `src/Models/NvidiaTextGenerationModel.php` — the real work
`class NvidiaTextGenerationModel extends AbstractApiBasedModel implements TextGenerationModelInterface`.
Model on `OpenAiTextGenerationModel.php` but **convert Responses → Chat Completions**:

- `generateTextResult()`: `POST NvidiaProvider::url('chat/completions')`,
  `Content-Type: application/json`, body from `prepareGenerateTextParams()`, auth
  via `getRequestAuthentication()` (default Bearer),
  `ResponseUtil::throwIfNotSuccessful()`, then parse.
- `prepareGenerateTextParams()` builds Chat Completions params:
  - `model` = `$this->metadata()->getId()`
  - `messages` = `prepareMessagesParam($prompt)` → each `{role, content}`; system
    instruction becomes a leading `{role:'system', content:…}` message (Chat
    Completions has no separate `instructions` field).
  - `max_tokens`, `temperature`, `top_p`, `stop`, `presence_penalty`,
    `frequency_penalty` from config (only when non-null).
  - JSON schema output →
    `response_format: {type:'json_schema', json_schema:{name, schema, strict:true}}`
    (NVIDIA supports OpenAI-style `response_format`; for models that only support
    `{type:'json_object'}`, document the `customOptions` fallback).
  - `tools` = `[{type:'function', function:{name, description, parameters}}]`;
    `tool_choice` if applicable.
  - Merge `customOptions` with the same conflict check the references use.
- `prepareMessagesParam()` / `getMessagePartData()` map MessageParts to Chat
  Completions:
  - text → string content, or `{type:'text', text}` in the content array for
    multimodal.
  - image file → `{type:'image_url', image_url:{url: <dataUri|remoteUrl>}}`.
  - function call (assistant) →
    `tool_calls:[{id, type:'function', function:{name, arguments: json}}]`.
  - function response → `{role:'tool', tool_call_id, content: json}`.
  - roles: model→`assistant`, user→`user`, plus `system` / `tool`.
- `parseResponseToGenerativeAiResult()`: read `choices[0].message` (`content`,
  `tool_calls`), map `finish_reason` (`stop`→stop, `length`→length,
  `tool_calls`→toolCalls, `content_filter`→contentFilter) to `FinishReasonEnum`;
  `usage` → `TokenUsage(prompt_tokens, completion_tokens, total_tokens)`; build
  `Candidate` / `Message` / `MessagePart`; stash leftover response keys as
  `$additionalData`. Reuse the reference error handling
  (`ResponseException::fromMissingData/fromInvalidData`).

### 3.6 `assets/images/nvidia.svg`
NVIDIA logo as a single-color SVG. ⚠️ Trademark caution — see §7.

### 3.7 `readme.txt` (wp.org)
Copy the OpenAI `readme.txt` structure. Changes: title "AI Provider for NVIDIA";
`Contributors:` your wp.org username; `Tags: ai, nvidia, llama, nemotron, connector`;
get-key FAQ → `https://build.nvidia.com`; configure via `NVIDIA_API_KEY` env
var/constant; **Stable tag 1.0.0**; include the trademark disclaimer from §1.
(Author/site links live in the main PHP header, not readme.txt — wp.org derives
the author from Contributors.)

### 3.8 `README.md` + `LICENSE`
Copy the Anthropic `README.md`, swap names, env var `NVIDIA_API_KEY`, provider
`'nvidia'`, models line (Llama / Nemotron / Mistral / DeepSeek / Qwen), and link
`https://dbplugins.online`. `LICENSE` copied verbatim.

---

## 4. Configuration & usage contract
- API key resolved by the SDK from constant/env `NVIDIA_API_KEY` (convention:
  provider id upper-cased + `_API_KEY`, matching `OPENAI_API_KEY` /
  `ANTHROPIC_API_KEY`).
- Usage: `AiClient::prompt('…')->usingProvider('nvidia')->generateTextResult();`

---

## 5. Build / phase order
1. Scaffold folder + copy `autoload.php`, `LICENSE`, bootstrap, `Provider`,
   `Metadata` (mechanical edits).
2. Write `NvidiaTextGenerationModel` (Chat Completions) — the only non-trivial file.
3. Add `readme.txt`, `README.md`, `nvidia.svg`.
4. Local test against a live `NVIDIA_API_KEY`: provider appears, models list, a
   `meta/llama-3.1-8b-instruct` text generation, a JSON-schema generation, a
   tool/function call, and a vision-model image input.
5. Lint to WP standards (PHPCS `WordPress` ruleset + `declare(strict_types=1)`,
   PHP 7.4 compat, PHPStan type annotations like the references).
6. Package & submit to wp.org (SVN), and list the same zip on dbplugins.online.

## 6. Verification checklist
- Activates with no SDK present → silently no-ops (the `class_exists` guard).
- `hasProvider` guard prevents double registration.
- `/models` 401 with a bad key surfaces as "unavailable" via
  `ListModelsApiBasedProviderAvailability`.
- Token usage, finish reasons, function calling, and JSON output all parse from
  the **Chat Completions** shape.

## 7. Risks / things to confirm before coding
1. **SDK base class for chat completions** — verify the installed php-ai-client
   version: if it exposes an `AbstractOpenAiCompatibleTextGenerationModel`
   (chat-completions), extend it to cut ~70% of §3.5. If not, the from-scratch
   version in §3.5 stands. (The SDK is not vendored locally; it is provided by
   the WordPress **AI** plugin at runtime.)
2. **NVIDIA `response_format` / `tool_choice` per-model support** varies across
   hosted models; default to omitting unsupported fields and document
   `customOptions`.
3. **Trademark / wp.org guidelines** — name kept as "AI Provider for NVIDIA"
   with disclaimer (§1). This and bundling the NVIDIA logo SVG are the single
   most likely blockers for wp.org approval; be ready to rename if required.

---

## 8. Reference files (in this repo)
- `ai-provider-for-openai/` — closest structural template (Bearer auth,
  `{data:[{id}]}` models). Copy Provider / autoload / Metadata from here.
- `ai-provider-for-anthropic/` — template for bootstrap `plugin.php`, README.md,
  the optional custom auth pattern, and vision/modality mapping in the metadata
  directory.
- `ai-provider-for-google/` — additional reference for image-generation models
  (not needed for NVIDIA v1).


## 9. Build Production Fully Ready Plugin
- `db-ai-field-generator/` — You can check this plugin also in this nvidia provider is used. just for your knowledge information.

---

# PART B — Production-readiness & WordPress.org approval (added)

> Part A (§0–§9) describes *what* to build. Part B describes everything required
> to make it **pass WordPress.org review** and ship as a **production-grade**
> plugin. Sections marked **[BLOCKER]** are common, concrete rejection reasons —
> do not submit without them.

## 10. NVIDIA API — verified specifics (from the working `db-ai-field-generator` provider)

These are confirmed against the live integration in
`db-ai-field-generator/includes/class-provider-nvidia.php`, not assumptions:

- **Endpoint:** `https://integrate.api.nvidia.com/v1/chat/completions`
  (and `…/v1/models` for the directory).
- **Auth:** `Authorization: Bearer nvapi-…` — **NVIDIA keys are prefixed `nvapi-`.**
  Also send `Accept: application/json`.
- **Default model suggestion** (for docs / examples, not hard-coded gating):
  `nvidia/llama-3.1-nemotron-ultra-253b-v1` (flagship, best JSON quality) or a
  fast default like `nvidia/llama-3.1-nemotron-nano-8b-v1`.
- **`stream: false`** — the SDK path is non-streaming; always send it explicitly.
- **Error-body shapes differ from OpenAI:** errors may arrive as
  `body.detail` (a string) **or** `body.error.message`. Parsing must handle both.
- **HTTP status → user-meaningful mapping** (mirror this in any error surfaced via
  `ResponseException`; the SDK's `ResponseUtil::throwIfNotSuccessful()` covers the
  throw, but document these so messages are actionable):

  | Status | Meaning | Guidance to surface |
  |--------|---------|---------------------|
  | 401 | Invalid key | "Check your NVIDIA key — it must start with `nvapi-`." |
  | 402 | Free credits exhausted | "Add billing at build.nvidia.com or switch model." |
  | 404 | Model not found | Name the model; tell user to pick another. |
  | 422 | Request format rejected by model | Some models reject `response_format`/tools — try another. |
  | 429 | Rate limited (~40 req/min/model on free tier) | "Wait and retry, or switch model for a fresh allocation." |
  | 500 / 503 | Temporarily unavailable | "Retry shortly or pick another model." |

- **Reasoning models:** Nemotron "reasoning"/"thinking" variants may return
  reasoning either inline as `<think>…</think>` in `content` or in a separate
  `message.reasoning_content` field. Map reasoning to the SDK's **thought channel**
  (`MessagePartChannelEnum::thought()`) when present, and strip `<think>` blocks
  from the user-visible text. Mirrors how the Anthropic model handles `thinking`.
- **Rate limits / retries:** do **not** build a retry loop in the provider (the SDK
  owns transport). Just map 429 clearly.

## 11. WordPress.org Plugin Guidelines — compliance checklist  **[BLOCKER]**

Run every line before submitting. Most are satisfied by the thin-adapter design,
but the highlighted ones are easy to miss:

- [ ] **GPL-compatible license** declared in header *and* `readme.txt` (GPL-2.0-or-later). ✓ by design.
- [ ] **No "phoning home" without disclosure** → see §12 (the API call to NVIDIA must be disclosed). **[BLOCKER]**
- [ ] **No remote code execution / no loading executable code from a remote source.** The plugin only sends data and parses JSON — never `eval`s or includes remote code. ✓
- [ ] **No bundled/minified code without source**; no obfuscation. ✓
- [ ] **Unique prefixes**: namespace `WordPress\NvidiaAiProvider`, function `WordPress\NvidiaAiProvider\register_provider`. No global functions, no options, no DB tables, no custom post types → near-zero collision surface. State this explicitly to reviewers.
- [ ] **Direct-access guard** `if (!defined('ABSPATH')) { return; }` in every PHP file that could be web-hit (bootstrap has it; `src/*` are class files but add a guard or rely on autoload-only loading). ✓
- [ ] **`Text Domain` matches the slug** (`ai-provider-for-nvidia`) and **all** user-facing strings are wrapped in `__()/esc_html__()` with that domain. ✓
- [ ] **`Requires at least` / `Requires PHP` / `Tested up to`** present in both header and readme; `Stable tag` matches the version. ✓
- [ ] **`Tested up to` is a real, current WP version** at submission time.
- [ ] **Trademark**: name + disclaimer per §1; logo caution per §21. **[REVIEW RISK]**
- [ ] **Does something / declares dependency clearly**: a provider plugin alone "does nothing" until the AI Client + a key exist. Disclose the dependency prominently in `readme.txt` *and* add the admin notice in §15 so reviewers see intended behavior. **[REVIEW RISK]**
- [ ] **No PHP notices/warnings/deprecations** on activate or run (test with `WP_DEBUG=true`).
- [ ] **Sanitize/escape**: no form input is handled here, but the provider *description* and any echoed string must use `esc_html__()`. API responses are never echoed to the page by this plugin (the consuming app renders them), but never trust/`eval` them.
- [ ] **No tracking, analytics, or external assets** loaded from your servers. The plugin must not call `dbplugins.online` at runtime.
- [ ] **readme.txt validates** at https://wordpress.org/plugins/developers/readme-validator/.
- [ ] **Run the official "Plugin Check (PCP)" plugin** and resolve all errors/warnings (§17). This is now the de-facto pre-review gate.

## 12. MANDATORY third-party service disclosure (readme.txt)  **[BLOCKER]**

wp.org **requires** any plugin that transmits data to an external service to
disclose it, with links to the service's Terms and Privacy Policy. Add this block
to `readme.txt` (verified pattern — `db-ai-field-generator` does the same):

```
== External services ==

This plugin connects to the NVIDIA NIM API to provide AI text generation. It is
required for the plugin's core functionality and only runs when you (or a plugin
using the PHP AI Client) trigger an AI request.

- What it does: sends your prompt text, model selection, and generation
  parameters to NVIDIA's inference API and receives the generated text.
- When: only when an AI request is made via the PHP AI Client using the
  `nvidia` provider. No data is sent on page load or in the background.
- Data sent: the prompt/messages you provide, the chosen model ID, and your
  NVIDIA API key (as an Authorization header) for authentication.
- Service: NVIDIA NIM — endpoint `integrate.api.nvidia.com`
  - Terms of Service: https://www.nvidia.com/en-us/about-nvidia/terms-of-service/
  - Privacy Policy: https://www.nvidia.com/en-us/about-nvidia/privacy-policy/

NVIDIA is a trademark of NVIDIA Corporation. This plugin is an independent
integration and is not affiliated with, endorsed by, or sponsored by NVIDIA
Corporation.
```

## 13. Security & privacy

- **API key handling:** the key comes from the `NVIDIA_API_KEY` constant/env via
  the SDK — the plugin never stores it in the DB and must **never log it** (not in
  `error_log`, not in `$additionalData`). When echoing errors, strip auth headers.
- **No SSRF surface:** the base URL is hard-coded; the plugin does not let users
  set arbitrary endpoints.
- **TLS:** rely on the SDK/`wp_remote_*` defaults (verify peer). Never disable
  `sslverify`.
- **No user input handled** → no nonces/capabilities needed here (there is no admin
  form). If §15's admin notice is added, it only *reads* state — still no input.
- **`uninstall.php`:** **not needed** — the plugin creates no options, transients,
  tables, or cron events. State this explicitly in review notes ("clean by design").

## 14. Internationalization (i18n)

- Text domain `ai-provider-for-nvidia`, matching the slug → wp.org auto-loads
  translations; `load_plugin_textdomain()` is **not required** for hosted plugins
  (WP ≥ 4.6) but is harmless if added.
- Wrap every human-readable string (provider description, the §15 admin notice) in
  `__()` / `esc_html__()`. Keep strings free of HTML where possible; use
  placeholders + `printf` with translator comments (`/* translators: %s: ... */`)
  exactly like `db-ai-field-generator` does.
- Generate `languages/ai-provider-for-nvidia.pot` (via `wp i18n make-pot`) and ship
  it in the package.

## 15. Graceful dependency handling (recommended — addresses "plugin does nothing")

The official providers silently `return` when the AI Client is absent. That risks a
reviewer marking the plugin as doing nothing on activation. Recommended UX:

- On `admin_notices`, if `class_exists(AiClient::class)` is false, show a dismissible
  notice: *"AI Provider for NVIDIA requires the PHP AI Client (bundled with WordPress
  7.0 or the WordPress AI plugin). Install/activate it to enable the NVIDIA
  provider."* — translatable, `esc_html__`, capability-gated to `manage_options`.
- Keep the silent `return` in `register_provider()`; the notice is purely
  informational and adds no hard dependency.
- Do **not** fatal-error or `wp_die()` — degrade gracefully.

## 16. PHP 7.4 compatibility constraints  **[BLOCKER for "Requires PHP: 7.4"]**

The plugin must parse and run on PHP 7.4. Forbidden (PHP 8.0+) constructs:

- ❌ Constructor property promotion, ❌ `match` expressions, ❌ named arguments,
  ❌ union types in signatures (`int|string`), ❌ `enum` keyword, ❌ nullsafe `?->`,
  ❌ first-class callable syntax, ❌ trailing-comma in params (OK in 7.4 actually),
  ❌ `str_contains/str_starts_with` are **8.0** — but the reference plugins use them,
  which means the **SDK polyfills them** or they rely on WP's compat. ⚠️ **Verify**:
  WordPress core ships `str_contains`/`str_starts_with` polyfills since WP 5.9, so on
  a real WP site they exist. Safe to use *inside WordPress*; if shipping as a pure
  Composer package too, add `symfony/polyfill-php80` (the references depend on the WP
  runtime). Decision: rely on WP polyfills (matches the official plugins).
- ✅ Typed properties (`private string $x`) are 7.4 — fine.
- ✅ `declare(strict_types=1)` in every file — fine and required for consistency.
- **Test on PHP 7.4** in CI (see §17) with `PHPCompatibilityWP`.

## 17. Dev tooling, coding standards & Plugin Check

Add a dev setup so the code provably meets WPCS (the references are WPCS-clean):

- **`composer.json`** (dev-only; also makes it installable as a Composer package
  like the official ones): `require-dev` →
  `squizlabs/php_codesniffer`, `wp-coding-standards/wpcs`,
  `phpcompatibility/phpcompatibility-wp`, `phpstan/phpstan`,
  `szepeviktor/phpstan-wordpress`. Add a PSR-4 `autoload` mapping
  `"WordPress\\NvidiaAiProvider\\": "src/"`.
- **`phpcs.xml.dist`** → ruleset `WordPress` + `WordPress-Extra`, set
  `testVersion 7.4-` for `PHPCompatibilityWP`, set the text-domain and prefix sniffs
  to `ai-provider-for-nvidia` / `WordPress\NvidiaAiProvider`.
- **`phpstan.neon.dist`** → level 8 (the references carry rich `@phpstan-type`
  annotations — match that), bootstrap the SDK stubs.
- **Plugin Check**: install the official `plugin-check` plugin and run it against the
  built zip; resolve all **Errors** and address **Warnings**. This catches readme,
  i18n, escaping, and forbidden-function issues before a human review.
- **`.gitignore`** / **`.distignore`**: exclude `vendor/`, `node_modules/`, tests,
  `composer.*`, `phpcs.xml.dist`, `phpstan.*`, `MASTER-PLAN.md`, and dev files from
  the **distributed zip / SVN trunk** (ship only runtime files + readme + assets).

## 18. Testing strategy

- **Unit tests (PHPUnit)** with a mocked HTTP transporter — no live calls:
  - `prepareGenerateTextParams()` builds the correct Chat Completions body
    (messages/roles, system message injection, `max_tokens`, `response_format`,
    `tools`, `customOptions` conflict throw).
  - `parseResponseToGenerativeAiResult()` correctly maps a sample
    `choices[].message` (text, `tool_calls`, `reasoning_content`/`<think>`),
    `finish_reason` → `FinishReasonEnum`, and `usage` → `TokenUsage`.
  - Metadata directory: `parseResponseToModelMetadataList()` maps `{data:[{id}]}`,
    flags vision models, and `modelSortCallback()` orders as specified.
  - Error mapping: 401/402/404/422/429/500 produce the right exception/message.
- **Fixtures**: capture 2–3 real NVIDIA responses (text, tool call, reasoning) as
  JSON fixtures; never commit a real API key.
- **Manual live smoke test** (one-time, with a real `nvapi-` key): provider appears
  in the registry, `/models` lists, a `nemotron` text generation returns, a
  JSON-schema generation validates, a tool call round-trips, and a vision model
  accepts an image. (This was §5.4 — keep it.)
- **CI matrix**: PHP 7.4 + 8.0–8.3, run `phpcs`, `phpstan`, `phpunit`.

## 19. WordPress.org listing assets & SVN repository layout

These live in the **SVN `assets/` directory at repo root — NOT inside the plugin
zip** (mirrors how `security-headers-csp-hsts/.wordpress-org/` stages them locally):

- `assets/icon-128x128.png` and `icon-256x256.png` (or `icon.svg`).
- `assets/banner-772x250.png` and `banner-1544x500.png`.
- `assets/screenshot-1.png …` matching the `== Screenshots ==` readme section.
- ⚠️ Reuse of the **NVIDIA logo/brand colors** in icon/banner is the trademark risk
  (§21) — prefer a neutral, original mark over NVIDIA's eye logo.

**SVN layout** after approval:
```
/trunk/      ← current dev (runtime files only; mirror of the shipped plugin)
/tags/1.0.0/ ← frozen release; Stable tag in readme points here
/assets/     ← icon/banner/screenshots (listing only, not shipped to users)
```

## 20. Release & versioning process

1. Bump `Version` (header) **and** `Stable tag` (readme) together; keep them equal.
2. Update `== Changelog ==` and (for major notes) `== Upgrade Notice ==`.
3. Run `phpcs`, `phpstan`, `phpunit`, Plugin Check, readme validator — all green.
4. Build a clean zip honoring `.distignore` (no dev files / no `MASTER-PLAN.md`).
5. `svn cp trunk tags/1.0.0`, commit trunk + tag + assets.
6. Tag the same commit on GitHub (the official plugins reference PR numbers in the
   changelog — keep that convention if you mirror to GitHub).
7. List the identical zip on dbplugins.online (the plugin must be byte-identical to
   the wp.org copy — no premium-only code injected into the free wp.org build).

## 21. Updated risk register

1. **Trademark (name + logo)** — name kept with disclaimer (§1, §12). **Highest
   approval risk.** Mitigate: neutral original icon/banner (§19), disclaimer present,
   be ready to rename display title (slug/namespace can stay `nvidia`).
2. **"Plugin does nothing" perception** — mitigate with the §15 admin notice and a
   prominent dependency line in readme.
3. **External-service disclosure missing** — mitigated by §12 (do not skip).
4. **SDK chat-completions base class availability** — verify installed php-ai-client
   version; extend `AbstractOpenAiCompatibleTextGenerationModel` if present, else use
   the from-scratch model (§3.5 / §7.1).
5. **NVIDIA `/models` completeness** — if `/v1/models` omits some NIM models, the
   directory will under-list. Mitigate: document that any valid model ID still works
   via `customOptions`/direct model selection, or maintain a small curated fallback
   list merged with the API result.
6. **Per-model feature variance (422)** — `response_format`/`tools` unsupported on
   some models; map 422 clearly and document `customOptions` (§10).
7. **PHP 7.4 + `str_contains` polyfill** — relies on WP core polyfills; verify if
   ever used as a standalone Composer package (§16).

## 22. Definition of Done (production-ready + submittable)

- [ ] All §2 files implemented; `NvidiaTextGenerationModel` uses Chat Completions.
- [ ] Provider registers on `init`, no-ops gracefully without the SDK (+ §15 notice).
- [ ] `readme.txt` complete **with §12 external-services block** + trademark
      disclaimer; passes the readme validator.
- [ ] Third-party service, dependency, and "no data stored" all disclosed.
- [ ] `phpcs` (WordPress + PHPCompatibility 7.4-), `phpstan` level 8, `phpunit`
      all green; **Plugin Check** reports no errors.
- [ ] No PHP notices with `WP_DEBUG=true`; tested on PHP 7.4 and 8.x.
- [ ] Live smoke test passes against a real `nvapi-` key (text + JSON + tools + vision).
- [ ] Listing assets (icon/banner/screenshots) ready and trademark-safe.
- [ ] Clean dist zip (no dev files / `MASTER-PLAN.md`); SVN trunk/tags/assets staged.