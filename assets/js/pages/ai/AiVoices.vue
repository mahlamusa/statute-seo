<template>
    <div class="ai-voices">
        <section class="card">
            <div class="ai-voices__head">
                <div>
                    <div class="eyebrow">{{ __( 'Voice profiles', 'statute-seo' ) }}</div>
                    <p class="dim ai-voices__lead">
                        {{ __( 'Tell the AI how to write for this site. The existing AI tools use the default profile; writing features let you pick one for each run.', 'statute-seo' ) }}
                    </p>
                </div>
                <div class="ai-voices__buttons">
                    <button type="button" class="btn btn--sm" :disabled="atLimit || loading" @click="askLearn">{{ __( 'Learn from my posts', 'statute-seo' ) }}</button>
                    <button type="button" class="btn btn--primary btn--sm" :disabled="atLimit || loading" @click="openForm(emptyVoice(), false)">{{ __( 'Add profile', 'statute-seo' ) }}</button>
                </div>
            </div>

            <p v-if="loading" class="dim">{{ __( 'Loading voice profiles…', 'statute-seo' ) }}</p>
            <p v-else-if="loadError" class="ai-voices__error" role="alert">
                {{ __( 'Could not load the voice profiles.', 'statute-seo' ) }}
                <button type="button" class="btn btn--ghost btn--sm" @click="load">{{ __( 'Retry', 'statute-seo' ) }}</button>
            </p>
            <template v-else>
                <p class="dim ai-voices__count">{{ sprintf( /* translators: 1: profiles, 2: most profiles */ __( '%1$d of %2$d profiles', 'statute-seo' ), voices.length, max ) }}</p>
                <p v-if="voices.length === 0" class="ai-voices__empty">
                    {{ __( 'No voice profiles yet. Until you add one, the AI writes in a professional tone.', 'statute-seo' ) }}
                </p>
                <ul v-else class="ai-voices__list">
                    <li v-for="voice in voices" :key="voice.id" class="ai-voices__item">
                        <div class="ai-voices__info">
                            <span class="ai-voices__name">{{ voice.name }}</span>
                            <span v-if="voice.is_default" class="pill pill--gold">{{ __( 'Default', 'statute-seo' ) }}</span>
                            <span class="dim ai-voices__summary">{{ summary(voice) }}</span>
                        </div>
                        <div class="ai-voices__actions">
                            <button type="button" class="btn btn--ghost btn--sm" :disabled="busyId !== ''" @click="openForm(voice, false)">
                                {{ __( 'Edit', 'statute-seo' ) }}<span class="screen-reader-text"> {{ voice.name }}</span>
                            </button>
                            <button v-if="!voice.is_default" type="button" class="btn btn--ghost btn--sm" :disabled="busyId !== ''" @click="makeDefault(voice)">
                                {{ __( 'Make default', 'statute-seo' ) }}<span class="screen-reader-text"> {{ voice.name }}</span>
                            </button>
                            <button type="button" class="btn btn--ghost btn--sm ai-voices__delete" :disabled="busyId !== ''" @click="confirmDelete(voice)">
                                {{ __( 'Delete', 'statute-seo' ) }}<span class="screen-reader-text"> {{ voice.name }}</span>
                            </button>
                        </div>
                    </li>
                </ul>
            </template>
        </section>

        <VoiceLearnPanel v-if="learning" @draft="useDraft" @close="learning = false" />

        <VoiceProfileForm
            v-if="editing"
            :key="formKey"
            :voice="editing"
            :drafted="drafted"
            :saving="saving"
            :save-error="saveError"
            @save="save"
            @cancel="editing = null"
        />
    </div>
</template>

<script setup>
/**
 * Statute SEO - The Voices tab of the AI page.
 *
 * Lists the voice profiles (up to the site's maximum) with Edit, Make
 * default and Delete, and opens the profile form to add or edit one, or the
 * Learn from my posts panel to draft one from published posts. Only users
 * who manage AI templates see this tab. The profiles are stored on this site,
 * so the tab also works when the site is not connected to Statute Cloud;
 * Learn from my posts then opens the Connect dialog instead. Opening it while
 * a profile is in the form asks before the form closes.
 *
 * @since 1.0.0
 */
import { computed, createVNode, onMounted, ref } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { message, Modal } from 'ant-design-vue'
import { ExclamationCircleOutlined } from '@ant-design/icons-vue'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { openConnectWhenNeeded } from '@/js/cloud/cloudDialogs'
import { createVoice, deleteVoice, listVoices, updateVoice } from '@/js/writing/voicesApi'
import { emptyVoice } from '@/js/writing/voiceDraft'
import VoiceLearnPanel from './VoiceLearnPanel.vue'
import VoiceProfileForm from './VoiceProfileForm.vue'

const cloud = useCloudContext()

const READING_LEVEL_LABELS = {
    simple: __( 'Simple', 'statute-seo' ),
    general: __( 'General', 'statute-seo' ),
    expert: __( 'Expert', 'statute-seo' ),
}

const voices = ref([])
const max = ref(20)
const loading = ref(true)
const loadError = ref(false)
const editing = ref(null)
const drafted = ref(false)
const formKey = ref(0)
const learning = ref(false)
const saving = ref(false)
const saveError = ref('')
const busyId = ref('')

const atLimit = computed(() => voices.value.length >= max.value)

/**
 * The tone and reading level of a profile, for the list.
 *
 * @since 1.0.0
 *
 * @param {Object} voice Profile.
 * @returns {string} Summary.
 */
function summary(voice) {
    const level = READING_LEVEL_LABELS[voice.reading_level] || ''
    /* translators: 1: tone, 2: reading level */
    return voice.tone ? sprintf( __( '%1$s · %2$s reading level', 'statute-seo' ), voice.tone, level ) : level
}

