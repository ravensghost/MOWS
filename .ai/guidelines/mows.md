# MOWS Engine — Pure Blank Core v1 Guidelines

These project-specific rules **override** any conflicting generic Laravel Boost defaults (such as Laravel Cloud, Eloquent API Resources, or raw `route()` links).

## 1. Hosting, Environment & Package Freeze Boundary
- **Hosting Target:** Standard zero-SSH shared hosting (`CACHE_STORE=database`, `SESSION_DRIVER=database`, optional Redis via native `ext-redis`, zero `proc_open()`, zero mandatory background queue daemons). Master Site (`https://mows.download`) and Demo Sandbox (`https://demo.mows.download`) run on a self-hosted Linux server behind Cloudflare.
- **Pure Blank Core v1 (35 Tables Total):**
  - 14 Infrastructure tables (Laravel + Spatie Permission + Sanctum `personal_access_tokens`).
  - 21 Core domain tables: `users`, `user_attributes`, `books`, `book_attributes`, `grids`, `grid_modules`, `modules`, `module_attributes`, `book_modules`, `book_module_attributes`, `table_of_contents`, `table_of_content_parameters`, `route_aliases`, `thematic_bindings`, `configurations`, `lexicon_codex`, `content_tiers`, `media_credit` (basic v1 attribution), `audit_logs`, `content_reports`, `installed_packs`.
- **Package Freeze Rule (Zero AI in Blank Core):** Do not wire frozen Track 2 Packages into Core (`forms_metadata`, `correspondence_studio`, `petitions`, `writing_studio`, `story_library`, `rpg_simming`, `skin_studio`, `worldbuilding_lore` incl. `chronological_engines`, `spatial_atlas`, `conlang_studio`, `fanfiction_reader`, `tabletop_mechanics`, `inventory_loadouts`, `storyboard_studio`, `persona_state`, `chronology_timelines`, `training_academy`, or `ai_core` + 4 AI Modality Studios). Expose extension points strictly via `PackBridgeService` sockets and `// [FUTURE: <Track> | <Feature/Package>]` seam comments.
- **Asset Rule:** Laravel Herd runs Vite automatically on save; reserve `npm run build` strictly for production packaging. Blank Core ships 100% self-hosted `.woff2` fonts (`inter-*`, `open-dyslexic-*`, `public/fonts/fonts.json`)—never add Google Fonts or Bunny Fonts.

## 2. Styling, Blade & Frontend Laws
- **Zero Tailwind / Zero Bootstrap / Zero Inline Styles:** Never use Tailwind/Bootstrap utility classes, inline `style="..."` attributes, `rgb()`/`rgba()`, or raw `<style>` / `<script>` tags in Blade views.
  - Use MOWS's three-layer atomised CSS (`resources/css/layout.css` incl. `_primitives.css`, `resources/css/visual.css`, and `public/skins/{slug}/css/theme.css` with 8-digit `#RRGGBBAA` tokens) plus `resources/css/fonts.css`.
  - `public/css/distinctions.css` and `public/css/insignia.css` belong to frozen Track 2 `rpg_simming` and load solely via `PackBridgeService::headAssets` when active.
- **Banned Ghost Classes:** Never use `.bg-panel` (use `.bg-panel-body` / `.bg-panel-header`), `.p-panel` (`.p-panel-body`), `.text-main`/`.text-body` (`.text-h`/`.text-p`/`.text-muted`), `.rounded-panel`/`.border-rounded-input`/`.border-rounded-widget` (`.border-rounded`), `.border-rounded-t-none` (`.border-tl-0 .border-tr-0`), `.shadow-widget` (`.shadow-btn-sm`), `.italic` (`.font-italic`), `.tracking-wider` (`.text-wider`), `.truncate`, or `.line-clamp-3`.
- **19 Canonical Blade Components (`resources/views/components/`):** Page views must be strictly declarative—zero raw `<table>`, `<form>`, modal, or accordion HTML.
  - **11 Polymorphic Routers (`components/{name}/{type}.blade.php`):** `<x-alert>`, `<x-badge>`, `<x-date>`, `<x-display>`, `<x-empty>`, `<x-meta>`, `<x-metadata>`, `<x-modal type="default|auth|correspondence|folio|persona|ai-system|drawer">`, `<x-page-action type="bar|context|pagination">`, `<x-tab type="accordion|tabs|panel|sub">`, `<x-table type="admin|public|row">`.
  - **8 Single-File Components:** `<x-button>`, `<x-colour-picker>`, `<x-dropzone>`, `<x-grid-wrapper>`, `<x-link>`, `<x-page-header>`, `<x-tt-tb>`, `<x-var>`.
