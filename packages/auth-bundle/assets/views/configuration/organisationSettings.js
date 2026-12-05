export const parseOrganisationSettings = (text) => {
  const settings = JSON.parse(text);
  if (settings === null || Array.isArray(settings) || typeof settings !== 'object') {
    throw new Error('La configuration doit être un objet JSON.');
  }
  return settings;
};

export const setIntegrationUrl = (settings, integration, value) => {
  const result = structuredClone(settings);
  if (value === undefined) {
    if (result.integrations?.[integration]) {
      delete result.integrations[integration].apiUrl;
      if (!Object.keys(result.integrations[integration]).length) delete result.integrations[integration];
      if (!Object.keys(result.integrations).length) delete result.integrations;
    }
  } else {
    result.integrations ??= {};
    result.integrations[integration] ??= {};
    result.integrations[integration].apiUrl = value;
  }
  return result;
};