<?php

declare(strict_types=1);

namespace App\Extension;

use App\Entity\Users\Personnel;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Lecture métier proposée à l'assistant, apportée par un bundle.
 *
 * Un outil ne modifie rien et contrôle lui-même les droits sur la ressource demandée : ses arguments viennent d'un
 * modèle de langage, et ni l'année ni l'établissement de la requête HTTP ne s'y appliquent. Il ne renvoie que des
 * agrégats : ni nom de personne, ni texte libre saisi par un utilisateur.
 */
#[AutoconfigureTag('app.outil_assistant')]
interface OutilAssistantInterface
{
    /** Identifiant stable, en minuscules et tirets bas. */
    public function nom(): string;

    /** Libellé affiché à l'utilisateur. */
    public function libelle(): string;

    /** Quand et comment utiliser l'outil, à destination du modèle. */
    public function description(): string;

    /**
     * Paramètres, tous entiers strictement positifs.
     *
     * @return array<string, array{description: string, requis: bool}>
     */
    public function parametres(): array;

    /**
     * @param array<string, int> $arguments déjà validés selon parametres()
     *
     * @return array<string, mixed>
     *
     * @throws \App\Assistant\Exception\OutilRefuseException ressource absente ou interdite, sans distinguer les deux
     */
    public function executer(Personnel $personnel, array $arguments): array;
}
