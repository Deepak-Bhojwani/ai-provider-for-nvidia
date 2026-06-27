# Testing Guide — AI Providers in WordPress (Google & NVIDIA)

A complete, hands-on guide to **using and testing** the AI provider connectors in a real
WordPress site: how to configure them, how to generate **text and images**, and how to
verify **every capability** (text, image, vision, JSON, function calling) for both the
**Google** connector and our **NVIDIA** connector.

> This file is documentation only. It is excluded from the distributed plugin zip.

---

## 0. How it fits together (1-minute mental model)

Three layers cooperate:

1. **PHP AI Client SDK** — the engine (`WordPress\AiClient`).
   - **WordPress 7.0+**: bundled in core (`wp-includes/php-ai-client`). Nothing to install.
   - **WordPress 6.9**: provided by the **AI** plugin or the `wordpress/php-ai-client` package.
2. **AI plugin** ("AI" by wordpressdotorg) — the **no-code UI** (`Settings → Connectors`) and the
   editor features (image generation, alt text, titles, summaries, etc.).
3. **Connector plugin** — *AI Provider for Google* / *AI Provider for NVIDIA*. Registers one
   provider. **No UI of its own.**

**You always need:** the SDK + at least one connector + an **API key**.
**For the no-code experience you also need:** the **AI** plugin.

---

## 1. Prerequisites

- A WordPress site (this guide assumes your Local site at `dbplugins`).
- WordPress **7.0+** recommended (SDK in core). Confirm in **Tools → Site Health → Info → WordPress**.
- Plugins active:
  - **AI** (for no-code testing)
  - **AI Provider for Google**
  - **AI Provider for NVIDIA** (ours)
- API keys:
  - **Google** — create at <https://aistudio.google.com/app/api-keys>
  - **NVIDIA** — create a free key at <https://build.nvidia.com> (starts with `nvapi-`, free credits)

### Confirm the SDK is present (optional)
Open **Tools → Plugin File Editor** or check on disk:
`wp-includes/php-ai-client/` should exist (WP 7.0). If it does, the engine is ready.

---

## 2. Configure the connectors

You can configure keys **two ways**. Use Method A for no-code testing, Method B for code/CLI testing.
(Either method works; you can do both.)

### Method A — Connectors UI (no code)
1. WordPress admin → **Settings → Connectors**.
2. Find **Google** → paste your Google key → **Save**.
3. Find **NVIDIA** → paste your `nvapi-…` key → **Save**.
4. Each row should show as **available** (the connector validates the key by listing models).

### Method B — Constants in `wp-config.php` (for code / WP-CLI tests)
Edit your site's `wp-config.php` (in Local: site → right-click → *Open site shell* shows the path,
or it's in `app/public/wp-config.php`). Add **above** the line
`/* That's all, stop editing! */`:

```php
define( 'GOOGLE_API_KEY', 'your-google-api-key' );
define( 'NVIDIA_API_KEY', 'nvapi-your-nvidia-key' );
```

The SDK reads the key from an environment variable **or** a PHP constant named
`<PROVIDER>_API_KEY` (`GOOGLE_API_KEY`, `NVIDIA_API_KEY`). Save the file.

---

## 3. No-code testing (via the AI plugin)

With the **AI** plugin active and a connector configured, test the built-in features. If you have
**both** Google and NVIDIA configured, the AI plugin will use an available one; to test a specific
provider, you can temporarily configure only that one.

| # | Feature | Where | How to test | Pass criteria |
|---|---------|-------|-------------|---------------|
| 1 | **Title generation** | Post editor | Open a draft → use the AI "Generate titles" action | Title suggestions appear |
| 2 | **Excerpt** | Post editor → Excerpt panel | Click AI generate | An excerpt is filled in |
| 3 | **Summarize / Resize** | Select a paragraph block | Use AI "Summarize"/"Rephrase"/"Shorten" | Block text is rewritten |
| 4 | **Alt text (vision)** | Media Library → an image | Use "Generate alt text" | A descriptive alt text appears |
| 5 | **Image generation** | Editor or Media Library → "Image Generation and Editing" | Type a prompt → Generate | An image is created and insertable |
| 6 | **Comment moderation** | Comments | Enable the experiment, add a test comment | Toxicity/sentiment result recorded |

> Tip: the AI plugin has an **AI Request Logging** screen — use it to see which provider/model handled
> each request and any errors.

