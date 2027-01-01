<script setup>
// Premier élément atteint au clavier : saute la barre et le menu (WCAG 2.4.1).
const allerAuContenu = () => {
  const contenu = document.querySelector('main');
  if (!contenu) return;
  contenu.setAttribute('tabindex', '-1');
  contenu.focus();
};
</script>

<template>
  <a href="#" class="lien-evitement" @click.prevent="allerAuContenu">Aller au contenu</a>
</template>
