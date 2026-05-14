<template>

  <AppTopbar v-if="standalone" :breadcrumb-current="__( 'Site Auditor', 'statute-seo' )" />

  <div :class="standalone ? 'page fade-in' : 'fade-in'">

      <!-- Error state -->
      <div v-if="auditError" class="card" style="margin-bottom: 24px;">
        <div class="issue">
          <div class="issue__sev issue__sev--critical">
            <Icon name="warn" :size="16" />
          </div>
          <div>
            <div class="issue__title">{{ __( 'Failed to load — Retry', 'statute-seo' ) }}</div>
            <div class="issue__desc">{{ __( 'Something went wrong while fetching audit data.', 'statute-seo' ) }}</div>
          </div>
          <button class="btn btn--ghost btn--sm" @click="retryLoad">
            <Icon name="refresh" :size="13" /> {{ __( 'Retry', 'statute-seo' ) }}
          </button>
        </div>
      </div>

      <!-- No-audit-ever empty state -->
      <template v-else-if="isFirstRun">
        <div class="card card--lg" style="text-align: center; padding: 56px 36px;">
          <div class="eyebrow" style="margin-bottom: 12px;">{{ __( 'Site Auditor', 'statute-seo' ) }}</div>
          <h1 class="h1" style="margin-bottom: 12px;">{{ __( 'No audit yet', 'statute-seo' ) }}</h1>
          <p class="dim" style="max-width: 460px; margin: 0 auto 28px; font-size: 14.5px; line-height: 1.6;">
            {{ __( 'Run a site-wide SEO audit to analyse all published content and discover issues affecting your search rankings.', 'statute-seo' ) }}
          </p>
          <button class="btn btn--accent" :disabled="starting" @click="runAudit">
            <Icon name="play" :size="12" />
            {{ starting ? __( 'Starting…', 'statute-seo' ) : __( 'Run first audit', 'statute-seo' ) }}
          </button>
        </div>
      </template>

      <!-- Main view -->
      <template v-else>

        <!-- Header band -->
        <div class="row" style="justify-content: space-between; margin-bottom: 8px; align-items: flex-start;">
          <div>
            <div class="kicker">
              <Icon name="audit" :size="14" /> {{ __( 'Site Auditor', 'statute-seo' ) }}
            </div>
            <h1 class="h-display" style="font-size: 44px;">
              {{ __( 'Full site', 'statute-seo' ) }} <em>{{ __( 'audit.', 'statute-seo' ) }}</em>
            </h1>
          </div>
          <div class="row" style="gap: 8px; margin-top: 6px;">
            <button
              v-if="status.state === 'running'"
              class="btn btn--ghost"
              :disabled="cancelling"
              @click="confirmCancel"
            >
              {{ cancelling ? __( 'Cancelling…', 'statute-seo' ) : __( 'Cancel', 'statute-seo' ) }}
            </button>
            <button
              class="btn btn--accent"
              :disabled="starting || status.state === 'running'"
              @click="runAudit"
            >
              <Icon name="refresh" :size="12" />
              {{ __( 'Run new audit', 'statute-seo' ) }}
            </button>
          </div>
        </div>

        <p
          v-if="status.started_at"
          class="dim"
          style="max-width: 520px; margin-top: 12px; margin-bottom: 24px; font-size: 14.5px; line-height: 1.5;"
        >
          <!-- eslint-disable-next-line vue/no-v-html -->
          <span v-html="lastAuditSummary" />
        </p>

        <!-- Running banner -->
        <div v-if="status.state === 'running'" class="card" style="margin-bottom: 24px;">
          <div class="row" style="justify-content: space-between; margin-bottom: 10px;">
            <div style="flex: 1; min-width: 0;">
              <div style="font-weight: 600; margin-bottom: 8px;">
                {{
                  sprintf(
                    /* translators: 1: completed pages, 2: total pages */
                    __( 'Audit in progress — %1$d/%2$d', 'statute-seo' ),
                    status.completed,
                    status.total,
                  )
                }}
              </div>
              <Bar :value="progressPercent" tone="var(--accent)" />
            </div>
            <button
              class="btn btn--ghost btn--sm"
              style="margin-left: 16px; flex-shrink: 0;"
              :disabled="cancelling"
              @click="confirmCancel"
            >
              {{ __( 'Cancel', 'statute-seo' ) }}
            </button>
          </div>
          <div v-if="status.current" class="dim" style="font-size: 12.5px; margin-top: 4px;">
            {{
              sprintf(
                /* translators: %s: page title currently being audited */
                __( 'Currently auditing: %s', 'statute-seo' ),
                status.current,
              )
            }}
          </div>
        </div>

        <!-- Score grid -->
        <div class="grid-3" style="margin-bottom: 28px;">

          <!-- Card 1: Site health ring -->
          <div class="card" style="display: grid; grid-template-columns: auto 1fr; gap: 18px; align-items: center;">
            <Ring :value="healthScore" :size="108" :stroke="9" :label="__( 'Health', 'statute-seo' )" />
            <div>
              <div class="eyebrow">{{ __( 'Site health', 'statute-seo' ) }}</div>
              <div class="mono" style="font-size: 28px; font-weight: 600; letter-spacing: -0.02em;">
                {{ healthScore }}<span class="dim" style="font-size: 16px; font-weight: 400;"> / 100</span>
              </div>
              <div class="dim" style="font-size: 12.5px; margin-top: 4px;">{{ healthLabel }}</div>
            </div>
          </div>

          <!-- Card 2: Items audited (posts + pages + custom post types + users + terms). -->
          <div class="card">
            <div class="eyebrow">{{ __( 'Items audited', 'statute-seo' ) }}</div>
            <div class="mono" style="font-size: 28px; font-weight: 600; letter-spacing: -0.02em; margin: 6px 0 14px;">
              {{ status.completed || 0 }}
            </div>
            <Spark v-if="hasTrend" :data="sparkData" :w="220" :h="40" tone="var(--accent)" />
            <div v-else class="dim" style="font-size: 12px;">
              {{ __( 'Trend will appear after a few days of audits.', 'statute-seo' ) }}
            </div>
          </div>

          <!-- Card 3: Last run + state pill -->
          <div class="card">
            <div class="eyebrow">{{ __( 'Last run', 'statute-seo' ) }}</div>
            <div class="h3" style="margin: 6px 0 10px;">{{ relativeTime(status.started_at) || __( 'Never', 'statute-seo' ) }}</div>
            <Pill :tone="statePillTone">{{ statePillLabel }}</Pill>
          </div>

        </div>

        <!-- Findings -->
        <template v-if="findingsLoaded">

          <template v-if="hasFindings">

            <!-- Critical -->
            <div style="margin-bottom: 28px;">
              <div class="row" style="justify-content: space-between; margin-bottom: 12px;">
                <h2 class="h2">{{ __( 'Critical', 'statute-seo' ) }}</h2>
                <Pill :tone="findings.critical.length ? 'red' : 'green'">
                  {{ findings.critical.length }}
                </Pill>
              </div>
              <div v-if="findings.critical.length" class="audit-list">
                <div v-for="(issue, idx) in findings.critical" :key="'c-' + idx">
                  <div class="issue" style="cursor: pointer;" @click="toggleExpanded('critical', idx)">
                    <div class="issue__sev issue__sev--critical">
                      <Icon name="warn" :size="16" />
                    </div>
                    <div style="min-width: 0;">
                      <div class="issue__title">{{ issue.title }}</div>
                      <div class="issue__desc">{{ issue.message }}</div>
                      <div v-if="issue.posts && issue.posts.length" class="dim" style="font-size: 12px; margin-top: 4px;">
                        {{
                          sprintf(
                            /* translators: %d: number of pages affected */
                            _n( 'Affects %d item', 'Affects %d items', issue.posts.length, 'statute-seo' ),
                            issue.posts.length,
                          )
                        }}
                      </div>
                    </div>
                    <button class="btn btn--ghost btn--sm" @click.stop="toggleExpanded('critical', idx)">
                      <Icon
                        name="chevron-down"
                        :size="14"
                        :style="{ transform: expandedSet.has('critical:' + idx) ? 'rotate(180deg)' : 'none', transition: 'transform 0.18s' }"
                      />
                    </button>
                  </div>
                  <div
                    v-if="expandedSet.has('critical:' + idx) && issue.posts && issue.posts.length"
                    class="card"
                    style="margin-top: 4px; margin-left: 52px; border-radius: 10px; padding: 14px 16px; background: var(--surface-2);"
                  >
                    <div
                      v-for="post in (showAllSet.has('critical:' + idx) ? issue.posts : issue.posts.slice(0, 10))"
                      :key="post.id"
                      style="padding: 8px 0; border-bottom: 1px solid var(--line);"
                    >
                      <a v-if="post.edit" :href="post.edit" style="font-size: 13.5px; font-weight: 500; color: var(--accent); text-decoration: none;" target="_blank" rel="noopener">{{ post.title }}</a>
                      <span v-else style="font-size: 13.5px;">{{ post.title }}</span>
                      <div v-if="post.detail" class="dim" style="font-size: 12px; margin-top: 2px;">{{ post.detail }}</div>
                    </div>
                    <button
                      v-if="issue.posts.length > 10"
                      class="btn btn--ghost btn--sm"
                      style="margin-top: 8px; width: 100%;"
                      @click="toggleShowAll('critical', idx)"
                    >
                      {{
                        showAllSet.has('critical:' + idx)
                          ? __( 'Show less', 'statute-seo' )
                          : sprintf(
                              /* translators: %d: total number of affected pages */
                              __( 'Show all (%d)', 'statute-seo' ),
                              issue.posts.length,
                            )
                      }}
                    </button>
                  </div>
                </div>
              </div>
              <div v-else style="padding: 10px 0;">
                <Pill tone="green">{{ __( '0 critical issues', 'statute-seo' ) }}</Pill>
              </div>
            </div>

            <!-- Warnings -->
            <div style="margin-bottom: 28px;">
              <div class="row" style="justify-content: space-between; margin-bottom: 12px;">
                <h2 class="h2">{{ __( 'Warnings', 'statute-seo' ) }}</h2>
                <Pill :tone="findings.warning.length ? 'gold' : 'green'">
                  {{ findings.warning.length }}
                </Pill>
              </div>
              <div v-if="findings.warning.length" class="audit-list">
                <div v-for="(issue, idx) in findings.warning" :key="'w-' + idx">
                  <div class="issue" style="cursor: pointer;" @click="toggleExpanded('warning', idx)">
                    <div class="issue__sev issue__sev--warn">
                      <Icon name="warn" :size="16" />
                    </div>
                    <div style="min-width: 0;">
                      <div class="issue__title">{{ issue.title }}</div>
                      <div class="issue__desc">{{ issue.message }}</div>
                      <div v-if="issue.posts && issue.posts.length" class="dim" style="font-size: 12px; margin-top: 4px;">
                        {{
                          sprintf(
                            /* translators: %d: number of pages affected */
                            _n( 'Affects %d item', 'Affects %d items', issue.posts.length, 'statute-seo' ),
                            issue.posts.length,
                          )
                        }}
                      </div>
                    </div>
                    <button class="btn btn--ghost btn--sm" @click.stop="toggleExpanded('warning', idx)">
                      <Icon
                        name="chevron-down"
                        :size="14"
                        :style="{ transform: expandedSet.has('warning:' + idx) ? 'rotate(180deg)' : 'none', transition: 'transform 0.18s' }"
                      />
                    </button>
                  </div>
                  <div
                    v-if="expandedSet.has('warning:' + idx) && issue.posts && issue.posts.length"
                    class="card"
                    style="margin-top: 4px; margin-left: 52px; border-radius: 10px; padding: 14px 16px; background: var(--surface-2);"
                  >
                    <div
                      v-for="post in (showAllSet.has('warning:' + idx) ? issue.posts : issue.posts.slice(0, 10))"
                      :key="post.id"
                      style="padding: 8px 0; border-bottom: 1px solid var(--line);"
                    >
                      <a v-if="post.edit" :href="post.edit" style="font-size: 13.5px; font-weight: 500; color: var(--accent); text-decoration: none;" target="_blank" rel="noopener">{{ post.title }}</a>
                      <span v-else style="font-size: 13.5px;">{{ post.title }}</span>
                      <div v-if="post.detail" class="dim" style="font-size: 12px; margin-top: 2px;">{{ post.detail }}</div>
                    </div>
                    <button
                      v-if="issue.posts.length > 10"
                      class="btn btn--ghost btn--sm"
                      style="margin-top: 8px; width: 100%;"
                      @click="toggleShowAll('warning', idx)"
                    >
                      {{
                        showAllSet.has('warning:' + idx)
                          ? __( 'Show less', 'statute-seo' )
                          : sprintf(
                              /* translators: %d: total number of affected pages */
                              __( 'Show all (%d)', 'statute-seo' ),
                              issue.posts.length,
                            )
                      }}
                    </button>
                  </div>
                </div>
              </div>
              <div v-else style="padding: 10px 0;">
                <Pill tone="green">{{ __( '0 warnings', 'statute-seo' ) }}</Pill>
              </div>
            </div>

            <!-- Info -->
            <div style="margin-bottom: 28px;">
              <div class="row" style="justify-content: space-between; margin-bottom: 12px;">
                <h2 class="h2">{{ __( 'Info', 'statute-seo' ) }}</h2>
                <Pill :tone="findings.info.length ? 'blue' : 'green'">
                  {{ findings.info.length }}
                </Pill>
              </div>
              <div v-if="findings.info.length" class="audit-list">
                <div v-for="(issue, idx) in findings.info" :key="'i-' + idx">
                  <div class="issue" style="cursor: pointer;" @click="toggleExpanded('info', idx)">
                    <div class="issue__sev issue__sev--info">
                      <Icon name="log" :size="16" />
                    </div>
                    <div style="min-width: 0;">
                      <div class="issue__title">{{ issue.title }}</div>
                      <div class="issue__desc">{{ issue.message }}</div>
                      <div v-if="issue.posts && issue.posts.length" class="dim" style="font-size: 12px; margin-top: 4px;">
                        {{
                          sprintf(
                            /* translators: %d: number of pages affected */
                            _n( 'Affects %d item', 'Affects %d items', issue.posts.length, 'statute-seo' ),
                            issue.posts.length,
                          )
                        }}
                      </div>
                    </div>
                    <button class="btn btn--ghost btn--sm" @click.stop="toggleExpanded('info', idx)">
                      <Icon
                        name="chevron-down"
                        :size="14"
                        :style="{ transform: expandedSet.has('info:' + idx) ? 'rotate(180deg)' : 'none', transition: 'transform 0.18s' }"
                      />
                    </button>
                  </div>
                  <div
                    v-if="expandedSet.has('info:' + idx) && issue.posts && issue.posts.length"
                    class="card"
                    style="margin-top: 4px; margin-left: 52px; border-radius: 10px; padding: 14px 16px; background: var(--surface-2);"
                  >
                    <div
                      v-for="post in (showAllSet.has('info:' + idx) ? issue.posts : issue.posts.slice(0, 10))"
                      :key="post.id"
                      style="padding: 8px 0; border-bottom: 1px solid var(--line);"
                    >
                      <a v-if="post.edit" :href="post.edit" style="font-size: 13.5px; font-weight: 500; color: var(--accent); text-decoration: none;" target="_blank" rel="noopener">{{ post.title }}</a>
                      <span v-else style="font-size: 13.5px;">{{ post.title }}</span>
                      <div v-if="post.detail" class="dim" style="font-size: 12px; margin-top: 2px;">{{ post.detail }}</div>
                    </div>
                    <button
                      v-if="issue.posts.length > 10"
                      class="btn btn--ghost btn--sm"
                      style="margin-top: 8px; width: 100%;"
                      @click="toggleShowAll('info', idx)"
                    >
                      {{
                        showAllSet.has('info:' + idx)
                          ? __( 'Show less', 'statute-seo' )
                          : sprintf(
                              /* translators: %d: total number of affected pages */
                              __( 'Show all (%d)', 'statute-seo' ),
                              issue.posts.length,
                            )
                      }}
                    </button>
                  </div>
                </div>
              </div>
              <div v-else style="padding: 10px 0;">
                <Pill tone="green">{{ __( '0 info items', 'statute-seo' ) }}</Pill>
              </div>
            </div>

          </template>

          <!-- All-clear state -->
          <div v-else class="card" style="text-align: center; padding: 36px;">
            <div style="margin-bottom: 12px; display: inline-flex;">
              <Pill tone="green">{{ __( 'All clear', 'statute-seo' ) }}</Pill>
            </div>
            <div class="h3" style="margin: 12px 0 6px;">{{ __( 'No issues found', 'statute-seo' ) }}</div>
            <div class="dim" style="font-size: 13px;">{{ __( 'Your site SEO looks great!', 'statute-seo' ) }}</div>
          </div>

        </template>

      </template>

      <!-- Pages with broken links — independent of audit findings. -->
      <div class="card" style="margin-top: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 12px;">
          <div class="h3">{{ __( 'Pages with broken links', 'statute-seo' ) }}</div>
          <button class="btn btn--ghost btn--sm" type="button" @click="loadBrokenLinkPages">
            <Icon name="refresh" :size="13" />
            {{ __( 'Refresh', 'statute-seo' ) }}
          </button>
        </div>

        <div v-if="!brokenLinks.enabled" class="dim" style="padding: 12px 0;">
          {{ __( 'Broken link detection is disabled. Enable it under Settings → Broken Link Detection to populate this list.', 'statute-seo' ) }}
        </div>
        <div v-else-if="brokenLinks.loading" class="dim" style="padding: 12px 0;">
          <Icon name="refresh" :size="12" />
          {{ __( 'Loading…', 'statute-seo' ) }}
        </div>
        <div v-else-if="brokenLinks.pages.length === 0" class="dim" style="padding: 12px 0;">
          {{ __( 'No broken links recorded yet. Save a post or wait for the daily scan to populate this list.', 'statute-seo' ) }}
        </div>
        <table v-else class="audit-table">
          <thead>
            <tr>
              <th>{{ __( 'Page', 'statute-seo' ) }}</th>
              <th style="width: 140px; text-align: right;">{{ __( 'Broken links', 'statute-seo' ) }}</th>
              <th style="width: 90px;"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in brokenLinks.pages" :key="row.post_id">
              <td>{{ row.title }}</td>
              <td style="text-align: right;">
                <Pill tone="red">{{ row.broken_count }}</Pill>
              </td>
              <td>
                <a :href="row.edit_url" class="btn btn--ghost btn--sm">
                  {{ __( 'Edit', 'statute-seo' ) }}
                </a>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

    </div>
