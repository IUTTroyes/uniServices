import { ref } from 'vue';
import { getContactSupportService } from '../requests/contactSupportService.js';

const contactSupport = ref(null);
let demande = null;

/** Adresse d'assistance de l'établissement, lue une fois par chargement de page ; null si non renseignée. */
export function useContactSupport() {
  demande ??= getContactSupportService()
    .then(contact => { contactSupport.value = contact; })
    .catch(() => { demande = null; });

  return { contactSupport };
}
