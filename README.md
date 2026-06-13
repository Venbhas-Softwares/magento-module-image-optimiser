# Venbhas ImageOptimiser — Magento 2 Module

> Automatically generates WebP and AVIF image variants with responsive srcset support. Improves Core Web Vitals by serving modern formats via `<picture>` tags with full srcset + sizes and transparent web server content negotiation for CSS backgrounds.

[![Magento 2.4.x](https://img.shields.io/badge/Magento-2.4.x-orange?logo=magento)](https://devdocs.magento.com/)
[![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%20%7C%208.2%20%7C%208.3%20%7C%208.4-blue?logo=php)](https://www.php.net/)
[![License: OSL-3.0](https://img.shields.io/badge/License-OSL--3.0-blue.svg)](LICENSE)
[![Packagist](https://img.shields.io/packagist/v/venbhas/module-image-optimiser)](https://packagist.org/packages/venbhas/module-image-optimiser)

---

## Features

- **Accepts WebP and AVIF uploads** in every admin image uploader — product gallery, PageBuilder, media gallery, category image, and WYSIWYG
- **Automatically generates** JPEG/PNG fallback + WebP + AVIF variants at multiple responsive widths for every uploaded image
- **Serves modern formats** via `<picture>` tags with full `srcset` + `sizes` on product and CMS images
- **Web server content negotiation** for CSS background images (PageBuilder Row, Banner, Slider, Column) — works with nginx, Apache, and LiteSpeed
- **Async queue processing** via RabbitMQ (falls back to DB queue for installs without RabbitMQ)
- **Admin grid** at Content → Image Optimiser showing queue status, file sizes, savings percentages, and retry actions
- **Bulk CLI** command to process existing media libraries retroactively
- **Configurable generation widths** and quality settings per format

---

## Requirements

| Dependency | Version |
|---|---|
| PHP | 8.1 / 8.2 / 8.3 / 8.4 |
| Magento CE | 2.4.x |
| ext-gd | Required (available in all Magento installs) — WebP generation |
| ext-imagick | Optional — required for AVIF generation; AVIF is silently skipped when absent |
| magento/framework | ^103.0 |
| magento/module-media-storage | ^100.4 |
| magento/module-catalog | ^104.0 |
| magento/module-page-builder | ^1.7 |
| magento/module-media-gallery-ui | ^101.2 |

---

## Installation

### Via Composer (recommended)

```bash
composer require venbhas/module-image-optimiser
bin/magento module:enable Venbhas_ImageOptimiser
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:clean
```

### Manual Installation

1. Copy the module into `app/code/Venbhas/ImageOptimiser/`.
2. Run from your Magento root:

```bash
bin/magento module:enable Venbhas_ImageOptimiser
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:clean
```

---

## Configuration

Navigate to **Stores → Configuration → Venbhas → Image Optimiser**.

| Setting | Default | Description |
|---|---|---|
| Enable Module | Yes | Master on/off switch |
| Generate WebP | Yes | Generate WebP variants (uses PHP GD) |
| Generate AVIF | Yes | Generate AVIF variants (requires ImageMagick; auto-disabled with notice if absent) |
| WebP Quality | 85 | Quality 0–100 |
| AVIF Quality | 60 | Quality 0–100 |
| Enable `<picture>` Tags | Yes | Wrap product and CMS images in `<picture>` with srcset |
| Generation Widths | 240, 480, 768 | Comma-separated pixel widths for responsive variants |
| Sizes per image role | Per-role defaults | Configurable `sizes` attribute value per Magento image role |

---

## Web Server Setup

For CSS background images (PageBuilder content), configure your web server to serve WebP/AVIF variants based on the browser's `Accept` header. The admin panel at **Content → Image Optimiser** shows copyable config snippets for nginx, Apache, and LiteSpeed — it auto-detects your active server and expands the relevant section.

> **CDN/Varnish warning:** Do not enable server-side content negotiation if you serve `pub/media` through Varnish, Fastly, or a CDN unless your cache is configured to vary on the `Accept` header. `<picture>` tags (the default mechanism) are fully cache-safe and require no server configuration.

---

## CLI Commands

### Generate variants for existing images

```bash
bin/magento venbhas:imageoptimiser:generate
```

Scans `pub/media` for JPEG, PNG, WebP, and AVIF files and queues any that are missing variants.

```bash
bin/magento venbhas:imageoptimiser:generate --force
```

Re-queues all images regardless of whether variants already exist.

```bash
bin/magento venbhas:imageoptimiser:generate --path=catalog/product
```

Limit the scan to a specific subdirectory of `pub/media`.

### Remove orphaned variant files

```bash
bin/magento venbhas:imageoptimiser:clean
```

Removes variant files whose source image no longer exists and cleans up orphaned queue rows. Safe to run as a cron job.

---

## Queue Consumer

The module uses an async RabbitMQ queue. On installs without RabbitMQ, Magento automatically falls back to the database queue.

To process the queue via cron (recommended for non-RabbitMQ installs), add the following to `app/etc/env.php`:

```php
'cron_consumers_runner' => [
    'cron_run' => true,
    'consumers' => [
        'venbhas.imageoptimiser.generate',
    ],
],
```

---

## Admin Grid

Navigate to **Content → Image Optimiser** to view:

- All queued images with their processing status (`pending` / `processing` / `done` / `failed`)
- Original file size vs. WebP and AVIF total size with percentage savings
- Failure reasons inline on failed rows
- **Retry** action on individual rows
- **Mass Retry** and **Regenerate All** bulk actions

Failed rows are sorted to the top by default so issues are immediately visible.

---

## Supported Image Formats

| Source Format | JPEG/PNG Fallback | WebP | AVIF |
|---|---|---|---|
| JPEG | GD | GD | ImageMagick (optional) |
| PNG | GD (transparency preserved) | GD | ImageMagick (optional) |
| WebP | GD | GD | ImageMagick (optional) |
| AVIF | ImageMagick | ImageMagick | ImageMagick (optional) |
| SVG | Pass-through | — | — |
| Animated GIF | Pass-through | — | — |

---

## License

This module is open-source software licensed under the [Open Software License 3.0 (OSL-3.0)](LICENSE).

---

## Support

Maintained by [Venbhas Softwares](https://github.com/Venbhas-Softwares).
For bugs or feature requests, please [open an issue](https://github.com/Venbhas-Softwares/magento-module-image-optimiser/issues).