</template>

<script setup>
import { ref, computed, reactive, onMounted, onBeforeUnmount } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import { Modal } from 'ant-design-vue'
import AppTopbar from '@/js/components/AppTopbar.vue'
import Ring from '@/js/components/ui/Ring.vue'
import Spark from '@/js/components/ui/Spark.vue'
import Bar from '@/js/components/ui/Bar.vue'
import Pill from '@/js/components/ui/Pill.vue'
import Icon from '@/js/components/ui/Icon.vue'
import api from '@/js/api'

// ---------------------------------------------------------------------------
// Props & emits
// ---------------------------------------------------------------------------

const props = defineProps({
  /**
   * When true the component renders its own AppTopbar and wraps content in
   * .page (full standalone admin page mode). Set to false (default) when
   * embedded as a tab inside another container — caller provides the topbar.
   *
   * @since 1.0.0
   */
  standalone: { type: Boolean, default: false },
})

/**
 * Compatibility events consumed by StatusTools.vue when this component is
 * embedded as a tab panel.
 */
const emit = defineEmits(['audit-started', 'audit-progress', 'audit-finished'])

// ---------------------------------------------------------------------------
// State
// ---------------------------------------------------------------------------

const status = ref({ state: 'idle', total: 0, completed: 0, current: '', started_at: '' })
const findings = reactive({ critical: [], warning: [], info: [] })
const findingsLoaded = ref(false)
const scoreHistory = ref([]) // [{ date, avgScore, postsAudited, ... }]

