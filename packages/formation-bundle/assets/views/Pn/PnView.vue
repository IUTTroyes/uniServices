<script setup>
import { estInstalle } from '@utils/distribution'
import { computed, onMounted, ref } from 'vue'
import { useAnneeUnivStore, useUsersStore } from '@stores'
import { EmptyState, ErrorState, SimpleSkeleton, ListSkeleton, PermissionGuard, HeaderComponent, ValidatedInput, Kpi } from '@components'
import { getDiplomesService, deleteAnneeService, deletePnService, deleteDiplomeService, deleteSemestreService, deleteUeService, deleteEnseignementUeService } from '@requests'
import { getOffreOreofService, synchronisationProgrameOreofService } from '@/service/oreofService.ts'
import FicheRessource from '../../components/Pn/FicheRessource.vue'
import FicheSae from '../../components/Pn/FicheSae.vue'
import FicheMatiere from '../../components/Pn/FicheMatiere.vue'
import ButtonDelete from '@components/components/Buttons/ButtonDelete.vue'

const usersStore = useUsersStore()
const anneeUnivStore = useAnneeUnivStore()
const departementId = ref(null)

const isLoadingDiplomes = ref(true)
const isLoadingDiplome = ref(true)
const diplomes = ref([])
const selectedDiplome = ref(null)
const anneeUniversitaire = ref(null)
const pn = ref(null)
const oreofId = ref(null)
const offreOreof = ref([])
const isLoadingOffre = ref(false)
const isSynchro = ref(false)
const rapportOreof = ref(null)

const ELEMENTS_RAPPORT = {
  pn: 'PN', annees: 'Années', semestres: 'Semestres', ues: 'UE', enseignements: 'Enseignements', liens: 'Liens enseignement/UE',
}

const lignesRapportOreof = computed(() => Object.entries(ELEMENTS_RAPPORT).map(([cle, libelle]) => ({
  libelle,
  ...(rapportOreof.value?.compteurs?.[cle] ?? { crees: 0, maj: 0, inchanges: 0 }),
})))

const totalRapportOreof = (cle) => lignesRapportOreof.value.reduce((somme, ligne) => somme + ligne[cle], 0)

const hasError = ref(false)

const visibleDialog = ref(false)
const visibleDialogOreof = ref(false)
const dialogContent = ref(null)

onMounted(async () => {
  await anneeUnivStore.getCurrentAnneeUniv();
  if (usersStore.departementDefaut) {
    anneeUniversitaire.value = anneeUnivStore.selectedAnneeUniv;
    departementId.value = usersStore.departementDefaut.id;
    await getDiplomes(departementId.value);
    changeDiplome(diplomes.value[0]);
  } else {
    console.error('departementDefaut is not defined')
  }
})

const ouvrirSynchroOreof = async () => {
  rapportOreof.value = null
  oreofId.value = pn.value?.cleOreof ?? null
  visibleDialogOreof.value = true
  isLoadingOffre.value = true
  try {
    offreOreof.value = (await getOffreOreofService(selectedDiplome.value.id))
        .map(p => ({ ...p, label: `${p.formation} — ${p.parcours}` }))
    // ORéOF duplique les parcours chaque année : on propose celui qui descend du parcours du PN le plus récent déjà associé.
    if (!oreofId.value) {
      const precedent = (selectedDiplome.value.pns ?? [])
          .filter(p => p.cleOreof && p.id !== pn.value?.id)
          .sort((a, b) => (b.anneePublication ?? 0) - (a.anneePublication ?? 0))[0]
      oreofId.value = offreOreof.value.find(p => precedent && p.idPrecedent === precedent.cleOreof)?.id ?? null
    }
  } catch (error) {
    offreOreof.value = []
  } finally {
    isLoadingOffre.value = false
  }
}

/** simulation = true : rien n'est enregistré, le rapport montre ce qui serait fait. */
const synchroniserOreof = async (simulation) => {
  isSynchro.value = true
  try {
    rapportOreof.value = await synchronisationProgrameOreofService({
      selectedDiplome: selectedDiplome.value.id,
      oreofId: oreofId.value,
      simulation,
    })
    if (!simulation) {
      const id = selectedDiplome.value.id
      await getDiplomes(departementId.value)
      changeDiplome(diplomes.value.find(d => d.id === id) ?? diplomes.value[0])
    }
  } catch (error) {
    console.error('Erreur lors de la synchronisation ORéOF:', error)
  } finally {
    isSynchro.value = false
  }
}

