/**
 * SEO Maestro - Pinia store for the universal drawer.
 *
 * @since 1.0.0
 */
import { defineStore } from 'pinia'
import { fetchObject, fetchPostScore, saveObject } from './api'

const EMPTY_FIELDS = () => ({
    _seo_maestro_title: '',
    _seo_maestro_meta_description: '',
    _seo_maestro_focus_keywords: [],
    _seo_maestro_h1_tag: '',
    _seo_maestro_geo_target: '',
    _seo_maestro_pillar_content: false,
    _seo_maestro_canonical_url: '',
    _seo_maestro_robots_noindex: false,
    _seo_maestro_robots_nofollow: false,
    _seo_maestro_schema_type: '',
    _seo_maestro_facebook_title: '',
    _seo_maestro_facebook_description: '',
    _seo_maestro_facebook_image: '',
    _seo_maestro_twitter_title: '',
    _seo_maestro_twitter_description: '',
    _seo_maestro_twitter_image: '',
})

export const useDrawerStore = defineStore('seoMaestroDrawer', {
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
                window.dispatchEvent(new CustomEvent('seo-maestro:saved', {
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
