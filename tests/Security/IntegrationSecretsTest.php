<?php

namespace App\Tests\Security;

use App\Entity\Etablissement;
use App\Organisation\IntegrationCatalog;
use App\Organisation\ModuleCatalog;
use App\Organisation\SecretCipher;
use App\Service\Etablissement\EtablissementSettingsService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/** Les clés API sont chiffrées en base et ne quittent jamais le serveur. */
final class IntegrationSecretsTest extends TestCase
{
    private function cipher(): SecretCipher
    {
        if (!function_exists('sodium_crypto_secretbox')) self::markTestSkipped('Extension sodium absente.');
        return new SecretCipher(base64_encode(str_repeat('k', SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));
    }

    public function testChiffrementEtDechiffrement(): void
    {
        $cipher = $this->cipher();
        $chiffre = $cipher->chiffrer('cle-secrete');
        self::assertTrue(SecretCipher::estChiffre($chiffre));
        self::assertStringNotContainsString('cle-secrete', $chiffre);
        self::assertSame('cle-secrete', $cipher->dechiffrer($chiffre));
        self::assertSame('historique', $cipher->dechiffrer('historique'), 'Une valeur en clair reste lisible.');
        self::assertNull((new SecretCipher(base64_encode(str_repeat('x', SODIUM_CRYPTO_SECRETBOX_KEYBYTES))))->dechiffrer($chiffre), 'Une autre clé ne déchiffre pas.');
    }

    public function testSansCleAucunSecretNEstEnregistre(): void
    {
        self::assertFalse((new SecretCipher())->disponible());
        $this->expectException(BadRequestHttpException::class);
        (new SecretCipher(''))->chiffrer('cle');
    }

    public function testMasqueEtPreparation(): void
    {
        $cipher = $this->cipher();
        $stockes = ['integrations' => ['edusign' => ['apiKey' => $cipher->chiffrer('ancienne'), 'enabled' => true]]];
        $masques = IntegrationCatalog::masquer($stockes);
        self::assertSame(IntegrationCatalog::MASQUE, $masques['integrations']['edusign']['apiKey']);
        self::assertTrue($masques['integrations']['edusign']['enabled']);

        $conserve = IntegrationCatalog::preparerSecrets($masques, $stockes, $cipher);
        self::assertSame($stockes['integrations']['edusign']['apiKey'], $conserve['integrations']['edusign']['apiKey'], 'Le masque conserve la clé.');

        $nouvelle = IntegrationCatalog::preparerSecrets(['integrations' => ['orebut' => ['apiKey' => 'nouvelle']]], $stockes, $cipher);
        self::assertSame('nouvelle', $cipher->dechiffrer($nouvelle['integrations']['orebut']['apiKey']));

        $effacee = IntegrationCatalog::preparerSecrets(['integrations' => ['edusign' => ['apiKey' => '']]], $stockes, $cipher);
        self::assertNull($effacee['integrations']['edusign']['apiKey']);

        $masqueSansValeur = IntegrationCatalog::preparerSecrets(['integrations' => ['orebut' => ['apiKey' => IntegrationCatalog::MASQUE]]], [], $cipher);
        self::assertSame([], $masqueSansValeur['integrations']['orebut'], 'Un masque sans valeur stockée hérite.');
    }

    public function testLeServiceDechiffreEtLApiMasque(): void
    {
        $cipher = $this->cipher();
        $e = (new Etablissement())->setSettings(['integrations' => ['edusign' => ['apiKey' => $cipher->chiffrer('cle-edusign')]]]);
        self::assertSame('cle-edusign', (new EtablissementSettingsService(null, $cipher))->getEdusignApiKey($e));
        self::assertNull((new EtablissementSettingsService())->getEdusignApiKey($e), 'Sans clé de déchiffrement, aucun secret chiffré n’est renvoyé.');
        self::assertSame(IntegrationCatalog::MASQUE, $e->getSettingsPublics()['integrations']['edusign']['apiKey']);
    }

    public function testLesDefautsSuiventLeCatalogue(): void
    {
        $settings = (new Etablissement())->getSettings()['integrations'];
        self::assertSame(array_keys(IntegrationCatalog::DEFINITIONS), array_keys($settings));
        self::assertSame(['enabled' => false, 'apiUrl' => null, 'apiKey' => null], $settings['orebut']);
    }

    public function testModulesInstalles(): void
    {
        $catalogue = new ModuleCatalog(['FinanceBundle' => 'FinanceBundle\\FinanceBundle', 'StageBundle' => 'StageBundle\\StageBundle']);
        self::assertSame(['finance', 'stage'], $catalogue->cles());
        self::assertTrue($catalogue->existe('stages'), 'L’ancien nom est accepté.');
        self::assertFalse($catalogue->existe('helpdesk'));
    }
}
