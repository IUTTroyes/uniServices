<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { tools } from '@config/uniServices.js'
import { ApplicationBadge, ValidatedInput, HabilitationRoles, ErrorState, SimpleSkeleton, ButtonDelete } from '@components'
import { CATEGORIES_PERSONNEL } from '@utils'
import { hasPermission as aLaPermission } from '@utils/permissions'
import { moduleActif } from '@utils/roleCatalog'
import { useUsersStore } from '@stores'

/**
 * Droits et affectations d'un personnel : catégorie (rôles calculés) en en-tête, puis un onglet par niveau
 * (établissement courant, services, départements, instance pour le super administrateur) et un sous-onglet par
 * affectation. Chaque niveau ne propose que les rôles qu'il accepte, regroupés par fonction métier (HabilitationRoles).
 * Les modifications restent sur `personnel` d'un onglet à l'autre ; la vue parente charge `personnel.acces` et
 * n'enregistre que les niveaux modifiés ; le serveur reste juge. Le retrait d'un département enregistré est immédiat
 * (après confirmation) et confié à la vue parente (`retirer-departement`) ; un département pas encore enregistré est
 * simplement ôté de la liste.
 */
const props = defineProps({
  isVisible: Boolean,
  personnel: Object,
  permissionCatalog: {
    type: Object,
    default: () => ({})
  },
  accesLoading: Boolean,
  accesError: Boolean,
  isSaving: Boolean,
  /** Structures actives de l'établissement courant où le personnel n'est pas encore affecté : `{ id, libelle }[]`. */
  departementsDisponibles: { type: Array, default: () => [] },
  servicesDisponibles: { type: Array, default: () => [] },
  /** Serveur MCP activé : propose au super administrateur de révoquer les jetons de la personne. */
  mcpActif: Boolean,
})

const emit = defineEmits(['update:isVisible', 'save', 'retry', 'retirer-departement', 'revoquer-jetons'])

const superAdmin = computed(() => aLaPermission('isSuperAdmin'))
const catalogue = computed(() => Object.values(props.permissionCatalog || {}).flat())
const acces = computed(() => props.personnel?.acces ?? null)
const modulesEffectifs = computed(() => acces.value?.modulesEffectifs ?? null)

// Modules installés (clés de `modulesEffectifs`, ModuleCatalog côté serveur) : un outil du portail qui n'est pas un
// module, ou un ancien package resté sur une affectation, est refusé par le serveur (« Module invalide. »).
const estModule = (pkg) => !modulesEffectifs.value || Object.hasOwn(modulesEffectifs.value, pkg)

const packageNames = computed(() => {
  const realPackages = (tools || [])
      .map((bundle) => bundle?.urlSlug)
      .filter((pkg) => pkg && estModule(pkg))

  const fromDepartments = (props.personnel?.departements ?? [])
      .flatMap((department) => department?.packages ?? [])
      .filter(Boolean)

  return [...new Set([...realPackages, ...fromDepartments])]
})

const departments = computed(() => props.personnel?.departements ?? [])
const departmentKey = (department) => department.nouveau ? `nouveau-${department.departementId}` : String(department.id ?? department.departementId)

const hasPackage = (cible, packageName) => (cible?.packages ?? []).includes(packageName)
const hasPermission = (department, permissionName) => (department?.permissions ?? []).includes(permissionName)

const togglePackage = (cible, packageName, enabled) => {
  const packages = new Set(cible.packages ?? [])
  if (enabled) packages.add(packageName)
  else packages.delete(packageName)
  cible.packages = [...packages]
}

const changerPermissions = (cible, permissions) => {
  cible.permissions = permissions
  if (!permissions.includes('ROLE_RESP_PARCOURS') && 'responsableParcoursDiplomes' in cible) cible.responsableParcoursDiplomes = []
}

