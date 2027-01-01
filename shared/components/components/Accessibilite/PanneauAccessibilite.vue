<script setup>
import Button from 'primevue/button';
import Drawer from 'primevue/drawer';
import SelectButton from 'primevue/selectbutton';
import ToggleSwitch from 'primevue/toggleswitch';
import { computed } from 'vue';
import { useAccessibiliteStore } from '@stores/accessibiliteStore.js';
import { PROFILS, TAILLES_TEXTE } from '@utils/affichage.js';

defineProps({
  // Pages sans barre du haut (connexion, mot de passe) : le panneau s'ouvre par un bouton flottant.
  boutonFlottant: { type: Boolean, default: false },
});

const store = useAccessibiliteStore();

const interrupteurs = [
  { cle: 'liensSoulignes', libelle: 'Souligner les liens' },
  { cle: 'espacementTexte', libelle: 'Espacer les lettres et les lignes' },
  { cle: 'reduireAnimations', libelle: 'Réduire les animations' },
];

const themeSombre = computed({
  get: () => store.reglages.theme === 'sombre',
  set: sombre => store.modifier({ theme: sombre ? 'sombre' : 'clair' }),
});
</script>

<template>
  <Button v-if="boutonFlottant" class="fixed! bottom-4 right-4 z-50 shadow-lg" icon="pi pi-eye" label="Accessibilité"
    severity="secondary" aria-haspopup="dialog" data-test="bouton-flottant" @click="store.panneauOuvert = true" />

  <Drawer v-model:visible="store.panneauOuvert" position="right" header="Accessibilité" class="w-full! sm:w-96!">
    <div class="flex flex-col gap-6">
      <section aria-labelledby="a11y-profils">
        <h2 id="a11y-profils" class="text-base! font-semibold mb-2!">Réglages conseillés</h2>
        <p class="text-sm text-muted-color">Un bouton active plusieurs réglages à la fois. Vous pouvez les ajuster ensuite.</p>
        <div class="flex flex-wrap gap-2">
          <Button v-for="profil in PROFILS" :key="profil.code" :label="profil.libelle" severity="secondary" size="small"
            :data-test="`profil-${profil.code}`" @click="store.modifier(profil.reglages)" />
        </div>
      </section>

      <!-- Exception ValidatedInput : réglages appliqués immédiatement, sans envoi de formulaire. -->
      <div class="flex flex-col gap-2">
        <span id="a11y-taille" class="font-semibold">Taille du texte</span>
        <SelectButton :model-value="store.reglages.tailleTexte" :options="TAILLES_TEXTE" option-label="libelle"
          option-value="valeur" :allow-empty="false" aria-labelledby="a11y-taille"
          @update:model-value="tailleTexte => store.modifier({ tailleTexte })" />
      </div>

      <div class="flex items-center justify-between gap-3">
        <label for="a11y-theme">Thème sombre</label>
        <ToggleSwitch v-model="themeSombre" input-id="a11y-theme" />
      </div>
      <div v-for="reglage in interrupteurs" :key="reglage.cle" class="flex items-center justify-between gap-3">
        <label :for="`a11y-${reglage.cle}`">{{ reglage.libelle }}</label>
        <ToggleSwitch :model-value="store.reglages[reglage.cle]" :input-id="`a11y-${reglage.cle}`"
          @update:model-value="valeur => store.modifier({ [reglage.cle]: valeur })" />
      </div>

      <p v-if="store.nonEnregistre" role="alert" class="text-sm text-red-600 dark:text-red-400">
        Vos réglages sont gardés sur ce navigateur, mais n’ont pas pu être enregistrés sur votre compte.
      </p>

      <Button label="Réinitialiser" icon="pi pi-refresh" severity="secondary" outlined data-test="reinitialiser" @click="store.reinitialiser()" />
    </div>
  </Drawer>
</template>
