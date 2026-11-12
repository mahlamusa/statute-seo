<script setup>
import { ref, computed, onMounted } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import AppTopbar from '@/js/components/AppTopbar.vue'
import Ring from '@/js/components/ui/Ring.vue'
import Bar from '@/js/components/ui/Bar.vue'
import Pill from '@/js/components/ui/Pill.vue'
import ScoreChip from '@/js/components/ui/ScoreChip.vue'
import DotPill from '@/js/components/ui/DotPill.vue'
import Spark from '@/js/components/ui/Spark.vue'
import Tag from '@/js/components/ui/Tag.vue'
import Icon from '@/js/components/ui/Icon.vue'
import DashboardAiCard from './dashboard/DashboardAiCard.vue'
import api from '@/js/api'

// ---------------------------------------------------------------------------
// State
// ---------------------------------------------------------------------------

const stats = ref({ optimized: 0, avgScore: 0, activeJobs: 0 })
const contentHealth = ref({
  total: 0,
  optimized: 0,
  missingMeta: 0,
  lowScore: 0,
  noFocusKeyword: 0,
  percentages: { optimized: 0, missingMeta: 0, lowScore: 0, noFocusKeyword: 0 },
  issuesByType: {},
})
const scoreHistory = ref([]) // [{ date, avgScore, postsAudited, missingMeta, lowScore }]
const posts = ref([])

const loading = ref(true)
const fetchError = ref(false)
const auditRunning = ref(false)
const activeTab = ref('week')

const config = window.statuteSeoConfig || {}
const adminUrl = config.adminUrl || '/wp-admin/'

// Today's date, formatted in the browser's locale. Pre-computed so the
// template doesn't reference `navigator`, which isn't exposed to Vue templates.
const todayLabel = new Date().toLocaleDateString(
  typeof navigator !== 'undefined' ? navigator.language : undefined,
  { month: 'long', day: 'numeric', year: 'numeric' },
)

// ---------------------------------------------------------------------------
// Computed
// ---------------------------------------------------------------------------

/** Verdict copy driven by avgScore */
const heroHeadline = computed(() => {
  const s = stats.value.avgScore
  if (s >= 70) return __( 'Your site is <em>in compliance.</em> A few clauses need attention.', 'statute-seo' )
  if (s >= 40) return __( 'Your site <em>needs attention.</em> Several clauses require review.', 'statute-seo' )
  return __( 'Your site is in <em>critical</em> standing. Immediate review required.', 'statute-seo' )
})

/**
 * Hero sub-line as an HTML string so coloured spans are preserved.
 * Computed here and rendered via v-html in the template.
 */
const heroSubHtml = computed(() => {
  const ch = contentHealth.value
  const series = sparkSeries.value
  const delta = series.length >= 2 ? series[series.length - 1] - series[0] : 0
  const audited = ch.total || 0
  const missingMeta = ch.missingMeta || 0

  const auditedSentence = sprintf(
    /* translators: %d: number of pages audited */
    _n(
      'Statute reviewed <strong>%d</strong> page in the last 24 hours.',
      'Statute reviewed <strong>%d</strong> pages in the last 24 hours.',
      audited,
      'statute-seo',
    ),
    audited,
  )

  if (delta !== 0) {
    const direction = delta > 0 ? __( 'up', 'statute-seo' ) : __( 'down', 'statute-seo' )
    const sign = delta > 0 ? '+' : ''
    const color = delta > 0 ? 'var(--green)' : 'var(--red)'
    const deltaSpan = `<span style="color: ${color}; font-weight: 600;">${direction} ${sign}${delta} ${sprintf(
      /* translators: %s: time period label, e.g. "week" */
      __( 'points this %s', 'statute-seo' ),
      tabLabel( activeTab.value ),
    )}</span>`

    if (missingMeta) {
      const missingSpan = `<span style="color: var(--red); font-weight: 600;">${sprintf(
        /* translators: %d: number of posts missing meta descriptions */
        _n( '%d post', '%d posts', missingMeta, 'statute-seo' ),
        missingMeta,
      )}</span>`
      const tail = sprintf(
        /* translators: %1$s: colored delta phrase, %2$s: colored post count */
        __( 'Authority is %1$s — but %2$s are missing meta descriptions and could use a quick pass.', 'statute-seo' ),
        deltaSpan,
        missingSpan,
      )
      return `${auditedSentence} ${tail}`
    }

    const tail = sprintf(
      /* translators: %s: colored delta phrase */
      __( 'Authority is %s.', 'statute-seo' ),
      deltaSpan,
    )
    return `${auditedSentence} ${tail}`
  }

  if (missingMeta) {
    const missingSpan = `<span style="color: var(--red); font-weight: 600;">${sprintf(
      /* translators: %d: number of posts missing meta descriptions */
      _n( '%d post', '%d posts', missingMeta, 'statute-seo' ),
      missingMeta,
    )}</span>`
    const tail = sprintf(
      /* translators: %s: colored post count */
      __( 'Currently %s are missing meta descriptions.', 'statute-seo' ),
      missingSpan,
    )
    return `${auditedSentence} ${tail}`
  }

  return auditedSentence
})

