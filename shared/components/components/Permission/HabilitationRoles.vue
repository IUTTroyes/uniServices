<script setup>
import { computed, ref } from 'vue'
import { grouperRolesParNiveau, moduleActif, rolesCouverts, rolesInclus } from '@utils/roleCatalog'
import { resumeRole } from '@utils/aideAcces'

/**
 * Rôles attribuables à un niveau (instance, établissement, service ou département), regroupés par fonction métier.
 * Un rôle inclus par un rôle coché apparaît couvert ; un rôle réservé ou d'un module inactif reste visible mais
 * désactivé, avec la raison. Ces règles guident l'écran : le serveur applique les siennes à l'enregistrement.
 */
const props = defineProps({
  /** Catalogue serveur (`/api/security/permissions`), liste ou objet par module. */
  catalogue: { type: [Array, Object], default: () => [] },
  niveau: { type: String, required: true },
  permissions: { type: Array, default: () => [] },
  /** `{ cleModule: bool }` de l'établissement ; null : modules considérés actifs. */
  modulesEffectifs: { type: Object, default: null },
  /** Faux pour qui n'attribue pas les rôles réservés au super administrateur. */
  peutAttribuerReserves: { type: Boolean, default: true },
  /** Vrai pour la direction d'une structure, qui n'attribue pas les rôles de `reserveDirection`. */
  restreindreDirection: { type: Boolean, default: false },
  /** Rôles à ne pas proposer à cet endroit (ex. ROLE_RESP_PARCOURS hors gestion des accès). */
  exclure: { type: Array, default: () => [] },
  /** Rôles visibles mais désactivés à cet endroit : `{ rôle: raison }`. */
  bloques: { type: Object, default: () => ({}) },
  idPrefix: { type: String, default: 'role' },
})

const emit = defineEmits(['update:permissions'])

const liste = computed(() => Array.isArray(props.catalogue) ? props.catalogue : Object.values(props.catalogue ?? {}).flat())
const libelle = (code) => liste.value.find(r => r.role === code)?.label ?? code
const groupes = computed(() => grouperRolesParNiveau(liste.value, [props.niveau], r => !props.exclure.includes(r.role))[0]?.groupes ?? [])
const couverts = computed(() => rolesCouverts(props.permissions, liste.value))

const raisonBlocage = (role) => {
  if (props.bloques[role.role] && !props.permissions.includes(role.role)) return props.bloques[role.role]
  if (!moduleActif(role.package, props.modulesEffectifs)) return 'Module non activé sur l’établissement'
  if (role.reserveSuperAdmin && !props.peutAttribuerReserves) return 'Attribué par le super administrateur'
  if (role.reserveDirection && props.restreindreDirection) return 'Attribué par le super administrateur ou l’administrateur de l’établissement'
  return null
}
// Groupes repliables : ouverts au montage s'ils contiennent un rôle coché (ou couvert), et toujours Direction.
// L'état est figé ensuite, pour qu'un groupe ne se replie pas sous la main quand on décoche son dernier rôle.
const ouvertsAuMontage = new Set(groupes.value
  .filter(g => g.cle === 'direction' || g.roles.some(r => props.permissions.includes(r.role) || couverts.value.has(r.role)))
  .map(g => g.cle))
const replies = ref({})
const estReplie = (groupe) => replies.value[groupe.cle] ?? !ouvertsAuMontage.has(groupe.cle)
const nbCoches = (groupe) => groupe.roles.filter(r => props.permissions.includes(r.role)).length

const groupeInactif = (groupe) => groupe.roles.every(role => !moduleActif(role.package, props.modulesEffectifs))
const inclut = (role) => (role.inheritedRoles ?? []).map(libelle).join(', ')

const coche = (code) => props.permissions.includes(code) || couverts.value.has(code)

// Cocher un rôle retire ceux qu'il inclut déjà : la liste enregistrée reste sans doublon d'héritage.
const basculer = (code, actif) => {
  const suivants = new Set(props.permissions)
  if (actif) {
    suivants.add(code)
    for (const inclus of rolesInclus(code, liste.value)) suivants.delete(inclus)
  } else {
    suivants.delete(code)
  }
  emit('update:permissions', [...suivants])
}
</script>

<template>
  <div class="flex flex-col gap-2" data-test="habilitation-roles">
    <p v-if="groupes.length === 0" class="m-0 text-sm text-muted-color">Aucun rôle ne s’attribue à ce niveau.</p>
    <Panel
        v-for="groupe in groupes"
        :key="groupe.cle"
        toggleable
        :collapsed="estReplie(groupe)"
        :class="{ 'opacity-60': groupeInactif(groupe) }"
        :data-test="`groupe-${groupe.cle}`"
        :data-replie="estReplie(groupe)"
        @update:collapsed="replies[groupe.cle] = $event"
    >
      <template #header>
        <span class="text-xs font-bold uppercase text-muted-color">
          {{ groupe.libelle }}
          <span v-if="nbCoches(groupe)" class="ml-1 normal-case">({{ nbCoches(groupe) }})</span>
          <span v-if="groupeInactif(groupe)" class="ml-2 normal-case font-normal">— module non activé sur l’établissement</span>
        </span>
      </template>
      <div class="flex flex-wrap gap-2">
        <template v-for="role in groupe.roles" :key="role.role">
        <div
            class="inline-flex items-start gap-2 rounded-lg border border-surface-300 dark:border-surface-600 bg-surface-0 dark:bg-surface-800 px-3 py-1.5"
            :data-test="`role-${role.role}`"
        >
          <!-- Exception ValidatedInput : matrice d'accès (une case par rôle), modèle calculé par fonctions. -->
          <Checkbox
              :input-id="`${idPrefix}-${role.role}`"
              :model-value="coche(role.role)"
              :binary="true"
              :disabled="couverts.has(role.role) || !!raisonBlocage(role)"
              class="mt-0.5"
              @update:model-value="basculer(role.role, $event)"
          />
          <div class="flex flex-col">
            <label :for="`${idPrefix}-${role.role}`" class="text-sm">
              {{ role.label || role.role }}
              <i
                  v-if="resumeRole(role.role)"
                  v-tooltip.top="resumeRole(role.role)"
                  class="pi pi-info-circle ml-1 text-xs text-muted-color"
                  :aria-label="resumeRole(role.role)"
              />
            </label>
            <small v-if="couverts.has(role.role)" class="text-muted-color" data-test="couvert">
              Inclus par {{ couverts.get(role.role) }}
            </small>
            <small v-else-if="raisonBlocage(role)" class="text-muted-color" data-test="bloque">{{ raisonBlocage(role) }}</small>
          </div>
        </div>
        <!-- Précision propre à un rôle (ex. diplômes du responsable de parcours), juste sous sa case. -->
        <div v-if="$slots['detail-role']" class="basis-full empty:hidden" :data-test="`detail-${role.role}`">
          <slot name="detail-role" :role="role" :coche="props.permissions.includes(role.role)" />
        </div>
        </template>
      </div>
    </Panel>
  </div>
</template>
