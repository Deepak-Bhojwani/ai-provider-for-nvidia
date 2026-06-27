# AI Provider for NVIDIA

A NVIDIA NIM provider for the [PHP AI Client](https://github.com/WordPress/php-ai-client) SDK. Works as both a Composer package and a WordPress plugin.

NVIDIA NIM offers free API credits and a single key that works across 100+ hosted models (Llama, Nemotron, Mistral, DeepSeek, Qwen, and more).

## Requirements

- PHP 7.4 or higher
- When using with WordPress, requires WordPress 7.0 or higher
    - If using an older WordPress release, the [wordpress/php-ai-client](https://github.com/WordPress/php-ai-client) package must be installed
- A free NVIDIA NIM API key (get one at [build.nvidia.com](https://build.nvidia.com))

## Installation

### As a Composer Package

```bash
composer require dbplugins/ai-provider-for-nvidia
```

### As a WordPress Plugin

1. Download the plugin files
2. Upload to `/wp-content/plugins/ai-provider-for-nvidia/`
3. Ensure the PHP AI Client plugin is installed and activated
4. Activate the plugin through the WordPress admin

## Usage

### With WordPress

The provider automatically registers itself with the PHP AI Client on the `init` hook. Simply ensure both plugins are active and configure your API key:

```php
// Set your NVIDIA API key (or use the NVIDIA_API_KEY environment variable)
putenv('NVIDIA_API_KEY=nvapi-your-api-key');

// Use the provider
$result = AiClient::prompt('Hello, world!')
    ->usingProvider('nvidia')
    ->generateTextResult();
```

### As a Standalone Package

```php
use WordPress\AiClient\AiClient;
use WordPress\NvidiaAiProvider\Provider\NvidiaProvider;

// Register the provider
$registry = AiClient::defaultRegistry();
$registry->registerProvider(NvidiaProvider::class);

// Set your API key
putenv('NVIDIA_API_KEY=nvapi-your-api-key');

// Generate text
$result = AiClient::prompt('Explain quantum computing')
    ->usingProvider('nvidia')
    ->generateTextResult();

echo $result->toText();
```

## Supported Models

The provider exposes a curated set of NVIDIA NIM models that are verified to be available for inference:

- **Text generation** — chat models (Llama, Nemotron, Mistral, Qwen, GPT-OSS, Gemma, and more), with image input on vision-capable models. The curated list is intersected with NVIDIA's live `/v1/models` catalog at runtime, so models NVIDIA removes disappear automatically.
- **Image generation** — NVIDIA-hosted FLUX models (FLUX.1 [dev], FLUX.1 [schnell], FLUX.2 Klein), served via NVIDIA's GenAI endpoint.

> **Note on text models:** NVIDIA's `/v1/models` endpoint returns the entire public catalog regardless of API key, but only a subset is actually provisioned for inference on any given account (the rest return `404`). The curated allowlist guarantees every chat model you select is callable.
>
> **Note on image models:** Image generation uses NVIDIA's separate GenAI endpoint (`ai.api.nvidia.com/v1/genai`), which is not OpenAI-compatible. Only the FLUX models that are callable on a free NVIDIA key are exposed; other catalog image models (e.g. Stable Diffusion, Qwen-Image) are Partner-Endpoint only and not available on free keys.

See the [NVIDIA model catalog](https://build.nvidia.com/models) for the full published list.

## Configuration

The provider uses the `NVIDIA_API_KEY` environment variable for authentication. You can set this in your environment or via PHP:

```php
putenv('NVIDIA_API_KEY=nvapi-your-api-key');
```

## Trademark

NVIDIA is a trademark of NVIDIA Corporation. This plugin is an independent integration and is not affiliated with, endorsed by, or sponsored by NVIDIA Corporation.

Learn more at [dbplugins.online](https://dbplugins.online).

## License

GPL-2.0-or-later
