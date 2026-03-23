<template>
  <div class="scheduled-actions">
    <a-card>
      <template #title>
        <span>Scheduled Actions</span>
      </template>
      <p class="placeholder-text">Action Scheduler jobs and queue status will appear here.</p>
    </a-card>
  </div>
</template>

<script setup>
</script>

<style scoped>
.scheduled-actions {
  padding: 0;
}
.placeholder-text {
  color: rgba(0, 0, 0, 0.45);
  margin: 0;
}
</style>
