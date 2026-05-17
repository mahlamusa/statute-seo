# 050 — Lazy SEO Evaluation Engine — Architecture Plan

## 1. Technical Decisions

| Decision | Choice | Rationale |
|----------|--------|-----------|
| Trigger Mechanism | Frontend React component on list tables | Distributes processing load, evaluates only what is visible to the user. |
| Evaluation Parsing | `DOMXPath` via `PostAnalyzer` | Accurate representation of HTML structure and SEO health. |
| Score Persistence | Cached in `wp_postmeta` as `_statute_seo_checks` | Prevents redundant DOMXPath operations on subsequent list table loads. |
| Cache Invalidation | Timestamp-based and post update hooks | Ensures scores reflect recent content changes. |

## 2. File Changes

### 2.1 New Files

#### `src/PHP/Services/LazyEvaluationEngine.php`

```php
class LazyEvaluationEngine {
    public function evaluate( int $post_id ): array {
        // Retrieve explicit meta or global fallback
        $meta = $this->get_post_seo_meta( $post_id );
        if ( empty( $meta ) ) {
            $meta = $this->resolve_global_templates( $post_id );
        }

        // Execute PostAnalyzer
        $analyzer = new PostAnalyzer( get_post( $post_id ), $meta );
        $results = $analyzer->run_checks();

        // Persist score
        $this->persist_score( $post_id, $results );

        return $results;
    }

    private function resolve_global_templates( int $post_id ): array { ... }
    private function persist_score( int $post_id, array $results ): void { ... }
}
```

#### `src/PHP/REST/LazyEvaluationController.php`

| Method | Route | Purpose |
|--------|-------|---------|
| `POST` | `/checks/page` | Bulk endpoint to trigger lazy evaluation for given post IDs |

### 2.2 Frontend (React)

#### New Component: `AdminListTableScore`

- Injects into the `<span class="statute-seo-page-score" data-id="...">` placeholders.
- Aggregates `data-id`s on mount.
- Dispatches batch `POST` request to `/statute-seo/v1/checks/page`.
- Renders the resulting SEO score indicator (e.g., colored dots or standard text representation).

### 2.3 Modified Files

#### `src/PHP/Plugin.php`
- Register `LazyEvaluationController`.

#### `src/PHP/Admin/ListTables.php` (or equivalent)
- Modify the SEO column output to render the empty placeholder DOM element `<span class="statute-seo-page-score" data-id="{post_id}"></span>`.
- Enqueue the new React application script for list tables.

## 3. API Contract

### Evaluate Page Checks
```json
POST /statute-seo/v1/checks/page
{
  "post_ids": [10, 15, 22]
}
→
{
  "10": {
    "score": "good",
    "goodChecks": 5,
    "fairChecks": 1,
    "badChecks": 0
  },
  "15": {
    "score": "needs-improvement",
    "goodChecks": 2,
    "fairChecks": 2,
    "badChecks": 3
  },
  "22": {
    "score": "good",
    ...
  }
}
```

## 4. Testing Strategy

- **Unit:** Test template resolution logic, ensure correct replacements (`%title%`, etc.).
- **Integration:** Verify REST API endpoint handles multiple IDs efficiently and stores to cache.
- **Frontend:** Verify React app correctly aggregates IDs and renders statuses based on API response.
- **Performance:** Ensure batch sizes don't cause timeouts when parsing complex DOM content.
