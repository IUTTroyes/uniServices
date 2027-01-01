// @vitest-environment jsdom
// Page de réponse : les sections répétées partagent les mêmes questions, jamais les mêmes réponses.
import { describe, it, expect, vi } from 'vitest';
import { createApp, defineComponent, h } from 'vue';
import { createPinia } from 'pinia';
import PrimeVue from 'primevue/config';

vi.mock('vue-router', () => ({ useRoute: () => ({ params: { token: 'jeton' }, query: {}, meta: {} }) }));
vi.mock('@components', async () => ({
  EmptyState: defineComponent({ setup: () => () => h('div') }),
  ErrorState: defineComponent({ setup: () => () => h('div') }),
  HeaderComponent: defineComponent({ props: ['titre'], setup: p => () => h('h1', p.titre) }),
  ListSkeleton: defineComponent({ setup: () => () => h('div') }),
  ValidatedInput: defineComponent({
    props: ['modelValue'],
    emits: ['update:modelValue'],
    setup: (p, { emit }) => () => h('input', { value: p.modelValue ?? '', onInput: e => emit('update:modelValue', e.target.value) }),
  }),
}));
vi.mock('@helpers/toast.js', () => ({ showDanger: vi.fn(), showSuccess: vi.fn() }));

const service = vi.hoisted(() => ({
  getInvitationService: vi.fn(async () => ({ questionnaireTitle: 'Enquête', sections: [{ publishedSectionInstanceId: 1, title: 'UX' }, { publishedSectionInstanceId: 2, title: 'Anglais' }] })),
  getInvitationSectionService: vi.fn(async () => ({ questions: [{ questionId: 7, typeQuestion: 'text_short', label: 'Votre avis', required: false }] })),
  saveInvitationAnswersService: vi.fn(async () => ({})),
  submitInvitationService: vi.fn(async () => ({})),
}));
vi.mock('@/service/questionnaire_service', () => service);

import SurveyTakeView from '../views/Questionnaire/SurveyTakeView.vue';

const attendre = () => new Promise(resolve => setTimeout(resolve, 20));

describe('réponse à un questionnaire', () => {
  it('ne recopie pas la réponse d\'une section répétée dans la suivante', async () => {
    const racine = document.body.appendChild(document.createElement('div'));
    const app = createApp(SurveyTakeView).use(createPinia()).use(PrimeVue);
    app.mount(racine);
    await attendre();

    const champ = racine.querySelector('input');
    champ.value = 'Avis UX';
    champ.dispatchEvent(new Event('input'));
    racine.querySelector('form').dispatchEvent(new Event('submit', { cancelable: true }));
    await attendre();

    expect(racine.textContent).toContain('Anglais');
    expect(racine.querySelector('input').value).toBe('');
    expect(service.saveInvitationAnswersService).toHaveBeenCalledWith('jeton', {
      publishedSectionInstanceId: 1,
      answers: [{ questionId: 7, value: 'Avis UX' }],
    });
    app.unmount();
  });
});
