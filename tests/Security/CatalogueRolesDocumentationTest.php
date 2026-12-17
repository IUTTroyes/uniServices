<?php

namespace App\Tests\Security;

use App\Security\PermissionDefinition;
use App\Security\PermissionProviderInterface;
use App\Security\PermissionRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Le catalogue des rôles (docs/ROLES_ET_ACCES.md §5), l'aide (shared/utils/aideAcces.js) et le catalogue front
 * (shared/utils/roleCatalog.js) suivent le registre : un rôle ajouté, renommé ou supprimé fait échouer ce test.
 */
final class CatalogueRolesDocumentationTest extends TestCase
{
    /** Seul nom hors registre accepté : l'identifiant JavaScript ROLE_MAP (roleCatalog.js), qui n'est pas un rôle. */
    private const HORS_REGISTRE = ['ROLE_MAP'];

    /** Section qui consigne les anciens noms repris par app:roles:migrer : exclue du contrôle des rôles cités. */
    private const SECTION_ANCIENS_ROLES = '### 5.3 Anciens rôles';

    private static function racine(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function registre(): PermissionRegistry
    {
        $providers = [];
        $fichiers = array_merge(
            glob(self::racine().'/back/src/Security/*PermissionProvider.php') ?: [],
            glob(self::racine().'/packages/*/src/Security/*PermissionProvider.php') ?: [],
        );
        foreach ($fichiers as $fichier) {
            preg_match('/^namespace\s+([^;]+);/m', (string) file_get_contents($fichier), $m);
            $classe = $m[1].'\\'.basename($fichier, '.php');
            if (is_subclass_of($classe, PermissionProviderInterface::class)) $providers[] = new $classe();
        }
        self::assertGreaterThan(1, count($providers), 'Providers de permissions introuvables.');
        return new PermissionRegistry($providers);
    }

    /** @return array<string, list<string>> Cellules des lignes du catalogue §5, indexées par rôle. */
    private static function lignesCatalogue(): array
    {
        $doc = (string) file_get_contents(self::racine().'/docs/ROLES_ET_ACCES.md');
        $debut = strpos($doc, '## 5. Catalogue des rôles');
        $fin = strpos($doc, '## 6.');
        self::assertNotFalse($debut);
        self::assertNotFalse($fin);
        $lignes = [];
        foreach (explode("\n", substr($doc, $debut, $fin - $debut)) as $ligne) {
            if (!preg_match('/^\| `([A-Z_]+)` \|/', $ligne, $m)) continue;
            self::assertArrayNotHasKey($m[1], $lignes, $m[1].' figure deux fois dans le catalogue.');
            $lignes[$m[1]] = array_map('trim', array_slice(explode('|', $ligne), 1, -1));
        }
        return $lignes;
    }

    /** @return list<string> */
    private static function rolesCites(string $texte): array
    {
        preg_match_all('/\b(?:ROLE_[A-Z][A-Z_]*[A-Z]|SUPER_ADMIN)\b/', $texte, $m);
        return array_values(array_unique($m[0]));
    }

    /** @return list<string> Niveaux cités dans la colonne « Attribution » (Instance, Établissement, Service, Département). */
    private static function niveauxCites(string $attribution): array
    {
        $niveaux = [];
        foreach (['instance' => PermissionDefinition::INSTANCE, 'établissement' => PermissionDefinition::ETABLISSEMENT,
                     'service' => PermissionDefinition::SERVICE, 'département' => PermissionDefinition::DEPARTEMENT] as $mot => $niveau) {
            if (preg_match('/\b'.$mot.'\b/iu', $attribution)) $niveaux[] = $niveau;
        }
        return $niveaux;
    }

    public function testChaqueRoleDuRegistreEstDecritDansLeCatalogue(): void
    {
        $lignes = self::lignesCatalogue();
        foreach (self::registre()->getPermissions() as $role => $definition) {
            self::assertArrayHasKey($role, $lignes, $role.' manque au catalogue §5 de ROLES_ET_ACCES.md.');
            [, $libelle, $module, $herite, $attribution] = $lignes[$role];
            self::assertSame($definition->getLabel(), $libelle, 'Libellé de '.$role);
            self::assertSame($definition->getPackage(), $module, 'Module de '.$role);
            self::assertEqualsCanonicalizing($definition->getInheritedRoles(), self::rolesCites($herite), 'Héritages de '.$role);
            if ($definition->isCalcule()) self::assertStringContainsString('Calculé', $attribution, $role);
            if ($definition->isDefaultAccess()) self::assertStringContainsString('par défaut', $attribution, $role);
            if (!$definition->isCalcule()) self::assertEqualsCanonicalizing($definition->getNiveaux(), self::niveauxCites($attribution), 'Niveaux d’attribution de '.$role);
            // Groupe de fonction (écrans d'attribution) : obligatoire pour un rôle attribuable, absent pour un rôle calculé.
            if ($definition->isCalcule()) self::assertNull($definition->getGroupe(), $role);
            else self::assertArrayHasKey((string) $definition->getGroupe(), PermissionDefinition::GROUPES, 'Groupe de fonction de '.$role);
        }
        self::assertSame([], array_values(array_diff(array_keys($lignes), array_keys(self::registre()->getPermissions()))), 'Rôles du catalogue absents du registre.');
    }

    public function testAucunRoleCiteNEstInconnu(): void
    {
        $connus = array_merge(array_keys(self::registre()->getPermissions()), self::HORS_REGISTRE);
        self::assertStringContainsString(self::SECTION_ANCIENS_ROLES, (string) file_get_contents(self::racine().'/docs/ROLES_ET_ACCES.md'));
        foreach (['docs/ROLES_ET_ACCES.md', 'shared/utils/aideAcces.js', 'shared/utils/roleCatalog.js', 'shared/utils/PERMISSIONS.md'] as $fichier) {
            $texte = (string) file_get_contents(self::racine().'/'.$fichier);
            $debut = strpos($texte, self::SECTION_ANCIENS_ROLES);
            if ($debut !== false) {
                $fin = strpos($texte, "\n## ", $debut);
                $texte = substr($texte, 0, $debut).($fin === false ? '' : substr($texte, $fin));
            }
            $inconnus = array_diff(self::rolesCites($texte), $connus);
            self::assertSame([], array_values($inconnus), 'Rôles inconnus du registre dans '.$fichier);
        }
    }

    public function testLAideCouvreChaqueRoleDuRegistre(): void
    {
        preg_match_all("/role: '([A-Z_]+)'/", (string) file_get_contents(self::racine().'/shared/utils/aideAcces.js'), $m);
        $manquants = array_diff(array_keys(self::registre()->getPermissions()), $m[1]);
        self::assertSame([], array_values($manquants), 'Rôles absents de shared/utils/aideAcces.js');
    }
}
