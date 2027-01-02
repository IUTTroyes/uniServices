/**
 * Form Validation Configuration
 *
 * This file contains validation rules and error messages for form inputs.
 * Each input type has specific validation rules and corresponding error messages.
 */

// Validation rules for different input types
export const validationRules = {
  // Email validation
  email: {
    pattern: /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/,
    message: "Veuillez entrer une adresse email valide"
  },

  // URL validation
  url: {
    pattern: /^https?:\/\/(www\.)?[-a-zA-Z0-9@:%._\+~#=]{1,256}\.[a-zA-Z0-9()]{1,6}\b([-a-zA-Z0-9()@:%_\+.~#?&//=]*)$/,
    message: "Veuillez entrer une URL valide (ex: https://exemple.com)"
  },

  // URL validation accepting also a local server (localhost, 127.0.0.1, [::1]) with an optional port.
  // The `url` rule stays unchanged: use this one only where a local address makes sense (integrations).
  urlOuLocal: {
    validate: value => /^https?:\/\/(localhost|127\.0\.0\.1|\[::1\])(:\d{1,5})?([/?#][^\s]*)?$/.test(value)
      || validationRules.url.pattern.test(value),
    message: "Veuillez entrer une URL valide (ex: https://exemple.com ou http://localhost:8000)"
  },

  // Phone number validation (French format)
  phone: {
    pattern: /^(?:(?:\+|00)33|0)\s*[1-9](?:[\s.-]*\d{2}){4}$/,
    message: "Veuillez entrer un numéro de téléphone valide"
  },

  // Postal code validation (French format)
  postalCode: {
    pattern: /^[0-9]{5}$/,
    message: "Veuillez entrer un code postal valide (5 chiffres)"
  },

  // Required field validation
  required: {
    validate: value => {
      if (Array.isArray(value)) return value.length > 0;
      // Une date n'a pas de clés : elle ne doit pas être jugée vide.
      if (value instanceof Date) return !Number.isNaN(value.getTime());
      if (value && typeof value === 'object') return Object.keys(value).length > 0;
      return value !== null && value !== undefined && value !== '';
    },
    message: "Ce champ est obligatoire"
  },

  // Minimum length validation
  minLength: (length) => ({
    validate: value => !value || value.length >= length,
    message: `Ce champ doit contenir au moins ${length} caractères`
  }),

  // Maximum length validation
  maxLength: (length) => ({
    validate: value => !value || value.length <= length,
    message: `Ce champ ne doit pas dépasser ${length} caractères`
  }),

  // Numeric validation
  numeric: {
    pattern: /^[0-9]+$/,
    message: "Ce champ doit contenir uniquement des chiffres"
  },

  // Alphanumeric validation
  alphanumeric: {
    pattern: /^[a-zA-Z0-9]+$/,
    message: "Ce champ doit contenir uniquement des lettres et des chiffres"
  },

  // Min numeric value validation
  minValue: (min) => ({
    validate: value => !value || parseFloat(value) >= min,
    message: `La valeur doit être supérieure ou égale à ${min}`
  }),

  // Max numeric value validation
  maxValue: (max) => ({
    validate: value => !value || parseFloat(value) <= max,
    message: `La valeur doit être inférieure ou égale à ${max}`
  }),

  // Match validation (for password confirmation, etc.)
  match: (reference, errorMessage = "Les valeurs ne correspondent pas") => ({
    validate: value => value === reference,
    message: errorMessage
  }),

  // Strong password validation (min 8 chars, 1 uppercase, 1 lowercase, 1 digit, 1 special char)
  strongPassword: {
    validate: value => {
      if (!value) return false;
      const hasMinLength = value.length >= 8;
      const hasLowerCase = /[a-z]/.test(value);
      const hasUpperCase = /[A-Z]/.test(value);
      const hasDigit = /[0-9]/.test(value);
      const hasSpecialChar = /[!@#$%^&*(),.?":{}|<>]/.test(value);
      return hasMinLength && hasLowerCase && hasUpperCase && hasDigit && hasSpecialChar;
    },
    message: "Le mot de passe doit contenir au moins 8 caractères, une majuscule, une minuscule, un chiffre et un caractère spécial (!@#$%^&*(),.?\":{}|<>)"
  }
};

/**
 * Validates a value against a validation rule
 * @param {*} value - The value to validate
 * @param {Object} rule - The validation rule
 * @returns {boolean} - Whether the value is valid
 */
export const validateValue = (value, rule) => {
  if (rule.pattern) {
    return rule.pattern.test(value);
  }
  if (rule.validate) {
    return rule.validate(value);
  }
  return true;
};

/**
 * Validates a form field value against multiple validation rules
 * @param {*} value - The value to validate
 * @param {Array|Object} rules - The validation rules to apply
 * @returns {Object} - Validation result with isValid and errorMessage properties
 */
export const validateField = (value, rules) => {
  if (!rules) {
    return { isValid: true, errorMessage: null };
  }

  // Convert single rule to array
  const ruleArray = Array.isArray(rules) ? rules : [rules];

  // Check if the field is empty
  const isEmpty = value === null || value === undefined || value === '';

  // Check if the field is required
  const isRequired = ruleArray.some(rule =>
      rule === validationRules.required ||
      (typeof rule === 'string' && rule === 'required') ||
      (rule && rule.validate && rule.validate.toString() === validationRules.required.validate.toString())
  );

  // If the field is empty and not required, skip validation
  if (isEmpty && !isRequired) {
    return { isValid: true, errorMessage: null };
  }

  for (const rule of ruleArray) {
    const isValid = validateValue(value, rule);
    if (!isValid) {
      return { isValid, errorMessage: rule.message };
    }
  }

  return { isValid: true, errorMessage: null };
};
