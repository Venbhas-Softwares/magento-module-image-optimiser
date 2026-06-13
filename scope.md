# Venbhas_ImageOptimiser — Module Scope

> **Marketplace Release — Code Quality Mandate**
> This module is published on the Adobe Commerce / Magento Marketplace. Every file must meet
> Adobe's Technical Review criteria without exception. The following rules are non-negotiable
> and override any convenience shortcut:
>
> - **Service contracts first.** All public APIs are defined as PHP interfaces under `Api/`.
>   Models implement those interfaces. Controllers, plugins, and consumers depend on interfaces,
>   never concrete classes.
> - **Full abstraction.** No `new ClassName()` outside factories. No `ObjectManager::getInstance()`.
>   Every dependency injected through constructor DI.
> - **No access to private/protected members of foreign classes.** Plugins must intercept only
>   `public` methods. Where core uses private state that must change, the correct path is a
>   `preference` on the class **or** a virtualType DI override — never reflection, never
>   `Closure::bind`, never casting to array.
> - **Inheritance only where Magento contracts permit it.** Extend only classes that are marked
>   `@api` or whose extension is the documented extension point (e.g. `AbstractModel`,
>   `AbstractDb`, `AbstractCollection`, `AbstractAction`).
> - **Resource models for all DB writes.** No raw `$connection->query()` outside a ResourceModel.
> - **ACL on every admin action.** Every `Controller\Adminhtml` class declares `const ADMIN_RESOURCE`.
> - **CSRF protection on every POST.** Admin controllers that accept POST implement
>   `Magento\Framework\App\Action\HttpPostActionInterface`.
> - **Input validation at every boundary.** All user-supplied values sanitised before use.
> - **No suppressed errors / silent exceptions.** Failures are logged (errors only) and surfaced
>   to the appropriate layer (queue failure_reason, admin notice, CLI output).
> - **PSR-12 coding style.** `bin/phpcs` must pass with zero violations.
> - **PHPStan level 5+.** `bin/analyse` must pass with zero errors.

## Purpose

Improves Core Web Vitals by:
1. Accepting WebP and AVIF uploads in every admin image uploader
2. Automatically generating **all three format families** (JPEG/PNG fallback + WebP + AVIF) at multiple responsive widths for every uploaded image, regardless of source format
3. Serving modern formats via `<picture>` tags on the frontend with full `srcset` + `sizes` support
4. Ensuring full backward compatibility — every image always has a JPEG/PNG fallback for browsers and email clients that do not support modern formats

Target: Magento 2.4.x CE, default Luma theme. **Adobe Magento Marketplace release.**

---

## Decisions

### D1 — Source Format Support
Any of the four raster formats may be uploaded as a source image. All four trigger the same
generation pipeline. SVG and animated GIF pass through untouched.

| Source format | Fallback variant | WebP variant | AVIF variant |
|---|---|---|---|
| JPEG | `.jpg` via GD | `.webp` via GD | `.avif` via Imagick (if available) |
| PNG | `.png` via GD (preserves transparency) | `.webp` via GD | `.avif` via Imagick (if available) |
| WebP | `.jpg` via GD (our Gd2 preference adds WebP read) | `.webp` via GD | `.avif` via Imagick (if available) |
| AVIF | `.jpg` via Imagick (GD cannot decode AVIF) | `.webp` via Imagick | `.avif` via Imagick (if available) |

Additional rules:
- **AVIF** generation is optional — silently skipped when ImageMagick is absent, with no error or disruption
- **CMYK source:** fallback JPEG and WebP are generated; AVIF is skipped (`avif_status: skipped (cmyk)`) because AVIF does not support the CMYK colour space
- **PNG source:** fallback variant is `.png` to preserve transparency; WebP and AVIF both support alpha and are always generated
- **SVG, animated GIF:** no queue entry created, files pass through untouched
- No minimum size threshold — every eligible image is queued

### D2 — Frontend Serving Strategy
Two complementary layers:

**Layer 1 — `<picture>` tags (HTML images)**
Generated at render time for all HTML `<img>` elements the module controls. Browser picks the
best format and size from `srcset`. Works on all web server stacks with zero server config.

**Layer 2 — Web server content negotiation (CSS background images)**
Nginx / Apache / LiteSpeed rewrites transparently serve `.webp` or `.avif` siblings when the
browser's `Accept` header supports them. Covers PageBuilder Row, Banner, Slider, Tab, Column
background images which are output as CSS `background-image: url(...)` — not as `<img>` tags.
Admin panel shows copyable config snippets for all three servers (auto-detects active server,
expands the matching section, collapses the others).

**Layer 2 limitations (see D14, D15):** content negotiation only finds variant siblings of
*original* files — it does not cover Magento's resized `catalog/product/cache/...` paths, and it
serves the wrong format behind Varnish / Fastly / CDN unless the cache varies on a normalised
`Accept` header. `<picture>` tags (Layer 1) are the primary, cache-safe mechanism; Layer 2 is
documented as opt-in for advanced setups.

### D3 — Queue Strategy
- RabbitMQ async queue — zero merchant-facing delay on upload. **Must also run on the DB queue
  connection when RabbitMQ is absent — see D13.**
- Queue topic: `venbhas.imageoptimiser.generate`
- Consumer generates all configured widths × all three format families per source file
- **Skip-if-present:** before queuing, `Publisher::allVariantsPresent()` checks every expected variant file on disk. If all exist, the image is not re-queued. The consumer applies the same per-variant check: a file that already exists is recorded as done without re-converting.
- **Force regeneration:** admin Retry / Regenerate All actions and the CLI `--force` flag bypass the skip check and always re-queue.
- Three entry points, all respecting the current config at time of queuing:
  - `Magento\MediaStorage\Model\File\Uploader::save()` after-plugin (universal upload hook; accepts JPEG, PNG, WebP, AVIF)
  - `Magento\Catalog\Model\Product\Gallery\CreateHandler` plugin (REST API / base64 uploads)
  - CLI command `venbhas:imageoptimiser:generate` (bulk / retroactive; scans JPEG, PNG, WebP, AVIF)

