/**
 * Statute SEO - REST client for the universal drawer.
 *
 * Also used by the optimize scope modal on the Site Auditor page, which has
 * no drawer, so the REST URL and nonce fall back to that page app's config.
 *
 * @since 1.0.0
 */
import { withQuery } from '@/js/cloud/urls'

const config = () => window.statuteSeoDrawer || window.statuteSeoConfig || {}

const restUrl = () => {
    const base = config().restUrl || '/wp-json/statute-seo/v1/'
    return base.replace(/\/?$/, '/')
}

const nonce = () => config().nonce || ''

/**
 * Error for a failed request, carrying what handleCloudError() and
 * useJobResult() read.
 *
 * @since 1.0.0
 *
 * @param {string} message Error message.
 * @param {number} status  HTTP status.
 * @param {Object} payload Decoded response body.
 * @returns {Error} Error with `status` and `payload`.
 */
function requestError(message, status, payload) {
    const error = new Error(message)
    error.status = status
    error.payload = payload
    return error
}

/**
 * Map a drawer object type to the REST collection segment.
 *
 * @param {string} type One of 'post', 'term', 'user'.
 * @returns {string}
 */
function collection(type) {
    if (type === 'term') return 'terms'
    if (type === 'user') return 'users'
    return 'posts'
}

/**
 * Fetch SEO data for an object.
 *
 * @param {string} type Object type.
 * @param {number} id   Object ID.
 * @returns {Promise<Object>}
 */
export async function fetchObject(type, id) {
    const res = await fetch(`${restUrl()}${collection(type)}/${id}/settings`, {
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': nonce() },
    })
    if (!res.ok) {
        throw new Error(`Fetch failed: ${res.status}`)
    }
    return res.json()
}

/**
 * Save SEO data for an object.
 *
 * Sends only the keys present in `fields` — callers should pass only dirty
 * fields. The server skips any key not present in the request body.
 *
 * @param {string} type   Object type.
 * @param {number} id     Object ID.
 * @param {Object} fields Field map to persist (dirty fields only).
 * @returns {Promise<Object>}
 */
export async function saveObject(type, id, fields) {
    const res = await fetch(`${restUrl()}${collection(type)}/${id}/settings`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce(),
        },
        body: JSON.stringify({ fields }),
    })
    const payload = await res.json().catch(() => ({}))
    if (!res.ok) {
        const msg = payload && payload.message ? payload.message : `Save failed: ${res.status}`
        throw new Error(msg)
    }
    return payload
}

/**
 * Fetch SEO score for a post (only valid when type === 'post').
 *
 * @param {number} postId Post ID.
 * @returns {Promise<Object>}
 */
export async function fetchPostScore(postId) {
    const res = await fetch(`${restUrl()}posts/${postId}/seo-score`, {
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': nonce() },
    })
    if (!res.ok) {
        throw new Error(`Score fetch failed: ${res.status}`)
    }
    return res.json()
}

/**
 * Recompute the audit score + criteria against in-memory draft fields.
 *
 * Used by the drawer's real-time scoring loop. Does NOT persist anything;
 * the server applies the overrides via a temporary get_post_metadata filter
 * and returns the full audit-data shape.
 *
 * @since 1.0.0
 *
 * @param {number} postId    Post ID.
 * @param {Object} overrides Map of post-meta keys to draft values.
 * @returns {Promise<Object>} Audit-data shape: { score, criteria, score_breakdown, audited_at, engine_version }.
 */
export async function previewAudit(postId, overrides) {
    const res = await fetch(`${restUrl()}posts/${postId}/audit-preview`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce(),
        },
        body: JSON.stringify({ overrides }),
    })
    if (!res.ok) {
        throw new Error(`Audit preview failed: ${res.status}`)
    }
    return res.json()
}

/**
 * Trigger an audit for a post.
 *
 * @param {number} postId Post ID.
 * @returns {Promise<Object>}
 */
export async function runPostAudit(postId) {
    const res = await fetch(`${restUrl()}posts/${postId}/audit`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': nonce() },
    })
    if (!res.ok) {
        throw new Error(`Audit failed: ${res.status}`)
    }
    return res.json()
}

/**
 * Fetch broken-link entries for a post.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<{enabled: boolean, post_id: number, count: number, links: Array}>}
 */
export async function fetchBrokenLinks(postId) {
    const res = await fetch(`${restUrl()}broken-links/post/${postId}`, {
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': nonce() },
    })
    if (!res.ok) {
        throw new Error(`Broken-link fetch failed: ${res.status}`)
    }
    return res.json()
}

/**
 * Enqueue an async per-post broken-link recheck.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<Object>}
 */
export async function enqueueBrokenLinksCheck(postId) {
    const res = await fetch(`${restUrl()}broken-links/post/${postId}/check`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': nonce() },
    })
    const payload = await res.json().catch(() => ({}))
    if (!res.ok) {
        const msg = payload && payload.message ? payload.message : `Broken-link recheck failed: ${res.status}`
        throw new Error(msg)
    }
    return payload
}

