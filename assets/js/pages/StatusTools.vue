<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import AppTopbar from '@/js/components/AppTopbar.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Bar from '@/js/components/ui/Bar.vue'
import cx from '@/js/components/ui/cx.js'
import api from '@/js/api'
import SiteAuditor from './SiteAuditor.vue'
import InstantIndexing from './InstantIndexing.vue'
import Monitor404 from './Monitor404.vue'
import RobotsTxtEditor from './RobotsTxtEditor.vue'
import Migrations from './Migrations.vue'
import LogsTabs from './logs/LogsTabs.vue'
import ScheduledActions from './ScheduledActions.vue'
import ImportExport from './ImportExport.vue'

const config = window.statuteSeoConfig || {}
const modules = config.modules || { instantIndexing: false, monitor404: false }

const VALID_TABS = [
  'site-auditor',
  'instant-indexing',
  '404-monitor',
  'robots-txt',
  'migrations',
  'logs',
  'import-export',
  'scheduled-actions',
]

function readTabFromUrl() {
  if ( typeof window === 'undefined' ) return null
  const params = new URLSearchParams( window.location.search )
  const tab = params.get( 'tab' )
  return tab && VALID_TABS.includes( tab ) ? tab : null
}

const activeTab = ref( readTabFromUrl() || 'site-auditor' )

function setTab( tab ) {
  activeTab.value = tab
  if ( typeof window === 'undefined' || ! window.history?.replaceState ) return
  const url = new URL( window.location.href )
  if ( 'site-auditor' === tab ) {
    url.searchParams.delete( 'tab' )
  } else {
    url.searchParams.set( 'tab', tab )
  }
  window.history.replaceState( null, '', url )
}

function applyTabFromUrl() {
  const tab = readTabFromUrl()
  if ( tab && tab !== activeTab.value ) activeTab.value = tab
}

onMounted( () => {
  window.addEventListener( 'popstate', applyTabFromUrl )
} )

onBeforeUnmount( () => {
  window.removeEventListener( 'popstate', applyTabFromUrl )
} )

// Audit progress state.
const auditRunning = ref( false )
const cancelling = ref( false )
const auditProgress = ref( { percent: 0, completed: 0, total: 0, current: '' } )

function onAuditStarted() {
  auditRunning.value = true
  auditProgress.value = { percent: 0, completed: 0, total: 0, current: '' }
}

function onAuditProgress( data ) {
  auditRunning.value = true
  auditProgress.value = {
    percent: data.total > 0 ? Math.round( ( data.completed / data.total ) * 100 ) : 0,
    completed: data.completed,
    total: data.total,
    current: data.current || '',
  }
}

function onAuditFinished() {
  auditRunning.value = false
  auditProgress.value = { percent: 0, completed: 0, total: 0, current: '' }
}

async function cancelAudit() {
  cancelling.value = true
  try {
    await api.post( '/site-audit/cancel' )
    auditRunning.value = false
  } finally {
    cancelling.value = false
  }
}

// Tab definitions — conditional items resolved at render time.
const NAV_ITEMS = [
  { id: 'site-auditor',     label: __( 'Site Auditor', 'statute-seo' ),      icon: 'audit'   },
  { id: 'instant-indexing', label: __( 'Instant Indexing', 'statute-seo' ),  icon: 'bolt',   moduleKey: 'instantIndexing' },
  { id: '404-monitor',      label: __( '404 Monitor', 'statute-seo' ),        icon: 'warn',   moduleKey: 'monitor404' },
  { id: 'robots-txt',       label: __( 'Robots.txt Editor', 'statute-seo' ),  icon: 'code'    },
  { id: 'migrations',       label: __( 'Migrations', 'statute-seo' ),         icon: 'refresh' },
  { id: 'logs',             label: __( 'Logs', 'statute-seo' ),               icon: 'log'     },
  { id: 'import-export',    label: __( 'Import / Export', 'statute-seo' ),    icon: 'refresh' },
  { id: 'scheduled-actions', label: __( 'Scheduled Actions', 'statute-seo' ), icon: 'clock'  },
]

const visibleNavItems = computed( () =>
  NAV_ITEMS.filter( ( item ) => ! item.moduleKey || modules[ item.moduleKey ] )
)

