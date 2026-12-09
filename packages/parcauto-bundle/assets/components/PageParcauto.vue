<script setup>
import ContenuParcauto from './ContenuParcauto.vue';
import { onMounted, ref } from 'vue';
import { ErrorState, HeaderComponent, ListSkeleton } from '@components';
import { getParcService } from '../service/parcautoService';

defineProps({ titre: String, icon: String });
const parc = ref(null);
const hasError = ref(false);
const chargement = ref(false);

async function charger() {
  chargement.value = true;
  hasError.value = false;
  try {
    parc.value = await getParcService();
  } catch (e) {
    console.error('Erreur lors du chargement du parc :', e);
    hasError.value = true;
  } finally {
    chargement.value = false;
  }
}

onMounted(charger);
</script>

<template>
  <HeaderComponent :titre="titre" :icon="icon" color="blue" description="Gestion du parc automobile" />
  <ErrorState v-if="hasError" />
  <ListSkeleton v-else-if="!parc && chargement" />
  <ContenuParcauto v-if="parc">
    <slot :parc="parc" :actualiser="charger" />
  </ContenuParcauto>
</template>