const starting = ref(false)
const cancelling = ref(false)
const auditError = ref(false)

/**
 * Per-issue expand state tracked as a reactive Set keyed "severity:idx".
 * Using a Set avoids O(n) array scans on each toggle.
 */
const expandedSet = reactive(new Set())

/**
 * Tracks which issue post-lists have "Show all" active, keyed "severity:idx".
 */
const showAllSet = reactive(new Set())

let pollTimer = null

/**
 * Broken-link summary state for the "Pages with broken links" widget.
 * Independent of the audit findings so it stays visible even when no audit has run.
 */
const brokenLinks = reactive({
  enabled: false,
  loading: false,
  pages: [],
})

// ---------------------------------------------------------------------------
// Computed
// ---------------------------------------------------------------------------

/**
 * True when no audit has ever been run: idle state and no results loaded yet.
 */
const isFirstRun = computed(() => {
  return status.value.state === 'idle' && !findingsLoaded.value
})

/**
 * Health score — weighted severity penalty, clamped to 0–100:
 *   100 − clamp( critical×10 + warning×3 + info×1, 0, 100 )
 *
 * Critical issues carry the heaviest penalty (10 pts each), warnings 3 pts,
 * info items 1 pt. Score floor is 0.
 */
const healthScore = computed(() => {
  if (!findingsLoaded.value) return 0
  const penalty =
    findings.critical.length * 10 +
    findings.warning.length * 3 +
    findings.info.length
  return Math.max(0, 100 - Math.min(100, penalty))
})

