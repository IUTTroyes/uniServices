import { describe, expect, it, vi } from 'vitest';
import { createApp, h, nextTick } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';

vi.mock('@utils/permissions', () => ({ hasPermission: () => false }));

const { enseignementCourant, filArianeEnseignement } = await import('./filArianeEnseignement.js');

describe('fil d’Ariane d’un enseignement', () => {
  it('suit le nom renseigné par la fiche, sans lien vers une page interdite', async () => {
    const Vue = { props: ['items'], render() { return h('p', this.items.map((i) => `${i.label}${i.route ? '*' : ''}`).join(' > ')); } };
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/', component: Vue, props: () => ({ items: filArianeEnseignement() }) }],
    });
    router.push('/');
    await router.isReady();
    const zone = document.createElement('div');
    createApp({ render: () => h(RouterView) }).use(router).mount(zone);

    expect(zone.textContent).toBe('Dashboard* > Pédagogie > Enseignement');
    enseignementCourant.value = 'R1.06';
    await nextTick();
    expect(zone.textContent).toBe('Dashboard* > Pédagogie > R1.06');
  });
});