// Dynamic component map.
const TAB_COMPONENT_MAP = {
  'site-auditor':     SiteAuditor,
  'instant-indexing': InstantIndexing,
  '404-monitor':      Monitor404,
  'robots-txt':       RobotsTxtEditor,
  'migrations':       Migrations,
  'logs':             LogsTabs,
  'import-export':    ImportExport,
  'scheduled-actions': ScheduledActions,
}

const activeComponent = computed( () => TAB_COMPONENT_MAP[ activeTab.value ] || SiteAuditor )

/**
 * Breadcrumb segments after the implicit "Dashboard" home crumb.
 *
 * Trail format: Dashboard > Status & Tools > <active tab label>. The
 * Status & Tools segment is a non-linked static crumb; the leaf is the
 * currently-selected tab (e.g. Instant Indexing, Migrations).
 *
 * @returns {Array<{ label: string, href?: string }>}
 */
const breadcrumbTrail = computed( () => {
  const active = NAV_ITEMS.find( ( item ) => item.id === activeTab.value )
  const leaf = active ? active.label : __( 'Site Auditor', 'statute-seo' )
  return [
    { label: __( 'Status & Tools', 'statute-seo' ) },
    { label: leaf },
  ]
} )
</script>

<template>

  <AppTopbar :breadcrumb-trail="breadcrumbTrail" />

  <div class="page fade-in">

      <!-- Page header -->
      <div style="margin-bottom: 28px;">
        <div class="kicker">
          <Icon name="tools" :size="14" /> {{ __( 'Status &amp; Tools', 'statute-seo' ) }}
        </div>
        <h1 class="h-display">
          {{ __( 'System', 'statute-seo' ) }} <em>{{ __( 'health.', 'statute-seo' ) }}</em>
        </h1>
        <p class="dim" style="margin-top: 12px; font-size: 13.5px; max-width: 640px;">
          {{ __( 'Run audits, monitor indexing, fix 404s, manage robots.txt, migrate from other plugins, and inspect logs.', 'statute-seo' ) }}
        </p>
      </div>

      <!-- Audit progress banner — only when audit is running -->
      <div v-if="auditRunning" class="card" style="margin-bottom: 24px;">
        <div class="row" style="justify-content: space-between; margin-bottom: 12px;">
          <span style="font-weight: 600; font-size: 14px;">
            {{
              sprintf(
                /* translators: 1: completed pages, 2: total pages */
                __( 'Audit running — %1$d / %2$d', 'statute-seo' ),
                auditProgress.completed,
                auditProgress.total,
              )
            }}
          </span>
          <button
            type="button"
            class="btn btn--ghost btn--sm"
            :disabled="cancelling"
            @click="cancelAudit"
          >
            {{ cancelling ? __( 'Cancelling…', 'statute-seo' ) : __( 'Cancel', 'statute-seo' ) }}
          </button>
        </div>
        <Bar :value="auditProgress.percent" />
        <div v-if="auditProgress.current" class="dim" style="font-size: 12.5px; margin-top: 8px;">
          {{
            sprintf(
              /* translators: %s: page title currently being audited */
              __( 'Auditing: %s', 'statute-seo' ),
              auditProgress.current,
            )
          }}
        </div>
      </div>

      <!-- Two-column layout -->
      <div :class="cx( 'col-2', 'col-2--wide' )">

        <!-- Subnav sidebar -->
        <div class="card" style="padding: 10px; position: sticky; top: 90px; align-self: start;">
          <div class="subnav">
            <div class="subnav__group">{{ __( 'Tools', 'statute-seo' ) }}</div>
            <button
              v-for="item in visibleNavItems"
              :key="item.id"
              type="button"
              :class="cx( 'subnav__item', activeTab === item.id && 'is-active' )"
              @click="setTab( item.id )"
            >
              <span class="row" style="gap: 10px;">
                <Icon :name="item.icon" :size="14" />
                {{ item.label }}
              </span>
            </button>
          </div>
        </div>

        <!-- Content panel -->
        <div>
          <SiteAuditor
            v-if="activeTab === 'site-auditor'"
            @audit-started="onAuditStarted"
            @audit-progress="onAuditProgress"
            @audit-finished="onAuditFinished"
          />
          <component
            v-else
            :is="activeComponent"
          />
        </div>

      </div>
  </div>
</template>
