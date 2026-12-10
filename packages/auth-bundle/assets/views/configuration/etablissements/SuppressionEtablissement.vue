<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Message from 'primevue/message';
import { ListSkeleton, ErrorState, ValidatedInput, validationRules } from '@components';
import { getEtablissementSuppressionService, deleteEtablissementService } from '@requests';

/**
 * Suppression définitive d'un établissement désactivé : inventaire serveur, saisie du libellé exact,
 * puis DELETE. Au-delà du seuil, seule la commande console est proposée.
 */
const props = defineProps({ etablissement: { type: Object, required: true } });
const router = useRouter();

const dialogue = ref(false), chargement = ref(false), suppression = ref(false), hasError = ref(false);
const inventaire = ref(null), confirmation = ref(''), confirmationValide = ref(false);
const reglesConfirmation = computed(() => [
  validationRules.required,
  validationRules.match(inventaire.value?.libelle, 'Le libellé saisi ne correspond pas exactement.'),
]);
// Le contrôle exact est conservé en plus du résultat de validation, qui ne se recalcule qu'à la saisie.
const confirme = computed(() => confirmationValide.value && !!inventaire.value && confirmation.value === inventaire.value.libelle);
const depasse = computed(() => !!inventaire.value && inventaire.value.total > inventaire.value.seuil);

const ouvrir = async () => {
  dialogue.value = true; chargement.value = true; hasError.value = false; confirmation.value = ''; confirmationValide.value = false; inventaire.value = null;
  try { inventaire.value = await getEtablissementSuppressionService(props.etablissement.id); }
  catch (error) { console.error('Erreur lors du chargement de l’inventaire :', error); hasError.value = true; }
  finally { chargement.value = false; }
};

const supprimer = async () => {
  if (!confirme.value) return;
  suppression.value = true;
  try {
    await deleteEtablissementService(props.etablissement.id, confirmation.value);
    dialogue.value = false;
    await router.push('/auth/configuration/etablissements');
  } catch (error) { console.error('Erreur lors de la suppression de l’établissement :', error); }
  finally { suppression.value = false; }
};
</script>

<template>
  <section class="flex flex-col gap-3" data-test="zone-suppression">
    <h3 class="text-lg font-bold m-0 text-red-600 dark:text-red-400">Supprimer l’établissement</h3>
    <template v-if="etablissement.actif">
      <p class="m-0">Pour supprimer cet établissement, désactivez-le d’abord et enregistrez le statut. La désactivation coupe l’accès sans rien supprimer.</p>
    </template>
    <template v-else>
      <p class="m-0">La suppression efface définitivement l’établissement et toutes ses données : structures, formations, scolarités, notes, documents, véhicules et comptes rattachés uniquement à lui.</p>
      <!-- Exception ButtonDelete : suppression irréversible, confirmée par la saisie du libellé après l’inventaire des données supprimées. -->
      <div><Button label="Supprimer l’établissement" icon="pi pi-trash" severity="danger" outlined data-test="ouvrir-suppression" @click="ouvrir" /></div>
    </template>

    <Dialog v-model:visible="dialogue" modal :header="`Supprimer « ${etablissement.libelle} »`" :style="{ width: '44rem', maxWidth: '95vw' }">
      <div class="flex flex-col gap-4">
        <ListSkeleton v-if="chargement" />
        <ErrorState v-else-if="hasError" compact :show-navigation="false" message="Impossible de charger l’inventaire de suppression." />
        <template v-else-if="inventaire">
          <Message severity="warn" :closable="false" icon="pi pi-exclamation-triangle">
            Suppression irréversible. Vérifiez qu’une sauvegarde récente de la base existe avant de continuer.
          </Message>
          <DataTable :value="inventaire.supprimes" data-key="table" size="small" striped-rows scrollable scroll-height="18rem">
            <template #empty>Aucune donnée.</template>
            <Column field="libelle" header="Supprimé" />
            <Column field="nombre" header="Lignes" class="w-24 text-right" />
          </DataTable>
          <DataTable :value="inventaire.conserves" data-key="cle" size="small">
            <Column field="libelle" header="Conservé et détaché" />
            <Column field="nombre" header="Nombre" class="w-24 text-right" />
          </DataTable>
          <p class="m-0 text-sm">Sont toujours conservés : années universitaires, référentiels et modèles communs, configuration de l’installation. Les fichiers déposés sur le serveur ne sont pas effacés.</p>
          <p class="m-0 font-medium">Total : {{ inventaire.total }} ligne(s).</p>

          <Message v-if="depasse" severity="info" :closable="false" data-test="commande-console">
            Volume supérieur à {{ inventaire.seuil }} lignes : lancez la suppression sur le serveur avec <code>{{ inventaire.commande }}</code>
            (option <code>--dry-run</code> pour simuler).
          </Message>
          <Message v-else-if="inventaire.raison" severity="error" :closable="false">{{ inventaire.raison }}</Message>
          <form v-else class="flex flex-col gap-2" @submit.prevent="supprimer">
            <p class="m-0">Saisissez le libellé exact pour confirmer : <strong>{{ inventaire.libelle }}</strong></p>
            <ValidatedInput v-model="confirmation" name="confirmation-suppression" label="Libellé de l’établissement" :rules="reglesConfirmation"
              @validation="r => confirmationValide = r.isValid" />
            <div class="flex justify-end gap-2">
              <Button type="button" label="Annuler" severity="secondary" outlined @click="dialogue = false" />
              <Button type="submit" label="Supprimer définitivement" icon="pi pi-trash" severity="danger" :disabled="!confirme || !inventaire.autorise" :loading="suppression" data-test="confirmer-suppression" />
            </div>
          </form>
        </template>
      </div>
    </Dialog>
  </section>
</template>
