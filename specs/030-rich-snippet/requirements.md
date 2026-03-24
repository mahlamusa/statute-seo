# 030 - Rich Snippet Module (Enhanced)

**Priority:** P2 (Medium)
**Depends on:** 003-frontend-meta-output
**Blocks:** None

---

## Problem Statement

The Rich Snippet module is registered but only has basic schema output. Users need per-post schema type selection and custom schema field input for rich results.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('rich-snippet')` before enabling schema features
- When disabled, only basic schema is output (Website, Organization)
- When enabled, allow per-post schema type selection and custom schema

### R2: Per-Post Schema Type Selection

- Add meta field: `_seo_maestro_schema_type` (select)
- Available schema types:
  - `none` - No article schema
  - `Article` - General article
  - `BlogPosting` - Blog post
  - `NewsArticle` - News article
  - `Product` - Product (WooCommerce integration)
  - `Recipe` - Recipe
  - `HowTo` - How-to guide
  - `FAQ` - FAQ page
  - `Course` - Educational course
  - `Event` - Event
  - `LocalBusiness` - Local business
  - `Person` - Person profile
  - `Review` - Review
  - `SoftwareApplication` - Software/app
- Default: Auto-detect from post type (posts: Article, products: Product)

### R3: Schema Field Editor

- Add meta field: `_seo_maestro_schema_data` (object/JSON)
- UI: Dynamic form fields based on selected schema type
- Store as JSON in post meta
- Validate before saving

### R4: Recipe Schema Support

- When `Recipe` selected, show fields:
  - `name` (text, required)
  - `description` (textarea)
  - `prepTime` (duration picker, PT15M format)
  - `cookTime` (duration picker)
  - `totalTime` (calculated or manual)
  - `recipeYield` (text, e.g., "4 servings")
  - `recipeIngredient` (repeater: text lines)
  - `recipeInstructions` (repeater: HowToStep with name/text)
  - `nutrition` (object: calories, fat, protein, etc.)
  - `image` (media picker)

### R5: HowTo Schema Support

- When `HowTo` selected, show fields:
  - `name` (text, required)
  - `description` (textarea)
  - `estimatedCost` (text with currency)
  - `totalTime` (duration)
  - `supply` (repeater: text)
  - `tool` (repeater: text)
  - `step` (repeater: HowToStep with name/text/image)
  - `image` (media picker)

### R6: FAQ Schema Support

- When `FAQ` selected, show fields:
  - `questions` (repeater: Question/Answer pairs)
  - Each question: `name` (text), `acceptedAnswer` (textarea)
- Output `FAQPage` schema with all questions

### R7: Course Schema Support

- When `Course` selected, show fields:
  - `name` (text, required)
  - `description` (textarea)
  - `provider` (text: institution name)
  - `educationalLevel` (select: Beginner/Intermediate/Advanced)
  - `timeRequired` (duration)
  - `image` (media picker)

### R8: Event Schema Support

- When `Event` selected, show fields:
  - `name` (text, required)
  - `description` (textarea)
  - `startDate` (datetime picker)
  - `endDate` (datetime picker)
  - `location` (text: venue name + address)
  - `organizer` (text)
  - `offers` (object: price, currency, availability)
  - `image` (media picker)

### R9: Review Schema Support

- When `Review` selected, show fields:
  - `itemReviewed` (text: name of item)
  - `reviewRating` (number: 1-5)
  - `author` (text)
  - `reviewBody` (textarea)
  - `datePublished` (date picker)

### R10: Schema Validation

- Validate schema data before saving
- Required fields per schema type
- Format validation (dates, durations, URLs)
- Show inline error messages for invalid data

### R11: Schema Preview

- Show schema preview in editor panel
- Display how rich result may appear in Google
- Link to Google Rich Results Test with current data

---

## Acceptance Criteria

1. When module is disabled, only basic schema is output
2. Schema type selector shows relevant options for post type
3. Recipe schema includes all required fields
4. HowTo schema includes steps as HowToStep objects
5. FAQ schema outputs valid FAQPage
6. Invalid schema data shows inline errors
7. Preview shows approximate rich result appearance
8. Schema validates with Google Rich Results Test

---

## Implementation Notes

- Reference: Rank Math `includes/modules/schema/` directory
- Extend existing `SchemaOutput` class
- Use `wp_json_encode()` for schema output
- Duration format: ISO 8601 (PT15M = 15 minutes)
- Test all schema types with Google Rich Results Test
- Consider using `spatie/schema-org` PHP package for type safety
