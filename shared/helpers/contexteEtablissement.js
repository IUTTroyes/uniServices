const key = 'uniservices.etablissement';

export const etablissementSelectionne = () => {
  try { return sessionStorage.getItem(key); } catch { return null; }
};

export const enregistrerEtablissement = (id) => {
  sessionStorage.removeItem('uniservices.departement');
  if (id == null) { sessionStorage.removeItem(key); sessionStorage.removeItem('uniservices.parcauto.global'); }
  else sessionStorage.setItem(key, String(id));
};

export const prepareContexteEtablissement = (config) => {
  const id = etablissementSelectionne();
  config._etablissement = id;
  if ((!config.method || config.method.toLowerCase() === 'get') && config.url?.startsWith('/api/parcauto') && sessionStorage.getItem('uniservices.parcauto.global') === 'true') {
    config.params = { ...config.params, perimetre: 'instance' };
  }
  if (id && !config.url?.includes('/api/organisation/contexte') && !config.url?.includes('/api/login')) {
    config.headers ??= {};
    config.headers['X-Etablissement'] ??= id;
    const department = sessionStorage.getItem('uniservices.departement');
    if (department && String(config.headers['X-Etablissement']) === id) config.headers['X-Departement'] = department;
  }
  return config;
};

export const reponseEtablissementObsolete = (response) =>
  response.config?._etablissement !== undefined && response.config._etablissement !== etablissementSelectionne();
