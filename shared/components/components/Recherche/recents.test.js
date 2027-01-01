import { beforeEach, describe, expect, it } from 'vitest';
import { ajouterRecent, effacerRecents, lireRecents } from './recents.js';

const element = (n) => ({ type: 'page', id: n, titre: `Page ${n}`, sousTitre: 'M', icone: 'pi', lien: `/p${n}`, action: () => {} });

describe('récents de la recherche', () => {
  beforeEach(() => localStorage.clear());

  it('garde les derniers, sans doublon, le plus récent d’abord', () => {
    [1, 2, 3, 4, 5, 6, 7, 2].forEach((n) => ajouterRecent('personnel-1', element(n)));
    expect(lireRecents('personnel-1').map((r) => r.id)).toEqual([2, 7, 6, 5, 4, 3]);
    expect(lireRecents('personnel-1')[0].action).toBeUndefined();
  });

  it('sépare les comptes et s’efface', () => {
    ajouterRecent('personnel-1', element(1));
    expect(lireRecents('etudiant-1')).toEqual([]);
    expect(lireRecents(null)).toEqual([]);
    effacerRecents('personnel-1');
    expect(lireRecents('personnel-1')).toEqual([]);
  });
});
