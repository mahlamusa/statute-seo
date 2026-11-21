/**
 * Statute SEO - Live progress banner of the bulk SEO runs.
 *
 * After a bulk "Optimize SEO" or "Generate SEO titles and descriptions"
 * action queues a Statute Cloud job, the cloud processes posts
 * asynchronously and writes each result back via webhook. The banner polls
 * /statute-seo/v1/posts/bulk-status (the per-user BulkProgress batches) and
 * shows one line per batch, each with its own Cancel, until every batch
 * ends: completed, cancelled, or expired. A user can start a batch while
 * another runs; both are shown. Each batch `kind` (optimize or meta) picks
 * its wording; a finished titles and descriptions run offers its review
 * list. When the user has suggestions waiting from earlier runs, a line
 * offers the review list too, unless a batch line already does. No banner is
 * shown when no run is in flight and nothing waits for review.
 *
 * Plain DOM with no Vue, so the Posts list entry and the Licensio Knowledge
 * Base extension script can both bundle it. Each screen says where the
 * banner goes, and may refresh the rows that got new values itself instead
 * of offering a page reload.
 *
 * @since 1.0.0
 */
import { __, _n, sprintf } from '@wordpress/i18n'
import { bulkPollDelay } from './bulkPoll'
import { anyActive, batchesToShow } from './bulkBatches'
import { BULK_META_REVIEW_EVENT, BULK_STARTED_EVENT } from './bulkEvents'

/**
 * ID of the banner element.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const BANNER_ID = 'statute-seo-bulk-progress'

/**
 * Delay between status polls while a batch runs.
 *
 * @since 1.0.0
 *
 * @type {number}
 */
export const BULK_POLL_MS = 3000

/**
 * Batch kind of a bulk titles and descriptions run (BulkProgress::KIND_META).
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const KIND_META = 'meta'

/**
 * Post outcomes whose new values were saved (BulkProgress::COMPLETED and CONTENT_KEPT).
 *
 * @since 1.0.0
 *
 * @type {Set<string>}
 */
const SAVED_OUTCOMES = new Set(['completed', 'content_kept'])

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
export function bulkText(total, completed, contentKept, failed, kind, review) {
    let base
    if (kind === KIND_META) {
        /* translators: 1: posts done so far, 2: posts in the batch */
        base = sprintf(__('%1$d of %2$d posts done', 'statute-seo'), completed + review, total)
    } else {
        /* translators: 1: posts optimized so far, 2: posts in the batch */
        base = sprintf(__('%1$d of %2$d posts optimized', 'statute-seo'), completed, total)
    }
    if (contentKept > 0) {
        /* translators: %d: number of posts whose content the AI did not change because the post was edited meanwhile */
        base = `${base} · ${sprintf(__('%d not rewritten because they changed while the AI worked', 'statute-seo'), contentKept)}`
    }
    if (failed > 0) {
        /* translators: %d: number of posts that failed */
        return `${base} · ${sprintf(__('%d failed', 'statute-seo'), failed)}`
    }
    return base
}

/**
 * Banner text for the posts whose titles or descriptions wait for review.
 *
 * @since 1.0.0
 *
 * @param {number} review Posts with suggestions waiting for review.
 * @returns {string} Text, such as "10 posts waiting for your review".
 */
export function reviewText(review) {
    /* translators: %d: number of posts whose AI titles or descriptions wait for review */
    return sprintf(_n('%d post waiting for your review', '%d posts waiting for your review', review, 'statute-seo'), review)
}

/**
 * IDs of the posts of a batch whose new values were saved.
 *
 * @since 1.0.0
 *
 * @param {Object} batch The batch from the bulk status endpoint.
 * @returns {number[]} Post IDs.
 */
export function savedIds(batch) {
    const statuses = (batch && batch.post_statuses) || {}
    return Object.keys(statuses)
        .filter((id) => SAVED_OUTCOMES.has(statuses[id]))
        .map((id) => parseInt(id, 10))
        .filter(Boolean)
}

/**
 * Create the progress banner of one screen.
 *
 * @since 1.0.0
 *
 * @param {Object}   options
 * @param {string}   options.restUrl  The `statute-seo/v1/` REST root.
 * @param {string}   options.nonce    A `wp_rest` nonce.
 * @param {function(HTMLElement): void} options.mount Puts the new banner element in the page.
 * @param {function(number[]): *} [options.onSaved] Refreshes the rows of posts that got new values since the last poll.
 *        Without it, a run that saved something offers a page reload instead.
 * @param {Window}   [options.target] Window the banner polls from and listens on.
 * @returns {{poll: function(): Promise<void>, start: function(boolean, boolean): void}} The banner: `poll()` checks the status now;
 *          `start( active, reviewWaiting )` listens for new runs, polls straight away when the server recorded one and
 *          offers the review list when suggestions wait.
 */
