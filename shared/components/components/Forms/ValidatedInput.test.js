import { afterEach, describe, expect, it } from 'vitest';
import { createApp, h, nextTick, ref } from 'vue';
import PrimeVue from 'primevue/config';
import MultiSelect from 'primevue/multiselect';
import Textarea from 'primevue/textarea';
import ValidatedInput from './ValidatedInput.vue';
import { validationRules, validateField } from '../../utils/formValidation';

let montages = [];
const attendre = async () => { for (let i = 0; i < 3; i++) { await nextTick(); await new Promise(r => setTimeout(r)); } };
/** Monte ValidatedInput comme dans l'application (Textarea et MultiSelect sont enregistrés globalement). */
const monter = async (props, valeur = null) => {
    const modele = ref(valeur);
    const evenements = { validation: [], complete: [], blur: [] };
    const el = document.createElement('div');
    document.body.appendChild(el);
    const app = createApp({
        render: () => h(ValidatedInput, {
            ...props,
            modelValue: modele.value,
            'onUpdate:modelValue': (v) => { modele.value = v; },
            onValidation: (r) => evenements.validation.push(r),
            onComplete: (e) => evenements.complete.push(e),
            onBlur: (e) => evenements.blur.push(e),
        }),
    });
    app.use(PrimeVue);
    app.component('MultiSelect', MultiSelect);
    app.component('Textarea', Textarea);
    app.mount(el);
    montages.push({ app, el });
    await attendre();
    return { el, modele, evenements };
};
afterEach(() => { montages.forEach(({ app, el }) => { app.unmount(); el.remove(); }); montages = []; });

describe('règle urlOuLocal', () => {
    it.each([
        'https://exemple.com', 'https://api.edusign.fr/v1?x=1', 'http://localhost', 'http://localhost:8000/api',
        'http://127.0.0.1:8080', 'http://[::1]:3000/',
    ])('accepte %s', (url) => expect(validateField(url, [validationRules.urlOuLocal]).isValid).toBe(true));

    it.each(['edusign', 'ftp://exemple.com', 'http://localhost:abc', 'http://intranet', 'localhost:8000'])(
        'refuse %s', (url) => expect(validateField(url, [validationRules.urlOuLocal]).isValid).toBe(false));

    it('laisse la règle url inchangée', () => {
        expect(validateField('http://localhost:8000', [validationRules.url]).isValid).toBe(false);
        expect(validateField('https://exemple.com', [validationRules.url]).isValid).toBe(true);
    });
});