/**
 * Synchronously recheck a single broken-link row.
 *
 * @since 1.0.0
 *
 * @param {number} linkId Broken-link row ID.
 * @returns {Promise<Object>}
 */
export async function recheckBrokenLink(linkId) {
    const res = await fetch(`${restUrl()}broken-links/${linkId}/recheck`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': nonce() },
    })
    const payload = await res.json().catch(() => ({}))
    if (!res.ok) {
        const msg = payload && payload.message ? payload.message : `Broken-link recheck failed: ${res.status}`
        throw new Error(msg)
    }
    return payload
}

/**
 * Internal helper for the Content AI endpoints (spec 049).
 *
 * Each AI endpoint accepts a `post_id` and responds with either a cached
 * payload (200) or an async job receipt (202). Callers should treat both
 * shapes as success and branch on the `cached` flag.
 *
 * @since 1.0.0
 *
 * @param {string} path  Endpoint segment (e.g. 'generate-meta').
 * @param {number} postId Post ID.
 * @param {Object} [overrides] Optional draft overrides (e.g. post_title, post_content, force).
 * @returns {Promise<{success: boolean, cached: boolean, hash: string, data?: Object, job_id?: string, message?: string}>}
 * @throws {Error} With the HTTP `status` and the body as `payload` on a non-2xx response.
 */
async function postContentAi(path, postId, overrides = {}) {
    const res = await fetch(`${restUrl()}ai/${path}`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce(),
        },
        body: JSON.stringify({
            post_id: postId,
            ...overrides
        }),
    })
    const payload = await res.json().catch(function() { return {} })
    if (!res.ok) {
        const msg = payload && payload.message ? payload.message : `Request failed: ${res.status}`
        throw requestError(msg, res.status, payload)
    }
    return payload
}

/**
 * Generate (or fetch cached) SEO meta suggestions for a post.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @param {Object} [overrides] Optional draft overrides.
 * @returns {Promise<Object>}
 */
export async function generateMeta(postId, overrides = {}) {
    return postContentAi('generate-meta', postId, overrides)
}

/**
 * Suggest (or fetch cached) related/LSI/question keywords for a post.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @param {Object} [overrides] Optional draft overrides.
 * @returns {Promise<Object>}
 */
export async function suggestKeywords(postId, overrides = {}) {
    return postContentAi('keywords', postId, overrides)
}

/**
 * Analyze (or fetch cached) readability for a post.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @param {Object} [overrides] Optional draft overrides.
 * @returns {Promise<Object>}
 */
export async function analyzeReadability(postId, overrides = {}) {
    return postContentAi('readability', postId, overrides)
}

/**
 * Status of a queued Content AI job, or of the tool's latest job when no job ID is given.
 *
 * @since 1.0.0
 *
 * @param {string} path   Endpoint segment of the tool (generate-meta, keywords or readability).
 * @param {number} postId Post ID.
 * @param {string} jobId  Job ID from the queued response; empty for the latest job.
 * @param {string} hash   Content hash from the queued response; empty for the latest job.
 * @returns {Promise<{status: string, job_id?: string, hash?: string, data?: Object, message?: string}>} status is queued, completed or failed; idle when no job ID was given and nothing runs or is stored. The latest job reports its job_id and hash while queued.
 * @throws {Error} With the HTTP `status` and the body as `payload` on a non-2xx response.
 */
export async function fetchContentAiStatus(path, postId, jobId, hash) {
    const query = new URLSearchParams({ post_id: String(postId), job_id: jobId, hash })
    const res = await fetch(withQuery(`${restUrl()}ai/${path}/status`, query), {
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': nonce() },
    })
    const payload = await res.json().catch(() => ({}))
    if (!res.ok) {
        throw requestError(payload.message || `Request failed: ${res.status}`, res.status, payload)
    }
    return payload
}

/**
 * POST a JSON body to a drawer REST route and return the decoded response.
 *
 * Throws with the server's error message for non-2xx responses.
 *
 * @since 1.0.0
 *
 * @param {string} path Route path relative to the namespace.
 * @param {Object} body JSON body.
 * @returns {Promise<Object>}
 * @throws {Error} With the HTTP `status` and the body as `payload` on a non-2xx response.
 */
async function postJson(path, body = {}) {
    const res = await fetch(`${restUrl()}${path}`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce(),
        },
        body: JSON.stringify(body),
    })
    const payload = await res.json().catch(() => ({}))
    if (!res.ok) {
        throw requestError(payload.error || payload.message || `Request failed: ${res.status}`, res.status, payload)
    }
    return payload
}

/**
 * Failing-check counts per scope group for posts.
 *
 * @since 1.0.0
 *
 * @param {number[]} postIds Post IDs.
 * @param {boolean}  bulk    Bulk run: read stored audits only; posts without one are counted in not_audited.
 * @returns {Promise<{groups: string[], posts: Object<string, Object<string, number>>, not_audited: number, missing_featured_image: number[], limited: boolean, max_posts: number}>}
 */
export function fetchOptimizePreview(postIds, bulk) {
    return postJson('posts/optimize-preview', { post_ids: postIds, bulk })
}

