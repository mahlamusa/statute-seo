# 062 — AI images that show the subject, and designed social images

> **Priority:** P1 (ships in 1.0.0; images are a headline Content AI feature and current results look broken)
> **Tier:** Free plugin, paid by Statute Cloud credits
> **Repos:** statute-connect (Statute Cloud), statute-seo (plugin), statute-seo-theme (docs and website copy)
> **Status:** Not started
> **Builds on:** spec 061 (Content AI), US6 AI images
> **Owner interview:** 2026-11-15 (answers recorded in section 4)

---

## 1. Overview

Two different features produce images that look like "a screenshot of a block of text":

1. **AI images** (article wizard featured and section images, drawer Image tool, media modal "Generate with AI"). The prompt sent to the image model is little more than the article title. The wizard's featured image prompt is exactly the title (`assets/js/writing/wizard/wizardImages.js`, `imageSlots()`). Section images use "{heading}, for an article titled {title}". Statute Cloud wraps it as "Make a digital illustration. <request>{title}</request>" (`app/Services/Ai/Images/ImagePromptBuilder.php`). Given only a title, the model often just draws the title as lettering.
2. **Social images** (the 1200×630 share card). Attachment 303 on the statute test site is one of these. Statute Cloud renders the HTML templates with headless Chrome (Browsershot) when it can and otherwise falls back to `GdRenderer`. Chrome is not installed on staging, and Browsershot is not even a Composer dependency, so every card comes from the fallback: a gradient with the title in GD's built-in bitmap font, and an excerpt cut mid-word ("Proper moisture man"). Staging also has no system fonts installed.

This spec makes AI images depict what the article or the user describes. By default that is a scene with no text, with an optional designed **title poster**. It also replaces the social image renderer with a PHP renderer that sets the title properly over a real picture.

Example: for "Watering a Raised Vegetable Garden: The Complete Guide", the default featured image is a photo-like scene of a raised vegetable bed being watered. It is not the words on a coloured background.

## 2. Goals

- Every AI image depicts a concrete subject taken from the user's description or the article's context. This works from minimal input (a title only, or three words).
- No unwanted text in images by default; text appears only in Poster mode, shortened and spell-checked.
- Consistent look per site through a house style.
- Social images look designed: real fonts, word wrapping, brand colours, logo, over the featured image or an AI background.
- Same prices as today for AI images (2 credits per image). Template social renders become free. Statute Cloud is not strained (section 10).

## 3. Non-goals

- Editing or inpainting existing images, and image-to-image.
- Depicting a WooCommerce product itself (lifestyle scenes only; see US4).
- Real, named or recognisable people, and brand logos (unchanged rules).
- Video, GIF or animated images.
- Headless Chrome on Statute Cloud servers (removed; see US6).

## 4. Owner decisions (2026-11-15)

