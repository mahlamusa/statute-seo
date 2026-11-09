<script setup>
import { ref, reactive, computed, onMounted, onUnmounted, watch } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import AppTopbar from '@/js/components/AppTopbar.vue'
import SerpPreview from '@/js/components/SerpPreview.vue'
import Field from '@/js/components/ui/Field.vue'
import TemplateEditor from '@/js/components/ui/TemplateEditor.vue'
import Toggle from '@/js/components/ui/Toggle.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Pill from '@/js/components/ui/Pill.vue'
import cx from '@/js/components/ui/cx.js'
import api from '@/js/api'
import { startCloudOAuth } from '@/js/lib/cloudConnect'
import RoleManager from '@/js/pages/RoleManager.vue'
import CloudConnectionPanel from '@/js/components/CloudConnectionPanel.vue'

// Synthetic sub-section id for the embedded Role Manager. Not part of the
// settings schema; rendered as a special case in the content pane.
const PERMISSIONS_KEY = 'permissions'

// Synthetic sub-section id for the Statute Cloud connection panel.
const CLOUD_KEY = 'statute_cloud'

// ---------------------------------------------------------------------------
// Subnav structure — "modules" intentionally excluded (has its own page).
// ---------------------------------------------------------------------------
// Synthetic section metadata for the embedded Role Manager — not in the
// PHP schema but rendered alongside real settings sections. Synthetics are
// the carve-out for Vue components that don't correspond to a settings group.
const SYNTHETIC_SECTIONS = {
  [PERMISSIONS_KEY]: {
    label: 'Permissions',
    description: 'Control which roles can access Statute SEO features. Administrators always retain Role Manager access.',
    icon: 'shield',
    nav_group: 'core',
    enabled: () => Boolean(window.statuteSeoConfig?.modules?.roleManager),
  },
  [CLOUD_KEY]: {
    label: __( 'Statute Cloud', 'statute-seo' ),
    description: __( 'See your Statute Cloud connection, plan and credit balance, and connect, reconnect or disconnect this site.', 'statute-seo' ),
    icon: 'link',
    nav_group: 'integrations',
    enabled: () => true,
  },
}

// Field key → placeholder text. Schema-level fallback when no explicit
// placeholder is provided. Helps users see what each field expects when empty.
const FIELD_PLACEHOLDERS = {
  // titles
  robots_global:              'index, follow',
  robots_advanced_global:     'max-snippet:-1, max-image-preview:large, max-video-preview:-1',
  advanced_robots_global:     'max-snippet:-1',
  default_title:              '%site_name% %sep% %tagline%',
  default_description:        'A short, compelling summary of the page (≤160 chars).',
  title_separator:            '-',
  homepage_title:             '%site_name% %sep% %tagline%',
  homepage_description:       'Your site\'s elevator pitch in one sentence.',
  homepage_custom_robots:     'noindex, nofollow',
  homepage_robots:            'noindex',
  homepage_advanced_robots:   'max-snippet:-1',
  url_author_base:            'author',
  author_archive_title:       '%user_name% - %sitename%',
  author_archive_description: 'Posts by %user_name%.',
  date_archive_title:         '%date% - %sitename%',
  '404_title':                'Page Not Found - %sitename%',
  search_title:               'Search: %search_query% - %sitename%',
  knowledgegraph_type:        'Organization',
  website_name:               'Acme Coffee Roasters',
  twitter_card_type:          'summary_large_image',
  // general
  breadcrumbs_separator:      '/',
  breadcrumbs_home:           'https://example.com',
  breadcrumbs_home_label:     'Home',
  google_verify:              'abc123XYZ',
  bing_verify:                'ABC123def456',
  rss_before_content:         '<p>Originally published at <a href="%post_url%">example.com</a>.</p>',
  rss_after_content:          '<p>Copyright 2025 Example Site.</p>',
  // sitemap
  items_per_page:             '200',
  exclude_posts:              '12, 45, 78',
  exclude_terms:              '3, 9',
  html_sitemap_display:       'post_type',
  exclude_post_types:         'attachment, revision',
  // instant indexing
  api_key:                    'a1b2c3d4e5f6…',
  // image seo
  alt_format:                 '%title%',
  title_format:               '%title%',
  // local seo
  business_name:              'Acme Coffee Roasters',
  legal_name:                 'Acme Coffee Roasters, LLC',
  description:                'Small-batch roasters in downtown Anytown since 2014.',
  logo_id:                    '42',
  street_address:             '123 Main Street',
  address_locality:           'Anytown',
  address_region:             'CA',
  postal_code:                '94000',
  address_country:            'US',
  telephone:                  '+1 555 123 4567',
  email:                      'hello@example.com',
  website:                    'https://example.com',
  geo_latitude:               '37.7749',
  geo_longitude:              '-122.4194',
  opening_hours:              'Mo-Fr 09:00-17:00',
  same_as:                    'https://facebook.com/example',
  // woocommerce
  product_title_format:       '%product_name% - %sitename%',
  product_desc_format:        '%product_shortdesc%',
  category_title_format:      '%term_title% Products - %sitename%',
  shop_title_format:          'Shop - %sitename%',
  // 404 monitor
  exclude_patterns:           '/wp-admin/',
  log_limit:                  '1000',
  // web stories
  description_format:         '%excerpt%',
  // llms.txt
  max_posts_per_type:         '100',
  max_words_per_entry:        '2000',
  custom_about:               'We help small businesses grow with better marketing.',
  excluded_posts:             '12, 45',
  // bbpress
  forum_title:                '%forum_title% - %sitename%',
  topic_title:                '%topic_title% | %forum_title%',
  // buddypress
  member_title:               '%user_name% - %sitename%',
  member_description:         'View this member\'s profile on %sitename%.',
  group_title:                '%group_name% - %sitename%',
  group_description:          '%group_description%',
  // api
  openai_api_key:             'sk-…',
  openai_key:                 'sk-…',
  rate_limit:                 '10',
  // content_ai
  audience:                   'e.g. small-business owners researching invoicing tools',
  brand_voice:                'e.g. Direct and technical. Lead with the benefit, never with adjectives.',
  required_terms:             'e.g. wholesale, B2B, distributor',
  avoid_terms:                'e.g. cheap, free trial, vendor-name-to-avoid',
  suggestion_count:           '3',
  // generic
  custom_canonical:           'https://example.com/canonical-url',
}

// ---------------------------------------------------------------------------
// State
// ---------------------------------------------------------------------------
const schema = ref({})
const navGroups = ref([])
const values = reactive({})
const originalValues = ref({})
const postTypeOptions = ref([])
const loading = ref(true)
const loadError = ref(false)
const saving = ref(false)
const saveError = ref('')
const activeGroup = ref('titles')

// Password visibility toggled per field path ("groupId.fieldKey")
const showPassword = reactive({})

// Test-key state for openai_key
const testingKey = ref(false)
const testKeyResult = ref(null) // { success: bool, message: string } | null

// Test-email state for the email_reports group (spec 044).
const testingEmail = ref(false)
const testEmailResult = ref(null) // { success: bool, message: string } | null

// ---------------------------------------------------------------------------
// Derived
// ---------------------------------------------------------------------------
const isDirty = computed(() => JSON.stringify(values) !== JSON.stringify(originalValues.value))

/**
 * Breadcrumb segments after the implicit "Dashboard" home crumb.
 *
 * Trail format: Dashboard > Titles & Settings > <active section>. The
 * "Titles & Settings" entry is rendered as a non-linked static segment
 * (it's the page we're on; the leaf section is the actual active state).
 *
 * @returns {Array<{ label: string, href?: string }>}
 */
