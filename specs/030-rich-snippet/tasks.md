# Tasks - Rich Snippet Module (030)

## Research & Planning
- [x] Research target plugin conditional functions
- [x] Research reference implementation (Rank Math schema module)
- [x] Create requirements.md
- [x] Create plan.md

## Development

### Phase 1: Core Setup
- [ ] Update `Settings.php` — add `rich-snippet` settings group with default article type per post type and enable/disable toggles for individual schema types
- [ ] Update `ModuleRegistry.php` — set `has_settings = true` and add `settings_url` for rich-snippet module
- [ ] Update `Plugin.php` — add conditional boot for `RichSnippet` frontend service when `rich-snippet` module is enabled
- [ ] Register `_seo_maestro_schema_data` meta key in `Meta/MetaFields.php` (string type, stores JSON)

### Phase 2: Frontend Schema Logic
- [ ] Create `Frontend/RichSnippet.php` — core class with:
  - `register_hooks()` — hook `seo_maestro_schema_graph`
  - `add_schema_graph(array $graph): array` — main filter callback
  - Schema type field definitions array (all supported types and their fields)
  - `get_schema_type_fields(string $type): array` — returns field definitions for a schema type
  - Auto-detection logic: `get_auto_schema_type(WP_Post $post): string` — returns default type based on post type
- [ ] Implement `build_recipe_schema(array $data, WP_Post $post): array` — Recipe schema builder
- [ ] Implement `build_howto_schema(array $data, WP_Post $post): array` — HowTo schema builder
- [ ] Implement `build_faq_schema(array $data, WP_Post $post): array` — FAQPage schema builder
- [ ] Implement `build_course_schema(array $data, WP_Post $post): array` — Course schema builder
- [ ] Implement `build_event_schema(array $data, WP_Post $post): array` — Event schema builder
- [ ] Implement `build_review_schema(array $data, WP_Post $post): array` — Review schema builder
- [ ] Implement `build_person_schema(array $data, WP_Post $post): array` — Person schema builder
- [ ] Implement `build_local_business_schema(array $data, WP_Post $post): array` — LocalBusiness schema builder
- [ ] Implement `build_software_schema(array $data, WP_Post $post): array` — SoftwareApplication schema builder
- [ ] Implement `validate_schema_data(string $type, array $data): array` — validation with required field checks and format validation (dates, durations, URLs)
- [ ] Update `SchemaOutput.php` — modify `build_graph()` to read `_seo_maestro_schema_type` meta and:
  - Use selected type as Article `@type` when Article/BlogPosting/NewsArticle
  - Skip article schema when type is `none`
  - Skip article schema for complex types (delegated to RichSnippet via filter)

### Phase 3: Admin UI — Schema Meta Box
- [ ] Create `Admin/RichSnippetMetaBox.php` — separate meta box class:
  - `register_hooks()` — add_meta_boxes + save_post hooks
  - `render_meta_box(WP_Post $post)` — render schema type dropdown and dynamic fields
  - `render_schema_fields(string $type, array $data)` — render form fields based on schema type
  - `render_repeater_field(string $name, array $items, string $item_type)` — repeater for ingredients, steps, FAQ items, supplies, tools
  - `render_duration_field(string $name, string $value)` — duration picker with human-readable input → ISO 8601 display
  - `render_image_field(string $name, int $attachment_id)` — media picker button
  - `render_offer_field(string $name, array $data)` — offer object fields (price, currency, availability)
  - `render_nutrition_field(string $name, array $data)` — nutrition object fields (calories, fat, protein, carbs, etc.)
  - `save_meta(int $post_id, WP_Post $post)` — sanitize and validate before saving to `_seo_maestro_schema_data`
  - `validate_field(string $type, string $field, mixed $value): bool` — per-field validation
  - Enqueue admin JS for dynamic field toggling and repeater add/remove
- [ ] Create `Admin/assets/rich-snippet-meta-box.js` — client-side JS:
  - Toggle field visibility when schema type changes
  - Add/remove repeater rows (ingredients, steps, FAQ items, supplies, tools)
  - Media picker integration for image fields
  - Duration helper (convert HH:MM to ISO 8601 PT format)
- [ ] Update `Plugin.php` — load `RichSnippetMetaBox` in admin when rich-snippet module is enabled

### Phase 4: Schema Preview (Optional Enhancement)
- [ ] Add "Test Schema" link in meta box that opens Google Rich Results Test with the current URL
- [ ] Add JSON-LD preview panel in meta box (collapsible) showing raw schema output

## Verification
- [ ] Create MU plugin for server-side inspection (schema graph dump, post meta values, validation results)
- [ ] Playwright-cli: create a test post with Recipe schema, verify JSON-LD output contains Recipe type with all fields
- [ ] Playwright-cli: create a test post with HowTo schema, verify JSON-LD contains HowTo with HowToStep items
- [ ] Playwright-cli: create a test post with FAQ schema, verify JSON-LD contains FAQPage with mainEntity
- [ ] Playwright-cli: create a test post with Course schema, verify JSON-LD contains Course type
- [ ] Playwright-cli: create a test post with Event schema, verify JSON-LD contains Event with dates
- [ ] Playwright-cli: create a test post with Review schema, verify JSON-LD contains Review with rating
- [ ] Playwright-cli: verify BlogPosting override — select BlogPosting, confirm `@type` is BlogPosting not Article
- [ ] Playwright-cli: verify "none" selection removes article schema entirely
- [ ] Playwright-cli: verify auto-detection — new post without selection defaults to Article
- [ ] Playwright-cli: verify no regressions on standard posts/pages without custom schema
- [ ] Playwright-cli: take screenshots before/after for visual comparison
- [ ] Remove test MU plugin after verification passes
- [ ] Final code quality audit (run /simplify)
