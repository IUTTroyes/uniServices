import { describe, it, expect } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { construirePages, filtrerPages } from './indexPages.js';

const vide = { template: '<div />' };
const router = createRouter({
  history: createMemoryHistory(),
  routes: [
    { path: '/intranet/', component: vide, meta: { package: 'intranet' } },
    { path: '/intranet/agenda', component: vide, meta: { package: 'intranet' } },
    { path: '/intranet/trombinoscope', component: vide, meta: { package: 'intranet' } },
    { path: '/stage/', component: vide, meta: { package: 'stages' } },
    { path: '/auth/configuration', component: vide, meta: { permission: 'canAccessConfiguration' } },
    { path: '/auth/configuration/emails', component: vide, meta: { permission: 'canAccessConfiguration', breadcrumb: [{ label: 'Configuration' }, { label: 'Modèles de courriel' }] } },
    { path: '/auth/configuration/fiche/:id', component: vide, meta: { permission: 'canAccessConfiguration', breadcrumb: [{ label: 'Fiche' }] } },
    { path: '/:pathMatch(.*)*', redirect: '/404' },
  ],
});

const bundles = [
  { name: 'intranet', menu: { label: 'Intranet', items: [
    { label: 'Dashboard', to: '/intranet/' },
    { label: 'Agenda', to: '/intranet/agenda' },
    { label: 'Trombinoscope', to: '/intranet/trombinoscope', permission: 'isPersonnel' },
    { label: 'Écran disparu', to: '/intranet/inconnu' },
  ] } },
  { name: 'stages', menu: { label: 'Stages', items: [{ label: 'Tableau de bord', to: '/stage/' }] } },
];

const titres = (droits, modules, isPersonnel) => construirePages({
  bundles,
  router,
  hasPermission: (permission) => droits.includes(permission),
  hasPackage: (nom) => modules.includes(nom),
  isPersonnel,
}).map((page) => page.titre);

describe('pages de la recherche globale', () => {
  it('ne propose à un étudiant que les menus de ses droits et modules actifs', () => {
    expect(titres([], ['intranet'], false)).toEqual(['Dashboard', 'Agenda']);
  });

  it('ajoute les sous-pages protégées au personnel habilité, sans les routes à paramètre', () => {
    expect(titres(['isPersonnel', 'canAccessConfiguration'], ['intranet', 'stages'], true))
      .toEqual(['Dashboard', 'Agenda', 'Trombinoscope', 'Tableau de bord', 'Modèles de courriel']);
    expect(titres(['isPersonnel'], ['intranet'], true)).not.toContain('Modèles de courriel');
  });

  it('cherche sans tenir compte des accents ni de la casse, sur le titre et le module', () => {
    const pages = [
      { titre: 'Modèles de courriel', sousTitre: 'Configuration' },
      { titre: 'Tableau de bord', sousTitre: 'Stages' },
    ];
    expect(filtrerPages(pages, 'MODELES')).toHaveLength(1);
    expect(filtrerPages(pages, 'tableau stage')).toHaveLength(1);
    expect(filtrerPages(pages, 'inconnu')).toEqual([]);
    expect(filtrerPages(pages, '  ')).toEqual([]);
  });
});

describe('synonymes', () => {
  const pages = [
    { id: '/a', titre: 'Mes convocations', sousTitre: 'Stages', lien: '/a' },
    { id: '/b', titre: 'Notifications', sousTitre: 'Mon compte', lien: '/b' },
    { id: '/c', titre: 'Absences', sousTitre: 'Intranet', lien: '/c' },
  ];
  it('mène à la page du même sujet, sans confondre des mots voisins', () => {
    expect(filtrerPages(pages, 'convention').map((p) => p.id)).toEqual(['/a']);
    expect(filtrerPages(pages, 'assid').map((p) => p.id)).toEqual(['/c']);
    expect(filtrerPages(pages, 'bulletin')).toEqual([]);
  });
});