/**
 * Rich subtitle for the header band — mirrors the design's
 * "Last audit completed X ago. We scanned N posts and surfaced N issues
 * worth your time." prose. Returned as an HTML string so the strong
 * tags around the relative time and counts colour correctly.
 */
const lastAuditSummary = computed(() => {
  const when = `<strong style="color: var(--ink);">${relativeTime(status.value.started_at)}</strong>`
  const posts = status.value.total || 0
  const issues =
    findings.critical.length +
    findings.warning.length +
    findings.info.length

  const lastAuditLine = sprintf(
    /* translators: %s: relative time, e.g. "2 hours ago" */
    __( 'Last audit completed %s.', 'statute-seo' ),
    when,
  )

  if (!posts) return lastAuditLine

  const postsLabel = sprintf(
    /* translators: %d: number of posts scanned */
    _n( '%d post', '%d posts', posts, 'statute-seo' ),
    posts,
  )

  if (!issues) {
    return `${lastAuditLine} ${sprintf(
      /* translators: %s: post count phrase, e.g. "34 posts" */
      __( 'We scanned %s and found nothing worth your time.', 'statute-seo' ),
      postsLabel,
    )}`
  }

  const issuesLabel = sprintf(
    /* translators: %d: number of issues surfaced */
    _n( '%d issue', '%d issues', issues, 'statute-seo' ),
    issues,
  )

  return `${lastAuditLine} ${sprintf(
    /* translators: 1: post count phrase, 2: issue count phrase */
    __( 'We scanned %1$s and surfaced %2$s worth your time.', 'statute-seo' ),
    postsLabel,
    issuesLabel,
  )}`
})

