import { describe, expect, it } from 'vitest';
import { structurerTexte } from './texteStructure.js';

describe('structurerTexte', () => {
  it('sépare paragraphes et listes sans interpréter le HTML', () => {
    expect(structurerTexte('Objectif :\r\n- un\r\n• deux\r\n\r\n<b>fin</b>\nsuite')).toEqual([
      { paragraphe: 'Objectif :' },
      { liste: ['un', 'deux'] },
      { paragraphe: '<b>fin</b>\nsuite' },
    ]);
    expect(structurerTexte(null)).toEqual([]);
  });
});