/**
 * Action items derived from content-health data.
 * Items with count === 0 are excluded. Each item carries a `filter` key the
 * Fix button uses to deep-link into the wp-admin post list with the matching
 * meta_query applied (see src/PHP/Admin/PostListFilters.php).
 */
const actionItems = computed(() => {
  const ch = contentHealth.value
  const unoptimised = (ch.total || 0) - (ch.optimized || 0)
  const all = [
    {
      sev: 'critical',
      icon: 'warn',
      title: sprintf(
        /* translators: %d: number of posts missing a focus keyword */
        _n(
          'Missing focus keyword on %d post',
          'Missing focus keyword on %d posts',
          ch.noFocusKeyword || 0,
          'statute-seo',
        ),
        ch.noFocusKeyword || 0,
      ),
      desc: __( 'Posts without a focus keyword cannot be properly optimised.', 'statute-seo' ),
      count: ch.noFocusKeyword || 0,
      pill: 'red',
      filter: 'missing_focus_keyword',
    },
    {
      sev: 'warn',
      icon: 'warn',
      title: sprintf(
        /* translators: %d: number of posts missing a meta description */
        _n(
          'Missing meta description on %d post',
          'Missing meta description on %d posts',
          ch.missingMeta || 0,
          'statute-seo',
        ),
        ch.missingMeta || 0,
      ),
      desc: __( 'Meta descriptions improve click-through rate from search results.', 'statute-seo' ),
      count: ch.missingMeta || 0,
      pill: 'gold',
      filter: 'missing_meta',
    },
    {
      sev: 'warn',
      icon: 'warn',
      title: sprintf(
        /* translators: %d: number of posts with a low SEO score */
        _n(
          'Low SEO score (<40) on %d post',
          'Low SEO score (<40) on %d posts',
          ch.lowScore || 0,
          'statute-seo',
        ),
        ch.lowScore || 0,
      ),
      desc: __( 'These posts need on-page work before they can rank well.', 'statute-seo' ),
      count: ch.lowScore || 0,
      pill: 'gold',
      filter: 'low_score',
    },
    {
      sev: 'info',
      icon: 'spark',
      title: sprintf(
        /* translators: %d: number of posts not yet optimised */
        _n(
          '%d post has not been optimised',
          '%d posts have not been optimised',
          unoptimised,
          'statute-seo',
        ),
        unoptimised,
      ),
      desc: __( 'These posts have no SEO title set — quickest wins for visibility.', 'statute-seo' ),
      count: unoptimised,
      pill: 'blue',
      filter: 'not_optimised',
    },
  ]
  return all.filter((item) => item.count > 0)
})

/**
 * Build the wp-admin post list URL for a given action item filter key.
 *
 * Picks the tracked post type that holds the most matches for this filter
 * (from `contentHealth.issuesByType`) so the user lands on a list that
 * actually shows the affected items. Falls back to the first tracked type
 * when the breakdown hasn't loaded yet.
 *
 * @param {string} filterKey Filter slug (missing_focus_keyword, etc.).
 * @returns {string}
 */
