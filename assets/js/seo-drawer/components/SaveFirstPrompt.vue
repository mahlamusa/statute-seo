<template>
    <div v-if="action">
        <div class="dim" role="status" style="font-size: 12px; margin-top: 8px;">
            {{ action === 'manual' ? manualMessage : message }}
        </div>
        <button
            v-if="action === 'save'"
            type="button"
            class="btn btn--sm"
            style="margin-top: 8px;"
            :disabled="saving"
            :aria-busy="saving ? 'true' : 'false'"
            @click="emit('save')"
        >
            {{ saving ? __( 'Saving…', 'statute-seo' ) : __( 'Save and continue', 'statute-seo' ) }}
        </button>
        <div v-if="error" class="dim" role="alert" style="font-size: 12px; margin-top: 8px; color: var(--red);">
            {{ error }}
        </div>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Prompt to save the post before an action that works on the saved post.
 *
 * Shows why the action waits and, when the drawer can save the block editor
 * post, a Save and continue button; unsaved classic editor edits only get
 * the message asking the user to click Update. Driven by useSaveFirst; used
 * by the internal link suggestions panel, the FAQ generator and the social
 * image generator.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'

defineProps({
    // save when the drawer can save the edits, manual when the user must click Update, or empty to hide the prompt.
    action: { type: String, default: '' },
    // Whether the save is running.
    saving: { type: Boolean, default: false },
    // Why the save failed, or empty.
    error: { type: String, default: '' },
    // Message when the drawer can save the edits.
    message: { type: String, required: true },
    // Message when the user must click Update.
    manualMessage: { type: String, required: true },
})

const emit = defineEmits(['save'])
</script>
