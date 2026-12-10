<script setup>
import { computed } from 'vue'
import { tools } from '@config/uniServices.js'
import { ApplicationBadge, ValidatedInput } from '@components'
import { CATEGORIES_PERSONNEL } from '@utils'
import { IUT_DIRECTION_ROLES, setIutDirectionRole } from '@utils/roleCatalog'

const props = defineProps({
  isVisible: Boolean,
  personnel: Object,
  permissionCatalog: {
    type: Object,
    default: () => ({})
  }
})

const emit = defineEmits(['update:isVisible', 'save'])

const packageNames = computed(() => {
  const realPackages = (tools || [])
      .map((bundle) => bundle?.urlSlug)
      .filter(Boolean)

  const fromDepartments = (props.personnel?.departements ?? [])
      .flatMap((department) => department?.packages ?? [])
      .filter(Boolean)

  return [...new Set([...realPackages, ...fromDepartments])]
})

const departmentCatalog = computed(() => Object.fromEntries(Object.entries(props.permissionCatalog ?? {})
  .map(([pkg, roles]) => [pkg, roles.filter(role => !role.calcule && !IUT_DIRECTION_ROLES.includes(role.role))])
  .filter(([, roles]) => roles.length)))
const permissionPackageNames = computed(() => Object.keys(departmentCatalog.value))
const institutionRoles = computed(() => Object.values(props.permissionCatalog ?? {}).flat().filter(role => IUT_DIRECTION_ROLES.includes(role.role)))
const hasInstitutionRole = (role) => departments.value.length > 0 && departments.value.every(department => (department.permissions ?? []).includes(role))
const hasPartialInstitutionRole = role => departments.value.some(department => (department.permissions ?? []).includes(role)) && !hasInstitutionRole(role)
const toggleInstitutionRole = (role, enabled) => {
  setIutDirectionRole(departments.value, role, enabled)
}
const departments = computed(() => props.personnel?.departements ?? [])
const SUPER_ADMIN_ROLE = 'SUPER_ADMIN'
const isPersonnelSuperAdmin = computed(() =>
  departments.value.some((department) => (department?.permissions ?? []).includes(SUPER_ADMIN_ROLE))
)

const departmentKey = (department) => String(department.id ?? department.departementId)

const hasPackage = (department, packageName) => (department?.packages ?? []).includes(packageName)
const hasPermission = (department, permissionName) => (department?.permissions ?? []).includes(permissionName)

const togglePackage = (department, packageName, enabled) => {
  const packages = new Set(department.packages ?? [])
  if (enabled) packages.add(packageName)
  else packages.delete(packageName)
  department.packages = [...packages]
}

const togglePermission = (department, permissionName, enabled) => {
  const permissions = new Set(department.permissions ?? [])
  if (enabled) permissions.add(permissionName)
  else permissions.delete(permissionName)
  department.permissions = [...permissions]
  if (permissionName === 'ROLE_RESP_PARCOURS' && !enabled) department.responsableParcoursDiplomes = []
}

const becomeSuperAdminAllDepartments = () => {
  departments.value.forEach((department) => {
    const permissions = new Set(department.permissions ?? [])
    permissions.add(SUPER_ADMIN_ROLE)
    department.permissions = [...permissions]
  })
}

const hasValidParcoursDiplomes = (department) => Array.isArray(department.responsableParcoursDiplomes)
  && department.responsableParcoursDiplomes.length > 0
  && department.responsableParcoursDiplomes.every(iri => (department.diplomes ?? []).some(diplome => diplome.iri === iri))

