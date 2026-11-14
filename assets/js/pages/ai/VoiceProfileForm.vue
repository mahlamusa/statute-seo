<template>
    <form ref="root" class="card voice-form" :aria-label="title" tabindex="-1" @submit.prevent="submit">
        <div class="voice-form__head">
            <div>
                <div class="eyebrow">{{ title }}</div>
                <p v-if="drafted" class="dim voice-form__lead">
                    {{ __( 'Drafted from your posts. Check every field, give the profile a name and save it.', 'statute-seo' ) }}
                </p>
            </div>
        </div>

        <Field :label="__( 'Name', 'statute-seo' )" :hint="__( 'How the profile appears in the voice picker.', 'statute-seo' )">
            <input v-model="form.name" type="text" class="input" :maxlength="VOICE_LIMITS.name" required :aria-label="__( 'Name', 'statute-seo' )" />
        </Field>

        <Field :label="__( 'Tone', 'statute-seo' )" :hint="__( 'Pick a tone or write your own. Letters, digits, spaces, hyphens and underscores only.', 'statute-seo' )">
            <div class="voice-form__tone">
                <select v-model="toneChoice" class="select" :aria-label="__( 'Tone', 'statute-seo' )">
                    <option value="">{{ __( 'No tone', 'statute-seo' ) }}</option>
                    <option v-for="preset in TONE_PRESETS" :key="preset.value" :value="preset.value">{{ preset.label }}</option>
                    <option value="custom">{{ __( 'Custom…', 'statute-seo' ) }}</option>
                </select>
                <input
                    v-if="toneChoice === 'custom'"
                    v-model="customTone"
                    type="text"
                    class="input"
                    :maxlength="VOICE_LIMITS.tone"
                    :placeholder="__( 'Dry-witted but warm', 'statute-seo' )"
                    :aria-label="__( 'Custom tone', 'statute-seo' )"
                    :aria-invalid="toneError ? 'true' : 'false'"
                />
            </div>
        </Field>

        <Field :label="__( 'Audience', 'statute-seo' )" :hint="__( 'Who the content is for.', 'statute-seo' )">
            <input v-model="form.audience" type="text" class="input" :maxlength="VOICE_LIMITS.audience" :aria-label="__( 'Audience', 'statute-seo' )" />
        </Field>

        <Field :label="__( 'Style notes', 'statute-seo' )" :hint="sprintf( /* translators: %d: most characters */ __( 'Up to %d characters.', 'statute-seo' ), VOICE_LIMITS.styleNotes )">
            <textarea v-model="form.style_notes" class="input" rows="3" :maxlength="VOICE_LIMITS.styleNotes" :aria-label="__( 'Style notes', 'statute-seo' )" />
        </Field>

        <Field :label="__( 'Words to use', 'statute-seo' )" :hint="sprintf( /* translators: %d: most terms */ __( 'Separate with commas. Up to %d.', 'statute-seo' ), VOICE_LIMITS.wordsUse )">
            <input v-model="wordsUse" type="text" class="input" :aria-label="__( 'Words to use', 'statute-seo' )" :aria-invalid="wordsUseError ? 'true' : 'false'" />
        </Field>

        <Field :label="__( 'Words to avoid', 'statute-seo' )" :hint="sprintf( /* translators: %d: most terms */ __( 'Separate with commas. Up to %d.', 'statute-seo' ), VOICE_LIMITS.wordsAvoid )">
            <input v-model="wordsAvoid" type="text" class="input" :aria-label="__( 'Words to avoid', 'statute-seo' )" :aria-invalid="wordsAvoidError ? 'true' : 'false'" />
        </Field>

        <Field :label="__( 'Reading level', 'statute-seo' )" :hint="__( 'Lower levels use shorter sentences and simpler words.', 'statute-seo' )">
            <select v-model="form.reading_level" class="select" :aria-label="__( 'Reading level', 'statute-seo' )">
                <option value="simple">{{ __( 'Simple', 'statute-seo' ) }}</option>
                <option value="general">{{ __( 'General', 'statute-seo' ) }}</option>
                <option value="expert">{{ __( 'Expert', 'statute-seo' ) }}</option>
            </select>
        </Field>

        <Field :label="__( 'Writing sample', 'statute-seo' )" :hint="sprintf( /* translators: 1: words in the sample, 2: most words */ __( '%1$d of %2$d words. A piece of your own writing for the AI to match.', 'statute-seo' ), sampleWords, VOICE_LIMITS.sampleWords )">
            <textarea v-model="form.sample" class="input" rows="6" :aria-label="__( 'Writing sample', 'statute-seo' )" :aria-invalid="sampleError ? 'true' : 'false'" />
        </Field>

        <Field :label="__( 'Default profile', 'statute-seo' )" :hint="defaultHint">
            <Toggle v-model="form.is_default" :disabled="wasDefault" :aria-label="__( 'Default profile', 'statute-seo' )" />
        </Field>

        <ul v-if="errors.length" class="voice-form__errors" role="alert">
            <li v-for="error in errors" :key="error">{{ error }}</li>
        </ul>
        <p v-if="saveError" class="voice-form__errors" role="alert">{{ saveError }}</p>

        <div class="voice-form__actions">
            <button type="button" class="btn btn--ghost btn--sm" :disabled="saving" @click="$emit('cancel')">{{ __( 'Cancel', 'statute-seo' ) }}</button>
            <button type="submit" class="btn btn--primary btn--sm" :disabled="saving">
                {{ saving ? __( 'Saving…', 'statute-seo' ) : __( 'Save profile', 'statute-seo' ) }}
            </button>
        </div>
    </form>
