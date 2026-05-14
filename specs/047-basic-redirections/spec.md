# 047 — Basic Redirections (Free Tier)

> **Priority:** P1
> **Effort:** Hard | **Est.:** 5–7 days
> **Status:** Not started
> **Depends on:** Spec 034 (requirements), Spec 032 (404 Monitor)

---

## 1. Problem

The Redirections module is registered in `ModuleRegistry` but not implemented. Users cannot manage URL redirects within Statute SEO — they need a separate plugin. This is a table-stakes feature for any serious SEO plugin.

## 2. Scope — Free vs Pro Split

This spec implements the **free-tier** redirections feature. The Pro tier will add: regex redirects, conditional redirects, redirect groups, .htaccess sync, and CSV bulk import.

### Free Tier (This Spec)
- Exact-match URL redirects (301, 302, 307, 410, 451).
- Admin page with CRUD operations.
- Redirect processing on `template_redirect`.
- Hit counting.
- Auto-redirect on slug changes.
- 404 Monitor → Redirect integration.
- Basic hit logging.
- JSON import/export of redirects.

### Pro Tier (Future Spec)
- Regex redirects with capture groups.
- Conditional redirects (by device, country, referrer).
- Redirect groups/categories.
- .htaccess sync.
- CSV bulk import/export.
- Advanced hit analytics.

## 3. Functional Requirements

See [Spec 034 Requirements](../034-redirections/requirements.md) for the full specification. This spec implements R1–R7 (core), R9 (import/export — JSON only), R11 (hit logging), R12 (auto-redirect), and R13 (404 integration).

**Deferred to Pro:** R8 (regex), R10 (.htaccess integration), R9 CSV import.

## 4. User Stories

| # | As a... | I want to... | So that... |
|---|---------|--------------|------------|
| US1 | Site admin | Create a redirect from old URL to new URL | Visitors and search engines find the right page |
| US2 | Site admin | See how many times a redirect was used | I know which redirects are active |
| US3 | Site admin | Have redirects auto-created when I change a post slug | Old links don't break |
| US4 | Site admin | Create a redirect directly from a 404 error | I can quickly fix broken URLs |
| US5 | Site admin | Export and import my redirects | I can back them up or move to another site |

## 5. Security

- All endpoints require `manage_options` capability.
- Source URLs are sanitized and validated (must start with `/`).
- Target URLs are validated via `esc_url_raw()`.
- IP addresses in hit logs are hashed for privacy.
- Hit logs auto-prune after configured retention period (default 30 days).