| Topic | Decision |
|---|---|
| Scope | Both AI image prompts and social images. |
| Who writes the prompt | Statute Cloud, with a text-model step (the standard writing model) that turns context into a visual brief. |
| Price of the prompt step | Included in the image price (2 credits per image, unchanged). |
| Default look | A scene with no text. Option: **Title poster** (the title designed into the artwork). |
| Typed descriptions | Enhanced by the prompt step, with a **Use my words exactly** opt-out. |
| Showing the prompt | **Prompt used** shown under each image, editable; an edited prompt is used exactly; stored in History. |
| Social image | The featured image (or an AI background when there is none) with the title set by a template: real fonts, wrapping, brand colours, logo. |
| Social image with no featured image | Offer "Make a background image (2 credits)" or "Plain branded background". Nothing is charged without the click. |
| Social renderer | PHP (GD with FreeType) with bundled open-licence fonts. Browsershot and the Blade templates are removed. The three template names (gradient, overlay, minimal) stay, redesigned. |
| Social render price | Template renders become **free** on every plan (today 1 credit, Solo and up). AI backgrounds cost 2 credits, after a click. |
| Automatic update | Re-render the social image for free when the title or featured image changes. Never make a new AI image without a click. A social image the owner chose manually or edited stays. |
| House style | AI page › Images settings: default style, optional mood or colour notes, "use brand colours". The wizard and tools start from it; it can be changed per image. |
| WooCommerce products | Lifestyle or context scenes only; never depict the product itself; the UI says so. |
| Poster text | Shortened to about 8 words. Statute Cloud reads the text back with the vision model; on a mismatch it retries once, then returns the image with a "text may be misspelt" warning. Charged once. |
| Language | Alt text and poster text follow the post language (the same rule as Translate). The internal image prompt is always in English. |
| Milestone | 1.0.0. |
| Social image template (2026-11-16) | Chosen per post in the Social image panel: Gradient, Minimal or Overlay (Overlay only over a background image). It starts at the site template from the AI page, or Overlay over an image. |
| Social image preview (2026-11-16) | Create shows a preview; nothing is added to the Media Library or set as the Facebook or Twitter image until **Use this image**. **Discard** drops it. The automatic re-render keeps updating the image directly. |
| First publish (2026-11-16) | No social image is made automatically on publish. Social images are made only by a click, and kept up to date after that. |

## 5. User stories and acceptance criteria

### US1 Prompts from context (Statute Cloud)
As an author, I get an image of what my article is about even when I give only a title.

- `POST /v1/images/generate` accepts a `context` object as well as, or instead of, `prompt`:
  - `title`, `focus_keyword`, `excerpt` (up to 120 words), `section_heading` and `section_text` (up to 150 words, for section images), `post_type`, `language`, `product` (name, categories, short description, for products).
  - Limits are enforced and every field is untrusted data.
- A prompt-writer step (the standard writing model, a single short call) returns a **visual brief** of 40–90 words in English. The brief covers the subject, setting, composition, lighting and mood, and adds "no text, letters, signs or watermarks" unless the mode is `poster`.
- The brief is checked against the existing rules (no real people, no logos). The prompt writer may return REFUSED, which releases the credits.
- The brief is returned in the response (`prompt_used`) and logged in `image.run` (word count only, not the text).
- **Acceptance:**
  - With context `{title: "Watering a Raised Vegetable Garden: The Complete Guide"}` and no prompt, the brief describes a raised vegetable bed being watered and contains no instruction to show the title.
  - Ten sample titles (fixture list, including "how to", listicles and abstract topics such as "Understanding Compound Interest") produce briefs with a concrete visual subject. This is checked in a Pest test with the model faked, and in a manual review of real outputs recorded in the PR.

### US2 Typed descriptions and the prompt used (plugin + Statute Cloud)
As an author who types a description, I get a better image, but can still be exact.

