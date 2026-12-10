<script setup>
import { computed } from 'vue';
import {ErrorState} from "@components";
import { hasPermission } from "@utils/permissions";
import { estInstalle } from "@utils/distribution";

const isSuperAdmin = computed(() => hasPermission('isSuperAdmin'));

// La configuration des établissements (identité, structures, applications, intégrations) est réservée au super administrateur.
const panelMenuEtablissementItems = computed(() => isSuperAdmin.value ? [
  { label: 'Établissements', icon: 'pi pi-building', route: '/auth/configuration/etablissements' },
  { label: 'Configuration commune', icon: 'pi pi-sliders-h', route: '/auth/configuration/etablissements/commune' },
] : []);

const panelMenuUserItems = computed(() => {
  const items = [
    { label: 'Gestion des accès personnels', icon: 'pi pi-users', route: '/auth/configuration/gestion-acces' },
  ];
  if (isSuperAdmin.value) {
    items.push({
      label: 'Gestion des accès étudiants',
      icon: 'pi pi-graduation-cap',
      route: '/auth/configuration/gestion-acces-etudiants',
    });
    items.push({ label: 'Rôles et accès (aide)', icon: 'pi pi-question-circle', route: '/auth/configuration/aide-acces' });
  }
  return items;
});

const panelMenuItems = [
  ...(estInstalle('formation') ? [{ label: 'Formations (diplômes, compétences, étudiants)', icon: 'pi pi-sitemap', route: '/formation' }] : []),
  { label: 'Années Universitaires', icon: 'pi pi-clock', route: '/auth/configuration/annees-universitaires' },
  { label: 'Documentation des Composants', icon: 'pi pi-palette', route: '/auth/configuration/styleguide' },
]

const panelMenuCommunicationItems = [
    { label: 'Modèles de mails', icon: 'pi pi-envelope', route: '/auth/configuration/emails' },
  ]

const panelMenuTechnicalItems = computed(() => {
  const items = [];
  if (isSuperAdmin.value) {
    items.push({ label: 'Planificateur de tâches', icon: 'pi pi-calendar', route: '/auth/configuration/scheduler' });
  }
  return items;
});

</script>

