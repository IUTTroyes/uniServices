<script setup>
import { onMounted, ref } from 'vue';
import Message from 'primevue/message';
import { getResponsablesSansRoleService } from '@/service/stage_periode';

const anomalies = ref([]);
const hasError = ref(false);

onMounted(async () => {
  try {
    anomalies.value = await getResponsablesSansRoleService();
  } catch (e) {
    hasError.value = true;
  }
});
</script>

<template>
  <Message v-if="hasError" severity="error" :closable="false">
    Le contrôle des droits des responsables de période n'a pas pu être effectué.
  </Message>
  <Message v-else-if="anomalies.length" severity="warn" :closable="false">
    <p class="font-semibold">
      Responsables de période sans le rôle « Responsable des stages » ({{ anomalies.length }})
    </p>
    <p class="text-sm">
      Ces personnes reçoivent les notifications mais ne peuvent pas gérer la période. Attribuez-leur le rôle dans le
      département, ou retirez leur désignation.
    </p>
    <ul class="mt-2 list-disc pl-5 text-sm max-h-48 overflow-y-auto">
      <li v-for="a in anomalies" :key="`${a.periodeId}-${a.personne}`">
        {{ a.personne }} ({{ a.fonction }}) : {{ a.periode }}<template v-if="a.departement">, {{ a.departement }}</template>
      </li>
    </ul>
  </Message>
</template>
