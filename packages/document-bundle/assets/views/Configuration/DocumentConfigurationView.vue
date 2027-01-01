<script setup>
import { HeaderComponent, Card } from '@components';

/** Règles appliquées par le serveur. Aucun réglage n'est proposé tant qu'il n'est pas lu par le code. */
const regles = [
  {
    titre: 'Fichiers acceptés',
    icone: 'pi pi-file',
    lignes: [
      'PDF, images (PNG, JPEG, GIF, WebP), documents Word, Excel, PowerPoint et OpenDocument, texte et CSV.',
      '10 Mo par fichier. Au-delà, utiliser un outil de transfert et partager le lien.',
    ],
  },
  {
    titre: 'Qui voit un document',
    icone: 'pi pi-eye',
    lignes: [
      'La catégorie se choisit en premier : une catégorie de département limite le document à ce département.',
      'L’audience peut être restreinte à des semestres (étudiants) ou à des types de personnel.',
    ],
  },
  {
    titre: 'Qui peut agir',
    icone: 'pi pi-lock',
    lignes: [
      'Déposer : gestionnaires documentaires, administrateurs de département et super administrateurs.',
      'Modifier : les mêmes sur leur périmètre, ainsi que la personne qui a déposé le document.',
      'Chaque compte gère ses propres favoris.',
    ],
  },
];
</script>

<template>
  <div class="space-y-4">
    <HeaderComponent
      icon="pi pi-sliders-h"
      color="blue"
      titre="Configuration des documents"
      description="Règles en vigueur dans l’espace documentaire"
    />

    <Card v-for="regle in regles" :key="regle.titre" :title="regle.titre" :icon="regle.icone" color="blue">
      <ul class="list-disc pl-5 space-y-1 text-sm">
        <li v-for="ligne in regle.lignes" :key="ligne">{{ ligne }}</li>
      </ul>
    </Card>
  </div>
</template>
