/**
 * List Table Scores — lazy SEO score hydration entry.
 *
 * Intentionally plain JS (no Vue, no Pinia) — the only work is:
 *
 *   1. Find every `.statute-seo-page-score[data-needs-hydration="1"]` placeholder.
 *   2. Batch their data-id values into a single POST to /statute-seo/v1/checks/page.
 *   3. Rebuild the ScoreChipRenderer chip markup in place per response row.
 *
 * The chip markup mirrors src/PHP/Admin/ScoreChipRenderer.php so the existing
 * `.statute-seo-trigger` drawer listener keeps working on hydrated cells.
 *
 * @since 1.0.0
 */

import { bulkPollDelay } from '../lib/bulkPoll';
import { anyActive, batchesToShow } from '../lib/bulkBatches';
import { scoreBand } from '../lib/scoreBands';

const CONFIG = window.statuteSeoLazyChecks || {};
const BATCH_SIZE = Number.isInteger(CONFIG.batchSize) && CONFIG.batchSize > 0 ? CONFIG.batchSize : 40;

function escapeHtml(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function renderRing(score) {
    const dim = 16;
    const stroke = 2.5;
    const radius = (dim - stroke) / 2;
    const circ = 2 * Math.PI * radius;
    const value = score === null || score === undefined ? 0 : Math.max(0, Math.min(100, Number(score)));
    const offset = circ * (1 - value / 100);
    const center = dim / 2;
    return (
        `<svg width="${dim}" height="${dim}" aria-hidden="true">` +
        `<circle cx="${center}" cy="${center}" r="${radius}" stroke="currentColor" stroke-opacity="0.18" stroke-width="${stroke}" fill="none"/>` +
        `<circle cx="${center}" cy="${center}" r="${radius}" stroke="currentColor" stroke-width="${stroke}" fill="none" stroke-linecap="round" stroke-dasharray="${circ}" stroke-dashoffset="${offset}" transform="rotate(-90 ${center} ${center})"/>` +
        `</svg>`
    );
}

function buildChipHtml(summary, postId) {
    const styles = scoreBand(summary.score);
    const num = summary.score === null || summary.score === undefined ? '—' : String(summary.score);
    const label = summary.label || '';
    const aria = summary.score === null || summary.score === undefined
        ? __('Open SEO drawer.', 'statute-seo')
        : sprintf
            /* translators: %d: SEO score 0-100. */
            ? sprintf(__('SEO score %d. Open SEO drawer.', 'statute-seo'), summary.score)
            : `SEO score ${summary.score}. Open SEO drawer.`;
    const inlineStyle = `background: ${styles.soft}; color: ${styles.tone}; border-color: color-mix(in oklab, ${styles.tone} 28%, transparent);`;
    const inner =
        `<span class="statute-seo-score-chip__ring">${renderRing(summary.score)}</span>` +
        `<span class="statute-seo-score-chip__num">${escapeHtml(num)}</span>` +
        `<span class="statute-seo-score-chip__lbl">${escapeHtml(label)}</span>`;

    if (summary.can_edit) {
        return (
            `<button type="button" class="statute-seo-trigger statute-seo-score-chip" ` +
            `data-id="${escapeHtml(postId)}" data-type="post" ` +
            `aria-label="${escapeHtml(aria)}" style="${escapeHtml(inlineStyle)}">${inner}</button>`
        );
    }

    return `<span class="statute-seo-score-chip" style="${escapeHtml(inlineStyle)}">${inner}</span>`;
}

function collectPlaceholders() {
    const nodes = document.querySelectorAll('.statute-seo-page-score[data-needs-hydration="1"]');
    const byId = new Map();
    nodes.forEach((node) => {
        const id = parseInt(node.getAttribute('data-id') || '0', 10);
        if (!id) {
            return;
        }
        if (!byId.has(id)) {
            byId.set(id, []);
        }
        byId.get(id).push(node);
    });
    return byId;
}

function chunk(ids, size) {
    const chunks = [];
    for (let i = 0; i < ids.length; i += size) {
        chunks.push(ids.slice(i, i + size));
    }
    return chunks;
}

async function fetchBatch(postIds) {
    if (!CONFIG.restUrl) {
        throw new Error('Missing statuteSeoLazyChecks.restUrl');
    }
    const response = await fetch(`${CONFIG.restUrl}checks/page`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': CONFIG.nonce || '',
        },
        body: JSON.stringify({ post_ids: postIds }),
    });

    if (!response.ok) {
        throw new Error(`Lazy check request failed with HTTP ${response.status}`);
    }
    return response.json();
}