const healthLabel = computed(() => {
  const s = healthScore.value
  if (s >= 90) return __( 'Excellent', 'statute-seo' )
  if (s >= 70) return __( 'Good', 'statute-seo' )
  if (s >= 50) return __( 'Average', 'statute-seo' )
  if (s >= 30) return __( 'Poor', 'statute-seo' )
  return __( 'Critical', 'statute-seo' )
})

const progressPercent = computed(() => {
  if (!status.value.total) return 0
  return Math.round((status.value.completed / status.value.total) * 100)
})

/**
 * Real 7-day sparkline of the site's average post score, sourced from
 * /dashboard/score-history. Empty until the daily snapshot cron has captured
 * at least two days of data — the template falls back to a placeholder.
 */
const sparkData = computed(() => scoreHistory.value.map((row) => row.avgScore))

/** Whether we have enough history points to draw a meaningful trend. */
const hasTrend = computed(() => sparkData.value.length >= 2)

const statePillTone = computed(() => {
  const map = { idle: 'neutral', running: 'accent', cancelled: 'gold', failed: 'red' }
  return map[status.value.state] || 'neutral'
})

const statePillLabel = computed(() => {
  const map = {
    idle:      __( 'Idle', 'statute-seo' ),
    running:   __( 'Running', 'statute-seo' ),
    cancelled: __( 'Cancelled', 'statute-seo' ),
    failed:    __( 'Failed', 'statute-seo' ),
  }
  return map[ status.value.state ] || __( 'Idle', 'statute-seo' )
})