### D4 — Responsive Sizes and Format Families
For every source image, the consumer generates variants at each configured width across three format families:

- **JPEG/PNG fallback** — ensures compatibility with all browsers (including IE, old iOS Safari) and email clients
  - PNG source → `.png` variants (transparency preserved)
  - All other sources (JPEG, WebP, AVIF) → `.jpg` variants
  - Converter: `FallbackConverter` — GD for JPEG/PNG/WebP sources; ImageMagick for AVIF sources
- **WebP** — `WebpConverter` — GD for JPEG/PNG/WebP sources; ImageMagick for AVIF sources
- **AVIF** — `AvifConverter` — ImageMagick only; skipped gracefully if unavailable

Configurable widths (default: **240px, 480px, 768px**). Example output for `product.jpg`:

```
product_240.jpg   product_480.jpg   product_768.jpg
product_240.webp  product_480.webp  product_768.webp
product_240.avif  product_480.avif  product_768.avif
```

The browser selects the right variant via `srcset` + `sizes` — a 2× retina phone showing a 240px
image requests the 480px variant automatically. No separate "retina" files are needed.

Full `srcset` + `sizes` on every `<picture>` tag for product and category images.
`sizes` attribute is configurable per Magento image role in Stores > Config.
CMS / WYSIWYG images: 1× + 2× srcset only (no `view.xml` contract to infer display width).
Default `sizes` values ship pre-configured for Luma's grid layout.

Default sizes per image role:

| Role | Default `sizes` |
|---|---|
| `catalog_product_small_image` | `(max-width: 767px) calc(50vw - 16px), 240px` |
| `catalog_product_thumbnail` | `75px` |
| `catalog_product_image` | `(max-width: 767px) calc(100vw - 30px), 300px` |
| `category_page_grid` | `100vw` |
| CMS / WYSIWYG | *(no sizes attribute — 1× + 2× srcset only)* |

### D5 — Admin Upload Support
Goal: allow WebP and AVIF to be uploaded in every admin image uploader — Magento core,
PageBuilder, WYSIWYG, media gallery, and third-party/custom modules.

**Server-side validation (allowing WebP/AVIF in):**

| Fix | Target | Scope |
|---|---|---|
| Plugin on `MediaStorage\File\Validator\Image` | Adds webp/avif to global MIME whitelist | All upload paths |
| Around plugin on `FileUploader::setAllowedExtensions()` | Auto-appends webp/avif to any image extension list | Universal — covers all 3rd party modules |
| Around plugin on `Product\Gallery\Upload::execute()` | Bypasses private hardcoded `$allowedMimeTypes` | Product gallery |
| Around plugin on `PageBuilder\Image\Upload::execute()` | Bypasses hardcoded `setAllowedExtensions()` call | PageBuilder uploader |
| Plugin on `MediaGalleryUi\ImageUploader::prepare()` | Patches private `ACCEPT_FILE_TYPES` + `ALLOWED_EXTENSIONS` | Media gallery UI |
| `di.xml` override of `CategoryImageUpload` virtualType | Overrides injected allowed extensions | Category image |
| `di.xml` override of `CmsStorage` config | Overrides `allowed` + `image_allowed` arrays | WYSIWYG storage |
| Preference on `Magento\Framework\Image\Adapter\Gd2` | Adds WebP read/write support to GD adapter | GD WebP read/write |

**Client-side (browser file picker UX):**
JS mixin on `Magento_Ui/js/form/element/file-uploader` appends `image/webp,image/avif,.webp,.avif`
to the `accept` attribute on every admin form image uploader — Magento core and third-party.

### D6 — Admin Visibility
Dedicated grid at Content > Image Optimiser.

Grid columns: file path, original size, total WebP size (sum of variants, + % savings),
total AVIF size (sum of variants, + % savings), variant count, status
(`pending` / `processing` / `done` / `failed`), failure reason (inline when failed),
last attempted timestamp.

Default sort: `status = failed` first — merchants see failures immediately on page load.

Actions:
- Row action: Retry → re-queues single item to RabbitMQ (bypasses skip-if-present check)
- Mass action: Retry selected → re-queues selected failed/pending to RabbitMQ
- Mass action: Regenerate all → re-queues all entries regardless of status
- Filter by status (failed filter prominent)

### D7 — Email Handling
Skip entirely. CMS filter plugin checks `if ($subject instanceof \Magento\Email\Model\Template\Filter)`
and returns early. No `<picture>`, no WebP, no AVIF in any transactional or newsletter email.

### D8 — Stores > Config Settings

Path: Stores > Configuration > Venbhas > Image Optimiser

| Setting | Default | Notes |
|---|---|---|
| Enable module | Yes | Master on/off |
| Generate WebP | Yes | Always available via GD |
| Generate AVIF | Yes | Auto-disabled with admin warning if ImageMagick absent |
| WebP quality | 85 | 0–100 |
| AVIF quality | 60 | 0–100 |
| Enable `<picture>` tags | Yes | Disable for nginx-only setups wanting zero HTML changes |
| Generation widths | 240, 480, 768 | Comma-separated px values applied to all roles |
| Sizes per image role | Per-role defaults | Configurable per role |

Config does NOT include:
- JPEG fallback quality (hardcoded to 85 — not merchant-configurable in v1)
- Lazy loading (excluded by decision)
- LCP / fetchpriority hint (excluded by decision)

