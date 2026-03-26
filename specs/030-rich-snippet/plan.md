# Implementation Plan - Rich Snippet Module (030)

Enhance the existing rich-snippet module registration with per-post schema type selection, custom schema field input, and output for Recipe, HowTo, FAQ, Course, Event, Review, and other schema types via JSON-LD.

## Proposed Changes

### 1. Module Management
- **[MODIFY] Settings.php**: Add `rich-snippet` settings group with defaults (default article schema type per post type, enable/disable per-schema-type).
- **[MODIFY] ModuleRegistry.php**: Set `has_settings = true` and add `settings_url`.
- **[MODIFY] Plugin.php**: Boot `RichSnippet` frontend service when module is enabled.

### 2. Frontend Schema Logic
- **[NEW] Frontend/RichSnippet.php**: Core class that:
  - Hooks `seo_maestro_schema_graph` to inject custom schema entities
  - Reads `_seo_maestro_schema_type` and `_seo_maestro_schema_data` post meta
  - Builds schema arrays for each supported type (Recipe, HowTo, FAQ, Course, Event, Review, Person, LocalBusiness, SoftwareApplication, Product)
  - Overrides the default Article schema type when user selects BlogPosting, NewsArticle, etc.
  - Provides static helper for SchemaOutput to use when building article schema
- **[MODIFY] SchemaOutput.php**: Check `_seo_maestro_schema_type` meta on singular posts to override the hardcoded `Article` @type with the user's selection (Article, BlogPosting, NewsArticle). Delegate complex schema types to `RichSnippet::add_schema_graph()`.

### 3. Post Meta & Admin UI
- **[MODIFY] Meta/MetaFields.php**: Register `_seo_maestro_schema_data` meta key (type: `string`, stores JSON).
- **[NEW] Admin/RichSnippetMetaBox.php**: Separate meta box or tab for schema settings:
  - Schema type dropdown (the supported types list from R2)
  - Dynamic form fields rendered via PHP based on selected schema type
  - Repeater fields for FAQ questions, Recipe ingredients/steps, HowTo steps, etc.
  - Duration picker helper (converts human-readable to ISO 8601 PT format)
  - Media picker for image fields
  - Inline validation on save
- **[MODIFY] Admin/PostMetaBox.php**: Load `RichSnippetMetaBox` alongside existing meta box when rich-snippet module is enabled.

### 4. Schema Type Builders
Each schema type is a private method in `RichSnippet.php` that:
- Reads `_seo_maestro_schema_data` from post meta
- Validates required fields
- Returns a schema.org-compliant array or empty array on failure

**Schema types and their builders:**
| Schema Type | Builder Method | Key Fields |
|---|---|---|
| Recipe | `build_recipe_schema()` | name, description, prepTime, cookTime, totalTime, recipeYield, recipeIngredient, recipeInstructions, nutrition, image |
| HowTo | `build_howto_schema()` | name, description, estimatedCost, totalTime, supply, tool, step, image |
| FAQ | `build_faq_schema()` | mainEntity (Question/Answer pairs) |
| Course | `build_course_schema()` | name, description, provider, educationalLevel, timeRequired, image |
| Event | `build_event_schema()` | name, description, startDate, endDate, location, organizer, offers, image |
| Review | `build_review_schema()` | itemReviewed, reviewRating, author, reviewBody, datePublished |
| Person | `build_person_schema()` | name, jobTitle, url, image |
| LocalBusiness | `build_local_business_schema()` | name, address, telephone, url, image |
| SoftwareApplication | `build_software_schema()` | name, applicationCategory, operatingSystem, offers |

### 5. Article Schema Type Override
- **[MODIFY] SchemaOutput.php**: In `build_graph()`, when building the Article schema for a singular post, read `_seo_maestro_schema_type`. If it's `Article`, `BlogPosting`, or `NewsArticle`, use that as the `@type`. If it's `none`, skip article schema entirely. If it's a complex type (Recipe, HowTo, etc.), skip the default article schema — `RichSnippet` will add the correct one via the filter.

## Logic Flow

```
User edits post → selects schema type in meta box → enters schema fields → saves post
                                                                      ↓
Frontend page load → SchemaOutput::build_graph()
  ├── WebSite schema (always)
  ├── Organization/Person (always)
  ├── WebPage schema (always on singular)
  ├── Article schema (only if schema_type is Article/BlogPosting/NewsArticle or auto)
  ├── BreadcrumbList (always)
  └── apply_filters('seo_maestro_schema_graph', $graph)
        ↓
  RichSnippet::add_schema_graph($graph)
    ├── Check module is enabled
    ├── Check is_singular()
    ├── Read _seo_maestro_schema_type meta
    ├── If complex type: build and append schema (Recipe, HowTo, FAQ, etc.)
    └── Return modified $graph
```

## Schema Field Definitions