// Comme les affectations, la catégorie est modifiée sur l'objet édité puis enregistrée par la vue parente.
const changerCategorie = (categorie) => { props.personnel.categorie = categorie ?? null }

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

    <div v-else class="flex flex-col gap-4 card">
      <div class="card-header flex flex-row justify-between items-center">
        <div>
          <p class="m-0 text-xs font-bold uppercase tracking-wider text-muted-color">Gestion des accès</p>
          <h2 class="my-1 text-2xl font-semibold"><i v-if="isPersonnelSuperAdmin" class="pi pi-crown text-yellow-500 bg-yellow-500/10 border-2 p-2 rounded-full font-bold! mr-2" />{{ props.personnel.prenom }} {{ props.personnel.nom }}</h2>
          <p class="m-0 text-xs font-semibold uppercase text-muted-color">{{ props.personnel.numeroHarpege }}</p>
          <!-- Attribut de la personne : Enseignant / BIATSS sont des rôles calculés, pas des habilitations. -->
          <ValidatedInput
              :model-value="props.personnel.categorie ?? null"
              name="categorie-personnel"
              label="Catégorie"
              type="select"
              :options="CATEGORIES_PERSONNEL"
              placeholder="À renseigner"
              help-text="Un BIATSS ayant un prévisionnel sur l’année active est aussi enseignant."
              show-clear
              compact
              class="mt-3 max-w-xs"
              @update:model-value="changerCategorie"
          />
        </div>
        <Button
            label="Déclarer SUPER_ADMIN"
            icon="pi pi-shield"
            severity="primary"
            size="small"
            :disabled="departments.length === 0"
            @click="becomeSuperAdminAllDepartments"
        />
      </div>

      <Fieldset v-if="institutionRoles.length" legend="Fonctions de direction de l’IUT">
        <p class="text-sm text-muted-color mt-0">Chaque fonction sélectionnée est activée sur tous les départements auxquels cette personne est rattachée.</p>
        <div v-for="role in institutionRoles" :key="role.role" class="flex items-center gap-2">
          <!-- Exception ValidatedInput : matrice de droits (cases calculées par rôle et département). -->
          <Checkbox :input-id="`institution-${role.role}`" :binary="true" :disabled="departments.length === 0"
                    :model-value="hasInstitutionRole(role.role)"
                    :indeterminate="hasPartialInstitutionRole(role.role)"
                    @update:model-value="toggleInstitutionRole(role.role, $event)" />
          <label :for="`institution-${role.role}`">{{ role.label }}</label>
        </div>
      </Fieldset>

      <Message v-if="departments.length === 0" severity="warn" class="mb-4" icon="pi pi-exclamation-triangle">
        Aucun département affecté.
      </Message>

      <div v-else class="card-body">
        <Tabs :value="departmentKey(departments[0])">
          <TabList>
            <Tab
                v-for="department in departments"
                :key="departmentKey(department)"
                :value="departmentKey(department)"
            >
              {{ department.libelle }}
            </Tab>
          </TabList>

          <TabPanels>
            <TabPanel
                v-for="department in departments"
                :key="departmentKey(department)"
                :value="departmentKey(department)"
            >
              <div class="flex flex-col gap-4">
                <div class="mb-1 flex items-start justify-between gap-4">
                  <div>
                    <p class="m-0! text-xs font-bold uppercase text-muted-color">Département</p>
                    <h4 class="m-0! text-lg font-semibold">{{ department.libelle }}</h4>
                  </div>

                  <div class="flex items-center gap-2 rounded-full border border-surface-300 px-3 py-1.5">
                    <label class="text-sm font-medium" :for="`default-${departmentKey(department)}`">Défaut</label>
                    <!-- Exception ValidatedInput : matrice d'accès (cases par département, module et rôle), modèle calculé par fonctions. -->
                    <Checkbox
                        :id="`default-${departmentKey(department)}`"
                        v-model="department.defaut"
                        :binary="true"
                    />
                  </div>
                </div>

                <Fieldset>
                  <template #legend>
                    <div class="flex items-center pl-2">
                      <i class="pi pi-box bg-primary-400/20 rounded-full p-4 text-primary-500"/>
                      <div class="flex flex-col">
                        <span class="font-bold px-2 capitalize">Packages actifs</span>
                        <em class="text-muted-color px-2">Accès aux applications</em>
                      </div>
                    </div>
                  </template>
                  <div class="flex flex-wrap gap-3">
                    <div
                        v-for="pkg in packageNames"
                        :key="`${departmentKey(department)}-${pkg}`"
                        class="inline-flex items-center gap-2 rounded-lg border border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-800 px-3 py-1.5"
                    >
                      <!-- Exception ValidatedInput : matrice d'accès (cases par département, module et rôle), modèle calculé par fonctions. -->
                      <Checkbox
                          :input-id="`package-${departmentKey(department)}-${pkg}`"
                          :model-value="hasPackage(department, pkg)"
                          :binary="true"
                          @update:model-value="togglePackage(department, pkg, $event)"
                      />
                      <label :for="`package-${departmentKey(department)}-${pkg}`" class="cursor-pointer">
                        <ApplicationBadge :app="pkg" size="xs" show-dot />
                      </label>
                    </div>
                  </div>
                </Fieldset>

                <Fieldset>
                  <template #legend>
                    <div class="flex items-center pl-2">
                      <i class="pi pi-key bg-primary-400/20 rounded-full p-4 text-primary-500"/>
                      <div class="flex flex-col">
                        <span class="font-bold px-2 capitalize">Rôles</span>
                        <em class="text-muted-color px-2">Affectation des rôles par département</em>
                      </div>
                    </div>
                  </template>
                  <div v-if="Object.keys(props.permissionCatalog || {}).length === 0" class="text-sm text-muted-color">
                    Aucun catalogue de rôles disponible.
                  </div>
                  <div v-else>
                    <div v-for="pkg in permissionPackageNames" :key="pkg" class="mt-3 first:mt-0">
                      <p class="mb-2 text-xs font-bold uppercase text-muted-color">{{ pkg }}</p>
                      <div class="flex flex-wrap gap-3">
                        <div
                            v-for="role in (departmentCatalog[pkg] ?? [])"
                            :key="`${departmentKey(department)}-${role.role}`"
                            class="inline-flex items-center gap-2 rounded-full border border-surface-300 bg-surface-0 px-3 py-1.5"
                        >
                          <!-- Exception ValidatedInput : matrice d'accès (cases par département, module et rôle), modèle calculé par fonctions. -->
                          <Checkbox
                              :input-id="`permission-${departmentKey(department)}-${role.role}`"
                              :model-value="hasPermission(department, role.role)"
                              :binary="true"
                              @update:model-value="togglePermission(department, role.role, $event)"
                          />
                          <label :for="`permission-${departmentKey(department)}-${role.role}`">{{ role.label || role.role }}</label>
                        </div>
                      </div>
                    </div>
                  </div>
                </Fieldset>
                <Fieldset v-if="hasPermission(department, 'ROLE_RESP_PARCOURS')" legend="Diplômes du responsable de parcours">
                  <label :for="`parcours-diplome-${departmentKey(department)}`" class="block mb-2 text-sm">
                    Sélectionnez au moins un diplôme de ce département
                  </label>
                  <!-- Exception ValidatedInput : matrice d'accès (cases par département, module et rôle), modèle calculé par fonctions. -->
                  <MultiSelect
                      :input-id="`parcours-diplome-${departmentKey(department)}`"
                      v-model="department.responsableParcoursDiplomes"
                      :options="department.diplomes ?? []"
                      option-label="libelle"
                      option-value="iri"
                      placeholder="Sélectionner les diplômes"
                      display="chip"
                      class="w-full"
                      :invalid="!hasValidParcoursDiplomes(department)"
                      filter
                  />
                  <Message v-if="!(department.diplomes ?? []).length" severity="warn" class="mt-2">
                    Aucun diplôme dans ce département : ce rôle ne peut pas être attribué.
                  </Message>
                </Fieldset>
              </div>
            </TabPanel>
          </TabPanels>
        </Tabs>
      </div>

      <div class="mt-2 flex flex-wrap justify-end gap-2 border-t border-surface-300 pt-4">
        <Button label="Annuler" severity="secondary" text @click="closeDialog" />
        <Button label="Enregistrer" icon="pi pi-save" :disabled="hasInvalidParcours" @click="save" />
      </div>
    </div>
  </Dialog>
</template>