Admin notice: shown when nginx/Apache/LiteSpeed is not configured for WebP/AVIF serving.
Includes copyable config snippets for all three servers. Active server auto-detected via
`$_SERVER['SERVER_SOFTWARE']` and its section expanded; others collapsed.

### D9 — Web Server Config Delivery
Admin notice panel (in Content > Image Optimiser and in Stores > Config) shows three
collapsible sections: nginx, Apache, LiteSpeed. Detection via `SERVER_SOFTWARE` expands the
matching section on page load. All three remain accessible so merchants can pick the correct
one if detection is wrong.

### D10 — Config Sync and Staleness Detection
Every queue entry stores a `config_hash` (MD5 of breakpoint widths + sizes-per-role +
webp_quality + avif_quality).

Observer fires on `admin_system_config_changed_section_venbhas_imageoptimiser`:
1. Computes new config hash
2. Compares to stored hash in `core_config_data`
3. If changed — saves new hash + `config_changed_at` timestamp

Warning banner shown in both Content > Image Optimiser and Stores > Config when any queue
entry has `config_hash != current_config_hash` AND `status = done`.
Banner provides a "Regenerate all" button that re-queues all stale entries to RabbitMQ.
Banner disappears only when all done entries match the current config hash.

All queue entry points (upload trigger, REST API trigger, CLI, admin retry, admin regenerate)
read the current config and stamp the `config_hash` at time of queuing.
Consumer reads live config at processing time and stamps the processed entry with the
current hash on completion.

### D11 — Edge Cases and Logging
- SVG, animated GIF: no queue entry, pass through untouched
- CMYK JPEG source: fallback JPEG generated, WebP generated, AVIF skipped (`avif_status: skipped (cmyk)`)
- PNG source: fallback variant is `.png` (not `.jpg`) to preserve transparency
- WebP source: fallback `.jpg` generated via GD (Gd2 preference handles WebP read); WebP and AVIF variants generated normally
- AVIF source: fallback `.jpg` generated via ImageMagick; WebP generated via ImageMagick; AVIF re-encoded via ImageMagick — all require ImageMagick; if absent, fallback and WebP fail with `status: failed`
- Skip-if-present: if all variant files already exist on disk, the upload trigger and CLI do not add a new queue entry; consumers skip individual variants that already exist
- Re-uploaded file (same path): old variants exist but the source changed — merchant must use admin Retry or CLI `--force` to regenerate *(superseded by D16: `content_hash` auto-detects changed sources and re-queues automatically)*
- No minimum size threshold — every eligible image is queued
- Corrupt / unreadable files: marked `failed` in grid with the failure reason, no auto-retry
- Logging: errors only to `var/log/venbhas_imageoptimiser.log` — no info/debug for successes
- Admin grid: default sort puts failed rows first

### D12 — Admin Inline Variant Panel

Merchants can see per-image optimisation status directly in the admin UI without leaving the page
they are editing. Primary diagnostic: if optimised images are not served on the frontend, the
merchant opens the relevant admin page and checks whether variants exist and are `done`.

**Three surfaces:**

| Surface | Location | Implementation |
|---|---|---|
| Product gallery | Product edit → Images/Videos tab — below each image thumbnail | JS mixin on `Magento_Catalog/js/product-gallery` |
| Category image | Category edit → Image section — below the uploaded image | JS mixin on the category image uploader component |
| Media gallery | WYSIWYG / PageBuilder insert-image dialog — detail panel of selected item | JS mixin on `Magento_MediaGalleryUi/js/grid/columns/image-actions` (or detail panel component) |

**Panel display:**

Rendered as a collapsible section below the image thumbnail, collapsed by default.
Expand trigger label: `N variants · M format(s)` (e.g. `9 variants · JPEG + WebP + AVIF`).

Expanded view — matrix table:

```
Original: product.jpg   2.1 MB   2000 × 2000

Width  | JPEG/PNG      | WebP          | AVIF
240px  | ✓  45 KB      | ✓  12 KB      | ✓  8 KB
480px  | ✓  120 KB     | ✓  35 KB      | ✓  22 KB
768px  | ✓  210 KB     | ✗  failed     | ⏳ pending
```

Status icons and meanings:

| Symbol | Status | Notes |
|---|---|---|
| ✓ | `done` | File size shown next to it |
| ✗ | `failed` | Hover/tooltip shows `failure_reason` |
| ⏳ | `pending` or `processing` | Generation in queue |
| — | `skipped` | e.g. AVIF skipped on CMYK, shown as `skipped (cmyk)` |
| ? | No queue row found | Source file not yet queued — shows "not queued" |

**Stale config warning:** if any variant's `config_hash` differs from the current config hash, a
warning line appears below the table: *"Variants were generated with a different configuration —
regenerate to update."* This mirrors the banner logic in D10 but scoped to the single image.

**Data delivery — AJAX, not disk checks:**
The panel makes a single AJAX call to `Controller/Adminhtml/Queue/VariantStats` passing the
`file_path` (relative to `pub/media/`). The controller queries `venbhas_imageoptimiser_queue`
and `venbhas_imageoptimiser_variant` and returns JSON. No filesystem stat calls; all data comes
from the database. This keeps page load unaffected — the panel fetches lazily on first expand.

**Consumer writes:**
After generating each individual width × format file, the consumer upserts a row in
`venbhas_imageoptimiser_variant` with the generated `file_size`, `status`, and `failure_reason`.
This covers all three format families (JPEG/PNG, WebP, AVIF). The parent queue row's
`webp_status` / `avif_status` are updated after all variants of each format complete.
Fallback (JPEG/PNG) failure sets the composite `status` to `failed`.
File sizes are tracked exclusively in the variant table — the queue table has no size columns.

### D13 — Queue Portability (Merchants Without RabbitMQ)

