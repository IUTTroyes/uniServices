<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import Tag from 'primevue/tag';
import { Card, EmptyState, ErrorState, HeaderComponent, ListSkeleton } from '@components';
import { getPageTuteurService } from '@/service/tuteurs';
import { formatDate } from '@/utils/date';
import PagePublique from '@/components/Public/PagePublique.vue';
import ContactQualite from '@/components/Public/ContactQualite.vue';

/** Page publique d'un tuteur d'entreprise : une réponse par étudiant, tous départements confondus. */
const route = useRoute();
const jeton = route.params.jeton as string;

const isLoading = ref(true);
const hasError = ref(false);
const invalide = ref(false);
const page = ref<any>(null);

const demandes = computed(() => page.value?.demandes ?? []);
/** Un seul interlocuteur : en tête de page ; plusieurs (plusieurs départements) : sur chaque ligne. */
const contacts = computed(() => [...new Map(demandes.value.filter((d: any) => d.contact).map((d: any) => [d.contact.email, d.contact])).values()] as any[]);
const contactUnique = computed(() => (contacts.value.length === 1 ? contacts.value[0] : null));
const restantes = computed(() => demandes.value.filter((d: any) => d.statut === 'a_faire').length);

const STATUTS: Record<string, { value: string; severity: string }> = {
  a_faire: { value: 'À faire', severity: 'warn' },
  fait: { value: 'Réponse envoyée', severity: 'success' },
  ferme: { value: 'Fermé', severity: 'secondary' },
};

onMounted(async () => {
  try {
    page.value = await getPageTuteurService(jeton);
  } catch (error) {
    if ((error as any)?.response?.status === 404) invalide.value = true;
    else hasError.value = true;
  } finally {
    isLoading.value = false;
  }
});
</script>

<template>
  <PagePublique :contact="contactUnique" objet="Enquête aux tuteurs">
  <div class="py-8">
    <div class="max-w-2xl mx-auto px-4 space-y-6">
      <HeaderComponent :titre="page?.tuteur ? `Bonjour ${page.tuteur}` : 'Vos étudiants'" icon="pi pi-users" color="green" :show-back="false"
        description="Une réponse est demandée pour chacun de vos étudiants." />

      <ErrorState v-if="hasError" :show-navigation="false" />
      <ListSkeleton v-else-if="isLoading" />
      <EmptyState v-else-if="invalide" icon="pi pi-exclamation-triangle" color="amber" title="Lien non valable"
        description="Ce lien n'est plus valable. Utilisez celui du dernier e-mail reçu." />
      <EmptyState v-else-if="!demandes.length" icon="pi pi-inbox" title="Aucune demande en cours" />
      <Card v-else title="Vos étudiants" :subtitle="`${restantes} réponse(s) à donner`" icon="pi pi-list" color="green">
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
          <li v-for="d in demandes" :key="d.jeton" class="py-3 flex flex-wrap items-center justify-between gap-3">
            <div>
              <p class="font-semibold text-slate-900 dark:text-white">{{ d.etudiant }}</p>
              <p class="text-sm text-slate-600 dark:text-slate-400">
                {{ [d.departement, d.semestre, d.entreprise].filter(Boolean).join(' · ') }}
              </p>
              <p class="text-sm text-slate-500 dark:text-slate-400">
                {{ d.questionnaire }}<template v-if="d.dateCloture"> — jusqu'au {{ formatDate(d.dateCloture) }}</template>
              </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
              <ContactQualite v-if="!contactUnique && d.contact" :contact="d.contact" :objet="`${d.questionnaire} — ${d.etudiant}`" />
              <Tag :value="STATUTS[d.statut].value" :severity="STATUTS[d.statut].severity" />
              <router-link v-if="d.statut === 'a_faire'" :to="{ name: 'questionnaire_reponse_publique', params: { token: d.jeton }, query: { tuteur: jeton } }"
                class="text-sm font-semibold text-primary-600 dark:text-primary-400 hover:underline"
                :aria-label="`Répondre au sujet de ${d.etudiant}`">Répondre</router-link>
            </div>
          </li>
        </ul>
      </Card>
    </div>
  </div>
  </PagePublique>
</template>
