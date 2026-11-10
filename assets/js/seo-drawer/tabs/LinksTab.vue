<template>
    <div class="dtab">
        <!-- Summary card -->
        <section class="dcard dcard--lg">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Broken link detection', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ headline }}</h2>
                </div>
                <div class="row">
                    <DotPill v-if="!brokenLinks.enabled" tone="gold">
                        <Icon name="bolt" :size="10" />
                        {{ __( 'Disabled in Settings', 'statute-seo' ) }}
                    </DotPill>
                    <DotPill v-else-if="brokenLinks.items.length > 0" tone="red">
                        {{ brokenLinks.items.length }}
                    </DotPill>
                    <DotPill v-else tone="green">
                        <Icon name="check" :size="10" />
                        {{ __( 'All good', 'statute-seo' ) }}
                    </DotPill>
                </div>
            </div>
            <div class="hint">
                {{ description }}
            </div>
            <div class="row" style="margin-top: 12px; gap: 8px;">
                <button
                    class="btn"
                    type="button"
                    :disabled="!brokenLinks.enabled || brokenLinks.queued || brokenLinks.loading"
                    @click="onRecheckAll"
                >
                    <Icon name="refresh" :size="12" />
                    {{ brokenLinks.queued ? __( 'Queued — refresh soon', 'statute-seo' ) : __( 'Recheck all links', 'statute-seo' ) }}
                </button>
                <button
                    class="btn btn--ghost"
                    type="button"
                    :disabled="brokenLinks.loading"
                    @click="loadList"
                >
                    <Icon name="arrow-right" :size="12" />
                    {{ __( 'Refresh', 'statute-seo' ) }}
                </button>
            </div>
            <div v-if="brokenLinks.error" class="drawer__error" style="margin-top: 12px;">
                {{ brokenLinks.error }}
            </div>
        </section>

        <!-- Loading state -->
        <section v-if="brokenLinks.loading && brokenLinks.items.length === 0" class="dcard">
            <div class="hint">
                <Icon name="refresh" :size="12" />
                {{ __( 'Loading broken-link data…', 'statute-seo' ) }}
            </div>
        </section>

        <!-- Empty / disabled state -->
        <section v-else-if="!brokenLinks.enabled" class="dcard">
            <div class="hint">
                {{ __( 'Turn on broken link detection under Settings → Broken Link Detection to start scanning links in this post.', 'statute-seo' ) }}
            </div>
        </section>
        <section v-else-if="brokenLinks.items.length === 0" class="dcard">
            <div class="hint">
                {{ __( 'No broken links recorded for this post yet. Save the post to trigger a scan or click "Recheck all links" above.', 'statute-seo' ) }}
            </div>
        </section>

        <!-- Broken link list -->
        <section v-else class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Broken links', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Detected issues', 'statute-seo' ) }}</h2>
                </div>
            </div>
            <ul class="links-list">
                <li v-for="row in brokenLinks.items" :key="row.id" class="links-list__row">
                    <div class="links-list__main">
                        <a class="links-list__url mono" :href="row.url" target="_blank" rel="noreferrer noopener" :title="row.url">
                            {{ truncate( row.url ) }}
                        </a>
                        <div class="links-list__meta">
                            <DotPill :tone="row.status_code ? 'red' : 'gold'">
                                <span class="mono">{{ row.status_code ? row.status_code : __( 'Error', 'statute-seo' ) }}</span>
                            </DotPill>
                            <span v-if="row.error_message" class="dim">{{ row.error_message }}</span>
                            <span class="dim">
                                {{ __( 'Last checked:', 'statute-seo' ) }} {{ row.last_checked }}
                            </span>
                        </div>
                    </div>
                    <button
                        class="btn btn--ghost"
                        type="button"
                        :disabled="brokenLinks.recheckingId === row.id"
                        @click="() => store.recheckOneBrokenLink(row.id)"
                    >
                        <Icon
                            :name="brokenLinks.recheckingId === row.id ? 'refresh' : 'arrow-right'"
                            :size="12"
                        />
                        {{ brokenLinks.recheckingId === row.id ? __( 'Checking…', 'statute-seo' ) : __( 'Recheck', 'statute-seo' ) }}
                    </button>
                </li>
            </ul>
        </section>

        <!-- Internal link suggestions -->
        <section v-if="postId" class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'AI', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Internal link suggestions', 'statute-seo' ) }}</h2>
                </div>
            </div>
            <div class="hint">
                {{ __( 'Links from this post to your other published posts and pages. Nothing is added to the post until you insert a suggestion.', 'statute-seo' ) }}
            </div>
            <div style="margin-top: 12px;">
                <InternalLinksPanel :post-id="postId" @inserted="onLinkInserted" />
            </div>
            <div v-if="reloadHint" class="hint" style="margin-top: 12px;">
                {{ reloadHint }}
                <button v-if="needsReload" class="btn btn--ghost btn--sm" type="button" @click="reloadPage">
                    <Icon name="refresh" :size="12" />
                    {{ __( 'Reload now', 'statute-seo' ) }}
                </button>
            </div>
        </section>
    </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import { OBJECT_TYPES } from '../constants'