</template>

<script setup>
/**
 * Statute SEO - Create or edit a voice profile.
 *
 * Mirrors the limits of the PHP sanitizer so mistakes show before saving;
 * the server still cleans every field. Words to use and avoid are typed as
 * comma separated lists. A profile that is the default stays the default
 * until another one is made the default.
 *
 * @since 1.0.0
 */
import { computed, onMounted, reactive, ref } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import Field from '@/js/components/ui/Field.vue'
import Toggle from '@/js/components/ui/Toggle.vue'
import { countWords } from '@/js/writing/estimate'
import { VOICE_LIMITS, cleanTerms, emptyVoice, isValidTone } from '@/js/writing/voiceDraft'

const props = defineProps({
    // Profile to edit; without an `id` a new profile is created.
    voice: { type: Object, required: true },
    // The fields came from Learn from my posts.
    drafted: { type: Boolean, default: false },
    saving: { type: Boolean, default: false },
    saveError: { type: String, default: '' },
})

const emit = defineEmits(['save', 'cancel'])

const root = ref(null)

// The form opens below the list: take focus so keyboard and screen reader users land in it.
onMounted(() => { if (root.value) root.value.focus() })

const TONE_PRESETS = [
    { value: 'professional', label: __( 'Professional', 'statute-seo' ) },
    { value: 'conversational', label: __( 'Conversational', 'statute-seo' ) },
    { value: 'casual', label: __( 'Casual', 'statute-seo' ) },
    { value: 'academic', label: __( 'Academic', 'statute-seo' ) },
]

const form = reactive({ ...emptyVoice(), ...props.voice })
const wasDefault = Boolean(props.voice.id && props.voice.is_default)
const startTone = form.tone || ''
const isPreset = startTone === '' || TONE_PRESETS.some((preset) => preset.value === startTone)
const toneChoice = ref(isPreset ? startTone : 'custom')
const customTone = ref(isPreset ? '' : startTone)
const wordsUse = ref((form.words_use || []).join(', '))
const wordsAvoid = ref((form.words_avoid || []).join(', '))
const submitted = ref(false)

const title = computed(() => (props.voice.id ? __( 'Edit voice profile', 'statute-seo' ) : __( 'New voice profile', 'statute-seo' )))
const tone = computed(() => (toneChoice.value === 'custom' ? customTone.value.trim() : toneChoice.value))
const sampleWords = computed(() => countWords(form.sample))
const defaultHint = computed(() => (wasDefault
    ? __( 'This is the default. To change it, make another profile the default.', 'statute-seo' )
    : __( 'The existing AI tools always use the default profile, and every voice picker starts on it.', 'statute-seo' )))

/**
 * Split a comma separated list into terms, keeping every term so the count can be checked.
 *
 * @since 1.0.0
 *
 * @param {string} value Comma separated list.
 * @returns {string[]} Terms.
 */
function terms(value) {
    return cleanTerms(value, Number.MAX_SAFE_INTEGER)
}

const toneError = computed(() => !isValidTone(tone.value))
const wordsUseError = computed(() => terms(wordsUse.value).length > VOICE_LIMITS.wordsUse)
const wordsAvoidError = computed(() => terms(wordsAvoid.value).length > VOICE_LIMITS.wordsAvoid)
const sampleError = computed(() => sampleWords.value > VOICE_LIMITS.sampleWords)

const errors = computed(() => {
    if (!submitted.value) return []
    const list = []
    if (form.name.trim() === '') list.push(__( 'Give the voice profile a name.', 'statute-seo' ))
    if (toneError.value) list.push(__( 'The tone can have letters, digits, spaces, hyphens and underscores only, up to 32 characters.', 'statute-seo' ))
    /* translators: %d: most terms */
    if (wordsUseError.value) list.push(sprintf( __( 'Use up to %d words to use.', 'statute-seo' ), VOICE_LIMITS.wordsUse ))
    /* translators: %d: most terms */
    if (wordsAvoidError.value) list.push(sprintf( __( 'Use up to %d words to avoid.', 'statute-seo' ), VOICE_LIMITS.wordsAvoid ))
    /* translators: %d: most words */
    if (sampleError.value) list.push(sprintf( __( 'Shorten the writing sample to %d words.', 'statute-seo' ), VOICE_LIMITS.sampleWords ))
    return list
})

/**
 * Check the fields and hand the profile to the parent to save.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function submit() {
    submitted.value = true
    if (errors.value.length) return
    emit('save', {
        name: form.name.trim(),
        tone: tone.value,
        audience: form.audience,
        style_notes: form.style_notes,
        words_use: terms(wordsUse.value),
        words_avoid: terms(wordsAvoid.value),
        reading_level: form.reading_level,
        sample: form.sample,
        is_default: Boolean(form.is_default),
    })
}
</script>

<style scoped>
.voice-form__head {
    margin-bottom: 8px;
}
.voice-form__lead {
    margin: 4px 0 0;
    font-size: 12.5px;
}
.voice-form__tone {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.voice-form__tone > * {
    flex: 1 1 160px;
}
.voice-form__errors {
    margin: 8px 0;
    padding-left: 18px;
    color: var(--red);
    font-size: 12.5px;
}
.voice-form__actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 12px;
}
</style>