function applySummaries(summaries, placeholders) {
    Object.keys(summaries).forEach((key) => {
        const id = parseInt(key, 10);
        const nodes = placeholders.get(id);
        if (!nodes || !nodes.length) {
            return;
        }
        const html = buildChipHtml(summaries[key], id);
        nodes.forEach((node) => {
            node.innerHTML = html;
            node.setAttribute('data-needs-hydration', '0');
        });
    });
}

async function hydrate() {
    const placeholders = collectPlaceholders();
    if (placeholders.size === 0) {
        return;
    }
    const ids = Array.from(placeholders.keys());
    const batches = chunk(ids, BATCH_SIZE);

    for (const batch of batches) {
        try {
            const summaries = await fetchBatch(batch);
            applySummaries(summaries, placeholders);
        } catch (error) {
            // Leave the "No data" chip in place; surfacing the error to the
            // admin via a toast belongs to a follow-up turn.
            // eslint-disable-next-line no-console
            console.warn('[statute-seo] lazy score hydration failed', error);
        }
    }
}

/* ------------------------------------------------------------------ *
 * Bulk optimization progress
 *
 * After a bulk "Optimize SEO" or "Generate SEO titles and descriptions"
 * action queues a Statute Cloud job, the cloud processes posts
 * asynchronously and writes each result back via webhook. We poll
 * /statute-seo/v1/posts/bulk-status (the per-user BulkProgress batches)
 * and render a live progress banner on the list table with one line per
 * batch, each with its own Cancel, until every batch ends — completed,
 * cancelled, or expired. A user can start a batch while another runs; both
 * are shown. Each batch `kind` (optimize or meta) picks its wording; a
 * finished titles and descriptions run offers its review list. No banner is
 * shown when no operation is in flight.
 * ------------------------------------------------------------------ */

const I18N = window.wp && window.wp.i18n ? window.wp.i18n : null;
const __ = I18N ? I18N.__ : (text) => text;
const sprintf = I18N && I18N.sprintf ? I18N.sprintf : null;
const _n = I18N && I18N._n ? I18N._n : (single, plural, number) => (number === 1 ? single : plural);

const BULK_POLL_MS = 3000;
let bulkTimer = null;
// Status requests in a row that failed; polling backs off and then gives up.
let bulkFailures = 0;
// Why the last cancel of a batch failed, keyed by batch ID, shown with its progress until it ends.
const cancelErrors = new Map();

// Batch kind of a bulk titles and descriptions run (BulkProgress::KIND_META).
const KIND_META = 'meta';
// Window events shared with the drawer app's bulk titles and descriptions dialog.
const BULK_STARTED_EVENT = 'statute-seo:bulk-started';
const BULK_META_REVIEW_EVENT = 'statute-seo:bulk-meta-review';

/**
 * Progress text of one batch line.
 *
 * @since 1.0.0
 *
 * @param {number} total       Posts in the batch.
 * @param {number} completed   Posts done and saved.
 * @param {number} contentKept Optimized posts whose content was kept because they changed meanwhile.
 * @param {number} failed      Posts that failed.
 * @param {string} kind        Batch kind.
 * @param {number} review      Titles and descriptions posts waiting for review.
 * @returns {string} Text, such as "3 of 5 posts done · 1 failed".
 */
function bulkText(total, completed, contentKept, failed, kind, review) {
    let base;
    if (kind === KIND_META) {
        base = sprintf
            /* translators: 1: posts done so far, 2: posts in the batch */
            ? sprintf(__('%1$d of %2$d posts done', 'statute-seo'), completed + review, total)
            : `${completed + review} of ${total} posts done`;
    } else {
        base = sprintf
            /* translators: 1: posts optimized so far, 2: posts in the batch */
            ? sprintf(__('%1$d of %2$d posts optimized', 'statute-seo'), completed, total)
            : `${completed} of ${total} posts optimized`;
    }
    if (contentKept > 0) {
        /* translators: %d: number of posts whose content the AI did not change because the post was edited meanwhile */
        const k = sprintf ? sprintf(__('%d not rewritten because they changed while the AI worked', 'statute-seo'), contentKept) : `${contentKept} not rewritten because they changed while the AI worked`;
        base = `${base} · ${k}`;
    }
    if (failed > 0) {
        /* translators: %d: number of posts that failed */
        const f = sprintf ? sprintf(__('%d failed', 'statute-seo'), failed) : `${failed} failed`;
        return `${base} · ${f}`;
    }
    return base;
}

