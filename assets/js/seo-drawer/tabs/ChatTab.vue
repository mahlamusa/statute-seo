<template>
    <div class="dtab">
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Chat with AI', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Ask about this post', 'statute-seo' ) }}</h2>
                    <p class="dim" style="margin-top: 6px; font-size: 13px; line-height: 1.5;">
                        {{ __( 'The AI knows this post, its focus keyword and its SEO checks. It only suggests: nothing in your post changes until you use a reply.', 'statute-seo' ) }}
                    </p>
                </div>
            </div>

            <div class="chat-bar">
                <label class="chat-field chat-bar__list">
                    <span class="chat-field__label">{{ __( 'Conversation', 'statute-seo' ) }}</span>
                    <select class="select" :value="activeId" :disabled="busy || loadingList" @change="openConversation(Number($event.target.value))">
                        <option :value="0">{{ __( 'New chat', 'statute-seo' ) }}</option>
                        <option v-for="conversation in conversations" :key="conversation.id" :value="conversation.id">
                            {{ conversation.title || __( 'Untitled chat', 'statute-seo' ) }}
                        </option>
                    </select>
                </label>
                <button type="button" class="btn btn--sm" :disabled="busy || (activeId === 0 && messages.length === 0)" @click="newChat">
                    <Icon name="plus" :size="12" />
                    {{ __( 'New chat', 'statute-seo' ) }}
                </button>
            </div>
            <p v-if="listError" class="dim" role="alert" style="font-size: 12.5px; margin: 8px 0 0;">{{ listError }}</p>
        </section>

        <section class="dcard">
            <p v-if="loadingMessages" class="dim" role="status" style="font-size: 12.5px; margin: 0;">{{ __( 'Loading the chat…', 'statute-seo' ) }}</p>

            <div v-else-if="messages.length === 0 && !busy" class="chat-starters">
                <p class="dim" style="font-size: 12.5px; margin: 0 0 8px;">{{ __( 'Try asking:', 'statute-seo' ) }}</p>
                <div class="chat-starters__list">
                    <button v-for="prompt in starters" :key="prompt" type="button" class="btn btn--ghost btn--sm" @click="useStarter(prompt)">
                        {{ prompt }}
                    </button>
                </div>
            </div>

            <ol v-else class="chat-log" :aria-label="__( 'Messages', 'statute-seo' )">
                <li v-for="(message, index) in messages" :key="message.id || `new-${index}`" :class="['chat-msg', `chat-msg--${message.role}`]">
                    <div class="chat-msg__who">{{ message.role === 'user' ? __( 'You', 'statute-seo' ) : __( 'AI', 'statute-seo' ) }}</div>
                    <!-- eslint-disable-next-line vue/no-v-html -- Sanitized with the insertion allow list in replyHtml(). -->
                    <div v-if="message.role === 'assistant'" class="chat-msg__text chat-msg__text--html" v-html="replyHtml(message.content)" />
                    <div v-else class="chat-msg__text">{{ message.content }}</div>
                    <div v-if="message.role === 'assistant'" class="chat-msg__actions">
                        <button type="button" class="btn btn--ghost btn--sm" @click="copy(message.content)">{{ __( 'Copy', 'statute-seo' ) }}</button>
                        <button type="button" class="btn btn--ghost btn--sm" @click="apply('insert', message.content)">{{ __( 'Insert at cursor', 'statute-seo' ) }}</button>
                        <button type="button" class="btn btn--ghost btn--sm" @click="apply('replace', message.content)">{{ __( 'Replace selection', 'statute-seo' ) }}</button>
                        <button v-if="message.targets && message.targets.seoTitle" type="button" class="btn btn--ghost btn--sm" @click="useAsField('_statute_seo_title', message.content)">
                            {{ __( 'Use as SEO title', 'statute-seo' ) }}
                        </button>
                        <button v-if="message.targets && message.targets.metaDescription" type="button" class="btn btn--ghost btn--sm" @click="useAsField('_statute_seo_meta_description', message.content)">
                            {{ __( 'Use as meta description', 'statute-seo' ) }}
                        </button>
                    </div>
                </li>
                <template v-if="busy">
                    <li class="chat-msg chat-msg--user">
                        <div class="chat-msg__who">{{ __( 'You', 'statute-seo' ) }}</div>
                        <div class="chat-msg__text">{{ pendingMessage }}</div>
                    </li>
                    <li class="chat-msg chat-msg--assistant" aria-busy="true">
                        <div class="chat-msg__who">{{ __( 'AI', 'statute-seo' ) }}</div>
                        <!-- Screen readers get the sentence announcements below instead of every token. -->
                        <!-- eslint-disable-next-line vue/no-v-html -- Sanitized with the insertion allow list in replyHtml(). -->
                        <div v-if="state.text" class="chat-msg__text chat-msg__text--html" aria-hidden="true" v-html="replyHtml(state.text)" />
                        <div v-else class="chat-msg__text" aria-hidden="true">{{ __( 'Thinking…', 'statute-seo' ) }}<span class="chat-caret" /></div>
                    </li>
                </template>
            </ol>
            <div class="chat-live" role="status" aria-live="polite" aria-atomic="false">{{ announcement }}</div>
            <p v-if="notice" class="dim" role="status" style="font-size: 12.5px; margin: 8px 0 0;">{{ notice }}</p>
        </section>

        <section class="dcard">
            <label class="chat-field">
                <span class="chat-field__label">{{ __( 'Your message', 'statute-seo' ) }}</span>
                <textarea
                    ref="draftInput"
                    v-model="draft"
                    class="input"
                    rows="3"
                    :maxlength="CHAT_LIMITS.message"
                    :placeholder="__( 'For example: suggest a stronger opening sentence.', 'statute-seo' )"
                />
            </label>

            <div class="chat-row">
                <label class="chat-field">
                    <span class="chat-field__label">{{ __( 'Quality', 'statute-seo' ) }}</span>
                    <select v-model="tier" class="select">
                        <option value="standard">{{ __( 'Standard (fast)', 'statute-seo' ) }}</option>
                        <option value="premium">{{ __( 'Premium (best quality)', 'statute-seo' ) }}</option>
                    </select>
                </label>
                <VoicePicker v-model="voiceId" />
            </div>

            <CreditEstimate :tier="tier" :max-words="CHAT_MAX_WORDS" :input-words="inputWords" />

            <div class="row" style="gap: 8px; flex-wrap: wrap; margin-top: 12px;">
                <AiActionButton
                    :label="__( 'Send', 'statute-seo' )"
                    :busy-label="__( 'Replying…', 'statute-seo' )"
                    icon="spark"
                    :action="tier === 'premium' ? 'write.premium' : ''"
                    :cost="estimate ? estimate.max : null"
                    :run="send"
                    :disabled="draft.trim() === '' || busy || loadingMessages"
                    @error="onError"
                />
                <button v-if="busy" type="button" class="btn" @click="run.stop()">
                    {{ __( 'Stop', 'statute-seo' ) }}
                </button>
            </div>
            <p v-if="message" class="dim" role="alert" style="font-size: 12.5px; margin: 8px 0 0;">{{ message }}</p>
        </section>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Drawer Chat tab.
 *
 * A chat about the open post. Each turn sends the post title and content,
 * the selected text or the text before the cursor, the focus keyword, the
 * failing SEO checks, the site name and tagline, the voice profile and the
 * last 20 messages, and the reply streams in. A reply never changes the
 * post on its own: Copy, Insert at cursor and Replace selection go through
 * the editor adapter, and Use as SEO title and Use as meta description fill
 * only that drawer field (shown when Statute Cloud says the reply fits and
 * the user asked for one), which the user then saves.
 *
 * Conversations are kept on this site per user and post. The most recent
 * one opens with the tab, so a chat carries on after the editor is closed
 * and opened again. Shown only when the Content AI writer module is on and
 * the user may use it.
 *
 * @since 1.0.0
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import Icon from '@/js/components/ui/Icon.vue'
import CreditEstimate from '@/js/writing/components/CreditEstimate.vue'
import VoicePicker from '@/js/writing/components/VoicePicker.vue'
import chatApi from '@/js/writing/chatApi'
import { CHAT_LIMITS, CHAT_MAX_WORDS, buildChatInput, failingChecks, replyAsField, replyHtml } from '@/js/writing/chatContext'
import { outputText } from '@/js/writing/historyApi'
import { runChatTurn } from '@/js/writing/chatTurn'
import { initialRunState } from '@/js/writing/createWritingRun'
import { countWords, estimateFromContext } from '@/js/writing/estimate'
import { pickEditorAdapter } from '@/js/writing/pickEditorAdapter'
import { applyPreviewAction, createSentenceAnnouncer } from '@/js/writing/previewState'
import { useWritingRun } from '@/js/writing/useWritingRun'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { useDrawerStore } from '../store'

