import { validationRules } from '@components';
import { dateRangeError } from '@components/utils/dateRange';
import { validateField } from '@components/utils/formValidation';

// Contrôles de la relecture d'une convention par le responsable. Les champs obligatoires sont ceux
// exigés de l'étudiant au dépôt (StageCompletude côté serveur).

const siret = {
    validate: value => !value || /^\d{14}$/.test(value.replace(/[\s.]/g, '')),
    message: 'Le numéro SIRET compte 14 chiffres'
};

const CHAMPS = {
    studentPhone: ['Téléphone personnel', true, [validationRules.phone]],
    studentEmail: ['E-mail personnel', true, [validationRules.email]],
    companyName: ['Raison sociale', true],
    companySiret: ['Numéro SIRET', true, [siret]],
    'companyAddress.adresse': ['Adresse de l\'entreprise', true],
    'companyAddress.codePostal': ['Code postal', false],
    companyPhone: ['Téléphone de l\'entreprise', false, [validationRules.phone]],
    signatoryCivilite: ['Civilité du signataire', true],
    signatoryPrenom: ['Prénom du signataire', true],
    signatoryNom: ['Nom du signataire', true],
    signatoryTitle: ['Fonction du signataire', true],
    signatoryEmail: ['E-mail du signataire', true, [validationRules.email]],
    signatoryPhone: ['Téléphone du signataire', true, [validationRules.phone]],
    supervisorCivilite: ['Civilité du maître de stage', true],
    supervisorPrenom: ['Prénom du maître de stage', true],
    supervisorNom: ['Nom du maître de stage', true],
    supervisorFunction: ['Fonction du maître de stage', true],
    supervisorEmail: ['E-mail du maître de stage', true, [validationRules.email]],
    supervisorPhone: ['Téléphone du maître de stage', true, [validationRules.phone]],
    weeklyHours: ['Volume horaire hebdomadaire', true, [validationRules.minValue(1), validationRules.maxValue(48)]],
    salaryAmount: ['Gratification horaire', false],
    subject: ['Sujet du stage', true],
    activities: ['Activités confiées', true]
};

/** Règles de chaque champ, pour ValidatedInput. La gratification, si elle est saisie, atteint le taux minimal. */
export const reglesConvention = (tauxMinimal) => Object.fromEntries(
    Object.entries(CHAMPS).map(([cle, [, obligatoire, format = []]]) => [cle, [
        ...(obligatoire ? [validationRules.required] : []),
        ...format,
        ...(cle === 'salaryAmount' && tauxMinimal ? [validationRules.minValue(Number(tauxMinimal))] : [])
    ]])
);

/** Champs refusés. `complet` exige aussi les champs obligatoires ; sinon seuls les formats sont contrôlés. */
export const erreursConvention = (form, tauxMinimal, complet) => {
    const erreurs = [];
    for (const [cle, regles] of Object.entries(reglesConvention(tauxMinimal))) {
        if (form.tuteurSameAsSignatory && cle.startsWith('supervisor')) continue;
        const valeur = cle.split('.').reduce((objet, partie) => objet?.[partie], form);
        const vide = valeur === null || valeur === undefined || String(valeur).trim() === '';
        if (vide && !complet) continue;
        const { isValid, errorMessage } = validateField(valeur, regles);
        if (!isValid) erreurs.push({ champ: cle, libelle: CHAMPS[cle][0], message: errorMessage });
    }
    const dates = dateRangeError({ start: form.startDate, end: form.endDate, required: complet });
    if (dates) erreurs.push({ champ: 'dates', libelle: 'Dates du stage', message: dates });

    return erreurs;
};
