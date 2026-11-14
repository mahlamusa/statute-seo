<template>
    <section class="card voice-learn" :aria-label="__( 'Learn from my posts', 'statute-seo' )">
        <div class="voice-learn__head">
            <div>
                <div class="eyebrow">{{ __( 'Learn from my posts', 'statute-seo' ) }}</div>
                <p class="dim voice-learn__lead">
                    {{ sprintf( /* translators: 1: fewest posts, 2: most posts */ __( 'Pick %1$d to %2$d published posts that sound like you. Statute Cloud drafts a profile from them; you check it and save it.', 'statute-seo' ), min, max ) }}
                    <template v-if="price !== null">
                        {{ sprintf( /* translators: %d: credits */ _n( 'Costs %d credit.', 'Costs %d credits.', price, 'statute-seo' ), price ) }}
                    </template>
                </p>
            </div>
            <button type="button" class="btn btn--ghost btn--sm" @click="close">{{ __( 'Close', 'statute-seo' ) }}</button>
        </div>

        <p v-if="!moduleOn" class="voice-learn__note" role="status">
            {{ __( 'Learning from posts needs the Content AI writer module. Switch it on in Statute SEO > Modules.', 'statute-seo' ) }}
        </p>

        <p v-else-if="unavailable" class="voice-learn__note" role="status">
            {{ __( 'Learn from my posts is not available on Statute Cloud yet. Fill in the profile yourself for now.', 'statute-seo' ) }}
        </p>

        <template v-else>
            <form class="voice-learn__search" role="search" @submit.prevent="loadPosts">
                <input v-model="search" type="search" class="input" :placeholder="__( 'Search published posts', 'statute-seo' )" :aria-label="__( 'Search published posts', 'statute-seo' )" />
                <button type="submit" class="btn btn--sm" :disabled="loadingPosts">{{ __( 'Search', 'statute-seo' ) }}</button>
            </form>

            <ul v-if="pickedPosts.length" class="voice-learn__picked" :aria-label="__( 'Picked posts', 'statute-seo' )">
                <li v-for="post in pickedPosts" :key="post.id">
                    <span>{{ post.title || __( '(no title)', 'statute-seo' ) }}</span>
                    <button type="button" class="btn btn--ghost btn--sm" :disabled="busy" @click="toggle(post)">
                        {{ __( 'Remove', 'statute-seo' ) }}<span class="screen-reader-text"> {{ post.title }}</span>
                    </button>
                </li>
            </ul>

            <p v-if="loadingPosts" class="dim">{{ __( 'Loading posts…', 'statute-seo' ) }}</p>
            <p v-else-if="postsError" class="voice-learn__error" role="alert">{{ postsError }}</p>
            <p v-else-if="posts.length === 0" class="dim">{{ __( 'No published posts found.', 'statute-seo' ) }}</p>
            <fieldset v-else class="voice-learn__posts" :disabled="busy">
                <legend class="screen-reader-text">{{ __( 'Posts to learn from', 'statute-seo' ) }}</legend>
                <label v-for="post in posts" :key="post.id" class="voice-learn__post">
                    <input
                        type="checkbox"
                        :value="post.id"
                        :checked="picked.includes(post.id)"
                        :disabled="!picked.includes(post.id) && picked.length >= max"
                        @change="toggle(post)"
                    />
                    <span class="voice-learn__title">{{ post.title || __( '(no title)', 'statute-seo' ) }}</span>
                    <span class="dim voice-learn__meta">{{ post.type }} · {{ post.date }}</span>
                </label>
            </fieldset>

            <p class="voice-learn__status" role="status" aria-live="polite">{{ status }}</p>
            <p v-if="runError" class="voice-learn__error" role="alert">{{ runError }}</p>

            <div class="voice-learn__actions">
                <span class="dim">{{ sprintf( /* translators: 1: posts picked, 2: most posts */ __( '%1$d of %2$d picked', 'statute-seo' ), picked.length, max ) }}</span>
                <button v-if="busy" type="button" class="btn btn--sm" @click="run.stop()">{{ __( 'Stop', 'statute-seo' ) }}</button>
                <button v-else type="button" class="btn btn--primary btn--sm" :disabled="picked.length < min || picked.length > max" @click="learn">
                    {{ runError ? __( 'Try again', 'statute-seo' ) : __( 'Draft a profile', 'statute-seo' ) }}
                </button>
            </div>
        </template>
    </section>
</template>

<script setup>
/**
 * Statute SEO - Learn from my posts.
 *
 * Lists published posts, lets the administrator pick three to five, and
 * streams a draft voice profile from Statute Cloud. The draft goes to the
 * profile form (`draft` event) to be checked and saved; nothing is saved
 * here. When Statute Cloud does not offer voice learning yet, the panel says
 * so and the profile can still be filled in by hand.
 *
 * @since 1.0.0
 */