export function createBulkBanner({ restUrl, nonce, mount, onSaved = null, target = window }) {
    const doc = target.document
    let timer = null
    // Status requests in a row that failed; polling backs off and then gives up.
    let failures = 0
    // Why the last cancel of a batch failed, keyed by batch ID, shown with its progress until it ends.
    const cancelErrors = new Map()
    // Post IDs already saved per batch, so only new saves refresh rows; null until the first answer.
    let saved = null
    // Whether the user has titles and descriptions suggestions waiting for review, from the server at page load.
    let waiting = false

    /**
     * The banner holding one line per batch, created on first use.
     *
     * @since 1.0.0
     *
     * @returns {HTMLElement} Banner.
     */
    function ensureBanner() {
        let el = doc.getElementById(BANNER_ID)
        if (el) {
            return el
        }
        el = doc.createElement('div')
        el.id = BANNER_ID
        el.setAttribute('role', 'status')
        el.setAttribute('aria-live', 'polite')
        el.style.cssText = 'margin:12px 0;'
        mount(el)
        return el
    }

    /**
     * Lines on the banner, keyed by batch ID.
     *
     * @since 1.0.0
     *
     * @returns {Map<string, HTMLElement>} Lines.
     */
    function lines() {
        const found = new Map()
        doc.querySelectorAll(`#${BANNER_ID} .statute-seo-bulk-progress`).forEach((line) => {
            found.set(line.dataset.batchId, line)
        })
        return found
    }

    /**
     * Add a button to the end of a line's row, once.
     *
     * @since 1.0.0
     *
     * @param {HTMLElement} el        The batch's line.
     * @param {string}      className Class that names the button.
     * @param {string}      label     Button text.
     * @param {boolean}     primary   Whether it is the main action of the line.
     * @param {function}    onClick   Click handler.
     * @returns {void}
     */
    function addAction(el, className, label, primary, onClick) {
        const row = el.querySelector('.statute-seo-bulk-progress__row')
        if (!row || row.querySelector(`.${className}`)) {
            return
        }
        const btn = doc.createElement('button')
        btn.type = 'button'
        btn.className = `button ${primary ? 'button-primary' : 'button-secondary'} ${className}`
        btn.textContent = label
        btn.addEventListener('click', onClick)
        row.appendChild(btn)
    }

    /**
     * Add the reload button that refreshes the page after a run saved something.
     *
     * @since 1.0.0
     *
     * @param {HTMLElement} el      The batch's line.
     * @param {boolean}     primary Whether it is the main action of the line.
     * @returns {void}
     */
    function addReloadAction(el, primary) {
        addAction(el, 'statute-seo-bulk-progress__reload', __('Reload to see updated scores', 'statute-seo'), primary, () => target.location.reload())
    }

    /**
     * Add the button that opens the review list of the titles and descriptions suggestions.
     *
     * @since 1.0.0
     *
     * @param {HTMLElement} el The batch's line.
     * @returns {void}
     */
    function addReviewAction(el) {
        addAction(el, 'statute-seo-bulk-progress__review', __('Review suggestions', 'statute-seo'), true, () => target.dispatchEvent(new CustomEvent(BULK_META_REVIEW_EVENT)))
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
    function ensureLine(banner, batchId) {
        let el = lines().get(batchId)
        if (el) {
            return el
        }
        el = doc.createElement('div')
        // `inline` keeps WordPress from moving the notice up to the page header marker.
        el.className = 'notice inline statute-seo-bulk-progress'
        el.dataset.batchId = batchId
        el.style.cssText = 'padding:12px 14px;margin:0 0 8px;'
        el.innerHTML =
            '<div class="statute-seo-bulk-progress__row" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">' +
                '<strong class="statute-seo-bulk-progress__title" style="white-space:nowrap;"></strong>' +
                '<span class="statute-seo-bulk-progress__text" style="color:#646970;white-space:nowrap;"></span>' +
                '<span class="statute-seo-bulk-progress__bar" style="flex:1 1 160px;height:8px;border-radius:6px;background:#dcdcde;overflow:hidden;min-width:120px;">' +
                    '<span class="statute-seo-bulk-progress__fill" style="display:block;height:100%;width:0;background:#1f8a5b;transition:width .4s ease;"></span>' +
                '</span>' +
            '</div>'
        banner.appendChild(el)

        addAction(el, 'statute-seo-bulk-progress__cancel', __('Cancel', 'statute-seo'), false, (event) => cancel(batchId, event.currentTarget))
        return el
    }

    /**
     * Show the line of the suggestions waiting for review, or take it away.
     *
     * It shows while the user has suggestions waiting and no batch line
     * offers the review list, so the banner never has two Review buttons.
     * The review dialog reloads the page after any accept or reject, which
     * brings a fresh `waiting` from the server.
     *
     * @since 1.0.0
     *
     * @returns {void}
     */
    function syncWaiting() {
        const current = doc.querySelector(`#${BANNER_ID} .statute-seo-bulk-waiting`)
        const offered = doc.querySelector(`#${BANNER_ID} .statute-seo-bulk-progress .statute-seo-bulk-progress__review`)
        if (!waiting || offered) {
            if (current) {
                current.remove()
            }
            return
        }
        if (current) {
            return
        }
        // Not a batch line: no `statute-seo-bulk-progress` class, so polls never take it for one.
        const el = doc.createElement('div')
        // `inline` keeps WordPress from moving the notice up to the page header marker.
        el.className = 'notice notice-info inline statute-seo-bulk-waiting'
        el.style.cssText = 'padding:12px 14px;margin:0 0 8px;'
        el.innerHTML =
            '<div class="statute-seo-bulk-progress__row" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">' +
                '<strong class="statute-seo-bulk-progress__title"></strong>' +
            '</div>'
        el.querySelector('.statute-seo-bulk-progress__title').textContent = __('New SEO titles and descriptions are waiting for your review', 'statute-seo')
        ensureBanner().appendChild(el)
        addReviewAction(el)
    }

    /**
     * Take the banner away when it has no line left.
     *
     * @since 1.0.0
     *
     * @returns {void}
     */
    function dropEmptyBanner() {
        const banner = doc.getElementById(BANNER_ID)
        if (banner && !banner.children.length) {
            banner.remove()
        }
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
    function render(el, status) {
        const total = Number(status.total || 0)
        const completed = Number(status.completed || 0)
        const contentKept = Number(status.content_kept || 0)
        const failed = Number(status.failed || 0)
        const kind = status.kind || ''
        const isMeta = kind === KIND_META
        // Titles and descriptions posts whose suggestions wait for review because the field already had a value.
        const review = Number(status.review || 0)
        const pct = total > 0 ? Math.min(100, Math.round(((completed + contentKept + review + failed) / total) * 100)) : 0
        const text = bulkText(total, completed, contentKept, failed, kind, review)

        const titleEl = el.querySelector('.statute-seo-bulk-progress__title')
        const textEl = el.querySelector('.statute-seo-bulk-progress__text')
        const fillEl = el.querySelector('.statute-seo-bulk-progress__fill')
        const cancelBtn = el.querySelector('.statute-seo-bulk-progress__cancel')

        fillEl.style.width = `${pct}%`
        textEl.textContent = text

        if (status.active) {
            const cancelError = cancelErrors.get(status.batch_id)
            if (cancelError) {
                textEl.textContent = `${text} · ${cancelError}`
            }
            el.classList.remove('notice-success', 'notice-warning')
            el.classList.add('notice-info')
            el.querySelectorAll('.statute-seo-bulk-progress__reload, .statute-seo-bulk-progress__review').forEach((btn) => btn.remove())
            titleEl.textContent = isMeta
                ? __('Generating SEO titles and descriptions…', 'statute-seo')
                : __('Optimizing SEO…', 'statute-seo')
            if (cancelBtn) {
                cancelBtn.style.display = ''
                cancelBtn.disabled = false
                cancelBtn.textContent = __('Cancel', 'statute-seo')
            }
            return
        }

        // Terminal state: stop offering cancel.
        cancelErrors.delete(status.batch_id)
        if (cancelBtn) {
            cancelBtn.style.display = 'none'
        }
        if (status.cancelled) {
            el.classList.remove('notice-info', 'notice-success')
            el.classList.add('notice-warning')
            titleEl.textContent = isMeta
                ? __('Generation cancelled', 'statute-seo')
                : __('Optimization cancelled', 'statute-seo')
            // The server tells what the cancel did: refunded queued posts, or a cancel on this site only.
            textEl.textContent = status.cancel_message ? `${text} · ${status.cancel_message}` : text
        } else {
            el.classList.remove('notice-info', 'notice-warning')
            el.classList.add('notice-success')
            fillEl.style.width = '100%'
            if (isMeta) {
                titleEl.textContent = review > 0
                    ? __('Titles and descriptions ready for review', 'statute-seo')
                    : __('Titles and descriptions saved', 'statute-seo')
            } else {
                titleEl.textContent = __('Optimization complete', 'statute-seo')
            }
        }
        if (review > 0) {
            textEl.textContent = `${textEl.textContent} · ${reviewText(review)}`
            addReviewAction(el)
        }
        // Scores change only for posts whose new values were saved; a screen that refreshes its rows needs no reload.
        if (!onSaved && completed + contentKept > 0) {
            addReloadAction(el, review === 0)
        }
    }

    /**
     * Refresh the rows of the posts saved since the last answer.
     *
     * The first answer only records what was saved: the screen's rows were
     * loaded after those saves.
     *
     * @since 1.0.0
     *
     * @param {Object[]} batches Batches from the bulk status endpoint.
     * @returns {void}
     */
    function refreshSaved(batches) {
        const first = null === saved
        if (first) {
            saved = new Map()
        }
        const fresh = []
        batches.forEach((batch) => {
            const known = saved.get(batch.batch_id) || new Set()
            savedIds(batch).forEach((id) => {
                if (!known.has(id)) {
                    known.add(id)
                    fresh.push(id)
                }
            })
            saved.set(batch.batch_id, known)
        })
        if (!first && fresh.length > 0) {
            onSaved(fresh)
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
    async function cancel(batchId, btn) {
        btn.disabled = true
        btn.textContent = __('Cancelling…', 'statute-seo')
        try {
            const response = await target.fetch(`${restUrl}posts/bulk-cancel`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': nonce || '',
                },
                body: JSON.stringify({ batch_id: batchId }),
            })
            if (!response.ok) {
                // Statute Cloud did not cancel: the batch keeps running, so let the user retry.
                const body = await response.json().catch(() => ({}))
                cancelErrors.set(batchId, body.message || body.error || __('Could not cancel. Try again.', 'statute-seo'))
            } else {
                cancelErrors.delete(batchId)
            }
        } catch (error) {
            // eslint-disable-next-line no-console
            console.warn('[statute-seo] bulk cancel failed', error)
            // The request never reached the server: the batch keeps running, so let the user retry.
            cancelErrors.set(batchId, __('Could not reach the server to cancel. Try again.', 'statute-seo'))
            btn.disabled = false
            btn.textContent = __('Cancel', 'statute-seo')
        }
        // Reflect the cancelled state on the next poll immediately.
        poll()
    }

    /**
     * Tell the user the banner stopped updating and offer a reload.
     *
     * @since 1.0.0
     *
     * @returns {void}
     */
    function showPollStopped() {
        const note = __('Could not check the progress. Reload the page to see it.', 'statute-seo')
        lines().forEach((el) => {
            const textEl = el.querySelector('.statute-seo-bulk-progress__text')
            if (!textEl.textContent.includes(note)) {
                textEl.textContent = `${textEl.textContent} · ${note}`
            }
            addReloadAction(el, true)
        })
    }

    /**
     * Stop the scheduled poll.
     *
     * @since 1.0.0
     *
     * @returns {void}
     */
    function stop() {
        if (timer) {
            target.clearTimeout(timer)
            timer = null
        }
    }

    /**
     * Check the status and render the banner; poll again while a batch runs.
     *
     * @since 1.0.0
     *
     * @returns {Promise<void>}
     */
    async function poll() {
        let status
        try {
            const response = await target.fetch(`${restUrl}posts/bulk-status`, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'X-WP-Nonce': nonce || '' },
            })
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`)
            }
            status = await response.json()
        } catch (error) {
            // eslint-disable-next-line no-console
            console.warn('[statute-seo] bulk status poll failed', error)
            failures += 1
            stop()
            const delay = bulkPollDelay(failures, BULK_POLL_MS)
            if (delay === null) {
                showPollStopped()
                return
            }
            timer = target.setTimeout(poll, delay)
            return
        }
        failures = 0

        // Running batches, plus finished ones whose line is already on the banner.
        const shownLines = lines()
        const batches = batchesToShow(status && status.batches, new Set(shownLines.keys()))
        const shown = new Set(batches.map((batch) => batch.batch_id))
        shownLines.forEach((el, batchId) => {
            if (!shown.has(batchId)) {
                el.remove()
            }
        })

        if (onSaved) {
            refreshSaved(batches)
        }

        if (batches.length > 0) {
            const banner = ensureBanner()
            batches.forEach((batch) => render(ensureLine(banner, batch.batch_id), batch))
        }
        syncWaiting()
        dropEmptyBanner()

        stop()
        if (anyActive(batches)) {
            timer = target.setTimeout(poll, BULK_POLL_MS)
        }
    }

    /**
     * Listen for runs the drawer app queues, poll now when the server recorded one, and offer waiting suggestions.
     *
     * @since 1.0.0
     *
     * @param {boolean} active        Whether the server recorded a bulk run for the user.
     * @param {boolean} reviewWaiting Whether the user has titles and descriptions suggestions waiting for review.
     * @returns {void}
     */
    function start(active, reviewWaiting) {
        waiting = Boolean(reviewWaiting)
        syncWaiting()
        // A bulk run queued from the drawer app's dialogs starts the banner without a reload.
        target.addEventListener(BULK_STARTED_EVENT, () => poll())
        // Only poll when the server flagged a bulk run for this user; avoids a
        // request on every load when nothing is in flight.
        if (active) {
            poll()
        }
    }

    return { poll, start }
}
