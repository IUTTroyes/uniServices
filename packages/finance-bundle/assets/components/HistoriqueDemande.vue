<script setup>
import { computed } from 'vue';
import { Card } from '@components';

/** Journal de la demande (le plus récent en tête) : qui a fait quoi, quand, avec quel commentaire. */
const props = defineProps({
    historique: { type: Array, default: () => [] },
});

const lignes = computed(() => [...props.historique].reverse());
const quand = (date) => new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
</script>

<template>
    <Card title="Historique" icon="pi pi-history" color="gray">
        <!-- Colonne latérale étroite : une ligne de texte plutôt qu'un EmptyState. -->
        <p v-if="!lignes.length" class="text-sm text-gray-500 dark:text-gray-400">Aucune action enregistrée.</p>
        <ol v-else class="flex flex-col divide-y divide-gray-100 dark:divide-gray-800">
            <li v-for="l in lignes" :key="l.id" class="py-2 first:pt-0 last:pb-0 text-sm">
                <div class="flex flex-wrap justify-between gap-x-3">
                    <span class="font-medium">{{ l.libelle }}</span>
                    <time :datetime="l.date" class="text-gray-500 dark:text-gray-400">{{ quand(l.date) }}</time>
                </div>
                <div class="text-gray-600 dark:text-gray-300">{{ l.auteurNom }}</div>
                <p v-if="l.commentaire" class="mt-1 whitespace-pre-line text-gray-600 dark:text-gray-400">{{ l.commentaire }}</p>
            </li>
        </ol>
    </Card>
</template>
