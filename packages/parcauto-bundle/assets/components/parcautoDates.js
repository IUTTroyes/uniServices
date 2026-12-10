import { format, addDays } from 'date-fns';
import { messageErreur as messageErreurApi } from '@helpers/apiCall';

export const jourLocal = (date = new Date()) => format(date, 'yyyy-MM-dd');
export const instant = (date) => {
  const locale = new Date(date);
  if (!date || Number.isNaN(locale.getTime())) {
    throw new Error('Renseignez une date et une heure valides.');
  }
  return locale.toISOString().replace(/\.\d{3}Z$/, 'Z');
};
export const dateHeure = (date) => date ? new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) : '';
export const periodePlanning = (date = new Date()) => ({ debut: jourLocal(date), fin: jourLocal(addDays(date, 14)) });
/** Message d'erreur lisible (violations, message, détail…) : délègue au helper partagé. */
export const messageErreur = (erreur) => messageErreurApi(erreur);
/**
 * Erreur à afficher dans le formulaire : seulement les erreurs locales (saisie, conversion).
 * Une erreur de l'API est déjà affichée en toast par apiCall.
 */
export const erreurLocale = (erreur) => (erreur?.isAxiosError ? '' : messageErreurApi(erreur));