const getDiplomes = async (departementId) => {
  try {
    isLoadingDiplomes.value = true
    const params = {
      departement: departementId,
    }
    // Filtrer par année universitaire sélectionnée si disponible
    if (anneeUniversitaire.value?.id) {
      params.anneeUniversitaire = anneeUniversitaire.value.id
    }
    diplomes.value = await getDiplomesService(params, '/maquette')
  } catch (error) {
    console.error('Erreur lors du chargement des diplomes:', error)
    hasError.value = true
  } finally {
    if (diplomes.value.length > 0) {
      selectedDiplome.value =  selectedDiplome.value ? selectedDiplome.value : diplomes.value[0]
      pn.value = selectedDiplome.value?.pns?.find(pn => pn.anneeUniversitaire?.id === anneeUniversitaire.value.id) || null
    }
    isLoadingDiplomes.value = false
  }
}

const changeDiplome = (diplome) => {
  isLoadingDiplome.value = true
  selectedDiplome.value = diplome
  pn.value = selectedDiplome.value?.pns?.find(pn => pn.anneeUniversitaire?.id === anneeUniversitaire.value.id) || null
  isLoadingDiplome.value = false
}

const showDetails = (item, semestre) => {
  if (item) {
    const itemId = item.id
    const itemType = item.type
    dialogContent.value = { itemId, itemType, semestre }
    visibleDialog.value = true
  } else {
    console.error('Item is null or undefined')
  }
}

const deleteObject = async (objectType, id) => {
  if (objectType === 'diplome') {
    try {
      await deleteDiplomeService(id)
    } catch (error) {
      console.error(`Erreur lors de la suppression de l'année :`, error)
    } finally {
      await getDiplomes(departementId.value)
    }
  }
  if (objectType === 'pn') {
    try {
      await deletePnService(id)
    } catch (error) {
      console.error(`Erreur lors de la suppression de l'année :`, error)
    } finally {
      // retirer uniquement le Pn de l'affichage sans recharger toute la page
      selectedDiplome.value.pns = selectedDiplome.value.pns.filter(pn => pn.id !== id)
      pn.value = null
    }
  }
  if (objectType === 'annee') {
    try {
      await deleteAnneeService(id)
    } catch (error) {
      console.error(`Erreur lors de la suppression de l'année :`, error)
    } finally {
      // retirer uniquement l'année de l'affichage sans recharger toute la page
      pn.value.annees = pn.value.annees.filter(annee => annee.id !== id)
    }
  }
  if (objectType === 'semestre') {
    try {
      await deleteSemestreService(id)
    } catch (error) {
      console.error(`Erreur lors de la suppression du semestre :`, error)
    } finally {
      // retirer uniquement le semestre de l'affichage sans recharger toute la page
      const pn = pn.value
      pn.annees.forEach(annee => {
        annee.semestres = annee.semestres.filter(semestre => semestre.id !== id)
      })
    }
  }
  if (objectType === 'ue') {
    try {
      await deleteUeService(id)
    } catch (error) {
      console.error(`Erreur lors de la suppression de l'UE :`, error)
    } finally {
      // retirer uniquement l'UE de l'affichage sans recharger toute la page
      const pn = pn.value
      pn.annees.forEach(annee => {
        annee.semestres.forEach(semestre => {
          semestre.ues = semestre.ues.filter(ue => ue.id !== id)
        })
      })
    }
  }
  if (objectType === 'enseignement') {
    try {
      await deleteEnseignementUeService(id)
    } catch (error) {
      console.error(`Erreur lors de la suppression de l'enseignement :`, error)
    } finally {
      // retirer uniquement l'enseignement de l'affichage sans recharger toute la page
      const pn = pn.value
      pn.annees.forEach(annee => {
        annee.semestres.forEach(semestre => {
          semestre.ues.forEach(ue => {
            ue.enseignementUes = ue.enseignementUes.filter(eu => eu.id !== id)
          })
        })
      })
    }
  }
}
</script>