const hasValidParcoursDiplomes = (department) => Array.isArray(department.responsableParcoursDiplomes)
  && department.responsableParcoursDiplomes.length > 0
  && department.responsableParcoursDiplomes.every(iri => (department.diplomes ?? []).some(diplome => diplome.iri === iri))

// Rôles calculés : lus dans le catalogue, déduits de la catégorie et du prévisionnel, jamais cochés.
const rolesCalcules = computed(() => catalogue.value.filter(role => role.calcule))
const categorie = computed(() => props.personnel?.categorie ?? null)
const changerCategorie = (valeur) => { props.personnel.categorie = valeur ?? null }

// Ajout d'une affectation : elle n'est créée qu'à l'enregistrement (ajout de membre de la structure, contrôlé par
// StructureMembresVoter). Modules par défaut : ceux actifs sur l'établissement.
const ROLES_APRES_CREATION = {
  ROLE_CHEF_DEPARTEMENT: 'La direction se désigne depuis la fiche du département',
  ROLE_RESP_SERVICE: 'La direction se désigne depuis la fiche du service',
  ROLE_RESP_PARCOURS: 'Attribuable une fois l’affectation enregistrée',
}
const modulesParDefaut = () => modulesEffectifs.value
  ? packageNames.value.filter(pkg => pkg !== 'auth' && estModule(pkg) && moduleActif(pkg, modulesEffectifs.value))
  : []
const ajout = reactive({ departements: null, services: null })
const dejaAjoutes = (liste, cle) => new Set(liste.filter(a => a.nouveau).map(a => a[cle]))
const departementsProposes = computed(() => {
  const ajoutes = dejaAjoutes(departments.value, 'departementId')
  return props.departementsDisponibles.filter(d => !ajoutes.has(d.id)).map(d => ({ label: d.libelle, value: d.id }))
})
const servicesProposes = computed(() => {
  const ajoutes = dejaAjoutes(acces.value?.services ?? [], 'id')
  return props.servicesDisponibles.filter(s => !ajoutes.has(s.id)).map(s => ({ label: s.libelle, value: s.id }))
})
const ajouterDepartement = () => {
  const choix = props.departementsDisponibles.find(d => d.id === ajout.departements)
  if (!choix) return
  props.personnel.departements.push({
    nouveau: true, departementId: choix.id, libelle: choix.libelle, defaut: !departments.value.some(d => d.defaut),
    permissions: [], packages: modulesParDefaut(), diplomes: [], responsableParcoursDiplomes: [],
  })
  ajout.departements = null
  onglet.value = 'departements'
  sousOnglets.departements = `departement-nouveau-${choix.id}`
}
const ajouterService = () => {
  const choix = props.servicesDisponibles.find(s => s.id === ajout.services)
  if (!choix || !acces.value) return
  acces.value.services.push({ nouveau: true, id: choix.id, libelle: choix.libelle, permissions: [], packages: modulesParDefaut(), existe: false })
  ajout.services = null
  onglet.value = 'services'
  sousOnglets.services = `service-${choix.id}`
}

// Retrait : suppression de l'affectation au département (StructureMembresVoter, même règle que l'ajout), ni le compte
// ni le rattachement à l'établissement. Une affectation pas encore enregistrée est seulement ôtée de la liste.
const usersStore = useUsersStore()
const estSoiMeme = computed(() => props.personnel?.id != null && String(props.personnel.id) === String(usersStore.userId))
const messageRetrait = (departement) => [
  `Retirer ${props.personnel?.prenom ?? ''} ${props.personnel?.nom ?? ''} du département ${departement.libelle} ?`.replace(/\s+/g, ' '),
  'Ses rôles et modules dans ce département seront supprimés immédiatement.',
  departement.defaut ? 'C’est son département par défaut.' : '',
  estSoiMeme.value ? 'Il s’agit de votre propre compte : vous perdrez les droits que vous donne ce département.' : '',
].filter(Boolean).join(' ')
const retirerDepartement = (departement) => {
  if (departement.nouveau) {
    const index = props.personnel.departements.indexOf(departement)
    if (index !== -1) props.personnel.departements.splice(index, 1)
    return
  }
  emit('retirer-departement', departement)
}