describe('ValidatedInput', () => {
    it('garde le rendu par défaut : marge, conteneur et attributs non déclarés sur le conteneur', async () => {
        const { el } = await monter({ name: 'champ', label: 'Champ', class: 'perso', 'data-test': 'conteneur' }, 'a');
        const racine = el.querySelector('.validated-input');
        expect(racine.classList.contains('validated-input--compact')).toBe(false);
        expect(racine.classList.contains('perso')).toBe(true);
        expect(racine.dataset.test).toBe('conteneur');
        expect(el.querySelector('#champ').hasAttribute('data-test')).toBe(false);
    });

    it('supprime la marge avec compact et transmet inputAttrs au champ', async () => {
        const { el } = await monter({ name: 'champ', compact: true, inputAttrs: { 'aria-label': 'Recherche', autocomplete: 'off' } });
        expect(el.querySelector('.validated-input').classList.contains('validated-input--compact')).toBe(true);
        const input = el.querySelector('#champ');
        expect(input.getAttribute('aria-label')).toBe('Recherche');
        expect(input.getAttribute('autocomplete')).toBe('off');
    });

    it('émet blur vers le parent (texte et zone de texte)', async () => {
        for (const type of ['text', 'textarea']) {
            const { el, evenements } = await monter({ name: `champ-${type}`, type });
            el.querySelector(`#champ-${type}`).dispatchEvent(new Event('blur'));
            await attendre();
            expect(evenements.blur, type).toHaveLength(1);
        }
    });

    it('type email : champ texte natif de type email, validé par la règle email', async () => {
        const { el, modele, evenements } = await monter({ name: 'mail', type: 'email', rules: [validationRules.email] });
        const input = el.querySelector('#mail');
        expect(input.getAttribute('type')).toBe('email');
        input.value = 'pas-un-mail';
        input.dispatchEvent(new Event('input'));
        await attendre();
        expect(modele.value).toBe('pas-un-mail');
        expect(evenements.validation.at(-1).isValid).toBe(false);
    });

    it('désactive un mot de passe et transmet ses attributs', async () => {
        const { el } = await monter({ name: 'secret', type: 'password', disabled: true, inputAttrs: { autocomplete: 'new-password' } });
        const input = el.querySelector('#secret');
        expect(input.disabled).toBe(true);
        expect(input.getAttribute('autocomplete')).toBe('new-password');
    });

    it('ne change pas un mot de passe sans disabled', async () => {
        const { el } = await monter({ name: 'secret', type: 'password' });
        expect(el.querySelector('#secret').disabled).toBe(false);
    });

    it('transmet rows et spellcheck au textarea, sans rows par défaut', async () => {
        const { el } = await monter({ name: 'json', type: 'textarea', rows: 16, inputAttrs: { spellcheck: 'false' } });
        expect(el.querySelector('#json').getAttribute('rows')).toBe('16');
        expect(el.querySelector('#json').getAttribute('spellcheck')).toBe('false');
        const autre = await monter({ name: 'texte', type: 'textarea' });
        expect(autre.el.querySelector('#texte').hasAttribute('rows')).toBe(false);
    });

    it('affiche les valeurs multiples en puces avec display="chip", en liste par défaut', async () => {
        const options = [{ label: 'FI', value: 'FI' }, { label: 'FC', value: 'FC' }];
        const puces = await monter({ name: 'm1', type: 'multiselect', options, display: 'chip' }, ['FI']);
        expect(puces.el.querySelector('.p-multiselect-chip-item')).not.toBeNull();
        const liste = await monter({ name: 'm2', type: 'multiselect', options }, ['FI']);
        expect(liste.el.querySelector('.p-multiselect-chip-item')).toBeNull();
        expect(liste.el.textContent).toContain('FI');
    });

    it('type toggle : libellé à côté de l’interrupteur, valeur booléenne et validation', async () => {
        const { el, modele, evenements } = await monter({ name: 'actif', type: 'toggle', label: 'Actif', rules: [{ validate: v => v === true, message: 'À activer.' }] }, false);
        const input = el.querySelector('#actif');
        expect(input.type).toBe('checkbox');
        expect(el.querySelector('label[for="actif"]').textContent).toContain('Actif');
        expect(el.querySelectorAll('label').length).toBe(1);
        expect(evenements.validation.at(-1)).toEqual({ isValid: false, errorMessage: 'À activer.' });
        input.click();
        await attendre();
        expect(modele.value).toBe(true);
        expect(evenements.validation.at(-1)).toEqual({ isValid: true, errorMessage: null });
    });

    it('type checkbox : case seule, valeur booléenne et validation', async () => {
        const { el, modele, evenements } = await monter({ name: 'accepte', type: 'checkbox', label: 'J’accepte', rules: [{ validate: v => v === true, message: 'À cocher.' }] }, false);
        const input = el.querySelector('#accepte');
        expect(input.type).toBe('checkbox');
        expect(el.querySelector('label[for="accepte"]').textContent).toContain('J’accepte');
        expect(el.querySelectorAll('label').length).toBe(1);
        input.click();
        await attendre();
        expect(modele.value).toBe(true);
        expect(evenements.validation.at(-1)).toEqual({ isValid: true, errorMessage: null });
    });

    it('type checkbox-group : une case par option, valeur tableau', async () => {
        const options = [{ label: 'FI', value: 'fi' }, { label: 'FA', value: 'fa' }, { label: 'FC', value: 'fc', disabled: true }];
        const { el, modele } = await monter({ name: 'regimes', type: 'checkbox-group', label: 'Régimes', options }, ['fi']);
        const cases = el.querySelectorAll('input[type="checkbox"]');
        expect(cases.length).toBe(3);
        expect(cases[0].checked).toBe(true);
        expect(cases[2].disabled).toBe(true);
        el.querySelector('#regimes-fa').click();
        await attendre();
        expect(modele.value).toEqual(['fi', 'fa']);
    });

    it('type autocomplete : propositions, événement complete et règle de sélection', async () => {
        const regle = { validate: v => !!v?.id, message: 'Sélectionnez un personnel.' };
        const { el, modele, evenements } = await monter({
            name: 'personnel', type: 'autocomplete', label: 'Personnel', suggestionLabel: 'libelle',
            suggestions: [{ id: 1, libelle: 'Jean Test' }], rules: [validationRules.required, regle],
        });
        const input = el.querySelector('#personnel');
        expect(el.querySelector('label[for="personnel"]')).not.toBeNull();
        input.value = 'Jea';
        input.dispatchEvent(new Event('input'));
        await new Promise(r => setTimeout(r, 400));
        await attendre();
        expect(evenements.complete.at(-1)?.query).toBe('Jea');
        expect(evenements.validation.at(-1)).toEqual({ isValid: false, errorMessage: 'Sélectionnez un personnel.' });
        modele.value = { id: 1, libelle: 'Jean Test' };
        await attendre();
        expect(evenements.validation.at(-1)).toEqual({ isValid: true, errorMessage: null });
        expect(el.querySelector('#personnel').value).toBe('Jean Test');
    });
});
