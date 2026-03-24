# 020 - Instant Indexing (IndexNow)

**Priority:** P1
**Depends on:** 003 (frontend hooks in Plugin.php pattern)
**Blocks:** none

---

## Overview

Add an "Instant Indexing" admin page under SEO Maestro that integrates with the [IndexNow API](https://www.indexnow.org/) to notify search engines (Bing, Yandex, Naver, etc.) immediately when content is published, updated, or deleted. The page has 3 tabs: Submit URLs, Settings, and History.

---

## Requirements

### R1: Admin Page - Submit URLs Tab
- New submenu page: SEO Maestro > Instant Indexing
- Tab layout with 3 tabs: Submit URLs (default), Settings, History
- **Submit URLs tab:**
  - Heading: "Submit URLs" with subtitle "Send URLs directly to the IndexNow API. Learn more."
  - Large textarea: "Insert URLs to send to the IndexNow API (one per line, up to 10,000)"
  - Placeholder showing site URL example
  - "Submit URLs" primary button
  - On submit: parse textarea, validate URLs, send to IndexNow API via REST endpoint
  - Show success/error result per URL after submission
  - Footer: "Reset Options" secondary button, "Save Changes" primary button

### R2: Admin Page - Settings Tab
- **Auto-Submit Post Types:** Multiselect of public post types (Posts, Pages, Products, etc.) with "Select / Deselect All" toggle
  - Description: "Submit posts from these post types automatically to the IndexNow API when a post is published, updated, or deleted."
- **API Key:** Text input showing the auto-generated IndexNow API key (UUID format)
  - Description: "The IndexNow API key proves the ownership of the site. It is generated automatically."
  - "Change Key" button to regenerate
- **API Key Location:** Read-only URL showing where the key file is served (e.g., `https://site.com/{api-key}.txt`)
  - "Check Key" button to verify the key file is accessible
  - Description: "Use the Check Key button to verify that the key is accessible for search engines."
- "Reset Options" and "Save Changes" buttons in footer

### R3: Admin Page - History Tab
- Filter tabs: All | Manual | Auto
- "Clear History" button
- Table columns: Time (relative, e.g., "3 weeks ago"), URL, Response (HTTP status code)
- Paginated history of all IndexNow submissions
- **Response Code Help** dropdown/popover showing:
  - 200: OK - URL successfully submitted
  - 202: Accepted - submitted but key will be checked later
  - 400: Bad Request - invalid request
  - 403: Forbidden - key not found or not in file
  - 422: Unprocessable Entity - URLs don't belong to host or key mismatch
  - 429: Too Many Requests (potential spam)

### R4: IndexNow API Integration (Backend)
- Auto-generate UUID API key on plugin activation (store in `seo_maestro_settings.instant_indexing.api_key`)
- Serve key verification file at `/{api-key}.txt` via rewrite rule (returns plain text with the key value)
- Submit URLs via `POST https://api.indexnow.org/indexnow` with JSON body:
  ```json
  {
    "host": "example.com",
    "key": "{api-key}",
    "keyLocation": "https://example.com/{api-key}.txt",
    "urlList": ["https://example.com/page1", "https://example.com/page2"]
  }
  ```
- Batch up to 10,000 URLs per request (IndexNow limit)

### R5: Auto-Submit on Publish/Update/Delete
- Hook into `transition_post_status` for configured post types
- When a post transitions to `publish`, is updated while `publish`, or transitions from `publish` to any other status: auto-submit the URL to IndexNow
- Log each submission to history with timestamp, URL, response code, and source (auto/manual)
- Respect rate limiting (IndexNow recommends max 1 request per second)

### R6: REST API Endpoints
- `POST /instant-indexing/submit` - Submit URLs manually (accepts `{ urls: string[] }`)
- `GET /instant-indexing/history` - Get submission history (supports filter: all/manual/auto, pagination)
- `POST /instant-indexing/clear-history` - Clear all history
- `POST /instant-indexing/regenerate-key` - Generate new API key
- `GET /instant-indexing/check-key` - Verify key file is accessible
- All require `manage_options` capability

### R7: Key Verification File
- Serve `/{api-key}.txt` at the site root via rewrite rule
- Content: just the API key string as plain text
- Content-Type: text/plain
- This proves site ownership to IndexNow

---

## Acceptance Criteria

- [ ] Instant Indexing page loads under SEO Maestro menu with 3 tabs
- [ ] Submit URLs tab: textarea accepts URLs, submits to IndexNow, shows results
- [ ] Settings tab: post type multiselect, API key display, change/check key buttons
- [ ] History tab: table with time/URL/response, filterable by All/Manual/Auto, clearable
- [ ] Response Code Help shows all 6 status codes with descriptions
- [ ] Auto-submit fires on post publish/update/delete for configured post types
- [ ] API key verification file accessible at /{key}.txt
- [ ] History logs both manual and auto submissions with correct source label
- [ ] 0 JS errors on the page
