<template>
  <div class="redirections fade-in">

    <!-- Header row -->
    <div class="row" style="justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 12px;">
      <h1 class="h2" style="margin: 0;">{{ __( 'Redirections', 'statute-seo' ) }}</h1>
      <div class="row" style="gap: 8px;">
        <button class="btn btn--ghost btn--sm" @click="showImportExport = !showImportExport">
          <Icon name="filter" :size="13" /> {{ __( 'Import / Export', 'statute-seo' ) }}
        </button>
        <button
          v-for="action in extToolbarActions"
          :key="action.id"
          class="btn btn--ghost btn--sm"
          type="button"
          :data-redirect-extension-action="action.id"
          @click="runExtensionAction(action.onClick, extensionApi)"
        >
          {{ action.label }}
        </button>
        <button class="btn btn--primary" @click="openCreateModal">
          {{ __( 'Add Redirect', 'statute-seo' ) }}
        </button>
      </div>
    </div>

    <!-- Import / Export -->
    <div v-if="showImportExport" class="card redir-ie">
      <div class="card__head redir-ie__head">
        <div>
          <h2 class="h2">{{ __( 'Import / Export Redirects', 'statute-seo' ) }}</h2>
          <p class="dim redir-ie__lead">
            {{ __( 'Back up your redirects to JSON or restore them from a previous export.', 'statute-seo' ) }}
          </p>
        </div>
        <div class="redir-ie__head-actions">
          <button
            class="btn btn--ghost btn--sm"
            type="button"
            :disabled="importing"
            @click="closeImportExport"
          >
            <Icon name="x" :size="12" /> {{ __( 'Close', 'statute-seo' ) }}
          </button>
          <button
            class="btn"
            type="button"
            :disabled="exporting || pagination.total === 0"
            @click="doExport"
          >
            <a-spin v-if="exporting" :size="'small'" class="btn__spinner" />
            <Icon v-else name="arrow-down" :size="13" />
            {{ exporting
              ? __( 'Preparing…', 'statute-seo' )
              : sprintf( _n( 'Download Export · %d redirect', 'Download Export · %d redirects', pagination.total, 'statute-seo' ), pagination.total ) }}
          </button>
        </div>
      </div>

      <div class="redir-ie__body">
        <div
          class="dropzone"
          :class="{ 'dropzone--active': importDragging, 'dropzone--has-file': importParsed }"
          @click="importParsed ? null : importFileInput?.click()"
          @dragover.prevent="importDragging = true"
          @dragleave.prevent="importDragging = false"
          @drop.prevent="onImportDrop"
        >
          <input
            ref="importFileInput"
            type="file"
            accept="application/json,.json"
            class="dropzone__input"
            @change="onImportFileSelected"
          />

          <template v-if="!importParsed">
            <Icon name="plus" :size="24" />
            <div class="dropzone__primary">
              {{ __( 'Drop a JSON file here, or click to browse', 'statute-seo' ) }}
            </div>
            <div class="dropzone__secondary dim">
              {{ __( '.json files only, up to 1 MB', 'statute-seo' ) }}
            </div>
          </template>

          <template v-else>
            <div class="dropzone__file">
              <div class="dropzone__file-name">{{ importFileName }}</div>
              <div class="dropzone__file-meta dim">
                {{ sprintf( _n( '%d redirect ready to import', '%d redirects ready to import', importParsed.redirects.length, 'statute-seo' ), importParsed.redirects.length ) }}
              </div>
            </div>

            <ul class="redir-preview-list">
              <li
                v-for="(r, i) in importParsed.redirects.slice(0, 6)"
                :key="i"
                class="redir-preview-list__item"
              >
                <span class="pill" :class="`pill--${codeTone(r.header_code)}`">{{ r.header_code }}</span>
                <span class="mono redir-preview-list__source" :title="r.source_url">{{ r.source_url }}</span>
                <Icon name="arrow-right" :size="12" />
                <span
                  v-if="[301, 302, 307].includes(r.header_code)"
                  class="mono redir-preview-list__target"
                  :title="r.target_url"
                >
                  {{ r.target_url || '—' }}
                </span>
                <span v-else class="mono dim">
                  {{ r.header_code === 410 ? __( 'Gone', 'statute-seo' ) : __( 'Unavailable', 'statute-seo' ) }}
                </span>
              </li>
              <li v-if="importParsed.redirects.length > 6" class="redir-preview-list__more dim">
                {{ sprintf( _n( '+%d more redirect', '+%d more redirects', importParsed.redirects.length - 6, 'statute-seo' ), importParsed.redirects.length - 6 ) }}
              </li>
            </ul>
          </template>
        </div>

        <div v-if="importError" class="error-banner">
          {{ importError }}
        </div>
      </div>

      <div class="card__foot redir-ie__foot">
        <button
          v-if="importParsed"
          class="btn btn--ghost"
          type="button"
          :disabled="importing"
          @click="resetImportFile"
        >
          {{ __( 'Clear', 'statute-seo' ) }}
        </button>
        <button
          class="btn btn--primary"
          type="button"
          :disabled="!importParsed || importing"
          @click="importConfirmVisible = true"
        >
          <a-spin v-if="importing" :size="'small'" class="btn__spinner" />
          {{ importing ? __( 'Importing…', 'statute-seo' ) : __( 'Import Redirects', 'statute-seo' ) }}
        </button>
      </div>
    </div>

    <!-- Import success banner -->
    <div v-if="importResult" class="redir-success" :class="{ 'redir-success--warn': importResult.errors && importResult.errors.length }">
      <div class="redir-success__icon">
        <Icon :name="importResult.errors && importResult.errors.length ? 'warn' : 'check'" :size="14" />
      </div>
      <div class="redir-success__body">
        <div class="redir-success__title">
          {{ importResult.errors && importResult.errors.length
            ? __( 'Import completed with errors.', 'statute-seo' )
            : __( 'Redirects imported successfully.', 'statute-seo' ) }}
        </div>
        <div class="chip-row redir-success__chips">
          <span class="pill pill--green">{{ sprintf( __( 'Created %d', 'statute-seo' ), importResult.created ) }}</span>
          <span class="pill" v-if="importResult.skipped">{{ sprintf( __( 'Skipped %d', 'statute-seo' ), importResult.skipped ) }}</span>
          <span class="pill pill--red" v-if="importResult.errors && importResult.errors.length">
            {{ sprintf( __( 'Errors %d', 'statute-seo' ), importResult.errors.length ) }}
          </span>
        </div>
        <ul v-if="importResult.errors && importResult.errors.length" class="redir-success__errors">
          <li v-for="(err, i) in importResult.errors" :key="i">
            <span class="dim">#{{ err.row_index }}:</span> {{ err.message }}
          </li>
        </ul>
      </div>
      <button
        type="button"
        class="redir-success__dismiss"
        :aria-label="__( 'Dismiss', 'statute-seo' )"
        @click="dismissImportResult"
      >
        <Icon name="x" :size="14" />
      </button>
    </div>

    <!-- Stats grid -->
    <div class="grid-3" style="margin-bottom: 24px;">
      <div class="card" style="padding: 22px;">
        <div class="eyebrow" style="margin-bottom: 8px;">{{ __( 'Total Redirects', 'statute-seo' ) }}</div>
        <div class="h1 mono">{{ pagination.total }}</div>
      </div>
      <div class="card" style="padding: 22px;">
        <div class="eyebrow" style="margin-bottom: 8px;">{{ __( 'Active', 'statute-seo' ) }}</div>
        <div class="h1 mono" :style="{ color: 'var(--green)' }">{{ activeCount }}</div>
      </div>
      <div class="card" style="padding: 22px;">
        <div class="eyebrow" style="margin-bottom: 8px;">{{ __( 'Total Hits', 'statute-seo' ) }}</div>
        <div class="h1 mono" :style="{ color: 'var(--gold)' }">{{ totalHits }}</div>
      </div>
    </div>

    <!-- Filter bar -->
    <div class="card" style="margin-bottom: 16px; padding: 16px 22px;">
      <div class="row" style="gap: 12px; flex-wrap: wrap;">
        <div style="display: flex; align-items: center; gap: 8px; flex: 1; min-width: 220px; border: 1px solid var(--line); border-radius: var(--radius-sm); padding: 6px 10px;">
          <Icon name="search" :size="14" />
          <input
            v-model="searchQuery"
            type="text"
            :placeholder="__( 'Search by URL…', 'statute-seo' )"
            style="flex: 1; border: 0; outline: none; background: transparent; font-size: 13px;"
            @keyup.enter="fetchRedirects"
          />
        </div>
        <select v-model="statusFilter" class="select" style="max-width: 160px;" @change="fetchRedirects">
          <option value="">{{ __( 'All statuses', 'statute-seo' ) }}</option>
          <option value="active">{{ __( 'Active', 'statute-seo' ) }}</option>
          <option value="inactive">{{ __( 'Inactive', 'statute-seo' ) }}</option>
          <option value="trashed">{{ __( 'Trashed', 'statute-seo' ) }}</option>
        </select>
        <select v-model="codeFilter" class="select" style="max-width: 160px;" @change="fetchRedirects">
          <option value="">{{ __( 'All codes', 'statute-seo' ) }}</option>
          <option value="301">301</option>
          <option value="302">302</option>
          <option value="307">307</option>
          <option value="410">410</option>
          <option value="451">451</option>
        </select>
        <button class="btn btn--ghost btn--sm" @click="fetchRedirects">
          <Icon name="refresh" :size="12" /> {{ __( 'Refresh', 'statute-seo' ) }}
        </button>
      </div>
    </div>

    <!-- Bulk actions bar -->
    <div v-if="selectedIds.length" class="card" style="margin-bottom: 16px; padding: 12px 22px;">
      <div class="row" style="gap: 10px; align-items: center;">
        <span class="dim">
          {{
            sprintf( _n( '%d selected', '%d selected', selectedIds.length, 'statute-seo' ), selectedIds.length )
          }}
        </span>
        <select v-model="bulkAction" class="select" style="max-width: 180px;">
          <option value="">{{ __( 'Bulk action…', 'statute-seo' ) }}</option>
          <option value="activate">{{ __( 'Activate', 'statute-seo' ) }}</option>
          <option value="deactivate">{{ __( 'Deactivate', 'statute-seo' ) }}</option>
          <option value="delete">{{ __( 'Delete', 'statute-seo' ) }}</option>
          <option v-for="action in extBulkActions" :key="action.id" :value="EXT_BULK_PREFIX + action.id">{{ action.label }}</option>
        </select>
        <button class="btn btn--sm" :disabled="!bulkAction" @click="applyBulk">
          {{ __( 'Apply', 'statute-seo' ) }}
        </button>
      </div>
    </div>

    <!-- Table -->
    <div class="card" style="padding: 0; overflow: hidden;">
      <div style="overflow-x: auto;">
        <table class="table" style="width: 100%;">
          <thead>
            <tr>
              <th style="width: 32px;">
                <input type="checkbox" :checked="allSelected" @change="toggleAll" />
              </th>
              <th>{{ __( 'Source URL', 'statute-seo' ) }}</th>
              <th>{{ __( 'Target URL', 'statute-seo' ) }}</th>
              <th style="width: 80px;">{{ __( 'Code', 'statute-seo' ) }}</th>
              <th style="width: 80px;">{{ __( 'Hits', 'statute-seo' ) }}</th>
              <th style="width: 140px;">{{ __( 'Last Accessed', 'statute-seo' ) }}</th>
              <th style="width: 90px;">{{ __( 'Status', 'statute-seo' ) }}</th>
              <th v-for="column in extColumns" :key="column.id" :data-redirect-extension-column="column.id">{{ column.label }}</th>
              <th style="width: 110px; text-align: right;">{{ __( 'Actions', 'statute-seo' ) }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="loading">
              <td :colspan="tableColspan" style="text-align: center; padding: 32px;" class="dim">{{ __( 'Loading…', 'statute-seo' ) }}</td>
            </tr>
            <template v-else>
              <tr v-for="row in rows" :key="row.id">
                <td>
                  <input type="checkbox" :value="row.id" v-model="selectedIds" />
                </td>
                <td>
                  <span class="mono" style="font-size: 12.5px;">{{ row.source_url }}</span>
                </td>
                <td>
                  <span v-if="row.target_url" class="mono dim" style="font-size: 12px;">{{ row.target_url }}</span>
                  <span v-else class="dim">—</span>
                </td>
                <td>
                  <Pill :tone="codeTone(row.header_code)">{{ row.header_code }}</Pill>
                </td>
                <td>
                  <Pill :tone="row.hits > 0 ? 'gold' : 'neutral'">{{ row.hits }}</Pill>
                </td>
                <td>
                  <span class="dim" style="font-size: 12.5px;">{{ relativeTime(row.last_accessed) }}</span>
                </td>
                <td>
                  <Toggle :model-value="row.status === 'active'" @update:model-value="toggleStatus(row)" />
                </td>
                <td v-for="column in extColumns" :key="column.id">
                  <ExtensionMount
                    :key="`${column.id}-${extVersion}`"
                    :render="column.render"
                    :context="row"
                    :where="`column ${column.id}`"
                    :data-redirect-extension-cell="column.id"
                    :data-redirect-id="row.id"
                  />
                </td>
                <td class="redir-actions-cell">
                  <div class="redir-row-actions">
                    <button
                      class="redir-icon-btn"
                      type="button"
                      :title="__( 'View Hits', 'statute-seo' )"
                      :aria-label="__( 'View Hits', 'statute-seo' )"
                      @click="openHitsModal(row)"
                    >
                      <Icon name="log" :size="14" />
                    </button>
                    <button
                      class="redir-icon-btn"
                      type="button"
                      :title="__( 'Edit', 'statute-seo' )"
                      :aria-label="__( 'Edit', 'statute-seo' )"
                      @click="openEditModal(row)"
                    >
                      <Icon name="wand" :size="14" />
                    </button>
                    <button
                      v-for="action in extRowActions[row.id] || []"
                      :key="action.id"
                      :class="['redir-icon-btn', { 'redir-icon-btn--text': !action.icon }]"
                      type="button"
                      :title="action.label"
                      :aria-label="action.label"
                      :data-redirect-extension-action="action.id"
                      @click="runExtensionAction(action.onClick, row, extensionApi)"
                    >
                      <Icon v-if="action.icon" :name="action.icon" :size="14" />
                      <template v-else>{{ action.label }}</template>
                    </button>
                    <a-popconfirm :title="__( 'Delete this redirect?', 'statute-seo' )" @confirm="deleteRow(row)">
                      <button
                        class="redir-icon-btn redir-icon-btn--danger"
                        type="button"
                        :title="__( 'Delete', 'statute-seo' )"
                        :aria-label="__( 'Delete', 'statute-seo' )"
                      >
                        <Icon name="trash" :size="14" />
                      </button>
                    </a-popconfirm>
                  </div>
                </td>
              </tr>
              <tr v-if="!rows.length">
                <td :colspan="tableColspan" style="text-align: center; padding: 32px;" class="dim">{{ __( 'No redirects found.', 'statute-seo' ) }}</td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div v-if="pagination.total > pagination.pageSize" class="row" style="padding: 12px 22px; gap: 8px; border-top: 1px solid var(--line); justify-content: space-between; align-items: center;">
        <span class="dim" style="font-size: 12.5px;">
          {{
            sprintf( _n( '%d redirect', '%d redirects', pagination.total, 'statute-seo' ), pagination.total )
          }}
        </span>
        <div class="row" style="gap: 6px;">
          <button
            class="btn btn--ghost btn--sm"
            :disabled="pagination.current <= 1"
            @click="goToPage(pagination.current - 1)"
          >
            {{ __( 'Prev', 'statute-seo' ) }}
          </button>
          <span class="dim" style="font-size: 13px; padding: 0 6px;">
            {{ pagination.current }} / {{ totalPages }}
          </span>
          <button
            class="btn btn--ghost btn--sm"
            :disabled="pagination.current >= totalPages"
            @click="goToPage(pagination.current + 1)"
          >
            {{ __( 'Next', 'statute-seo' ) }}
          </button>
        </div>
      </div>
    </div>

    <!-- Create / Edit modal -->
    <a-modal
      v-model:open="formModalVisible"
      :width="560"
      :body-style="{ padding: '0' }"
      :title="null"
      :footer="null"
      :closable="false"
      :mask-closable="!formSaving"
    >
      <div class="statute-seo-app-container redir-form">
        <header class="redir-form__head">
          <div>
            <div class="eyebrow">{{ editingRow ? __( 'Update', 'statute-seo' ) : __( 'New', 'statute-seo' ) }}</div>
            <div class="redir-form__title">
              {{ editingRow ? __( 'Edit redirect', 'statute-seo' ) : __( 'Add redirect', 'statute-seo' ) }}
            </div>
          </div>
          <button
            type="button"
            class="btn btn--ghost btn--sm redir-form__close"
            :aria-label="__( 'Close', 'statute-seo' )"
            :disabled="formSaving"
            @click="formModalVisible = false"
          >
            <Icon name="x" :size="14" />
          </button>
        </header>

        <div class="redir-form__body">
          <!-- Source URL -->
          <div class="redir-field">
            <label class="redir-field__label" for="redir-source">{{ __( 'Source URL', 'statute-seo' ) }}</label>
            <div class="redir-prefix-input" :class="{ 'is-error': formErrors.source_url }">
              <span class="redir-prefix-input__prefix mono">/</span>
              <input
                id="redir-source"
                v-model="sourcePath"
                type="text"
                class="redir-prefix-input__input mono"
                placeholder="old-page/"
                spellcheck="false"
                autocomplete="off"
              />
            </div>
            <p v-if="formErrors.source_url" class="redir-field__error">{{ formErrors.source_url }}</p>
            <p v-else class="redir-field__hint">{{ __( 'Relative path on this site. Trailing slashes are normalized.', 'statute-seo' ) }}</p>
          </div>

          <!-- Extension fields after the source URL -->
          <ExtensionMount
            v-for="field in extFormFields.afterSource"
            :id="`statute-seo-redirect-field-${field.id}`"
            :key="`${field.id}-${formSession}-${extVersion}`"
            class="redir-field"
            :render="field.render"
            :context="extFormContext"
            :where="`form field ${field.id}`"
            :data-redirect-extension-field="field.id"
          />

          <!-- Redirect type chips -->
          <div class="redir-field">
            <label class="redir-field__label">{{ __( 'Redirect type', 'statute-seo' ) }}</label>
            <div class="redir-code-grid" role="radiogroup" :aria-label="__( 'Redirect type', 'statute-seo' )">
              <button
                v-for="opt in codeOptions"
                :key="opt.code"
                type="button"
                role="radio"
                :aria-checked="form.header_code === opt.code"
                :class="['redir-code-chip', `redir-code-chip--${opt.tone}`, { 'is-selected': form.header_code === opt.code }]"
                @click="form.header_code = opt.code"
              >
                <span class="redir-code-chip__code mono">{{ opt.code }}</span>
                <span class="redir-code-chip__label">{{ opt.label }}</span>
              </button>
            </div>
            <p class="redir-field__hint">{{ codeDescription }}</p>
          </div>

          <!-- Target URL (animated collapse for 410/451) -->
          <transition name="redir-collapse">
            <div v-if="needsTarget" class="redir-field">
              <label class="redir-field__label" for="redir-target">{{ __( 'Target URL', 'statute-seo' ) }}</label>
              <input
                id="redir-target"
                v-model="form.target_url"
                type="text"
                class="input mono"
                :class="{ 'redir-input-error': formErrors.target_url }"
                placeholder="/new-page/ or https://example.com/page"
                spellcheck="false"
                autocomplete="off"
              />
              <p v-if="formErrors.target_url" class="redir-field__error">{{ formErrors.target_url }}</p>
              <p v-else class="redir-field__hint">{{ __( 'Root-relative path or absolute URL.', 'statute-seo' ) }}</p>
            </div>
          </transition>

          <!-- Status -->
          <div class="redir-field redir-field--row">
            <div>
              <div class="redir-field__label">{{ __( 'Active', 'statute-seo' ) }}</div>
              <p class="redir-field__hint">{{ __( 'Inactive redirects are stored but not processed.', 'statute-seo' ) }}</p>
            </div>
            <Toggle v-model="statusActive" :aria-label="__( 'Toggle active status', 'statute-seo' )" />
          </div>

          <!-- Extension fields before the Advanced disclosure -->
          <ExtensionMount
            v-for="field in extFormFields.beforeAdvanced"
            :id="`statute-seo-redirect-field-${field.id}`"
            :key="`${field.id}-${formSession}-${extVersion}`"
            class="redir-field"
            :render="field.render"
            :context="extFormContext"
            :where="`form field ${field.id}`"
            :data-redirect-extension-field="field.id"
          />

          <!-- Advanced disclosure -->
          <details class="redir-advanced" :open="form.position > 0">
            <summary class="redir-advanced__summary">
              <Icon name="chevron-right" :size="11" />
              <span>{{ __( 'Advanced', 'statute-seo' ) }}</span>
            </summary>
            <div class="redir-advanced__body">
              <div class="redir-field">
                <label class="redir-field__label" for="redir-position">{{ __( 'Position', 'statute-seo' ) }}</label>
                <input
                  id="redir-position"
                  v-model.number="form.position"
                  type="number"
                  class="input"
                  min="0"
                  style="max-width: 140px;"
                />
                <p class="redir-field__hint">{{ __( 'Lower numbers run first. Leave 0 for default ordering.', 'statute-seo' ) }}</p>
              </div>
            </div>
          </details>

          <!-- Live preview -->
          <div v-if="hasPreviewContent" class="redir-preview">
            <Pill :tone="codeTone(form.header_code)">{{ form.header_code }}</Pill>
            <span class="mono redir-preview__url" :class="{ 'dim': !sourcePath }">{{ previewSource }}</span>
            <Icon name="arrow-right" :size="13" />
            <span v-if="needsTarget" class="mono redir-preview__url" :class="{ 'dim': !form.target_url }">{{ form.target_url || '/…' }}</span>
            <span v-else class="mono dim">
              {{ form.header_code === 410 ? __( 'Gone', 'statute-seo' ) : __( 'Unavailable', 'statute-seo' ) }}
            </span>
          </div>
        </div>

        <footer class="redir-form__foot">
          <button type="button" class="btn" :disabled="formSaving" @click="formModalVisible = false">
            {{ __( 'Cancel', 'statute-seo' ) }}
          </button>
          <button type="button" class="btn btn--primary" :disabled="formSaving" @click="submitForm">
            {{ formSaving
              ? __( 'Saving…', 'statute-seo' )
              : ( editingRow ? __( 'Update redirect', 'statute-seo' ) : __( 'Create redirect', 'statute-seo' ) ) }}
          </button>
        </footer>
      </div>
    </a-modal>

    <!-- Hits modal -->
    <a-modal
      v-model:open="hitsModalVisible"
      :title="hitsRow ? sprintf( __( 'Hits for %s', 'statute-seo' ), hitsRow.source_url ) : __( 'Hits', 'statute-seo' )"
      :footer="null"
      width="720px"
    >
      <div class="statute-seo-app-container">
      <div style="overflow-x: auto;">
        <table class="table" style="width: 100%; font-size: 12.5px;">
          <thead>
            <tr>
              <th>{{ __( 'Date', 'statute-seo' ) }}</th>
              <th>{{ __( 'IP Hash', 'statute-seo' ) }}</th>
              <th>{{ __( 'User Agent', 'statute-seo' ) }}</th>
              <th>{{ __( 'Referer', 'statute-seo' ) }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="hitsLoading">
              <td colspan="4" style="text-align: center; padding: 24px;" class="dim">{{ __( 'Loading…', 'statute-seo' ) }}</td>
            </tr>
            <template v-else>
              <tr v-for="hit in hitsRows" :key="hit.id">
                <td class="dim">{{ formatDate(hit.created_at) }}</td>
                <td class="mono" style="font-size: 11px;">{{ (hit.ip_hash || '').slice(0, 8) }}</td>
                <td>
                  <span :title="hit.user_agent" style="cursor: default;">
                    {{ (hit.user_agent || '').slice(0, 50) }}{{ (hit.user_agent || '').length > 50 ? '…' : '' }}
                  </span>
                </td>
                <td>
                  <a v-if="hit.referer" :href="hit.referer" target="_blank" rel="noopener" class="mono dim" style="font-size: 11px;">{{ hit.referer }}</a>
                  <span v-else class="dim">—</span>
                </td>
              </tr>
              <tr v-if="!hitsRows.length">
                <td colspan="4" style="text-align: center; padding: 24px;" class="dim">{{ __( 'No hits recorded yet.', 'statute-seo' ) }}</td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>

      <div v-if="hitsPagination.total > hitsPagination.pageSize" class="row" style="padding-top: 12px; gap: 6px; justify-content: flex-end;">
        <button
          class="btn btn--ghost btn--sm"
          :disabled="hitsPagination.current <= 1"
          @click="goToHitsPage(hitsPagination.current - 1)"
        >{{ __( 'Prev', 'statute-seo' ) }}</button>
        <span class="dim" style="font-size: 13px; padding: 0 6px;">
          {{ hitsPagination.current }} / {{ hitsTotalPages }}
        </span>
        <button
          class="btn btn--ghost btn--sm"
          :disabled="hitsPagination.current >= hitsTotalPages"
          @click="goToHitsPage(hitsPagination.current + 1)"
        >{{ __( 'Next', 'statute-seo' ) }}</button>
      </div>
      </div>
    </a-modal>

    <!-- Import confirm modal -->
    <a-modal
      v-model:open="importConfirmVisible"
      :footer="null"
      :closable="false"
      :mask-closable="!importing"
      width="600px"
    >
      <div class="statute-seo-app-container redir-confirm">
        <div class="redir-confirm__head">
          <h3 class="h2 redir-confirm__title">
            {{ sprintf( _n( 'Import %d redirect?', 'Import %d redirects?', importParsed ? importParsed.redirects.length : 0, 'statute-seo' ), importParsed ? importParsed.redirects.length : 0 ) }}
          </h3>
          <p class="dim redir-confirm__lead">
            {{ __( 'Redirects whose source URL already exists on this site will be skipped. New redirects will be added as active.', 'statute-seo' ) }}
          </p>
        </div>

        <div class="redir-confirm__foot">
          <button
            class="btn btn--ghost"
            type="button"
            :disabled="importing"
            @click="importConfirmVisible = false"
          >
            {{ __( 'Cancel', 'statute-seo' ) }}
          </button>
          <button
            class="btn btn--primary"
            type="button"
            :disabled="importing"
            @click="runImport"
          >
            <a-spin v-if="importing" :size="'small'" class="btn__spinner" />
            {{ importing ? __( 'Importing…', 'statute-seo' ) : __( 'Import Redirects', 'statute-seo' ) }}
          </button>
        </div>
      </div>
    </a-modal>

  </div>
</template>

<script setup>
import { __, sprintf, _n } from '@wordpress/i18n'
import { ref, reactive, computed } from 'vue'
import { message } from 'ant-design-vue'
import { onMounted, onBeforeUnmount } from 'vue'
import api from '../api'
import Pill from '@/js/components/ui/Pill.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Toggle from '@/js/components/ui/Toggle.vue'
import ExtensionMount from '@/js/components/ui/ExtensionMount.vue'
import { createRedirectionExtensions, reportExtensionError, runSafely } from '../lib/redirectionExtensions'

// ---------------------------------------------------------------------------
// List state
// ---------------------------------------------------------------------------
const rows = ref([])
const loading = ref(false)
const searchQuery = ref('')
const statusFilter = ref('')
const codeFilter = ref('')
const selectedIds = ref([])
const bulkAction = ref('')

const pagination = reactive({ current: 1, pageSize: 20, total: 0 })

const totalPages = computed(() => Math.max(1, Math.ceil(pagination.total / pagination.pageSize)))
const allSelected = computed(() => rows.value.length > 0 && selectedIds.value.length === rows.value.length)

const activeCount = computed(() => rows.value.filter((r) => r.status === 'active').length)
const totalHits = computed(() => rows.value.reduce((sum, r) => sum + (Number(r.hits) || 0), 0))

// ---------------------------------------------------------------------------
// Extensions (see lib/redirectionExtensions.js for the hook API)
// ---------------------------------------------------------------------------
const EXT_BULK_PREFIX = 'ext:'

const extensions = createRedirectionExtensions(typeof window !== 'undefined' ? window.wp?.hooks : null)

// Bumped when an extension adds or removes a hook, so late registrations render.
const extVersion = ref(0)

const extensionApi = Object.freeze({ reload: () => fetchRedirects() })

const extColumns = computed(() => {
  extVersion.value
  return extensions.listColumns()
})
const extBulkActions = computed(() => {
  extVersion.value
  return extensions.bulkActions()
})
const extToolbarActions = computed(() => {
  extVersion.value
  return extensions.toolbarActions()
})

const tableColspan = computed(() => 8 + extColumns.value.length)

// Extension row actions by redirect id, so the filter runs once per list load.
const extRowActions = computed(() => {
  extVersion.value
  const byId = {}
  for (const row of rows.value) {
    byId[row.id] = extensions.rowActions(row)
  }
  return byId
})

/**
 * Run an extension click handler, reporting a thrown or rejected error.
 *
 * @since 1.0.0
 *
 * @param {Function} handler Extension handler.
 * @param {...*}     args    Handler arguments.
 * @returns {void}
 */
function runExtensionAction(handler, ...args) {
  const result = runSafely('action', handler, ...args)
  if (result && typeof result.catch === 'function') {
    result.catch((error) => reportExtensionError('action', error))
  }
}

const stopExtensionChange = extensions.onChange(() => { extVersion.value++ })
const stopExtensionReload = extensions.onReload(() => fetchRedirects())

onBeforeUnmount(() => {
  stopExtensionChange()
  stopExtensionReload()
})

// ---------------------------------------------------------------------------
// Import / Export
// ---------------------------------------------------------------------------
const MAX_IMPORT_BYTES = 1024 * 1024

const showImportExport = ref(false)
const exporting = ref(false)

const importFileInput = ref(null)
const importDragging = ref(false)
const importFileName = ref('')
const importParsed = ref(null)
const importError = ref('')
const importing = ref(false)
const importConfirmVisible = ref(false)
const importResult = ref(null)

async function doExport() {
  exporting.value = true
  try {
    const { data } = await api.get('redirections/export')
    const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    const stamp = new Date().toISOString().slice(0, 10)
    a.download = `statute-seo-redirections-${stamp}.json`
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    URL.revokeObjectURL(url)
    message.success( __( 'Export downloaded.', 'statute-seo' ) )
  } catch {
    message.error( __( 'Export failed.', 'statute-seo' ) )
  } finally {
    exporting.value = false
  }
}

function onImportDrop(event) {
  importDragging.value = false
  const file = event.dataTransfer?.files?.[0]
  if (file) processImportFile(file)
}

function onImportFileSelected(event) {
  const file = event.target.files?.[0]
  if (file) processImportFile(file)
  event.target.value = ''
}

function processImportFile(file) {
  importError.value = ''
  importParsed.value = null
  importFileName.value = ''
  importResult.value = null

  if (!/\.json$/i.test(file.name)) {
    importError.value = __( 'Only .json files are accepted.', 'statute-seo' )
    return
  }
  if (file.size > MAX_IMPORT_BYTES) {
    importError.value = __( 'File is larger than 1 MB.', 'statute-seo' )
    return
  }

  const reader = new FileReader()
  reader.onload = () => {
    try {
      const parsed = JSON.parse(reader.result)
      const list = Array.isArray(parsed) ? parsed : parsed?.redirects
      if (!Array.isArray(list)) {
        importError.value = __( 'Export file is missing a valid redirects array.', 'statute-seo' )
        return
      }
      const normalized = []
      for (const r of list) {
        if (!r || typeof r.source_url !== 'string') { normalized.length = 0; break }
        const code = Number(r.header_code)
        if (![301, 302, 307, 410, 451].includes(code)) { normalized.length = 0; break }
        normalized.push({
          source_url:  r.source_url,
          target_url:  typeof r.target_url === 'string' ? r.target_url : '',
          header_code: code,
          status:      typeof r.status === 'string' ? r.status : 'active',
          position:    Number(r.position) || 0,
        })
      }
      if (!normalized.length) {
        importError.value = __( 'One or more entries are missing required fields (source_url, header_code).', 'statute-seo' )
        return
      }
      importFileName.value = file.name
      importParsed.value = { redirects: normalized }
    } catch {
      importError.value = __( 'The uploaded file is not valid JSON.', 'statute-seo' )
    }
  }
  reader.onerror = () => {
    importError.value = __( 'Could not read the file.', 'statute-seo' )
  }
  reader.readAsText(file)
}

function resetImportFile() {
  importParsed.value = null
  importFileName.value = ''
  importError.value = ''
  importResult.value = null
}

function closeImportExport() {
  showImportExport.value = false
  resetImportFile()
}

function dismissImportResult() {
  importResult.value = null
}

async function runImport() {
  if (!importParsed.value) return
  importing.value = true
  try {
    const { data } = await api.post('redirections/import', { rows: importParsed.value.redirects })
    importResult.value = data
    importConfirmVisible.value = false
    importParsed.value = null
    importFileName.value = ''
    importError.value = ''
    showImportExport.value = false
    if (data.errors && data.errors.length) {
      message.warning( __( 'Import completed with errors.', 'statute-seo' ) )
    } else {
      message.success( __( 'Redirects imported.', 'statute-seo' ) )
    }
    fetchRedirects()
  } catch (e) {
    const msg = e.response?.data?.message || __( 'Import failed.', 'statute-seo' )
    message.error(msg)
  } finally {
    importing.value = false
  }
}

// ---------------------------------------------------------------------------
// Fetch
// ---------------------------------------------------------------------------
async function fetchRedirects() {
  loading.value = true
  try {
    const params = { page: pagination.current, per_page: pagination.pageSize }
    if (statusFilter.value) params.status = statusFilter.value
    if (codeFilter.value) params.header_code = codeFilter.value
    if (searchQuery.value) params.search = searchQuery.value

    const { data } = await api.get('redirections', { params })
    rows.value = data.rows || []
    pagination.total = data.total
    pagination.current = data.page
  } catch {
    message.error( __( 'Failed to load redirections.', 'statute-seo' ) )
  } finally {
    loading.value = false
  }
}

function goToPage(page) {
  pagination.current = page
  fetchRedirects()
}

function toggleAll(e) {
  selectedIds.value = e.target.checked ? rows.value.map((r) => r.id) : []
}

// ---------------------------------------------------------------------------
// Bulk actions
// ---------------------------------------------------------------------------
/**
 * Apply the selected bulk action to the selected redirects.
 *
 * @since 1.0.0 Apply a core bulk action. Hands extension bulk actions to applyExtensionBulk().
 *
 * @returns {Promise<void>}
 */
async function applyBulk() {
  if (!bulkAction.value || !selectedIds.value.length) return
  if (bulkAction.value.startsWith(EXT_BULK_PREFIX)) {
    await applyExtensionBulk()
    return
  }
  try {
    await api.post('redirections/bulk', { action: bulkAction.value, ids: selectedIds.value })
    message.success( __( 'Bulk action applied.', 'statute-seo' ) )
    selectedIds.value = []
    bulkAction.value = ''
    fetchRedirects()
  } catch {
    message.error( __( 'Bulk action failed.', 'statute-seo' ) )
  }
}

/**
 * Run the selected extension bulk action on the selected redirects.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function applyExtensionBulk() {
  const action = extBulkActions.value.find((a) => EXT_BULK_PREFIX + a.id === bulkAction.value)
  if (!action) return
  try {
    await action.onApply([...selectedIds.value], extensionApi)
    selectedIds.value = []
    bulkAction.value = ''
    fetchRedirects()
  } catch (error) {
    reportExtensionError(`bulk action ${action.id}`, error)
    message.error( __( 'Bulk action failed.', 'statute-seo' ) )
  }
}

// ---------------------------------------------------------------------------
// Toggle status inline
// ---------------------------------------------------------------------------
async function toggleStatus(row) {
  const newStatus = row.status === 'active' ? 'inactive' : 'active'
  try {
    await api.put(`redirections/${row.id}`, { status: newStatus })
    row.status = newStatus
  } catch {
    message.error( __( 'Failed to update status.', 'statute-seo' ) )
  }
}

// ---------------------------------------------------------------------------
// Delete
// ---------------------------------------------------------------------------
async function deleteRow(row) {
  try {
    await api.delete(`redirections/${row.id}`)
    message.success( __( 'Redirect deleted.', 'statute-seo' ) )
    fetchRedirects()
  } catch {
    message.error( __( 'Failed to delete redirect.', 'statute-seo' ) )
  }
}

// ---------------------------------------------------------------------------
// Create / Edit modal
// ---------------------------------------------------------------------------
const formModalVisible = ref(false)
const formSaving = ref(false)
const editingRow = ref(null)
const formErrors = reactive({ source_url: '', target_url: '' })
// Bumped each time the modal opens so extension fields render for the new redirect.
const formSession = ref(0)

const form = reactive({
  source_url: '',
  header_code: 301,
  target_url: '',
  status: 'active',
  position: null,
})

const needsTarget = computed(() => [301, 302, 307].includes(form.header_code))

const codeOptions = [
  { code: 301, tone: 'green', label: __( 'Permanent', 'statute-seo' ) },
  { code: 302, tone: 'blue',  label: __( 'Temporary', 'statute-seo' ) },
  { code: 307, tone: 'blue',  label: __( 'Temp · keep method', 'statute-seo' ) },
  { code: 410, tone: 'red',   label: __( 'Gone', 'statute-seo' ) },
  { code: 451, tone: 'red',   label: __( 'Legal', 'statute-seo' ) },
]

const codeDescription = computed(() => {
  switch (form.header_code) {
    case 301: return __( 'Permanent move — search engines update their index to the new URL.', 'statute-seo' )
    case 302: return __( 'Temporary move — search engines keep the original URL indexed.', 'statute-seo' )
    case 307: return __( 'Same as 302, but the original HTTP method (POST, PUT) is preserved.', 'statute-seo' )
    case 410: return __( 'Returns 410 Gone. Tells crawlers the page is permanently removed — no target needed.', 'statute-seo' )
    case 451: return __( 'Returns 451 Unavailable for Legal Reasons — no target needed.', 'statute-seo' )
    default:  return ''
  }
})

const sourcePath = computed({
  get: () => (form.source_url || '').replace(/^\/+/, ''),
  set: (v) => {
    const clean = (v || '').replace(/^\/+/, '')
    form.source_url = clean ? '/' + clean : ''
  },
})

const statusActive = computed({
  get: () => form.status === 'active',
  set: (v) => { form.status = v ? 'active' : 'inactive' },
})

const previewSource = computed(() => form.source_url || '/…')

const extFormContext = computed(() => ({
  mode: editingRow.value ? 'edit' : 'create',
  row: editingRow.value,
  form,
}))

const extFormFields = computed(() => {
  extVersion.value
  const fields = extensions.formFields({ mode: extFormContext.value.mode, row: editingRow.value })
  return {
    afterSource: fields.filter((f) => f.slot === 'afterSource'),
    beforeAdvanced: fields.filter((f) => f.slot === 'beforeAdvanced'),
  }
})
const hasPreviewContent = computed(() => Boolean(sourcePath.value || form.target_url))

/**
 * Open the form for a new redirect.
 *
 * @since 1.0.0 Open the add form. Starts a new form session for extension fields.
 *
 * @returns {void}
 */
function openCreateModal() {
  editingRow.value = null
  form.source_url = ''
  form.header_code = 301
  form.target_url = ''
  form.status = 'active'
  form.position = null
  formErrors.source_url = ''
  formErrors.target_url = ''
  formSession.value++
  formModalVisible.value = true
}

/**
 * Open the form for an existing redirect.
 *
 * @since 1.0.0 Open the edit form. Starts a new form session for extension fields.
 *
 * @param {object} row Redirect row.
 * @returns {void}
 */
function openEditModal(row) {
  editingRow.value = row
  form.source_url = row.source_url
  form.header_code = row.header_code
  form.target_url = row.target_url || ''
  form.status = row.status
  form.position = row.position ?? null
  formErrors.source_url = ''
  formErrors.target_url = ''
  formSession.value++
  formModalVisible.value = true
}

function validateForm() {
  formErrors.source_url = ''
  formErrors.target_url = ''
  let valid = true
  if (!form.source_url || !form.source_url.startsWith('/')) {
    formErrors.source_url = __( 'Source URL must start with /.', 'statute-seo' )
    valid = false
  }
  if (needsTarget.value && !form.target_url) {
    formErrors.target_url = __( 'Target URL is required for this code.', 'statute-seo' )
    valid = false
  }
  return valid
}

/**
 * Validate and save the form, then reload the list.
 *
 * @since 1.0.0 Save the redirect. Runs the savePayload filter and fires the saved action.
 *
 * @returns {Promise<void>}
 */
async function submitForm() {
  if (!validateForm()) return
  formSaving.value = true
  try {
    const payload = {
      source_url: form.source_url,
      header_code: form.header_code,
      target_url: needsTarget.value ? form.target_url : '',
      status: form.status,
    }
    if (form.position !== null && form.position !== '') {
      payload.position = form.position
    }

    const row = editingRow.value
    const mode = row ? 'edit' : 'create'
    const body = extensions.savePayload(payload, { mode, id: row ? row.id : null, row, form })
    let saved
    if (row) {
      ({ data: saved } = await api.put(`redirections/${row.id}`, body))
      message.success( __( 'Redirect updated.', 'statute-seo' ) )
    } else {
      ({ data: saved } = await api.post('redirections', body))
      message.success( __( 'Redirect created.', 'statute-seo' ) )
    }
    extensions.saved({ mode, id: Number(saved?.id ?? row?.id) || null, redirect: saved ?? null, payload: body })
    formModalVisible.value = false
    fetchRedirects()
  } catch (e) {
    message.error( e.response?.data?.message || __( 'Failed to save redirect.', 'statute-seo' ) )
  } finally {
    formSaving.value = false
  }
}

// ---------------------------------------------------------------------------
// Hits modal
// ---------------------------------------------------------------------------
const hitsModalVisible = ref(false)
const hitsRow = ref(null)
const hitsRows = ref([])
const hitsLoading = ref(false)
const hitsPagination = reactive({ current: 1, pageSize: 20, total: 0 })

const hitsTotalPages = computed(() => Math.max(1, Math.ceil(hitsPagination.total / hitsPagination.pageSize)))

async function openHitsModal(row) {
  hitsRow.value = row
  hitsPagination.current = 1
  hitsModalVisible.value = true
  await fetchHits()
}

async function fetchHits() {
  if (!hitsRow.value) return
  hitsLoading.value = true
  try {
    const { data } = await api.get(`redirections/${hitsRow.value.id}/hits`, {
      params: { page: hitsPagination.current, per_page: hitsPagination.pageSize },
    })
    hitsRows.value = data.rows || []
    hitsPagination.total = data.total
    hitsPagination.current = data.page
  } catch {
    message.error( __( 'Failed to load hits.', 'statute-seo' ) )
  } finally {
    hitsLoading.value = false
  }
}

function goToHitsPage(page) {
  hitsPagination.current = page
  fetchHits()
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------
function codeTone(code) {
  const c = Number(code)
  if (c === 301) return 'green'
  if (c === 302 || c === 307) return 'blue'
  if (c === 410 || c === 451) return 'red'
  return 'neutral'
}

function relativeTime(s) {
  if (!s) return '—'
  try {
    const diff = Date.now() - new Date(s).getTime()
    const mins = Math.floor(diff / 60000)
    if (mins < 1) return __( 'just now', 'statute-seo' )
    if (mins < 60) return sprintf( __( '%dm ago', 'statute-seo' ), mins )
    const hrs = Math.floor(mins / 60)
    if (hrs < 24) return sprintf( __( '%dh ago', 'statute-seo' ), hrs )
    const days = Math.floor(hrs / 24)
    return sprintf( __( '%dd ago', 'statute-seo' ), days )
  } catch {
    return s
  }
}

function formatDate(s) {
  if (!s) return '—'
  try {
    return new Date(s).toLocaleString()
  } catch {
    return s
  }
}

// ---------------------------------------------------------------------------
// Init
// ---------------------------------------------------------------------------
onMounted(fetchRedirects)
</script>

<style scoped>
/* ===== Per-row action buttons in the redirections table ===== */
.redir-actions-cell { padding-right: 14px !important; }

.redir-row-actions {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  justify-content: flex-end;
}

.redir-icon-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  padding: 0;
  border: 1px solid transparent;
  border-radius: var(--radius);
  background: transparent;
  color: var(--ink-2);
  cursor: pointer;
  transition: background 0.12s, border-color 0.12s, color 0.12s;
}

.redir-icon-btn--text {
  width: auto;
  padding: 0 8px;
  font-size: 12px;
}

.redir-icon-btn:hover {
  background: var(--surface-2);
  border-color: var(--line);
  color: var(--ink);
}

.redir-icon-btn:focus-visible {
  outline: 2px solid var(--gold);
  outline-offset: 2px;
}

.redir-icon-btn--danger:hover {
  background: var(--red-soft);
  border-color: transparent;
  color: var(--red);
}

/* ===== Import / Export panel ===== */
.redir-ie {
  padding: 0;
  margin-bottom: 24px;
}

.redir-ie__head {
  align-items: flex-start;
  padding: 18px 22px;
  border-bottom: 1px solid var(--line);
  margin-bottom: 0;
}

.redir-ie__head-actions {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.redir-ie__lead {
  margin: 4px 0 0;
  font-size: 12.5px;
}

.redir-ie__body {
  padding: 18px 22px 4px;
}

.redir-ie__foot {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  border-top: 1px solid var(--line);
  padding: 16px 22px;
}

.btn__spinner { margin-right: 6px; }

.chip-row {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
}

.chip-row--center { justify-content: center; }

.dropzone {
  border: 2px dashed var(--line);
  border-radius: var(--radius-lg);
  padding: 28px 22px;
  text-align: center;
  cursor: pointer;
  transition: border-color 0.15s ease, background 0.15s ease;
}

.dropzone:hover,
.dropzone--active {
  border-color: var(--accent);
  background: var(--surface-2);
}

.dropzone--has-file {
  border-style: solid;
  cursor: default;
  text-align: left;
  padding: 18px 20px;
}

.dropzone__input { display: none; }

.dropzone__primary {
  font-weight: 600;
  margin-top: 8px;
}

.dropzone__secondary {
  margin-top: 4px;
  font-size: 13px;
}

.dropzone__file {
  text-align: left;
  margin-bottom: 12px;
  padding-bottom: 10px;
  border-bottom: 1px dashed var(--line);
}

.dropzone__file-name {
  font-weight: 600;
  font-size: 13.5px;
  word-break: break-all;
}

.dropzone__file-meta {
  margin-top: 2px;
  font-size: 12.5px;
}

/* Preview list — code · source → target rows */
.redir-preview-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.redir-preview-list__item {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: nowrap;
  font-size: 12.5px;
  line-height: 1.4;
  min-width: 0;
}

.redir-preview-list__source,
.redir-preview-list__target {
  color: var(--ink);
  flex: 0 1 auto;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.redir-preview-list__item > svg {
  flex-shrink: 0;
  color: var(--ink-3);
}

.redir-preview-list__item > .pill {
  flex-shrink: 0;
}

.redir-preview-list__more {
  font-size: 12px;
  padding-top: 4px;
  font-style: italic;
}

.error-banner {
  margin-top: 12px;
  background: var(--red-soft);
  color: var(--red);
  border-radius: var(--radius);
  padding: 10px 12px;
  font-size: 13px;
}

/* ===== Import success banner (page-level) ===== */
.redir-success {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  margin-bottom: 24px;
  padding: 14px 16px;
  background: var(--green-soft);
  border: 1px solid var(--green);
  border-left-width: 4px;
  border-radius: var(--radius);
  color: var(--ink);
}

.redir-success--warn {
  background: var(--gold-soft);
  border-color: var(--gold);
}

.redir-success__icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background: var(--green);
  color: var(--accent-ink);
  flex-shrink: 0;
  margin-top: 1px;
}

.redir-success--warn .redir-success__icon {
  background: var(--gold);
}

.redir-success__body {
  flex: 1;
  min-width: 0;
}

.redir-success__title {
  font-weight: 600;
  font-size: 13.5px;
  margin-bottom: 6px;
}

.redir-success__chips {
  margin: 0;
}

.redir-success__errors {
  list-style: disc;
  margin: 10px 0 0;
  padding-left: 22px;
  font-size: 12.5px;
}

.redir-success__dismiss {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 26px;
  height: 26px;
  padding: 0;
  background: transparent;
  border: 0;
  border-radius: var(--radius);
  color: var(--ink-2);
  cursor: pointer;
  flex-shrink: 0;
  transition: background 0.12s;
}

.redir-success__dismiss:hover {
  background: rgba(0, 33, 71, 0.08);
}

/* ===== Import confirm modal ===== */
.redir-confirm__head { margin-bottom: 14px; }
.redir-confirm__title { margin: 0 0 6px; }
.redir-confirm__lead { margin: 0; font-size: 13.5px; }

.redir-confirm__preview {
  padding: 12px 14px;
  background: var(--surface-2);
  border: 1px solid var(--line);
  border-radius: var(--radius);
  margin-bottom: 18px;
  max-height: 240px;
  overflow-y: auto;
}

.redir-confirm__foot {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

/* ===== Add/Edit redirect modal ===== */
.redir-form { display: flex; flex-direction: column; }

.redir-form__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
  padding: 22px 28px 18px;
  border-bottom: 1px solid var(--line);
}

.redir-form__title {
  font-family: var(--serif);
  font-size: 22px;
  font-weight: 500;
  color: var(--ink);
  margin-top: 4px;
  line-height: 1.2;
}

.redir-form__close {
  padding: 5px 7px;
}

.redir-form__body {
  padding: 22px 28px;
  display: flex;
  flex-direction: column;
  gap: 18px;
}

.redir-form__foot {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  padding: 16px 28px 22px;
  border-top: 1px solid var(--line);
}

.redir-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.redir-field--row {
  flex-direction: row;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 12px 16px;
  background: var(--surface-2);
  border: 1px solid var(--line);
  border-radius: var(--radius);
}

.redir-field--row .redir-field__hint {
  margin-top: 2px;
}

.redir-field__label {
  display: block;
  font-size: 11.5px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: var(--ink-2);
}

.redir-field__hint {
  margin: 0;
  font-size: 12px;
  line-height: 1.45;
  color: var(--ink-3);
}

.redir-field__error {
  margin: 0;
  font-size: 12.5px;
  font-weight: 500;
  color: var(--red);
}

/* Input with slash prefix */
.redir-prefix-input {
  display: flex;
  align-items: stretch;
  border: 1px solid var(--line);
  border-radius: var(--radius);
  background: var(--surface);
  transition: border-color 0.15s, box-shadow 0.15s;
  overflow: hidden;
}

.redir-prefix-input:focus-within {
  border-color: var(--gold);
  box-shadow: 0 0 0 3px var(--gold-soft);
}

.redir-prefix-input.is-error {
  border-color: var(--red);
}

.redir-prefix-input.is-error:focus-within {
  box-shadow: 0 0 0 3px var(--red-soft);
}

.redir-prefix-input__prefix {
  display: inline-flex;
  align-items: center;
  padding: 0 12px;
  background: var(--surface-2);
  color: var(--ink-3);
  border-right: 1px solid var(--line);
  font-size: 14px;
  font-weight: 500;
}

.redir-prefix-input__input {
  flex: 1;
  min-width: 0;
  padding: 9px 12px;
  border: 0;
  outline: 0;
  background: transparent;
  font-size: 13.5px;
  color: var(--ink);
}

.redir-input-error {
  border-color: var(--red);
}

.redir-input-error:focus {
  border-color: var(--red);
  box-shadow: 0 0 0 3px var(--red-soft);
}

/* Redirect-type chip selector */
.redir-code-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(94px, 1fr));
  gap: 8px;
}

.redir-code-chip {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: 10px 6px;
  border: 1px solid var(--line);
  border-radius: var(--radius);
  background: var(--surface);
  color: var(--ink);
  cursor: pointer;
  transition: border-color 0.15s, background 0.15s, transform 0.1s;
}

.redir-code-chip:hover {
  background: var(--surface-2);
  border-color: var(--line-2);
}

.redir-code-chip:focus-visible {
  outline: 2px solid var(--gold);
  outline-offset: 2px;
}

.redir-code-chip__code {
  font-size: 16px;
  font-weight: 700;
  color: var(--ink);
  letter-spacing: -0.01em;
}

.redir-code-chip__label {
  font-size: 10.5px;
  color: var(--ink-3);
  text-transform: uppercase;
  letter-spacing: 0.06em;
  text-align: center;
}

.redir-code-chip.is-selected {
  background: var(--accent-soft);
  border-color: var(--accent);
  box-shadow: inset 0 0 0 1px var(--accent);
}

.redir-code-chip.is-selected .redir-code-chip__code { color: var(--accent); }
.redir-code-chip.is-selected .redir-code-chip__label { color: var(--ink-2); }

.redir-code-chip--green.is-selected {
  background: var(--green-soft);
  border-color: var(--green);
  box-shadow: inset 0 0 0 1px var(--green);
}
.redir-code-chip--green.is-selected .redir-code-chip__code { color: var(--green); }

.redir-code-chip--blue.is-selected {
  background: var(--blue-soft);
  border-color: var(--blue);
  box-shadow: inset 0 0 0 1px var(--blue);
}
.redir-code-chip--blue.is-selected .redir-code-chip__code { color: var(--blue); }

.redir-code-chip--red.is-selected {
  background: var(--red-soft);
  border-color: var(--red);
  box-shadow: inset 0 0 0 1px var(--red);
}
.redir-code-chip--red.is-selected .redir-code-chip__code { color: var(--red); }

/* Advanced disclosure */
.redir-advanced {
  border-top: 1px dashed var(--line);
  padding-top: 6px;
  margin-top: -6px;
}

.redir-advanced__summary {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 0;
  font-size: 12.5px;
  font-weight: 500;
  color: var(--ink-2);
  cursor: pointer;
  user-select: none;
  list-style: none;
}

.redir-advanced__summary::-webkit-details-marker { display: none; }
.redir-advanced__summary::marker { content: ''; }

.redir-advanced__summary > :first-child {
  transition: transform 0.15s ease;
}

.redir-advanced[open] .redir-advanced__summary > :first-child {
  transform: rotate(90deg);
}

.redir-advanced__body {
  padding-top: 12px;
}

/* Live preview */
.redir-preview {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  padding: 10px 14px;
  border: 1px dashed var(--line);
  border-radius: var(--radius);
  background: var(--surface-2);
  font-size: 12.5px;
}

.redir-preview__url {
  color: var(--ink);
  word-break: break-all;
}

.redir-preview__url.dim {
  color: var(--ink-3);
}

/* Target-URL field collapse animation */
.redir-collapse-enter-active,
.redir-collapse-leave-active {
  transition: max-height 0.25s ease, opacity 0.2s ease, margin-top 0.2s ease;
  overflow: hidden;
}

.redir-collapse-enter-from,
.redir-collapse-leave-to {
  max-height: 0;
  opacity: 0;
  margin-top: -18px;
}

.redir-collapse-enter-to,
.redir-collapse-leave-from {
  max-height: 200px;
  opacity: 1;
  margin-top: 0;
}
</style>
