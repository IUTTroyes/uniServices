<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { getPersonnelLdapService, createPersonnelService } from '@requests'
import { ValidatedInput, validationRules } from '@components'
import { CATEGORIES_PERSONNEL } from '@utils'

const props = defineProps({
  isVisible: Boolean,
})

const emit = defineEmits(['update:isVisible', 'created'])

const emptyForm = () => ({
  nom: '',
  prenom: '',
  username: '',
  mailUniv: '',
  numeroHarpege: null,
  categorie: null,
})

const form = reactive(emptyForm())
const isSaving = ref(false)
const isSearching = ref(false)
const errorMessage = ref('')
const infoMessage = ref('')
// 'recherche' : saisie du code RH + interrogation LDAP ; 'formulaire' : saisie / validation des champs
const step = ref('recherche')
const fromLdap = ref(false)

watch(() => props.isVisible, (visible) => {
  if (visible) {
    Object.assign(form, emptyForm())
    errorMessage.value = ''
    infoMessage.value = ''
    formErrors.value = {}
    step.value = 'recherche'
    fromLdap.value = false
  }
})

const manualMode = () => {
  fromLdap.value = false
  step.value = 'formulaire'
}

const searchLdap = async () => {
  const code = String(form.numeroHarpege ?? '').trim()
  if (!code) return

  isSearching.value = true
  errorMessage.value = ''
  infoMessage.value = ''

  try {
    const data = await getPersonnelLdapService(code)
    form.nom = data.nom ?? ''
    form.prenom = data.prenom ?? ''
    form.username = data.login ?? ''
    form.mailUniv = data.mail ?? ''
    fromLdap.value = true
    infoMessage.value = 'Personnel trouvé dans le LDAP. Vérifiez les informations avant de valider.'
    step.value = 'formulaire'
  } catch (error) {
    const status = error?.response?.status
    if (status === 409) {
      // Doublon : on reste sur la recherche, la création est impossible
      errorMessage.value = error.response.data?.message ?? 'Un personnel existe déjà avec ce code RH.'
      return
    }
    infoMessage.value = status === 404
      ? 'Aucun personnel trouvé dans le LDAP pour ce code RH : saisie manuelle.'
      : 'Le LDAP est indisponible : saisie manuelle.'
    fromLdap.value = false
    step.value = 'formulaire'
  } finally {
    isSearching.value = false
  }
}

const formErrors = ref({})
const handleValidation = (field, result) => {
  formErrors.value = { ...formErrors.value, [field]: result.isValid ? null : result.errorMessage }
}
const isValid = computed(() => Object.values(formErrors.value).every(error => error === null))

const closeDialog = () => emit('update:isVisible', false)

const submit = async () => {
  if (!isValid.value) return

  isSaving.value = true
  errorMessage.value = ''

  try {
    const payload = {
      nom: form.nom.trim(),
      prenom: form.prenom.trim(),
      username: form.username.trim(),
      mailUniv: form.mailUniv.trim(),
      numeroHarpege: form.numeroHarpege === null || form.numeroHarpege === '' ? null : Number(form.numeroHarpege),
      categorie: form.categorie ?? null,
    }
    emit('created', await createPersonnelService(payload))
    closeDialog()
  } catch {
    // Erreur (violations comprises) affichée par apiCall.
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <Dialog
    :visible="isVisible"
    modal
    header="Nouveau personnel"
    :style="{ width: '32rem' }"
    @update:visible="closeDialog"
  >
    <form v-if="step === 'recherche'" class="flex flex-col gap-4" @submit.prevent="searchLdap">
      <Message v-if="errorMessage" severity="error" :closable="false">{{ errorMessage }}</Message>
      <p class="m-0 text-sm text-muted-color">
        Saisissez le code RH du personnel : ses informations seront recherchées dans le LDAP.
      </p>
      <ValidatedInput
        v-model="form.numeroHarpege"
        name="numeroHarpegeRecherche"
        label="Code RH"
        type="number"
        :input-attrs="{ useGrouping: false, autofocus: true }"
        compact
      />
      <div class="flex justify-between gap-2 mt-2">
        <Button label="Saisie manuelle" severity="secondary" text type="button" @click="manualMode" />
        <div class="flex gap-2">
          <Button label="Annuler" severity="secondary" text type="button" @click="closeDialog" />
          <Button label="Rechercher" icon="pi pi-search" type="submit" :loading="isSearching" :disabled="!form.numeroHarpege" />
        </div>
      </div>
    </form>

    <form v-else class="flex flex-col gap-4" @submit.prevent="submit">
      <Message v-if="infoMessage" :severity="fromLdap ? 'success' : 'warn'" :closable="false">{{ infoMessage }}</Message>
      <Message v-if="errorMessage" severity="error" :closable="false">{{ errorMessage }}</Message>

      <ValidatedInput
        v-model="form.nom"
        name="nom"
        label="Nom"
        type="text"
        :rules="[validationRules.required]"
        compact
        @validation="result => handleValidation('nom', result)"
      />
      <ValidatedInput
        v-model="form.prenom"
        name="prenom"
        label="Prénom"
        type="text"
        :rules="[validationRules.required]"
        compact
        @validation="result => handleValidation('prenom', result)"
      />
      <ValidatedInput
        v-model="form.username"
        name="username"
        label="Login"
        type="text"
        :rules="[validationRules.required]"
        compact
        @validation="result => handleValidation('username', result)"
      />
      <ValidatedInput
        v-model="form.mailUniv"
        name="mailUniv"
        label="Mail Univ"
        type="email"
        :rules="[validationRules.required, validationRules.email]"
        compact
        @validation="result => handleValidation('mailUniv', result)"
      />
      <ValidatedInput
        v-model="form.numeroHarpege"
        name="numeroHarpege"
        label="Code RH"
        type="number"
        :input-attrs="{ useGrouping: false }"
        :disabled="fromLdap"
        compact
      />
      <ValidatedInput
        v-model="form.categorie"
        name="categorie"
        label="Catégorie"
        type="select"
        :options="CATEGORIES_PERSONNEL"
        placeholder="À renseigner"
        help-text="Enseignant ou BIATSS : détermine les rôles calculés (un BIATSS avec un prévisionnel est aussi enseignant)."
        show-clear
        compact
      />

      <div class="flex justify-end gap-2 mt-2">
        <Button label="Retour" severity="secondary" text type="button" @click="step = 'recherche'" />
        <Button label="Annuler" severity="secondary" text type="button" @click="closeDialog" />
        <Button label="Créer" icon="pi pi-plus" type="submit" :loading="isSaving" :disabled="!isValid" />
      </div>
    </form>
  </Dialog>
</template>
