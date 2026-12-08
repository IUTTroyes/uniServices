import { showSuccess, showDanger } from '@helpers/toast.js'
import { normalizeCollectionResponse } from '@helpers/collectionResponse.js'

/** Message lisible d'une erreur d'API : liste « erreurs » (UniFolio), violations (422), message ou détail du serveur, sinon le message prévu. */
const messageErreur = (error, defaut) => {
  const data = error?.response?.data
  if (Array.isArray(data?.erreurs) && data.erreurs.length > 0) return data.erreurs.join(' ')
  if (Array.isArray(data?.violations) && data.violations.length > 0) {
    const messages = [...new Set(data.violations.map(v => v.message).filter(Boolean))]
    if (messages.length > 0) return messages.join('\n')
  }
  return data?.message || data?.detail || data?.['hydra:description'] || data?.error || defaut || error?.message
}

const apiCall = async (serviceMethod, args = [], successMessage = 'Operation Successful', errorMessage = 'An error occurred', showToast = true) => {
  try {
    const response = await serviceMethod(...args)
    if (response.status === 200 || response.status === 201 || response.status === 204) {
      if (showToast) showSuccess(successMessage)
    } else {
      if (showToast) showDanger(errorMessage)
    }
    const data = response.data

    if (
      Array.isArray(data)
      || data?.member !== undefined
      || data?.['hydra:member'] !== undefined
    ) {
      return normalizeCollectionResponse(data)
    }

    return data
  } catch (error) {
    if (showToast && error.code !== 'ERR_CANCELED') showDanger(messageErreur(error, errorMessage))
    throw error
  }
}

export { messageErreur }
export default apiCall