function fixUrl(filterKey) {
  const postTypes = Array.isArray(config.trackedPostTypes) && config.trackedPostTypes.length
    ? config.trackedPostTypes
    : [ 'post' ]
  const breakdown = contentHealth.value.issuesByType?.[filterKey] || {}
  let target = postTypes[0]
  let max = -1
  for (const type of postTypes) {
    const count = breakdown[type] ?? 0
    if (count > max) {
      max = count
      target = type
    }
  }
  return `${adminUrl}edit.php?post_type=${encodeURIComponent(target)}&seo_filter=${encodeURIComponent(filterKey)}`
}

const allClear = computed(() => actionItems.value.length === 0 && !loading.value)

/**
 * Real score trend series sourced from /dashboard/score-history. Each entry
 * is a daily snapshot recorded by the ScoreHistoryCron. Empty until the
 * plugin has been active long enough to record snapshots.
 */
const sparkSeries = computed(() =>
  scoreHistory.value.map((row) => row.avgScore),
)

/** Whether we have at least two data points to draw a meaningful trend. */
const hasTrend = computed(() => sparkSeries.value.length >= 2)

/** Delta between the most recent and first recorded snapshot. */
const sparkDelta = computed(() => {
  const s = sparkSeries.value
  if (s.length < 2) return 0
  return s[s.length - 1] - s[0]
})

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/**
 * Return a translated display label for a period tab key.
 *
 * @param {string} key The internal period key ('week', 'month', 'quarter').
 * @returns {string} Translated label.
 */
function tabLabel(key) {
  const labels = {
    week:    __( 'week', 'statute-seo' ),
    month:   __( 'month', 'statute-seo' ),
    quarter: __( 'quarter', 'statute-seo' ),
  }
  return labels[key] || key
}

/**
 * Normalize a post.keywords value into a plain array of strings.
 *
 * The REST endpoint sometimes returns JSON-encoded array strings
 * (e.g. `["a","b","c"]`); other times a comma-separated string or a real array.
 *
 * @param {string|string[]|null|undefined} raw The raw keywords value.
 * @returns {string[]} Cleaned list of keyword strings (empty if none).
 */
function keywordsList(raw) {
  if (!raw) return []
  if (Array.isArray(raw)) return raw.filter((s) => s && String(s).trim())
  if (typeof raw === 'string') {
    const trimmed = raw.trim()
    if (trimmed.startsWith('[')) {
      try {
        const parsed = JSON.parse(trimmed)
        if (Array.isArray(parsed)) return parsed.filter((s) => s && String(s).trim())
      } catch {
        /* fall through to comma split */
      }
    }
    return trimmed.split(',').map((s) => s.trim()).filter(Boolean)
  }
  return []
}

function auditUrl() {
  return `${adminUrl}admin.php?page=statute-seo-site-auditor`
}

/**
 * Open the universal SEO drawer for a post. The drawer's main.js binds a
 * window listener for `statute-seo:open` and pulls in the meta + score.
 *
 * @param {number} postId Post ID.
 */
function openDrawerFor(postId) {
  window.dispatchEvent(
    new CustomEvent('statute-seo:open', {
      detail: { id: postId, type: 'post' },
    }),
  )
}

// ---------------------------------------------------------------------------
// Data fetching
// ---------------------------------------------------------------------------

async function fetchAll() {
  loading.value = true
  fetchError.value = false
  try {
    const [statsRes, healthRes, postsRes, historyRes] = await Promise.all([
      api.get('/dashboard/stats'),
      api.get('/dashboard/content-health'),
      api.get('/posts', { params: { orderby: 'score', order: 'asc', per_page: 10 } }),
      api.get('/dashboard/score-history', { params: { period: activeTab.value } }),
    ])
    stats.value = statsRes.data.stats || {}
    const h = healthRes.data
    contentHealth.value = {
      total: h.total || 0,
      optimized: h.optimized || 0,
      missingMeta: h.missingMeta || 0,
      lowScore: h.lowScore || 0,
      noFocusKeyword: h.noFocusKeyword || 0,
      percentages: h.percentages || { optimized: 0, missingMeta: 0, lowScore: 0, noFocusKeyword: 0 },
      issuesByType: h.issuesByType || {},
    }
    posts.value = postsRes.data.posts || []
    scoreHistory.value = Array.isArray(historyRes.data?.series) ? historyRes.data.series : []
  } catch {
    fetchError.value = true
  } finally {
    loading.value = false
  }
}

