/**
 * Statute SEO - Pinia store for the universal drawer.
 *
 * @since 1.0.0
 */
import { defineStore } from 'pinia'
import {
    enqueueBrokenLinksCheck,
    fetchBrokenLinks,
    fetchObject,
    fetchPostScore,
    previewAudit,
    recheckBrokenLink,
    saveObject,
} from './api'

const EMPTY_FIELDS = () => ({
    _statute_seo_title: '',
    _statute_seo_meta_description: '',
    _statute_seo_focus_keywords: [],
    _statute_seo_pillar_content: false,
    _statute_seo_canonical_url: '',
    _statute_seo_robots: [],
    _statute_seo_schema_type: '',
    _statute_seo_facebook_title: '',
    _statute_seo_facebook_description: '',
    _statute_seo_facebook_image: '',
    _statute_seo_facebook_image_id: '',
    _statute_seo_twitter_title: '',
    _statute_seo_twitter_description: '',
    _statute_seo_twitter_image: '',
    _statute_seo_twitter_image_id: '',
    _statute_seo_twitter_card_type: '',
    _statute_seo_primary_term_category: 0,
})

// Debounce delay before a draft-field edit triggers an audit-preview request.
// Long enough to not spam the server on every keystroke; short enough that
// the score visibly reacts to typing within a beat.
const AUDIT_DEBOUNCE_MS = 350