const hasFindings = computed(() => {
  return (
    findingsLoaded.value &&
    (findings.critical.length + findings.warning.length + findings.info.length) > 0
  )
})

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/**
 * Converts a date string to a human-readable relative label.
 *
 * @param {string} dateStr ISO date string.
 * @returns {string}
 */
function relativeTime(dateStr) {
  if (!dateStr) return ''
  const date = new Date(dateStr)
  const diffMs = Date.now() - date
  const diffMins = Math.floor(diffMs / 60000)
  if (diffMins < 1) return __( 'just now', 'statute-seo' )
  if (diffMins < 60) {
    return sprintf(
      /* translators: %d: number of minutes */
      _n( '%dm ago', '%dm ago', diffMins, 'statute-seo' ),
      diffMins,
    )
  }
  const diffHours = Math.floor(diffMins / 60)
  if (diffHours < 24) {
    return sprintf(
      /* translators: %d: number of hours */
      _n( '%dh ago', '%dh ago', diffHours, 'statute-seo' ),
      diffHours,
    )
  }
  const diffDays = Math.floor(diffHours / 24)
  if (diffDays < 30) {
    return sprintf(
      /* translators: %d: number of days */
      _n( '%dd ago', '%dd ago', diffDays, 'statute-seo' ),
      diffDays,
    )
  }
  return date.toLocaleDateString()
}

