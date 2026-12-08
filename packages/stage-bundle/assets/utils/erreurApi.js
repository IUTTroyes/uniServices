import { messageErreur } from '@helpers/apiCall';

/** Message lisible d'une erreur d'API : délègue au helper partagé, avec le défaut propre au module stage. */
export const messageErreurApi = (error, defaut = 'Une erreur est survenue.') => messageErreur(error, defaut);