RabbitMQ must not be a hard requirement — a large share of CE merchants run no AMQP broker.

- `queue_consumer.xml` / `queue_topology.xml` declare `connection="amqp"`; Magento remaps amqp
  topics to the `db` connection when no `queue/amqp` section exists in `env.php`. This fallback
  **must be verified end-to-end on a vanilla install with no RabbitMQ** before release.
- Documentation must cover `cron_consumers_runner` in `env.php` so the consumer starts via cron —
  merchants will not run `queue:consumers:start` manually. Without this, images queue forever.
- Admin notice when the oldest `pending` queue entry exceeds a threshold (default 30 min):
  *"Images are queued but not being processed — is the queue consumer running?"* with a docs link.

### D14 — Product Image Cache Path Mapping

Luma serves resized images from `catalog/product/cache/<hash>/...`, not the originals that
variants are generated beside. This must be designed before Phase 4 templates are written:

- The `<picture>` template receives a cache URL and must resolve it back to original-relative
  variant URLs (`catalog/product/a/b/image_240.webp`). `VariantPathResolver` gains this mapping.
- The module's `srcset` of generated widths *replaces* Magento's per-role cache sizing for the
  formats it serves. The `<img>` fallback keeps the normal cache URL.
- Images without variants — placeholders, watermarked roles, anything not yet processed — render
  as the unmodified `<img>`. No broken images, ever.
- Web server negotiation (D2 Layer 2) does **not** cover cache paths. Server config snippets and
  docs must scope this claim honestly: negotiation applies to originals (CMS, WYSIWYG,
  PageBuilder backgrounds), not to resized product cache images.

### D15 — Varnish / CDN Compatibility

Production Magento almost universally serves `pub/media` behind Varnish, Fastly, or a CDN.
`Accept`-header negotiation poisons such caches (wrong format served to the wrong browser)
unless the cache varies on a normalised `Accept` header.

- `<picture>` tags are the primary mechanism — cache-safe by design, no `Vary` needed.
- Content negotiation is opt-in. The ServerConfig panel and docs must show a prominent warning:
  *"If you use Varnish, Fastly, or a CDN in front of pub/media, do not enable server-side
  negotiation unless your cache is configured to vary on the Accept header."* Include a sample
  VCL snippet (normalised `Accept` → avif/webp/none) alongside the nginx/Apache/LiteSpeed ones.

### D16 — Variant Lifecycle: Deletion, Re-upload, Uninstall

Variants must not accumulate as orphans — disk usage must track the live catalog.

- **Deletion cleanup:** when a source image is removed (product gallery delete, media gallery
  asset delete, WYSIWYG storage delete), an observer/plugin removes all variant files plus the
  queue row (variant rows cascade). Covered surfaces: catalog gallery, MediaGalleryUi, CMS storage.
- **Orphan sweep:** CLI `venbhas:imageoptimiser:clean` scans for variant files whose source no
  longer exists and for queue rows whose source file is gone; removes both. Safe to cron.
- **Re-upload detection:** queue table gains a `content_hash` (MD5 of the source file, computed
  at queue time). On upload, if a queue row exists but the stored hash differs from the new
  file's hash, the image is re-queued automatically — replaces the manual Retry/`--force`
  expectation in D11.
- **Uninstall:** `Setup/Uninstall.php` implements `UninstallInterface` — removes all variant
  files from `pub/media`, drops config rows (`venbhas_imageoptimiser/*` in `core_config_data`,
  including the stored config hash). Tables are dropped by declarative schema.

### D17 — Marketplace Compliance Hardening

Items required to pass Adobe Technical Review and to coexist with other extensions:

- **Gd2 preference risk:** `<preference for="Magento\Framework\Image\Adapter\Gd2">` collides
  with any other extension preferencing the same class — image optimisation is a crowded
  category. Keep the subclass surface minimal, investigate a plugin-based alternative, and
  document the conflict + resolution (di.xml override) in the user guide. Test the subclass
  against core Gd2 across all supported 2.4.x versions (core GD adapter changed between releases).
- **Optional-module references:** di.xml and plugin classes hard-reference
  `Magento\PageBuilder\*` and `Magento\MediaGalleryUi\*` while composer.json only `suggest`s
  them. Either hard-`require` both (bundled in CE 2.4.x) or isolate the integrations so the
  module compiles with them disabled. Verify `setup:di:compile` with both modules disabled.
- **composer.json:** add `magento/module-config` (ServerConfig block extends
  `Magento\Config\Block\System\Config\Form\Fieldset`); align PageBuilder/MediaGalleryUi
  require-vs-suggest with the decision above.
- **module.xml:** drop the deprecated `setup_version` attribute (declarative schema makes it
  redundant; flagged by the Marketplace sniff).
- **Security:** `VariantStats` AJAX endpoint validates `file_path` against path traversal before
  querying, implements `HttpPostActionInterface`, and declares `ADMIN_RESOURCE`.
- **Quality gates:** `bin/phpcs` with Magento2 **and** Marketplace rulesets at zero violations;
  `bin/analyse` (PHPStan level 5+) at zero errors; copy-paste detector clean.
- **Compatibility matrix:** install + smoke test on vanilla CE 2.4.4–2.4.9 across PHP 8.1–8.4;
  verify multi-store behaviour of per-role `sizes` config and the config-hash staleness logic.
- **Collateral:** README.md, installation guide, user guide (PDF), LICENSE file — all required
  for Marketplace submission; none exist yet.

---

## Frontend Coverage

### HTML images — `<picture>` tag override

