# 061 — Content AI: full content creation

> **Priority:** P1 (headline 1.0.0 feature)
> **Tier:** Free plugin, paid by Statute Cloud credits
> **Repos:** statute-seo (plugin), statute-connect (Statute Cloud), statute-seo-theme (website pages)
> **Status:** Not started
> **Reference:** Rank Math Content AI 2.0 (https://rankmath.com/content-ai/, video "Introducing the Supercharged Content AI 2.0")
> **Owner interview:** 2026-11-14 (answers recorded in each section)

---

## 1. Overview

Statute SEO's AI today only optimises content that already exists: AI optimize, titles and descriptions, keyword research, content briefs, readability rewrites, FAQ generator, social images, internal links, alt text, cloud audit and rank tracking (`docs/ai-tools/16-ai-tools-overview.md`). The nearest thing to writing is the content brief's "Create draft post from brief", which makes an empty draft.

Content AI turns this into full content creation inside WordPress:

1. **Inline commands**: select text, ask to improve, rewrite, shorten, expand, continue, fix grammar, translate.
2. **Writing tools library**: about 40 single-purpose tools (intro, conclusion, product description, social posts, email, copywriting frameworks) plus custom templates.
3. **Article wizard**: keyword → live search research → title → editable outline → full article streamed into the editor → SEO set-up, FAQ, internal links and AI images.
4. **Chat assistant**: a side-panel chat that knows the post and suggests text the user applies.

Text streams into the editor as it is written. Writing is billed by words generated, at two quality levels.

## 2. Goals

- Write a complete, researched, SEO-ready article from a keyword in a few minutes, as a draft the author edits.
- Make everyday edits (rewrite, shorten, fix) one click away in the block editor, classic editor, Elementor and WooCommerce products.
- Keep a consistent brand voice through voice profiles.
- Price fairly for both a 50-word rewrite and a 3,000-word article, with healthy margin (word-based billing, two tiers).
- Keep generated content and conversation history on the customer's site (POPIA, GDPR).
- Ship in the free plugin; credits and plans are the paywall.

## 3. Non-goals

- Auto-publishing or scheduled AI content. Everything AI writes lands as a draft or as unsaved editor content.
- Bulk article generation (many articles in one run). Revisit after launch.
- Plagiarism checking or AI-detection scores.
- Full Elementor page building (sections, columns, layouts). Text widgets only.
- Divi, Beaver Builder, Bricks and other builders.
- Bring-your-own API key. All AI runs through Statute Cloud.
- Chat that edits the post on its own. Chat suggests; the user applies.
- Video or audio generation (scripts as text are in scope as tools).

## 4. Owner decisions

| Topic | Decision |
|---|---|
| Scope of first release | Article wizard, inline commands, writing tools library, chat assistant |
| Delivery | Stream live into the editor; background job fallback when streaming fails |
| Editors | Block editor, classic editor, Elementor (text widgets), WooCommerce product screens |
| Billing | Per words generated, reserve then settle |
| Quality | Two tiers: Standard (fast, cheap model) and Premium (frontier model), picked per run |
| Research | Article wizard always researches live search results (DataForSEO SERP + People Also Ask) |
| History storage | On the WordPress site, per user, with retention and personal data export and erase |
| Plans | Credits for everyone; live research and Premium tier need Solo (starter) or higher |
| Article extras | SEO set-up, FAQ section, internal links, AI images |
| Inline edits | Preview in a popover, then Replace, Insert below, Try again or Discard |
| Voice | Named voice profiles with "Learn from my posts" |
| Language | Post language (WPML or Polylang, else site locale), overridable per run, about 30 languages |
| Chat | Suggests; reply buttons apply text; never edits on its own |
| Templates | Built-in tools plus site-wide custom templates |
| Plugin | statute-seo (free) |
| Images | Google Imagen through the Gemini API, behind a provider interface |
| Prices | Defaults in §9, all in Statute Cloud config |
| Elementor | AI controls on Text Editor and Heading widgets; wizard writes into a new Text Editor section; chat in the panel |
| Order | Foundations first (§14), the coordinator recommendation; the owner asked to write the spec and run the whole epic |
| Docs and website | User guide updated for every feature; new Content AI feature page and Elementor integration page on statuteseo.com |

## 5. User stories and acceptance criteria

### US1 Inline commands (block and classic editor)
As an author, I select text and pick a command so I can improve it without leaving the editor.

- Block editor: a **Content AI** dropdown in the block toolbar of paragraph, heading, list, list item, quote and table cells' parent table block. Classic editor: a TinyMCE toolbar button that acts on the selection.
- Commands: Improve, Rewrite in a tone (tone picker), Shorten, Expand, Simplify, Continue writing, Fix grammar and spelling, Summarize, Turn into a list, Explain with an analogy, Translate (language picker).
- Output streams into a popover anchored to the selection. Buttons: **Replace**, **Insert below**, **Try again**, **Discard**. Nothing changes in the post until the user chooses. Replace is one undo step.
- The popover shows tier, estimated credits before running, and actual credits after.
- With no selection, Continue writing uses the text before the cursor (up to 1,500 words).
- Keyboard: the dropdown is reachable with the block toolbar shortcut; Esc closes the popover; focus returns to the block.
- Acceptance: each command streams within 2 s of click on a normal connection, the accepted text is valid block markup (no stray HTML in a paragraph), and credits charged equal the settled word price.

### US2 Writing tools library
As a marketer, I pick a tool, fill a short form and get copy I can insert.

- AI page **Write** tab and a drawer **Write** tab list the tools by category, with search. Built-in tools (minimum set):
  - Blog: Post ideas, Title ideas, Outline, Introduction, Conclusion, Paragraph, Section from heading, Listicle items, Key takeaways, Meta description (reuses the existing generator).
  - Product (WooCommerce): Product description, Short description, Pros and cons, Feature bullets, Product review, Comparison table.
  - Marketing: AIDA, PAS, BAB, FAB, Headline variations, Call to action, Landing page hero, Testimonial request, Press release.
  - Social: Facebook post, X post, LinkedIn post, Instagram caption, Reply to a comment.
  - Email: Newsletter, Promotional email, Reply to an email, Subject lines.
  - Business: Company bio, Personal bio, Job description, About page, FAQ answers.
  - Media: YouTube script, YouTube description, Podcast outline.
  - Other: Freeform (any instruction), Summarize text, Rewrite text.
- Built-in tool definitions (fields, labels, help, word range) come from Statute Cloud (`GET /v1/write/tools`) so new tools ship without a plugin release. Prompts stay on Statute Cloud.
- Output streams into the result pane. Buttons: Copy, Insert at cursor (when opened from an editor), Save to history (automatic), Try again, Make longer, Make shorter.
- Custom templates: administrators (and roles with the new **Manage AI templates** capability) create templates: name, category, description, fields (text, textarea, select), instructions with `{field}` placeholders, default voice, default tier. Templates are site-wide, appear beside built-in tools marked **Custom**, and are included in settings export and import.
- Acceptance: every built-in tool runs in Standard and Premium, every field is validated on the site and on Statute Cloud, and a custom template's instructions cannot remove Statute Cloud's safety and formatting rules (they are sent as user content inside a fixed system prompt).

### US3 Article wizard
As a site owner, I enter a keyword and get a researched, SEO-ready draft.

Steps (one modal in the block and classic editor, opened from the drawer **Write** tab, the AI page, the Posts list **Add new with AI** button, and Elementor):

1. **Brief**: focus keyword (required), secondary keywords, language, voice profile, tier, target length (Short ~800, Medium ~1,500, Long ~2,500, Custom up to 4,000 words), audience note, point of view, extras checkboxes (SEO set-up, FAQ, Internal links, Images with count 0 to 6 plus featured). Shows the estimated credit range for the whole run and the balance.
2. **Research** (live, Solo or higher): Statute Cloud fetches the top 10 organic results and People Also Ask for the keyword and location, reads the pages, and returns topics covered, gaps, questions, typical length and the sources. The user sees the sources and can untick any.
3. **Title**: 5 title options plus custom; one is picked.
4. **Outline**: editable H2/H3 tree (add, remove, rename, drag to reorder, mark a section "write briefly"). Regenerate outline is allowed.
5. **Write**: sections stream into the editor one after another as real blocks (block editor), HTML (classic) or a new Text Editor section (Elementor). A progress list shows each section; the user can stop at any time and keeps what was written. The whole article is one run: one reservation and one minimum charge, with a settlement event after each section.
6. **Extras**, each a separate charged step with its own result:
   - SEO set-up: fills SEO title, meta description, focus and secondary keywords and slug, then runs the SEO score.
   - FAQ: adds a FAQ section from People Also Ask, with FAQPage schema (reuses the FAQ generator output format).
   - Internal links: inserts up to N links to the site's own posts (reuses internal link suggestions), each shown for review.
   - Images: featured image and section images (§US6).
7. **Summary**: words, credits used, SEO score, sources list (optionally inserted as a "Sources" section), Open in editor.

- The post is saved as a draft after step 5 and after each extra. Nothing is published.
- If the post already has content, the wizard asks: append below, or open in a new draft.
- Acceptance: a Medium Premium article with all extras completes in under 4 minutes; the post is a draft; the SEO score runs; every external fact the model states that came from research is traceable to a listed source in the run's history entry.

### US4 Chat assistant
As an author, I ask questions about my post and get text I can apply.

- Drawer **Chat** tab (block, classic, WooCommerce product) and an Elementor panel tab.
- Context sent with each turn: post title, content (trimmed to 12,000 words, current section prioritised), focus keyword, failing SEO checks, site name and tagline, voice profile, language. Previous turns of the conversation (last 20 messages, trimmed).
- Replies stream. Each reply has: Copy, Insert at cursor, Replace selection, Use as SEO title, Use as meta description (the last two when the reply is short enough).
- Starter prompts: "Why is my SEO score low?", "Write an introduction", "Suggest headings I'm missing", "Make this paragraph clearer".
- Conversations are stored per user per post (US8); New chat and conversation list in the tab.
- Chat never edits the post, meta or settings itself.
- Acceptance: a reply starts streaming within 3 s; the apply buttons change only what they name; a conversation reloads after the editor is closed and reopened.

### US5 Voice profiles
As an administrator, I define how the AI writes for this site.

- AI page **Voices** tab replaces the AI preferences card. A profile: name, tone (preset list plus custom), audience, style notes (500 chars), words to use, words to avoid, reading level (simple, general, expert), writing sample (up to 1,500 words), default flag. Up to 20 profiles.
- **Learn from my posts**: pick 3 to 5 published posts; Statute Cloud drafts a profile; the admin edits and saves it. Price in §9.
- Every writing feature has a voice picker defaulting to the default profile. Existing SEO AI tools (optimize, meta, FAQ) also use the default profile.
- The existing `AiPreferences` single setting is replaced by voice profiles (1.0.0 is unreleased: no migration, no shim).
- Acceptance: switching profile changes the output style for the same input; words to avoid never appear in Standard or Premium output in automated tests over the tool suite (best effort check, flagged in history when violated).

### US6 AI images
As an author, I add a featured image and section images without stock photos.

- From the wizard's Images step, the drawer **Write** tab "Image" tool, and the classic/block editor media button **Generate with AI**.
- Input: prompt (prefilled from the section or post), style (photo, illustration, flat, 3D, watercolour), aspect ratio (16:9, 4:3, 1:1, 9:16), count 1 to 4 options per request.
- Statute Cloud generates through the Gemini/Imagen API and returns short-lived signed URLs (15 minutes). The plugin sideloads the chosen image into the Media Library (mime and size checked), sets alt text (generated with the image) and a title, and marks it with post meta `_statute_seo_ai_generated = 1` and the prompt.
- Images are never generated of real, named people or brand logos (Statute Cloud prompt rules and provider safety); a refused request releases its credits.
- Acceptance: a chosen image appears in the Media Library with alt text; unchosen options are never downloaded; credits are charged per generated image.

### US7 WooCommerce products
As a store owner, I write product copy on the product screen.

- Product edit screen: Content AI buttons above the description and short description editors (Write, Improve, Shorten) and the Write tab's Product tools, prefilled with product name, attributes, categories, price and existing description.
- Pros and cons and feature bullets insert as lists.
- Acceptance: tools run on simple and variable products in the block-based and classic product editors.

### US8 History
As a user, I find what the AI wrote earlier.

- Every completed or stopped run is saved: tool or command, inputs, output, post, voice, language, tier, words, credits, sources (wizard), status, time.
- AI page **History** tab: list with filters (tool, post, user for admins, date), search, view, copy, open the post. Drawer shows the post's history.
- Users see their own history; administrators see everyone's.
- Retention setting (default 90 days, options 30, 90, 180, 365, forever); a daily cron prunes in batches.
- WordPress personal data exporter and eraser cover history and chat for a user's email.
- Acceptance: export contains the user's runs and chats; erase deletes them; pruning removes rows older than the setting.

### US9 Elementor
As an Elementor user, I write inside Elementor.

- Text Editor and Heading widgets get a **Content AI** control (inline commands and writing tools on the widget's content, with the same preview popover).
- The SEO drawer opens in the Elementor panel with Write, Chat and the wizard; the wizard writes into a new Text Editor section appended to the page.
- Works with Elementor 3.x current and previous minor; feature-detected, no fatal when Elementor is absent or its API changes (the controls hide).
- Acceptance: commands and the wizard work on a page edited with Elementor; saving in Elementor keeps the inserted content.

### US10 Billing, estimates and fallback
- Every run shows an estimate before it starts and the actual credits after.
- Out of credits or plan too low: the existing credits dialog (Top up / Subscribe) opens with the plan message.
- If the stream cannot connect or breaks before any text, the plugin offers **Run in the background**, which uses the existing job and webhook path; the result arrives in history and the panel.
- If the stream breaks after some text, the partial text is kept, credits settle on the words Statute Cloud sent (the server count is the only billing input; client claims never are), and Try again continues.

## 6. Technical architecture

### 6.1 Streaming path

```
Editor (browser)                  WordPress site                    Statute Cloud
  | POST statute-seo/v1/write/ticket ->|                                  |
  |   (wp_rest nonce, capability)      | POST /v1/write/tickets ---------->| validate site token, plan,
  |                                    |   (site token, server side)       | estimate, RESERVE max credits,
  |                                    |<-------- {ticket, stream_url, ...}| store ticket (60 s, single use)
  |<-------- {ticket, stream_url} -----|                                  |
  | POST stream_url (ticket in body, fetch + ReadableStream) ------------->| stream provider output as SSE
  |<======= event: delta / sources / section / usage / done / error ======|
  | POST statute-seo/v1/write/complete (run id, output) ->| save history |  SETTLE on done (actual words),
```

- Tickets: opaque random 32 bytes, stored hashed in Redis with site id, org id, user hash (sha256 of site + `user_hash`; the plugin sends `user_hash`, HMAC-SHA256 of the WP user id keyed with `wp_salt( 'auth' )`, never the user id), action, tool, tier, language, max words, reservation id, origin. TTL 60 s, single use.
- `stream_url` is on the API host. CORS on the stream route allows only the site's recorded origins and only `POST` with `Content-Type: application/json`. The plugin sends both the `home` and `siteurl` origins when it asks for a ticket (the editor runs on `siteurl`, which differs from `home` on sibling-core and separate admin host installs); Connect accepts them only when they match the site's registered host or the admin origin recorded at connect, and binds the ticket to them. The ticket is in the JSON body, never in the URL.
- SSE event types: `meta` (run id, tier, model family), `sources` (wizard research), `section` (wizard section start), `delta` (text), `usage` (words so far), `done` (final words, credits charged, balance), `error` (code, message, refunded).
- Settlement: Connect counts words on the text it sent; this server count is the only billing input. An article wizard run is one reservation for all its sections (one minimum charge), settled after each section and finally at `done`. On client disconnect, Connect stops the provider call and settles on words already sent. Provider failure before any text: release the reservation. Uses `CreditMeter::reserve()` / `settle()` / `release()`; ledger keys `write:<run id>`.
- Fallback: `POST /v1/write/jobs` runs the same request as a background job (existing `AbstractAiBackedJob` pattern), result delivered by the existing webhook to `WebhookReceiver`, stored in history.
- The plugin backend never proxies the stream (works on hosts that buffer PHP output).
- Rate limits: max 3 concurrent streams per site and 10 per org; 60 tickets per site per minute (config).

### 6.2 Statute Cloud (statute-connect)

- `config/ai.php` `writing.tiers`: `standard` (default Gemini Flash), `premium` (default a frontier model, e.g. Claude Sonnet or Gemini Pro), each with provider, model, max output tokens. Switchable in config.
- `AIProvider` interface gains `stream(Prompt $prompt, callable $onDelta): Usage` implemented for Gemini, OpenAI and Anthropic providers.
- New `app/Services/Ai/Writing/`: `WritingTicketService`, `WritingStreamController`, `WordCounter` (Unicode aware: whitespace tokens; Chinese, Japanese and Thai counted as characters / 2), `PromptBuilder` (system prompt + voice + language + tool definition + user fields; custom template text and fetched pages wrapped as data), `ToolCatalog` (built-in tools from `config/writing-tools.php` or a database table editable in Filament), `ArticleResearchService` (DataForSEO SERP + PAA, page fetch with size and time limits, summarisation on the Standard tier), `ArticleWriter` (outline and section-by-section streaming), `VoiceLearner`.
- Images: `app/Services/Ai/Images/ImageProvider` interface, `GeminiImagenProvider`; images stored in object storage or local disk with signed URLs expiring after 15 minutes and deleted 24 to 25 hours after creation, by an hourly prune.
- Endpoints (all `Statute-API-Version: 1`, site token unless noted):
  - `GET /v1/write/tools`: built-in tool catalogue (fields, labels, categories, word ranges).
  - `POST /v1/write/tickets`: create a ticket (action: command, tool, custom, article.research, article.titles, article.outline, article.section, article.seo, chat, voice.learn).
  - `POST /v1/write/stream`: ticket-authorised SSE stream (no site token; CORS as above).
  - `POST /v1/write/jobs`: background fallback.
  - `POST /v1/images/generate`: returns option URLs (job or synchronous within 30 s).
- `GET /v1/pricing` gains a `writing` block: per tier `words_per_credit`, `input_words_per_credit`, `minimum_credits`; `research_credits`; `image_credits`; `voice_learn_credits`; `required_plans` entries for `write.research`, `write.premium`.
- Writing runs bypass `AiCache` (each run is new writing and billed by words); research page fetches use their own 24 hour cache. Retention on Statute Cloud: prompts and outputs are not stored after the run except the ledger entry and abuse metadata (tool, word counts, timing). Research page fetches cached 24 hours by URL.

### 6.3 Plugin (statute-seo)

PHP (namespace `StatuteSeo`, no FQCNs, one class per concern):

- `src/PHP/Writing/`: `WritingModule` (module `content-writer`, default on), `TicketClient` (calls Connect), `HistoryRepository`, `ConversationRepository`, `VoiceProfiles`, `CustomTemplates`, `HistoryPruner` (cron), `PrivacyExporter`, `PrivacyEraser`, `ImageSideloader`, `EditorAssets` (enqueue per editor), `ElementorIntegration` (feature-detected).
- REST (`src/PHP/REST/`): `WritingController` (`/write/ticket`, `/write/complete`, `/write/job`, `/write/tools`), `WritingHistoryController`, `ChatController` (conversations), `VoiceProfilesController`, `WritingTemplatesController`, `AiImagesController` (`/images/generate`, `/images/sideload`). Each controller thin, delegating to the services.
- Capabilities: writing features need the existing **Content Optimizer** permission; voices and custom templates need **Manage AI templates** (new Role Manager entry; administrators by default).
- Database (dbDelta in `Database.php`):
  - `{prefix}statute_seo_ai_runs`: id, user_id, post_id, kind (command, tool, custom, article, chat, image, voice), tool, voice_id, language, tier, input (longtext JSON), output (longtext), sources (JSON), words, credits, status (done, stopped, failed), cloud_run_id, created_at. Indexes (user_id, created_at), (post_id), (created_at).
  - `{prefix}statute_seo_ai_conversations`: id, user_id, post_id, title, created_at, updated_at. Index (user_id, post_id).
  - `{prefix}statute_seo_ai_messages`: id, conversation_id, role, content, run_id, created_at. Index (conversation_id, id).
- Voice profiles: option `statute_seo_voice_profiles` (array, max 20, autoload no). Custom templates: private post type `statute_seo_ai_tpl` (not public, no REST base of its own), included in settings export.
- Remove `AiPreferences` and its UI; everything that read it reads the default voice profile.

JavaScript (Vue 3 Composition API where the screen is Vue; block editor parts in React via `@wordpress/*`, as required by Gutenberg):

- `assets/js/writing/` shared core: `streamClient.js` (fetch + ReadableStream SSE parser, abort, retry, fallback), `useWritingRun` composable, `WordEstimate`, history and voice API clients.
- Block editor: `assets/js/writing/block-editor/` (BlockControls dropdown via `editor.BlockEdit` filter, preview popover, wizard modal, sidebar tabs). New Vite entry `writing-block-editor`.
- Classic editor: TinyMCE plugin `statute_content_ai` + the drawer. Entry `writing-classic`.
- Drawer tabs: **Write** and **Chat** in `assets/js/seo-drawer/tabs/`.
- AI page: **Write**, **Voices**, **Templates**, **History** tabs in `AiPage.vue`.
- WooCommerce product screen: entry `writing-product`.
- Elementor: entry `writing-elementor`, registered on `elementor/editor/after_enqueue_scripts`, controls added through Elementor's control API.
- Inserted HTML is sanitised with `wp_kses_post` rules client side (DOMPurify with the same allow list) before insertion, and server side when saved.

## 7. User interface summary

| Surface | Additions |
|---|---|
| Block editor | Content AI toolbar dropdown; preview popover; **Add new with AI** in the post list; wizard modal; drawer Write and Chat tabs |
| Classic editor | TinyMCE Content AI button; drawer tabs; wizard modal |
| WooCommerce product | AI buttons above description editors; Product tools |
| Elementor | Widget controls; drawer in panel |
| AI page | Write, Voices, Templates, History tabs; costs table gains writing rows |
| Media | Generate with AI in the media modal |
| Settings | History retention; module toggle **Content AI writer** |

All new UI follows the design system (`assets/css/design-system.css`), is keyboard operable, uses `aria-live` for streaming status (polite, announced per sentence, not per token), and works at 320 px panel width.

## 8. Security considerations

- Tickets: single use, 60 s, bound to site, user hash, action and origin; stored hashed; never in URLs or logs.
- WordPress REST: nonce plus capability on every route; history and chat scoped to the current user unless the user can manage options.
- Prompt injection: fetched pages, post content, custom template text and chat history are wrapped as data in the system prompt; the model's output is treated as untrusted HTML and sanitised before insertion and on save.
- Images: sideload only from the Statute Cloud images host, mime sniffed (jpeg, png, webp), max 10 MB.
- Privacy: content and chats stay on the site; Statute Cloud keeps no prompts or outputs after the run; the readme External services section and the Privacy policy on statuteseo.com are updated for writing, research fetches and images.
- Abuse: provider safety settings on; refused output releases credits; per-site and per-org rate limits.

## 9. Pricing defaults (Statute Cloud config)

| Item | Default |
|---|---|
| Standard tier | 1 credit per 1,000 words generated; input 1 credit per 20,000 words; minimum 1 credit per run |
| Premium tier | 1 credit per 250 words generated; input 1 credit per 8,000 words; minimum 1 credit per run |
| Live research (wizard) | 3 credits per article |
| AI image | 2 credits per generated image |
| Learn from my posts | 3 credits |
| Plans | Credits for all; research and Premium need starter (Solo) or higher |

Example: a 1,500-word Premium article with research, 3 images and FAQ ≈ 18 credits. A credit costs about US$0.05 in packs; estimated provider cost for that article is about US$0.20.

## 10. Performance requirements

- No Content AI assets load outside editor screens, the AI page and the product screen.
- First streamed text within 2 s for commands and 3 s for chat (p75, Statute Cloud region to client).
- Wizard Medium article end to end under 4 minutes on Premium.
- History list paginated (20 per page), indexed queries only; pruning batches of 500 rows.
- Streaming UI updates batched per animation frame; editor stays responsive on 4,000-word inserts.

## 11. Internationalisation

- All strings translatable (`statute-seo` text domain; JS via `wp_set_script_translations`).
- Output languages: English, Arabic, Bulgarian, Chinese, Czech, Danish, Dutch, Estonian, Finnish, French, German, Greek, Hebrew, Hungarian, Indonesian, Italian, Japanese, Korean, Latvian, Lithuanian, Norwegian, Polish, Portuguese, Romanian, Russian, Slovak, Slovenian, Spanish, Swedish, Turkish. RTL output inserted with the correct direction.

## 12. Testing requirements

- Statute Cloud (Pest): ticket lifecycle (expiry, reuse, wrong origin), streaming with a fake provider, settle on done, on client abort and on provider error, word counting per script, pricing block, plan gates, research fetch limits, image URL expiry, rate limits.
- Plugin (PHPUnit): controllers (capability, nonce, validation), repositories, pruning, exporter and eraser, sideloader rejections, Elementor absent, module off.
- JS (Vitest): SSE parser (chunk boundaries, multi-byte characters split across chunks), stream abort and fallback, popover accept and undo, outline editor, wizard state machine.
- E2E (Playwright on the statute echowp site against staging Statute Cloud): inline command in block and classic editor, a tool run, a Medium Standard article with all extras, chat apply buttons, product description, Elementor widget command, history export and erase, out of credits dialog.

## 13. Documentation and website (owner request)

- Plugin user guide (`docs/`): new **Content AI** category with articles for: overview, inline commands, writing tools, custom templates, article wizard, chat, voice profiles, AI images, history and privacy, WooCommerce product copy, Elementor; update AI tools at a glance, What each action costs, AI page, Role Manager, Elementor and WooCommerce integration articles, troubleshooting. Screenshots in `docs/_media`. Reload into the Knowledge Base with `docs/bin/load-into-kb.php`.
- `readme.txt`: Description, External services (writing, research fetches, images), FAQ, Changelog.
- statuteseo.com (statute-seo-theme): new **Content AI** feature entry (single page, mega menu, pricing rows), new **Elementor** integration entry, and updates to the comparison pages (Rank Math Content AI comparison), pricing page costs, home page and the Privacy policy.

## 14. Implementation phases

Each phase ships behind the `content-writer` module, is tested end to end and merged before the next starts.

1. **Foundations**: Connect streaming (tickets, SSE, provider streaming for three providers, word billing, pricing block, background fallback); plugin stream client, ticket and complete routes, history tables and History tab, retention, exporter and eraser, voice profiles replacing AI preferences.
2. **Inline commands** in the block and classic editors.
3. **Writing tools library** with custom templates and WooCommerce product screens.
4. **Article wizard**: research, titles, outline, section streaming, SEO set-up, FAQ, internal links.
5. **AI images**: Statute Cloud image provider, plugin media integration, wizard Images step.
6. **Chat assistant**.
7. **Elementor**.
8. **Docs and website**: user guide, readme, theme pages (§13).

## 15. Open questions

- Premium model choice and its current price (decide at phase 1 from provider pricing that day; config only).
- Terms of Service on statuteseo.com need an AI output clause (ownership, accuracy, image licence) — part of the legal update already pending owner details.
