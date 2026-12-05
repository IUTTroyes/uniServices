<script setup>
import { onMounted, ref } from 'vue';
import { HeaderComponent, ListSkeleton } from '@components';
import Message from 'primevue/message';
import api from '@helpers/axios';
import OrganisationStructures from './OrganisationStructures.vue';
import OrganisationAcces from './OrganisationAcces.vue';

const loading = ref(true);
const error = ref('');
const data = ref(null);
const load = async () => {
  error.value = '';
  try { data.value = (await api.get('/api/organisation/administration')).data; }
  catch (e) { error.value = e.response?.data?.detail || 'Chargement impossible.'; }
  finally { loading.value = false; }
};
onMounted(load);
</script>

<template>
  <HeaderComponent titre="Structures et personnels" description="Départements, services et habilitations des personnels" icon="pi pi-sitemap" color="blue" />
  <ListSkeleton v-if="loading" />
  <Message v-if="error" severity="error">{{ error }}</Message>
  <template v-if="data">
    <OrganisationStructures :organisation="data" @saved="load" />
    <OrganisationAcces :organisation="data" />
  </template>
</template>