Aegis block patterns — developer notes
========================================

What this folder is
-------------------
Each `.php` file is a registered block pattern. WordPress loads PHP files here
automatically (block theme convention). The file outputs static block markup
(HTML comments + HTML) that the editor can insert; some files use small PHP
fragments for translated strings (`esc_html__`, etc.).

File structure
--------------
1. PHP block comment — pattern metadata (WordPress reads these keys).
2. Optional `declare(strict_types=1);` when the file contains PHP.
3. Block markup — typically `<!-- wp:... -->` through `<!-- /wp:... -->`.

Metadata (file header)
----------------------
Use a PHPDoc-style block at the top of each file. Common keys in this theme:

  Title          Human-readable name in the inserter (required for discovery).
  Slug           Local name only (e.g. `split`). The registered slug is
                 `{category}-{slug}` (e.g. `hero-split`); use that registered
                 slug in templates, parts and nested `wp:pattern` blocks.
  Categories     Comma-separated category slugs (`header`, `footer`, `blog`,
                 `notice`, `utility`, `commerce`, etc.). They must be registered
                 pattern categories (WordPress core or registered in PHP).
  Description    Short help text in the pattern directory UI (optional).
  Keywords       Comma-separated terms for search (optional).
  Block Types    e.g. `core/template-part/header` — limits suggestions (optional).
  Inserter       `false` — hide from the inserter (utility / internal patterns).
  Viewport Width Pixel width for the pattern preview frame (optional).

The authoritative reference for all supported properties is the Block Editor
handbook (block patterns / pattern registration).

Optional file PHPDoc
--------------------
Some files add `@package Aegis` and `@since` after the metadata block. This is
redundant for WordPress but fine for IDEs. Keep the machine-readable metadata
(`Title`, `Slug`, …) first and accurate.

Subfolders
----------
Folders (e.g. `header/`, `blog/`, `notice/`) group patterns for maintainers; they
do not change registration. `Slug` and `Categories` control behavior in the UI.

Conventions in Aegis
--------------------
• Prefer presets from `theme.json` (spacing, colors) over hard-coded pixels.
• Remove `queryId` and unnecessary block IDs from saved markup when possible.
• For images in patterns, prefer `get_template_directory_uri()` in PHP-driven
  attributes so assets survive theme path changes.
• Utility patterns that should not appear in the inserter: set `Inserter: false`
  (see `patterns/hidden/`). No file name prefix is needed.
• Leading-dot filenames (e.g. `.draft.php`) are localhost-only drafts: gitignored,
  never committed, never documented, never included in theme zips or downloads.
• Accessibility: one page-level `<h1>` (use `<h2>+` for section/slider titles);
  associate form controls with labels (`for`/`id` or `aria-label`); use unique
  field IDs per pattern; do not use placeholder-only inputs; prefer
  `home_url()` / real paths over `href="#"`; use `neutral-600+` (or the
  AA-safe `neutral-400` token) for readable muted text on light surfaces;
  keep slider autoplay off in stock patterns unless a pause control is clear.
• Template patterns that omit an automatic title (Blank, Page No Title) should
  document that authors must supply exactly one `<h1>` in content. Blank must
  keep `<main id="main">`, which is where WordPress points its skip link.

Export / translation
----------------------
User-facing strings in PHP must use the `aegis` text domain. After changing
copy, refresh `languages/aegis.pot` with the project’s i18n workflow
(`wp i18n make-pot` or `npm run translate` from the theme root).

See also: README.md in the theme root (pattern guidelines section).