---

## 4. Code/CLI testing (full capability coverage)

This is the most thorough way to test **each** capability per provider. Requires **Method B** keys
(constants in `wp-config.php`). Two options: **WP-CLI** (fastest) or the **drop-in admin page** (§5).

### 4.1 Using WP-CLI (recommended)

In **Local**: right-click your site → **Open site shell** (WP-CLI is available there).
Create the test scripts below, then run each with `wp eval-file <file>`.

Run from the site root (where `wp-config.php` lives).

#### Health check — is each provider configured?
`test-health.php`:
```php
<?php
use WordPress\AiClient\AiClient;
foreach ( array( 'google', 'nvidia' ) as $p ) {
    echo $p . ': ' . ( AiClient::isConfigured( $p ) ? 'CONFIGURED ✓' : 'NOT configured ✗' ) . PHP_EOL;
}
```
Run: `wp eval-file test-health.php`

#### Text generation
`test-text.php`:
```php
<?php
use WordPress\AiClient\AiClient;

$provider = $args[0] ?? 'nvidia';                 // pass: wp eval-file test-text.php nvidia
$model    = $args[1] ?? '';                        // optional model id

$builder = AiClient::prompt( 'Write one friendly sentence introducing WordPress.' )
    ->usingProvider( $provider );

if ( $model ) {
    $builder = $builder->usingModelPreference( $model );
}

echo "Provider: {$provider}" . PHP_EOL;
echo $builder->generateText() . PHP_EOL;
```
Run:
```
wp eval-file test-text.php google gemini-2.5-flash
wp eval-file test-text.php nvidia meta/llama-3.1-8b-instruct
wp eval-file test-text.php nvidia nvidia/llama-3.1-nemotron-70b-instruct
```

#### Image generation
`test-image.php`:
```php
<?php
use WordPress\AiClient\AiClient;

$provider = $args[0] ?? 'nvidia';
$model    = $args[1] ?? '';

$builder = AiClient::prompt( 'A serene mountain lake at sunset, photorealistic' )
    ->usingProvider( $provider );

if ( $model ) {
    $builder = $builder->usingModelPreference( $model );
}

$file = $builder->generateImage(); // returns a File DTO

$bytes = $file->isRemote()
    ? file_get_contents( $file->getUrl() )
    : base64_decode( (string) $file->getBase64Data() );

$path = WP_CONTENT_DIR . '/uploads/ai-test-' . $provider . '.png';
file_put_contents( $path, $bytes );
echo 'Saved image: ' . $path . PHP_EOL;
```
Run:
```
wp eval-file test-image.php google
wp eval-file test-image.php nvidia
```
Then open the file from `wp-content/uploads/`.

> Google image: uses **Imagen / Gemini image** models (e.g. `imagen-3.0-generate-002`).
> NVIDIA image: uses the NVIDIA image model(s) exposed on the inference endpoint. If NVIDIA returns
> "model not found", that account/region currently exposes no image model on the integrate endpoint —
> this is expected and not a plugin bug (text still works).

#### Vision (image input → text)
`test-vision.php`:
```php
<?php
use WordPress\AiClient\AiClient;

$provider = $args[0] ?? 'nvidia';
$model    = $args[1] ?? ( 'nvidia' === $provider ? 'meta/llama-3.2-90b-vision-instruct' : 'gemini-2.5-flash' );
$imageUrl = 'https://upload.wikimedia.org/wikipedia/commons/thumb/3/3a/Cat03.jpg/320px-Cat03.jpg';

$text = AiClient::prompt()
    ->withText( 'Describe this image in one sentence.' )
    ->withFile( $imageUrl )
    ->usingProvider( $provider )
    ->usingModelPreference( $model )
    ->generateText();

echo $text . PHP_EOL;
```
Run:
```
wp eval-file test-vision.php nvidia
wp eval-file test-vision.php google
```

#### JSON / structured output
`test-json.php`:
```php
<?php
use WordPress\AiClient\AiClient;

$provider = $args[0] ?? 'nvidia';

$json = AiClient::prompt( 'Give 3 blog title ideas about gardening.' )
    ->usingProvider( $provider )
    ->asJsonResponse( array(
        'type'       => 'object',
        'properties' => array(
            'titles' => array(
                'type'  => 'array',
                'items' => array( 'type' => 'string' ),
            ),
        ),
        'required'   => array( 'titles' ),
    ) )
    ->generateText();

echo $json . PHP_EOL;
print_r( json_decode( $json, true ) );
```
Run: `wp eval-file test-json.php nvidia` / `wp eval-file test-json.php google`

