/**
 * Statute SEO - Plugin REST client for the chat conversation routes.
 *
 * Calls `statute-seo/v1/chat/*` with the localized nonce. The AI reply itself
 * is a writing run (`chat` action) through `writingApi.js`; these routes only
 * keep the user's conversations about a post.
 *
 * @since 1.0.0
 */
import { cloudRequest } from '@/js/cloud/cloudContext'

/**
 * The current user's conversations about a post, the most recent first.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<{conversations: Array<{id: number, post_id: number, title: string, created_at: string, updated_at: string}>}>} Conversations.
 */
export function listConversations(postId) {
    return cloudRequest('chat/conversations', { query: { post_id: postId } })
}

/**
 * One conversation with its messages, oldest first.
 *
 * @since 1.0.0
 *
 * @param {number} id Conversation ID.
 * @returns {Promise<{conversation: Object, messages: Array<{id: number, role: string, content: string, run_id: number, created_at: string}>}>} Conversation and messages.
 */
export function getConversation(id) {
    return cloudRequest(`chat/conversations/${encodeURIComponent(id)}`)
}

/**
 * Save a user message and the AI reply to it.
 *
 * @since 1.0.0
 *
 * @param {Object} exchange `conversation_id` (0 starts a conversation), `post_id`, `message`, `reply` and `run_id` (the history ID of the run that wrote the reply).
 * @returns {Promise<{conversation: Object}>} The conversation.
 */
export function saveExchange(exchange) {
    return cloudRequest('chat/messages', { method: 'POST', body: JSON.stringify(exchange) })
}

export default { listConversations, getConversation, saveExchange }