/**
 * Banner text for the posts whose titles or descriptions wait for review.
 *
 * @since 1.0.0
 *
 * @param {number} review Posts with suggestions waiting for review.
 * @returns {string} Text, such as "10 posts waiting for your review".
 */
function reviewText(review) {
    /* translators: %d: number of posts whose AI titles or descriptions wait for review */
    const text = _n('%d post waiting for your review', '%d posts waiting for your review', review, 'statute-seo');
    return sprintf ? sprintf(text, review) : text.replace('%d', String(review));
}

/**
 * The banner holding one line per batch, created on first use.
 *
 * @since 1.0.0
 *
 * @returns {HTMLElement} Banner.
 */
function ensureBulkBanner() {
    let el = document.getElementById('statute-seo-bulk-progress');
    if (el) {
        return el;
    }
    el = document.createElement('div');
    el.id = 'statute-seo-bulk-progress';
    el.setAttribute('role', 'status');
    el.setAttribute('aria-live', 'polite');
    el.style.cssText = 'margin:12px 0;';

    const headerEnd = document.querySelector('.wp-header-end');
    if (headerEnd && headerEnd.parentNode) {
        headerEnd.parentNode.insertBefore(el, headerEnd.nextSibling);
    } else {
        const table = document.querySelector('.wp-list-table');
        if (table && table.parentNode) {
            table.parentNode.insertBefore(el, table);
        } else {
            (document.querySelector('#wpbody-content .wrap') || document.body).appendChild(el);
        }
    }
    return el;
}

/**
 * Lines on the banner, keyed by batch ID.
 *
 * @since 1.0.0
 *
 * @returns {Map<string, HTMLElement>} Lines.
 */
function bulkLines() {
    const lines = new Map();
    document.querySelectorAll('#statute-seo-bulk-progress .statute-seo-bulk-progress').forEach((line) => {
        lines.set(line.dataset.batchId, line);
    });
    return lines;
}

/**
 * The line of one batch, added to the banner on first use.
 *
 * @since 1.0.0
 *
 * @param {HTMLElement} banner  Banner.
 * @param {string}      batchId Batch ID.
 * @returns {HTMLElement} Line.
 */
function ensureBulkLine(banner, batchId) {
    let el = bulkLines().get(batchId);
    if (el) {
        return el;
    }
    el = document.createElement('div');
    el.className = 'notice statute-seo-bulk-progress';
    el.dataset.batchId = batchId;
    el.style.cssText = 'padding:12px 14px;margin:0 0 8px;';
    el.innerHTML =
        '<div class="statute-seo-bulk-progress__row" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">' +
            '<strong class="statute-seo-bulk-progress__title" style="white-space:nowrap;"></strong>' +
            '<span class="statute-seo-bulk-progress__text" style="color:#646970;white-space:nowrap;"></span>' +
            '<span class="statute-seo-bulk-progress__bar" style="flex:1 1 160px;height:8px;border-radius:6px;background:#dcdcde;overflow:hidden;min-width:120px;">' +
                '<span class="statute-seo-bulk-progress__fill" style="display:block;height:100%;width:0;background:#1f8a5b;transition:width .4s ease;"></span>' +
            '</span>' +
            `<button type="button" class="button button-secondary statute-seo-bulk-progress__cancel">${escapeHtml(__('Cancel', 'statute-seo'))}</button>` +
        '</div>';
    banner.appendChild(el);

    const cancelBtn = el.querySelector('.statute-seo-bulk-progress__cancel');
    if (cancelBtn) {
        cancelBtn.addEventListener('click', () => cancelBulk(batchId, cancelBtn));
    }
    return el;
}

/**
 * Add the reload button that refreshes the score chips after a run saved something.
 *
 * @since 1.0.0
 *
 * @param {HTMLElement} el      The batch's line.
 * @param {boolean}     primary Whether it is the main action of the line.
 * @returns {void}
 */
