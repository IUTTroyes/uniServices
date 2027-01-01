<script setup>
import { computed } from 'vue';

const props = defineProps({
  /** Département (`libelle` ou `sigle`, `couleur`) ; `null` affiche le libellé de repli. */
  departement: { type: Object, default: null },
  /** Libellé quand aucun département n'est fourni. */
  emptyLabel: { type: String, default: 'Tout l’établissement' },
});

const libelle = computed(() => props.departement?.libelle || props.departement?.sigle || props.emptyLabel);

// La couleur est enregistrée avec ou sans « # ».
const couleur = computed(() => {
  const valeur = props.departement?.couleur?.trim();
  if (!valeur) return props.departement ? '#3b82f6' : '#64748b';
  return /^[0-9a-f]{3,8}$/i.test(valeur) ? `#${valeur}` : valeur;
});
</script>

<template>
  <!-- Le texte garde la couleur du thème pour rester lisible quelle que soit la couleur du département. -->
  <span
    class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-semibold"
    :style="{ borderColor: couleur }"
  >
    <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: couleur }" aria-hidden="true" />
    {{ libelle }}
  </span>
</template>