const breadcrumbTrail = computed(() => [
  { label: __( 'Titles & Settings', 'statute-seo' ) },
  { label: sectionLabel( activeGroup.value ) },
])

/**
 * Resolve the nav-group key a section belongs to, preferring the PHP schema
 * declaration. Synthetic sections (e.g. Permissions) fall back to their own
 * declared nav_group.
 *
 * @param {string} sectionId The section key.
 * @returns {string} Nav group key, defaults to 'core'.
 */
function sectionNavGroup(sectionId) {
  if (SYNTHETIC_SECTIONS[sectionId]) return SYNTHETIC_SECTIONS[sectionId].nav_group || 'core'
  return schema.value[sectionId]?.nav_group || 'core'
}

/**
 * Whether a section is currently visible in the sub-nav.
 *
 * Visibility is server-derived: PHP sets `is_hidden` per section based on
 * the module-enabled state, so the Vue admin just respects that flag. Cloud
 * gating does NOT hide the section — the body renders a connect card on the
 * section itself so the user can land on it and complete the connection.
 *
 * @param {string} sectionId The section key.
 * @returns {boolean}
 */
function isSectionAvailable(sectionId) {
  if (SYNTHETIC_SECTIONS[sectionId]) {
    return SYNTHETIC_SECTIONS[sectionId].enabled()
  }
  const section = schema.value[sectionId]
  if (!section) return false
  return ! section.is_hidden
}

/**
 * Available sub-nav groups assembled from the PHP nav_groups response and
 * the schema's per-section nav_group declarations. Empty groups are dropped.
 *
 * @returns {Array<{ key: string, label: string, sections: Array<string> }>}
 */
const availableNavGroups = computed(() => {
  const groups = Array.isArray(navGroups.value) && navGroups.value.length
    ? navGroups.value
    : [{ key: 'core', label: __( 'Settings', 'statute-seo' ) }]

  // Collect every candidate section: real schema groups + synthetics.
  const candidates = []
  Object.keys(schema.value || {}).forEach((id) => {
    if (schema.value[id]?.nav_group) candidates.push(id)
  })
  Object.keys(SYNTHETIC_SECTIONS).forEach((id) => {
    if (!candidates.includes(id)) candidates.push(id)
  })

  return groups
    .map((g) => ({
      key: g.key,
      label: g.label,
      sections: candidates.filter((id) => sectionNavGroup(id) === g.key && isSectionAvailable(id)),
    }))
    .filter((g) => g.sections.length > 0)
})

/**
 * Display label for a subnav section (real or synthetic).
 *
 * @param {string} sectionId The section key.
 * @returns {string} Human-readable section label.
 */
function sectionLabel(sectionId) {
  if (SYNTHETIC_SECTIONS[sectionId]) return SYNTHETIC_SECTIONS[sectionId].label
  return schema.value[sectionId]?.label || sectionId
}

/**
 * Description string for a section, or empty string if none.
 *
 * @param {string} sectionId The section key.
 * @returns {string} Description text.
 */
function sectionDescription(sectionId) {
  if (SYNTHETIC_SECTIONS[sectionId]) return SYNTHETIC_SECTIONS[sectionId].description
  return schema.value[sectionId]?.description || ''
}

/**
 * Parent nav-group label for a section (used as the eyebrow above the title).
 *
 * @param {string} sectionId The section key.
 * @returns {string} Parent group label or "Settings" if unknown.
 */
function groupKicker(sectionId) {
  const groupKey = sectionNavGroup(sectionId)
  const group = (navGroups.value || []).find((g) => g.key === groupKey)
  return group?.label || __( 'Settings', 'statute-seo' )
}

/**
 * Resolve an Icon name for a given section id (subnav). Reads from the
 * schema's per-section `icon` first, then synthetic, with a generic fallback.
 *
 * @param {string} sectionId The section key.
 * @returns {string} Icon name.
 */
function sectionIcon(sectionId) {
  if (SYNTHETIC_SECTIONS[sectionId]) return SYNTHETIC_SECTIONS[sectionId].icon || 'settings'
  return schema.value[sectionId]?.icon || 'settings'
}

/**
 * Resolve a placeholder string for an input field.
 *
 * Lookup order: explicit `field.placeholder` → `FIELD_PLACEHOLDERS` map → the
 * field's default value (when it's a non-empty string) → blank.
 *
 * @param {string} fieldKey The field key.
 * @param {object} field    The field schema object.
 * @returns {string} Placeholder text.
 */
function fieldPlaceholder(fieldKey, field) {
  if (field?.placeholder) return field.placeholder
  if (FIELD_PLACEHOLDERS[fieldKey]) return FIELD_PLACEHOLDERS[fieldKey]
  if (typeof field?.default === 'string' && field.default.length) return field.default
  return ''
}

// Business-type → optional fields visibility map for Local SEO. Only specific
// schema.org subtypes get hospitality/retail fields like `price_range`.
const LOCAL_SEO_PRICE_TYPES = new Set([
  'Restaurant',
  'Bakery',
  'CafeOrCoffeeShop',
  'Hotel',
  'Store',
  'ShoppingCenter',
])

/**
 * Whether a Local SEO optional field should be visible for the current
 * business type.
 *
 * @param {string} fieldKey The optional field key (e.g. 'price_range').
 * @returns {boolean}
 */
function localSeoShows(fieldKey) {
  const type = values?.local_seo?.business_type
  if (fieldKey === 'price_range') return LOCAL_SEO_PRICE_TYPES.has(type)
  return true
}

/**
 * Count of fields in a given schema group (synthetic sections return null).
 *
 * @param {string} groupId The group key.
 * @returns {number|null} Number of fields, or null for synthetic sections.
 */
function fieldCount(groupId) {
  if (SYNTHETIC_SECTIONS[groupId]) return null
  const group = schema.value[groupId]
  if (!group || !group.fields) return 0
  return Object.keys(group.fields).length
}

/**
 * Whether the given section id is valid (renderable as the active section).
 *
 * Mirrors `isSectionAvailable()` — module-gated sections are invalid when the
 * underlying module is disabled, so direct navigation to e.g.
 * `#acf` with the ACF module off falls back to the default section.
 *
 * @param {string} sectionId The section key.
 * @returns {boolean}
 */
function isValidSection(sectionId) {
  return isSectionAvailable(sectionId)
}

/**
 * Schema fields for the active group split by danger flag. Non-danger
 * fields render in the main card; danger fields render in a separate
 * "Danger zone" card with red accent at the bottom.
 *
 * @returns {{ normal: object, danger: object }}
 */
const activeFields = computed(() => {
  const group = schema.value[activeGroup.value]
  if (!group?.fields) return { normal: {}, danger: {} }
  const normal = {}
  const danger = {}
  Object.entries(group.fields).forEach(([k, f]) => {
    if (f.danger) danger[k] = f
    else normal[k] = f
  })
  return { normal, danger }
})

/**
 * Non-danger fields for the active group, grouped into ordered sections.
 *
 * When the group declares a `sections` map (currently only "titles"), each
 * non-danger field with a `section` slug lands in its declared bucket and
 * the buckets render in the order the schema lists them. Fields without a
 * section, or groups with no `sections` map, fall back to a single
 * unlabelled section so legacy groups render the same flat card they
 * always have.
 *
 * @returns {Array<{key: string, label: string, description: string, fields: object}>}
 */