const store = useDrawerStore()
const cloud = useCloudContext()
const run = useWritingRun()
const state = run.state
const config = window.statuteSeoDrawer || {}

const starters = [
    __( 'Why is my SEO score low?', 'statute-seo' ),
    __( 'Write an introduction', 'statute-seo' ),
    __( 'Suggest headings I\'m missing', 'statute-seo' ),
    __( 'Make this paragraph clearer', 'statute-seo' ),
]

const conversations = ref([])
const activeId = ref(0)
const messages = ref([])
const loadingList = ref(false)
const loadingMessages = ref(false)
const listError = ref('')
const draft = ref('')
const draftInput = ref(null)
const pendingMessage = ref('')
const tier = ref('standard')
const voiceId = ref('')
const message = ref('')
const notice = ref('')
const announcement = ref('')
const contextWords = ref(0)

const postId = computed(() => Number(store.activeObject && store.activeObject.id) || 0)
const busy = computed(() => state.status === 'preparing' || state.status === 'streaming')
const inputWords = computed(() => contextWords.value + countWords(draft.value))
const estimate = computed(() => estimateFromContext(cloud, { tier: tier.value, maxWords: CHAT_MAX_WORDS, inputWords: inputWords.value }))

let announcer = createSentenceAnnouncer()
let noticeTimer = null