#### Function calling (advanced)
`test-tools.php`:
```php
<?php
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Tools\DTO\FunctionDeclaration;

$provider = $args[0] ?? 'nvidia';

$weather = new FunctionDeclaration(
    'get_weather',
    'Get the current weather for a city.',
    array(
        'type'       => 'object',
        'properties' => array( 'city' => array( 'type' => 'string' ) ),
        'required'   => array( 'city' ),
    )
);

$result = AiClient::prompt( 'What is the weather in Paris? Use the tool.' )
    ->usingProvider( $provider )
    ->usingFunctionDeclarations( $weather )
    ->generateTextResult();

// Inspect candidates for a function call request.
foreach ( $result->getCandidates() as $candidate ) {
    foreach ( $candidate->getMessage()->getParts() as $part ) {
        if ( $part->getType()->isFunctionCall() ) {
            $call = $part->getFunctionCall();
            echo 'Model requested tool: ' . $call->getName() . PHP_EOL;
            echo 'Arguments: ' . wp_json_encode( $call->getArgs() ) . PHP_EOL;
        }
    }
}
echo 'Finish reason: ' . $result->getCandidates()[0]->getFinishReason()->value . PHP_EOL;
```
Run: `wp eval-file test-tools.php nvidia`

### 4.2 Cleanup
Delete the `test-*.php` files when done.

---

## 5. Alternative: drop-in admin test page (no WP-CLI)

If you prefer clicking buttons, save the file below as
`wp-content/mu-plugins/ai-provider-tester.php` (create the `mu-plugins` folder if needed). It adds
**Tools → AI Provider Tester**. Requires Method B keys (or the Connectors UI). **Remove the file when
finished** — it is a test tool, not for production.

```php
<?php
/**
 * Plugin Name: AI Provider Tester (temporary)
 * Description: Manual test harness for AI provider connectors. Delete after testing.
 */

use WordPress\AiClient\AiClient;

add_action( 'admin_menu', function () {
    add_management_page(
        'AI Provider Tester',
        'AI Provider Tester',
        'manage_options',
        'ai-provider-tester',
        'aipt_render_page'
    );
} );

function aipt_render_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    if ( ! class_exists( AiClient::class ) ) {
        echo '<div class="wrap"><h1>AI Provider Tester</h1><p>The PHP AI Client SDK is not available. Use WordPress 7.0 or install the AI plugin.</p></div>';
        return;
    }

    $provider = isset( $_GET['provider'] ) ? sanitize_text_field( wp_unslash( $_GET['provider'] ) ) : 'nvidia';
    $test     = isset( $_GET['test'] ) ? sanitize_text_field( wp_unslash( $_GET['test'] ) ) : '';
    $nonce_ok = isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'aipt' );

    echo '<div class="wrap"><h1>AI Provider Tester</h1>';

    foreach ( array( 'google', 'nvidia' ) as $p ) {
        $ok = AiClient::isConfigured( $p );
        printf( '<p><strong>%s:</strong> %s</p>', esc_html( $p ), $ok ? 'configured ✓' : 'not configured ✗' );
    }

    $base = admin_url( 'tools.php?page=ai-provider-tester' );
    foreach ( array( 'nvidia', 'google' ) as $p ) {
        echo '<h2>' . esc_html( ucfirst( $p ) ) . '</h2><p>';
        foreach ( array( 'text', 'json', 'vision', 'image' ) as $t ) {
            $url = wp_nonce_url( add_query_arg( array( 'provider' => $p, 'test' => $t ), $base ), 'aipt' );
            printf( '<a class="button" href="%s">Run %s</a> ', esc_url( $url ), esc_html( $t ) );
        }
        echo '</p>';
    }

    if ( $test && $nonce_ok ) {
        echo '<hr><h2>Result: ' . esc_html( $provider . ' / ' . $test ) . '</h2>';
        echo '<pre style="white-space:pre-wrap;background:#fff;border:1px solid #ccd0d4;padding:12px;">';
        try {
            echo esc_html( aipt_run( $provider, $test ) );
        } catch ( \Throwable $e ) {
            echo 'ERROR: ' . esc_html( $e->getMessage() );
        }
        echo '</pre>';
    }

    echo '</div>';
}

function aipt_run( string $provider, string $test ): string {
    switch ( $test ) {
        case 'text':
            return AiClient::prompt( 'Write one friendly sentence about WordPress.' )
                ->usingProvider( $provider )->generateText();

        case 'json':
            return AiClient::prompt( 'Give 3 gardening blog titles.' )
                ->usingProvider( $provider )
                ->asJsonResponse( array(
                    'type'       => 'object',
                    'properties' => array( 'titles' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ) ),
                    'required'   => array( 'titles' ),
                ) )->generateText();

        case 'vision':
            $model = 'nvidia' === $provider ? 'meta/llama-3.2-90b-vision-instruct' : 'gemini-2.5-flash';
            return AiClient::prompt()
                ->withText( 'Describe this image in one sentence.' )
                ->withFile( 'https://upload.wikimedia.org/wikipedia/commons/thumb/3/3a/Cat03.jpg/320px-Cat03.jpg' )
                ->usingProvider( $provider )->usingModelPreference( $model )->generateText();

        case 'image':
            $file  = AiClient::prompt( 'A red apple on a wooden table, photorealistic' )
                ->usingProvider( $provider )->generateImage();
            $bytes = $file->isRemote() ? file_get_contents( $file->getUrl() ) : base64_decode( (string) $file->getBase64Data() );
            $path  = WP_CONTENT_DIR . '/uploads/aipt-' . $provider . '.png';
            file_put_contents( $path, $bytes );
            return 'Saved image to: ' . $path . ' (open it from wp-content/uploads/)';
    }
    return 'Unknown test.';
}
```

