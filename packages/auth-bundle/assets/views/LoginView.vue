<script setup>
import { onMounted, ref, computed } from 'vue';
import Logo from '@components/components/Logo.vue';
import LogoIut from '@images/logo/logo_iut.png';
import { loginService, getLoginBrandingService } from '@/service/connexionService.js';
import { tools } from '@config/uniServices.js';
import {ValidatedInput, validationRules} from "@components";
import UniLogo from '@components/components/Brand/UniLogo.vue';
import { useLayout } from '@components/components/layout/composables/layout.js';
import { useContactSupport } from '@composables/useContactSupport.js';
import LiensLegaux from '@components/components/legal/LiensLegaux.vue';
import { resolveLogoEtablissementUrl } from "@/utils/logo.js";
import { useRouter } from 'vue-router';
import { getEtatInstallationService } from '@/service/installationService';

const router = useRouter();
const { contactSupport } = useContactSupport();

const { isDarkTheme } = useLayout();
const username = ref('');
const password = ref('');
const checked = ref(false);
const errorMessage = ref('');
const isLoading = ref(false);
const formErrors = ref({});
const formValid = ref(true);
const logoUrl = ref(LogoIut);

// Pagination variables
const currentPage = ref(0);
const itemsPerPage = 4;

// Compute paginated tools
const paginatedTools = computed(() => {
  const start = currentPage.value * itemsPerPage;
  const end = start + itemsPerPage;
  return tools.slice(start, end);
});

// Compute total pages
const totalPages = computed(() => Math.ceil(tools.length / itemsPerPage));

// Navigation methods
const nextPage = () => {
  if (currentPage.value < totalPages.value - 1) {
    currentPage.value++;
  }
};

const prevPage = () => {
  if (currentPage.value > 0) {
    currentPage.value--;
  }
};

const handleSubmit = async () => {
  if (!username.value || !password.value) {
    errorMessage.value = 'Veuillez remplir tous les champs';
    return;
  }

  isLoading.value = true;
  errorMessage.value = '';
  try {
    // Les cookies HTTP-only sont définis automatiquement par le serveur
    // Utilise le proxy Vite configuré pour /api
    await loginService(username.value, password.value);

    // Plus besoin de stocker le token dans localStorage
    // Le cookie HTTP-only est géré automatiquement par le navigateur
    location.href = '/app/auth/portail';
  } catch (error) {
    errorMessage.value = error.response && error.response.status === 401
        ? 'Login ou mot de passe incorrect'
        : 'Une erreur est survenue, veuillez contacter l\'administrateur du site';
  } finally {
    isLoading.value = false;
  }
};

// Détection de la touche Entrée : lance la connexion si les deux champs sont remplis
const onEnter = () => {
  if (username.value && password.value) {
    handleSubmit();
  }
};

const handleValidation = (field, result) => {
  formErrors.value = {
    ...formErrors.value,
    [field]: result.isValid ? null : result.errorMessage
  };
  formValid.value = Object.values(formErrors.value).every(error => error === null);
};

onMounted(async () => {
  // Instance vierge (aucun compte) : la connexion est impossible, on propose l'assistant d'installation.
  getEtatInstallationService()
      .then(etat => { if (etat?.disponible) router.replace('/auth/installation'); })
      .catch(() => {});
  try {
    // Client sans intercepteur d'authentification : un échec conserve le logo local.
    const data = await getLoginBrandingService();
    if (data?.logo_name) {
      logoUrl.value = resolveLogoEtablissementUrl(data.logo_name) || LogoIut;
    }
  } catch (e) {
    logoUrl.value = LogoIut;
  }
});
</script>

