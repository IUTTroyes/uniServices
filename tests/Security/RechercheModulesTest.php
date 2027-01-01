<?php

namespace App\Tests\Security;

use App\Entity\Users\Personnel;
use App\Recherche\GroupeRecherche;
use App\Recherche\RechercheFournisseurInterface;
use App\Recherche\RechercheGlobale;
use App\Recherche\ResultatRecherche;
use App\Security\UserPackageResolver;
use PHPUnit\Framework\TestCase;

/** La recherche n'interroge que les catégories dont le module est actif et que la personne a le droit de voir. */
final class RechercheModulesTest extends TestCase
{
    public function testSeulesLesCategoriesActivesEtAutoriseesSontInterrogees(): void
    {
        $packages = $this->createStub(UserPackageResolver::class);
        $packages->method('hasPackage')->willReturnCallback(static fn ($user, string $module): bool => $module === 'intranet');
        $recherche = new RechercheGlobale([
            $this->fournisseur('actif', 'intranet', autorise: true),
            $this->fournisseur('module-inactif', 'stage', autorise: true),
            $this->fournisseur('sans-droit', 'intranet', autorise: false),
        ], $packages);

        self::assertSame(['actif'], array_column($recherche->rechercher(new Personnel(), 'abc'), 'type'));
        self::assertSame([], $recherche->rechercher(new Personnel(), 'abc', 'module-inactif'), 'Demander le type n’ouvre rien');
    }

    private function fournisseur(string $type, string $module, bool $autorise): RechercheFournisseurInterface
    {
        $fournisseur = $this->createMock(RechercheFournisseurInterface::class);
        $fournisseur->method('type')->willReturn($type);
        $fournisseur->method('module')->willReturn($module);
        $fournisseur->method('accessible')->willReturn($autorise);
        // Refusé : aucune requête.
        $fournisseur->expects($type === 'actif' ? self::atLeastOnce() : self::never())->method('rechercher')
            ->willReturn(new GroupeRecherche($type, $type, 1, [new ResultatRecherche($type, 1, 'T', 'S', 'pi', '/x')]));

        return $fournisseur;
    }
}
