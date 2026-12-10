import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/**
 * Service pour l'autocomplétion des adresses via Géoplateforme (IGN)
 * API officielle française pour la recherche et le géocodage d'adresses
 * Les requêtes sont proxy-ées par le backend pour éviter les problèmes CORS
 * Documentation: https://geoplateforme.gouv.fr/
 */

// API locale (proxy vers Géoplateforme)
const API_BASE_URL = '/api/address';

/**
 * Recherche des adresses basée sur une requête de texte via Géoplateforme (IGN)
 * @param {string} query - La requête de recherche
 * @param {string} countryCode - Code du pays (ex: 'fr' pour France) - utilisé pour le contexte
 * @returns {Promise<Array>} Liste des adresses trouvées
 */
const searchAddresses = async (query, countryCode = 'fr') => {
  if (!query || query.trim().length < 3) {
    return [];
  }

  try {
    // Appel à notre endpoint API local qui proxy vers Géoplateforme
    const data = await apiCall(api.get, [`${API_BASE_URL}/search`, { params: { q: query } }], 'Adresses récupérées', 'Recherche d\'adresse impossible', false);

    // Géoplateforme retourne un objet avec une propriété "features"
    const features = data?.features || [];

    return features.map(feature => {
      const props = feature.properties || {};
      const geometry = feature.geometry || {};

      // Extraire les coordonnées (GeoJSON format)
      const coords = geometry.coordinates || [0, 0];
      const lon = coords[0];
      const lat = coords[1];

      // Construire l'adresse complète
      const fullAddress = props.label || '';

      // Extraire le code postal (postcode dans l'API BAN/Géoplateforme)
      let postalCode = props.postcode || props.postalCode || '';
      let city = props.city || props.town || '';
      let streetAddress = props.name || props.street || '';

      // Si le code postal n'est pas dans les propriétés directes, le chercher dans le libellé
      if (!postalCode) {
        const cpMatch = fullAddress.match(/\b(\d{5})\b/);
        if (cpMatch) {
          postalCode = cpMatch[1];
        }
      }

      // Si la ville est manquante et qu'on a le code postal
      if (!city && postalCode) {
        const parts = fullAddress.split(postalCode);
        if (parts[1]) {
          city = parts[1].replace(/^[,\s-]+|[,\s-]+$/g, '').trim();
        }
      }

      // Si la rue est manquante
      if (!streetAddress) {
        if (postalCode) {
          streetAddress = fullAddress.split(postalCode)[0].replace(/^[,\s-]+|[,\s-]+$/g, '').trim();
        } else {
          streetAddress = fullAddress;
        }
      }

      return {
        label: fullAddress,
        value: fullAddress,
        name: streetAddress,
        address: streetAddress,
        postalCode: postalCode,
        postcode: postalCode,
        city: city,
        country: 'France',
        lat: lat.toString(),
        lon: lon.toString(),
        raw: feature,
      };
    });
  } catch (error) {
    console.error('Erreur lors de la recherche d\'adresses via l\'API locale:', error);
    return [];
  }
};

/**
 * Obtient les détails d'une adresse sur la base de coordonnées (géocodage inversé) via Géoplateforme
 * @param {number} lat - Latitude
 * @param {number} lon - Longitude
 * @returns {Promise<Object>} Détails de l'adresse
 */
const reverseGeocode = async (lat, lon) => {
  try {
    // Appel à notre endpoint API local qui proxy vers Géoplateforme
    const data = await apiCall(api.get, [`${API_BASE_URL}/reverse`, { params: { lon, lat } }], 'Adresse récupérée', 'Géocodage impossible', false);

    const features = data?.features || [];
    if (features.length === 0) {
      return null;
    }

    const feature = features[0];
    const props = feature.properties || {};
    const fullAddress = props.label || '';

    let postalCode = props.postcode || props.postalCode || '';
    let city = props.city || props.town || '';
    let streetAddress = props.name || props.street || '';

    if (!postalCode) {
      const cpMatch = fullAddress.match(/\b(\d{5})\b/);
      if (cpMatch) {
        postalCode = cpMatch[1];
      }
    }

    if (!city && postalCode) {
      const parts = fullAddress.split(postalCode);
      if (parts[1]) {
        city = parts[1].replace(/^[,\s-]+|[,\s-]+$/g, '').trim();
      }
    }

    if (!streetAddress) {
      if (postalCode) {
        streetAddress = fullAddress.split(postalCode)[0].replace(/^[,\s-]+|[,\s-]+$/g, '').trim();
      } else {
        streetAddress = fullAddress;
      }
    }

    return {
      label: fullAddress,
      value: fullAddress,
      name: streetAddress,
      address: streetAddress,
      postalCode: postalCode,
      postcode: postalCode,
      city: city,
      country: 'France',
      lat: lat.toString(),
      lon: lon.toString(),
      raw: feature,
    };
  } catch (error) {
    console.error('Erreur lors du géocodage inversé via l\'API locale:', error);
    return null;
  }
};

export { searchAddresses, reverseGeocode };



