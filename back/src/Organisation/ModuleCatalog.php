<?php

namespace App\Organisation;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Modules activables par établissement, déduits des bundles réellement installés.
 * Le socle (auth, core) est toujours actif et n'apparaît pas ici.
 */
final class ModuleCatalog
{
    /** Nom court du bundle → clé de module (celle des colonnes `bundles` et `packages`) et libellé. */
    public const MODULES = [
        'IntranetBundle' => ['intranet', 'Intranet'],
        'FinanceBundle' => ['finance', 'Finances'],
        'HelpdeskBundle' => ['helpdesk', 'Helpdesk'],
        'ParcautoBundle' => ['parcauto', 'Parc automobile'],
        'QuestionnaireBundle' => ['questionnaire', 'Questionnaires'],
        'UnifolioBundle' => ['unifolio', 'Unifolio'],
        'StageBundle' => ['stage', 'Stages'],
        'DocumentBundle' => ['documents', 'Documents'],
        'MessageBundle' => ['message', 'Messages'],
    ];

    /** @param array<string, class-string> $bundles */
    public function __construct(#[Autowire('%kernel.bundles%')] private readonly array $bundles = []) {}

    /** @return list<array{cle: string, libelle: string}> */
    public function modules(): array
    {
        $modules = [];
        foreach (self::MODULES as $bundle => [$cle, $libelle]) {
            if (isset($this->bundles[$bundle])) $modules[] = ['cle' => $cle, 'libelle' => $libelle];
        }
        return $modules;
    }

    /** @return list<string> */
    public function cles(): array
    {
        return array_column($this->modules(), 'cle');
    }

    public function existe(string $cle): bool
    {
        return in_array(\App\Security\UserPackageResolver::canonique($cle), $this->cles(), true);
    }

    /**
     * Packages d'une affectation : uniquement des modules installés (400 sinon).
     *
     * @param array<mixed> $packages
     */
    public function verifierPackages(array $packages): void
    {
        foreach ($packages as $package) {
            if (!is_string($package) || !$this->existe($package)) throw new BadRequestHttpException('Module invalide.');
        }
    }
}