const activeSections = computed(() => {
  const group = schema.value[activeGroup.value]
  const normal = activeFields.value.normal
  const sectionsMap = group?.sections
  if (!sectionsMap || typeof sectionsMap !== 'object') {
    return [{ key: '_default', label: '', description: '', fields: normal }]
  }

  const buckets = {}
  for (const [secKey, secMeta] of Object.entries(sectionsMap)) {
    buckets[secKey] = {
      key: secKey,
      label: secMeta?.label || '',
      description: secMeta?.description || '',
      fields: {},
    }
  }
  // Trailing bucket for fields whose `section` doesn't match any declared key —
  // unusual, but keeps them visible rather than silently dropping them.
  buckets._uncategorized = { key: '_uncategorized', label: '', description: '', fields: {} }

  for (const [fieldKey, field] of Object.entries(normal)) {
    const sec = field?.section && buckets[field.section] ? field.section : '_uncategorized'
    buckets[sec].fields[fieldKey] = field
  }

  const out = []
  for (const secKey of Object.keys(sectionsMap)) {
    if (Object.keys(buckets[secKey].fields).length > 0) out.push(buckets[secKey])
  }
  if (Object.keys(buckets._uncategorized.fields).length > 0) out.push(buckets._uncategorized)
  return out
})

/**
 * Per-variable chip text overrides passed into TemplateEditor. The `sep`
 * variable would otherwise render its label ("Separator") inside the
 * chip; surfacing the live title-separator value (e.g. `-`) instead is
 * far more readable when scanning a template at a glance.
 *
 * @returns {Object<string, string>}
 */
const templatePreviewValues = computed(() => ({
  sep: values?.titles?.title_separator || '-',
}))

// SERP preview — live-bound to titles group fields.
const serpTitle = computed(() => {
  if (!values.titles) return ''
  return values.titles.default_title ?? values.titles.homepage_title ?? ''
})

const serpDesc = computed(() => {
  if (!values.titles) return ''
  return values.titles.default_description ?? values.titles.homepage_description ?? ''
})

const serpUrl = computed(() => window.statuteSeoConfig?.homeUrl || '')
const onboardingUrl = computed(() => {
  const adminUrl = window.statuteSeoConfig?.adminUrl || '/wp-admin/'
  return adminUrl.replace(/\/?$/, '/') + 'admin.php?page=statute-seo-onboarding'
})

// ── Statute Cloud connection (gates the Content AI settings section) ──────────

const cloudConnected = ref(Boolean(window.statuteSeoConfig?.cloudConnected))
const cloudConnecting = ref(false)
const cloudConnectError = ref('')
// Error carried back by the OAuth callback (?cloud_error=...), shown in the panel.
const cloudCallbackError = ref('')

/**
 * Handle the OAuth callback query flags on page load.
 *
 * Connector::maybe_handle_oauth_callback() redirects back here with
 * `cloud_connected=1` or `cloud_error=...` and no hash. Swap the flags for the
 * Statute Cloud section hash so loadSettings() opens that section, and so a
 * page refresh does not repeat the notice.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function handleCloudCallbackParams() {
  const params = new URLSearchParams(window.location.search)
  if (!params.has('cloud_connected') && !params.has('cloud_error')) return

  if (params.get('cloud_error')) {
    cloudCallbackError.value = params.get('cloud_error')
  } else if (params.get('cloud_connected')) {
    message.success(__( 'Connected to Statute Cloud.', 'statute-seo' ))
  }

  params.delete('cloud_connected')
  params.delete('cloud_error')
  if (window.history?.replaceState) {
    const query = params.toString()
    window.history.replaceState(null, '', window.location.pathname + (query ? '?' + query : '') + '#' + CLOUD_KEY)
  }
}

/**
 * Start the Statute Cloud OAuth flow and redirect back to the active settings
 * section once the user has authorized. Used by the cloud-gated section card.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function onConnectCloud() {
  cloudConnecting.value = true
  cloudConnectError.value = ''
  const adminUrl = window.statuteSeoConfig?.adminUrl || '/wp-admin/'
  const returnUrl = `${adminUrl.replace(/\/?$/, '/')}admin.php?page=statute-seo-settings#${activeGroup.value}`
  try {
    await startCloudOAuth({ return_url: returnUrl })
    // On success the helper redirects; we never reach here.
  } catch (e) {
    cloudConnectError.value = e.message
    cloudConnecting.value = false
  }
}

// ---------------------------------------------------------------------------
// Data loading
// ---------------------------------------------------------------------------

/**
 * Load settings from the REST API and populate reactive state.
 *
 * @returns {Promise<void>}
 */