// Départements : le département par défaut en premier.
const departementsTries = computed(() => [...departments.value].sort((a, b) => Number(!!b.defaut) - Number(!!a.defaut)))

/** Onglets de niveau ; chaque affectation est un sous-onglet (sans barre de sous-onglets s'il n'y en a qu'une). */
const niveaux = computed(() => {
  const liste = [
    { cle: 'etablissement', libelle: 'Établissement', distant: true, vide: '',
      affectations: acces.value ? [{ cle: 'etablissement', titre: 'Établissement', niveau: 'etablissement', cible: acces.value.etablissement }] : [] },
    { cle: 'services', libelle: 'Services', distant: true,
      vide: 'Aucune affectation de service.', ajout: 'services',
      affectations: (acces.value?.services ?? []).map(s => ({ cle: `service-${s.id}`, titre: s.libelle, niveau: 'service', cible: s })) },
    { cle: 'departements', libelle: 'Départements', distant: false, vide: 'Aucun département affecté.', ajout: 'departements',
      affectations: departementsTries.value.map(d => ({ cle: `departement-${departmentKey(d)}`, titre: d.libelle, niveau: 'departement', cible: d, departement: true })) },
  ]
  if (superAdmin.value) {
    liste.push({ cle: 'instance', libelle: 'Instance', distant: true, vide: '',
      affectations: acces.value ? [{ cle: 'instance', titre: 'Instance', niveau: 'instance', cible: acces.value.instance }] : [] })
  }
  return liste
})

const nbRoles = (niveau) => niveau.affectations.reduce((total, a) => total + (a.cible.permissions ?? []).length, 0)

// Indicateur « modifié » : empreinte de chaque niveau prise au chargement, comparée à l'état courant.
// Par affectation : une affectation retirée n'est plus comparée, une nouvelle compte comme modification.
const empreinte = (niveau) => Object.fromEntries(niveau.affectations.map(({ cle, cible }) =>
  [cle, JSON.stringify([cible.permissions ?? [], cible.packages ?? [], cible.defaut ?? null, cible.responsableParcoursDiplomes ?? null])]))
const empreintes = reactive({})
const prendreEmpreintes = (cles) => niveaux.value.filter(n => cles.includes(n.cle)).forEach(n => { empreintes[n.cle] = empreinte(n) })
const estModifie = (niveau) => empreintes[niveau.cle] !== undefined
  && Object.entries(empreinte(niveau)).some(([cle, valeur]) => empreintes[niveau.cle][cle] !== valeur)

// Onglet ouvert par défaut : le département par défaut s'il existe, sinon l'établissement.
const onglet = ref('etablissement')
const sousOnglets = reactive({})
const ouvrir = () => {
  const parDefaut = departments.value.find(d => d.defaut)
  onglet.value = parDefaut ? 'departements' : 'etablissement'
  for (const niveau of niveaux.value) sousOnglets[niveau.cle] = niveau.affectations[0]?.cle
}
watch(() => props.personnel, () => {
  Object.keys(empreintes).forEach(cle => delete empreintes[cle])
  prendreEmpreintes(['departements'])
  ouvrir()
}, { immediate: true })
watch(() => props.personnel?.acces, () => {
  prendreEmpreintes(['etablissement', 'services', 'instance'])
  for (const cle of ['etablissement', 'services', 'instance']) {
    sousOnglets[cle] = niveaux.value.find(n => n.cle === cle)?.affectations[0]?.cle
  }
})
// Après un retrait, le sous-onglet ouvert peut ne plus exister : ouvrir la première affectation restante.
watch(niveaux, (liste) => {
  for (const niveau of liste) {
    if (!niveau.affectations.some(a => a.cle === sousOnglets[niveau.cle])) sousOnglets[niveau.cle] = niveau.affectations[0]?.cle
  }
})

