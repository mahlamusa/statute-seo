# 048 — Content AI Suggestions — Architecture Plan

## 1. Technical Decisions

| Decision | Choice | Rationale |
|----------|--------|-----------|
| AI provider | Statute Cloud API | Centralized, no user API keys, metered with license |
| Editor integration | New tab in existing SEO panel | Consistent UX, Pro gate at tab level |
| Caching | Per post + content SHA-256 hash | Avoid redundant API calls on unchanged content |
| Rate limiting | Server-side via license + client-side debounce | Prevent abuse, respect fair-use limits |
| Pro gating | `ModuleRegistry::is_pro('content_ai')` | Standard Pro module gate |

## 2. File Changes

### 2.1 New Files

#### `src/PHP/Services/ContentAiService.php`

```php
class ContentAiService {
    public function generate_meta( int $post_id ): array {
        $content = $this->get_post_content( $post_id );
        $hash = $this->content_hash( $content );

        // Check cache
        $cached = get_post_meta( $post_id, '_statute_seo_ai_cache_' . $hash, true );
        if ( $cached ) return $cached;

        $response = $this->api_call( '/ai/generate-meta', [
            'content'       => $this->truncate_content( $content, 5000 ),
            'focus_keyword' => get_post_meta( $post_id, '_statute_seo_focus_keywords', true ),
            'language'      => $this->get_language(),
            'tone'          => Settings::get( 'content_ai', 'tone', 'professional' ),
        ]);

        update_post_meta( $post_id, '_statute_seo_ai_cache_' . $hash, $response );
        return $response;
    }

    public function suggest_keywords( int $post_id ): array { ... }
    public function analyze_readability( int $post_id ): array { ... }
}
```

#### `src/PHP/REST/ContentAiController.php`

| Method | Route | Purpose |
|--------|-------|---------|
| `POST` | `/ai/generate-meta` | Generate meta title/description suggestions |
| `POST` | `/ai/keywords` | Suggest related keywords |
| `POST` | `/ai/readability` | AI readability analysis |

All endpoints gated by Pro license check.

### 2.2 Frontend (Vue)

#### New tab: "AI Suggestions" in editor SEO panel

- Pro badge on tab
- "Generate Meta" button → loading state → show suggestions with "Apply" buttons
- Related keywords list with "Add to Focus Keywords" action
- Readability analysis cards with per-paragraph suggestions

### 2.3 Modified Files

#### `src/PHP/Plugin.php`
- Register `ContentAiController` (Pro-gated)

#### `src/PHP/Services/ModuleRegistry.php`
- Add `content_ai` module definition with `tier: 'pro'`

## 3. API Contract

### Generate Meta
```
POST /ai/generate-meta
{
  "content": "truncated post content...",
  "focus_keyword": "wordpress seo",
  "language": "en",
  "tone": "professional"
}
→ {
  "titles": ["Title Option 1", "Title Option 2", "Title Option 3"],
  "descriptions": ["Description 1...", "Description 2..."],
  "confidence": 0.87
}
```

### Suggest Keywords
```
POST /ai/keywords
{
  "content": "truncated...",
  "focus_keyword": "wordpress seo"
}
→ {
  "related_keywords": ["on-page seo", "seo plugin", "search rankings"],
  "lsi_keywords": ["meta tags", "xml sitemap", "schema markup"],
  "questions": ["how to optimize wordpress for seo?", "..."]
}
```

## 4. Testing Strategy

- **Unit:** Test content hashing and caching logic
- **Integration:** Mock Cloud API responses, verify round-trip
- **Manual:** Test in editor with real content