- **Full-Page 7-Slot Grid:** Every page extends `layouts.app` (minimal envelope only) and renders through `<x-grid-wrapper>` using 6 visual slots (`header`, `nav`, `page_header`, `page_action`, `content`, `footer`) + 1 non-visual `code` slot outside the CSS Grid for modals and scripts.
- **Owner-Scoped Grid Modules:** `resources/views/modules/core/` and `custom/` (Core), `modules/{package_slug}/` (Track 2), `modules/master_site/` (Master Site only). Hydrate via `ModuleService`—zero inline Eloquent queries in module Blade files.
- **5-Section Alpine.js Manager Contract:** (1) State Properties Upfront (`modals.<key>.isOpen`, `.action`, `.method`), (2) `init()`, (3) Search & Filtering (`searchQuery`, `isItemVisible(id)`, `window.Search.bind()`), (4) Modal & Action Handlers, (5) DOM Refresh (`@ajax-success.window="refreshDOM()"`). Keep domain fields in exact database `snake_case` across Blade ↔ JS ↔ Controller. Heavy JS libraries (`chart.js`, `codemirror`, `diff`, `@panzoom/panzoom`, `cytoscape`, `mammoth`, `marked`) must use lazy dynamic imports in `resources/js/third-party/lazy/`.

## 3. Backend, Database & Naming Laws
- **4-Key AJAX JSON Contract (Overrides Boost API Resource Default):** Every write, delete, upload, reorder, and auth mutation runs asynchronously and returns `{ status, message, data, redirect }` via Base Controller helpers (`jsonSuccess()`, `jsonError()`). Serialise JSON timestamps as ISO-8601 (`->toIso8601String()`).
- **Thin Controllers, Form Requests & Services:** Never use inline `$request->validate([...])` or manual `Book::where(...)` in controllers. Extract validation/authorisation to `app/Http/Requests/`, use `authoriseAccess()` and `loadSystemBook()`, and put multi-model transactions in `app/Services/`.
- **URL Masking (Overrides Boost `route()` Default):** Use `helper_url()` for public/admin navigation links that participate in `RouteAliasService`.
- **Models & Caching:** Use Laravel 13 `protected function casts(): array` (never `$casts = [...]`), `booted()` cache-flush hooks, and plain-array caching (`->toArray()`, never raw Eloquent models/collections) for `allowed_classes => false` and Redis safety.
- **Database Schema Taxonomy:** Zero rigid SQL `ENUM`s (use cached `*_parameters` lookup tables). Store extensible properties in `*_attributes` EAV tables with `UNIQUE` composite indexes. Enforce `{entity}_title`, `{entity}_synopsis` (never `*_description`), `{entity}_colour` (`varchar(9)` `#RRGGBBAA`), `{entity}_sort_order`, `is_{adjective}`, and `nullOnDelete()` on user ownership FKs for GDPR safety.
- **Brand-Agnostic & British English:** Zero `mows_` or `widget_` prefixes in code identifiers, cache keys (`{domain}_{key}`), PHP helpers (`helper_*()`), filenames, cookies (`admin_diag`), Spatie permissions (`{verb}_{resource}`), or Sanctum abilities (`{domain}:{action}`). Use UK English (`colour`, `normalise`, `customise`, `catalogue`) everywhere except CSS custom properties (`--theme-*`, `--badge-*`). Never hardcode `lang="en-GB"` on `.ProseMirror`.
- **Dynamic Lexicon:** Use `lexicon('prefix_Domain_Key', 'British English fallback')` for all UI and validation messages—never `trans()`, `__()`, or hardcoded English strings. Pass `:tooltip` at most once per component.
- **Communication:** Briefly explain any new or modified Laravel mechanism and why it is used. Stop and ask before guessing if anything is ambiguous.

## 4. MOWS Verification Commands
Alongside `php artisan test --compact` and `vendor/bin/pint --dirty --format agent`, run:
- `php artisan audit:stack --routes` / `php artisan audit:stack <table> --bundle`
- `php artisan audit:ui` / `php artisan audit:ui --lexicon`
- `npm run test` (Vitest)