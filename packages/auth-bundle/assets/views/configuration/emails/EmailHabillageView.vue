<script setup>
/**
 * Habillage des e-mails de l'établissement : couleur, expéditeur, signature et mentions légales imposées dans le pied de
 * page de tous les e-mails (l'éditeur des modèles ne peut pas les retirer). Le lien vers les préférences de notification
 * est ajouté automatiquement aux seules notifications.
 */
import { computed, onMounted, ref } from 'vue';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import ColorPicker from 'primevue/colorpicker';
import { CheckIcon, EyeIcon } from '@heroicons/vue/24/outline';
import { ActionButtonVertical, Card, EmptyState, ErrorState, HeaderComponent, ListSkeleton, ValidatedInput, validationRules } from '@components';
import { messageErreur } from '@helpers/apiCall';
import { getEmailHabillageService, saveEmailHabillageService, previewEmailHabillageService } from '@/service/emailTemplateService.js';

const toast = useToast();

const chargement = ref(true);
const hasError = ref(false);
const enCours = ref('');
const infos = ref({ etablissement: '', universite: '', logo: false });
const reglages = ref({ couleur: '#1a3a5c', expediteur_nom: '', reply_to: '', signature: '', mentions_legales: '', contact_rgpd: '' });
const enregistres = ref('');
const erreur = ref('');
const apercu = ref('');

