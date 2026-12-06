<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/ravensghost/MOWS/actions/workflows/laravel.yml"><img src="https://github.com/ravensghost/MOWS/actions/workflows/laravel.yml/badge.svg?event=check_run" alt="Laravel"></a>
<a href="https://github.com/ravensghost/MOWS/actions/workflows/laravel.yml"><img src="https://github.com/ravensghost/MOWS/actions/workflows/laravel.yml/badge.svg?event=status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://opensource.org/licenses/MIT"><img src="https://img.shields.io/badge/License-MIT-yellow.svg" alt="License: MIT"></a>
</p>

# MOWS Engine (Modular Online Writing System)

**Modular Online Writing System (MOWS)** is an open-source, genre-agnostic, zero-SSH collaborative writing and play-by-post RPG platform engineered for fiction groups, simming fleets, and worldbuilding communities. Organised around **Digital Library nomenclature** (*Shelves, Volumes, Folios, Books, Personae, Divisions, Assignments, Insignia, Distinctions,* and *Chronological Registers*), it delivers enterprise-grade modular architecture, self-hosted privacy, and deep thematic customisation while running reliably within strict shared-hosting constraints.

---

## Key Capabilities

- **Zero-SSH Deployment & Packaging:** Browser-based First-Run Web Setup Wizard, Starter-Pack Compendium Exporter (portable universe `.zip` bundles), and ecosystem bridges (Nova 2 transactional migration, MediaWiki archival exports, PBEM/Google Groups, and bidirectional Fleet Hub telemetry).
- **Full-Page 12-Column Grid & Unified Navigation:** Database-configured layout matrix per Book with autonomous layout flags and a unified Table of Contents / Context Drawer.
- **Thematic Bindings & No-Code Studios:** Three-layer skin engine with an integrated **Skin Studio** (8-digit `#RRGGBBAA` palette forge, custom skin CSS, and 100% self-hosted `.woff2` typography) alongside **Insignia & Distinction Shape Studios** for live-previewed CSS badge layers.
- **Collaborative Story Library & Conlangs:** Hierarchical *Shelves → Volumes → Folios* authoring with TipTap rich-text editing, chronological engines, dynamic Lexicon auto-discovery, and constructed-language (conlang) script/translation support.
- **Lore, Spatial Atlas & Visual AI:** Categorised Encyclopedia Codex, interactive multi-layered Spatial Atlas schematics, and optional cloud/local AI services (`AiCore`) with deterministic offline fallbacks.
- **Security, Governance & Media:** Spatie role/permission clearance, `enshrined/svg-sanitize` XSS protection, `SteveBauman\Purify` HTML filtering, L-S-V content maturity shields, and dual-zone private media storage with `.webp` optimisation (`<100 KB`).

---

## Architecture & Technology Stack

### Backend Infrastructure
- **Framework:** **Laravel 13** on PHP with **MySQL / MariaDB** (developed locally via Laravel Herd and DBngin).
- **Authentication & Access Control:** **Laravel Breeze** (`laravel/breeze`) and **Spatie Permissions** (`HasRoles`).
- **AI Integration:** **Laravel AI SDK** (`laravel/ai`) paired with custom modular services (`AiCore`, `AiPortraitService`, `AiLoreService`, `AiTaskingService`, `AiContentService`, `AiTranslationService`).
- **Markdown & Sanitisation:** `league/commonmark` for Markdown parsing and `SteveBauman\Purify` for backend HTML filtering.

### Frontend Stack & DOM Handling
- **Core Engine:** **Vite** and **Alpine.js** following a strict 5-section Alpine Manager Contract (`modals.<key>`).
- **Rich Text & Forms:** **TipTap** (StarterKit, TextStyle, FontFamily), **Tom Select** for enhanced dropdowns, **Flatpickr** for date/time selection, and **autosize.js**.
- **UI Feedback & Media:** **SweetAlert2** for notifications/modals, **Dropzone** for asynchronous uploads, **GLightbox** for image viewing, and **Tippy.js** (`x-tooltip`) for contextual tooltips.
- **Utilities:** **SortableJS** for drag-and-drop reordering, **Chart.js** for analytics, **Fuse.js** for client-side fuzzy searching, **Clipboard.js**, and **DOMPurify**.

#### Global DOM & Sanitisation Helpers
- `window.updateDOM` / `window.refreshDOM`: Runs `DOMPurify.sanitize()` (strips Alpine attributes and scripts; strictly intended for user-generated content).
- `window.updateDOM_US` / `window.refreshDOM_US`: Unsafe/raw methods that bypass sanitisation and preserve Alpine bindings (strictly for trusted internal admin UI elements and managers).

---

## Core Architectural Rules

- **CSS Architecture:** Tailwind CSS and Bootstrap are strictly forbidden. All UI styles adhere to an atomised three-file architecture (`layout.css`, `visual.css`, and skin `theme.css`) compiled via Vite, alongside three protected standalone companion stylesheets: `resources/css/distinctions.css`, `resources/css/insignia.css`, and `resources/css/fonts.css`.
- **14 Canonical Blade Components:** Page views are strictly declarative with zero raw table, modal, accordion, or form HTML, mapping to the 14 canonical components in `resources/views/components/`.
- **British English & Genre-Agnostic Standard:** British English (UK) spelling conventions are enforced across all code comments, documentation, and fallback lexicon strings (e.g., *optimise, normalise, colour, customise, catalogue, behaviour*).
- **Asynchronous CRUD:** All administrative create, update, and delete actions execute asynchronously via AJAX returning the canonical `{ status, message, data, redirect }` JSON contract.
- **Lexicon Key Auto-Discovery:** The lexicon database system automatically registers and caches semantic tokens at runtime via `lexicon('code_key', 'fallback_text')`, eliminating manual translation row seeding.

---

## Hosting Environment & Production Targets

Engineered for constrained shared-hosting environments (such as **InfinityFree**), the engine complies with strict resource boundaries:
- **File & Image Caps:** Max **1 MB** per core script/source file; max **10 MB** per uploaded media/archive file; **<100 KB** `.webp` for synthesised/flattened portraits and schematics; max **10 kB** for `.htaccess`.
- **Storage & Inodes:** Capped at **5 GB** total storage and **~30,000 inodes** (no SSH access; `node_modules` and test suites are excluded from production).
- **Database Limits & Zero-DB Ledgers:** Max **50 MB** per database with a tight MySQL `max_allowed_packet` (**~3 MB**). `schematic_atlases.json` and `portrait_credits.json` run as atomic file-locked (`LOCK_EX`) JSON ledgers cached via `Cache::rememberForever()`.
- **Traffic Caps:** Designed for **50,000 hits/day** and **800,000 hits/month** via aggressive asset compression (`.woff2`, `.webp`) and caching.

---
  
## Contributing
Contributions are welcome! Please review the contribution guidelines and adhere to the Core Architectural Rules (British English, no Tailwind CSS, and canonical Blade components) before submitting pull requests.

## License
This project is open-sourced software licensed under the MIT License (chosen for maximum open-source accessibility and compatibility with AI-assisted software generation frameworks).