/** Re-fetch only the score-history series when the period tab changes. */
async function fetchHistory() {
  try {
    const { data } = await api.get('/dashboard/score-history', { params: { period: activeTab.value } })
    scoreHistory.value = Array.isArray(data?.series) ? data.series : []
  } catch {
    /* leave existing series in place on error */
  }
}

function selectPeriod(period) {
  if (activeTab.value === period) return
  activeTab.value = period
  fetchHistory()
}

/**
 * Kick off a site-wide audit and hand the user off to the Site Auditor
 * page where progress streams live. Without the redirect the dashboard
 * sits silently after the click — the audit IS started server-side, but
 * the user gets zero feedback that anything happened.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function runAudit() {
  if (auditRunning.value) return
  auditRunning.value = true
  try {
    await api.post('/site-audit/run')
    message.success(__( 'Audit started — opening Site Auditor…', 'statute-seo' ))
    // Redirect so the user sees the live progress; the auditor page has
    // its own polling loop wired to fetch status updates.
    window.location.href = auditUrl()
  } catch (err) {
    auditRunning.value = false
    const msg = err?.response?.data?.message || err?.message || __( 'Failed to start audit.', 'statute-seo' )
    message.error(msg)
  }
}

onMounted(fetchAll)
</script>

<template>

  <AppTopbar breadcrumb-current="Dashboard" />

  <div class="page fade-in">

      <!-- Error state -->
      <template v-if="fetchError">
        <div class="audit-list">
          <div class="issue">
            <div class="issue__sev issue__sev--critical">
              <Icon name="warn" :size="16" />
            </div>
            <div>
              <div class="issue__title">{{ __( 'Failed to load dashboard data', 'statute-seo' ) }}</div>
              <div class="issue__desc">{{ __( 'Check your connection and try again.', 'statute-seo' ) }}</div>
            </div>
            <button type="button" class="btn btn--sm" @click="fetchAll">
              <Icon name="refresh" :size="11" /> {{ __( 'Retry', 'statute-seo' ) }}
            </button>
          </div>
        </div>
      </template>

      <template v-else>

        <!-- ---------------------------------------------------------------- -->
        <!-- Hero                                                             -->
        <!-- ---------------------------------------------------------------- -->
        <div class="hero">
          <!-- Left: headline + CTAs -->
          <div>
            <div class="kicker">
              <span aria-hidden="true" style="font-family: var(--serif); font-weight: 700;">§</span> {{ __( 'DOCKET', 'statute-seo' ) }} &middot; {{ todayLabel }}
            </div>

            <a-skeleton v-if="loading" active :title="{ width: '60%' }" :paragraph="{ rows: 1, width: '40%' }" />
            <template v-else>
              <!-- eslint-disable-next-line vue/no-v-html -->
              <h1 class="dh1" v-html="heroHeadline" />
              <!-- eslint-disable-next-line vue/no-v-html -->
              <p class="hero-sub" v-html="heroSubHtml" />
            </template>

            <div class="row" style="margin-top: 22px;">
              <button
                type="button"
                class="btn btn--accent"
                :disabled="auditRunning"
                @click="runAudit"
              >
                <Icon name="play" :size="12" />
                {{ auditRunning ? __( 'Starting…', 'statute-seo' ) : __( 'Run new audit', 'statute-seo' ) }}
              </button>
              <a class="btn" :href="auditUrl()">
                {{ __( 'View audit', 'statute-seo' ) }} <Icon name="arrow-right" :size="12" />
              </a>
            </div>
          </div>

          <!-- Right: Ring + stat bars -->
          <div class="card card--lg" style="display: grid; grid-template-columns: auto 1fr; gap: 24px; align-items: center;">
            <a-skeleton v-if="loading" active :avatar="{ size: 150, shape: 'circle' }" :title="false" :paragraph="false" />
            <Ring v-else :value="stats.avgScore" :size="150" :stroke="11" :label="__( 'Authority', 'statute-seo' )" />

            <div>
              <div class="eyebrow" style="margin-bottom: 8px;">{{ __( 'Authority Score', 'statute-seo' ) }}</div>
              <!-- eslint-disable-next-line vue/no-v-html -->
              <div class="hero-stat-desc" v-html="sprintf(
                /* translators: %d: number of tracked records */
                _n(
                  'Based on <strong>%d</strong> tracked record across content, technical, and on-page signals.',
                  'Based on <strong>%d</strong> tracked records across content, technical, and on-page signals.',
                  contentHealth.total,
                  'statute-seo',
                ),
                contentHealth.total,
              )" />

              <div class="grid-3" style="gap: 10px; margin-top: 14px;">
                <a-skeleton v-if="loading" active :title="false" :paragraph="{ rows: 3 }" />
                <template v-else>
                  <!-- Optimised -->
                  <div class="stat-cell">
                    <div class="mono stat-cell__n" style="color: var(--green);">{{ contentHealth.optimized }}</div>
                    <div class="stat-cell__label">{{ __( 'Optimised', 'statute-seo' ) }}</div>
                    <Bar :value="contentHealth.percentages.optimized" tone="var(--green)" />
                  </div>
                  <!-- Need meta -->
                  <div class="stat-cell">
                    <div class="mono stat-cell__n" style="color: var(--gold);">{{ contentHealth.missingMeta }}</div>
                    <div class="stat-cell__label">{{ __( 'Need meta', 'statute-seo' ) }}</div>
                    <Bar :value="contentHealth.percentages.missingMeta" tone="var(--gold)" />
                  </div>
                  <!-- No keyword -->
                  <div class="stat-cell">
                    <div class="mono stat-cell__n" style="color: var(--accent);">{{ contentHealth.noFocusKeyword }}</div>
                    <div class="stat-cell__label">{{ __( 'No keyword', 'statute-seo' ) }}</div>
                    <Bar :value="contentHealth.percentages.noFocusKeyword" tone="var(--accent)" />
                  </div>
                </template>
              </div>
            </div>
          </div>
        </div>

        <!-- AI: Connect offer, or credits and priced AI actions -->
        <DashboardAiCard :missing-meta="contentHealth.missingMeta" :low-score="contentHealth.lowScore" />

        <!-- ---------------------------------------------------------------- -->
        <!-- Action items + Trends                                            -->
        <!-- ---------------------------------------------------------------- -->
        <div class="grid" style="grid-template-columns: 1.4fr 1fr; gap: 22px; margin-bottom: 22px;">

          <!-- Action items -->
          <div class="card">
            <div class="card__head">
              <div>
                <div class="eyebrow">{{ __( 'Up next', 'statute-seo' ) }}</div>
                <h2 class="h2" style="margin-top: 4px;">{{ __( 'Action items, in priority', 'statute-seo' ) }}</h2>
              </div>
              <a class="btn btn--sm" :href="auditUrl()">
                {{ __( 'View all', 'statute-seo' ) }} <Icon name="arrow-right" :size="11" />
              </a>
            </div>

            <a-skeleton v-if="loading" active :title="false" :paragraph="{ rows: 4 }" />
            <template v-else>
              <!-- All-clear empty state -->
              <div v-if="allClear" class="all-clear">
                <Ring :value="100" :size="80" :stroke="7" :label="__( 'Clear', 'statute-seo' )" />
                <div>
                  <div class="h3">{{ __( 'All clear', 'statute-seo' ) }}</div>
                  <div class="dim" style="font-size: 13px; margin-top: 4px;">{{ __( 'No action items right now. Great work!', 'statute-seo' ) }}</div>
                </div>
              </div>

              <!-- Issue list -->
              <div v-else class="audit-list">
                <div
                  v-for="(item, i) in actionItems"
                  :key="i"
                  class="issue"
                >
                  <div :class="`issue__sev issue__sev--${item.sev}`">
                    <Icon :name="item.icon" :size="16" />
                  </div>
                  <div>
                    <div class="issue__title">{{ item.title }}</div>
                    <div class="issue__desc">{{ item.desc }}</div>
                  </div>
                  <div class="row">
                    <Pill :tone="item.pill">{{ item.count }}</Pill>
                    <a class="btn btn--sm" :href="fixUrl(item.filter)">
                      {{ __( 'Fix', 'statute-seo' ) }} <Icon name="arrow-right" :size="11" />
                    </a>
                  </div>
                </div>
              </div>
            </template>
          </div>

          <!-- Score & traffic trends -->
          <div class="card">
            <div class="card__head">
              <div>
                <div class="eyebrow">{{ __( 'Trends', 'statute-seo' ) }}</div>
                <h2 class="h2" style="margin-top: 4px;">{{ __( 'Score &amp; traffic', 'statute-seo' ) }}</h2>
              </div>
              <!-- Period switcher — display only; no additional API call -->
              <div class="row" style="gap: 4px; padding: 3px; background: var(--surface-2); border-radius: 10px;">
                <button
                  v-for="t in ['week', 'month', 'quarter']"
                  :key="t"
                  type="button"
                  class="btn btn--sm"
                  :style="{
                    background: activeTab === t ? 'var(--surface)' : 'transparent',
                    border: 0,
                    color: activeTab === t ? 'var(--ink)' : 'var(--ink-3)',
                    fontWeight: activeTab === t ? 600 : 500,
                    boxShadow: activeTab === t ? 'var(--shadow-sm)' : 'none',
                  }"
                  @click="selectPeriod(t)"
                >
                  {{ tabLabel( t ) }}
                </button>
              </div>
            </div>

            <a-skeleton v-if="loading" active :title="{ width: '30%' }" :paragraph="{ rows: 3 }" />
            <template v-else>
              <div style="display: flex; align-items: baseline; gap: 14px; margin-bottom: 6px;">
                <div class="mono" style="font-size: 32px; font-weight: 600; letter-spacing: -0.03em;">{{ stats.avgScore }}</div>
                <DotPill v-if="hasTrend" :tone="sparkDelta > 0 ? 'green' : sparkDelta < 0 ? 'red' : 'neutral'">
                  <Icon :name="sparkDelta > 0 ? 'arrow-up' : sparkDelta < 0 ? 'arrow-down' : 'check'" :size="10" />
                  {{ sparkDelta > 0 ? '+' : '' }}{{ sparkDelta }} {{ sprintf(
                    /* translators: %s: time period label, e.g. "this week" */
                    __( 'this %s', 'statute-seo' ),
                    tabLabel( activeTab ),
                  ) }}
                </DotPill>
              </div>

              <Spark v-if="hasTrend" :data="sparkSeries" :w="420" :h="68" tone="var(--accent)" />
              <div v-else class="dim" style="padding: 16px 0; font-size: 13px;">
                {{ __( 'Not enough history yet — your daily snapshot will appear here once a few days of audits have run.', 'statute-seo' ) }}
              </div>

              <div class="divider" />

              <!-- Traffic — points to the Search Console page until traffic is charted here -->
              <div class="traffic-stub">
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
                  <Icon name="globe" :size="14" />
                  <div style="font-weight: 500; color: var(--ink-2);">{{ __( 'Search traffic', 'statute-seo' ) }}</div>
                  <a :href="`${adminUrl}admin.php?page=statute-seo-search-console`" class="btn btn--ghost btn--sm">
                    {{ __( 'Open Search Console', 'statute-seo' ) }} <Icon name="arrow-right" :size="11" />
                  </a>
                </div>
                <div class="traffic-stub__label dim" style="font-size: 12px;">
                  {{ __( 'Connect Google Search Console to track impressions and clicks per day.', 'statute-seo' ) }}
                </div>
              </div>
            </template>
          </div>

        </div>

        <!-- ---------------------------------------------------------------- -->
        <!-- Pages by score table                                             -->
        <!-- ---------------------------------------------------------------- -->
        <div class="card">
          <div class="card__head">
            <div>
              <div class="eyebrow">{{ __( 'All pages', 'statute-seo' ) }}</div>
              <h2 class="h2" style="margin-top: 4px;">{{ __( 'Pages, by score', 'statute-seo' ) }}</h2>
            </div>
            <div class="row">
              <button type="button" class="btn btn--sm" disabled>
                <Icon name="filter" :size="11" /> {{ __( 'Filter', 'statute-seo' ) }}
              </button>
              <button type="button" class="btn btn--sm" disabled>
                <Icon name="search" :size="11" /> {{ __( 'Search', 'statute-seo' ) }}
              </button>
            </div>
          </div>

          <a-skeleton v-if="loading" active :title="false" :paragraph="{ rows: 6 }" />
          <table v-else class="table">
            <thead>
              <tr>
                <th>{{ __( 'Title', 'statute-seo' ) }}</th>
                <th>{{ __( 'Focus keyword', 'statute-seo' ) }}</th>
                <th style="width: 180px;">{{ __( 'SEO status', 'statute-seo' ) }}</th>
                <th style="width: 90px;">{{ __( 'Trend', 'statute-seo' ) }}</th>
                <th style="width: 60px;" />
              </tr>
            </thead>
            <tbody>
              <tr v-if="!posts.length">
                <td colspan="5" style="text-align: center; color: var(--ink-3); padding: 24px;">
                  {{ __( 'No posts found.', 'statute-seo' ) }}
                </td>
              </tr>
              <tr v-for="post in posts" :key="post.id">
                <td>
                  <div style="font-weight: 500; color: var(--ink);">{{ post.title }}</div>
                  <div class="mono dim" style="font-size: 12px;">{{ post.type }}</div>
                </td>
                <td>
                  <span v-if="!keywordsList(post.keywords).length" class="dim mono">&mdash;</span>
                  <span v-else class="row" style="gap: 6px; flex-wrap: wrap;">
                    <Tag v-for="(kw, i) in keywordsList(post.keywords)" :key="i">{{ kw }}</Tag>
                  </span>
                </td>
                <td>
                  <button
                    type="button"
                    class="score-chip-trigger"
                    :aria-label="sprintf( __( 'Edit SEO for: %s', 'statute-seo' ), post.title )"
                    @click="openDrawerFor(post.id)"
                  >
                    <ScoreChip :value="typeof post.seoScore === 'number' ? post.seoScore : null" />
                  </button>
                </td>
                <td>
                  <!-- Per-post trend deferred: no per-post score history endpoint yet. -->
                  <span class="dim mono" style="font-size: 12px;">—</span>
                </td>
                <td>
                  <a
                    :href="`${adminUrl}post.php?post=${post.id}&action=edit`"
                    class="btn btn--sm btn--ghost"
                    :title="sprintf( __( 'Edit: %s', 'statute-seo' ), post.title )"
                  >
                    <Icon name="arrow-right" :size="11" />
                  </a>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

    </template>
  </div>
