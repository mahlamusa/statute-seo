![Statute SEO](.wordpress.org/banner-1544x500.png)

# Statute SEO

SEO for WordPress: titles, meta, schema, sitemaps, redirects and site audits, with optional AI tools from Statute Cloud.

Statute SEO controls how every post, page, term and author appears in search and on social networks. It scores content against 42 SEO and readability checks and audits the whole site so you know what to fix next. Most features are modules you can turn on or off in **Statute SEO > Modules**.

Everything works without an account. Only the optional AI tools, Content AI writing, rank tracking and Search Console reports need a free [Statute Cloud](https://statuteseo.com) connection.

- Website: https://statuteseo.com
- Plugin readme (full feature list, FAQ, external services): [readme.txt](readme.txt)
- Licence: [GPL-2.0-or-later](LICENSE)

![The SEO drawer in the block editor](.wordpress.org/screenshot-1.png)

## Features

- **SEO editor**: one SEO drawer for posts, pages, custom post types, terms and users, with a live search preview, up to five focus keywords and an SEO score from 42 checks.
- **Titles, meta and schema**: title and description templates, robots meta, Open Graph and X cards, one JSON-LD graph per page, per-post schema types, breadcrumbs and site verification.
- **Sitemaps and indexing**: XML sitemaps, a robots.txt editor, llms.txt and llms-full.txt, and IndexNow instant indexing.
- **Redirects and 404s**: 301, 302, 307, 410 and 451 rules, automatic redirects on slug changes, and a 404 monitor.
- **Dashboard and site audit**: Authority Score, prioritised actions, a background Site Auditor and broken link detection.
- **Switching plugins**: import posts, terms and settings from Yoast SEO, Rank Math, All in One SEO, SEOPress and SureRank.
- **Integrations**: WooCommerce, Local SEO, multilingual hreflang, bbPress, BuddyPress, Web Stories, AMP and Elementor.
- **AI agents**: abilities for the WordPress Abilities API, usable through the MCP Adapter.
- **Optional AI tools** (Statute Cloud): titles and descriptions, image alt text, Content AI writing, rank tracking and Search Console reports.

The plugin contacts no other site until you turn a feature on that needs it. [readme.txt](readme.txt) (section *External services*) lists every request, what it sends and when.

## Requirements

- WordPress 6.9 or newer (tested up to 7.1)
- PHP 8.1 or newer

## Installation

1. Install **Statute SEO** from **Plugins > Add New Plugin**, or download it from [WordPress.org](https://wordpress.org/plugins/statute-seo/) and upload the zip in **Plugins > Add New Plugin > Upload Plugin**.
2. Activate it.
3. Follow the setup wizard, then review **Statute SEO > Modules** and **Statute SEO > Settings**.

## Development

The repository holds the full, human-readable source. The minified files in `assets/dist/` are built from it. The full source is published in the trunk of the WordPress.org SVN repository at https://plugins.svn.wordpress.org/statute-seo/ (browse it at https://plugins.trac.wordpress.org/browser/statute-seo/). Release tags there hold only the built plugin, without `assets/js/`, `assets/css/`, the build configuration or source maps.

| Path | What it holds |
| --- | --- |
| `src/PHP/` | The PHP code (PSR-4, namespace `StatuteSeo\`) |
| `assets/js/`, `assets/css/` | Vue 3 and JavaScript sources for the admin screens, the SEO drawer and the writing tools |
| `vite.config.js`, `vite.licensio-kb.config.js` | Build configuration for `assets/dist/` |
| `tests/` | PHPUnit and Vitest tests |
| `docs/` | User documentation |

Set up and build (Node.js and Composer required):

```bash
composer install
npm ci
npm run build   # regenerates assets/dist/ from assets/js/ and assets/css/
npm run dev     # Vite development server
```

Each script in `assets/dist/js/` has a source map beside it. `readme.txt` (section *How files under assets/dist/ map to readable source*) explains which source file each bundle comes from.

Checks to run before a pull request:

```bash
vendor/bin/phpunit
vendor/bin/phpcs --standard=phpcs.xml src/PHP/
vendor/bin/phpstan analyse -c phpstan.neon --memory-limit=2G
npm test
```

See [CONTRIBUTING.md](CONTRIBUTING.md) for more.

## Security

Please report security issues privately, as described in [SECURITY.md](SECURITY.md). Do not open a public issue.

## Licence

Statute SEO is free software, released under the [GNU General Public License v2.0 or later](LICENSE). Bundled libraries and fonts keep their own licences, listed in [readme.txt](readme.txt).