/**
 * Toggles expanded state for a single issue row.
 *
 * @param {string} severity The severity group ('critical' | 'warning' | 'info').
 * @param {number} idx      Index within the severity array.
 */
function toggleExpanded(severity, idx) {
  const key = severity + ':' + idx
  if (expandedSet.has(key)) {
    expandedSet.delete(key)
  } else {
    expandedSet.add(key)
  }
}

/**
 * Toggles the "show all posts" state for a single issue's post list.
 *
 * @param {string} severity The severity group.
 * @param {number} idx      Index within the severity array.
 */
function toggleShowAll(severity, idx) {
  const key = severity + ':' + idx
  if (showAllSet.has(key)) {
    showAllSet.delete(key)
  } else {
    showAllSet.add(key)
  }
}

// ---------------------------------------------------------------------------
// API calls
// ---------------------------------------------------------------------------

async function fetchStatus() {
  const { data } = await api.get('/site-audit/status')
  status.value = data
}

async function fetchResults() {
  const { data } = await api.get('/site-audit/results')
  // The REST endpoint returns the full audit-results option which nests the
  // issue lists under `issues` (alongside `health_score`, `avg_post_score`,
  // etc.). The earlier code read them as flat keys, which silently
  // shorted to [] and produced a fake "No issues found" state.
  const issues = (data && data.issues) || {}
  findings.critical = issues.critical || []
  findings.warning  = issues.warning  || []
  findings.info     = issues.info     || []
  findingsLoaded.value = true
}

