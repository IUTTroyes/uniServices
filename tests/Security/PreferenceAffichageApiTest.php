<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\PreferenceAffichage;
use StageBundle\Tests\Api\StageApiTestCase;

/** Chaque personne lit et modifie ses seules préférences d'affichage. */
final class PreferenceAffichageApiTest extends StageApiTestCase
{
    private const ADRESSE = '/api/preference_affichage/moi';

    public function testConnexionObligatoire(): void
    {
        self::assertSame(401, $this->requete('GET', self::ADRESSE)->getStatusCode());
        self::assertSame(401, $this->requete('PATCH', self::ADRESSE, null, ['tailleTexte' => 'grande'])->getStatusCode());
    }

    public function testValeursParDefautPuisEnregistrementParPersonne(): void
    {
        $personnel = $this->personnel($this->departement());
        $etudiant = $this->etudiant();
        $this->enregistrer();

        $defaut = $this->json($this->requete('GET', self::ADRESSE, $personnel));
        self::assertFalse($defaut['enregistre']);
        self::assertNull($defaut['theme']);
        self::assertSame('normale', $defaut['tailleTexte']);
        self::assertFalse($defaut['liensSoulignes']);

        $reponse = $this->requete('PATCH', self::ADRESSE, $personnel, ['tailleTexte' => 'grande', 'theme' => 'sombre', 'liensSoulignes' => true]);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());

        $relu = $this->json($this->requete('GET', self::ADRESSE, $personnel));
        self::assertTrue($relu['enregistre']);
        self::assertSame(['grande', 'sombre', true], [$relu['tailleTexte'], $relu['theme'], $relu['liensSoulignes']]);

        // Les réglages d'une personne ne débordent pas sur une autre.
        self::assertFalse($this->json($this->requete('GET', self::ADRESSE, $etudiant))['enregistre']);
        self::assertSame(200, $this->requete('PATCH', self::ADRESSE, $etudiant, ['reduireAnimations' => true])->getStatusCode());
        self::assertFalse($this->json($this->requete('GET', self::ADRESSE, $personnel))['reduireAnimations']);

        // Une seconde écriture met à jour la même ligne.
        self::assertSame(200, $this->requete('PATCH', self::ADRESSE, $personnel, ['theme' => null])->getStatusCode());
        self::assertNull($this->json($this->requete('GET', self::ADRESSE, $personnel))['theme']);
        self::assertSame(2, $this->em->getRepository(PreferenceAffichage::class)->count([]));
    }

    public function testValeurInconnueRefusee(): void
    {
        $personnel = $this->personnel($this->departement());
        $this->enregistrer();

        self::assertSame(422, $this->requete('PATCH', self::ADRESSE, $personnel, ['tailleTexte' => 'geante'])->getStatusCode());
        self::assertSame(422, $this->requete('PATCH', self::ADRESSE, $personnel, ['theme' => 'fluo'])->getStatusCode());
    }
}
