import { describe, expect, it } from 'vitest';
import { dateRangeError, dateToIso, isoToDate } from './dateRange.js';

describe('dateRangeError', () => {
  const plage = (options) => dateRangeError({ start: '2026-03-02', end: '2026-06-26', ...options });

  it('accepte une plage croissante', () => {
    expect(plage()).toBeNull();
  });

  it('refuse une fin avant le début, et le même jour sauf autorisation', () => {
    expect(plage({ end: '2026-03-01' })).toMatch('précède');
    expect(plage({ end: '2026-03-02' })).toMatch('postérieure');
    expect(plage({ end: '2026-03-02', allowSameDay: true })).toBeNull();
  });

  it('exige les deux dates seulement si la plage est obligatoire', () => {
    expect(plage({ end: '' })).toBeNull();
    expect(plage({ end: '', required: true })).toMatch('obligatoires');
  });

  it('respecte les bornes', () => {
    expect(plage({ min: '2026-03-03' })).toMatch('03/03/2026');
    expect(plage({ max: '2026-06-25' })).toMatch('25/06/2026');
  });
});

describe('conversions', () => {
  it('conserve le jour choisi', () => {
    expect(dateToIso(isoToDate('2026-03-29'))).toBe('2026-03-29');
    expect(dateToIso(null)).toBe('');
  });
});
