import { describe, expect, it } from 'vitest';
import { erreursConvention } from '../utils/controlesConvention.js';

const champs = (form, complet = false) => erreursConvention({ companyAddress: {}, ...form }, 4.35, complet).map(e => e.champ);

describe('contrôles de la convention', () => {
    it('à l\'enregistrement, seuls les formats saisis sont contrôlés', () => {
        expect(champs({})).toEqual([]);
        expect(champs({ companySiret: '123', studentPhone: '12', salaryAmount: 3, startDate: '2027-05-01', endDate: '2027-04-01' }))
            .toEqual(['studentPhone', 'companySiret', 'salaryAmount', 'dates']);
        expect(champs({ companySiret: '123 456 789 00012', studentPhone: '06 12 34 56 78', weeklyHours: 35 })).toEqual([]);
    });

    it('à la validation, les champs obligatoires sont exigés, sauf le maître de stage identique au signataire', () => {
        expect(champs({}, true)).toContain('supervisorNom');
        expect(champs({ tuteurSameAsSignatory: true }, true)).not.toContain('supervisorNom');
        expect(champs({}, true)).toContain('dates');
    });
});
