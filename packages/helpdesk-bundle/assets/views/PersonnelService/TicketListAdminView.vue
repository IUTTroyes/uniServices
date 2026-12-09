<script setup>
import { ref, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import ButtonEdit from '@components/components/Buttons/ButtonEdit.vue'
import ButtonDelete from '@components/components/Buttons/ButtonDelete.vue'
import EmptyState from '@components/components/EmptyState.vue'
import ErrorState from '@components/components/ErrorState.vue'
import {getTicketsService,deleteTicketService} from '@requests';
import {getStatutsClasses,getPriorityClasses,priorities,updatePriority} from "@/utils";


const router = useRouter();
const isLoading = ref(true);
const hasError = ref(false);
const skeletonItems = ref(new Array(5));
const ticketsList = ref([]);

const modifierTicket = (ticket) => {
  router.push({ name: 'TicketView', params: { id: ticket.id } });
};

const supprimerTicket = async (id) => {
  try {
    // Les messages du ticket sont supprimés avec lui (cascade côté serveur).
    await deleteTicketService(id);
    ticketsList.value = ticketsList.value.filter(t => t.id !== id);
  }
  catch (error) {
    console.error("Erreur lors de la suppression du ticket :", error);
  }
}

const getTickets = async () => {
  try {
    isLoading.value = true;
    hasError.value = false;
    const response = await getTicketsService();
    if (response && response['member']) {
      ticketsList.value = response['member'];
    } else if (Array.isArray(response)) {
      ticketsList.value = response;
    } else {
      ticketsList.value = [];
    }
  } catch (error) {
    console.error('Impossible de charger les tickets:', error);
    ticketsList.value = [];
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
};

onMounted(() => {
  getTickets();
});
</script>

<template>
  <div class="card">
    <div>
      <Toolbar style="border:none">
        <template #end>
          <IconField>
            <InputIcon>
              <i class="pi pi-search" />
            </InputIcon>
            <InputText placeholder="Search" />
          </IconField>
        </template>
      </Toolbar>
    </div>

    <ErrorState v-if="hasError" compact />
    <DataTable v-else :value="isLoading ? skeletonItems : ticketsList" paginator :rows="10"
               :rowsPerPageOptions="[10, 50, 100]" stripedRows showGridlines
               tableStyle="min-width: 50rem">
      <template #empty><EmptyState compact icon="pi pi-ticket" title="Aucun ticket trouvé." /></template>

      <Column field="statut" header="Statut" sortable style="width: 15%">
        <template #body="slotProps">
          <Skeleton v-if="isLoading" width="80%" height="1.5rem" />
          <template v-else>
            <div
                class="inline-flex items-center px-3 py-1 rounded-lg border text-xs font-bold uppercase tracking-wider"
                :class="getStatutsClasses(slotProps.data.statut)"
            >
              {{ slotProps.data.statut }}
            </div>
          </template>
        </template>
      </Column>

      <Column field="auteur" header="Nom" sortable style="width: 20%">
        <template #body="slotProps">
          <Skeleton v-if="isLoading" width="60%" />
          <span v-else>
            {{ slotProps.data.auteur.display || 'Auteur inconnu' }}
          </span>
        </template>
      </Column>

      <Column field="helpdeskCategorie" header="Catégorie" sortable style="width: 20%">
        <template #body="slotProps">
          <Skeleton v-if="isLoading" width="80%" />
          <span v-else>
            {{ slotProps.data.helpdeskCategorie?.libelle || slotProps.data.category }}
          </span>
        </template>
      </Column>

      <Column field="sujet" header="Sujet" sortable style="width: 25%">
        <template #body="slotProps">
          <Skeleton v-if="isLoading" width="90%" />
          <span v-else>
            {{ slotProps.data.sujet || slotProps.data.subject }}
          </span>
        </template>
      </Column>

      <Column field="priority" header="Priorité" sortable style="width: 15%">
        <template #body="slotProps">
          <Skeleton v-if="isLoading" width="100%" height="1.5rem" />
          <template v-else>
            <!-- Exception ValidatedInput : édition en ligne dans une cellule du tableau. -->
            <Select
                v-model="slotProps.data.priority"
                :options="priorities"
                optionLabel="label"
                optionValue="value"
                placeholder="Ajouter une priorité"
                class="w-full md:w-56 font-bold"
                @change="updatePriority(slotProps.data.id, slotProps.data.priority)"
            >
              <template #value="valueProps">
                <div v-if="valueProps.value" class="flex items-center gap-2">
                  <i :class="getPriorityClasses(valueProps.value)"></i>
                  <span>
        {{ priorities.find(p => p.value === valueProps.value)?.label }}
      </span>
                </div>
                <span v-else>
      {{ valueProps.placeholder }}
    </span>
              </template>

              <template #option="optionProps">
                <div class="flex items-center gap-2">
                  <i :class="getPriorityClasses(optionProps.option.value)"></i>
                  <span>{{ optionProps.option.label }}</span>
                </div>
              </template>
            </Select>
          </template>
        </template>
      </Column>

      <Column header="Actions" style="width: 10%">
        <template #body="slotProps">
          <div v-if="isLoading" class="flex gap-2">
            <Skeleton shape="circle" size="2rem" />
            <Skeleton shape="circle" size="2rem" />
          </div>
          <div v-else class="flex gap-2">
            <ButtonEdit tooltip="Modifier" @click="modifierTicket(slotProps.data)"/>
            <ButtonDelete tooltip="Supprimer" @confirm-delete="supprimerTicket(slotProps.data.id)"/>
          </div>
        </template>
      </Column>

      <Column header="Assigner un personnel" style="width: 10%">
        <template #body="">
          <!-- Exception ValidatedInput : édition en ligne dans une cellule du tableau. -->
          <Select placeholder="Selectionnez un personnel"></Select>
        </template>
      </Column>
    </DataTable>
  </div>
</template>