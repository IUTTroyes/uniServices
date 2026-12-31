<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { ActionButtonVertical, Card, EmptyState, ErrorState, HeaderComponent, Kpi, ListSkeleton, ValidatedInput } from '@components';
import { analyserCommentairesService, deciderCommentaireService, getModerationService } from '@/service/questionnaire_service';
import { formatDate } from '@/utils/date';

const uuid = useRoute().params.id as string;
const etat = ref<any | null>(null);
const textes = ref<Record<string, string>>({});
const tous = ref(false);
const isLoading = ref(true);
const hasError = ref(false);
const analyse = ref(false);
const enCours = ref(false);

const cas = computed<any[]>(() => etat.value?.cas ?? []);

const CATEGORIES: Record<string, string> = {
  nominatif: 'Propos nominatifs',
  diffamation: 'Diffamation possible',
  injure: 'Injure ou propos dégradants',
  discrimination: 'Discrimination',
  menace_detresse: 'Menace ou détresse',
  manuel: 'Décision manuelle',
  autre: 'Autre',
};
const DECISIONS: Record<string, { libelle: string; severite: string }> = {
  a_traiter: { libelle: 'À traiter', severite: 'warn' },
  conserve: { libelle: 'Conservé', severite: 'success' },
  masque: { libelle: 'Masqué', severite: 'info' },
  retire: { libelle: 'Retiré', severite: 'danger' },
};

async function charger() {
  try {
    appliquer(await getModerationService(uuid, tous.value));
    hasError.value = false;
  } catch (e) {
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
}

function appliquer(reponse: any) {
  etat.value = reponse;
  for (const c of reponse.cas ?? []) {
    textes.value[c.id] ??= c.statut === 'masque' ? c.affiche : c.proposition;
  }
}

/** Lots successifs : l'avancement s'affiche et un échec ne perd pas les lots déjà analysés. */
async function analyser() {
  analyse.value = true;
  try {
    let restants = Infinity;
    while (restants > 0) {
      const reponse = await analyserCommentairesService(uuid);
      if (reponse.restants >= restants) break;
      restants = reponse.restants;
      etat.value = { ...etat.value, ...reponse, cas: etat.value?.cas };
    }
  } catch (e) {
    // apiCall a affiché l'erreur.
  } finally {
    analyse.value = false;
    await charger();
  }
}

async function decider(c: any, decision: string) {
  enCours.value = true;
  try {
    await deciderCommentaireService(uuid, c.id, decision, textes.value[c.id]);
    await charger();
  } catch (e) {
    // apiCall a affiché l'erreur.
  } finally {
    enCours.value = false;
  }
}

function basculer() {
  tous.value = !tous.value;
  charger();
}

onMounted(charger);
</script>

<template>
  <div class="space-y-6">
    <HeaderComponent
      titre="Modération des commentaires"
      description="L'analyse propose, vous décidez. Aucune information sur les auteurs n'est affichée."
      icon="pi pi-shield"
      color="green"
      :back-url="{ name: 'questionnaire_analytics', params: { id: uuid } }"
    >
      <template v-if="etat?.peutModerer" #actions>
        <div class="flex items-center gap-2">
          <ActionButtonVertical
            v-if="etat.configuree"
            icon="pi pi-sparkles"
            :label="analyse ? 'Analyse…' : 'Analyser'"
            severity="primary"
            :disabled="analyse || !etat.restants"
            @click="analyser"
          />
          <ActionButtonVertical
            icon="pi pi-list"
            :label="tous ? 'Signalements seuls' : 'Tout relire'"
            severity="secondary"
            @click="basculer"
          />
        </div>
      </template>
    </HeaderComponent>

    <ErrorState v-if="hasError" />
    <ListSkeleton v-else-if="isLoading" />

    <template v-else-if="etat">
      <EmptyState v-if="!etat.peutModerer" icon="pi pi-lock" title="Modération indisponible" description="Elle revient au responsable qualité, après la clôture du questionnaire." />
      <template v-else>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <Kpi label="Commentaires" :value="etat.total" icon="pi pi-comments" color="blue" />
          <Kpi label="À analyser" :value="etat.restants" icon="pi pi-hourglass" :color="etat.restants ? 'amber' : 'emerald'" />
          <Kpi label="Signalements à traiter" :value="etat.aTraiter" icon="pi pi-flag" :color="etat.aTraiter ? 'red' : 'emerald'" />
        </div>

        <div v-if="!etat.configuree" class="q-callout q-callout-warning text-sm">
          Aucun service d'analyse n'est configuré sur cette installation : vous pouvez relire et masquer les commentaires à la main.
        </div>

        <EmptyState
          v-if="cas.length === 0"
          icon="pi pi-check-circle"
          color="emerald"
          :title="etat.restants && etat.configuree ? 'Analyse à lancer' : 'Aucun signalement'"
          description="L'analyse peut manquer des propos : une relecture reste utile."
        />

        <Card
          v-for="c in cas"
          :key="c.id"
          tag="article"
          :title="c.section"
          :subtitle="c.question"
          icon="pi pi-comment"
          :color="c.statut === 'a_traiter' ? 'amber' : 'blue'"
        >
          <template #header-actions>
            <Tag v-if="c.categorie" :value="CATEGORIES[c.categorie] ?? c.categorie" severity="secondary" />
            <Tag v-if="c.statut" :value="DECISIONS[c.statut].libelle" :severity="DECISIONS[c.statut].severite" />
          </template>

          <div class="space-y-3">
            <div class="q-callout q-callout-info text-sm">
              <p class="whitespace-pre-line">{{ c.original }}</p>
            </div>
            <p v-if="c.motif" class="text-sm text-gray-600 dark:text-gray-400">
              <i class="pi pi-sparkles mr-1" aria-hidden="true"></i>{{ c.motif }}
            </p>
            <ValidatedInput v-model="textes[c.id]" :name="`texte-${c.id}`" type="textarea" label="Version masquée (modifiable)" compact />
            <p v-if="c.decideLe" class="text-sm text-gray-500 dark:text-gray-400">Décidé par {{ c.decidePar }} le {{ formatDate(c.decideLe) }}</p>
            <div class="q-actions">
              <Button v-if="c.statut && c.statut !== 'a_traiter'" label="Annuler la décision" icon="pi pi-undo" size="small" severity="secondary" text :disabled="enCours" @click="decider(c, 'a_traiter')" />
              <Button label="Retirer" icon="pi pi-eye-slash" size="small" severity="danger" text :disabled="enCours" @click="decider(c, 'retire')" />
              <Button label="Conserver tel quel" icon="pi pi-check" size="small" severity="secondary" outlined :disabled="enCours" @click="decider(c, 'conserve')" />
              <Button label="Publier la version masquée" icon="pi pi-eraser" size="small" :disabled="enCours || !textes[c.id]?.trim() || textes[c.id] === c.original" @click="decider(c, 'masque')" />
            </div>
          </div>
        </Card>
      </template>
    </template>
  </div>
</template>
