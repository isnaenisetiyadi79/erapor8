<script setup>
import Administrator from '@/views/dashboard/Administrator.vue';
import Guru from '@/views/dashboard/Guru.vue';
import Siswa from '@/views/dashboard/Siswa.vue';
definePage({
  meta: {
    action: 'read',
    subject: 'Web',
    title: 'Beranda',
  },
})
</script>

<template>
  <div>
    <template v-if="$can('read', 'Administrator') || $can('read', 'TataUsaha')">
      <Administrator />
    </template>
    <template v-if="$can('read', 'Guru')">
      <Guru />
    </template>
    <template v-if="$can('read', 'Siswa')">
      <Siswa />
    </template>
  </div>
</template>