/**
 * The post title in the editor, including unsaved changes.
 *
 * @since 1.0.0
 *
 * @returns {string} Title.
 */
function postTitle() {
    try {
        const title = window.wp && window.wp.data && window.wp.data.select('core/editor') && window.wp.data.select('core/editor').getEditedPostAttribute('title')
        if (typeof title === 'string' && title !== '') return title
    } catch (error) {
        // No block editor on this screen.
    }
    const field = document.getElementById('title')
    return field && field.value ? field.value : store.objectLabel || ''
}

/**
 * The first focus keyword.
 *
 * @since 1.0.0
 *
 * @returns {string} Keyword, or an empty string.
 */
function focusKeyword() {
    const value = store.fields._statute_seo_focus_keywords
    const list = Array.isArray(value) ? value : typeof value === 'string' ? value.split(',') : []
    return String(list[0] || '').trim()
}

/**
 * Text of a value the page printed escaped for HTML.
 *
 * @since 1.0.0
 *
 * @param {string} value Escaped text, such as the site name.
 * @returns {string} Plain text.
 */
function decodeEntities(value) {
    const field = document.createElement('textarea')
    field.innerHTML = String(value || '')
    return field.value
}

/**
 * Words of the post the next turn sends, for the credit estimate.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function measureContext() {
    const adapter = pickEditorAdapter()
    contextWords.value = adapter ? countWords(adapter.getContent()) : 0
}

/**
 * Load the user's conversations about the post.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function loadConversations() {
    if (postId.value < 1) return
    loadingList.value = true
    listError.value = ''
    try {
        const result = await chatApi.listConversations(postId.value)
        conversations.value = Array.isArray(result.conversations) ? result.conversations : []
    } catch (error) {
        listError.value = (error && error.message) || __( 'Your earlier chats could not be loaded.', 'statute-seo' )
    } finally {
        loadingList.value = false
    }
}

/**
 * Show a conversation.
 *
 * @since 1.0.0
 *
 * @param {number} id Conversation ID, or 0 for a new chat.
 * @returns {Promise<void>}
 */
async function openConversation(id) {
    if (id === 0) {
        newChat()
        return
    }
    activeId.value = id
    messages.value = []
    message.value = ''
    loadingMessages.value = true
    try {
        const result = await chatApi.getConversation(id)
        if (activeId.value === id) messages.value = Array.isArray(result.messages) ? result.messages : []
    } catch (error) {
        message.value = (error && error.message) || __( 'This chat could not be loaded.', 'statute-seo' )
    } finally {
        loadingMessages.value = false
    }
}