| Coverage point | Implementation |
|---|---|
| All product images (listings, widgets, search, related, upsell, cross-sell) | Override `Magento_Catalog::product/image_with_borders.phtml` |
| Category hero image | Override `Magento_Catalog::product/listing/toolbar.phtml` / category image template |
| PDP gallery placeholder | Override `Magento_Catalog::product/view/gallery.phtml` |
| Site logo | Override `Magento_Theme::html/header/logo.phtml` |
| WYSIWYG images, PageBuilder Image/Text/HTML content types | CMS Template Filter plugin — `afterFilter()` transforms `<img>` → `<picture>` at render time |

### CSS background images — web server negotiation

Covers: PageBuilder Row, Banner, Slider, Slide, Tab, Column background images.
These are output as inline CSS `background-image: url(original.jpg)`. Nginx/Apache/LiteSpeed
transparently substitutes `.webp` or `.avif` sibling files based on the browser `Accept` header.
No PHP code required. Works for third-party modules with CSS backgrounds too.

### Explicitly not covered

| Area | Reason |
|---|---|
| Transactional / newsletter emails | Email clients do not support `<picture>` or WebP reliably (D7) |
| Hyvä theme | Out of scope for v1 — Marketplace release targets Luma |
| PWA / headless frontends | Out of scope for v1 — no Luma template layer |
| Swatches | Tiny fixed-size images; nginx handles format if files exist |
| JS-rendered images (sliders, lightboxes) | Nginx handles format negotiation transparently |

---

## Database

### `venbhas_imageoptimiser_queue`

| Column | Type | Notes |
|---|---|---|
| `entity_id` | int unsigned, PK, auto_increment | |
| `file_path` | varchar(512), unique | Relative to `pub/media/` |
| `original_size` | int unsigned | Bytes |
| `original_width` | smallint unsigned | px |
| `original_height` | smallint unsigned | px |
| `webp_status` | varchar(32) | `pending` / `done` / `failed` |
| `avif_status` | varchar(32) | `pending` / `done` / `failed` / `skipped (cmyk)` / `skipped (no imagick)` |
| `status` | varchar(32) | Composite: `pending` / `processing` / `done` / `failed` — fails if fallback, WebP, or AVIF fails |
| `failure_reason` | text, nullable | Set on failure |
| `config_hash` | varchar(32) | MD5 of breakpoints + quality at time of last processing |
| `content_hash` | varchar(32) | *(planned — D16)* MD5 of the source file at queue time; drives automatic re-queue on re-upload |
| `queued_at` | timestamp | |
| `processed_at` | timestamp, nullable | |

Note: there is no separate `fallback_status` column. Fallback (JPEG/PNG) generation failure is
reflected in the composite `status` field. Per-width fallback status is visible in the variant table.

### `venbhas_imageoptimiser_variant`

One row per source file × generated width × format. Written by the consumer after each
individual file is created. The variant panel AJAX endpoint reads this table directly.

| Column | Type | Notes |
|---|---|---|
| `entity_id` | int unsigned, PK, auto_increment | |
| `queue_item_id` | int unsigned, NOT NULL | FK → `venbhas_imageoptimiser_queue.entity_id` ON DELETE CASCADE |
| `width` | smallint unsigned, NOT NULL | Configured generation width in px |
| `format` | varchar(4), NOT NULL | `jpeg`, `png`, `webp`, or `avif` |
| `file_path` | varchar(512), NOT NULL | Relative to `pub/media/` — e.g. `catalog/product/a/b/image_240.webp` |
| `file_size` | int unsigned, nullable | Bytes — null until status = done |
| `status` | varchar(32), NOT NULL | `pending` / `done` / `failed` / `skipped` |
| `failure_reason` | text, nullable | Set when status = failed |
| `processed_at` | timestamp, nullable | Set when status transitions to done/failed/skipped |

Unique key: `(queue_item_id, width, format)` — consumer uses INSERT … ON DUPLICATE KEY UPDATE.

Format-to-extension mapping: `jpeg` → `.jpg`, `png` → `.png`, `webp` → `.webp`, `avif` → `.avif`.
All four values fit within the `varchar(4)` column — no schema change required.

---

## File Map

