<script setup>
import { HeaderComponent } from '@components';
import TauxGratificationCard from '../../components/TauxGratificationCard.vue';
</script>

<template>
  <div class="space-y-6">
    <HeaderComponent
      titre="Configuration — Stages & Alternance"
      description="Réglages utilisés par les formulaires, le contrôle des dépôts et les conventions"
      icon="pi pi-briefcase"
    />

    <TauxGratificationCard />
  </div>
</template>