import { computed, onMounted, reactive, ref } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import { refreshCloudContext, useCloudContext } from '@/js/cloud/cloudContext'
import { handleCloudError, normalizeCloudError } from '@/js/cloud/handleCloudError'
import { initialRunState } from '@/js/writing/createWritingRun'
import { readStream } from '@/js/writing/streamClient'
import { parseVoiceDraft } from '@/js/writing/voiceDraft'
import { createVoiceLearn, isLearnUnavailable, learnRun, listLearnPosts } from '@/js/writing/voiceLearn'

const emit = defineEmits(['draft', 'close'])

const cloud = useCloudContext()
const moduleOn = Boolean((((window.statuteSeoConfig || {}).modules) || {}).contentWriter)

const posts = ref([])
// Picked posts stay listed when a new search no longer shows them.
const pickedPosts = ref([])
const picked = computed(() => pickedPosts.value.map((post) => post.id))
const search = ref('')
const min = ref(3)
const max = ref(5)
const loadingPosts = ref(false)
const postsError = ref('')
const unreadable = ref(false)

const run = createVoiceLearn({
    state: reactive(initialRunState()),
    readStream,
    handleError: handleCloudError,
    afterRun: () => refreshCloudContext(true),
})

const price = computed(() => {
    const writing = cloud.pricing && cloud.pricing.writing
    return writing && typeof writing.voice_learn_credits === 'number' ? writing.voice_learn_credits : null
})
const busy = computed(() => run.state.status === 'preparing' || run.state.status === 'streaming')
const unavailable = computed(() => isLearnUnavailable(run.state.error))
const status = computed(() => (busy.value ? __( 'Reading your posts and drafting a profile…', 'statute-seo' ) : ''))
const runError = computed(() => {
    if (unreadable.value) return __( 'The draft from Statute Cloud could not be read. Try again.', 'statute-seo' )
    if (run.state.status === 'stopped') return __( 'Stopped. Nothing was drafted.', 'statute-seo' )
    const error = run.state.error
    // A credits, plan or connect problem opens its dialog instead.
    if (!error || unavailable.value || normalizeCloudError(error) || !['failed', 'interrupted'].includes(run.state.status)) return ''
    return error.message || __( 'Statute Cloud could not draft a profile. Try again.', 'statute-seo' )
})

/**
 * Load the posts that match the search.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function loadPosts() {
    loadingPosts.value = true
    postsError.value = ''
    try {
        const data = await listLearnPosts(search.value.trim())
        posts.value = data.posts || []
        min.value = data.min || min.value
        max.value = data.max || max.value
    } catch (error) {
        postsError.value = (error && error.message) || __( 'Could not load your posts.', 'statute-seo' )
    } finally {
        loadingPosts.value = false
    }
}

/**
 * Pick or unpick a post.
 *
 * @since 1.0.0
 *
 * @param {Object} post Post from the list.
 * @returns {void}
 */
function toggle(post) {
    pickedPosts.value = picked.value.includes(post.id) ? pickedPosts.value.filter((one) => one.id !== post.id) : [...pickedPosts.value, post]
}

/**
 * Draft a profile from the picked posts and hand it to the form.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function learn() {
    unreadable.value = false
    await run.start(learnRun(picked.value))
    if (run.state.status !== 'done') return
    const draft = parseVoiceDraft(run.state.text)
    if (draft) {
        emit('draft', draft)
    } else {
        unreadable.value = true
    }
}

/**
 * Stop any run and close the panel.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function close() {
    run.stop()
    emit('close')
}

onMounted(() => {
    if (moduleOn) loadPosts()
})
</script>

<style scoped>
.voice-learn__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 12px;
}
.voice-learn__lead {
    margin: 4px 0 0;
    font-size: 12.5px;
}
.voice-learn__note {
    margin: 0;
    font-size: 13px;
}
.voice-learn__search {
    display: flex;
    gap: 8px;
    margin-bottom: 12px;
}
.voice-learn__search .input {
    flex: 1;
    min-width: 0;
}
.voice-learn__picked {
    margin: 0 0 12px;
    padding: 0;
    list-style: none;
    font-size: 13px;
}
.voice-learn__picked li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    overflow-wrap: anywhere;
}
.voice-learn__posts {
    border: 0;
    margin: 0;
    padding: 0;
    max-height: 320px;
    overflow-y: auto;
}
.voice-learn__post {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 6px 10px;
    padding: 6px 0;
    border-bottom: 1px solid var(--line);
    font-size: 13px;
    cursor: pointer;
}
.voice-learn__title {
    flex: 1 1 180px;
    min-width: 0;
    overflow-wrap: anywhere;
}
.voice-learn__meta {
    font-size: 12px;
}
.voice-learn__status {
    min-height: 1em;
    margin: 8px 0 0;
    font-size: 12.5px;
}
.voice-learn__error {
    color: var(--red);
    font-size: 12.5px;
}
.voice-learn__actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 8px;
}
</style>
