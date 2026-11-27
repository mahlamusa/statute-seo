/**
 * List Table Scores — lazy SEO score hydration entry.
 *
 * Intentionally plain JS (no Vue, no Pinia) — the only work is:
 *
 *   1. Find every `.statute-seo-page-score[data-needs-hydration="1"]` placeholder.
 *   2. Batch their data-id values into a single POST to /statute-seo/v1/checks/page.
 *   3. Rebuild the ScoreChipRenderer chip markup in place per response row,
 *      and write the same score into the row's SEO Details score line, so
 *      the two columns never disagree.
 *
 * The chip markup mirrors src/PHP/Admin/ScoreChipRenderer.php so the existing
 * `.statute-seo-trigger` drawer listener keeps working on hydrated cells.
 *
 * It also shows the live progress banner of the bulk SEO runs
 * (lib/bulkBanner.js) below the page header.
 *
 * @since 1.0.0
 */

import { createBulkBanner } from '../lib/bulkBanner';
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
        fillDetailsScore(id, summaries[key].score);
    });
}

/**
 * Write a hydrated score into the post's SEO Details score line.
 *
 * @since 1.0.0
 *
 * @param {number} id Post ID.
 * @param {number|null|undefined} score The score the chip now shows.
 * @returns {void}
 */
function fillDetailsScore(id, score) {
    if (!Number.isInteger(score)) {
        return;
    }
    document.querySelectorAll(`.statute-seo-list-details__score[data-id="${id}"]`).forEach((node) => {
        node.textContent = String(score);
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

const I18N = window.wp && window.wp.i18n ? window.wp.i18n : null;
const __ = I18N ? I18N.__ : (text) => text;
const sprintf = I18N && I18N.sprintf ? I18N.sprintf : null;

/**
 * Put the bulk progress banner below the page header, or above the list table.
 *
 * @since 1.0.0
 *
 * @param {HTMLElement} el Banner.
 * @returns {void}
 */
function mountBulkBanner(el) {
    const headerEnd = document.querySelector('.wp-header-end');
    if (headerEnd && headerEnd.parentNode) {
        headerEnd.parentNode.insertBefore(el, headerEnd.nextSibling);
        return;
    }
    const table = document.querySelector('.wp-list-table');
    if (table && table.parentNode) {
        table.parentNode.insertBefore(el, table);
        return;
    }
    (document.querySelector('#wpbody-content .wrap') || document.body).appendChild(el);
}

/**
 * Hydrate the score chips and start the bulk progress banner.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function init() {
    hydrate();
    if (CONFIG.restUrl) {
        createBulkBanner({ restUrl: CONFIG.restUrl, nonce: CONFIG.nonce, mount: mountBulkBanner }).start(Boolean(CONFIG.bulkActive), Boolean(CONFIG.reviewWaiting));
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
} else {
    init();
}
