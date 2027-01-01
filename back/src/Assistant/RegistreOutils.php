<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Assistant\Exception\OutilRefuseException;
use App\Entity\Users\Personnel;
use App\Extension\OutilAssistantInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Point de passage unique des appels d'outils : validation des arguments et journal, sans le contenu renvoyé. */
final class RegistreOutils
{
    /** @var array<string, OutilAssistantInterface> */
    private array $outils = [];

    /** @param iterable<OutilAssistantInterface> $outils */
    public function __construct(
        #[AutowireIterator('app.outil_assistant')]
        iterable $outils,
        #[Autowire(service: 'app.journal_assistant')]
        private readonly LoggerInterface $logger,
    ) {
        foreach ($outils as $outil) {
            if (isset($this->outils[$outil->nom()])) {
                throw new \LogicException(sprintf('Outil d’assistant déclaré deux fois : %s.', $outil->nom()));
            }
            $this->outils[$outil->nom()] = $outil;
        }
        ksort($this->outils);
    }

    /** @return list<OutilAssistantInterface> */
    public function tous(): array
    {
        return array_values($this->outils);
    }

    public function libelle(string $nom): string
    {
        return ($this->outils[$nom] ?? null)?->libelle() ?? 'Outil inconnu';
    }

    /**
     * Schéma JSON des paramètres, tel qu'attendu par les modèles et par MCP.
     *
     * @return array{type: 'object', properties: array<string, array<string, mixed>>|\stdClass, required: list<string>, additionalProperties: false}
     */
    public function schema(OutilAssistantInterface $outil): array
    {
        $proprietes = $requis = [];
        foreach ($outil->parametres() as $cle => $parametre) {
            $proprietes[$cle] = ['type' => 'integer', 'minimum' => 1, 'description' => $parametre['description']];
            if ($parametre['requis']) {
                $requis[] = $cle;
            }
        }

        return ['type' => 'object', 'properties' => $proprietes ?: new \stdClass(), 'required' => $requis, 'additionalProperties' => false];
    }

    /**
     * @param array<array-key, mixed> $arguments
     * @param 'assistant'|'mcp'       $canal
     *
     * @return array<string, mixed>
     *
     * @throws OutilRefuseException
     */
    public function executer(string $nom, Personnel $personnel, array $arguments, string $canal = 'assistant'): array
    {
        $debut = hrtime(true);
        $valides = [];
        $statut = 'erreur';
        try {
            $outil = $this->outils[$nom] ?? throw new OutilRefuseException('Outil inconnu.');
            $valides = $this->valider($outil, $arguments);
            $resultat = $outil->executer($personnel, $valides);
            $statut = 'ok';

            return $resultat;
        } catch (OutilRefuseException $e) {
            $statut = 'refus';
            throw $e;
        } finally {
            $this->logger->info('outil={outil} canal={canal} personnel={personnel} arguments={arguments} statut={statut} duree={dureeMs}ms', [
                'canal' => $canal,
                'outil' => isset($this->outils[$nom]) ? $nom : 'inconnu',
                'personnel' => $personnel->getId(),
                'arguments' => json_encode($valides),
                'statut' => $statut,
                'dureeMs' => intdiv(hrtime(true) - $debut, 1_000_000),
            ]);
        }
    }

    /**
     * @param array<array-key, mixed> $arguments
     *
     * @return array<string, int>
     */
    private function valider(OutilAssistantInterface $outil, array $arguments): array
    {
        $parametres = $outil->parametres();
        if (array_diff_key($arguments, $parametres) !== []) {
            throw new OutilRefuseException('Paramètre inconnu.');
        }
        $valides = [];
        foreach ($parametres as $cle => $definition) {
            $valeur = $arguments[$cle] ?? null;
            if ($valeur === null) {
                if ($definition['requis']) {
                    throw new OutilRefuseException(sprintf('Le paramètre « %s » est obligatoire.', $cle));
                }
                continue;
            }
            // Les modèles locaux transmettent souvent les nombres sous forme de texte.
            $entier = is_int($valeur) || is_string($valeur)
                ? filter_var($valeur, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($entier === false) {
                throw new OutilRefuseException(sprintf('Le paramètre « %s » doit être un entier positif.', $cle));
            }
            $valides[$cle] = $entier;
        }

        return $valides;
    }
}
