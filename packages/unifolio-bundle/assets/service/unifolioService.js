import api from '@helpers/axios';
import { ecrire, lire } from './appel';

export const unifolioService = {
  getContexte() {
    return lire('unifolioService.getContexte', api.get, ['/api/unifolio/contexte']);
  },
};

export default unifolioService;