async function loadSettings() {
  loading.value = true
  loadError.value = false
  try {
    const { data } = await api.get('/settings')
    schema.value = data.schema || {}
    postTypeOptions.value = data.post_type_options || []
    navGroups.value = Array.isArray(data.nav_groups) ? data.nav_groups : []

    // Cloud connection state is authoritative on the server; reuse here so the
    // gating card renders correctly on first paint and after a connect callback.
    if (typeof data.cloud_connected === 'boolean') {
      cloudConnected.value = data.cloud_connected
    }

    const raw = data.values || {}
    Object.keys(schema.value).forEach((groupId) => {
      const fields = schema.value[groupId].fields || {}
      const groupRaw = raw[groupId] || {}
      values[groupId] = {}
      Object.keys(fields).forEach((fieldKey) => {
        const stored = groupRaw[fieldKey]
        const fallback = fields[fieldKey].default
        // Template fields (those declaring `variables`) need a value to be
        // useful — an empty stored string was saved before defaults existed,
        // so we treat it as "no value, use the schema default" so the chip
        // editor renders the default tags on first paint. Other fields keep
        // the nullish-only check so a legitimately-cleared string isn't
        // overwritten by the default.
        const isTemplate = Array.isArray(fields[fieldKey].variables) && fields[fieldKey].variables.length > 0
        if (isTemplate && (stored === undefined || stored === null || stored === '')) {
          values[groupId][fieldKey] = fallback
        } else {
          values[groupId][fieldKey] = stored ?? fallback
        }
      })
    })
    snapshotValues()

    // Honour URL hash to jump to a section (real schema or synthetic). If the
    // hashed section is now hidden (module disabled), fall through to the
    // default selection rule.
    const hash = window.location.hash.replace(/^#/, '')
    if (hash && isValidSection(hash)) {
      activeGroup.value = hash
    } else if (!isValidSection(activeGroup.value)) {
      // Current section is no longer available — pick the first visible one.
      const firstVisible = availableNavGroups.value[0]?.sections[0]
      if (firstVisible) activeGroup.value = firstVisible
    }
  } catch {
    loadError.value = true
  } finally {
    loading.value = false
  }
}

/**
 * Snapshot current values as the clean baseline for dirty-tracking.
 */
function snapshotValues() {
  const snap = {}
  Object.keys(values).forEach((groupId) => {
    snap[groupId] = { ...values[groupId] }
  })
  originalValues.value = snap
}

// ---------------------------------------------------------------------------
// Save
// ---------------------------------------------------------------------------

/**
 * POST all settings to the REST endpoint, update snapshot on success.
 *
 * @returns {Promise<void>}
 */
async function save() {
  saving.value = true
  saveError.value = ''
  try {
    const { data } = await api.post('/settings', { settings: values })
    message.success( __( 'Settings saved', 'statute-seo' ) )
    if (data.settings?.values) {
      Object.keys(data.settings.values).forEach((groupId) => {
        if (values[groupId]) {
          Object.assign(values[groupId], data.settings.values[groupId])
        }
      })
    }
    snapshotValues()
  } catch (e) {
    saveError.value = e.response?.data?.message || __( 'Failed to save settings.', 'statute-seo' )
  } finally {
    saving.value = false
  }
}

/**
 * Revert all values to the last saved snapshot.
 */
function discard() {
  Object.keys(originalValues.value).forEach((groupId) => {
    if (values[groupId]) {
      Object.assign(values[groupId], { ...originalValues.value[groupId] })
    }
  })
  saveError.value = ''
}

// ---------------------------------------------------------------------------
// Navigation
// ---------------------------------------------------------------------------

/**
 * Switch the active settings group and update the URL hash.
 *
 * @param {string} groupId The group key to activate.
 */
function selectGroup(groupId) {
  activeGroup.value = groupId
  testKeyResult.value = null
  if (window.history?.replaceState) {
    const newHash = '#' + groupId
    if (window.location.hash !== newHash) {
      window.history.replaceState(null, '', window.location.pathname + window.location.search + newHash)
    }
  }
}

function onHashChange() {
  const hash = window.location.hash.replace(/^#/, '')
  if (hash && isValidSection(hash) && hash !== activeGroup.value) {
    activeGroup.value = hash
  }
}

// ---------------------------------------------------------------------------
// Field helpers
// ---------------------------------------------------------------------------

/**
 * Return options for a multiselect field.
 *
 * Falls back to post_type_options when the field has none of its own.
 *
 * @param {object} field The field schema object.
 * @returns {Array} Array of {value, label} objects.
 */
function multiselectOptions(field) {
  if (field.options && field.options.length) return field.options
  return postTypeOptions.value
}

/**
 * Toggle password visibility for a specific field.
 *
 * @param {string} path The compound key "groupId.fieldKey".
 */
function togglePasswordVisibility(path) {
  showPassword[path] = !showPassword[path]
}

/**
 * Compute password strength metadata for a given value.
 *
 * @param {string} val The password string.
 * @returns {{ width: string, color: string, label: string }}
 */
function passwordStrength(val) {
  if (!val || val === '********') return { width: '0%', color: 'var(--line-2)', label: '' }
  const len = val.length
  if (len < 6) return { width: '25%', color: 'var(--red)', label: __( 'Weak', 'statute-seo' ) }
  const score = [len >= 8, /[A-Z]/.test(val), /[a-z]/.test(val), /[0-9]/.test(val), /[^A-Za-z0-9]/.test(val)].filter(Boolean).length
  if (score <= 2) return { width: '40%', color: 'var(--gold)', label: __( 'Fair', 'statute-seo' ) }
  if (score <= 3) return { width: '65%', color: 'var(--green)', label: __( 'Good', 'statute-seo' ) }
  return { width: '100%', color: 'var(--green)', label: __( 'Strong', 'statute-seo' ) }
}

/**
 * Call the test-api-key endpoint for the OpenAI key field.
 *
 * @param {string} groupId  The group key (expects "api").
 * @param {string} fieldKey The field key (expects "openai_key").
 * @returns {Promise<void>}
 */
async function testApiKey(groupId, fieldKey) {
  testingKey.value = true
  testKeyResult.value = null
  try {
    const { data } = await api.post('/settings/test-api-key', { api_key: values[groupId][fieldKey] })
    testKeyResult.value = { success: data.success, message: data.message || (data.success ? __( 'Key is valid.', 'statute-seo' ) : __( 'Key invalid.', 'statute-seo' )) }
  } catch (e) {
    testKeyResult.value = { success: false, message: e.response?.data?.message || __( 'Request failed.', 'statute-seo' ) }
  } finally {
    testingKey.value = false
  }
}

/**
 * Email Reports — trigger an immediate one-off send of the report to the
 * current admin for previewing layout and content.
 *
 * @returns {Promise<void>}
 */
async function sendTestEmail() {
  testingEmail.value = true
  testEmailResult.value = null
  try {
    const { data } = await api.post('/settings/test-email', {})
    testEmailResult.value = {
      success: !!data.success,
      message: data.message || (data.success ? __( 'Test email sent.', 'statute-seo' ) : __( 'Sending failed.', 'statute-seo' )),
    }
  } catch (e) {
    testEmailResult.value = {
      success: false,
      message: e.response?.data?.message || __( 'Request failed.', 'statute-seo' ),
    }
  } finally {
    testingEmail.value = false
  }
}

/**
 * Crawl Optimization — set every field flagged `recommended: true` in the
 * schema to ON. Stays dirty until the user clicks Save so the diff is
 * reviewable. Which fields are recommended lives in the PHP schema; keep
 * it the single source of truth.
 *
 * @returns {void}
 */
function enableRecommendedCrawlOptimization() {
  const fields = schema.value.crawl_optimization?.fields
  if (!fields || !values.crawl_optimization) return
  Object.entries(fields).forEach(([key, field]) => {
    if (field.recommended) {
      values.crawl_optimization[key] = true
    }
  })
  message.info( __( 'Recommended cleanups enabled — review and click Save changes.', 'statute-seo' ) )
}

// ---------------------------------------------------------------------------
// Lifecycle
// ---------------------------------------------------------------------------
onMounted(() => {
  handleCloudCallbackParams()
  loadSettings()
  window.addEventListener('hashchange', onHashChange)
})

onUnmounted(() => {
  window.removeEventListener('hashchange', onHashChange)
})
</script>

<template>

  <AppTopbar :breadcrumb-trail="breadcrumbTrail" />

  <div class="page">
      <!-- Loading skeleton -->
      <template v-if="loading">
        <div class="settings-skeleton">
          <div class="settings-skeleton__sidebar">
            <div v-for="n in 8" :key="n" class="settings-skeleton__item" />
          </div>
          <div class="settings-skeleton__main">
            <div class="settings-skeleton__title" />
            <div v-for="n in 5" :key="n" class="settings-skeleton__row" />
          </div>
        </div>
      </template>

      <!-- Error state -->
      <template v-else-if="loadError">
        <div class="card" style="max-width: 480px; margin: 48px auto; text-align: center;">
          <div class="h2" style="margin-bottom: 12px;">{{ __( 'Failed to load settings', 'statute-seo' ) }}</div>
          <p class="dim" style="margin-bottom: 20px;">{{ __( 'The settings API did not respond. Check your connection and try again.', 'statute-seo' ) }}</p>
          <button class="btn btn--primary" @click="loadSettings">{{ __( 'Retry', 'statute-seo' ) }}</button>
        </div>
      </template>

      <!-- Loaded -->
      <template v-else>
        <!-- Dirty banner (sticky inside the page column) -->
        <transition name="slide-down">
          <div v-if="isDirty" class="settings-dirty-banner" aria-live="polite">
            <span style="font-size: 13.5px; font-weight: 500;">
              {{ __( 'You have unsaved changes', 'statute-seo' ) }}
              <span v-if="saveError" class="settings-dirty-banner__error">— {{ saveError }}</span>
            </span>
            <div style="display: flex; gap: 8px;">
              <button class="btn btn--ghost btn--sm" :disabled="saving" @click="discard">{{ __( 'Discard', 'statute-seo' ) }}</button>
              <button class="btn btn--primary btn--sm" :disabled="saving" @click="save">
                <span v-if="saving">{{ __( 'Saving…', 'statute-seo' ) }}</span>
                <span v-else>{{ __( 'Save changes', 'statute-seo' ) }}</span>
              </button>
            </div>
          </div>
        </transition>

        <!-- Page header (kicker + h-display + secondary actions) -->
        <div class="settings-head" style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap;">
          <div>
            <div class="kicker">
              <Icon name="settings" :size="14" /> {{ __( 'Settings', 'statute-seo' ) }}
            </div>
            <h1 class="h-display" style="font-size: 44px;">
              {{ __( 'Configure', 'statute-seo' ) }} <em>{{ __( 'everything.', 'statute-seo' ) }}</em>
            </h1>
          </div>
          <div class="settings-head__actions" style="display: flex; gap: 8px;">
            <a
              :href="onboardingUrl"
              class="btn btn--ghost"
              :title="__( 'Re-run the first-run setup wizard (post types, migration, cloud connect).', 'statute-seo' )"
            >
              <Icon name="play" :size="13" />
              {{ __( 'Run setup wizard', 'statute-seo' ) }}
            </a>
          </div>
        </div>

        <!-- Section heading (eyebrow + active section name) -->
        <div v-if="activeGroup && isValidSection(activeGroup)" style="margin-bottom: 24px;">
          <div class="eyebrow" style="margin-bottom: 6px;">{{ groupKicker(activeGroup) }}</div>
          <h2 class="h2">{{ sectionLabel(activeGroup) }}</h2>
          <p v-if="sectionDescription(activeGroup)" class="dim" style="margin-top: 6px; font-size: 13.5px;">
            {{ sectionDescription(activeGroup) }}
          </p>
        </div>

        <div :class="cx('col-2 col-2--wide', isDirty && 'settings-layout--dirty')">
          <!-- Subnav sidebar -->
          <div class="card settings-subnav" style="padding: 14px; position: sticky; top: 90px; align-self: start;">
            <nav class="subnav" aria-label="Settings sections">
              <template v-for="group in availableNavGroups" :key="group.key">
                <div class="subnav__group">{{ group.label }}</div>
                <button
                  v-for="sectionId in group.sections"
                  :key="sectionId"
                  :class="cx('subnav__item', activeGroup === sectionId && 'is-active')"
                  type="button"
                  @click="selectGroup(sectionId)"
                >
                  <span class="subnav__item-label">
                    <Icon :name="sectionIcon(sectionId)" :size="14" />
                    <span>{{ sectionLabel(sectionId) }}</span>
                  </span>
                  <span
                    v-if="fieldCount(sectionId) !== null"
                    class="dim mono"
                    style="font-size: 11px;"
                  >{{ fieldCount(sectionId) }}</span>
                </button>
              </template>
            </nav>
          </div>

          <!-- Main content pane -->
          <div v-if="activeGroup && isValidSection(activeGroup)" class="settings-content">
            <!-- Permissions sub-section: embed the Role Manager component -->
            <RoleManager v-if="activeGroup === PERMISSIONS_KEY" />

            <!-- Statute Cloud sub-section: connection status + connect / disconnect -->
            <CloudConnectionPanel
              v-else-if="activeGroup === CLOUD_KEY"
              :initial-error="cloudCallbackError"
              @change="cloudConnected = $event"
            />

            <!-- Local SEO: custom layout with business-type dropdown driving conditional fields -->
            <template v-else-if="activeGroup === 'local_seo'">
              <div class="card local-seo">
                <!-- Business type — filterable select (schema.org subtype) -->
                <Field
                  v-if="schema.local_seo.fields.business_type"
                  :label="schema.local_seo.fields.business_type.label"
                  :hint="schema.local_seo.fields.business_type.help || ''"
                >
                  <a-select
                    v-if="values.local_seo"
                    v-model:value="values.local_seo.business_type"
                    :options="schema.local_seo.fields.business_type.options || []"
                    :field-names="{ label: 'label', value: 'value' }"
                    show-search
                    :filter-option="(input, opt) => (opt.label || '').toLowerCase().includes(input.toLowerCase())"
                    placeholder="Search business types…"
                    style="width: 100%;"
                  />
                </Field>

                <!-- Business name -->
                <Field
                  v-if="schema.local_seo.fields.business_name"
                  :label="schema.local_seo.fields.business_name.label"
                >
                  <input
                    v-if="values.local_seo"
                    v-model="values.local_seo.business_name"
                    type="text"
                    class="input"
                    :placeholder="fieldPlaceholder('business_name', schema.local_seo.fields.business_name)"
                  />
                </Field>

                <!-- Street address -->
                <Field
                  v-if="schema.local_seo.fields.street_address"
                  :label="schema.local_seo.fields.street_address.label"
                >
                  <input
                    v-if="values.local_seo"
                    v-model="values.local_seo.street_address"
                    type="text"
                    class="input"
                    :placeholder="fieldPlaceholder('street_address', schema.local_seo.fields.street_address)"
                  />
                </Field>

                <!-- City / State / Postal code (3-col row) -->
                <div class="local-seo__row3">
                  <div class="local-seo__col">
                    <label class="local-seo__col-label">{{ schema.local_seo.fields.address_locality?.label || __( 'City', 'statute-seo' ) }}</label>
                    <input
                      v-if="values.local_seo"
                      v-model="values.local_seo.address_locality"
                      type="text"
                      class="input"
                      :placeholder="fieldPlaceholder('address_locality', schema.local_seo.fields.address_locality)"
                    />
                  </div>
                  <div class="local-seo__col">
                    <label class="local-seo__col-label">{{ schema.local_seo.fields.address_region?.label || __( 'State', 'statute-seo' ) }}</label>
                    <input
                      v-if="values.local_seo"
                      v-model="values.local_seo.address_region"
                      type="text"
                      class="input"
                      :placeholder="fieldPlaceholder('address_region', schema.local_seo.fields.address_region)"
                    />
                  </div>
                  <div class="local-seo__col">
                    <label class="local-seo__col-label">{{ schema.local_seo.fields.postal_code?.label || __( 'Postal code', 'statute-seo' ) }}</label>
                    <input
                      v-if="values.local_seo"
                      v-model="values.local_seo.postal_code"
                      type="text"
                      class="input"
                      :placeholder="fieldPlaceholder('postal_code', schema.local_seo.fields.postal_code)"
                    />
                  </div>
                </div>

                <!-- Country (narrow) -->
                <Field
                  v-if="schema.local_seo.fields.address_country"
                  :label="schema.local_seo.fields.address_country.label"
                >
                  <input
                    v-if="values.local_seo"
                    v-model="values.local_seo.address_country"
                    type="text"
                    class="input"
                    style="max-width: 120px;"
                    :placeholder="fieldPlaceholder('address_country', schema.local_seo.fields.address_country)"
                  />
                </Field>

                <!-- Phone -->
                <Field
                  v-if="schema.local_seo.fields.telephone"
                  :label="schema.local_seo.fields.telephone.label"
                >
                  <input
                    v-if="values.local_seo"
                    v-model="values.local_seo.telephone"
                    type="tel"
                    class="input"
                    :placeholder="fieldPlaceholder('telephone', schema.local_seo.fields.telephone)"
                  />
                </Field>

                <!-- Email -->
                <Field
                  v-if="schema.local_seo.fields.email"
                  :label="schema.local_seo.fields.email.label"
                >
                  <input
                    v-if="values.local_seo"
                    v-model="values.local_seo.email"
                    type="email"
                    class="input"
                    :placeholder="fieldPlaceholder('email', schema.local_seo.fields.email)"
                  />
                </Field>

                <!-- Conditional: hospitality-style fields (price range, opening hours) -->
                <Field
                  v-if="schema.local_seo.fields.price_range && localSeoShows('price_range')"
                  :label="schema.local_seo.fields.price_range.label"
                  :hint="schema.local_seo.fields.price_range.help || __( 'How expensive is this business?', 'statute-seo' )"
                >
                  <select
                    v-if="values.local_seo"
                    v-model="values.local_seo.price_range"
                    class="select"
                    style="max-width: 200px;"
                  >
                    <option value="">— Not set —</option>
                    <option
                      v-for="opt in (schema.local_seo.fields.price_range.options || [])"
                      :key="opt.value"
                      :value="opt.value"
                    >{{ opt.label }}</option>
                  </select>
                </Field>

                <!-- Additional details (collapsible-ish: shown when business_type is set) -->
                <details v-if="values.local_seo" class="local-seo__more">
                  <summary>{{ __( 'Additional details', 'statute-seo' ) }}</summary>
                  <div style="margin-top: 12px;">
                    <Field
                      v-if="schema.local_seo.fields.legal_name"
                      :label="schema.local_seo.fields.legal_name.label"
                      :hint="__( 'Registered company name (if different from business name).', 'statute-seo' )"
                    >
                      <input
                        v-model="values.local_seo.legal_name"
                        type="text"
                        class="input"
                        :placeholder="fieldPlaceholder('legal_name', schema.local_seo.fields.legal_name)"
                      />
                    </Field>
                    <Field
                      v-if="schema.local_seo.fields.description"
                      :label="schema.local_seo.fields.description.label"
                    >
                      <input
                        v-model="values.local_seo.description"
                        type="text"
                        class="input"
                        :placeholder="fieldPlaceholder('description', schema.local_seo.fields.description)"
                      />
                    </Field>
                    <Field
                      v-if="schema.local_seo.fields.website"
                      :label="schema.local_seo.fields.website.label"
                    >
                      <input
                        v-model="values.local_seo.website"
                        type="url"
                        class="input"
                        :placeholder="fieldPlaceholder('website', schema.local_seo.fields.website)"
                      />
                    </Field>
                    <div v-if="schema.local_seo.fields.geo_latitude || schema.local_seo.fields.geo_longitude" class="local-seo__row2">
                      <div class="local-seo__col">
                        <label class="local-seo__col-label">{{ __( 'Latitude', 'statute-seo' ) }}</label>
                        <input
                          v-model="values.local_seo.geo_latitude"
                          type="text"
                          class="input"
                          :placeholder="fieldPlaceholder('geo_latitude', schema.local_seo.fields.geo_latitude)"
                        />
                      </div>
                      <div class="local-seo__col">
                        <label class="local-seo__col-label">{{ __( 'Longitude', 'statute-seo' ) }}</label>
                        <input
                          v-model="values.local_seo.geo_longitude"
                          type="text"
                          class="input"
                          :placeholder="fieldPlaceholder('geo_longitude', schema.local_seo.fields.geo_longitude)"
                        />
                      </div>
                    </div>
                    <Field
                      v-if="schema.local_seo.fields.opening_hours"
                      :label="schema.local_seo.fields.opening_hours.label"
                      :hint="__( 'One per line, e.g. Mo-Fr 09:00-18:00', 'statute-seo' )"
                    >
                      <textarea
                        :value="Array.isArray(values.local_seo.opening_hours) ? values.local_seo.opening_hours.join('\n') : (values.local_seo.opening_hours || '')"
                        class="input"
                        rows="4"
                        placeholder="Mo-Fr 09:00-18:00&#10;Sa 10:00-14:00"
                        @input="values.local_seo.opening_hours = $event.target.value.split('\n').filter(l => l.trim() !== '')"
                      />
                    </Field>
                    <Field
                      v-if="schema.local_seo.fields.same_as"
                      :label="schema.local_seo.fields.same_as.label"
                      :hint="__( 'One URL per line.', 'statute-seo' )"
                    >
                      <textarea
                        :value="Array.isArray(values.local_seo.same_as) ? values.local_seo.same_as.join('\n') : (values.local_seo.same_as || '')"
                        class="input"
                        rows="3"
                        placeholder="https://twitter.com/your-handle&#10;https://www.facebook.com/your-page"
                        @input="values.local_seo.same_as = $event.target.value.split('\n').filter(l => l.trim() !== '')"
                      />
                    </Field>
                  </div>
                </details>
              </div>
            </template>

            <!-- Cloud-gated section: any settings group whose PHP schema sets
                 gated_by_cloud=true renders a connect-required card instead of
                 the form until the site is connected to Statute Cloud. Generic
                 so Pro plugins can reuse the gating without writing Vue. -->
            <template v-else-if="schema[activeGroup]?.gated_by_cloud && !cloudConnected">
              <div class="card card--lg" style="text-align: center; padding: 56px 36px;">
                <Pill tone="gold" style="display: inline-flex; margin-bottom: 16px;">
                  {{ __( 'Cloud connection required', 'statute-seo' ) }}
                </Pill>
                <div class="h2" style="margin: 12px 0 8px;">
                  {{ sprintf( __( 'Connect Statute Cloud to use %s', 'statute-seo' ), sectionLabel(activeGroup) ) }}
                </div>
                <p class="dim" style="max-width: 560px; margin: 0 auto 24px; font-size: 14px;">
                  {{ __( 'This section sends data to Statute Cloud. Connecting authenticates your site, manages AI provider credentials for you, and meters credit usage. No keys to copy or rotate.', 'statute-seo' ) }}
                </p>
                <button
                  class="btn btn--accent"
                  type="button"
                  :disabled="cloudConnecting"
                  @click="onConnectCloud"
                >
                  <Icon v-if="cloudConnecting" name="refresh" :size="13" />
                  {{ cloudConnecting
                    ? __( 'Opening Statute Cloud…', 'statute-seo' )
                    : __( 'Connect Statute Cloud', 'statute-seo' ) }}
                </button>
                <p v-if="cloudConnectError" class="dim" style="margin-top: 14px; color: var(--red); font-size: 12.5px;">
                  {{ cloudConnectError }}
                </p>
              </div>
            </template>

            <!-- All other sections: schema-driven settings form -->
            <template v-else>
            <!-- SERP preview (titles group only) -->
            <SerpPreview
              v-if="activeGroup === 'titles'"
              :title="serpTitle"
              :description="serpDesc"
              :url="serpUrl"
              style="margin-bottom: 20px;"
            />

            <div
              v-if="activeGroup === 'crawl_optimization'"
              class="crawl-recommend"
            >
              <div>
                <div style="font-weight: 600; font-size: 13.5px;">
                  {{ __( 'Apply recommended cleanups', 'statute-seo' ) }}
                </div>
                <div class="dim" style="font-size: 12.5px; margin-top: 2px;">
                  {{ __( 'Turns on the eight low-risk toggles (shortlinks, RSD, WLW, generator, emoji, REST API link, oEmbed, adjacent posts). Feed links, DNS prefetch, and global styles stay off — they can break sites that depend on them.', 'statute-seo' ) }}
                </div>
              </div>
              <button
                type="button"
                class="btn btn--primary btn--sm"
                @click="enableRecommendedCrawlOptimization"
              >
                {{ __( 'Enable recommended', 'statute-seo' ) }}
              </button>
            </div>

            <div
              v-if="activeGroup === 'email_reports'"
              class="crawl-recommend"
            >
              <div>
                <div style="font-weight: 600; font-size: 13.5px;">
                  {{ __( 'Send a test email', 'statute-seo' ) }}
                </div>
                <div class="dim" style="font-size: 12.5px; margin-top: 2px;">
                  {{ __( 'Sends a sample report to your account email so you can preview the layout. Settings need not be enabled.', 'statute-seo' ) }}
                </div>
                <div
                  v-if="testEmailResult"
                  style="font-size: 12.5px; margin-top: 6px;"
                  :style="{ color: testEmailResult.success ? 'var(--green)' : 'var(--red)' }"
                >
                  {{ testEmailResult.message }}
                </div>
              </div>
              <button
                type="button"
                class="btn btn--primary btn--sm"
                :disabled="testingEmail"
                @click="sendTestEmail"
              >
                <span v-if="testingEmail">{{ __( 'Sending…', 'statute-seo' ) }}</span>
                <span v-else>{{ __( 'Send test email', 'statute-seo' ) }}</span>
              </button>
            </div>

            <!-- Fields cards — one per section when the group declares
                 sections, otherwise a single card containing every field. -->
            <div
              v-for="sec in activeSections"
              :key="sec.key"
              class="card settings-section-card"
            >
              <header v-if="sec.label" class="settings-section-card__head">
                <h3 class="settings-section-card__title">{{ sec.label }}</h3>
                <p v-if="sec.description" class="settings-section-card__desc">{{ sec.description }}</p>
              </header>
              <template
                v-for="(field, fieldKey) in sec.fields"
                :key="fieldKey"
              >
                <!-- Template (tag-style multi-select editor) -->
                <Field v-if="Array.isArray(field.variables) && field.variables.length" :label="field.label" :hint="field.help || field.hint || ''">
                  <TemplateEditor
                    v-if="values[activeGroup]"
                    v-model="values[activeGroup][fieldKey]"
                    :variables="field.variables"
                    :preview-values="templatePreviewValues"
                    :placeholder="fieldPlaceholder(fieldKey, field)"
                    :aria-label="field.label"
                  />
                </Field>

                <!-- Boolean -->
                <Field v-else-if="field.type === 'boolean'" :label="field.label" :hint="field.help || field.hint || ''">
                  <Toggle
                    v-if="values[activeGroup]"
                    v-model="values[activeGroup][fieldKey]"
                  />
                </Field>

                <!-- Select -->
                <Field v-else-if="field.type === 'select'" :label="field.label" :hint="field.help || field.hint || ''">
                  <select
                    v-if="values[activeGroup]"
                    v-model="values[activeGroup][fieldKey]"
                    class="select"
                  >
                    <option
                      v-for="opt in (field.options || [])"
                      :key="opt.value ?? opt"
                      :value="opt.value ?? opt"
                    >
                      {{ opt.label ?? opt }}
                    </option>
                  </select>
                </Field>

                <!-- Multiselect -->
                <Field v-else-if="field.type === 'multiselect'" :label="field.label" :hint="field.help || field.hint || ''">
                  <a-select
                    v-if="values[activeGroup]"
                    v-model:value="values[activeGroup][fieldKey]"
                    mode="multiple"
                    :options="multiselectOptions(field)"
                    :field-names="{ label: 'label', value: 'value' }"
                    :placeholder="__( 'Select values…', 'statute-seo' )"
                    allow-clear
                    style="width: 100%;"
                  />
                </Field>

                <!-- Password -->
                <Field v-else-if="field.type === 'password'" :label="field.label" :hint="field.help || field.hint || ''">
                  <div v-if="values[activeGroup]">
                    <div style="position: relative; display: flex; align-items: center;">
                      <input
                        v-model="values[activeGroup][fieldKey]"
                        :type="showPassword[activeGroup + '.' + fieldKey] ? 'text' : 'password'"
                        class="input"
                        style="padding-right: 48px;"
                        :placeholder="fieldPlaceholder(fieldKey, field)"
                      />
                      <button
                        type="button"
                        class="btn btn--sm btn--ghost"
                        style="position: absolute; right: 6px;"
                        :aria-label="showPassword[activeGroup + '.' + fieldKey] ? __( 'Hide', 'statute-seo' ) : __( 'Show', 'statute-seo' )"
                        @click="togglePasswordVisibility(activeGroup + '.' + fieldKey)"
                      >
                        {{ showPassword[activeGroup + '.' + fieldKey] ? __( 'Hide', 'statute-seo' ) : __( 'Show', 'statute-seo' ) }}
                      </button>
                    </div>

                    <!-- Strength bar -->
                    <div
                      v-if="values[activeGroup][fieldKey] && passwordStrength(values[activeGroup][fieldKey]).label"
                      style="margin-top: 8px;"
                    >
                      <div class="bar" style="height: 4px; margin-bottom: 4px;">
                        <div
                          class="bar__fill"
                          :style="{
                            width: passwordStrength(values[activeGroup][fieldKey]).width,
                            background: passwordStrength(values[activeGroup][fieldKey]).color,
                          }"
                        />
                      </div>
                      <div style="display: flex; justify-content: space-between; font-size: 11.5px;">
                        <span class="dim">{{ __( 'Strength', 'statute-seo' ) }}</span>
                        <span :style="{ color: passwordStrength(values[activeGroup][fieldKey]).color, fontWeight: 600 }">
                          {{ passwordStrength(values[activeGroup][fieldKey]).label }}
                        </span>
                      </div>
                    </div>

                    <!-- Test key button (OpenAI key only) -->
                    <div v-if="activeGroup === 'api' && fieldKey === 'openai_key'" style="margin-top: 10px; display: flex; align-items: center; gap: 10px;">
                      <button
                        type="button"
                        class="btn btn--sm"
                        :disabled="testingKey"
                        @click="testApiKey(activeGroup, fieldKey)"
                      >
                        {{ testingKey ? __( 'Testing…', 'statute-seo' ) : __( 'Test key', 'statute-seo' ) }}
                      </button>
                      <span
                        v-if="testKeyResult"
                        :style="{ fontSize: '12.5px', color: testKeyResult.success ? 'var(--green)' : 'var(--red)' }"
                      >
                        {{ testKeyResult.message }}
                      </span>
                    </div>
                  </div>
                </Field>

                <!-- Array (textarea, one per line) -->
                <Field v-else-if="field.type === 'array'" :label="field.label" :hint="field.help || field.hint || ''">
                  <textarea
                    v-if="values[activeGroup]"
                    :value="Array.isArray(values[activeGroup][fieldKey]) ? values[activeGroup][fieldKey].join('\n') : (values[activeGroup][fieldKey] || '')"
                    class="input"
                    rows="4"
                    :placeholder="fieldPlaceholder(fieldKey, field)"
                    @input="values[activeGroup][fieldKey] = $event.target.value.split('\n').filter(l => l.trim() !== '')"
                  />
                </Field>

                <!-- Textarea (free-text, persisted verbatim) -->
                <Field v-else-if="field.type === 'textarea'" :label="field.label" :hint="field.help || field.hint || ''">
                  <textarea
                    v-if="values[activeGroup]"
                    v-model="values[activeGroup][fieldKey]"
                    class="input"
                    rows="3"
                    :placeholder="fieldPlaceholder(fieldKey, field)"
                  />
                </Field>

                <!-- Integer -->
                <Field v-else-if="field.type === 'integer'" :label="field.label" :hint="field.help || field.hint || ''">
                  <input
                    v-if="values[activeGroup]"
                    v-model.number="values[activeGroup][fieldKey]"
                    type="number"
                    class="input"
                    style="max-width: 160px;"
                    :placeholder="fieldPlaceholder(fieldKey, field)"
                  />
                </Field>

                <!-- String (default) -->
                <Field v-else :label="field.label" :hint="field.help || field.hint || ''">
                  <input
                    v-if="values[activeGroup]"
                    v-model="values[activeGroup][fieldKey]"
                    type="text"
                    class="input"
                    :placeholder="fieldPlaceholder(fieldKey, field)"
                  />
                </Field>
              </template>
            </div>

            <!-- Danger zone — destructive settings rendered separately with a red accent -->
            <div v-if="Object.keys(activeFields.danger).length" class="card danger-zone">
              <div class="danger-zone__head">
                <Icon name="warn" :size="18" />
                <div>
                  <div class="h3">{{ __( 'Danger zone', 'statute-seo' ) }}</div>
                  <div class="dim" style="font-size: 12.5px;">{{ __( 'Irreversible actions — double-check before changing.', 'statute-seo' ) }}</div>
                </div>
              </div>
              <template
                v-for="(field, fieldKey) in activeFields.danger"
                :key="fieldKey"
              >
                <Field v-if="field.type === 'boolean'" :label="field.label" :hint="field.help || field.hint || ''">
                  <Toggle v-if="values[activeGroup]" v-model="values[activeGroup][fieldKey]" />
                </Field>
                <Field v-else-if="field.type === 'select'" :label="field.label" :hint="field.help || field.hint || ''">
                  <select v-if="values[activeGroup]" v-model="values[activeGroup][fieldKey]" class="select">
                    <option v-for="opt in (field.options || [])" :key="opt.value ?? opt" :value="opt.value ?? opt">{{ opt.label ?? opt }}</option>
                  </select>
                </Field>
                <Field v-else-if="field.type === 'integer'" :label="field.label" :hint="field.help || field.hint || ''">
                  <input v-if="values[activeGroup]" v-model.number="values[activeGroup][fieldKey]" type="number" class="input" style="max-width: 160px;" :placeholder="fieldPlaceholder(fieldKey, field)" />
                </Field>
                <Field v-else :label="field.label" :hint="field.help || field.hint || ''">
                  <input v-if="values[activeGroup]" v-model="values[activeGroup][fieldKey]" type="text" class="input" :placeholder="fieldPlaceholder(fieldKey, field)" />
                </Field>
              </template>
            </div>
            </template>
          </div>

          <div v-else class="dim" style="padding: 24px;">{{ __( 'Select a section from the sidebar.', 'statute-seo' ) }}</div>
        </div>
    </template>
  </div>
</template>

<style scoped>
/* Settings section header — small heading + helper copy that introduces a
   group of related fields. Mirrors the visual weight of the regular card
   header but is keyed off the schema's `sections` map. */
.settings-section-card {
  margin-bottom: 18px;
}
.settings-section-card + .settings-section-card {
  margin-top: 0;
}
.settings-section-card__head {
  margin: -4px 0 14px;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--line, #e4e4e7);
}
.settings-section-card__title {
  margin: 0;
  font-size: 15px;
  font-weight: 600;
  color: var(--ink-1, #18181b);
}
.settings-section-card__desc {
  margin: 4px 0 0;
  font-size: 12.5px;
  line-height: 1.5;
  color: var(--ink-3, #7d8290);
}

/* Danger zone — subtle red accent for destructive settings. White surface
   with a thin red border + soft red header strip; mirrors GitHub's pattern. */
.danger-zone {
  margin-top: 24px;
  border: 1px solid rgba(222, 17, 53, 0.35);
  background: var(--surface);
  padding: 0;
  overflow: hidden;
}

.danger-zone__head {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 14px 22px;
  background: rgba(222, 17, 53, 0.04);
  border-bottom: 1px solid rgba(222, 17, 53, 0.18);
}

.danger-zone__head :deep(svg) {
  color: var(--red);
  flex-shrink: 0;
  margin-top: 2px;
}

.danger-zone__head .h3 {
  color: var(--red);
  font-weight: 600;
}

.danger-zone > .field {
  padding-left: 22px;
  padding-right: 22px;
}

.crawl-recommend {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 14px 18px;
  margin-bottom: 16px;
  border: 1px solid var(--line);
  border-radius: var(--radius);
  background: var(--surface-2, var(--surface));
}

/* Subnav item icon + label flex layout */
.subnav__item-label {
  display: inline-flex;
  align-items: center;
  gap: 10px;
}

.subnav__item-label :deep(svg) {
  flex-shrink: 0;
  opacity: 0.7;
}

.subnav__item.is-active .subnav__item-label :deep(svg) {
  opacity: 1;
}

/* Local SEO custom layout */
.local-seo__row3 {
  display: grid;
  grid-template-columns: 1fr 1fr 1fr;
  gap: 14px;
  padding: 14px 0;
  border-bottom: 1px dashed var(--line);
}

.local-seo__row2 {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
  padding: 14px 0;
  border-bottom: 1px dashed var(--line);
}

.local-seo__col {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.local-seo__col-label {
  font-size: 13.5px;
  font-weight: 500;
  color: var(--ink);
}

.local-seo__more {
  margin-top: 18px;
  padding-top: 16px;
  border-top: 1px solid var(--line);
}

.local-seo__more summary {
  font-size: 13.5px;
  font-weight: 500;
  color: var(--ink-2);
  cursor: pointer;
  padding: 4px 0;
  user-select: none;
}

.local-seo__more[open] summary {
  color: var(--ink);
}

/* Dirty banner — sits below the WP admin bar (32px desktop, 46px mobile). */
.settings-dirty-banner {
  position: sticky;
  top: 32px;
  z-index: 10;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 18px;
  background: var(--surface);
  border-bottom: 1px solid var(--line);
  box-shadow: var(--shadow-sm);
  margin-bottom: 20px;
  border-radius: var(--radius-sm);
}

.settings-dirty-banner__error {
  color: var(--red);
}

@media screen and (max-width: 782px) {
  .settings-dirty-banner {
    top: 46px;
  }
}

/* Layout with banner pushes content down */
.settings-layout--dirty {
  margin-top: 0;
}

/* Loading skeleton */
.settings-skeleton {
  display: grid;
  grid-template-columns: 280px 1fr;
  gap: 28px;
}

.settings-skeleton__sidebar {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 14px;
  background: var(--surface);
  border: 1px solid var(--line);
  border-radius: var(--radius);
}

.settings-skeleton__item {
  height: 32px;
  background: var(--surface-2);
  border-radius: var(--radius-sm);
  animation: shimmer 1.4s infinite;
}

.settings-skeleton__main {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.settings-skeleton__title {
  height: 40px;
  background: var(--surface);
  border: 1px solid var(--line);
  border-radius: var(--radius-sm);
  animation: shimmer 1.4s infinite;
}

.settings-skeleton__row {
  height: 56px;
  background: var(--surface);
  border: 1px solid var(--line);
  border-radius: var(--radius-sm);
  animation: shimmer 1.4s infinite;
}

@keyframes shimmer {
  0%   { opacity: 1; }
  50%  { opacity: 0.5; }
  100% { opacity: 1; }
}

/* Subnav */
.settings-subnav {
  min-width: 0;
}

/* Content */
.settings-content {
  min-width: 0;
}

/* Banner slide transition */
.slide-down-enter-active,
.slide-down-leave-active {
  transition: opacity 0.2s ease, transform 0.2s ease;
}
.slide-down-enter-from,
.slide-down-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

@media (prefers-reduced-motion: reduce) {
  .slide-down-enter-active,
  .slide-down-leave-active {
    transition: none;
  }
}
</style>