</template>

<style scoped>
.hero-sub {
  font-size: 15px;
  color: var(--ink-2);
  max-width: 540px;
  margin-top: 18px;
  line-height: 1.6;
}

.hero-stat-desc {
  font-size: 13.5px;
  color: var(--ink-2);
  line-height: 1.55;
}

/* Mini stat cell inside hero card */
.stat-cell {
  padding: 10px 12px;
  background: var(--surface-2);
  border-radius: 10px;
}

.stat-cell__n {
  font-weight: 600;
  font-size: 20px;
  letter-spacing: -0.02em;
}

.stat-cell__label {
  font-size: 11.5px;
  color: var(--ink-3);
  margin-bottom: 6px;
  letter-spacing: -0.005em;
}

/* All-clear empty state */
.all-clear {
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 12px 0;
}

.traffic-stub__label {
  font-size: 12px;
  color: var(--ink-3);
  line-height: 1.4;
}

/* Naked button wrapper that turns the ScoreChip into a drawer trigger. */
.score-chip-trigger {
  background: transparent;
  border: 0;
  padding: 0;
  cursor: pointer;
}
.score-chip-trigger:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
  border-radius: 999px;
}
.score-chip-trigger:hover .score-chip {
  transform: translateY(-1px);
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
  transition: transform 0.1s ease, box-shadow 0.1s ease;
}
</style>