const modifie = computed(() => JSON.stringify(reglages.value) !== enregistres.value);
/** ColorPicker manipule « 1a3a5c » ; l'API attend « #1a3a5c ». */
const couleurSansDiese = computed({
  get: () => reglages.value.couleur.replace(/^#/, ''),
  set: (v) => { reglages.value.couleur = `#${String(v).replace(/^#/, '')}`; }
});

const appliquer = (r) => {
  reglages.value = {
    couleur: r.couleur || '#1a3a5c',
    expediteur_nom: r.expediteur_nom || '',
    reply_to: r.reply_to || '',
    signature: r.signature || '',
    mentions_legales: r.mentions_legales || '',
    contact_rgpd: r.contact_rgpd || ''
  };
  enregistres.value = JSON.stringify(reglages.value);
};
const couleurHex = { pattern: /^#[0-9a-fA-F]{6}$/, message: 'Format attendu : #RRGGBB' };
const formErrors = ref({});
const formValid = computed(() => Object.values(formErrors.value).every(error => error === null));
const handleValidation = (field, result) => {
  formErrors.value = { ...formErrors.value, [field]: result.isValid ? null : result.errorMessage };
};

const afficherApercu = async () => {
  erreur.value = '';
  enCours.value = 'apercu';
  try {
    apercu.value = (await previewEmailHabillageService(reglages.value)).html;
  } catch (e) {
    erreur.value = messageErreur(e, 'Aperçu impossible.');
  } finally {
    enCours.value = '';
  }
};

const enregistrer = async () => {
  erreur.value = '';
  enCours.value = 'enregistrer';
  try {
    appliquer((await saveEmailHabillageService(reglages.value, false)).reglages);
    toast.add({ severity: 'success', summary: 'Habillage enregistré', detail: 'Il s\'applique à tous les e-mails de l\'établissement.', life: 3000 });
    await afficherApercu();
  } catch (e) {
    erreur.value = messageErreur(e, 'L\'enregistrement a échoué.');
  } finally {
    enCours.value = '';
  }
};

onMounted(async () => {
  try {
    const data = await getEmailHabillageService();
    infos.value = { etablissement: data.etablissement, universite: data.universite, logo: data.logo };
    appliquer(data.reglages);
    await afficherApercu();
  } catch {
    hasError.value = true;
  } finally {
    chargement.value = false;
  }
});
</script>

<template>
  <div class="space-y-6">
    <HeaderComponent titre="Habillage des e-mails" icon="pi pi-palette" color="teal" :back-url="{ name: 'emails-configuration' }"
      description="Couleur, expéditeur, signature et mentions imposées dans tous les e-mails de l'établissement. Les modèles personnalisés ne peuvent pas les retirer.">
      <template #actions>
        <div class="flex items-center gap-2">
          <ActionButtonVertical :icon="EyeIcon" label="Aperçu" :disabled="!!enCours" @click="afficherApercu" />
          <ActionButtonVertical :icon="CheckIcon" label="Enregistrer" severity="primary" :disabled="!!enCours || !modifie || !formValid" @click="enregistrer" />
        </div>
      </template>
    </HeaderComponent>

    <ErrorState v-if="hasError" />
    <ListSkeleton v-else-if="chargement" />

    <template v-else>
      <div v-if="erreur" class="q-callout q-callout-danger text-sm whitespace-pre-line" role="alert">
        <i class="pi pi-exclamation-triangle" aria-hidden="true"></i><span>{{ erreur }}</span>
      </div>

      <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
        <div class="xl:col-span-5 space-y-6">
          <Card title="Identité" icon="pi pi-id-card" color="teal" body-class="q-form">
            <p class="q-hint !mt-0">
              En-tête : {{ infos.logo ? 'logo' : 'nom' }} de l'établissement ({{ infos.etablissement }}{{ infos.universite ? ` – ${infos.universite}` : '' }}),
              modifiables dans « Données de l'établissement ».
            </p>
            <div>
              <label for="habillage-couleur" class="q-label">Couleur principale</label>
              <div class="flex items-center gap-2">
                <ColorPicker v-model="couleurSansDiese" input-id="habillage-couleur" />
                <ValidatedInput v-model="reglages.couleur" name="couleur" :rules="[validationRules.required, couleurHex]"
                  :input-attrs="{ 'aria-label': 'Couleur (format #RRGGBB)' }" input-class="w-32 font-mono" compact class="!w-auto"
                  @validation="result => handleValidation('couleur', result)" />
              </div>
              <p class="q-hint">Un département qui a sa propre couleur l'utilise pour ses e-mails.</p>
            </div>
            <ValidatedInput v-model="reglages.expediteur_nom" name="expediteur_nom" label="Nom de l'expéditeur"
              :placeholder="infos.etablissement" compact />
            <ValidatedInput v-model="reglages.reply_to" name="reply_to" label="Adresse de réponse" type="email"
              placeholder="(aucune : ne pas répondre)" :rules="[validationRules.email]" compact
              @validation="result => handleValidation('reply_to', result)" />
          </Card>

          <Card title="Signature et mentions" icon="pi pi-shield" color="teal" body-class="q-form">
            <ValidatedInput v-model="reglages.signature" name="signature" label="Signature" type="textarea" :rows="3"
              :input-attrs="{ maxlength: 500, autoResize: true }" placeholder="Le service de la scolarité de l'IUT…" compact />
            <ValidatedInput v-model="reglages.mentions_legales" name="mentions_legales" label="Mentions légales" type="textarea" :rows="4"
              :input-attrs="{ maxlength: 2000, autoResize: true }" placeholder="Adresse, statut de l'établissement, confidentialité du message…" compact />
            <ValidatedInput v-model="reglages.contact_rgpd" name="contact_rgpd" label="Contact pour les données personnelles"
              placeholder="dpo@univ-….fr" help-text="Ajoute la mention RGPD (exercice des droits) au pied de page." compact />
            <div class="q-callout q-callout-info">
              <i class="pi pi-info-circle" aria-hidden="true"></i>
              <span>Le lien « gérer mes préférences de notification » est ajouté automatiquement aux notifications ;
                les e-mails transactionnels (mot de passe, invitations, liens à usage unique) n'en ont pas.</span>
            </div>
          </Card>
        </div>

        <Card class="xl:col-span-7" title="Aperçu" icon="pi pi-eye" color="teal" subtitle="Une notification type, avec les réglages en cours (non enregistrés).">
          <template #header-actions>
            <Button label="Actualiser" icon="pi pi-refresh" size="small" severity="secondary" :loading="enCours === 'apercu'" @click="afficherApercu" />
          </template>
          <iframe v-if="apercu" :srcdoc="apercu" sandbox="" title="Aperçu de l'habillage" class="w-full h-[70vh] bg-white rounded-lg border border-slate-200 dark:border-slate-700"></iframe>
          <EmptyState v-else compact icon="pi pi-eye" title="Pas encore d'aperçu" />
        </Card>
      </div>
    </template>
  </div>
</template>
