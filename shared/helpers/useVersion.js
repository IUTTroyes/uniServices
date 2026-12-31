// Version publiée, tenue à jour par release-please.
import manifeste from '../../.release-please-manifest.json';


export function useVersion() {
  const version = manifeste['.'];
  return { version };
}