function addReloadAction(el, primary) {
    const row = el.querySelector('.statute-seo-bulk-progress__row');
    if (!row || row.querySelector('.statute-seo-bulk-progress__reload')) {
        return;
    }
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = `button ${primary ? 'button-primary' : 'button-secondary'} statute-seo-bulk-progress__reload`;
    btn.textContent = __('Reload to see updated scores', 'statute-seo');
    btn.addEventListener('click', () => window.location.reload());
    row.appendChild(btn);
}

function addReviewAction(el) {
    const row = el.querySelector('.statute-seo-bulk-progress__row');
    if (!row || row.querySelector('.statute-seo-bulk-progress__review')) {
        return;
    }
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'button button-primary statute-seo-bulk-progress__review';
    btn.textContent = __('Review suggestions', 'statute-seo');
    btn.addEventListener('click', () => window.dispatchEvent(new CustomEvent(BULK_META_REVIEW_EVENT)));
    row.appendChild(btn);
}

function removeEndActions(el) {
    el.querySelectorAll('.statute-seo-bulk-progress__reload, .statute-seo-bulk-progress__review').forEach((btn) => btn.remove());
}

/**
 * Render one batch's line.
 *
 * @since 1.0.0
 *
 * @param {HTMLElement} el     The batch's line.
 * @param {Object}      status The batch from the bulk status endpoint.
 * @returns {void}
 */
function renderBulk(el, status) {
    const total = Number(status.total || 0);
    const completed = Number(status.completed || 0);
    const contentKept = Number(status.content_kept || 0);
    const failed = Number(status.failed || 0);
    const kind = status.kind || '';
    const isMeta = kind === KIND_META;
    // Titles and descriptions posts whose suggestions wait for review because the field already had a value.
    const review = Number(status.review || 0);
    const pct = total > 0 ? Math.min(100, Math.round(((completed + contentKept + review + failed) / total) * 100)) : 0;

    const titleEl = el.querySelector('.statute-seo-bulk-progress__title');
    const textEl = el.querySelector('.statute-seo-bulk-progress__text');
    const fillEl = el.querySelector('.statute-seo-bulk-progress__fill');
    const cancelBtn = el.querySelector('.statute-seo-bulk-progress__cancel');

    fillEl.style.width = `${pct}%`;
    textEl.textContent = bulkText(total, completed, contentKept, failed, kind, review);

    if (status.active) {
        const cancelError = cancelErrors.get(status.batch_id);
        if (cancelError) {
            textEl.textContent = `${bulkText(total, completed, contentKept, failed, kind, review)} · ${cancelError}`;
        }
        el.classList.remove('notice-success', 'notice-warning');
        el.classList.add('notice-info');
        removeEndActions(el);
        titleEl.textContent = isMeta
            ? __('Generating SEO titles and descriptions…', 'statute-seo')
            : __('Optimizing SEO…', 'statute-seo');
        if (cancelBtn) {
            cancelBtn.style.display = '';
            cancelBtn.disabled = false;
            cancelBtn.textContent = __('Cancel', 'statute-seo');
        }
        return;
    }

    // Terminal state — stop offering cancel, offer a reload to refresh chips.
    cancelErrors.delete(status.batch_id);
    if (cancelBtn) {
        cancelBtn.style.display = 'none';
    }
    if (status.cancelled) {
        el.classList.remove('notice-info', 'notice-success');
        el.classList.add('notice-warning');
        titleEl.textContent = isMeta
            ? __('Generation cancelled', 'statute-seo')
            : __('Optimization cancelled', 'statute-seo');
        // The server tells what the cancel did: refunded queued posts, or a cancel on this site only.
        textEl.textContent = status.cancel_message
            ? `${bulkText(total, completed, contentKept, failed, kind, review)} · ${status.cancel_message}`
            : bulkText(total, completed, contentKept, failed, kind, review);
    } else {
        el.classList.remove('notice-info', 'notice-warning');
        el.classList.add('notice-success');
        fillEl.style.width = '100%';
        if (isMeta) {
            titleEl.textContent = review > 0
                ? __('Titles and descriptions ready for review', 'statute-seo')
                : __('Titles and descriptions saved', 'statute-seo');
        } else {
            titleEl.textContent = __('Optimization complete', 'statute-seo');
        }
    }
    if (review > 0) {
        textEl.textContent = `${textEl.textContent} · ${reviewText(review)}`;
        addReviewAction(el);
    }
    // Scores change only for posts whose new values were saved.
    const saved = completed + contentKept;
    if (saved > 0) {
        addReloadAction(el, review === 0);
    }
}