```
Venbhas/ImageOptimiser/
│
├── scope.md                                      ← this file
├── registration.php
│
├── Setup/
│   └── Uninstall.php                             ← removes variant files + config rows on module:uninstall (D16)
│
├── etc/
│   ├── module.xml                                ✅
│   ├── db_schema.xml                             ✅ (declarative schema — queue + variant tables)
│   ├── db_schema_whitelist.json                  ✅ (generated via setup:db-declaration:generate-whitelist)
│   ├── acl.xml                                   ✅ (queue + config ACL resources)
│   ├── di.xml                                    ✅ preferences, plugins, virtualType overrides
│   ├── config.xml                                ✅ default config values
│   ├── events.xml                                ← config change observer
│   ├── queue_topology.xml                        ✅
│   ├── queue_publisher.xml                       ✅
│   ├── queue_consumer.xml                        ✅
│   ├── communication.xml                         ✅
│   ├── adminhtml/
│   │   ├── system.xml                            ✅ Stores > Config fields
│   │   ├── menu.xml                              ✅ Content > Image Optimiser menu item
│   │   └── routes.xml                            ✅ admin route venbhas_imageoptimiser
│   └── frontend/
│       └── (empty — no custom frontend routes needed)
│
├── Api/
│   └── Data/
│       ├── QueueItemInterface.php                ✅
│       └── VariantInterface.php                  ✅ FORMAT_JPEG, FORMAT_PNG, FORMAT_WEBP, FORMAT_AVIF
│
├── Model/
│   ├── Config.php                                ✅ reads all Stores > Config values; computes config hash
│   ├── VariantPathResolver.php                   ✅ shared path computation; fallback-format detection from MIME or extension
│   ├── Config/
│   │   └── Source/
│   │       └── GenerationWidths.php              ← grid source model for width options
│   ├── Converter/
│   │   ├── FallbackConverter.php                 ✅ JPEG/PNG from any source (GD for JPEG/PNG/WebP; Imagick for AVIF)
│   │   ├── WebpConverter.php                     ✅ WebP from any source (GD for JPEG/PNG/WebP; Imagick for AVIF)
│   │   └── AvifConverter.php                     ✅ AVIF via ImageMagick; isAvailable() + isCmyk() guards
│   ├── Filter/
│   │   └── Template.php                          ← img → picture transformation for CMS filter pipeline
│   ├── Queue/
│   │   ├── Publisher.php                         ✅ upserts queue entry + publishes to RabbitMQ; allVariantsPresent() skip check
│   │   ├── Consumer.php                          ✅ generates all 3 format families per width; skips existing files; upserts variants
│   │   └── Data/
│   │       └── ImageMessage.php                  ✅ queue message DTO
│   ├── ResourceModel/
│   │   ├── Queue.php                             ✅
│   │   ├── Queue/
│   │   │   ├── Collection.php                    ✅
│   │   │   └── Grid/
│   │   │       └── Collection.php                ✅ SearchResult with variant aggregates join
│   │   ├── Variant.php                           ✅ upsert() via INSERT … ON DUPLICATE KEY UPDATE
│   │   └── Variant/
│   │       └── Collection.php                    ✅
│   ├── Image/
│   │   └── Adapter/
│   │       └── Gd2.php                           ✅ preference on core Gd2; adds WebP read/write + AVIF validateUploadFile
│   ├── QueueItem.php                             ✅
│   └── Variant.php                               ✅
│
├── Plugin/
│   ├── MediaStorage/
│   │   ├── FileUploaderSavePlugin.php            ✅ after save(); accepts JPEG/PNG/WebP/AVIF; skips if all variants present
│   │   ├── FileUploaderExtensionsPlugin.php      ✅ around setAllowedExtensions(); auto-appends webp/avif
│   │   ├── FileUploaderMimeTypePlugin.php        ✅ around getMimeType(); maps webp/avif MIME types
│   │   └── ImageValidatorPlugin.php              ✅ adds webp/avif to global MIME validator whitelist
│   ├── Catalog/
│   │   └── ProductGalleryUploadPlugin.php        ✅ around execute(); bypasses private $allowedMimeTypes
│   ├── PageBuilder/
│   │   └── ImageUploadPlugin.php                 ← around execute(); bypasses hardcoded extensions
│   ├── Ui/
│   │   └── MediaGalleryUploaderPlugin.php        ← around prepare(); patches private ACCEPT_FILE_TYPES + ALLOWED_EXTENSIONS
│   └── Filter/
│       └── TemplateCmsPlugin.php                 ⚠️ no-op stub on disk (wired in di.xml, returns input
│                                                    unchanged) — needs img → picture transformation
│                                                    + Email\Model\Template\Filter skip (D7)
│
├── Observer/
│   ├── ConfigChangeObserver.php                  ← detects breakpoint config changes; updates hash
│   └── ImageDeleteObserver.php                   ← removes variant files + rows when a source image is deleted (D16)
│
├── Console/
│   └── Command/
│       ├── GenerateCommand.php                   ✅ venbhas:imageoptimiser:generate [--force] [--path=]
│       │                                            scans JPEG/PNG/WebP/AVIF; file-based skip via allVariantsPresent()
│       └── CleanCommand.php                      ← venbhas:imageoptimiser:clean — removes orphaned variants + rows (D16)
│
├── Controller/
│   └── Adminhtml/
│       └── Queue/
│           ├── Index.php                         ✅ grid page
│           ├── Retry.php                         ✅ row action — re-queues single item
│           ├── MassRetry.php                     ✅ mass action — re-queues selected items
│           ├── RegenerateAll.php                 ✅ mass action — re-queues all items
│           └── VariantStats.php                  ← AJAX endpoint; accepts file_path; returns queue + variant JSON
│
├── Block/
│   └── Adminhtml/
│       └── System/
│           └── Config/
│               └── ServerConfig.php              ⚠️ partial — nginx + Apache snippets inline; needs LiteSpeed,
│                                                    SERVER_SOFTWARE auto-detect, collapsible sections,
│                                                    server_config.phtml template, CDN/Varnish warning (D9, D15)
│
├── Ui/
│   └── Component/
│       └── Listing/
│           └── Column/
│               ├── Actions.php                   ✅ retry action column
│               ├── FileSize.php                  ✅ bytes → human-readable (+ savings %)
│               └── StatusOptions.php             ✅ select filter options
│
└── view/
    ├── adminhtml/
    │   ├── layout/
    │   │   └── venbhas_imageoptimiser_queue_index.xml   ✅
    │   ├── templates/
    │   │   └── system/
    │   │       └── config/
    │   │           └── server_config.phtml       ← collapsible server config snippets UI
    │   ├── ui_component/
    │   │   └── venbhas_imageoptimiser_queue_listing.xml ✅
    │   ├── requirejs-config.js                   ✅
    │   └── web/
    │       └── js/
    │           ├── file-uploader-accept.js       ✅ appends image/webp,image/avif to browser file picker accept attr
    │           ├── media-uploader-override.js    ✅
    │           ├── variant-stats-panel.js        ← shared: renders collapsed/expanded panel from JSON data
    │           ├── product-gallery-stats.js      ← mixin on Magento_Catalog/js/product-gallery
    │           ├── category-image-stats.js       ← mixin on category image uploader component
    │           └── media-gallery-item-stats.js   ← mixin on MediaGalleryUi detail/actions component
    └── frontend/
        ├── layout/
        │   └── (layout handles for template overrides if needed)
        └── templates/
            └── product/
                └── image_with_borders.phtml      ← <picture> override for all product images
```