export const useDrawerStore = defineStore('statuteSeoDrawer', {
    state: () => ({
        isOpen: false,
        loading: false,
        saving: false,
        error: '',
        activeObject: null,
        // Tab the opener asked for, such as `write` from Elementor's Write with AI; empty for the default.
        requestedTab: '',
        objectLabel: '',
        // Singular label of the open post's type or term's taxonomy, such as Page, Article or Category, which the header names the object by.
        objectTypeLabel: '',
        objectUrl: '',
        fields: EMPTY_FIELDS(),
        /**
         * Resolved global-template defaults the server suggests for a post
         * with no per-post SEO meta. Keyed by the same meta keys as `fields`,
         * but populated only for the keys we have templates for (currently
         * title + meta description). Used by tabs as placeholders / preview
         * fallbacks so the drawer reflects what the frontend would emit.
         */
        defaults: {},
        templates: {},
        /**
         * Saved categories of the open post, `[{ id, name }]`, offered as its
         * primary category. Empty for objects without categories.
         */
        categories: [],
        // Whether a schema type picked on the post is output; only while the Rich Snippet module is on.
        schemaTypeEditable: false,
        // Schema type saved on the open post when it loaded, kept as a select option after the user picks another.
        loadedSchemaType: '',
        // Complex schema types the front end prints next to a plain Article for the open post.
        schemaTypesBesideArticle: [],
        // Complex schema types that print nothing for the open post, such as FAQ without questions.
        schemaTypesPrintingNothing: [],
        score: null,
        // Section-keyed map of criterion entries: { basic_seo: [{id,label,status,message,weight}], ... }
        criteria: {},
        // True while an audit-preview request is in flight, so the UI can show a subtle indicator.
        auditing: false,
        dirtyKeys: [],
        _auditTimer: null,
        brokenLinks: {
            enabled: false,
            loading: false,
            queued: false,
            items: [],
            error: '',
            recheckingId: 0,
        },
    }),
    getters: {
        dirty: (state) => state.dirtyKeys.length > 0,
        /**
         * Flat list of every non-pass criterion, ordered by severity then weight
         * descending. The drawer renders this as a RankMath-style actionable
         * checklist so users see exactly what to fix to get to 100%.
         */
        actionItems: (state) => {
            const SEVERITY_RANK = { fail: 3, warning: 2, info: 0, na: 0, pass: -1 }
            const items = []
            for (const [section, list] of Object.entries(state.criteria || {})) {
                for (const c of list) {
                    if (c.status === 'pass') continue
                    items.push({ ...c, section })
                }
            }
            items.sort((a, b) => {
                const rank = (SEVERITY_RANK[b.status] || 0) - (SEVERITY_RANK[a.status] || 0)
                if (rank !== 0) return rank
                return (b.weight || 0) - (a.weight || 0)
            })
            return items
        },
        passCount: (state) => {
            let n = 0
            for (const list of Object.values(state.criteria || {})) {
                for (const c of list) if (c.status === 'pass') n++
            }
            return n
        },
        totalScored: (state) => {
            let n = 0
            for (const list of Object.values(state.criteria || {})) {
                for (const c of list) if (c.status === 'pass' || c.status === 'warning' || c.status === 'fail') n++
            }
            return n
        },
    },
    actions: {
        /**
         * Open the drawer for an object and load its fields.
         *
         * @since 1.0.0
         *
         * @param {number} id     Object ID.
         * @param {string} type   `post`, `term` or `user`.
         * @param {string} [tab]  Tab to show, when the opener asks for one (for example `write`).
         * @returns {Promise<void>}
         */
        async openFor(id, type, tab = '') {
            this.isOpen = true
            this.loading = true
            this.error = ''
            this.requestedTab = tab
            this.activeObject = { id, type }
            this.objectTypeLabel = ''
            this.dirtyKeys = []
            this.score = null
            this.criteria = {}
            try {
                // Load editable fields. For posts, also load the cached audit so
                // the checklist shows up instantly before any edits trigger
                // a recompute.
                const requests = [ fetchObject(type, id) ]
                if (type === 'post') {
                    requests.push(fetchPostScore(id).catch(() => null))
                }
                const [ data, scoreData ] = await Promise.all(requests)
                this.fields = data && data.fields
                    ? { ...EMPTY_FIELDS(), ...data.fields }
                    : EMPTY_FIELDS()
                this.defaults = data && data.defaults && typeof data.defaults === 'object'
                    ? data.defaults
                    : {}
                this.templates = data && data.templates && typeof data.templates === 'object'
                    ? data.templates
                    : {}
                this.categories = data && Array.isArray(data.categories) ? data.categories : []
                this.schemaTypeEditable = !!(data && data.schema_type_editable)
                this.loadedSchemaType = this.fields._statute_seo_schema_type || ''
                this.schemaTypesBesideArticle = data && Array.isArray(data.schema_types_beside_article) ? data.schema_types_beside_article : []
                this.schemaTypesPrintingNothing = data && Array.isArray(data.schema_types_printing_nothing) ? data.schema_types_printing_nothing : []
                this.objectLabel = data && data.label ? data.label : ''
                this.objectTypeLabel = data && data.type_label ? data.type_label : ''
                this.objectUrl = data && data.url ? data.url : ''
                this.score = scoreData && typeof scoreData.score === 'number'
                    ? scoreData.score
                    : null
                // For non-post objects (users/terms) the server-rendered score
                // comes back inside the settings response payload; surface it
                // so the drawer ring matches the chip on the list table.
                if (type !== 'post' && data && typeof data.score === 'number') {
                    this.score = data.score
                }
                // Trigger an initial audit-preview so the checklist hydrates
                // from the saved state. Skip for non-post objects (they have
                // no audit engine — the chip uses a simpler completeness score
                // computed server-side on every save).
                if (type === 'post') {
                    this._scheduleAuditPreview(0)
                }
            } catch (err) {
                this.fields = EMPTY_FIELDS()
                this.defaults = {}
                this.templates = {}
                this.categories = []
                this.schemaTypeEditable = false
                this.loadedSchemaType = ''
                this.schemaTypesBesideArticle = []
                this.schemaTypesPrintingNothing = []
                this.error = err.message || 'Failed to load data.'
            } finally {
                this.loading = false
            }
        },
        /**
         * Reload the open post's saved fields and score in place.
         *
         * Used after the server changed the post (an AI optimize, a revert or an
         * inserted link) so the drawer neither shows nor saves back stale values.
         * Fields the user edited but has not saved keep their values and stay
         * dirty, so the edit is neither lost nor silently marked saved. Unlike
         * openFor() it keeps the active tab mounted.
         *
         * @since 1.0.0
         *
         * @returns {Promise<void>}
         */
        async refresh() {
            if (!this.activeObject || this.activeObject.type !== 'post') return
            const id = this.activeObject.id
            try {
                const [ data, scoreData ] = await Promise.all([
                    fetchObject('post', id),
                    fetchPostScore(id).catch(() => null),
                ])
                if (!this.activeObject || this.activeObject.id !== id) return
                if (data && data.fields) {
                    const unsaved = {}
                    for (const key of this.dirtyKeys) {
                        unsaved[key] = this.fields[key]
                    }
                    this.fields = { ...EMPTY_FIELDS(), ...data.fields, ...unsaved }
                }
                if (scoreData && typeof scoreData.score === 'number') {
                    this.score = scoreData.score
                }
                this._scheduleAuditPreview(0)
            } catch (err) {
                // Keep the current values; the reload hint still applies.
            }
        },
        close() {
            this.isOpen = false
            this.error = ''
            if (this._auditTimer) {
                clearTimeout(this._auditTimer)
                this._auditTimer = null
            }
        },
        update(key, value) {
            this.fields[key] = value
            if (!this.dirtyKeys.includes(key)) {
                this.dirtyKeys.push(key)
            }
            // Recompute the audit so the score and checklist update as the user types.
            this._scheduleAuditPreview()
        },
        /**
         * Internal: schedule a debounced audit-preview request against the
         * current draft fields. Posts only; other object types lack an audit
         * engine. The most recent call wins — earlier scheduled calls are
         * cancelled.
         *
         * @param {number} [delay] Override the default debounce delay.
         */
        _scheduleAuditPreview(delay = AUDIT_DEBOUNCE_MS) {
            if (!this.activeObject || this.activeObject.type !== 'post') return
            if (this._auditTimer) {
                clearTimeout(this._auditTimer)
            }
            this._auditTimer = setTimeout(() => {
                this._auditTimer = null
                this._runAuditPreview()
            }, delay)
        },
        async _runAuditPreview() {
            if (!this.activeObject || this.activeObject.type !== 'post') return
            this.auditing = true
            try {
                const audit = await previewAudit(this.activeObject.id, this.fields)
                if (typeof audit.score === 'number') this.score = audit.score
                this.criteria = audit.criteria && typeof audit.criteria === 'object' ? audit.criteria : {}
            } catch (err) {
                // Silent — keep the last good values. The save-time audit will
                // surface persistent issues; we don't want every transient
                // network blip to confuse the user mid-edit.
            } finally {
                this.auditing = false
            }
        },
        async loadBrokenLinks() {
            if (!this.activeObject || this.activeObject.type !== 'post') return
            this.brokenLinks.loading = true
            this.brokenLinks.error = ''
            try {
                const data = await fetchBrokenLinks(this.activeObject.id)
                this.brokenLinks.enabled = !!data.enabled
                this.brokenLinks.items = Array.isArray(data.links) ? data.links : []
            } catch (err) {
                this.brokenLinks.error = err.message || 'Failed to load broken links.'
            } finally {
                this.brokenLinks.loading = false
            }
        },
        async recheckAllBrokenLinks() {
            if (!this.activeObject || this.activeObject.type !== 'post') return
            this.brokenLinks.queued = true
            this.brokenLinks.error = ''
            try {
                await enqueueBrokenLinksCheck(this.activeObject.id)
            } catch (err) {
                this.brokenLinks.error = err.message || 'Failed to queue recheck.'
                this.brokenLinks.queued = false
            }
        },
        async recheckOneBrokenLink(linkId) {
            const id = Number(linkId)
            if (!id) return
            this.brokenLinks.recheckingId = id
            this.brokenLinks.error = ''
            try {
                const payload = await recheckBrokenLink(id)
                const result = payload && payload.result ? payload.result : null
                if (result && result.resolved) {
                    this.brokenLinks.items = this.brokenLinks.items.filter((row) => row.id !== id)
                } else if (result) {
                    this.brokenLinks.items = this.brokenLinks.items.map((row) =>
                        row.id === id
                            ? {
                                ...row,
                                status_code: result.status_code,
                                error_message: result.error_message,
                                last_checked: result.last_checked || row.last_checked,
                            }
                            : row,
                    )
                }
            } catch (err) {
                this.brokenLinks.error = err.message || 'Recheck failed.'
            } finally {
                this.brokenLinks.recheckingId = 0
            }
        },
        async save() {
            if (!this.activeObject || !this.dirty) return
            this.saving = true
            this.error = ''
            try {
                const payload = {}
                for (const key of this.dirtyKeys) {
                    payload[key] = this.fields[key]
                }
                const saveResp = await saveObject(this.activeObject.type, this.activeObject.id, payload)
                this.dirtyKeys = []
                // Settings save now re-runs the audit server-side and returns
                // the fresh score. Adopt it directly so the drawer matches
                // what the post list will show on next render.
                if (saveResp && typeof saveResp.score === 'number') {
                    this.score = saveResp.score
                }
                window.dispatchEvent(new CustomEvent('statute-seo:saved', {
                    detail: {
                        id: this.activeObject.id,
                        type: this.activeObject.type,
                        score: this.score,
                    },
                }))
                // Re-audit after save so the checklist reflects the persisted truth.
                this._scheduleAuditPreview(0)
            } catch (err) {
                this.error = err.message || 'Save failed.'
            } finally {
                this.saving = false
            }
        },
    },
})
