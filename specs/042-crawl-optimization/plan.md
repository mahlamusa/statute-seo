# 042 — Crawl Optimization — Architecture Plan

## 1. Technical Decisions

| Decision | Choice | Rationale |
|----------|--------|-----------|
| Architecture | Single Frontend class, no module registration needed | These are lightweight hook removals, not a full module |
| Settings group | New `crawl_optimization` group in `Settings::get_schema()` | Consistent with existing schema pattern |
| Activation | Always active when settings are toggled on | No module toggle needed; settings-driven |
| Frontend-only | `! is_admin()` guard | Must not affect wp-admin functionality |

## 2. File Changes

### 2.1 New Files

#### `src/PHP/Frontend/CrawlOptimization.php`

```
Namespace: StatuteSeo\Frontend
```

**Structure:**
```php
class CrawlOptimization {
    public function register_hooks(): void {
        if ( is_admin() ) { return; }
        // Each method checks its own setting and conditionally
        // calls remove_action / remove_filter.
        $this->maybe_remove_shortlinks();
        $this->maybe_remove_rsd();
        $this->maybe_remove_wlw();
        $this->maybe_remove_generator();
        $this->maybe_remove_emoji();
        $this->maybe_remove_rest_api_link();
        $this->maybe_remove_oembed();
        $this->maybe_remove_adjacent_posts();
        $this->maybe_remove_feed_links();
        $this->maybe_remove_dns_prefetch();
        $this->maybe_remove_global_styles();
    }
}
```

Each `maybe_remove_*` method follows this pattern:
```php
private function maybe_remove_shortlinks(): void {
    if ( ! Settings::get( 'crawl_optimization', 'remove_shortlinks', false ) ) {
        return;
    }
    remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
    remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
}
```

### 2.2 Modified Files

#### `src/PHP/Settings.php`

Add `'crawl_optimization' => self::get_crawl_optimization_schema()` to `get_schema()`.

```php
private static function get_crawl_optimization_schema(): array {
    return [
        'label'       => __( 'Crawl Optimization', 'statute-seo' ),
        'description' => __( 'Remove unnecessary tags and scripts from the HTML head.', 'statute-seo' ),
        'fields'      => [
            'remove_shortlinks'    => [ 'label' => 'Remove shortlinks',     'type' => 'boolean', 'default' => false, 'help' => '...' ],
            'remove_rsd'           => [ 'label' => 'Remove RSD link',       'type' => 'boolean', 'default' => false, 'help' => '...' ],
            'remove_wlw'           => [ 'label' => 'Remove WLW manifest',   'type' => 'boolean', 'default' => false, 'help' => '...' ],
            'remove_generator'     => [ 'label' => 'Remove WP generator',   'type' => 'boolean', 'default' => false, 'help' => '...' ],
            'remove_emoji'         => [ 'label' => 'Remove emoji scripts',  'type' => 'boolean', 'default' => false, 'help' => '...' ],
            'remove_rest_api_link' => [ 'label' => 'Remove REST API link',  'type' => 'boolean', 'default' => false, 'help' => '...' ],
            'remove_oembed'        => [ 'label' => 'Remove oEmbed links',   'type' => 'boolean', 'default' => false, 'help' => '...' ],
            'remove_adjacent'      => [ 'label' => 'Remove adjacent links', 'type' => 'boolean', 'default' => false, 'help' => '...' ],
            'remove_feed_links'    => [ 'label' => 'Remove feed links',     'type' => 'boolean', 'default' => false, 'help' => '...' ],
            'remove_dns_prefetch'  => [ 'label' => 'Remove DNS prefetch',   'type' => 'boolean', 'default' => false, 'help' => '...' ],
            'remove_global_styles' => [ 'label' => 'Remove global styles',  'type' => 'boolean', 'default' => false, 'help' => '...' ],
        ],
    ];
}
```

#### `src/PHP/Plugin.php`

Add to `register_hooks()` (unconditional — not module-gated):
```php
$crawl_optimization = new CrawlOptimization();
$crawl_optimization->register_hooks();
```

## 3. Emoji Removal Detail

Emoji removal requires multiple unhooks (from Rank Math and SEOPress reference):
```php
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'admin_print_styles', 'print_emoji_styles' );
remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
add_filter( 'tiny_mce_plugins', fn($plugins) => array_diff($plugins, ['wpemoji']) );
add_filter( 'wp_resource_hints', fn($urls, $type) => $type === 'dns-prefetch' ? array_filter($urls, fn($u) => !str_contains($u, 's.w.org')) : $urls, 10, 2 );
```

## 4. Testing Strategy

- **Manual:** View page source before/after toggling each option; verify tag removal.
- **Automated:** PHPUnit test that boots with setting enabled and asserts relevant hooks are removed from `$wp_filter`.