- The image tool, the media modal and the wizard's Try again send the user's text as `prompt` plus the post `context`. The prompt writer expands it, keeping every element the user asked for.
- A **Use my words exactly** checkbox (`exact: true`) skips the prompt writer. The text is sent with only the style and mode lines added.
- Under each generated option, a collapsed **Prompt used** shows `prompt_used`. Editing it and choosing Try again sends it with `exact: true`.
- History stores the prompt used with the run (the history input already holds the user's prompt).
- **Acceptance:**
  - "a dog" becomes a detailed brief that still depicts a dog.
  - With Use my words exactly, Statute Cloud's model input contains the user's text verbatim (Pest).
  - The Prompt used text is shown and is editable.

### US3 Scene or Title poster
As an author, I choose between a picture of the topic and a designed title poster.

- `mode`: `scene` (default) or `poster`.
- In poster mode, the prompt writer shortens the title to at most about 8 words in the post language (keeping the meaning). It describes a designed poster with that exact text, legible typography, and an illustration of the topic.
- Statute Cloud reads the text in the generated image back with the vision model and compares it, ignoring case and punctuation.
  - On a mismatch it retries once.
  - If it still does not match, it returns the image with `text_check: "mismatch"`, and the UI shows "The text in this image may be misspelt. Try again or use Scene."
- Credits are charged per returned image. A retry inside the request is not charged.
- **Acceptance:**
  - Poster requests return `poster_text` and `text_check` (`match`, `mismatch` or `skipped`).
  - A faked mismatch triggers exactly one retry and charges once (Pest).

### US4 WooCommerce products: lifestyle scenes only
- When `post_type` is `product` (or the request comes from the product screen), the prompt writer is told to depict the setting or use, never the product itself. Example: for a ceramic mug, "a cosy breakfast table with morning light", without the mug as the subject.
- The product screen's image tool shows: "AI images show the setting your product is used in, not the product itself. Use your own photos for the product."
- **Acceptance:** for a product context, the brief's subject is not the product name (Pest with a faked model, and a manual review).

### US5 House style (plugin)
- AI page › **Images** settings (the `manage_options` capability; editors use it but cannot change it):
  - default style (photo, illustration, flat, 3D, watercolour);
  - optional style notes (up to 200 characters, for example "warm natural light, earthy colours");
  - **Use brand colours** (reads the social image brand colours).
- Every image request sends `house_style`: `{notes, brand_colors[]}`. The style field in the tools defaults to the house style.
- **Acceptance:** with notes set, the request carries them, and the prompt writer includes them unless the user's own description contradicts them (Pest and Vitest).

### US6 Social image renderer (Statute Cloud)
- A new PHP renderer, built on GD with FreeType (available on staging: GD 2.3.3 with FreeType, PNG, JPEG and WebP; no Imagick), replaces `BrowsershotRenderer`, `GdRenderer`, the Blade templates and the resolver. There is a single renderer and no fallback chain.
- Bundled fonts under `resources/fonts/` with their OFL licences: Inter (Regular, SemiBold, Bold) and one display serif (for example Playfair Display), with Latin, Latin Extended and Cyrillic coverage. Noto Sans is used for other scripts (Greek, Vietnamese).
  - When a glyph is missing, the renderer switches to the fallback font, and never draws tofu boxes.
  - Right-to-left and CJK titles fall back to the `minimal` layout, with a Noto font for the script, or are listed as a known limitation in the docs if not supported in 1.0.0. The PR states which.
- Layout:
  - real word wrapping, with no word ever cut;
  - at most 3 title lines, auto-sized from about 64 px down to 40 px, with an ellipsis only after a whole word;
  - an optional site name or domain line;
  - a logo (PNG, JPEG or WebP; SVG is not supported in GD, so it is rasterised by the plugin or skipped);
  - a dark gradient over a photo to keep text contrast at WCAG AA or better;
  - brand colours applied to the accent bar and the plain background.
- Templates:
  - **overlay**: photo, darkening gradient and title. This is the default when there is a background image.
  - **gradient**: brand-colour gradient and title. This is the default with no image.
  - **minimal**: solid colour, title and logo.
- Output is JPEG at quality 85, 1200×630.
- **Acceptance:**
  - Golden-image tests (perceptual hash within a tolerance) for each template with a short title, a long title, an accented title and no logo.
  - No text overflows the safe area.
  - Rendering attachment 303's post gives a wrapped title in Inter over a gradient (or the featured image), with no cut words.

### US7 Social image flow (plugin)
- The Social image panel (Social tab of the SEO panel) chooses the background source:
  - **Featured image** (default when set);
  - **AI background**, with "Make a background image (2 credits)", which runs the US1 scene image at 16:9 from the post context and is cropped to 1.91:1. Making it needs the Content Optimizer capability (`statute_seo_optimizer`) or `manage_options`, as other AI images do, as well as editing the post and uploading files;
  - **Plain branded background**.
- **Template** select: Gradient, Minimal or Overlay. Overlay is offered only when the background is an image. The template starts at the site template from the AI page, or at Overlay over an image. A saved Overlay without a background image falls back to the site template.
- **Preview before saving**: **Create social image** renders (free) and shows the result as a preview from its Statute Cloud URL. Nothing is added to the Media Library and the Facebook and Twitter images are unchanged.
  - **Use this image** imports the preview into the Media Library, sets it as the Facebook and Twitter image (after a confirm when the post has an image the owner set), and saves the background and template for the post.
  - **Discard** drops the preview; the background and template saved for the post stay.
  - Changing the background or template while a preview shows renders a new preview (free). An AI background is never made without its own click.
  - Statute Cloud needs no change: render URLs are public, unsigned `https` URLs on its `public` disk, kept for 30 days after the last read (`OG_IMAGE_STALE_AFTER_DAYS`, `docs/operations/social-images.md`). An expired preview fails on **Use this image** with a plain message, and Create makes it again.
- **No automatic social image on first publish.** Social images are made only by a click. After that they are kept up to date.
- Free re-render: only for a published post whose Facebook or Twitter image is a generated social image (one imported from Statute Cloud). It runs on `wp_after_insert_post` (after the post and its meta are saved; not on autosave or revisions) when the title, background image, template, brand colours, logo or site name changed since the last render. A social image set manually (uploaded, picked or pasted) is never replaced; a re-render replaces only the fields that hold a generated image. The trigger is debounced: the request is queued with Action Scheduler, sent 10 s after the last change, and only once per post at a time. The re-render imports its image directly, with no preview, using the background and template saved for the post.
- An AI background is kept as the post's `_statute_seo_social_background` attachment and reused by later renders, so they stay free. A newly made one is kept apart (`_statute_seo_social_background_new`) and previews are drawn over it; it replaces the one in use only when a preview over it is used, so making it never changes the image in use.
- **Acceptance:**
  - Create shows a preview; the Media Library and the Facebook and Twitter images are unchanged until Use this image.
  - Use this image sets the Facebook and Twitter image and saves the template and background; Discard leaves them as they were.
  - Changing the template while a preview shows renders a new preview without a charge.
  - Publishing a post with no generated social image makes none.
  - Changing the title and updating a post that uses a generated social image replaces it without a charge.
  - Saving with no change sends no request.
  - With no featured image, nothing is charged until "Make a background image" is clicked.

### US8 Alt text and language
- Alt text is generated with the image in the post `language` (the PostLanguage rules from spec 061: Polylang, WPML, Bogo or the site locale).
- Poster text is in the same language.
- The visual brief is always in English.
- **Acceptance:** with `language: "de"`, alt text and poster text are German and the brief is English (Pest with a faked model).

## 6. Technical architecture

### 6.1 Statute Cloud
- `ImageRequest`: add `context` (value object), `mode` (`scene` or `poster`), `exact` (bool), `houseStyle` (notes, colours) and `language`.
  - Validate in a form request; `prompt` becomes optional when `context.title` is present.
- `ImageBriefWriter` (new): one call to the standard writing model, with a system prompt that holds the rules and the per-mode, per-post-type instructions. The data goes in a tagged block, as the writing actions do.
  - It returns `{brief, poster_text?, refused}`.
  - It is skipped when `exact` is true.
  - Its timeout is 15 s, inside the 85 s image budget from statute-connect#257. The image call gets what remains, and the whole request stays under 90 s.
- `ImagePromptBuilder`: builds the image model input from the brief, style, mode and house style; keeps the REFUSED rule and the alt-text line (in `language`).
- `PosterTextCheck` (new): one vision-model call per poster image that reads the text; compares normalised strings; allows one retry.
- `ImageGenerationService`: orchestrates the brief, the image or images (parallel, as now), the poster check and the charge per returned image. The response adds `prompt_used`, `mode`, `poster_text` and `text_check`.
- Social images:
  - `app/Services/OgImage/Renderers/PhpRenderer.php` (new) and `OgImageLayout` (wrapping, sizing, safe area);
  - fonts in `resources/fonts`;
  - remove `BrowsershotRenderer`, `GdRenderer`, `ImageRendererResolver`, `resources/views/og-image/*` and their config keys;
  - the `og_image` action price becomes 0, and the `og_image` entry in `required_plans` is removed;
  - the cache key (hash of title, excerpt, template, brand, background URL and size) is unchanged.
- Rendering runs on the queue (Horizon `og-images`). The API returns `202` with a job id when it is not cached, or `200` with the URL when it is. The plugin polls, as the other jobs do. **This replaces today's inline render with an 8 s timeout.**
- Deployment: add fonts to the repo; update `deploy/provision.sh` (a Horizon queue for `og-images`); remove any Chrome or Puppeteer steps; and document in `docs/operations/` (owner rule: every manual server change goes into the provisioning scripts or docs).

### 6.2 Plugin
- `assets/js/writing/wizard/wizardImages.js`: slots send `context` instead of a title string.
  - Featured: title, keyword, excerpt or intro.
  - Section: heading, section text and title.
- `imagesApi.js` and `src/PHP/Writing/ImageGenerator.php`: pass `context`, `mode`, `exact`, `house_style` and `language`; return `prompt_used`, `poster_text` and `text_check`.
- `ImageGenerateRequest` (PHP): validates the new fields, and adds the post context on the server from `post_id` (title, keyword, excerpt and post type), so the browser does not have to send article text.
- UI:
  - Scene or Poster toggle;
  - Use my words exactly;
  - the collapsed, editable Prompt used;
  - the poster warning;
  - the product notice;
  - AI page › Images settings (house style).
- Social image:
  - `OgImageService` and `OgImageController`: the background source and template choice, the preview (`OgImagePreview`, with Use this image and Discard), the free re-render hook on `wp_after_insert_post` (published posts whose social image is a generated one; not revisions or autosave) with a debounced Action Scheduler job, the "manual image wins" rule, and job polling;
  - `OgImageRequestBuilder` sends WordPress's `large` image size URL (about 1024 px) as the background, never the full-size original (section 10).

## 7. User interface summary
- Image tool, media modal and wizard Images step:
  - Style (defaults to the house style), Shape, **Scene / Title poster**, description, **Use my words exactly**, Generate;
  - each option shows **Prompt used** (collapsed, editable) and, for posters, the text check result.
- Social image panel:
  - Background (Featured image, AI background (2 credits, after a click), Plain branded background);
  - Template (Gradient, Minimal, Overlay; Overlay only over a background image);
  - **Create social image** shows a preview, with **Use this image** and **Discard**; changing the background or template while a preview shows makes a new one;
  - the social image in use, while it is the Facebook or Twitter image;
  - a note that social images are made only by a click, never on publish, and that once used the image updates for free when the title or featured image changes and the published post is updated; an image the owner uploaded or picked is never replaced.
- AI page › **Images**: default style, style notes, use brand colours.

## 8. Security
- All context is untrusted. It goes in a tagged data block for both the brief writer and the image model, as in the writing actions (spec 061 §8).
- Limits on field lengths; at most 2,000 characters for the whole context.
- REFUSED rules are unchanged; a refused brief releases credits.
- Background image URLs for social images: the existing SSRF guard, size limit (10 MB) and type checks. The plugin sends only attachment URLs from its own site.
- The free re-render is rate limited per organisation (existing 60 a minute) and deduplicated by the cache key.

## 9. Pricing
- AI image: 2 credits per returned image, including the prompt brief and the poster check (owner decision). Watch the margin: the brief call and the vision check cost a fraction of a cent each with the standard model.
- Social image template render: **free**, every plan.
- AI background for a social image: 2 credits, after a click.
- The website pricing page, the AI page cost table and the docs must change: `og_image` moves from 1 credit to free.

## 10. Performance (Statute Cloud load)
Measured on staging (1 vCPU, PHP 8.3, GD 2.3.3, 2026-11-15; 20-run average, 1200×630 output):

| Step | Time |
|---|---|
| Scaling a 2048×1152 background to 1200×630, plus the darkening layer | 200 ms |
| Three lines of TrueType text | 4 ms |
| PNG encode | 52 ms |
| JPEG encode | 7 ms |
| **Total** | **about 260 ms of CPU**, 2 MB peak memory |

Requirements that follow:
- Send the `large` size background (about 1024 px wide), not the original. Scaling dominates the cost and grows with input size. Reject backgrounds over 2,560 px on the long side or 10 MB, and scale them down first if needed.
- JPEG output only.
- Target: **at most 100 ms of CPU per render** for a 1024 px background, checked by a benchmark test that runs in CI and records the time (warning, not failure, on slow runners). Document measured numbers in `docs/operations/`.
- Render on the queue (US6), never in the web request, so render bursts cannot block PHP-FPM workers (staging has 6).
- Free re-renders happen only on publish or update, debounced 10 s, deduplicated by the cache key, and capped per organisation. Expected volume is about one render per published post edit. Capacity at 100 ms is about 10 renders a second per core.
- AI image requests hold a worker for up to 90 s but use little CPU. Watch `pm.max_children` (6 on staging) under image load; this is a capacity note in the operations docs.

## 11. Internationalisation
- UI strings translatable.
- Alt text and poster text in the post language; brief in English.
- Fonts cover Latin, Latin Extended and Cyrillic. Other scripts use the Noto fallback or the documented limitation (US6).

## 12. Testing
- **Statute Cloud (Pest):**
  - brief writer: fake model, the title-only case, exact mode, poster, product, refused, timeouts;
  - poster check retry and charging;
  - request validation;
  - renderer golden images, wrapping and auto-sizing;
  - glyph fallback;
  - queue job and caching;
  - `og_image` price 0;
  - benchmark.
- **Plugin (PHPUnit and Vitest):**
  - context building (featured, section, product);
  - server-side context from `post_id`;
  - house style settings;
  - UI states (Prompt used, exact, poster warning, product notice);
  - the social image re-render hook (publish only, debounced, manual wins, no charge);
  - background source choice.
- **Manual (staging):**
  - ten real titles, saving the outputs in the PR;
  - attachment 303's post re-rendered;
  - a German post;
  - a product.

## 13. Documentation and website
- Plugin docs:
  - `docs/content-ai/08-content-ai-images.md` (scene and poster, Prompt used, Use my words exactly, house style, products);
  - the social image docs (backgrounds, free re-render, templates);
  - the AI page cost table;
  - readme.txt.
- Statute Cloud: `docs/api/openapi.yaml` (new fields and responses), `docs/operations/` (fonts, queue, performance, capacity).
- Website: Content AI page (AI images section), pricing (social images free), feature entry for social images.

## 14. Implementation phases
1. **Statute Cloud: brief writer and image request fields** (US1, US2 server side, US3, US4, US8; the poster check).
2. **Statute Cloud: PHP renderer and queue** (US6), removal of Browsershot, GD and the Blade templates, `og_image` price 0, provisioning and docs.
3. **Plugin: context, modes, Prompt used, house style** (US1–US5 client and server).
4. **Plugin: social image flow** (US7): background choice, free re-render hook, polling.
5. **Docs and website** (§13).

Phases 1 and 2 can run in parallel; 3 depends on 1; 4 depends on 2. Each phase is merged and deployed to staging and checked before the next one that depends on it.

## 15. Open questions
- Right-to-left and CJK titles on social images: full support in 1.0.0, or a documented limitation? The phase 2 PR decides from font size and effort, and reports.
- Whether the brief writer uses the standard tier model for Premium-tier image requests too (proposed: yes, since images have one price).