/**
 * Start a new, empty chat. It is saved with its first message.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function newChat() {
    run.stop()
    Object.assign(state, initialRunState())
    activeId.value = 0
    messages.value = []
    message.value = ''
}

/**
 * Put a starter prompt in the message box.
 *
 * @since 1.0.0
 *
 * @param {string} prompt Prompt.
 * @returns {void}
 */
function useStarter(prompt) {
    draft.value = prompt
    nextTick(() => draftInput.value && draftInput.value.focus())
}

/**
 * Send the message and wait for the reply.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>} Resolves when the reply has ended and been saved.
 */
async function send() {
    const text = draft.value.trim()
    if (text === '' || busy.value) return

    const adapter = pickEditorAdapter()
    const selection = adapter ? adapter.getSelection() : ''
    const input = buildChatInput({
        message: text,
        title: postTitle(),
        content: adapter ? adapter.getContent() : '',
        currentSection: selection !== '' ? selection : adapter ? adapter.getTextBefore(300) : '',
        focusKeyword: focusKeyword(),
        failingChecks: failingChecks(store.actionItems),
        siteName: decodeEntities(config.siteName),
        siteTagline: decodeEntities(config.tagline),
        history: messages.value,
    })

    message.value = ''
    pendingMessage.value = input.message
    draft.value = ''
    announcer = createSentenceAnnouncer()
    announcement.value = ''
    const conversationId = activeId.value
    const turnPost = postId.value

    const turn = await runChatTurn({ run, api: chatApi, input, postId: turnPost, conversationId, tier: tier.value, voiceId: voiceId.value })
    pendingMessage.value = ''
    // The drawer moved to another post during the reply: the exchange was saved to its own post's chat, so this one is left alone.
    if (postId.value !== turnPost) return
    if (!turn) {
        // Nothing was written: give the message back so it can be sent again.
        if (draft.value === '') draft.value = text
        return
    }

    // The user may have opened another chat while the reply was written; the exchange still went to its own conversation.
    if (activeId.value === conversationId) messages.value = [...messages.value, ...turn.messages]
    if (turn.conversation) {
        if (activeId.value === conversationId) activeId.value = turn.conversation.id
        conversations.value = [turn.conversation, ...conversations.value.filter((item) => item.id !== turn.conversation.id)]
    } else {
        message.value = __( 'The reply was written, but it could not be saved to this chat.', 'statute-seo' )
    }
    measureContext()
}

// Announce the reply one sentence at a time; the rest when it ends.
watch(
    () => state.text,
    (text) => {
        if (busy.value && text !== '') announcement.value = announcer.next(text).join(' ') || announcement.value
    },
)
watch(busy, (now, was) => {
    if (was && !now) announcement.value = announcer.rest(state.text) || announcement.value
})

// Show why a reply failed. A connect, credits or plan problem opened its dialog and has no message of its own.
watch(
    () => state.error,
    (error) => {
        if (error && (error.message || state.text === '')) message.value = error.message || __( 'The AI could not reply. Try again.', 'statute-seo' )
    },
)

/**
 * Show an error the dialogs did not handle.
 *
 * @since 1.0.0
 *
 * @param {Error} error Error.
 * @returns {void}
 */
function onError(error) {
    message.value = (error && error.message) || __( 'Something went wrong. Try again.', 'statute-seo' )
}

/**
 * Show a short confirmation.
 *
 * @since 1.0.0
 *
 * @param {string} text Confirmation.
 * @returns {void}
 */
function flash(text) {
    notice.value = text
    clearTimeout(noticeTimer)
    noticeTimer = setTimeout(() => { notice.value = '' }, 4000)
}

/**
 * Put a reply into the editor.
 *
 * @since 1.0.0
 *
 * @param {string} action  `insert` or `replace`.
 * @param {string} content Reply.
 * @returns {void}
 */