<template>
  <div class="h-full">
    <div class="card">
      <div class="card-body flex flex-col gap-10">
        <Fieldset v-if="panelMenuEtablissementItems.length" class="w-full">
          <template #legend>
            <div class="flex items-center pl-2">
              <i class="pi pi-building bg-primary-400/20 rounded-full p-4 text-primary-500"/>
              <div class="flex flex-col">
                <span class="font-bold px-2 capitalize">Les établissements</span>
                <em class="text-muted-color px-2">Caractéristiques, structures, applications et intégrations</em>
              </div>
            </div>
          </template>
          <div class="mt-4">
            <PanelMenu :model="panelMenuEtablissementItems" multiple>
              <template #item="{ item }">
                <router-link v-if="item.route" v-slot="{ href, navigate }" :to="item.route" custom>
                  <a v-ripple
                     class="flex items-center cursor-pointer text-surface-700 dark:text-surface-0 px-4 py-2"
                     :href="href" @click="navigate">
                    <span :class="item.icon"/>
                    <span class="ml-2">{{ item.label }}</span>
                  </a>
                </router-link>
                <a v-else v-ripple
                   class="flex items-center cursor-pointer text-surface-700 dark:text-surface-0 px-4 py-2"
                   :href="item.url" :target="item.target">
                  <span :class="item.icon"/>
                  <span class="ml-2">{{ item.label }}</span>
                  <span v-if="item.items" class="pi pi-angle-down text-primary ml-auto"/>
                </a>
              </template>
            </PanelMenu>
          </div>
        </Fieldset>

        <div class="flex flex-row justify-between gap-10">
          <Fieldset class="w-full">
            <template #legend>
              <div class="flex items-center pl-2">
                <i class="pi pi-users bg-purple-400/20 rounded-full p-4 text-purple-500"/>
                <div class="flex flex-col">
                  <span class="font-bold px-2 capitalize">Gérer les accès</span>
                  <em class="text-muted-color px-2">Gérer les utilisateurs et les applications autorisées</em>
                </div>
              </div>
            </template>
            <div class="mt-4">
              <PanelMenu :model="panelMenuUserItems" multiple>
                <template #item="{ item }">
                  <router-link v-if="item.route" v-slot="{ href, navigate }" :to="item.route" custom>
                    <a v-ripple
                       class="flex items-center cursor-pointer text-surface-700 dark:text-surface-0 px-4 py-2"
                       :href="href" @click="navigate">
                      <span :class="item.icon"/>
                      <span class="ml-2">{{ item.label }}</span>
                    </a>
                  </router-link>
                  <a v-else v-ripple
                     class="flex items-center cursor-pointer text-surface-700 dark:text-surface-0 px-4 py-2"
                     :href="item.url" :target="item.target">
                    <span :class="item.icon"/>
                    <span class="ml-2">{{ item.label }}</span>
                    <span v-if="item.items" class="pi pi-angle-down text-primary ml-auto"/>
                  </a>
                </template>
              </PanelMenu>
            </div>
          </Fieldset>

          <Fieldset class="w-full">
            <template #legend>
              <div class="flex items-center pl-2">
                <i class="pi pi-wrench bg-blue-400/20 rounded-full p-4 text-blue-500"/>
                <div class="flex flex-col">
                  <span class="font-bold px-2 capitalize">Configuration</span>
                  <em class="text-muted-color px-2">Configuration des données communes aux applications</em>
                </div>
              </div>
            </template>
            <div class="mt-4">
              <PanelMenu :model="panelMenuItems" multiple>
                <template #item="{ item }">
                  <router-link v-if="item.route" v-slot="{ href, navigate }" :to="item.route" custom>
                    <a v-ripple
                       class="flex items-center cursor-pointer text-surface-700 dark:text-surface-0 px-4 py-2"
                       :href="href" @click="navigate">
                      <span :class="item.icon"/>
                      <span class="ml-2">{{ item.label }}</span>
                    </a>
                  </router-link>
                  <a v-else v-ripple
                     class="flex items-center cursor-pointer text-surface-700 dark:text-surface-0 px-4 py-2"
                     :href="item.url" :target="item.target">
                    <span :class="item.icon"/>
                    <span class="ml-2">{{ item.label }}</span>
                    <span v-if="item.items" class="pi pi-angle-down text-primary ml-auto"/>
                  </a>
                </template>
              </PanelMenu>

            </div>
          </Fieldset>
        </div>

        <!-- Section Communication -->
        <Fieldset class="w-full">
          <template #legend>
            <div class="flex items-center pl-2">
              <i class="pi pi-envelope bg-teal-400/20 rounded-full p-4 text-teal-500"/>
              <div class="flex flex-col">
                <span class="font-bold px-2 capitalize">Communication</span>
                <em class="text-muted-color px-2">Personnaliser les emails envoyés par l'application</em>
              </div>
            </div>
          </template>
          <div class="mt-4">
            <PanelMenu :model="panelMenuCommunicationItems" multiple>
              <template #item="{ item }">
                <router-link v-if="item.route" v-slot="{ href, navigate }" :to="item.route" custom>
                  <a v-ripple
                     class="flex items-center cursor-pointer text-surface-700 dark:text-surface-0 px-4 py-2"
                     :href="href" @click="navigate">
                    <span :class="item.icon"/>
                    <span class="ml-2">{{ item.label }}</span>
                  </a>
                </router-link>
              </template>
            </PanelMenu>
          </div>
        </Fieldset>

         <!-- Section Communication -->
        <Fieldset class="w-full">
          <template #legend>
            <div class="flex items-center pl-2">
              <i class="pi pi-cog bg-green-400/20 rounded-full p-4 text-green-500"/>
              <div class="flex flex-col">
                <span class="font-bold px-2 capitalize">Administration technique</span>
                <em class="text-muted-color px-2">Personnaliser les aspects techniques de l'outil</em>
              </div>
            </div>
          </template>
          <div class="mt-4">
            <PanelMenu :model="panelMenuTechnicalItems" multiple>
              <template #item="{ item }">
                <router-link v-if="item.route" v-slot="{ href, navigate }" :to="item.route" custom>
                  <a v-ripple
                     class="flex items-center cursor-pointer text-surface-700 dark:text-surface-0 px-4 py-2"
                     :href="href" @click="navigate">
                    <span :class="item.icon"/>
                    <span class="ml-2">{{ item.label }}</span>
                  </a>
                </router-link>
              </template>
            </PanelMenu>
          </div>
        </Fieldset>

      </div>
    </div>
  </div>
</template>

<style scoped>
.app {
  cursor: pointer;
  transition: transform 0.2s;

  &:hover {
    transform: scale(1.02);
  }

  &.disabled {
    cursor: not-allowed;
    opacity: 0.5;

    &:hover {
      transform: none;
    }
  }
}
</style>