/**
 * Load the profiles.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function load() {
    loading.value = true
    loadError.value = false
    try {
        const data = await listVoices()
        voices.value = data.voices || []
        max.value = data.max || max.value
    } catch (error) {
        loadError.value = true
    } finally {
        loading.value = false
    }
}

/**
 * Open the form on a profile.
 *
 * @since 1.0.0
 *
 * @param {Object}  voice       Profile, or empty fields for a new one.
 * @param {boolean} fromDraft   The fields came from Learn from my posts.
 * @returns {void}
 */
function openForm(voice, fromDraft) {
    editing.value = { ...voice }
    drafted.value = fromDraft
    saveError.value = ''
    formKey.value += 1
}

/**
 * Open the Learn from my posts panel.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function openLearn() {
    editing.value = null
    learning.value = true
}

/**
 * Open Learn from my posts once the site can use Statute Cloud, asking first when a profile is in the form.
 *
 * Not connected, or moved since it connected, the Connect dialog opens
 * instead. The panel replaces the form, so changes in the form would be lost.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function askLearn() {
    if (openConnectWhenNeeded(cloud)) return
    if (!editing.value) {
        openLearn()
        return
    }
    Modal.confirm({
        title: __( 'Close the profile form?', 'statute-seo' ),
        icon: createVNode(ExclamationCircleOutlined),
        content: __( 'Learn from my posts replaces the form. Changes you have not saved are lost.', 'statute-seo' ),
        okText: __( 'Close the form', 'statute-seo' ),
        cancelText: __( 'Keep editing', 'statute-seo' ),
        onOk: openLearn,
    })
}

/**
 * Put a learned draft in the form as a new profile.
 *
 * @since 1.0.0
 *
 * @param {Object} draft Profile fields from the draft.
 * @returns {void}
 */
function useDraft(draft) {
    learning.value = false
    openForm({ ...emptyVoice(), ...draft }, true)
}

/**
 * Save the profile in the form.
 *
 * @since 1.0.0
 *
 * @param {Object} fields Profile fields.
 * @returns {Promise<void>}
 */
async function save(fields) {
    saving.value = true
    saveError.value = ''
    try {
        if (editing.value.id) {
            await updateVoice(editing.value.id, fields)
        } else {
            await createVoice(fields)
        }
        editing.value = null
        message.success(__( 'Voice profile saved.', 'statute-seo' ))
        await load()
    } catch (error) {
        saveError.value = (error && error.message) || __( 'Could not save the voice profile.', 'statute-seo' )
    } finally {
        saving.value = false
    }
}

/**
 * Make a profile the default.
 *
 * @since 1.0.0
 *
 * @param {Object} voice Profile.
 * @returns {Promise<void>}
 */
async function makeDefault(voice) {
    busyId.value = voice.id
    try {
        const { id, is_default: _isDefault, ...fields } = voice
        await updateVoice(id, { ...fields, is_default: true })
        /* translators: %s: voice profile name */
        message.success(sprintf( __( '%s is now the default voice.', 'statute-seo' ), voice.name ))
        await load()
    } catch (error) {
        message.error((error && error.message) || __( 'Could not change the default voice.', 'statute-seo' ))
    } finally {
        busyId.value = ''
    }
}

/**
 * Ask before deleting a profile, then delete it.
 *
 * @since 1.0.0
 *
 * @param {Object} voice Profile.
 * @returns {void}
 */
function confirmDelete(voice) {
    Modal.confirm({
        /* translators: %s: voice profile name */
        title: sprintf( __( 'Delete %s?', 'statute-seo' ), voice.name ),
        icon: createVNode(ExclamationCircleOutlined),
        content: voice.is_default
            ? __( 'This is the default voice. The first profile left becomes the default.', 'statute-seo' )
            : __( 'This cannot be undone.', 'statute-seo' ),
        okText: __( 'Delete', 'statute-seo' ),
        okType: 'danger',
        cancelText: __( 'Cancel', 'statute-seo' ),
        async onOk() {
            busyId.value = voice.id
            try {
                await deleteVoice(voice.id)
                if (editing.value && editing.value.id === voice.id) editing.value = null
                message.success(__( 'Voice profile deleted.', 'statute-seo' ))
                await load()
            } catch (error) {
                message.error((error && error.message) || __( 'Could not delete the voice profile.', 'statute-seo' ))
            } finally {
                busyId.value = ''
            }
        },
    })
}

onMounted(load)
</script>

<style scoped>
.ai-voices {
    display: grid;
    gap: 18px;
    max-width: 880px;
}
.ai-voices__head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 8px;
}
.ai-voices__head > div:first-child {
    flex: 1 1 280px;
}
.ai-voices__lead {
    margin: 4px 0 0;
    font-size: 12.5px;
}
.ai-voices__buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.ai-voices__count {
    margin: 0 0 8px;
    font-size: 12px;
}
.ai-voices__empty {
    margin: 0;
    font-size: 13px;
}
.ai-voices__list {
    margin: 0;
    padding: 0;
    list-style: none;
}
.ai-voices__item {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 10px 0;
    border-top: 1px solid var(--line);
}
.ai-voices__info {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 6px 10px;
    min-width: 0;
}
.ai-voices__name {
    font-weight: 600;
    overflow-wrap: anywhere;
}
.ai-voices__summary {
    font-size: 12px;
}
.ai-voices__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
}
.ai-voices__delete {
    color: var(--red);
}
.ai-voices__error {
    color: var(--red);
    font-size: 12.5px;
}
</style>