/**
 * Queue an AI optimize of one post for the chosen scope groups.
 *
 * @since 1.0.0
 *
 * @param {number}   postId        Post ID.
 * @param {string[]} groups        Scope group keys.
 * @param {boolean}  featuredImage Set a missing featured image once the result is applied.
 * @returns {Promise<{success: boolean, queued: boolean, message: string}>}
 */
export function optimizePost(postId, groups, featuredImage = false) {
    return postJson(`posts/${postId}/optimize`, { groups, featured_image: featuredImage })
}

/**
 * Queue an AI optimize of several posts for the chosen scope groups.
 *
 * @since 1.0.0
 *
 * @param {number[]} postIds       Posts the scope modal previewed.
 * @param {string[]} groups        Scope group keys.
 * @param {boolean}  featuredImage Set missing featured images once the results are applied.
 * @returns {Promise<{success: boolean, queued: number, skipped: number, too_long: number, in_progress: number, not_audited: number, batch_id: string}>}
 * @throws {Error} With the HTTP `status` and the body as `payload` on a non-2xx response.
 */
export function bulkOptimizePosts(postIds, groups, featuredImage = false) {
    return postJson('posts/bulk-optimize', { post_ids: postIds, groups, featured_image: featuredImage })
}

/**
 * Queue an SEO audit of several posts, as the Posts list "Run SEO Audit" bulk action does.
 *
 * @since 1.0.0
 *
 * @param {number[]} postIds Posts to audit, at most 100 per request.
 * @returns {Promise<{queued: number, skipped: number}>} How many posts were queued, and how many were skipped: posts the user may not edit, of a type with no SEO audit, or that do not exist.
 * @throws {Error} With the HTTP `status` and the body as `payload` on a non-2xx response.
 */
export function bulkAuditPosts(postIds) {
    return postJson('posts/bulk-audit', { post_ids: postIds })
}

/**
 * Latest AI optimize status of a post.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<{status: string, message?: string, at?: number, can_revert: boolean}>} status is none, queued, completed or failed.
 * @throws {Error} With the HTTP `status` and the body as `payload` on a non-2xx response.
 */
export async function fetchOptimizeStatus(postId) {
    const res = await fetch(`${restUrl()}posts/${postId}/optimize-status`, {
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': nonce() },
    })
    const payload = await res.json().catch(() => ({}))
    if (!res.ok) {
        throw requestError(payload.error || `Request failed: ${res.status}`, res.status, payload)
    }
    return payload
}

/**
 * Revert the last AI optimize of a post (content revision and SEO fields).
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<{success: boolean, message: string}>}
 */
export function revertOptimization(postId) {
    return postJson(`posts/${postId}/revert-optimization`)
}

/**
 * Read the message of a failed redirections request.
 *
 * @since 1.0.0
 *
 * @param {Response} res      Fetch response.
 * @param {string}   fallback Message used when the body has none.
 * @returns {Promise<Error>} Error carrying the server message.
 */
async function redirectError(res, fallback) {
    const payload = await res.json().catch(() => ({}))
    return requestError((payload && payload.message) || fallback, res.status, payload)
}

/**
 * List all active redirects whose source or target contains a text.
 *
 * Reads every page of results, 100 rows at a time, so a site with many
 * matching redirects (for example the home page, whose path matches every
 * redirect) still gets the complete list.
 *
 * @since 1.0.0
 *
 * @param {string} search Text to match, such as the path of the open page.
 * @returns {Promise<Array<Object>>} Redirect rows.
 */
export async function searchRedirects(search) {
    const perPage = 100
    const rows = []
    for (let page = 1; ; page++) {
        const url = withQuery(`${restUrl()}redirections`, { search, status: 'active', per_page: perPage, page })
        const res = await fetch(url, {
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': nonce() },
        })
        if (!res.ok) {
            throw await redirectError(res, `Redirects fetch failed: ${res.status}`)
        }
        const payload = await res.json()
        const batch = Array.isArray(payload && payload.rows) ? payload.rows : []
        rows.push(...batch)
        if (batch.length < perPage || rows.length >= Number(payload.total || 0)) {
            return rows
        }
    }
}

/**
 * Create a redirect.
 *
 * @since 1.0.0
 *
 * @param {{source_url: string, target_url: string, header_code: number}} data Redirect fields.
 * @returns {Promise<Object>} The created redirect row.
 */
export async function createRedirect(data) {
    const res = await fetch(`${restUrl()}redirections`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce(),
        },
        body: JSON.stringify({ ...data, status: 'active' }),
    })
    if (!res.ok) {
        throw await redirectError(res, `Redirect save failed: ${res.status}`)
    }
    return res.json()
}

/**
 * Delete a redirect.
 *
 * @since 1.0.0
 *
 * @param {number} id Redirect ID.
 * @returns {Promise<Object>} Deletion result.
 */
export async function deleteRedirect(id) {
    const res = await fetch(`${restUrl()}redirections/${id}`, {
        method: 'DELETE',
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': nonce() },
    })
    if (!res.ok) {
        throw await redirectError(res, `Redirect delete failed: ${res.status}`)
    }
    return res.json()
}
