import { afterEach, describe, expect, it, vi } from 'vitest';
import api from '../../../../shared/helpers/axios.js';
import { envoyerMessageAssistantService } from '../service/assistantService.js';

describe('assistantService', () => {
  const adaptateur = api.defaults.adapter;

  afterEach(() => {
    api.defaults.adapter = adaptateur;
    vi.restoreAllMocks();
  });

  it('laisse l’écran traiter une panne du modèle, sans quitter la page', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => {});
    let configuration;
    api.defaults.adapter = async (config) => {
      configuration = config;
      throw Object.assign(new Error('503'), { config, response: { status: 503, data: { message: 'Indisponible' }, headers: {} } });
    };
    const adresse = window.location.href;

    await expect(envoyerMessageAssistantService([{ role: 'user', content: 'Bonjour' }])).rejects.toThrow('503');

    expect(configuration.erreurServeurLocale).toBe(true);
    expect(window.location.href).toBe(adresse);
  });
});
