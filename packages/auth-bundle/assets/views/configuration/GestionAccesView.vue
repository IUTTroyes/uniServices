<script setup>
import { ref, onMounted, computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { EmptyState, ErrorState, HeaderComponent, ButtonEdit, PhotoUser, PermissionGuard, DepartementSelect } from '@components'
import {
  getPersonnelsService, getPermissionsParModuleService, updateDepartementPersonnelAccesService, updatePersonnelService,
  getOrganisationAdministrationService, getHabilitationsPersonnelService, updateHabilitationsPersonnelService,
  saveMembreStructureService, deleteMembreStructureService,
} from '@requests'
import { useEtablissementStore, useAnneeUnivStore, useUsersStore } from '@stores'
import { showDanger } from '@helpers/toast.js'
import { hasPermission } from '@utils/permissions'
import { deleteJetonsMcpPersonnelService, getEtatMcpService } from '@/service/jetonMcpService.js'
import AccessPersonnelDialog from "./components/AccessPersonnelDialog.vue";
import CreatePersonnelDialog from "./components/CreatePersonnelDialog.vue";
import { usePersonnelFilters } from '@composables/filters/usersFilters/usePersonnelFilters.ts';

const anneeUnivStore = useAnneeUnivStore();
const selectedAnneeUniversitaireId = computed(() => anneeUnivStore.selectedAnneeUniv?.id ?? null);
const etablissementStore = useEtablissementStore()
const etablissement = etablissementStore.etablissement
const personnels = ref([])
const totalPersonnels = ref(0)
const selectedPersonnel = ref(null)
const accessDialogVisible = ref(false)
const createDialogVisible = ref(false)
const permissionCatalog = ref({})
const isLoading = ref(false)
const hasError = ref(false)
const isSaving = ref(false)
const page = ref(0)
const rowOptions = [30, 60, 120]
const limit = ref(rowOptions[0])
const offset = computed(() => Number(limit.value * page.value))
const multiSortMeta = ref([])
const expandedRows = ref({})

const route = useRoute()
const router = useRouter()
const optionsDepartementSpeciales = [{ label: 'Sans département', value: 'aucun' }]

const flattenUnique = (values = []) => [...new Set((Array.isArray(values) ? values : []).filter(Boolean))]

const getPersonnels = async () => {
  isLoading.value = true
  hasError.value = false
  try {
    const params = {
      anneeUniversitaire: selectedAnneeUniversitaireId.value,
      itemsPerPage: limit.value,
      page: page.value + 1,
      filters: filters.value,
      sort: multiSortMeta.value,
    }

    const response = await getPersonnelsService(params, '/config')
    totalPersonnels.value = response?.totalRecords ?? response?.totalItems ?? response?.length ?? 0
    personnels.value = response.map((personnel, index) => ({
      ...personnel,
      _rowKey: personnel.id ?? personnel.numeroHarpege ?? `${personnel.nom ?? 'personnel'}-${personnel.prenom ?? 'inconnu'}-${index}`,
      _categorieInitiale: personnel.categorie ?? null,
      departements: Array.isArray(personnel.departements) ? personnel.departements.sort((a, b) => b.defaut - a.defaut).map((dept) => ({
            ...dept,
            packages: flattenUnique(dept.packages),
            permissions: flattenUnique(dept.permissions),
          }))
        : [],
    }))
  } catch (error) {
    console.error('Erreur lors du chargement des personnels :', error)
    hasError.value = true
  } finally {
    isLoading.value = false
  }
}

const getPermissionCatalog = async () => {
  permissionCatalog.value = await getPermissionsParModuleService()
}

// Niveaux établissement, services et instance : lus et enregistrés par les habilitations (OrganisationController),
// pour l'établissement courant. Les départements gardent leur enregistrement propre (défaut, diplômes).
const organisation = ref(null)
const accesLoading = ref(false)
const accesError = ref(false)
const copie = (acces) => JSON.stringify(acces)

const chargerAcces = async (personnel) => {
  accesLoading.value = true
  accesError.value = false
  try {
    organisation.value ??= await getOrganisationAdministrationService()
    const lignes = await getHabilitationsPersonnelService(personnel.id)
    const etablissementId = etablissementStore.etablissement?.id ?? null
    const ligne = (service) => lignes.find(l => l.etablissement === etablissementId && l.service === service && l.departement === null)
    const niveau = (l) => ({ permissions: flattenUnique(l?.permissions), packages: flattenUnique(l?.packages), existe: !!l })
    const libelleService = (id) => (organisation.value?.services ?? []).find(s => s.id === id)?.libelle ?? `Service ${id}`
    const instance = lignes.find(l => l.etablissement === null)
    personnel.acces = {
      instance: niveau(instance),
      etablissement: niveau(ligne(null)),
      services: lignes.filter(l => l.etablissement === etablissementId && l.service !== null)
        .map(l => ({ id: l.service, libelle: libelleService(l.service), ...niveau(l) }))
        .sort((a, b) => a.libelle.localeCompare(b.libelle)),
      modulesEffectifs: (organisation.value?.etablissements ?? []).find(e => e.id === etablissementId)?.modulesEffectifs ?? null,
    }
    personnel._accesInitial = copie(personnel.acces)
  } catch (error) {
    console.error('Erreur lors du chargement des habilitations :', error)
    accesError.value = true
  } finally {
    accesLoading.value = false
  }
}

const openAccessDialog = (personnel) => {
  selectedPersonnel.value = personnel
  accessDialogVisible.value = true
  if (personnel.id) chargerAcces(personnel)
}

// Structures actives de l'établissement courant où le personnel n'est pas encore affecté (ajout depuis la modale).
// `actif` absent ou nul : structure considérée active ; seules celles désactivées explicitement sont écartées.
const disponibles = (liste, dejaAffectes) => (organisation.value?.[liste] ?? [])
  .filter(s => s.etablissement === (etablissementStore.etablissement?.id ?? null) && s.actif !== false && !dejaAffectes.has(s.id))
  .sort((a, b) => a.libelle.localeCompare(b.libelle))
const departementsDisponibles = computed(() => disponibles('departements',
  new Set((selectedPersonnel.value?.departements ?? []).filter(d => !d.nouveau).map(d => d.departementId))))
const servicesDisponibles = computed(() => disponibles('services',
  new Set((selectedPersonnel.value?.acces?.services ?? []).filter(s => !s.nouveau).map(s => s.id))))

/** Enregistre les niveaux établissement, services et instance modifiés ; un niveau inchangé n'est pas renvoyé. */
const enregistrerHabilitations = async (personnel) => {
  if (!personnel.acces || copie(personnel.acces) === personnel._accesInitial) return
  const initial = JSON.parse(personnel._accesInitial)
  const change = (a, b) => JSON.stringify([a.permissions, a.packages]) !== JSON.stringify([b?.permissions, b?.packages])
  const envoyer = (perimetre, niveau) => updateHabilitationsPersonnelService(personnel.id, {
    ...perimetre, permissions: flattenUnique(niveau.permissions), packages: flattenUnique(niveau.packages),
  }, false)
  const etablissementId = etablissementStore.etablissement?.id ?? null
  // L'établissement d'abord : un service se rattache au rattachement d'établissement.
  if (etablissementId && change(personnel.acces.etablissement, initial.etablissement)) {
    await envoyer({ etablissement: etablissementId }, personnel.acces.etablissement)
  }
  for (const service of personnel.acces.services) {
    // Nouvelle affectation : ajout de membre du service (StructureMembresVoter), qui rattache au besoin à l'établissement.
    if (service.nouveau) {
      await saveMembreStructureService('services', service.id, personnel.id,
        { permissions: flattenUnique(service.permissions), packages: flattenUnique(service.packages) }, false)
      continue
    }
    if (change(service, initial.services.find(s => s.id === service.id))) {
      await envoyer({ etablissement: etablissementId, service: service.id }, service)
    }
  }
  if (change(personnel.acces.instance, initial.instance)) await envoyer({ etablissement: null }, personnel.acces.instance)
}

const saveAccess = async () => {
  if (!selectedPersonnel.value) return

  isSaving.value = true

  try {
    const categorie = selectedPersonnel.value.categorie ?? null
    if (selectedPersonnel.value.id && categorie !== selectedPersonnel.value._categorieInitiale) {
      await updatePersonnelService(selectedPersonnel.value.id, { categorie }, false)
    }
    await enregistrerHabilitations(selectedPersonnel.value)
    await Promise.all(
      selectedPersonnel.value.departements.map(async (department) => {
        if (!department.id || department.nouveau) return

        // Un appel par département : pas de toast par appel.
        await updateDepartementPersonnelAccesService(
          department.id,
          {
            packages: flattenUnique(department.packages),
            permissions: flattenUnique(department.permissions),
            responsableParcoursDiplomes: department.permissions?.includes('ROLE_RESP_PARCOURS') ? (department.responsableParcoursDiplomes ?? []) : [],
            defaut: !!department.defaut,
            affectation: !!department.affectation,
          },
          false
        )
      })
    )
    // Nouveaux départements : ajout de membre (StructureMembresVoter), après les affectations existantes pour que le
    // serveur sache s'il reste un département par défaut.
    for (const department of selectedPersonnel.value.departements.filter(d => d.nouveau)) {
      await saveMembreStructureService('departements', department.departementId, selectedPersonnel.value.id,
        { permissions: flattenUnique(department.permissions), packages: flattenUnique(department.packages) }, false)
    }

    const userStore = useUsersStore()
    if (String(selectedPersonnel.value.id) === String(userStore.userId)) {
      await userStore.getUser()
    }
    await getPersonnels()
    accessDialogVisible.value = false
  } catch (error) {
    console.error('Erreur lors de l’enregistrement des accès :', error)
    showDanger('Enregistrement des accès impossible : les modifications déjà acceptées sont conservées.')
  } finally {
    isSaving.value = false
  }
}

// Retrait d'un département enregistré (StructureMembresVoter côté serveur, même règle que l'ajout) : supprime
// l'affectation sans toucher aux autres modifications en cours dans la modale.
const retirerDepartement = async (department) => {
  const personnel = selectedPersonnel.value
  if (!personnel?.id || !department?.departementId) return
  isSaving.value = true
  try {
    await deleteMembreStructureService('departements', department.departementId, personnel.id)
    const index = personnel.departements.indexOf(department)
    if (index !== -1) personnel.departements.splice(index, 1)
    if (String(personnel.id) === String(useUsersStore().userId)) await useUsersStore().getUser()
    await getPersonnels()
  } catch (error) {
    console.error('Erreur lors du retrait du département :', error)
  } finally {
    isSaving.value = false
  }
}

// Jetons MCP : le super administrateur les révoque tous, sans les voir.
const mcpActif = ref(false)
const chargerEtatMcp = async () => {
  if (!hasPermission('isSuperAdmin')) return
  // Sans réponse, l'action reste masquée : la gestion des accès n'en dépend pas.
  try { mcpActif.value = (await getEtatMcpService())?.actif === true } catch { mcpActif.value = false }
}
onMounted(chargerEtatMcp)
const revoquerJetons = async () => {
  const id = selectedPersonnel.value?.id
  if (!id) return
  isSaving.value = true
  try {
    await deleteJetonsMcpPersonnelService(id)
  } catch {
    // Le toast du service signale l'échec.
  } finally {
    isSaving.value = false
  }
}

const onPageChange = async (event) => {
  limit.value = event.rows
  page.value = event.page
  await getPersonnels()
}

const onSortChange = async (event) => {
  multiSortMeta.value = event.multiSortMeta ?? []
  page.value = 0
  await getPersonnels()
}

onMounted(async () => {
  await getPermissionCatalog()
  await getPersonnels()
})

const FILTERS_DEBOUNCE_MS = 250;
let filtersDebounceTimeout = null;

//watch filters
const {filters, updateFilters, watchChanges} = usePersonnelFilters();

// Filtre par département (null : tous), gardé dans l'URL (?departement=12 ou ?departement=aucun) et relu au chargement.
const lireDepartement = (valeur) => valeur === 'aucun' ? 'aucun' : (/^\d+$/.test(String(valeur ?? '')) ? Number(valeur) : null)
const choisirDepartement = (valeur) => updateFilters({ departement: { ...filters.value.departement, value: valeur } })
choisirDepartement(lireDepartement(route.query.departement))
const departementFiltre = computed({
  get: () => filters.value.departement.value ?? 'tous',
  set: (valeur) => choisirDepartement(valeur === 'tous' ? null : valeur),
})
watch(() => filters.value.departement.value, (valeur) => {
  router.replace({ query: { ...route.query, departement: valeur === null ? undefined : String(valeur) } })
})
watchChanges(async() => {
  page.value = 0;
  if (filtersDebounceTimeout) {
    clearTimeout(filtersDebounceTimeout);
  }
  filtersDebounceTimeout = setTimeout(() => {
    getPersonnels();
  }, FILTERS_DEBOUNCE_MS);
});
</script>

<template>
  <HeaderComponent
    icon="pi pi-lock"
    titre="Gestion des accès"
    description="Visualisez et gérez les rôles, permissions et packages par affectation départementale."
  />

  <PermissionGuard permission="canAccessConfiguration">
  <div class="flex justify-end mb-3">
    <Button as="router-link" to="/auth/configuration/aide-acces" label="Rôles et accès : aide globale" icon="pi pi-question-circle" severity="secondary" text size="small" data-test="lien-aide-acces" />
  </div>
  </PermissionGuard>
  <div class="card">
    <div class="flex flex-col md:flex-row justify-between items-start w-full card-header">
      <div>
        <p class="top-card-header">Droits et affectations</p>
        <div class="flex flex-col items-start">
          <p class="uppercase text-xs font-bold mb-0! text-muted-color">
            {{ etablissement.libelle }}
          </p>
          <h2 class="mt-0!">Tous les personnels de l'établissement</h2>
        </div>
      </div>
      <Button label="Nouveau personnel" icon="pi pi-plus" @click="createDialogVisible = true" />
    </div>

    <div class="card-body">
      <Message severity="info" :closable="false" icon="pi pi-info-circle" class="mb-2">
      Maintenez Ctrl ou Cmd et cliquez sur plusieurs colonnes pour trier par plusieurs champs à la fois.
      </Message>
      <div class="flex flex-wrap items-center gap-2 mb-3">
        <label for="filtre-departement" class="text-sm font-medium">Département</label>
        <DepartementSelect
          v-model="departementFiltre"
          input-id="filtre-departement"
          source="administration"
          include-all
          all-label="Tous"
          all-value="tous"
          :extra-options="optionsDepartementSpeciales"
          filter
          class="w-full sm:w-72"
          data-test="filtre-departement"
        />
      </div>
      <ErrorState v-if="hasError" compact />
      <DataTable
        v-else
        :value="personnels"
        v-model:expandedRows="expandedRows"
        dataKey="_rowKey"
        lazy
        striped-rows
        class="w-full"
        paginator
        scrollHeight="80vh"
        scrollable
        removableSort
        sortMode="multiple"
        :first="offset"
        :rows="limit"
        :rowsPerPageOptions="rowOptions"
        :totalRecords="totalPersonnels"
        :loading="isLoading"
        v-model:filters="filters"
        :globalFilterFields="['nom', 'prenom', 'username', 'numeroHarpege', 'mailUniv']"
        filterDisplay="row"
        @page="onPageChange($event)"
        @sort="onSortChange($event)"
        @update:rows="limit = $event">
        <template #empty><EmptyState compact icon="pi pi-users" title="Aucun personnel trouvé." /></template>
        <Column expander style="width: 3rem" />
        <Column field="photo" :showFilterMenu="false" header="" style="width: 4rem">
          <template #body="{ data }">
            <PhotoUser :user-photo="data.photoName" class="rounded-full w-10 h-10 border border-surface-200 dark:border-surface-700 object-cover mx-auto"/>
          </template>
        </Column>
        <Column field="nom" :showFilterMenu="false" header="Nom" :sortable="true" style="min-width: 9rem">
          <template #body="{ data }">
            <span class="font-bold text-surface-900 dark:text-surface-100">{{ data.nom }}</span>
          </template>
          <template #filter="{ filterModel, filterCallback }">
            <InputText size="small" v-model="filterModel.value" type="text" @input="filterCallback()" aria-label="Filtrer par nom" placeholder="Filtrer par nom"/>
          </template>
        </Column>
        <Column field="prenom" :showFilterMenu="false" header="Prénom" :sortable="true" style="min-width: 9rem">
          <template #body="{ data }">
            <span>{{ data.prenom }}</span>
          </template>
          <template #filter="{ filterModel, filterCallback }">
            <InputText size="small" v-model="filterModel.value" type="text" @input="filterCallback()" aria-label="Filtrer par prénom" placeholder="Filtrer par prénom"/>
          </template>
        </Column>
        <Column field="username" :showFilterMenu="false" header="Login" :sortable="true" style="min-width: 9rem">
          <template #body="{ data }">
            <span class="font-mono text-xs text-surface-700 dark:text-surface-300 font-semibold">
              {{ data.username || '-' }}
            </span>
          </template>
          <template #filter="{ filterModel, filterCallback }">
            <InputText size="small" v-model="filterModel.value" type="text" @input="filterCallback()" aria-label="Filtrer par login" placeholder="Filtrer par login"/>
          </template>
        </Column>
        <Column field="numeroHarpege" :showFilterMenu="false" header="ID RH" :sortable="true" style="min-width: 8rem">
          <template #body="{ data }">
            <span class="font-mono text-xs text-muted-color">
              {{ data.numeroHarpege ?? '-' }}
            </span>
          </template>
          <template #filter="{ filterModel, filterCallback }">
            <InputText size="small" v-model="filterModel.value" type="text" @input="filterCallback()" aria-label="Filtrer par ID RH" placeholder="Filtrer par ID RH"/>
          </template>
        </Column>
        <Column header="Départements autorisés" style="min-width: 16rem">
          <template #body="{ data }">
            <div class="flex flex-wrap gap-1.5 items-center">
              <span v-if="!data.departements?.length" class="text-xs text-muted-color italic">
                Aucun département
              </span>
              <Tag
                v-for="dept in data.departements"
                :key="dept.id ?? dept.departementId"
                :severity="dept.defaut ? 'primary' : 'secondary'"
                :value="dept.libelle"
                :icon="dept.defaut ? 'pi pi-star-fill' : undefined"
                class="text-[11px]"
                :title="dept.defaut ? 'Département par défaut' : 'Département affecté'"
              />
            </div>
          </template>
        </Column>
        <Column header="Actions" :style="{ width: '6rem', textAlign: 'center' }">
          <template #body="slotProps">
            <ButtonEdit @click="openAccessDialog(slotProps.data)" tooltip="Modifier les accès"/>
          </template>
        </Column>

        <template #expansion="slotProps">
          <div class="p-4 bg-surface-50 rounded-xl border border-surface-200">
            <div class="flex items-center justify-between mb-3">
              <h4 class="m-0 text-base font-semibold">Accès par département</h4>
              <span class="text-xs uppercase font-bold text-muted-color">
                {{ slotProps.data.departements?.length ?? 0 }} département(s)
              </span>
            </div>

            <EmptyState
              v-if="!slotProps.data.departements?.length"
              compact
              icon="pi pi-building"
              title="Aucun département affecté."
            />

            <DataTable
              v-else
              :value="slotProps.data.departements"
              striped-rows
              class="w-full"
              responsiveLayout="scroll"
            >
              <Column field="libelle" header="Département" style="min-width: 14rem" />
              <Column field="permissions" header="Rôles par département" style="min-width: 24rem">
                <template #body="{ data }">
                  <div class="flex flex-wrap gap-2">
                    <Tag v-if="!data.permissions?.length" severity="secondary" value="Aucun" />
                    <Tag
                      v-for="role in flattenUnique(data.permissions)"
                      :key="`${data.id ?? data.departementId}-role-${role}`"
                      severity="success"
                      :value="role"
                    />
                  </div>
                </template>
              </Column>
            </DataTable>
          </div>
        </template>
      </DataTable>
    </div>
  </div>

  <CreatePersonnelDialog
    v-model:isVisible="createDialogVisible"
    @created="getPersonnels"
  />

  <AccessPersonnelDialog
    v-model:isVisible="accessDialogVisible"
    :personnel="selectedPersonnel"
    :permissionCatalog="permissionCatalog"
    :acces-loading="accesLoading"
    :acces-error="accesError"
    :is-saving="isSaving"
    :departements-disponibles="departementsDisponibles"
    :services-disponibles="servicesDisponibles"
    @retry="chargerAcces(selectedPersonnel)"
    :mcp-actif="mcpActif"
    @retirer-departement="retirerDepartement"
    @revoquer-jetons="revoquerJetons"
    @save="saveAccess"
  />
</template>

<style scoped>
</style>