const closeDialog = () => emit('update:isVisible', false)
const hasInvalidParcours = computed(() => departments.value.some((department) =>
  hasPermission(department, 'ROLE_RESP_PARCOURS')
  && !hasValidParcoursDiplomes(department)
))
const save = () => {
  if (!hasInvalidParcours.value) emit('save')
}
</script>

<template>
  <Dialog
      :visible="props.isVisible"
      :modal="true"
      :closable="true"
      :draggable="false"
      :style="{ width: '92vw', maxWidth: '1140px' }"
      :breakpoints="{ '1199px': '95vw', '575px': '98vw' }"
      header="Droits et affectations"
      @update:visible="closeDialog"
  >
    <div v-if="!props.personnel" class="text-center py-5 text-muted-color">
      Aucun personnel sélectionné.
    </div>

    <div v-else class="flex flex-col gap-4">
      <!-- En-tête : identité et catégorie (attribut de la personne, d'où découlent les rôles calculés). -->
      <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-3" data-test="section-categorie">
        <div>
          <p class="m-0 text-xs font-bold uppercase tracking-wider text-muted-color">Gestion des accès</p>
          <h2 class="my-1 text-2xl font-semibold">{{ props.personnel.prenom }} {{ props.personnel.nom }}</h2>
          <p class="m-0 text-xs font-semibold uppercase text-muted-color">{{ props.personnel.numeroHarpege }}</p>
        </div>
        <div class="flex flex-col">
          <ValidatedInput
              :model-value="categorie"
              name="categorie-personnel"
              label="Catégorie"
              type="select"
              :options="CATEGORIES_PERSONNEL"
              placeholder="À renseigner"
              help-text="Un BIATSS ayant un prévisionnel sur l’année active est aussi enseignant."
              show-clear
              compact
              class="min-w-48"
              @update:model-value="changerCategorie"
          />
          <p class="m-0 text-xs text-muted-color">
            Rôles calculés, non attribuables :
            <span v-for="(role, index) in rolesCalcules" :key="role.role">{{ role.label }}<span v-if="index < rolesCalcules.length - 1">, </span></span>
          </p>
        </div>
      </div>

      <Tabs v-model:value="onglet">
        <TabList>
          <Tab v-for="niveau in niveaux" :key="niveau.cle" :value="niveau.cle" :data-test="`onglet-${niveau.cle}`">
            <span class="inline-flex items-center gap-2">
              {{ niveau.libelle }}
              <Badge :value="nbRoles(niveau)" :severity="nbRoles(niveau) ? 'primary' : 'secondary'" size="small" :data-test="`badge-${niveau.cle}`" />
              <span v-if="estModifie(niveau)" class="text-xs text-orange-500" :data-test="`modifie-${niveau.cle}`">
                <i class="pi pi-circle-fill text-[0.4rem] align-middle" aria-hidden="true" /> modifié
              </span>
            </span>
          </Tab>
        </TabList>
        <TabPanels>
          <TabPanel v-for="niveau in niveaux" :key="niveau.cle" :value="niveau.cle" :data-test="`panneau-${niveau.cle}`">
            <SimpleSkeleton v-if="niveau.distant && props.accesLoading" />
            <div v-else-if="niveau.distant && props.accesError" class="flex flex-col items-center gap-2">
              <ErrorState
                  compact
                  :show-navigation="false"
                  message="Les habilitations d’établissement et de service n’ont pas pu être chargées."
              />
              <Button label="Réessayer" icon="pi pi-refresh" severity="secondary" text @click="emit('retry')" />
            </div>
            <template v-else>
            <div v-if="niveau.ajout" class="flex flex-col sm:flex-row sm:items-end gap-2 mb-3" :data-test="`ajout-${niveau.ajout}`">
              <ValidatedInput
                  v-model="ajout[niveau.ajout]"
                  :name="`ajout-${niveau.ajout}`"
                  :label="niveau.ajout === 'departements' ? 'Ajouter à un département' : 'Ajouter à un service'"
                  type="select"
                  :options="niveau.ajout === 'departements' ? departementsProposes : servicesProposes"
                  placeholder="Choisir"
                  filter
                  compact
                  class="min-w-64"
              />
              <Button
                  :label="niveau.ajout === 'departements' ? 'Ajouter à un département' : 'Ajouter à un service'"
                  icon="pi pi-plus"
                  severity="secondary"
                  :disabled="!ajout[niveau.ajout]"
                  :data-test="`bouton-ajout-${niveau.ajout}`"
                  @click="niveau.ajout === 'departements' ? ajouterDepartement() : ajouterService()"
              />
            </div>
            <Message v-if="niveau.affectations.length === 0" severity="secondary" :closable="false" data-test="vide">
              {{ niveau.vide || 'Aucune habilitation à ce niveau.' }}
            </Message>

            <Tabs v-else v-model:value="sousOnglets[niveau.cle]">
              <TabList v-if="niveau.affectations.length > 1 || niveau.affectations.some(a => a.cible.nouveau)">
                <Tab v-for="affectation in niveau.affectations" :key="affectation.cle" :value="affectation.cle" :data-test="`sous-onglet-${affectation.cle}`">
                  <span class="inline-flex items-center gap-2">
                    <i v-if="affectation.cible.defaut" class="pi pi-star-fill text-xs text-primary" aria-label="Département par défaut" />
                    {{ affectation.titre }}
                    <Tag v-if="affectation.cible.nouveau" value="nouveau" severity="info" />
                    <Badge v-if="(affectation.cible.permissions ?? []).length" :value="affectation.cible.permissions.length" severity="secondary" size="small" />
                  </span>
                </Tab>
              </TabList>
              <TabPanels class="px-0!">
                <TabPanel v-for="affectation in niveau.affectations" :key="affectation.cle" :value="affectation.cle">
                  <div class="flex flex-col gap-4" :data-test="`affectation-${affectation.cle}`">
                    <Message v-if="affectation.cible.nouveau" severity="info" :closable="false">
                      Nouvelle affectation : elle sera créée à l’enregistrement.
                    </Message>
                    <Message v-if="affectation.niveau === 'etablissement' && !affectation.cible.existe" severity="info" :closable="false">
                      Pas encore rattaché à l’établissement : enregistrer un rôle ou un module crée le rattachement.
                    </Message>

                    <div v-if="affectation.departement" class="flex flex-wrap items-center justify-between gap-2">
                      <div class="flex items-center gap-2">
                        <!-- Exception ValidatedInput : matrice d'accès (cases par affectation, module et rôle), modèle calculé par fonctions. -->
                        <Checkbox :input-id="`default-${affectation.cle}`" v-model="affectation.cible.defaut" :binary="true" />
                        <label class="text-sm font-medium" :for="`default-${affectation.cle}`">Département par défaut</label>
                      </div>
                      <Button
                          v-if="affectation.cible.nouveau"
                          label="Ne pas ajouter"
                          icon="pi pi-times"
                          severity="secondary"
                          text
                          size="small"
                          :data-test="`annuler-${affectation.cle}`"
                          @click="retirerDepartement(affectation.cible)"
                      />
                      <ButtonDelete
                          v-else
                          label="Retirer du département"
                          :tooltip="`Retirer du département ${affectation.titre}`"
                          :message="messageRetrait(affectation.cible)"
                          :disabled="props.isSaving"
                          :data-test="`retrait-${affectation.cle}`"
                          @confirm-delete="retirerDepartement(affectation.cible)"
                      />
                    </div>

                    <div v-if="affectation.niveau !== 'service'" class="flex flex-wrap gap-2">
                      <div
                          v-for="pkg in packageNames"
                          :key="`${affectation.cle}-${pkg}`"
                          class="inline-flex items-center gap-2 rounded-lg border border-surface-200 dark:border-surface-700 px-3 py-1.5"
                      >
                        <!-- Exception ValidatedInput : matrice d'accès (cases par affectation, module et rôle), modèle calculé par fonctions. -->
                        <Checkbox
                            :input-id="`package-${affectation.cle}-${pkg}`"
                            :model-value="hasPackage(affectation.cible, pkg)"
                            :binary="true"
                            @update:model-value="togglePackage(affectation.cible, pkg, $event)"
                        />
                        <label :for="`package-${affectation.cle}-${pkg}`" class="cursor-pointer">
                          <ApplicationBadge :app="pkg" size="xs" show-dot />
                        </label>
                      </div>
                    </div>

                    <HabilitationRoles
                        :catalogue="catalogue"
                        :niveau="affectation.niveau"
                        :permissions="affectation.cible.permissions ?? []"
                        :modules-effectifs="modulesEffectifs"
                        :peut-attribuer-reserves="superAdmin"
                        :bloques="affectation.cible.nouveau ? ROLES_APRES_CREATION : {}"
                        :id-prefix="`role-${affectation.cle}`"
                        @update:permissions="changerPermissions(affectation.cible, $event)"
                    >
                      <!-- Diplômes du responsable de parcours : juste sous la case du rôle, s'il est coché. -->
                      <template #detail-role="{ role, coche }">
                        <div v-if="affectation.departement && role.role === 'ROLE_RESP_PARCOURS' && coche" class="mt-1 mb-2 pl-1" data-test="parcours-diplomes">
                          <label :for="`parcours-diplome-${affectation.cle}`" class="block mb-1 text-sm font-medium">
                            Diplômes du responsable de parcours (au moins un)
                          </label>
                          <!-- Exception ValidatedInput : matrice d'accès (cases par affectation, module et rôle), modèle calculé par fonctions. -->
                          <MultiSelect
                              :input-id="`parcours-diplome-${affectation.cle}`"
                              v-model="affectation.cible.responsableParcoursDiplomes"
                              :options="affectation.cible.diplomes ?? []"
                              option-label="libelle"
                              option-value="iri"
                              placeholder="Sélectionner les diplômes"
                              display="chip"
                              class="w-full"
                              :invalid="!hasValidParcoursDiplomes(affectation.cible)"
                              filter
                          />
                          <small v-if="!(affectation.cible.diplomes ?? []).length" class="text-orange-600" data-test="parcours-avertissement">
                            Aucun diplôme dans ce département : ce rôle ne peut pas être attribué.
                          </small>
                          <small v-else-if="!hasValidParcoursDiplomes(affectation.cible)" class="text-orange-600" data-test="parcours-avertissement">
                            Choisissez au moins un diplôme pour enregistrer ce rôle.
                          </small>
                        </div>
                      </template>
                    </HabilitationRoles>
                  </div>
                </TabPanel>
              </TabPanels>
            </Tabs>
            </template>
          </TabPanel>
        </TabPanels>
      </Tabs>

      <div class="flex flex-wrap justify-end gap-2 border-t border-surface-300 pt-4">
        <div v-if="superAdmin && props.mcpActif" class="mr-auto">
          <ButtonDelete
            label="Révoquer les jetons MCP"
            tooltip="Révoquer tous les jetons MCP de cette personne"
            :message="`Révoquer tous les jetons MCP de ${props.personnel.prenom} ${props.personnel.nom} ? Ses clients perdront l’accès immédiatement.`"
            :disabled="props.isSaving"
            data-test="revoquer-jetons"
            @confirm-delete="emit('revoquer-jetons')"
          />
        </div>
        <Button label="Annuler" severity="secondary" text @click="closeDialog" />
        <Button label="Enregistrer" icon="pi pi-save" :loading="props.isSaving" :disabled="hasInvalidParcours || props.accesLoading" @click="save" />
      </div>
    </div>
  </Dialog>
</template>
