<script setup>
import noImage from "@common-images/photos_personnels/noimage.png";
import { ref, watch } from "vue";
import { urlPhoto } from "@helpers/photos";

const props = defineProps({
  userPhoto: String,
  type: {
    type: String,
    default: "personnels",
  },
});

const photoSrc = ref(noImage);

watch(
    [() => props.userPhoto, () => props.type],
    ([newPhoto, newType]) => {
      if (!newPhoto) {
        photoSrc.value = noImage;
        return;
      }

      const folder = newType === "etudiants" ? "photos_etudiants" : "photos_personnels";

      const img = new Image();
      img.onload = () => {
        photoSrc.value = img.src;
      };
      img.onerror = () => {
        photoSrc.value = noImage;
      };
      img.src = urlPhoto(newPhoto, folder);
    },
    { immediate: true }
);
</script>

<template>
  <img :src="photoSrc" alt="photo de profil" class="rounded-full">
</template>

<style scoped>
</style>
