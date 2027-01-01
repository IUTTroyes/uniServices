<script setup>
import { initializeToast } from '@helpers/toast.js'
import Toast from 'primevue/toast'
import { watch } from 'vue'
import { useRoute } from 'vue-router'
import { useAccessibiliteStore, useUsersStore } from '@stores'
import LienEvitement from '@components/components/Accessibilite/LienEvitement.vue'
import PanneauAccessibilite from '@components/components/Accessibilite/PanneauAccessibilite.vue'

initializeToast()

const route = useRoute()
const userStore = useUsersStore()
const accessibilite = useAccessibiliteStore()

watch(
  () => (userStore.userId ? `${userStore.userType}:${userStore.userId}` : null),
  compte => accessibilite.synchroniser(compte),
  { immediate: true },
)
</script>

<template>
  <LienEvitement />
  <Toast />
  <ConfirmDialog></ConfirmDialog>
  <router-view />
  <PanneauAccessibilite :bouton-flottant="Boolean(route.meta.public)" />
</template>

<style scoped></style>