/**
 * Cancel one batch; the user's other batches keep running.
 *
 * @since 1.0.0
 *
 * @param {string}            batchId Batch ID.
 * @param {HTMLButtonElement} btn     The batch's Cancel button.
 * @returns {Promise<void>}
 */
async function cancelBulk(batchId, btn) {
    if (!CONFIG.restUrl) {
        return;
    }
    btn.disabled = true;
    btn.textContent = __('Cancelling…', 'statute-seo');
    try {
        const response = await fetch(`${CONFIG.restUrl}posts/bulk-cancel`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': CONFIG.nonce || '',
            },
            body: JSON.stringify({ batch_id: batchId }),
        });
        if (!response.ok) {
            // Statute Cloud did not cancel: the batch keeps running, so let the user retry.
            const body = await response.json().catch(() => ({}));
            cancelErrors.set(batchId, body.message || body.error || __('Could not cancel. Try again.', 'statute-seo'));
        } else {
            cancelErrors.delete(batchId);
        }
    } catch (error) {
        // eslint-disable-next-line no-console
        console.warn('[statute-seo] bulk cancel failed', error);
        // The request never reached the server: the batch keeps running, so let the user retry.
        cancelErrors.set(batchId, __('Could not reach the server to cancel. Try again.', 'statute-seo'));
        btn.disabled = false;
        btn.textContent = __('Cancel', 'statute-seo');
    }
    // Reflect the cancelled state on the next poll immediately.
    pollBulk();
}

/**
 * Tell the user the banner stopped updating and offer a reload.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function showBulkPollStopped() {
    const note = __('Could not check the progress. Reload the page to see it.', 'statute-seo');
    bulkLines().forEach((el) => {
        const textEl = el.querySelector('.statute-seo-bulk-progress__text');
        if (!textEl.textContent.includes(note)) {
            textEl.textContent = `${textEl.textContent} · ${note}`;
        }
        addReloadAction(el, true);
    });
}

function stopBulkPolling() {
    if (bulkTimer) {
        window.clearTimeout(bulkTimer);
        bulkTimer = null;
    }
}

async function pollBulk() {
    if (!CONFIG.restUrl) {
        return;
    }
    let status;
    try {
        const response = await fetch(`${CONFIG.restUrl}posts/bulk-status`, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': CONFIG.nonce || '' },
        });
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }
        status = await response.json();
    } catch (error) {
        // eslint-disable-next-line no-console
        console.warn('[statute-seo] bulk status poll failed', error);
        bulkFailures += 1;
        stopBulkPolling();
        const delay = bulkPollDelay(bulkFailures, BULK_POLL_MS);
        if (delay === null) {
            showBulkPollStopped();
            return;
        }
        bulkTimer = window.setTimeout(pollBulk, delay);
        return;
    }
    bulkFailures = 0;

    // Running batches, plus finished ones whose line is already on the banner.
    const lines = bulkLines();
    const batches = batchesToShow(status && status.batches, new Set(lines.keys()));
    const shown = new Set(batches.map((batch) => batch.batch_id));
    lines.forEach((el, batchId) => {
        if (!shown.has(batchId)) {
            el.remove();
        }
    });

    if (batches.length === 0) {
        const banner = document.getElementById('statute-seo-bulk-progress');
        if (banner) {
            banner.remove();
        }
        stopBulkPolling();
        return;
    }

    const banner = ensureBulkBanner();
    batches.forEach((batch) => renderBulk(ensureBulkLine(banner, batch.batch_id), batch));

    stopBulkPolling();
    if (anyActive(batches)) {
        bulkTimer = window.setTimeout(pollBulk, BULK_POLL_MS);
    }
}

function init() {
    hydrate();
    // A bulk run queued from the drawer app's dialog starts the banner without a reload.
    window.addEventListener(BULK_STARTED_EVENT, () => pollBulk());
    // Only poll when the server flagged a bulk run for this user; avoids a
    // request on every list-table load when nothing is in flight.
    if (CONFIG.bulkActive) {
        pollBulk();
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
} else {
    init();
}
