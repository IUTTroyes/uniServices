<script setup lang="ts">
import { computed } from 'vue';
import Tag from 'primevue/tag';
import { DepartementBadge, EmptyState } from '@components';
import type { DocumentType } from '@types';
import { getFileIcon, getFileIconColor, getFileIconFond, formatFileSize } from '../../service/utils/fileUtils';

interface DocumentRecent {
  id: number;
  title: string;
  type: DocumentType;
  size: number;
  category: string | null;
  departement: { libelle: string; couleur: string | null } | null;
  createdAt: string | null;
  nouveau: boolean;
  favori: boolean;
}

const props = defineProps<{ data?: { items?: DocumentRecent[] } }>();
const items = computed(() => props.data?.items ?? []);

const jour = (date: string | null) => (date ? new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short' }).format(new Date(date)) : '');
</script>

<template>
  <EmptyState v-if="items.length === 0" compact icon="pi pi-folder-open" title="Aucun document récent" />

  <div v-else class="space-y-2">
    <ul class="list-none m-0 p-0 space-y-2">
      <li v-for="item in items" :key="item.id">
        <!-- La ligne entière ouvre la fiche du document. -->
        <router-link
          :to="{ path: '/documents', query: { document: item.id } }"
          class="flex items-center gap-3 p-2 rounded-xl border border-surface-200 dark:border-surface-700 hover:bg-surface-50 dark:hover:bg-surface-800"
        >
          <span :class="['w-10 h-10 shrink-0 rounded-lg flex items-center justify-center', getFileIconFond(item.type), getFileIconColor(item.type)]">
            <i :class="[getFileIcon(item.type), '!text-xl']" aria-hidden="true" />
          </span>
          <span class="flex-1 min-w-0">
            <span class="flex items-center gap-2">
              <span class="text-sm font-semibold truncate">{{ item.title }}</span>
              <Tag v-if="item.nouveau" value="Nouveau" severity="info" />
              <i v-if="item.favori" class="pi pi-star-fill text-yellow-500 text-xs" role="img" aria-label="Favori" />
            </span>
            <span class="block text-xs text-muted-color truncate">
              {{ [item.category ?? 'Sans catégorie', formatFileSize(item.size), jour(item.createdAt)].filter(Boolean).join(' • ') }}
            </span>
          </span>
          <DepartementBadge v-if="item.departement" :departement="item.departement" />
        </router-link>
      </li>
    </ul>
    <router-link to="/documents" class="block text-right text-xs font-semibold text-primary">Tous les documents →</router-link>
  </div>
</template>
