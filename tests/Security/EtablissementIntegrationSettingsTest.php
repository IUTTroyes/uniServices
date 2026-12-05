<?php

namespace App\Tests\Security;

use App\Entity\Etablissement;
use App\Entity\InstanceConfiguration;
use App\Service\Etablissement\EtablissementSettingsService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\ExceptionInterface;

class EtablissementIntegrationSettingsTest extends TestCase
{
    public function testDefaultsAndInheritance(): void
    {
        $etablissement = new Etablissement();
        self::assertSame(['apiUrl' => null], $etablissement->getSettings()['integrations']['edt']);
        self::assertSame(['apiUrl' => null], $etablissement->getSettings()['integrations']['maquette']);

        $configuration = (new InstanceConfiguration())->setSettings(['integrations' => [
            'edt' => ['apiUrl' => 'https://global-edt.example'],
            'maquette' => ['apiUrl' => 'https://global-maquette.example'],
        ]]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->with(InstanceConfiguration::class, 1)->willReturn($configuration);
        $service = new EtablissementSettingsService($em);
        self::assertSame('https://global-edt.example', $service->getEdtApiUrl($etablissement));
        self::assertSame('https://global-maquette.example', $service->getMaquetteApiUrl($etablissement));

        $overrides = ['integrations' => ['edt' => ['apiUrl' => null], 'maquette' => ['apiUrl' => '']]];
        $etablissement->setSettings($overrides);
        self::assertSame($overrides, $etablissement->getSettingsOverrides());
        self::assertNull($service->getEdtApiUrl($etablissement));
        self::assertSame('', $service->getMaquetteApiUrl($etablissement));

        $etablissement->setSettings(['integrations' => ['edt' => ['apiUrl' => 'https://local.example']]]);
        self::assertSame('https://local.example', $service->getEdtApiUrl($etablissement));
        self::assertSame('https://global-maquette.example', $service->getMaquetteApiUrl($etablissement));
    }

    public function testInvalidIntegrationSettingsAreRejected(): void
    {
        foreach (['edt', 'maquette'] as $integration) {
            foreach ([['apiUrl' => 123], ['unknown' => 'value'], 'invalid'] as $value) {
                try {
                    (new Etablissement())->setSettings(['integrations' => [$integration => $value]]);
                    self::fail('Invalid integration settings must be rejected');
                } catch (ExceptionInterface $exception) {
                    self::assertNotSame('', $exception->getMessage());
                }
            }
        }
    }
}