---

## Build Order

### Foundation ✅
1. ~~`registration.php` + `etc/module.xml` — register module~~ ✅
2. ~~`etc/db_schema.xml` — declarative schema for queue + variant tables~~ ✅
3. ~~`etc/db_schema_whitelist.json` — generated whitelist for safe future schema changes~~ ✅
4. ~~`Model/QueueItem.php` + `Model/ResourceModel/Queue*` — queue ORM layer~~ ✅
5. ~~`Model/Variant.php` + `Model/ResourceModel/Variant*` + `Api/Data/*Interface.php` — variant ORM layer + interfaces~~ ✅
6. ~~`Model/Config.php` — config reader + hash computation~~ ✅
7. ~~`etc/acl.xml` — ACL resources for queue management and config~~ ✅
8. ~~`etc/config.xml` + `etc/adminhtml/system.xml` — default values + Stores > Config fields~~ ✅
9. ~~`etc/di.xml` — all DI wiring (plugins, preferences, virtualType overrides)~~ ✅

### Phase 1 — Upload acceptance ✅
Goal: WebP and AVIF files are accepted by every admin uploader without errors. No generation yet.

10. ~~`Model/Image/Adapter/Gd2.php` — GD2 preference; adds WebP read/write + AVIF `validateUploadFile`~~ ✅
11. ~~`Plugin/MediaStorage/ImageValidatorPlugin.php` — adds webp/avif to global MIME validator whitelist~~ ✅
12. ~~`Plugin/MediaStorage/FileUploaderExtensionsPlugin.php` — around `setAllowedExtensions()`; auto-appends webp/avif~~ ✅
13. ~~`Plugin/Catalog/ProductGalleryUploadPlugin.php` — around `execute()`; bypasses private `$allowedMimeTypes`~~ ✅
14. ~~`Plugin/PageBuilder/ImageUploadPlugin.php` — around `execute()`; bypasses hardcoded extension list~~ ✅
15. ~~`Plugin/Ui/MediaGalleryUploaderPlugin.php` — around `prepare()`; patches private `ACCEPT_FILE_TYPES` + `ALLOWED_EXTENSIONS`~~ ✅
16. ~~`view/adminhtml/web/js/file-uploader-accept.js` — appends `image/webp,image/avif` to browser file picker~~ ✅

**Testable result:** Upload a WebP or AVIF file via product gallery, PageBuilder, media gallery, category image, and WYSIWYG — all accept without error.

### Phase 2 — Generation engine + CLI ✅
Goal: Any uploaded image (JPEG, PNG, WebP, or AVIF) triggers generation of all three format families (JPEG/PNG fallback + WebP + AVIF) at each configured width. CLI allows bulk/retroactive processing. Variants already on disk are skipped.

17. ~~`Model/VariantPathResolver.php` — shared path computation; fallback-format detection~~ ✅
18. ~~`Model/Converter/FallbackConverter.php` — JPEG/PNG from any source (GD or Imagick)~~ ✅
19. ~~`Model/Converter/WebpConverter.php` — WebP from any source (GD or Imagick)~~ ✅
20. ~~`Model/Converter/AvifConverter.php` — AVIF via ImageMagick; guarded by `isAvailable()` + `isCmyk()`~~ ✅
21. ~~`etc/communication.xml` + `etc/queue_topology.xml` + `etc/queue_publisher.xml` + `etc/queue_consumer.xml` — RabbitMQ wiring~~ ✅
22. ~~`Model/Queue/Data/ImageMessage.php` — queue message DTO~~ ✅
23. ~~`Model/Queue/Publisher.php` — upserts queue entry; `allVariantsPresent()` skip check~~ ✅
24. ~~`Model/Queue/Consumer.php` — generates all 3 format families × all widths; per-variant exist check~~ ✅
25. ~~`Plugin/MediaStorage/FileUploaderSavePlugin.php` — after `save()`; accepts JPEG/PNG/WebP/AVIF; calls `allVariantsPresent()`~~ ✅
26. ~~`Console/Command/GenerateCommand.php` — scans JPEG/PNG/WebP/AVIF; file-based skip via `allVariantsPresent()`~~ ✅

**Testable result:** Upload any supported image → JPEG/PNG fallback + WebP + AVIF variants appear at each configured width after the consumer runs. Re-uploading the same file does not re-queue when all variants exist. CLI with `--force` regenerates everything; without `--force`, skips complete sets.

### Phase 3 — Admin grid ✅
Goal: Merchants can see queue status, retry failures, and trigger regeneration from the admin.

27. ~~`Controller/Adminhtml/Queue/Index.php` — grid page~~ ✅
28. ~~`Controller/Adminhtml/Queue/Retry.php` — row action; re-queues single item~~ ✅
29. ~~`Controller/Adminhtml/Queue/MassRetry.php` — mass action; re-queues selected items~~ ✅
    ~~`Controller/Adminhtml/Queue/RegenerateAll.php` — mass action; re-queues all items~~ ✅
30. ~~`Ui/Component/Listing/Column/Actions.php` — retry action column~~ ✅
    ~~`Ui/Component/Listing/Column/FileSize.php` — bytes → human-readable renderer (+ savings %)~~ ✅
    ~~`Ui/Component/Listing/Column/StatusOptions.php` — select filter options~~ ✅
    ~~`Model/ResourceModel/Queue/Grid/Collection.php` — SearchResult with variant aggregates join~~ ✅
31. ~~`view/adminhtml/ui_component/venbhas_imageoptimiser_queue_listing.xml` — grid UI component~~ ✅
32. ~~`view/adminhtml/layout/venbhas_imageoptimiser_queue_index.xml` — layout handle~~ ✅
    ~~`etc/adminhtml/routes.xml` — admin route `venbhas_imageoptimiser`~~ ✅
    ~~`etc/adminhtml/menu.xml` — Content > Image Optimiser menu item~~ ✅