Open **Tools → AI Provider Tester**, then click each "Run …" button per provider.

---

## 6. What to expect per provider (capability matrix)

| Capability | Google | NVIDIA (ours) |
|---|:--:|:--:|
| Text generation | ✅ Gemini | ✅ Llama / Nemotron / Mistral / DeepSeek / … |
| Image generation | ✅ Imagen / Gemini image | ✅ NVIDIA image model(s) exposed on the endpoint |
| Vision (image input) | ✅ | ✅ vision models (e.g. `llama-3.2-*-vision`) |
| JSON / structured output | ✅ | ✅ |
| Function calling (tools) | ✅ | ✅ |
| Reasoning ("thinking") | (model-dependent) | ✅ (Nemotron reasoning) |

**Suggested models to test:**
- Google text: `gemini-2.5-flash`; image: `imagen-3.0-generate-002`.
- NVIDIA text: `meta/llama-3.1-8b-instruct`, `nvidia/llama-3.1-nemotron-70b-instruct`,
  `nvidia/nemotron-3-super-120b-a12b`; vision: `meta/llama-3.2-90b-vision-instruct`.

> Model IDs are discovered dynamically from each provider; the exact list depends on your
> account/region. The Connectors screen and `isConfigured()` confirm connectivity.

---

## 7. Troubleshooting

| Symptom | Likely cause | Fix |
|---|---|---|
| Connector shows "not configured" / unavailable | Missing/invalid key, or SDK absent | Re-check the key; NVIDIA keys must start with `nvapi-`; ensure WP 7.0 or the AI plugin |
| `401` error | Invalid API key | Regenerate the key; confirm no extra spaces |
| NVIDIA `402` | Free credits exhausted | Add billing at build.nvidia.com or switch model |
| `404` model not found | That model isn't available to your account/endpoint | Pick another model ID |
| `429` | Rate limited (NVIDIA free ≈ 40 req/min/model) | Wait and retry, or switch model |
| Image test errors on NVIDIA | No image model exposed on the integrate endpoint for your account | Expected; text/vision still work |
| Nothing happens, no features | AI plugin not active | Install/activate the **AI** plugin for the no-code features |

To see exactly what happened, check the AI plugin's **AI Request Logging** screen, or enable
`define( 'WP_DEBUG', true );` and check `wp-content/debug.log`.

---

## 8. Cleanup checklist
- Delete any `test-*.php` scripts.
- Delete `wp-content/mu-plugins/ai-provider-tester.php`.
- Optionally remove the API key constants from `wp-config.php` (or keep them for development).
