import { showSuccess, showDanger } from '@helpers/toast.js'
import { normalizeCollectionResponse } from '@helpers/collectionResponse.js'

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
    if (showToast && error.code !== 'ERR_CANCELED') showDanger(error.response?.data?.message || error.response?.data?.detail || error.message)
    throw error
  }
}

export default apiCall
