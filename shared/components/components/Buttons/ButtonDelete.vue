<script setup>
import { useConfirm } from 'primevue/useconfirm'

const props = defineProps({
  'tooltip': {
    type: String,
    required: true
  },
  'label': {
    type: String,
    required: false,
    default: ''
  },
  'message': {
    type: String,
    required: false,
    default: 'Êtes-vous sûr de vouloir supprimer cet élément ?'
  }
})

const emit = defineEmits(['confirm-delete'])

const confirm = useConfirm()

const showConfirmDialog = () => {
  confirm.require({
    message: props.message,
    header: 'Confirmation de suppression',
    icon: 'pi pi-exclamation-triangle',
    rejectProps: {
      label: 'Annuler',
      severity: 'secondary',
      outlined: true
    },
    acceptProps: {
      label: 'Confirmer',
      severity: 'danger'
    },
    accept: () => {
      emit('confirm-delete')
    }
  })
}
</script>

<template>
  <Button icon="pi pi-trash"
          outlined
          severity="danger"
          rounded
          v-tooltip.bottom="tooltip"
          :aria-label="tooltip"
          class="mr-2"
          @click="showConfirmDialog"
          :label="label"
           />
</template>

<style scoped>

</style>
