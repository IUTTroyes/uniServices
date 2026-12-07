<?php

namespace App\Organisation;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Chiffrement des secrets de configuration (clés API) avec sodium.
 * Clé : APP_SETTINGS_KEY, 32 octets encodés en base64
 * (php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;').
 * Les valeurs historiques en clair restent lisibles et sont chiffrées au prochain enregistrement.
 */
final class SecretCipher
{
    private const PREFIXE = 'enc:v1:';

    public function __construct(#[Autowire('%env(default::APP_SETTINGS_KEY)%')] private readonly ?string $cleEncodee = null) {}

    public static function estChiffre(?string $valeur): bool
    {
        return is_string($valeur) && str_starts_with($valeur, self::PREFIXE);
    }

    public function chiffrer(string $valeur): string
    {
        if (self::estChiffre($valeur)) return $valeur;
        $cle = $this->cle() ?? throw new BadRequestHttpException('APP_SETTINGS_KEY n’est pas configurée : impossible d’enregistrer un secret.');
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return self::PREFIXE.base64_encode($nonce.sodium_crypto_secretbox($valeur, $nonce, $cle));
    }

    /** Valeur en clair, ou null si elle ne peut pas être déchiffrée (clé absente ou différente). */
    public function dechiffrer(?string $valeur): ?string
    {
        if ($valeur === null || $valeur === '') return null;
        if (!self::estChiffre($valeur)) return $valeur;
        $cle = $this->cle();
        $brut = base64_decode(substr($valeur, strlen(self::PREFIXE)), true);
        if ($cle === null || $brut === false || strlen($brut) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return null;
        $clair = sodium_crypto_secretbox_open(substr($brut, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($brut, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $cle);
        return $clair === false ? null : $clair;
    }

    public function disponible(): bool
    {
        return $this->cle() !== null;
    }

    private function cle(): ?string
    {
        if (!function_exists('sodium_crypto_secretbox') || $this->cleEncodee === null || $this->cleEncodee === '') return null;
        $cle = base64_decode($this->cleEncodee, true);
        return $cle !== false && strlen($cle) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES ? $cle : null;
    }
}
