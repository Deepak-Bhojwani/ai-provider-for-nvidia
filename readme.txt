=== AI Provider for NVIDIA ===
Contributors: deepakbhojwani
Tags: ai, nvidia, llama, nemotron, connector
Requires at least: 6.9
Tested up to: 7.0
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI Provider for NVIDIA NIM for the PHP AI Client SDK. Free API keys unlock Llama, Nemotron, Mistral, DeepSeek and more.

== Description ==

This plugin adds NVIDIA NIM (NVIDIA Inference Microservices) as a provider for the PHP AI Client SDK. It enables WordPress sites and plugins built on the AI Client to use NVIDIA-hosted models for text and image generation.

NVIDIA NIM offers free API credits on signup, and a single API key works across 100+ hosted models including Llama, Nemotron, Mistral, DeepSeek, Qwen, and more.

**Features:**

* Text generation with NVIDIA-hosted chat models (Llama, Nemotron, Mistral, DeepSeek, Qwen, and more)
* Image generation with NVIDIA-hosted models
* Multimodal image input on vision-capable models
* JSON / structured output support
* Function calling (tool) support
* Reasoning ("thinking") model support
* Automatic provider registration with the PHP AI Client

Available models are dynamically discovered from the NVIDIA NIM API and classified by capability; non-generative models (embeddings, reranking, safety, speech, etc.) are filtered out.

**Requirements:**

* PHP 7.4 or higher
* For WordPress 6.9, the [wordpress/php-ai-client](https://github.com/WordPress/php-ai-client) package must be installed
* For WordPress 7.0 and above, no additional changes are required
* A free NVIDIA NIM API key

This plugin is a provider add-on: on its own it does nothing visible. It only takes effect once the PHP AI Client is available and another plugin (or your code) makes an AI request using the `nvidia` provider.

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/ai-provider-for-nvidia/`, or install through the WordPress plugins screen.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Ensure the PHP AI Client is available (bundled with WordPress 7.0, or via the WordPress AI plugin / the wordpress/php-ai-client package on WordPress 6.9).
4. Configure your NVIDIA API key via the `NVIDIA_API_KEY` environment variable or PHP constant.

== Frequently Asked Questions ==

= How do I get a NVIDIA API key? =

Visit [build.nvidia.com](https://build.nvidia.com), create a free account, and generate an API key. NVIDIA keys start with `nvapi-` and include free inference credits.

= Does this plugin work without the PHP AI Client? =

No. This plugin requires the PHP AI Client. It provides the NVIDIA-specific implementation that the PHP AI Client uses, and registers itself automatically when the client is available.

= Which models are supported? =

Any NVIDIA NIM chat model. The list is fetched dynamically from the NVIDIA API; embedding, reranking, image, and audio models are filtered out as they are not text generation models.

= Is this plugin affiliated with NVIDIA? =

No. NVIDIA is a trademark of NVIDIA Corporation. This plugin is an independent integration and is not affiliated with, endorsed by, or sponsored by NVIDIA Corporation.

== External services ==

This plugin connects to the NVIDIA NIM API to provide AI text generation. It is required for the plugin's core functionality and only runs when you (or a plugin using the PHP AI Client) trigger an AI request.

- What it does: sends your prompt text, model selection, and generation parameters to NVIDIA's inference API and receives the generated text or images.
- When: only when an AI request is made via the PHP AI Client using the `nvidia` provider. No data is sent on page load or in the background.
- Data sent: the prompt/messages you provide, the chosen model ID, and your NVIDIA API key (as an Authorization header) for authentication.
- Service: NVIDIA NIM — endpoint `integrate.api.nvidia.com`
  - Terms of Service: https://www.nvidia.com/en-us/about-nvidia/terms-of-service/
  - Privacy Policy: https://www.nvidia.com/en-us/about-nvidia/privacy-policy/

NVIDIA is a trademark of NVIDIA Corporation. This plugin is an independent integration and is not affiliated with, endorsed by, or sponsored by NVIDIA Corporation.

== Changelog ==

= 1.0.0 =

* Initial release.
* Text generation with NVIDIA NIM chat models via the OpenAI-compatible Chat Completions API.
* Image generation with NVIDIA NIM models via the OpenAI-compatible Images API.
* Dynamic model discovery with capability classification (non-generative models filtered out).
* Image input on vision models, JSON output, function calling, and reasoning support.
