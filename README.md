# Laravel Fast PDF

> Official Laravel bridge for [zentiq-labs/fast-pdf](https://github.com/zentiqlabs/fast-pdf). Adds Blade view rendering, Facade access, and native Laravel HTTP response helpers. Powered by direct headless Chromium IPC. **Zero Node.js. Zero Puppeteer.**

> **Official Package:** Maintained by [Zentiq Labs](https://github.com/zentiqlabs).  
> For security disclosures and support, visit [zentiqlabs.com](https://zentiqlabs.com).

[![Tests](https://github.com/zentiqlabs/laravel-fast-pdf/actions/workflows/tests.yml/badge.svg)](https://github.com/zentiqlabs/laravel-fast-pdf/actions)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/zentiq-labs/laravel-fast-pdf.svg?style=flat-square)](https://packagist.org/packages/zentiq-labs/laravel-fast-pdf)
[![Total Downloads](https://img.shields.io/packagist/dt/zentiq-labs/laravel-fast-pdf.svg?style=flat-square)](https://packagist.org/packages/zentiq-labs/laravel-fast-pdf)
[![License](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE)

## Requirements

| Requirement | Version |
|---|---|
| PHP | `^8.3` |
| Laravel | `^12.0` |
| zentiq-labs/fast-pdf | `^1.2` |
| Chromium / Google Chrome | Any headless-capable build |

## Installation

```bash
composer require zentiq-labs/laravel-fast-pdf
```

The service provider and `FastPdf` facade are auto-discovered via Laravel's package discovery.

### Publish the config

```bash
php artisan vendor:publish --tag=fast-pdf-config
```

This copies `config/fast-pdf.php` into your application's config directory.

## Quick Start

### Via Facade

```php
use ZentiqLabs\FastPdf\Laravel\Facades\FastPdf;

// Render a Blade view and return a download response
return FastPdf::fromView('invoices.pdf', ['invoice' => $invoice])
    ->landscape()
    ->download('invoice-001.pdf');

// Render inline in the browser
return FastPdf::fromHtml($html)->inline('report.pdf');
```

### Via Dependency Injection

```php
use ZentiqLabs\FastPdf\Laravel\FastPdfManager;

class InvoiceController extends Controller
{
    public function __construct(private readonly FastPdfManager $pdf) {}

    public function download(Invoice $invoice): Response
    {
        return $this->pdf
            ->fromView('pdf.invoice', compact('invoice'))
            ->paperSize('a4')
            ->download("invoice-{$invoice->number}.pdf");
    }
}
```

## Configuration

After publishing, edit `config/fast-pdf.php`. Key options:

| Key | Default | Description |
|---|---|---|
| `binary` | *(auto-discovered)* | Absolute path to the Chromium binary |
| `timeout` | `30` | Max seconds per render |
| `paper_size` | `a4` | Default paper size |
| `orientation` | `portrait` | `portrait` or `landscape` |
| `emulate_media` | `print` | CSS media type. Currently always prints with print rules; `screen` has no effect |
| `containerized` | `false` | Set `true` inside Docker/Alpine |
| `allow_local_file_access` | `false` | Reserved, currently has no effect (see Security) |
| `chromium_flags` | `['--disable-dev-shm-usage']` | Extra Chromium CLI flags |

### Environment variables

| Variable | Description |
|---|---|
| `FAST_PDF_BINARY` | Absolute path to the Chromium binary |
| `FAST_PDF_TIMEOUT` | Render timeout in seconds |
| `FAST_PDF_CONTAINERIZED` | `true` when running in Docker |
| `FAST_PDF_ALLOW_LOCAL_FILE_ACCESS` | Reserved, currently has no effect |

## Fluent Builder API

`FastPdfManager` returns a `LaravelPdfBuilder`. All methods are chainable.

| Method | Description |
|---|---|
| `fromView(string $view, array $data = [])` | Render a Blade view as the PDF source |
| `fromHtml(string $html)` | Use a raw HTML string as the source |
| `fromFile(string $path, array $data = [])` | Render a PHP template file as the source |
| `paper(string $format = 'a4', string $orientation = 'portrait')` | Set paper format and orientation in one call |
| `paperSize(PaperSize\|string $size)` | Set paper size |
| `landscape()` | Landscape orientation |
| `portrait()` | Portrait orientation |
| `margins(float $t, float $r, float $b, float $l, string $unit = 'mm')` | Override margins |
| `withTailwind()` | Inject compiled Tailwind CSS before rendering |
| `headerHtml(string $html)` | Repeat an HTML header on every page |
| `footerHtml(string $html)` | Repeat an HTML footer on every page |
| `pageNumbers(string $format = 'Page {page} of {total}')` | Add a centered page number footer |
| `emulateMedia(string $media = 'print')` | CSS media type |
| `output(): string` | Return raw binary PDF bytes |
| `save(string $path): void` | Write to a file path |
| `download(?string $filename = null): Response` | Browser download response |
| `inline(?string $filename = null): Response` | Inline browser response |

## Page Setup

Use `paper()` to set format and orientation together, or chain `paperSize()` + `landscape()` separately.

```php
// Shorthand
FastPdf::fromView('pdf.report', $data)
    ->paper('letter', 'landscape')
    ->margins(15, 15, 15, 15)
    ->download('report.pdf');

// Longhand
FastPdf::fromHtml($html)
    ->paperSize('a4')
    ->portrait()
    ->download();
```

Supported formats: `a0` `a1` `a2` `a3` `a4` `a5` `a6` `letter` `legal` `tabloid` `ledger`.

## Controller Response Helpers

`download()` and `inline()` return an `Illuminate\Http\Response` — no `exit()` is called, so the response goes through Laravel's middleware stack as normal.

```php
use ZentiqLabs\FastPdf\Laravel\Facades\FastPdf;

class InvoiceController extends Controller
{
    public function download(Invoice $invoice): Response
    {
        return FastPdf::fromView('pdf.invoice', compact('invoice'))
            ->paper('a4')
            ->download("invoice-{$invoice->number}.pdf");
    }

    public function preview(Invoice $invoice): Response
    {
        return FastPdf::fromView('pdf.invoice', compact('invoice'))
            ->inline("invoice-{$invoice->number}.pdf");
    }
}
```

Both methods default the filename to `document.pdf` when called without arguments.

## Performance & Process Lifecycle

PDF rendering launches a headless Chromium process directly from PHP via `symfony/process`: no HTTP round-trips, no Node.js runtime, no browser automation layer. PHP writes the HTML to a temporary file, Chromium prints it to a temporary PDF file, and PHP reads the bytes back and deletes both files. The Chromium process is spawned fresh per render and exits when the PDF is written.

**"Sub-second" rendering** applies to warm server environments where Chromium is already resident in the OS page cache and the HTML payload is small-to-medium. Cold starts (first request after a deploy or on a lightly provisioned instance) typically take 1.5–4 seconds. Benchmark on your own hardware before making latency commitments.

### Concurrency and memory

Each Chromium render spawns a dedicated process that holds approximately **150–300 MB of RAM** for the duration of the render. Under concurrent load this adds up quickly.

Recommendations for high-volume workloads:

- **Dispatch PDF generation to a background queue** so HTTP workers are not blocked and memory pressure is contained.
- **Set a queue concurrency limit** (e.g. `--max-jobs=3` on a 1 GB instance) to cap peak Chromium memory.
- **Use `save()` in queue jobs** and deliver the file via a signed URL rather than streaming it from the job process.

```php
// app/Jobs/GenerateInvoicePdf.php
class GenerateInvoicePdf implements ShouldQueue
{
    public function handle(FastPdfManager $pdf): void
    {
        $path = storage_path("invoices/{$this->invoice->number}.pdf");

        $pdf->fromView('pdf.invoice', ['invoice' => $this->invoice])
            ->paper('a4')
            ->save($path);

        // notify user, upload to S3, etc.
    }
}
```

## Headers, Footers, and Page Numbers

```php
return FastPdf::fromView('pdf.invoice', compact('invoice'))
    ->pageNumbers()
    ->download('invoice.pdf');
```

No extra packages, PHP extensions or configuration are needed. Use your own wording with `pageNumbers('{page} / {total}')`, or write the templates yourself:

```php
return FastPdf::fromView('pdf.report', $data)
    ->margins(20, 15, 20, 15)
    ->headerHtml('<div style="font-size:9px;width:100%;text-align:right;padding-right:15mm;">Acme Ltd</div>')
    ->footerHtml('<div style="font-size:9px;width:100%;text-align:center;"><span class="pageNumber"></span></div>')
    ->download('report.pdf');
```

Chromium draws headers and footers inside the page margins, so keep the top and bottom margins at 10 mm or more. Templates need an inline `font-size`, do not load external stylesheets or images, and are not escaped for you. `pageNumbers()` and `footerHtml()` set the same footer, so the last call wins.

## Compiled Tailwind CSS Support

`withTailwind()` injects the **Tailwind CSS standalone CDN script** into the `<head>` before Chromium renders. This is a browser-side JIT build suitable for development and low-volume use.

For production workloads, pre-compile your Tailwind styles via Vite or Laravel Mix and inline or reference the compiled stylesheet directly in your Blade template. This removes the CDN round-trip, avoids JIT overhead during rendering, and produces deterministic output regardless of network conditions.

```blade
{{-- Preferred in production: compiled stylesheet --}}
<link rel="stylesheet" href="{{ asset('build/pdf.css') }}">

{{-- Development shortcut only --}}
{{-- ->withTailwind() --}}
```

## Modern CSS & Asset Support (vs. mPDF / TCPDF)

Legacy PHP PDF generators rely on outdated internal parsing engines that silently omit broken images, crash on modern image formats, or require server-level file permission workarounds.

`laravel-fast-pdf` uses native headless Chromium IPC under the hood, giving you complete feature parity with modern web browsers:

- **Zero Silent Image Failures:** Renders all standard browser assets natively — including remote URLs (`https://...`), relative paths, and Base64 data URIs (`data:image/png;base64,...`).
- **Modern Media Formats:** Built-in support for WebP, AVIF, PNG with alpha transparency, JPEGs, and dynamic inline SVGs.
- **Full CSS3 Layout Capabilities:** Native support for CSS Flexbox, CSS Grid, `object-fit`, `border-radius`, custom web fonts, and dynamic background images.
- **No Server Hacks Required:** Works out of the box without enabling risky `isRemoteEnabled` flags, compiling extra GD/Imagick extensions, or setting raw file path overrides.

## Security & Sandboxing

**Read this section before deploying to production.**

### Sandbox flags and root processes

The `containerized` config option adds `--no-sandbox` and `--disable-setuid-sandbox` to the Chromium command. These flags disable the OS user-namespace sandbox that protects the host from malicious page content.

- **Never set `containerized = true` on bare-metal or VM hosts.** The sandbox must remain active outside of containers.
- **Never run the PHP process or Chromium as `root` inside Docker.** If your Dockerfile does not drop privileges, a compromised render could escape to the host. Use a dedicated low-privilege user:

```dockerfile
RUN addgroup -S pdfuser && adduser -S pdfuser -G pdfuser
USER pdfuser
```

- If your container runtime supports user namespaces (Docker `--userns-remap`, Podman rootless), prefer that over `--no-sandbox` entirely.

### Input sanitisation and SSRF

Chromium renders whatever HTML it receives, including JavaScript, remote image fetches, and CSS `url()` references. If user-supplied content reaches the HTML passed to `fromHtml()` or a Blade template without sanitisation:

- **XSS in PDFs:** Injected `<script>` tags execute inside Chromium's renderer process during the render window.
- **SSRF via image or CSS references:** Chromium will fetch any URL embedded in the HTML, including internal metadata endpoints (`http://169.254.169.254/...`) reachable from your server network.

Mitigations:

- Always escape user-supplied strings in Blade templates with `{{ $value }}` (double-brace encoding). Never use `{!! $value !!}` for untrusted content.
- Chromium's command-line mode cannot block `file://` access, so a rendered document can read any file the Chromium process can read. Run Chromium under a low-privilege account and keep secrets such as `.env` unreadable by it. The `allow_local_file_access` option is reserved and does not change this.
- For user-generated content, sanitise HTML through a server-side allowlist (e.g. [HTML Purifier](http://htmlpurifier.org/)) before passing it to the builder.
- Consider network-level controls (egress firewall, metadata endpoint blocking) on any host running headless Chromium with external user input.

## Testing with FastPdf::fake()

Call `FastPdf::fake()` in your test to prevent Chromium from spawning. The facade is swapped with an in-memory fake that records every call.

```php
use ZentiqLabs\FastPdf\Laravel\Facades\FastPdf;

it('generates and downloads an invoice PDF', function (): void {
    FastPdf::fake();

    $invoice = Invoice::factory()->create();

    $response = $this->get(route('invoices.download', $invoice));

    $response->assertOk()
             ->assertHeader('Content-Type', 'application/pdf');

    FastPdf::assertRendered('pdf.invoice');
});
```

### Available assertions

```php
// Assert a Blade view was rendered (optionally inspect the data passed to it)
FastPdf::assertRendered('pdf.invoice');
FastPdf::assertRendered('pdf.invoice', function (array $data): void {
    expect($data['invoice']->id)->toBe(42);
});

// Assert no renders occurred at all
FastPdf::assertNothingRendered();

// Assert save() was called with a specific path
FastPdf::assertSaved('/var/invoices/001.pdf');
```

## Blade Template Example

```blade
{{-- resources/views/pdf/invoice.blade.php --}}
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
</head>
<body>
    <h1>Invoice #{{ $invoice->number }}</h1>
    <p>Total: ${{ number_format($invoice->total, 2) }}</p>
</body>
</html>
```

```php
return FastPdf::fromView('pdf.invoice', ['invoice' => $invoice])
    ->download("invoice-{$invoice->number}.pdf");
```

## Docker and Alpine Linux

```dockerfile
FROM php:8.3-fpm-alpine
RUN apk add --no-cache chromium
ENV FAST_PDF_BINARY=/usr/bin/chromium-browser
ENV FAST_PDF_CONTAINERIZED=true
```

In `config/fast-pdf.php` or `.env`:

```ini
FAST_PDF_CONTAINERIZED=true
```

### Production image pinning

Alpine's `chromium` package tracks upstream releases and may introduce breaking changes or new CVEs between rebuilds. For stable production deployments, pin your base image and Chromium package version explicitly:

```dockerfile
# Pin the Alpine base image to a specific digest
FROM php:8.3.14-fpm-alpine3.21

# Pin Chromium to a known-good version
RUN apk add --no-cache 'chromium=131.0.6778.204-r0'

ENV FAST_PDF_BINARY=/usr/bin/chromium-browser
ENV FAST_PDF_CONTAINERIZED=true
```

Review and update the pinned version on a regular cadence aligned with your organisation's CVE SLA. Subscribe to [Alpine security advisories](https://security.alpinelinux.org/) and the [Chromium release schedule](https://chromiumdash.appspot.com/schedule) to stay informed of security patches.

## Testing

```bash
composer test
```

With coverage:

```bash
composer test:coverage
```

Static analysis (PHPStan level 9):

```bash
composer check
```

Code style (PSR-12):

```bash
composer cs
```

## Contributing

Contributions, issues, and feature requests are welcome. Please ensure any pull request:

1. Targets the `develop` branch.
2. Ships with corresponding test coverage for all new behaviour.
3. Passes the full CI pipeline (`test`, `check`, `cs`) locally before opening a PR.
4. Follows [Conventional Commits](https://www.conventionalcommits.org/).

## License

The MIT License (MIT). See [LICENSE](LICENSE) for details.

Developed and maintained by [Usman Khan](https://github.com/usmankhan-io) at [Zentiq Labs](https://zentiqlabs.com).