function apply(action, content) {
    message.value = ''
    try {
        if (!applyPreviewAction(action, { adapter: pickEditorAdapter(), text: content })) {
            message.value = __( 'There is no editor open to put the text into. Copy it instead.', 'statute-seo' )
            return
        }
        flash(action === 'replace' ? __( 'The selection was replaced.', 'statute-seo' ) : __( 'The reply was inserted.', 'statute-seo' ))
    } catch (error) {
        message.value = action === 'replace' ? __( 'Select the text to replace in the editor first, or use Insert at cursor.', 'statute-seo' ) : __( 'The text could not be added to the editor. Copy it instead.', 'statute-seo' )
    }
}

/**
 * Fill an SEO field of the drawer with a reply. The user saves it with the drawer's Save.
 *
 * @since 1.0.0
 *
 * @param {string} key     `_statute_seo_title` or `_statute_seo_meta_description`.
 * @param {string} content Reply.
 * @returns {void}
 */
function useAsField(key, content) {
    store.update(key, replyAsField(content))
    flash(key === '_statute_seo_title' ? __( 'SEO title updated. Save to keep it.', 'statute-seo' ) : __( 'Meta description updated. Save to keep it.', 'statute-seo' ))
}

/**
 * Copy a reply.
 *
 * @since 1.0.0
 *
 * @param {string} content Reply.
 * @returns {Promise<void>}
 */
async function copy(content) {
    try {
        await navigator.clipboard.writeText(outputText(replyHtml(content)))
        flash(__( 'Copied.', 'statute-seo' ))
    } catch (error) {
        message.value = __( 'Could not copy the text.', 'statute-seo' )
    }
}

/**
 * Load the post's chats and open the most recent one, so the conversation carries on after the editor was closed.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function openLatest() {
    measureContext()
    await loadConversations()
    if (conversations.value.length > 0 && activeId.value === 0 && messages.value.length === 0) {
        await openConversation(conversations.value[0].id)
    }
}

onMounted(openLatest)

// The drawer can be opened for another post from the post list while this tab stays open.
// A reply still being written is stopped but left to settle, so it is saved to its own post's chat and history.
watch(postId, () => {
    run.stop()
    activeId.value = 0
    messages.value = []
    conversations.value = []
    message.value = ''
    openLatest()
})

// Leaving the tab ends the reply, so text is not written and paid for out of sight.
onBeforeUnmount(() => {
    run.stop()
    clearTimeout(noticeTimer)
})
</script>

<style scoped>
.chat-field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin-bottom: 10px;
    font-size: 12.5px;
    min-width: 0;
}
.chat-bar {
    display: flex;
    align-items: flex-end;
    gap: 8px;
}
.chat-bar__list {
    flex: 1;
    margin-bottom: 0;
}
.chat-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 10px;
}
.chat-starters__list {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.chat-log {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 10px;
    max-height: 420px;
    overflow-y: auto;
}
.chat-msg {
    border: 1px solid var(--border, #d0d5dd);
    border-radius: 8px;
    padding: 8px 10px;
    margin: 0;
}
.chat-msg--user {
    background: var(--surface-2, #f6f7f9);
}
.chat-msg__who {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    margin-bottom: 4px;
    opacity: 0.7;
}
.chat-msg__text {
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    font-size: 13.5px;
    line-height: 1.55;
}
.chat-msg__text--html {
    white-space: normal;
}
.chat-msg__text--html > :first-child {
    margin-top: 0;
}
.chat-msg__text--html > :last-child {
    margin-bottom: 0;
}
.chat-msg__text--html :is(p, ul, ol, blockquote, h2, h3, h4) {
    margin: 0 0 8px;
}
.chat-msg__text--html :is(ul, ol) {
    padding-left: 20px;
}
.chat-msg__text--html :is(h2, h3, h4) {
    font-size: 14px;
    font-weight: 600;
}
.chat-msg__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 8px;
}
.chat-caret {
    display: inline-block;
    width: 6px;
    height: 1em;
    margin-left: 2px;
    vertical-align: text-bottom;
    background: currentColor;
    animation: statute-chat-blink 1s steps(2) infinite;
}
.chat-live {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
    white-space: nowrap;
}
@keyframes statute-chat-blink {
    to { visibility: hidden; }
}
@media (prefers-reduced-motion: reduce) {
    .chat-caret { animation: none; }
}
</style>