<template>
  <div class="bg w-full h-screen fixed top-0 left-0 -z-10" aria-hidden="true">
  </div>
  <main class="w-full min-h-screen flex justify-center items-center py-6 sm:py-10 p-4">
    <div class="w-full max-w-5xl flex md:flex-row flex-col shadow-lg rounded-2xl overflow-hidden border border-surface-200 dark:border-surface-700">
      <div class="bg-surface-50 dark:bg-surface-900 text-surface-900 dark:text-surface-0 p-6 lg:p-8 w-full md:w-2/5 flex flex-col gap-4">
        <div class="flex items-center w-full gap-4">
          <Logo :logo-url="logoUrl" alt="Logo de l'établissement" class="w-16 rounded-lg shrink-0"/>
          <div>
            <h1 class="m-0! text-xl! font-bold flex flex-col items-start gap-2">
              <span>Bienvenue sur</span>
              <UniLogo :dark="isDarkTheme" class="login-brand" />
            </h1>
            <p class="text-sm text-muted-color mt-2">Vos services universitaires, réunis au même endroit.</p>
          </div>
        </div>
        <div class="hidden md:block">
          <Divider></Divider>
          <div class="flex flex-col gap-4">
            <ul class="flex flex-col gap-5 py-2">
              <li v-for="tool in paginatedTools" :key="tool.name" class="w-full p-0 flex items-center gap-4">
                <UniLogo v-if="tool.brand" :service="tool.brand" variant="icone" decorative class="shrink-0" />
                <Logo v-else :logo-url="tool.logo" alt="" class="w-10 bg-white rounded-lg shrink-0"/>
                <div>
              <span class="font-semibold text-sm">
                {{ tool.name }}
              </span>
                  <p class="text-sm text-muted-color mt-1">{{ tool.description }}</p>
                </div>
              </li>
            </ul>
            <div v-if="totalPages > 1" class="flex justify-center items-center gap-2 mt-4">
              <button
                  aria-label="Applications précédentes"
                  @click="prevPage"
                  :disabled="currentPage === 0"
                  class="pagination-btn"
                  :class="{ 'disabled': currentPage === 0 }"
              >
                &lt;
              </button>
              <span class="text-sm text-muted-color">{{ currentPage + 1 }} / {{ totalPages }}</span>
              <button
                  aria-label="Applications suivantes"
                  @click="nextPage"
                  :disabled="currentPage === totalPages - 1"
                  class="pagination-btn"
                  :class="{ 'disabled': currentPage === totalPages - 1 }"
              >
                &gt;
              </button>
            </div>
          </div>
        </div>
      </div>
      <div class="bg-white dark:bg-surface-950 p-6 lg:p-8 w-full md:w-3/5 flex flex-col gap-4">
        <div class="text-center mb-8">
          <h1 class="m-0! text-surface-900 dark:text-surface-0 text-3xl! font-bold">Connexion</h1>
          <span class="text-muted-color font-medium">Etudiants, personnels de l'Université et vacataires, connectez-vous avec l'authentification de l'Université.</span>
        </div>
        <Button label="Connexion URCA" class="w-full" as="router-link" to="/"></Button>

        <Divider></Divider>

        <p class="text-center">Compte invité</p>
        <form @submit.prevent="handleSubmit" @keydown.enter.prevent="onEnter" class="flex flex-col">
          <ValidatedInput
              v-model="username"
              name="username"
              :input-attrs="{ autocomplete: 'username' }"
              label="Login"
              type="text"
              :rules="validationRules.required"
              @validation="result => handleValidation('username', result)"
          />
          <ValidatedInput
              class="pwd"
              v-model="password"
              name="password"
              :input-attrs="{ autocomplete: 'current-password' }"
              label="Mot de passe"
              type="password"
              :feedback="false"
              toggleMask
              :rules="validationRules.required"
              @validation="result => handleValidation('password', result)"
          />
          <div class="flex flex-col justify-between gap-4">
            <ValidatedInput v-model="checked" name="rememberme1" type="checkbox" label="Se souvenir de moi" compact />
            <div class="flex justify-end items-center">
              <router-link to="/auth/reset-password" class="font-medium underline ml-2 text-right cursor-pointer text-surface-700 dark:text-surface-200">Mot de passe oublié ?</router-link>
            </div>
            <div class="w-full flex flex-col gap-2">
              <Message v-if="errorMessage" severity="error">
                {{ errorMessage }}
              </Message>
              <Button :label="isLoading ? 'Connexion...' : 'Connexion invité'" class="w-full" type="submit"
                      severity="secondary" :disabled="isLoading || !formValid"></Button>
            </div>
          </div>
        </form>
        <small v-if="contactSupport" class="text-muted-color">En cas de problème de connexion, contactez le support à cette adresse :
          <a :href="`mailto:${contactSupport}`" class="underline">{{ contactSupport }}</a></small>
        <LiensLegaux class="text-sm" />
      </div>
    </div>

  </main>
</template>

<style scoped>
.login-brand {
  --uni-logo-height: 2.25rem;
}

.bg {
  background-image: linear-gradient(rgba(248, 250, 252, 0.88), rgba(248, 250, 252, 0.88)), url("../assets/iut.jpg");
  background-size: cover;
  background-position: center;
  background-repeat: no-repeat;
}

.pagination-btn {
  width: 30px;
  height: 30px;
  border-radius: 50%;
  background-color: var(--p-content-hover-background);
  color: var(--p-text-color);
  display: flex;
  justify-content: center;
  align-items: center;
  cursor: pointer;
  transition: background-color 0.3s;
}

.pagination-btn:hover:not(.disabled) {
  background-color: var(--p-content-border-color);
}

.pagination-btn.disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
</style>
