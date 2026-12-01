# Contributing to Statute SEO

Thanks for helping. Bug reports, fixes and documentation improvements are welcome.

## Reporting a bug

Open an issue with:

- your WordPress, PHP and Statute SEO versions;
- the steps to reproduce, what you expected and what happened;
- any PHP errors from `wp-content/debug.log` (with `WP_DEBUG` and `WP_DEBUG_LOG` on).

Security issues go through [SECURITY.md](SECURITY.md), never a public issue.

## Setting up

Requirements: PHP 8.1+, Composer, Node.js with npm, and a local WordPress 6.9+ site.

```bash
git clone https://github.com/mahlamusa/statute-seo.git wp-content/plugins/statute-seo
cd wp-content/plugins/statute-seo
composer install
npm ci
npm run build
```

Then activate **Statute SEO** in **Plugins**.

## Making a change

1. Create a branch from `main`.
2. Keep the change focused on one problem.
3. Follow the [WordPress coding standards](https://developer.wordpress.org/coding-standards/). Every class and function has a PHPDoc block.
4. Add or update tests for the behaviour you change.
5. Run the checks:

   ```bash
   vendor/bin/phpcbf --standard=phpcs.xml src/PHP/   # fix what can be fixed automatically
   vendor/bin/phpcs --standard=phpcs.xml src/PHP/
   vendor/bin/phpstan analyse -c phpstan.neon --memory-limit=2G
   vendor/bin/phpunit
   npm test
   npm run build          # when you changed anything under assets/
   ```

6. Open a pull request that explains what changed, why, and how to test it.

## Licence

By contributing, you agree that your contribution is licensed under the GPL-2.0-or-later licence of this project.