// ---------------------------------------------------------------------------
// Polling
// ---------------------------------------------------------------------------

function stopPolling() {
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
}

function startPolling() {
  stopPolling()
  pollTimer = setInterval(async () => {
    try {
      const { data } = await api.post('/site-audit/process-next')
      status.value = { ...status.value, ...data }
    } catch {
      await fetchStatus()
    }

    emit('audit-progress', {
      completed: status.value.completed,
      total: status.value.total,
      current: status.value.current || '',
    })

    if (status.value.state !== 'running') {
      stopPolling()
      emit('audit-finished')
      await fetchResults()
    }
  }, 2000)
}

// ---------------------------------------------------------------------------
// Actions
// ---------------------------------------------------------------------------

async function runAudit() {
  starting.value = true
  auditError.value = false
  try {
    await api.post('/site-audit/run')
    await fetchStatus()
    if (status.value.state === 'running') {
      emit('audit-started')
      startPolling()
    }
  } catch {
    auditError.value = true
  } finally {
    starting.value = false
  }
}

function confirmCancel() {
  Modal.confirm({
    title: __( 'Cancel audit?', 'statute-seo' ),
    content: __( 'This will stop the current audit. Progress will be lost.', 'statute-seo' ),
    okText: __( 'Yes, cancel', 'statute-seo' ),
    okType: 'danger',
    onOk: cancelAudit,
  })
}

async function cancelAudit() {
  cancelling.value = true
  try {
    await api.post('/site-audit/cancel')
    stopPolling()
    emit('audit-finished')
    await fetchStatus()
  } catch {
    // Status stays running; user can try again.
  } finally {
    cancelling.value = false
  }
}

async function retryLoad() {
  auditError.value = false
  try {
    await Promise.all([fetchStatus(), fetchResults()])
  } catch {
    auditError.value = true
  }
}

/**
 * Load the top-N pages with broken links for the SiteAuditor widget.
 *
 * @since 1.0.0
 */
async function loadBrokenLinkPages() {
  brokenLinks.loading = true
  try {
    const { data } = await api.get('/broken-links/dashboard', { params: { limit: 10 } })
    brokenLinks.enabled = !!(data && data.enabled)
    brokenLinks.pages = (data && Array.isArray(data.pages)) ? data.pages : []
  } catch {
    brokenLinks.pages = []
  } finally {
    brokenLinks.loading = false
  }
}

// ---------------------------------------------------------------------------
// Lifecycle
// ---------------------------------------------------------------------------

/**
 * Load the site-wide score-history series (7-day default) for the
 * Pages Audited sparkline. Quiet on failure — the chart falls back to a
 * placeholder when the series is empty.
 */
async function fetchScoreHistory() {
  try {
    const { data } = await api.get('/dashboard/score-history', { params: { period: 'week' } })
    scoreHistory.value = Array.isArray(data?.series) ? data.series : []
  } catch {
    scoreHistory.value = []
  }
}

onMounted(async () => {
  loadBrokenLinkPages()
  try {
    await Promise.all([fetchStatus(), fetchResults(), fetchScoreHistory()])
    if (status.value.state === 'running') {
      emit('audit-started')
      emit('audit-progress', {
        completed: status.value.completed,
        total: status.value.total,
        current: status.value.current || '',
      })
      startPolling()
    }
  } catch {
    auditError.value = true
  }
})

onBeforeUnmount(() => {
  stopPolling()
})
</script>