**Testable result:** Content > Image Optimiser grid shows all queue entries with status, sizes, and retry actions.

### Phase 4 — Frontend picture tags
Goal: Product and CMS images are served as `<picture>` elements with JPEG/PNG fallback + WebP + AVIF srcset.

**Design prerequisite:** resolve D14 (cache-path → variant mapping) and D15 (Varnish/CDN
strategy) before writing templates — both change what the templates emit.

33. `Model/VariantPathResolver.php` — extend with cache-path → original-variant URL mapping (D14)
34. `view/frontend/templates/product/image_with_borders.phtml` — `<picture>` override for product images; renders plain `<img>` for placeholders / images without variants (D14)
35. `Plugin/Filter/TemplateCmsPlugin.php` + `Model/Filter/Template.php` — CMS/WYSIWYG `<img>` → `<picture>` at render time; email filter skipped (D7). ⚠️ Plugin currently exists as a no-op stub already wired in di.xml.

**Testable result:** Product listing and detail pages serve `<picture>` tags with three `<source>` elements (AVIF, WebP, JPEG/PNG) plus `<img>` fallback. Placeholder and variant-less images render unchanged. WYSIWYG content renders modern variants. Email templates are unaffected.

### Phase 5 — Config staleness, server config snippets, and inline variant panel
Goal: Merchants are warned when variants are stale after a config change; inline diagnostic panel per image.

36. `Observer/ConfigChangeObserver.php` + `etc/events.xml` — detects config changes; updates hash + timestamp
37. `Block/Adminhtml/System/Config/ServerConfig.php` + `view/adminhtml/templates/system/config/server_config.phtml` — collapsible nginx/Apache/LiteSpeed config snippets. ⚠️ Partially done: block exists with inline nginx + Apache snippets; needs LiteSpeed section, `SERVER_SOFTWARE` auto-detect, collapsible sections, phtml template, and the Varnish/CDN warning + VCL snippet (D15)
38. `Controller/Adminhtml/Queue/VariantStats.php` — AJAX endpoint; returns queue + variant JSON for a given file path. Validates `file_path` against traversal; POST + ACL (D17)
39. `view/adminhtml/web/js/variant-stats-panel.js` — shared collapsed/expanded panel renderer (3-column matrix: JPEG/PNG, WebP, AVIF)
40. `view/adminhtml/web/js/product-gallery-stats.js` — mixin on product gallery; fetches VariantStats per image
41. `view/adminhtml/web/js/category-image-stats.js` — mixin on category image uploader
42. `view/adminhtml/web/js/media-gallery-item-stats.js` — mixin on media gallery detail panel

**Testable result:** Changing generation widths or quality shows a stale-config warning banner with a Regenerate All button. Each image in the admin shows an inline variant matrix (width × format, size, status) covering all three format families.

### Phase 6 — Queue portability + variant lifecycle
Goal: The module works for merchants without RabbitMQ, and variants never accumulate as orphans.

43. Verify DB-queue fallback end-to-end on a vanilla install with no RabbitMQ; document `cron_consumers_runner` setup in README/user guide (D13)
44. Stale-queue admin notice — warns when the oldest pending entry exceeds the threshold (D13)
45. `etc/db_schema.xml` — add `content_hash` column; `Publisher` computes and compares it on upload; changed sources re-queue automatically (D16)
46. `Observer/ImageDeleteObserver.php` (+ delete plugins where events don't exist) — removes variant files + queue/variant rows on product gallery, media gallery, and WYSIWYG storage deletion (D16)
47. `Console/Command/CleanCommand.php` — `venbhas:imageoptimiser:clean` removes orphaned variant files and dead queue rows (D16)
48. `Setup/Uninstall.php` — removes variant files and config rows on `module:uninstall` (D16)

**Testable result:** Full pipeline works on a vanilla CE install without RabbitMQ via cron-run consumers. Deleting an image removes its variants. Re-uploading a changed file regenerates automatically. `module:uninstall` leaves no trace.

### Phase 7 — Marketplace readiness (D17)
Goal: The module passes Adobe Technical Review and installs cleanly on every supported stack.

49. `composer.json` — add `magento/module-config`; decide require vs suggest for PageBuilder / MediaGalleryUi; verify `setup:di:compile` with both modules disabled
50. `etc/module.xml` — drop deprecated `setup_version`
51. Gd2 preference review — minimise subclass surface, attempt plugin-based alternative, document conflict + resolution; test against core Gd2 on every supported 2.4.x release
52. `bin/phpcs` (Magento2 + Marketplace rulesets) and `bin/analyse` (PHPStan level 5+) at zero findings
53. Compatibility matrix — vanilla CE 2.4.4–2.4.9 × PHP 8.1–8.4 install + smoke tests; multi-store verification of per-role `sizes` config and config-hash staleness
54. Collateral — README.md, installation guide, user guide (PDF), LICENSE

**Testable result:** Marketplace submission package passes Adobe's automated checks (coding standard, copy-paste detector, installability) and manual review criteria with zero findings.

---

## Post-v1 Roadmap

| Item | Rationale |
|---|---|
| Hyvä theme support | Hyvä powers a large share of active CE merchants — likely the majority of buyers of a Core Web Vitals extension. The CMS-filter layer is already theme-agnostic; needs a Hyvä product image layer (templates differ completely from Luma) |
| Admin "Optimise existing images" button | Surfaces the bulk CLI scan in the admin so non-CLI merchants can process pre-existing catalogs after install (the grid's Regenerate All only covers already-queued images) |
| PWA / headless support | GraphQL-driven frontends bypass the Luma template layer entirely |