<template>
  <HeaderComponent
      icon="pi pi-book"
      titre="Programmes pédagogiques Nationaux"
      description="Gestion de la maquette pédagogique"
  />
  <ErrorState v-if="hasError"/>
  <div v-else class="card h-full">
    <div class="card-header">

    </div>
    <div class="card-body">
      <div v-if="isLoadingDiplomes">
        <SimpleSkeleton width="100%" class="mb-6"/>
        <div class="flex flex-row justify-between">
          <SimpleSkeleton width="20%" class="mb-6"/>
          <SimpleSkeleton width="10%" class="mb-6"/>
        </div>
      </div>
      <div v-else>
        <Tabs :value="selectedDiplome?.id || diplomes[0]?.id" scrollable>
          <TabList>
            <Tab v-for="diplome in diplomes" :key="diplome.libelle" :value="diplome.id" @click="changeDiplome(diplome)">
              <span>{{ diplome.typeDiplome.sigle }}</span> | <span>{{ diplome.sigle }}</span>
            </Tab>
          </TabList>
        </Tabs>
      </div>

      <ListSkeleton v-if="isLoadingDiplome" class="mt-6"/>
      <div v-else class="mt-6">
        <PermissionGuard permission="isSuperAdmin">
          <ButtonDelete tooltip="Supprimer ce Diplôme" @confirm-delete="deleteObject('diplome', selectedDiplome.id)"/>
          <Tag severity="info">ID Diplome: {{ selectedDiplome.id }}</Tag>
        </PermissionGuard>
        <div class="flex justify-between items-center my-6">
          <div class="text-xl font-bold">{{ selectedDiplome?.parcours?.display ?? `Aucun parcours renseigné` }}</div>
          <Button
              v-if="estInstalle('intranet')"
              @click="ouvrirSynchroOreof"
              label="Synchronisation depuis ORéOF"
              icon="pi pi-refresh"/>
        </div>
        <div class="text-muted-color mb-4">Responsable du diplome :
          {{ selectedDiplome?.responsableDiplome?.display ?? `Pas de responsable` }}
        </div>
        <template v-if="pn">
          <PermissionGuard permission="isSuperAdmin">
            <ButtonDelete tooltip="Supprimer ce Pn" @confirm-delete="deleteObject('pn', pn.id)"/>
            <Tag severity="info">ID Pn: {{ pn.id }}</Tag>
          </PermissionGuard>
          <Fieldset v-for="annee in pn.annees" :legend="`${annee.libelle}`" :toggleable="true">
            <template #toggleicon>
              <i class="pi pi-angle-down"></i>
            </template>
            <div class="border-l-4 border-primary-500 pl-4">
              <div class="mb-1 text-lg">{{ annee.libelleLong }}</div>
              <PermissionGuard permission="isSuperAdmin">
                <ButtonDelete tooltip="Supprimer cette année du Pn" @confirm-delete="deleteObject('annee', annee.id)"/>
                <Tag severity="info">ID Année: {{ annee.id }}</Tag>
              </PermissionGuard>
              <div class="my-6 flex flex-row items-center gap-4">
                <table class="text-lg">
                  <thead>
                  <tr class="border-b">
                    <th class="px-2 font-normal text-muted-color text-start">Année</th>
                    <th class="px-2 font-normal text-muted-color text-start">Code étape</th>
                    <th class="px-2 font-normal text-muted-color text-start">Code version</th>
                  </tr>
                  </thead>
                  <tbody>
                  <tr>
                    <td class="px-2 font-bold">{{ annee.libelle }}</td>
                    <td class="px-2 font-bold">{{ annee.apogeeCodeEtape }}</td>
                    <td class="px-2 font-bold">{{ annee.apogeeCodeVersion }}</td>
                  </tr>
                  </tbody>
                </table>
              </div>

              <div v-for="semestre in annee.semestres" class="ml-6 border-l-4 border-primary-300 pl-4">
                <PermissionGuard permission="isSuperAdmin">
                  <ButtonDelete tooltip="Supprimer ce semestre du Pn" @confirm-delete="deleteObject('semestre', semestre.id)"/>
                  <Tag severity="info">ID Semestre: {{ semestre.id }}</Tag>
                </PermissionGuard>
                <div class="mt-6 mb-2 flex flex-row items-center gap-4">
                  <table class="text-lg">
                    <thead>
                    <tr class="border-b">
                      <th class="px-2 font-normal text-muted-color text-start">Semestre</th>
                      <th class="px-2 font-normal text-muted-color text-start">Code élément</th>
                      <th class="px-2 font-normal text-muted-color text-start">Nbr. d'UEs</th>

                    </tr>
                    </thead>
                    <tbody>
                    <tr>
                      <td class="px-2 font-bold">{{ semestre.libelle }}</td>
                      <td class="px-2 font-bold">{{ semestre.codeElement }}</td>
                      <td class="px-2 font-bold">{{ semestre.ues?.length ?? '' }}</td>
                    </tr>
                    </tbody>
                  </table>
                </div>
                <Fieldset v-for="ue in semestre.ues" :toggleable="true" :legend="`${ue.numero} . ${ue.displayApc}`"
                          class="ml-6" :collapsed="true">
                  <template #toggleicon>
                    <i class="pi pi-angle-down"></i>
                  </template>
                  <PermissionGuard permission="isSuperAdmin">
                    <ButtonDelete tooltip="Supprimer cette UE du Pn" @confirm-delete="deleteObject('ue', ue.id)"/>
                    <Tag severity="info">ID UE: {{ ue.id }}</Tag>
                  </PermissionGuard>
                  <div class="my-6 flex flex-row items-center gap-4">
                    <table class="text-lg">
                      <thead>
                      <tr class="border-b">
                        <th class="px-2 font-normal text-muted-color text-start">UE</th>
                        <th class="px-2 font-normal text-muted-color text-start">Code élément</th>
                        <th v-if="selectedDiplome.typeDiplome.apc" class="px-2 font-normal text-muted-color text-start">
                          Compétence Apc
                        </th>
                        <th class="px-2 font-normal text-muted-color text-start">Nb. ECTS</th>
                        <th v-if="!selectedDiplome.typeDiplome.apc" class="px-2 font-normal text-muted-color text-start">
                          Coeff
                        </th>
                      </tr>
                      </thead>
                      <tbody>
                      <tr>
                        <td class="px-2 font-bold">{{ ue.libelle }}</td>
                        <td class="px-2 font-bold">{{ ue.codeElement }}</td>
                        <td v-if="selectedDiplome.typeDiplome.apc" :class="ue.competence?.couleur ?? 'bg-gray-300'"
                            class="px-2 font-bold !w-fit !bg-opacity-40">{{ ue.competence?.nomCourt ?? '-erreur-' }}
                        </td>
                        <td class="px-2 font-bold !w-fit">{{ ue.nbEcts }}</td>
                        <td v-if="!selectedDiplome.typeDiplome.apc" class="px-2 font-bold !w-fit">0</td>
                      </tr>
                      </tbody>
                    </table>
                    <Button icon="pi pi-cog" rounded outlined severity="warn" @click=""
                            v-tooltip.top="`Accéder aux paramètres`"/>
                  </div>

                  <div v-for="enseignementUe in ue.enseignementUes"
                       class="!border-l-4 !border-l-primary-200 !pl-4 !border-0">
                    <Fieldset v-if="!enseignementUe.enseignement.parent" legend="" :toggleable="true">
                      <template #toggleicon>
                        <i class="pi pi-angle-down"></i>
                        <div>{{ enseignementUe.enseignement.libelle }}</div>
                        <Tag v-if="enseignementUe.enseignement.enfants && enseignementUe.enseignement.enfants.length >= 1"
                             severity="danger">Ressource parent
                        </Tag>
                      </template>
                      <PermissionGuard permission="isSuperAdmin">
                        <ButtonDelete tooltip="Supprimer cet enseignment" @confirm-delete="deleteObject('enseignement', enseignementUe.id)"/>
                        <Tag severity="info">ID EnseignementUe: {{ enseignementUe.id }}</Tag>
                      </PermissionGuard>
                      <div class="my-6 flex flex-row items-center gap-4">
                        <table class="text-lg">
                          <thead>
                          <tr class="border-b">
                            <th class="px-2 font-normal text-muted-color text-start">Code
                              {{ enseignementUe.enseignement.type }}
                            </th>
                            <th class="px-2 font-normal text-muted-color text-start">Enseignement</th>
                            <th class="px-2 font-normal text-muted-color text-start">Code apogée</th>
                            <th class="px-2 font-normal text-muted-color text-start">Type</th>
                          </tr>
                          </thead>
                          <tbody>
                          <tr>
                            <td class="px-2 font-bold">{{ enseignementUe.enseignement.codeEnseignement }}</td>
                            <td class="px-2 font-bold">{{ enseignementUe.enseignement.libelle }}</td>
                            <td class="px-2 font-bold">{{ enseignementUe.enseignement.codeApogee }}</td>
                            <td class="px-2 font-bold">
                              <Tag v-if="enseignementUe.enseignement.type === 'sae'" severity="success">
                                {{ enseignementUe.enseignement.type }}
                              </Tag>
                              <Tag v-else severity="info">{{ enseignementUe.enseignement.type }}</Tag>
                            </td>
                          </tr>
                          </tbody>
                        </table>
                        <div v-if="enseignementUe.enseignement.bonification" class="px-2 font-bold">
                          <Tag severity="danger">Bonif.</Tag>
                        </div>

                        <Button icon="pi pi-info-circle" rounded outlined severity="info"
                                @click="showDetails(enseignementUe.enseignement, semestre)"
                                v-tooltip.top="`Accéder au détail`"/>
                        <Button icon="pi pi-book" rounded outlined severity="primary" @click=""
                                v-tooltip.top="`Accéder au plan de cours`"/>
                        <Button icon="pi pi-cog" rounded outlined severity="warn" @click=""
                                v-tooltip.top="`Accéder aux paramètres`"/>
                      </div>

                      <Fieldset v-for="enfant in enseignementUe.enseignement.enfants" :toggleable="true"
                                class="!bg-gray-300 !bg-opacity-10">
                        <template #toggleicon>
                          <i class="pi pi-angle-down"></i>
                          <div>{{ enfant.libelle }}</div>
                          <Tag v-if="enfant.enfants && enfant.enfants.length >= 1" severity="danger">Ressource parent
                          </Tag>
                          <Tag v-if="enfant.parent" severity="warn">Ressource enfant</Tag>
                        </template>
                        <div class="my-6 flex flex-row items-center gap-4">
                          <table class="text-lg">
                            <thead>
                            <tr class="border-b">
                              <th class="px-2 font-normal text-muted-color text-start">Code {{ enfant.type }}</th>
                              <th class="px-2 font-normal text-muted-color text-start">Enseignement</th>
                              <th class="px-2 font-normal text-muted-color text-start">Code apogée</th>
                              <th class="px-2 font-normal text-muted-color text-start">Type</th>
                            </tr>
                            </thead>
                            <tbody>
                            <tr>
                              <td class="px-2 font-bold">{{ enfant.codeEnseignement }}</td>
                              <td class="px-2 font-bold">{{ enfant.libelle }}</td>
                              <td class="px-2 font-bold">{{ enfant.codeApogee }}</td>
                              <td class="px-2 font-bold">
                                <Tag v-if="enfant.type === 'sae'" severity="success">{{ enfant.type }}</Tag>
                                <Tag v-else severity="info">{{ enfant.type }}</Tag>
                              </td>
                            </tr>
                            </tbody>
                          </table>
                          <div v-if="enfant.bonification" class="px-2 font-bold">
                            <Tag severity="danger">Bonif.</Tag>
                          </div>

                          <Button icon="pi pi-info-circle" rounded outlined severity="info"
                                  @click="getEnseignement(enfant.id, semestre)" v-tooltip.top="`Accéder au détail`"/>
                          <Button icon="pi pi-book" rounded outlined severity="primary" @click=""
                                  v-tooltip.top="`Accéder au plan de cours`"/>
                          <Button icon="pi pi-cog" rounded outlined severity="warn" @click=""
                                  v-tooltip.top="`Accéder aux paramètres`"/>
                        </div>
                      </Fieldset>
                    </Fieldset>
                  </div>
                </Fieldset>
              </div>
            </div>
          </Fieldset>
        </template>
        <EmptyState v-else icon="pi pi-book" title="Aucun programme pédagogique national trouvé" description="Aucun PN pour le diplôme et l'année universitaire sélectionnés." />
      </div>
    </div>
  </div>

  <Dialog v-model:visible="visibleDialogOreof" modal :style="{ width: '70vw' }"
          :breakpoints="{ '1199px': '75vw', '575px': '90vw' }" dismissable-mask>
    <template #header>
      <div>Synchronisation ORéOF</div>
    </template>
    <div class="flex flex-col gap-4">
      <div class="text-muted-color">
        Importe la maquette validée (CFVU) du parcours ORéOF dans le PN de l'année sélectionnée.
        Relancer la synchronisation met à jour sans créer de doublon ; rien n'est supprimé.
      </div>
      <Select v-model="oreofId" :options="offreOreof" option-label="label" option-value="id" filter
              :loading="isLoadingOffre" placeholder="Choisir le parcours ORéOF" class="w-full"/>

      <div class="flex gap-2">
        <Button label="Simuler" icon="pi pi-eye" severity="secondary" :loading="isSynchro"
                :disabled="!oreofId" @click="synchroniserOreof(true)"/>
        <Button label="Synchroniser" icon="pi pi-check" :loading="isSynchro"
                :disabled="!oreofId" @click="synchroniserOreof(false)"/>
      </div>

      <template v-if="rapportOreof">
        <Message :severity="rapportOreof.simulation ? 'info' : 'success'" :closable="false" icon="pi pi-info-circle">
          {{ rapportOreof.simulation
            ? 'Simulation : rien n\'a été enregistré. Lancez « Synchroniser » pour appliquer ces changements.'
            : 'Synchronisation enregistrée.' }}
        </Message>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <Kpi label="Créés" :value="totalRapportOreof('crees')" icon="pi pi-plus-circle" color="emerald"/>
          <Kpi label="Mis à jour" :value="totalRapportOreof('maj')" icon="pi pi-pencil" color="amber"/>
          <Kpi label="Inchangés" :value="totalRapportOreof('inchanges')" icon="pi pi-check-circle" color="blue"/>
        </div>

        <DataTable :value="lignesRapportOreof" size="small" stripedRows>
          <Column field="libelle" header="Élément"/>
          <Column header="Créés" class="text-center">
            <template #body="{ data }">
              <Tag :value="data.crees" :severity="data.crees ? 'success' : 'secondary'"/>
            </template>
          </Column>
          <Column header="Mis à jour" class="text-center">
            <template #body="{ data }">
              <Tag :value="data.maj" :severity="data.maj ? 'warn' : 'secondary'"/>
            </template>
          </Column>
          <Column header="Inchangés" class="text-center">
            <template #body="{ data }">
              <Tag :value="data.inchanges" severity="secondary"/>
            </template>
          </Column>
        </DataTable>

        <Message v-if="rapportOreof.absentsOreof.length" severity="warn" :closable="false">
          <div class="font-bold mb-2">Présents dans UniServices mais absents d'ORéOF (conservés, à vérifier)</div>
          <div class="flex flex-wrap gap-2">
            <Tag v-for="code in rapportOreof.absentsOreof" :key="code" :value="code" severity="warn"/>
          </div>
        </Message>

        <Message v-if="rapportOreof.avertissements.length" severity="secondary" :closable="false">
          <div class="font-bold mb-2">Points d'attention ({{ rapportOreof.avertissements.length }})</div>
          <ul class="list-disc pl-6">
            <li v-for="a in rapportOreof.avertissements" :key="a">{{ a }}</li>
          </ul>
        </Message>
      </template>
    </div>
  </Dialog>

  <Dialog v-model:visible="visibleDialog" modal :style="{ width: '70vw' }"
          :breakpoints="{ '1199px': '75vw', '575px': '90vw' }" dismissable-mask>
    <template #header>
      <div></div>
    </template>
    <template v-if="dialogContent">
      <FicheRessource v-if="dialogContent.itemType === 'ressource'" :enseignement="dialogContent.itemId"
                      :parcours="selectedDiplome.parcours" :semestre="dialogContent.semestre"/>
      <FicheSae v-else-if="dialogContent.itemType === 'sae'" :enseignement="dialogContent.itemId"
                :parcours="selectedDiplome.parcours" :semestre="dialogContent.semestre"/>
      <FicheMatiere v-else-if="dialogContent.itemType === 'matiere'" :enseignement="dialogContent.itemId"
                    :semestre="dialogContent.semestre" :diplome="selectedDiplome"/>
    </template>
  </Dialog>
</template>

<style scoped>
.p-dialog-header {
  justify-content: end !important;
}
</style>