### Recipe
```php
'fields' => [
    'name'              => ['type' => 'text', 'required' => true],
    'description'       => ['type' => 'textarea'],
    'prepTime'          => ['type' => 'duration'],
    'cookTime'          => ['type' => 'duration'],
    'totalTime'         => ['type' => 'duration'],
    'recipeYield'       => ['type' => 'text'],
    'recipeCategory'    => ['type' => 'text'],
    'recipeCuisine'     => ['type' => 'text'],
    'recipeIngredient'  => ['type' => 'repeater_text'],
    'recipeInstructions' => ['type' => 'repeater_step'],
    'nutrition'         => ['type' => 'nutrition_object'],
    'image'             => ['type' => 'image'],
]
```

### HowTo
```php
'fields' => [
    'name'           => ['type' => 'text', 'required' => true],
    'description'    => ['type' => 'textarea'],
    'estimatedCost'  => ['type' => 'text'],
    'totalTime'      => ['type' => 'duration'],
    'supply'         => ['type' => 'repeater_text'],
    'tool'           => ['type' => 'repeater_text'],
    'step'           => ['type' => 'repeater_step_with_image'],
    'image'          => ['type' => 'image'],
]
```

### FAQ
```php
'fields' => [
    'mainEntity' => ['type' => 'repeater_faq'],  // name + acceptedAnswer pairs
]
```

### Course
```php
'fields' => [
    'name'              => ['type' => 'text', 'required' => true],
    'description'       => ['type' => 'textarea'],
    'provider'          => ['type' => 'text'],
    'educationalLevel'  => ['type' => 'select', 'options' => ['Beginner', 'Intermediate', 'Advanced']],
    'timeRequired'      => ['type' => 'duration'],
    'image'             => ['type' => 'image'],
]
```

### Event
```php
'fields' => [
    'name'        => ['type' => 'text', 'required' => true],
    'description' => ['type' => 'textarea'],
    'startDate'   => ['type' => 'datetime'],
    'endDate'     => ['type' => 'datetime'],
    'location'    => ['type' => 'text'],  // venue name + address
    'organizer'   => ['type' => 'text'],
    'offers'      => ['type' => 'offer_object'],
    'image'       => ['type' => 'image'],
]
```

### Review
```php
'fields' => [
    'itemReviewed'  => ['type' => 'text', 'required' => true],
    'reviewRating'  => ['type' => 'number', 'min' => 1, 'max' => 5],
    'author'        => ['type' => 'text'],
    'reviewBody'    => ['type' => 'textarea'],
    'datePublished' => ['type' => 'date'],
]
```

### Person
```php
'fields' => [
    'name'    => ['type' => 'text', 'required' => true],
    'jobTitle' => ['type' => 'text'],
    'url'     => ['type' => 'url'],
    'image'   => ['type' => 'image'],
]
```

### LocalBusiness
```php
'fields' => [
    'name'      => ['type' => 'text', 'required' => true],
    'address'   => ['type' => 'text'],
    'telephone' => ['type' => 'text'],
    'url'       => ['type' => 'url'],
    'image'     => ['type' => 'image'],
]
```

### SoftwareApplication
```php
'fields' => [
    'name'                 => ['type' => 'text', 'required' => true],
    'applicationCategory'  => ['type' => 'text'],
    'operatingSystem'      => ['type' => 'text'],
    'offers'               => ['type' => 'offer_object'],
]
```

## Verification Plan

Use **playwright-cli** for automated browser testing and **MU plugins** for server-side inspection. Both approaches should be combined.

### Playwright-cli (primary — browser testing)

Use the `playwright-cli` skill to automate browser verification:

- **Schema markup**: Extract JSON-LD from `<script type="application/ld+json">` tags and validate structure for each schema type
- **Meta tags**: Verify page title and description on pages with custom schema
- **Schema type override**: Verify Article becomes BlogPosting/NewsArticle when selected
- **No schema on none**: Verify no article schema when "none" is selected
- **Screenshots**: Capture page screenshots for visual comparison before/after

### MU plugin (secondary — server-side inspection)

Create a temporary MU plugin in `wp-content/mu-plugins/seo-maestro-test-rich-snippet.php` for server-side data that isn't visible in the DOM:

- **Schema graph filter output**: Hook `seo_maestro_schema_graph` to dump raw schema array
- **Post meta inspection**: Dump `_seo_maestro_schema_type` and `_seo_maestro_schema_data` values
- **Validation output**: Check schema data passes validation before output

## Acceptance Criteria

- [ ] Module appears in settings and can be toggled
- [ ] Schema type selector appears in post meta box when module is enabled
- [ ] Dynamic form fields render based on selected schema type
- [ ] Recipe schema outputs valid JSON-LD with all fields
- [ ] HowTo schema outputs steps as HowToStep objects
- [ ] FAQ schema outputs valid FAQPage with Question/Answer pairs
- [ ] Course, Event, Review, Person, LocalBusiness, SoftwareApplication all output valid schema
- [ ] Article type override works (Article → BlogPosting/NewsArticle)
- [ ] Selecting "none" removes article schema entirely
- [ ] Invalid/missing required fields show inline errors
- [ ] Schema validates with Google Rich Results Test
- [ ] No regressions on posts without custom schema
- [ ] Auto-detection works: posts default to Article, products default to Product
