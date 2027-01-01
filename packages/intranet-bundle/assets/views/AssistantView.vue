<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import Button from 'primevue/button';
import Textarea from 'primevue/textarea';
import { Card, EmptyState, ErrorState, HeaderComponent, SimpleSkeleton } from '@components';
import { useAnneeUnivStore } from '@stores';
import { messageErreur } from '@helpers/apiCall';
import { envoyerMessageAssistantService, getAssistantService } from '@/service/assistantService.js';

// Limites du serveur (AssistantController).
const LONGUEUR_MAX = 4000;
const MESSAGES_MAX = 20;
const EXEMPLES = [
  'Quels enseignements s’écartent de la maquette ce semestre ?',
  'Où en sont les stages de mon département ?',
];

const anneeUnivStore = useAnneeUnivStore();
const etat = ref(null);
const isLoading = ref(true);
const hasError = ref(false);
const messages = ref([]);
const question = ref('');
const enAttente = ref(false);
const erreurEnvoi = ref('');
const fil = ref(null);
// Une réponse demandée avant un effacement ne doit pas rejoindre la nouvelle conversation.
let conversation = 0;

const peutEnvoyer = computed(() => question.value.trim() !== '' && !enAttente.value);

const charger = async () => {
  isLoading.value = true;
  hasError.value = false;
  try {
    etat.value = await getAssistantService();
  } catch {
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
};

const effacer = () => {
  conversation += 1;
  messages.value = [];
  erreurEnvoi.value = '';
  enAttente.value = false;
};

const defiler = async () => {
  await nextTick();
  if (fil.value) fil.value.scrollTop = fil.value.scrollHeight;
};

const envoyer = async () => {
  if (!peutEnvoyer.value) return;
  const courante = conversation;
  const texte = question.value.trim();
  messages.value.push({ role: 'user', content: texte });
  question.value = '';
  erreurEnvoi.value = '';
  enAttente.value = true;
  defiler();

  try {
    const recents = messages.value.slice(-MESSAGES_MAX);
    // Certains modèles refusent un historique qui commence par une réponse.
    const historique = recents.slice(recents.findIndex(({ role }) => role === 'user'))
      .map(({ role, content }) => ({ role, content: content.slice(0, LONGUEUR_MAX) }));
    const { reponse, sources } = await envoyerMessageAssistantService(historique);
    if (courante !== conversation) return;
    messages.value.push({ role: 'assistant', content: reponse, sources: sources.filter(({ statut }) => statut === 'ok') });
  } catch (error) {
    if (courante !== conversation) return;
    // La question revient dans le champ : elle peut être renvoyée sans être retapée.
    messages.value.pop();
    question.value = texte;
    erreurEnvoi.value = messageErreur(error, 'L’assistant n’a pas pu répondre. Réessayez.');
  } finally {
    if (courante === conversation) {
      enAttente.value = false;
      defiler();
    }
  }
};

const envoyerAvecEntree = (event) => {
  if (event.shiftKey || event.isComposing) return;
  event.preventDefault();
  envoyer();
};

const detailSource = ({ libelle, contexte }) => [
  libelle, contexte?.departement, contexte?.ressource, contexte?.anneeUniversitaire,
].filter(Boolean).join(' · ');

// Les réponses précédentes portent sur l'ancienne année.
watch(() => anneeUnivStore.selectedAnneeUniv?.id, effacer);
onMounted(charger);
</script>

<template>
  <div class="flex flex-col gap-6">
    <HeaderComponent icon="pi pi-comments" titre="Assistant" description="Interrogez le prévisionnel et les stages que vous suivez." :show-back="false">
      <template #actions>
        <Button v-if="messages.length" label="Nouvelle conversation" icon="pi pi-plus" severity="secondary" outlined @click="effacer" />
      </template>
    </HeaderComponent>

    <SimpleSkeleton v-if="isLoading" />
    <ErrorState v-else-if="hasError" message="Impossible de joindre l’assistant." />
    <EmptyState v-else-if="!etat?.actif" title="Assistant non activé" description="Aucun modèle local n’est configuré sur cette installation." icon="pi pi-comments" />

    <Card v-else>
      <div ref="fil" class="flex flex-col gap-4 max-h-[60vh] overflow-y-auto" role="log" aria-live="polite" aria-label="Conversation">
        <EmptyState v-if="!messages.length" compact title="Posez une question" description="L’assistant consulte les données, il ne les modifie pas." icon="pi pi-comments" color="blue">
          <template #action>
            <div class="flex flex-wrap justify-center gap-2">
              <Button v-for="exemple in EXEMPLES" :key="exemple" :label="exemple" size="small" severity="secondary" outlined @click="question = exemple" />
            </div>
          </template>
        </EmptyState>

        <div v-for="(message, index) in messages" :key="index" class="flex" :class="message.role === 'user' ? 'justify-end' : 'justify-start'">
          <div class="max-w-full md:max-w-[80%] rounded-xl px-4 py-3" :class="message.role === 'user' ? 'bg-primary-100 dark:bg-primary-900' : 'bg-surface-100 dark:bg-surface-800'">
            <span class="sr-only">{{ message.role === 'user' ? 'Vous' : 'Assistant' }}</span>
            <p class="m-0! whitespace-pre-wrap break-words">{{ message.content }}</p>
            <div v-if="message.sources?.length" class="mt-3 text-sm text-muted-color">
              <p class="m-0! font-medium">Données consultées</p>
              <ul class="m-0 pl-5 list-disc">
                <li v-for="(source, rang) in message.sources" :key="rang">{{ detailSource(source) }}</li>
              </ul>
            </div>
          </div>
        </div>

        <div v-if="enAttente" role="status">
          <span class="sr-only">L’assistant prépare sa réponse</span>
          <SimpleSkeleton />
        </div>
      </div>

      <p v-if="erreurEnvoi" role="alert" class="mt-4 mb-0 text-sm text-red-600 dark:text-red-400">{{ erreurEnvoi }}</p>

      <form class="mt-4 flex flex-col sm:flex-row sm:items-end gap-2" @submit.prevent="envoyer">
        <div class="flex-1 flex flex-col gap-1">
          <label for="assistant-question" class="text-sm font-medium">Votre question</label>
          <Textarea id="assistant-question" v-model="question" auto-resize :rows="2" :maxlength="LONGUEUR_MAX" :disabled="enAttente" aria-describedby="assistant-aide" @keydown.enter="envoyerAvecEntree" />
        </div>
        <Button type="submit" label="Envoyer" icon="pi pi-send" :disabled="!peutEnvoyer" />
      </form>
      <p id="assistant-aide" class="mt-2 mb-0 text-sm text-muted-color">
        Entrée pour envoyer, Maj + Entrée pour aller à la ligne. Une réponse peut être inexacte : vérifiez les chiffres à l’écran avant une décision.
      </p>
    </Card>
  </div>
</template>
