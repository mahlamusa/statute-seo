/**
 * Statute SEO - One chat turn: stream the reply, then keep the exchange.
 *
 * Framework-free, so it is tested without a component. The reply is a
 * writing run (`chat` action); when it has text (finished, or stopped part
 * way) the user's message and the reply are saved to the conversation, which
 * starts the conversation on its first turn. A turn that wrote nothing saves
 * nothing, so the user can send the message again.
 *
 * @since 1.0.0
 */
import { CHAT_MAX_WORDS, replyTargets } from './chatContext'

/**
 * Run a chat turn.
 *
 * @since 1.0.0
 *
 * @param {Object} options
 * @param {Object} options.run            A writing run controller (`createWritingRun` or `useWritingRun`).
 * @param {Object} options.api            `saveExchange`, as in `chatApi.js`.
 * @param {Object} options.input          The chat input, from `buildChatInput()`.
 * @param {number} options.postId         Post ID.
 * @param {number} options.conversationId Conversation ID, or 0 for a new conversation.
 * @param {string} options.tier           `standard` or `premium`.
 * @param {string} options.voiceId        Voice profile ID, or empty for the default voice.
 * @returns {Promise<{messages: Array, conversation: Object|null, saveError: string}|null>} The two new messages (the reply with the fields it may fill), the saved conversation, and why saving failed; null when no reply was written.
 */
export async function runChatTurn({ run, api, input, postId, conversationId, tier, voiceId }) {
    await run.start({
        action: 'chat',
        kind: 'chat',
        tool: 'chat',
        tier,
        language: 'auto',
        max_words: CHAT_MAX_WORDS,
        post_id: postId,
        voice_id: voiceId,
        input,
    })

    const reply = run.state.text.trim()
    if (reply === '') return null

    const targets = run.state.status === 'done' ? replyTargets(run.state.reply, input.message) : replyTargets(null, '')
    const messages = [
        { role: 'user', content: input.message },
        { role: 'assistant', content: reply, run_id: run.state.historyId, targets },
    ]

    try {
        const saved = await api.saveExchange({
            conversation_id: conversationId,
            post_id: postId,
            message: input.message,
            reply,
            run_id: run.state.historyId,
        })
        return { messages, conversation: saved.conversation, saveError: '' }
    } catch (error) {
        return { messages, conversation: null, saveError: (error && error.message) || 'error' }
    }
}
