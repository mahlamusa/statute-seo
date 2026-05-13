/**
 * Statute SEO - Pinia store for the universal drawer.
 *
 * @since 1.0.0
 */
import { defineStore } from 'pinia'
import { fetchObject, fetchPostScore, saveObject } from './api'

const EMPTY_FIELDS = () => ({
    _statute_seo_title: '',
    _statute_seo_meta_description: '',
    _statute_seo_focus_keywords: [],
    _statute_seo_h1_tag: '',
    _statute_seo_geo_target: '',
    _statute_seo_pillar_content: false,
    _statute_seo_canonical_url: '',
    _statute_seo_robots_noindex: false,
    _statute_seo_robots_nofollow: false,
    _statute_seo_schema_type: '',
    _statute_seo_facebook_title: '',
    _statute_seo_facebook_description: '',
    _statute_seo_facebook_image: '',
    _statute_seo_twitter_title: '',
    _statute_seo_twitter_description: '',
    _statute_seo_twitter_image: '',
})

export const useDrawerStore = defineStore('statuteSeoDrawer', {
    state: () => ({
        isOpen: false,
        loading: false,
        saving: false,
        error: '',
        activeObject: null,
        objectLabel: '',
        objectUrl: '',
        fields: EMPTY_FIELDS(),
        score: null,
        dirtyKeys: [],
    }),
    getters: {
        dirty: (state) => state.dirtyKeys.length > 0,
    },
    actions: {
        async openFor(id, type) {
            this.isOpen = true
            this.loading = true
            this.error = ''
            this.activeObject = { id, type }
            this.dirtyKeys = []
            this.score = null
            try {
                // Fetch the editable fields and (for posts) the audit-computed
                // score in parallel. The score endpoint only exists for posts,
                // so we skip it for terms/users.
                const requests = [ fetchObject(type, id) ]
                if (type === 'post') {
                    requests.push(fetchPostScore(id).catch(() => null))
                }
                const [ data, scoreData ] = await Promise.all(requests)
                this.fields = data && data.fields
                    ? { ...EMPTY_FIELDS(), ...data.fields }
                    : EMPTY_FIELDS()
                this.objectLabel = data && data.label ? data.label : ''
                this.objectUrl = data && data.url ? data.url : ''
                this.score = scoreData && typeof scoreData.score === 'number'
                    ? scoreData.score
                    : null
            } catch (err) {
                this.fields = EMPTY_FIELDS()
                this.error = err.message || 'Failed to load data.'
            } finally {
                this.loading = false
            }
        },
        close() {
            this.isOpen = false
            this.error = ''
        },
        update(key, value) {
            this.fields[key] = value
            if (!this.dirtyKeys.includes(key)) {
                this.dirtyKeys.push(key)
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
                await saveObject(this.activeObject.type, this.activeObject.id, payload)
                this.dirtyKeys = []
                window.dispatchEvent(new CustomEvent('statute-seo:saved', {
                    detail: {
                        id: this.activeObject.id,
                        type: this.activeObject.type,
                    },
                }))
            } catch (err) {
                this.error = err.message || 'Save failed.'
            } finally {
                this.saving = false
            }
        },
    },
})
