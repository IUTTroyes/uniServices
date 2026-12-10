import { defineComponent, h, onMounted, ref, watch } from 'vue';
import { validateField } from '@components/utils/formValidation';

/**
 * Substitut de ValidatedInput pour les tests qui simulent `@components` (le vrai composant importe `@components`,
 * ce qui boucle dans une fabrique vi.mock). Il applique les vraies règles via validateField et émet `validation`
 * comme FormValidator : au montage puis à chaque changement de valeur.
 */
export default defineComponent({
    props: ['modelValue', 'rules', 'name', 'label', 'type', 'options', 'disabled', 'placeholder', 'suggestions'],
    emits: ['update:modelValue', 'validation', 'complete'],
    setup(props, { emit }) {
        const erreur = ref(null);
        const valider = () => {
            const resultat = validateField(props.modelValue, props.rules);
            erreur.value = resultat.errorMessage;
            emit('validation', resultat);
        };
        onMounted(valider);
        watch(() => props.modelValue, valider);
        return () => h('div', { 'data-test': `validated-${props.name}`, 'data-type': props.type ?? 'text' }, [
            props.label ? h('label', { for: props.name }, props.label) : null,
            ['select', 'multiselect'].includes(props.type)
                ? h('div', { id: props.name, 'data-options': JSON.stringify(props.options ?? []) })
                : props.type === 'toggle'
                ? h('input', { id: props.name, type: 'checkbox', checked: !!props.modelValue, disabled: props.disabled,
                    onChange: (e) => emit('update:modelValue', e.target.checked) })
                : h(props.type === 'textarea' ? 'textarea' : 'input', {
                    id: props.name, value: props.modelValue ?? '', disabled: props.disabled,
                    onInput: (e) => emit('update:modelValue', e.target.value),
                }),
            erreur.value ? h('small', { 'data-test': 'erreur-validation' }, erreur.value) : null,
        ]);
    },
});