import DotPill from '@/js/components/ui/DotPill.vue'
import Icon    from '@/js/components/ui/Icon.vue'
import InternalLinksPanel from '@/js/internal-links/InternalLinksPanel.vue'

const store = useDrawerStore()
const brokenLinks = computed(() => store.brokenLinks)

const postId = computed(() => (store.activeObject?.type === OBJECT_TYPES.POST ? Number(store.activeObject.id) || 0 : 0))
const reloadHint = ref('')
const needsReload = ref(false)

watch(postId, () => {
    reloadHint.value = ''
    needsReload.value = false
})

/**
 * Bring the page up to date after a suggested link was inserted on the server.
 *
 * The drawer refreshes in place. A block editor open on the post with no
 * unsaved edits reloads; any other editor open on the post asks the user to
 * reload, so saving the post does not overwrite the new link.
 *
 * @returns {void}
 */
function onLinkInserted() {
    store.refresh()

    const onEditScreen = window.pagenow === 'post' || window.pagenow === 'page' || document.body.classList.contains('post-php')
    if (!onEditScreen) return

    const data   = window.wp && window.wp.data
    const editor = data && typeof data.select === 'function' ? data.select('core/editor') : null
    if (editor && typeof editor.getCurrentPostId === 'function' && editor.getCurrentPostId()) {
        if (editor.getCurrentPostId() !== postId.value) return
        if (!editor.isEditedPostDirty()) {
            reloadHint.value = __( 'Reloading the editor…', 'statute-seo' )
            window.location.reload()
            return
        }
    }
    reloadHint.value = __( 'Reload this page before you keep editing, otherwise saving the post would overwrite the new link.', 'statute-seo' )
    needsReload.value = true
}

/**
 * Reload the page so the editor shows the saved content.
 *
 * @returns {void}
 */
function reloadPage() {
    window.location.reload()
}

const headline = computed(() => {
    if (!store.brokenLinks.enabled) {
        return __( 'Detection is currently off', 'statute-seo' )
    }
    if (store.brokenLinks.items.length === 0) {
        return __( 'No broken links detected', 'statute-seo' )
    }
    return __( 'Broken links found in this post', 'statute-seo' )
})

const description = computed(() => {
    if (!store.brokenLinks.enabled) {
        return __( 'When enabled, links inside post content are checked on save and via a daily background scan. Broken links surface here with their HTTP status.', 'statute-seo' )
    }
    return __( 'Links flagged below returned a 4xx/5xx status, timed out, or could not be reached. Fix or remove them, then save the post to recheck.', 'statute-seo' )
})

function truncate(url) {
    if (!url) return ''
    if (url.length <= 60) return url
    return url.slice(0, 30) + '…' + url.slice(-25)
}

async function onRecheckAll() {
    const baselineLastChecked = brokenLinks.value.items.reduce(
        (acc, row) => (row.last_checked && row.last_checked > acc ? row.last_checked : acc),
        '',
    )
    await store.recheckAllBrokenLinks()
    // Bounded poll: Action Scheduler runs the job out-of-band, so wait for any
    // row's last_checked to advance past the pre-recheck baseline. Caps at 5
    // attempts × ~1.5s so a stuck queue never hangs the UI.
    try {
        for (let attempt = 0; attempt < 5; attempt++) {
            await new Promise((resolve) => setTimeout(resolve, 1500))
            await store.loadBrokenLinks()
            const advanced = brokenLinks.value.items.some(
                (row) => row.last_checked && row.last_checked > baselineLastChecked,
            )
            if (advanced || brokenLinks.value.items.length === 0) break
        }
    } finally {
        store.brokenLinks.queued = false
    }
}

function loadList() {
    store.loadBrokenLinks()
}

onMounted(loadList)
</script>

<style scoped>
.links-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.links-list__row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px;
    border: 1px solid rgba(0, 0, 0, 0.08);
    border-radius: 6px;
}
.links-list__main {
    flex: 1;
    min-width: 0;
}
.links-list__url {
    display: block;
    font-size: 13px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.links-list__meta {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 6px;
    font-size: 11px;
    flex-wrap: wrap;
}
</style>
