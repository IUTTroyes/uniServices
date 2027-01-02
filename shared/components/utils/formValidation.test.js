import { describe, expect, it } from 'vitest';
import { validateField, validationRules } from './formValidation.js';

describe('règle required', () => {
  it('accepte une date et refuse une date invalide ou absente', () => {
    expect(validateField(new Date(2026, 2, 2), validationRules.required).isValid).toBe(true);
    expect(validateField(new Date('x'), validationRules.required).isValid).toBe(false);
    expect(validateField(null, validationRules.required).isValid).toBe(false);
  });
});
