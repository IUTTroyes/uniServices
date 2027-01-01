<script setup>
import { defineProps, computed, onMounted, ref } from "vue";
import { getApplicationMeta } from "@utils/applicationColors";

const props = defineProps({
  icon: {
    type: [String, Object, Function],
    default: null
  },
  titre: {
    type: String,
    default: ''
  },
  /** Identifiant d'application : fournit le nom, l'icône et la couleur depuis son bundle.meta.json. */
  app: {
    type: String,
    default: ''
  },
  description: {
    type: String,
    required: true
  },
  backUrl: {
    type: [String, Object],
    default: null
  },
  showBack: {
    type: Boolean,
    default: true
  },
  color: {
    type: String,
    default: ''
  },
  iconClass: {
    type: String,
    default: ''
  },
  iconBgClass: {
    type: String,
    default: ''
  }
});

// « Retour » rejoint la ligne du fil d'Ariane quand la mise en page l'offre, sinon il reste au-dessus du titre.
const surLigneDuFil = ref(false);
onMounted(() => {
  surLigneDuFil.value = !!document.getElementById('page-retour');
});

const colorMap = {
  blue: {
    bg: 'bg-blue-100 dark:bg-blue-950/20',
    text: 'text-blue-600 dark:text-blue-400',
    border: 'border-blue-100 dark:border-blue-900/30'
  },
  green: {
    bg: 'bg-green-100 dark:bg-green-950/20',
    text: 'text-green-600 dark:text-green-400',
    border: 'border-green-100 dark:border-green-900/30'
  },
  emerald: {
    bg: 'bg-emerald-100 dark:bg-emerald-950/20',
    text: 'text-emerald-600 dark:text-emerald-400',
    border: 'border-emerald-100 dark:border-emerald-900/30'
  },
  yellow: {
    bg: 'bg-yellow-100 dark:bg-yellow-950/20',
    text: 'text-yellow-600 dark:text-yellow-400',
    border: 'border-yellow-100 dark:border-yellow-900/30'
  },
  amber: {
    bg: 'bg-amber-100 dark:bg-amber-950/20',
    text: 'text-amber-600 dark:text-amber-400',
    border: 'border-amber-100 dark:border-amber-900/30'
  },
  purple: {
    bg: 'bg-purple-100 dark:bg-purple-950/20',
    text: 'text-purple-600 dark:text-purple-400',
    border: 'border-purple-100 dark:border-purple-900/30'
  },
  violet: {
    bg: 'bg-violet-100 dark:bg-violet-950/20',
    text: 'text-violet-600 dark:text-violet-400',
    border: 'border-violet-100 dark:border-violet-900/30'
  },
  indigo: {
    bg: 'bg-indigo-100 dark:bg-indigo-950/20',
    text: 'text-indigo-600 dark:text-indigo-400',
    border: 'border-indigo-100 dark:border-indigo-900/30'
  },
  red: {
    bg: 'bg-red-100 dark:bg-red-950/20',
    text: 'text-red-600 dark:text-red-400',
    border: 'border-red-100 dark:border-red-900/30'
  },
  pink: {
    bg: 'bg-pink-100 dark:bg-pink-950/20',
    text: 'text-pink-600 dark:text-pink-400',
    border: 'border-pink-100 dark:border-pink-900/30'
  },
  teal: {
    bg: 'bg-teal-100 dark:bg-teal-950/20',
    text: 'text-teal-600 dark:text-teal-400',
    border: 'border-teal-100 dark:border-teal-900/30'
  },
  orange: {
    bg: 'bg-orange-100 dark:bg-orange-950/20',
    text: 'text-orange-600 dark:text-orange-400',
    border: 'border-orange-100 dark:border-orange-900/30'
  },
  gray: {
    bg: 'bg-gray-100 dark:bg-gray-950/20',
    text: 'text-gray-600 dark:text-gray-400',
    border: 'border-gray-100 dark:border-gray-900/30'
  }
};

const application = computed(() => (props.app ? getApplicationMeta(props.app) : null));
const title = computed(() => props.titre || application.value?.name);
const headerIcon = computed(() => props.icon || application.value?.icon);

const colorClasses = computed(() => {
  if (!props.color && application.value) return application.value.headerClasses;
  if (!props.color) return null;
  return colorMap[props.color] || colorMap.blue;
});
</script>

<template>
  <div class="mb-8">
    <Teleport to="#page-retour" v-if="props.showBack && surLigneDuFil">
      <Button severity="secondary" text size="small" label="Retour" icon="pi pi-arrow-left" @click="props.backUrl ? $router.push(props.backUrl) : $router.go(-1)" />
    </Teleport>
    <Button v-else-if="props.showBack" severity="secondary" text size="small" label="Retour" icon="pi pi-arrow-left" class="-ml-3 mb-1" @click="props.backUrl ? $router.push(props.backUrl) : $router.go(-1)" />
    <!-- Les actions restent à droite du titre s'il garde une largeur lisible, sinon elles passent dessous. -->
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div class="flex items-start gap-3 min-w-0 flex-[1_1_24rem]">
        <span v-if="headerIcon" :class="[
          'w-10 h-10 flex items-center justify-center shrink-0',
          colorClasses ? 'rounded-xl border transition-all' : '',
          colorClasses ? `${colorClasses.bg} ${colorClasses.text} ${colorClasses.border}` : '',
          iconBgClass
        ]">
          <!-- Support PrimeIcons string and Heroicons component -->
          <i v-if="typeof headerIcon === 'string'" :class="[headerIcon, colorClasses ? 'text-lg' : 'text-primary-500 text-2xl!', colorClasses ? '' : iconClass]" />
          <component v-else :is="headerIcon" :class="[colorClasses ? 'w-5 h-5' : 'w-7 h-7 text-primary-500', colorClasses ? '' : iconClass]" />
        </span>
        <div class="min-w-0">
          <h1 class="text-[length:var(--ui-page-title-size)] leading-tight! font-bold text-gray-900 dark:text-white tracking-tight text-balance break-words mb-0!">
            {{ title }}
          </h1>
          <p class="text-gray-600 dark:text-gray-400 mt-1">
            {{ props.description }}
          </p>
        </div>
      </div>
      <div v-if="$slots.actions" class="flex flex-wrap items-stretch justify-end gap-2 ml-auto [&>div]:flex-wrap [&>div]:items-stretch">
        <slot name="actions" />
      </div>
    </div>
  </div>
</template>

<style scoped>

</style>
