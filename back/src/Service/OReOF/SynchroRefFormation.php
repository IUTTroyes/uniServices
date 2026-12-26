<?php

declare(strict_types=1);

namespace App\Service\OReOF;

use App\Entity\Apc\ApcApprentissageCritique;
use App\Entity\Apc\ApcCompetence;
use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Scolarite\ScolEnseignementUe;
use App\Entity\Structure\StructureAnnee;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Structure\StructurePn;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Structure\StructureUe;
use App\Enum\TypeEnseignementEnum;
use App\Repository\Apc\ApcCompetenceRepository;
use App\Repository\Structure\StructureAnneeUniversitaireRepository;
use App\Repository\Structure\StructureDiplomeRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Importe la maquette validée d'un parcours ORéOF dans le PN d'un diplôme pour une année universitaire.
 *
 * Principes :
 *  - BUT : les S1 et S2 (tronc commun) vont sur le PN du diplôme de tronc commun, les S3 à S6 sur celui du parcours ;
 *  - idempotent : on peut relancer chaque année (ou après une correction côté ORéOF) sans doublon ;
 *  - on rapproche par clés métier stables (n° de semestre, n° d'UE, code de l'enseignement : R1.01, SAÉ 1.01…),
 *    jamais par identifiant ORéOF, qui change d'une année à l'autre ;
 *  - on ne supprime jamais : un enseignement qui n'est plus dans ORéOF est signalé, pas effacé
 *    (il peut porter des évaluations, du prévisionnel, des événements EDT) ;
 *  - les heures « IUT » (ajustées localement) ne sont écrasées que si elles valaient encore les heures « PN » ;
 *  - mode simulation : la vraie synchronisation est exécutée dans une transaction puis annulée, le rapport est donc exact.
 */
class SynchroRefFormation
{
    public function __construct(
        private readonly ApcCompetenceRepository $apcCompetenceRepository,
        private readonly StructureAnneeUniversitaireRepository $anneesUniversitaires,
        private readonly StructureDiplomeRepository $diplomes,
        private readonly OreofClient $client,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param int|null $oreofId identifiant du parcours ORéOF de l'année ; à défaut, celui déjà mémorisé sur le PN (`cleOreof`)
     * @param (callable(StructureDiplome): bool)|null $peutModifier droit d'écrire aussi sur le diplôme de tronc commun (null : oui)
     */
    public function synchroniser(int $diplomeId, int $idAnneeUniversitaire, ?int $oreofId = null, bool $simulation = false, ?callable $peutModifier = null): SynchroRapport
    {
        $anneeUniversitaire = $this->anneesUniversitaires->find($idAnneeUniversitaire);
        $diplome = $this->diplomes->find($diplomeId);

        if (!$anneeUniversitaire || !$diplome) {
            throw new \InvalidArgumentException('Année universitaire ou diplôme introuvable.');
        }

        $pnExistant = $this->entityManager->getRepository(StructurePn::class)->findOneBy(['diplome' => $diplome, 'anneeUniversitaire' => $anneeUniversitaire]);
        $oreofId ??= $pnExistant?->getCleOreof();
        if (!$oreofId) {
            throw new \InvalidArgumentException('Aucun parcours ORéOF associé à ce diplôme pour cette année : choisissez le parcours ORéOF.');
        }

        $etablissement = $diplome->getDepartement()?->getEtablissement();
        $maquette = $this->client->maquette($etablissement, $oreofId);
        $donnees = OreofMaquetteParser::parse($maquette);

        if ($donnees['semestres'] === []) {
            throw new \RuntimeException('La maquette ORéOF ne contient aucun semestre.');
        }

        $rapport = new SynchroRapport($simulation);
        foreach ($donnees['avertissements'] as $a) {
            $rapport->avertir($a);
        }

        $this->entityManager->beginTransaction();
        try {
            $pn = $this->repartir($diplome, $anneeUniversitaire, $donnees['semestres'], $rapport, $peutModifier);
            $pn->setCleOreof($oreofId); // mémorisé pour relancer la synchro de cette année
            $this->entityManager->flush();

            if ($simulation) {
                $this->entityManager->rollback();
                $this->entityManager->clear();
            } else {
                $this->entityManager->commit();
            }
        } catch (\Throwable $e) {
            $this->entityManager->rollback();
            $this->entityManager->clear();
            throw $e;
        }

        return $rapport;
    }

    /**
     * Répartit les semestres entre le diplôme de tronc commun (S1-S2 d'un BUT) et le diplôme choisi.
     *
     * @param list<array<string, mixed>> $semestres
     * @param (callable(StructureDiplome): bool)|null $peutModifier
     *
     * @return StructurePn le PN du diplôme choisi, qui mémorise l'identifiant ORéOF
     */
    private function repartir(StructureDiplome $diplome, StructureAnneeUniversitaire $anneeUniversitaire, array $semestres, SynchroRapport $rapport, ?callable $peutModifier): StructurePn
    {
        if (!$diplome->getTypeDiplome()?->isApc()) {
            return $this->appliquer($diplome, $anneeUniversitaire, $semestres, $rapport);
        }

        $troncCommun = array_values(array_filter($semestres, static fn (array $s) => $s['ordre'] <= 2));

        if ($diplome->getParent() === null && $diplome->getParcours() === null) {
            // Diplôme de tronc commun lui-même : s'il a des parcours, il ne porte que S1 et S2.
            if (!$diplome->getEnfants()->isEmpty() || $this->memeFormation($diplome, avecParcours: true) !== []) {
                $rapport->avertir('Ce diplôme a des parcours : seuls les S1 et S2 (tronc commun) sont importés ici.');
                $semestres = $troncCommun;
            }

            return $this->appliquer($diplome, $anneeUniversitaire, $semestres, $rapport);
        }

        // Parcours : le tronc commun est le diplôme parent ; à défaut (données V3 sans lien), le seul BUT sans parcours du département.
        $candidats = $diplome->getParent() !== null ? [$diplome->getParent()] : $this->memeFormation($diplome, avecParcours: false);
        if (count($candidats) > 1) {
            $repo = $this->entityManager->getRepository(StructurePn::class);
            $avecPn = array_values(array_filter($candidats, static fn (StructureDiplome $d) => $repo->findOneBy(['diplome' => $d, 'anneeUniversitaire' => $anneeUniversitaire]) !== null));
            $candidats = $avecPn !== [] ? $avecPn : $candidats;
        }

        if ($candidats === []) {
            $rapport->avertir('Aucun diplôme de tronc commun trouvé : les six semestres sont importés sur ce diplôme.');

            return $this->appliquer($diplome, $anneeUniversitaire, $semestres, $rapport);
        }

        if (count($candidats) > 1) {
            $rapport->avertir('S1 et S2 (tronc commun) non importés : plusieurs diplômes peuvent le porter. Renseignez le diplôme parent de ce parcours.');
        } elseif ($peutModifier !== null && !$peutModifier($candidats[0])) {
            $rapport->avertir(sprintf('S1 et S2 (tronc commun) non importés : vous n’avez pas le droit de modifier « %s ».', $candidats[0]->getLibelle()));
        } elseif ($troncCommun !== []) {
            $rapport->avertir(sprintf('S1 et S2 (tronc commun) sont importés sur le diplôme « %s ».', $candidats[0]->getLibelle()));
            $this->appliquer($candidats[0], $anneeUniversitaire, $troncCommun, $rapport);
        }

        return $this->appliquer($diplome, $anneeUniversitaire, array_values(array_filter($semestres, static fn (array $s) => $s['ordre'] > 2)), $rapport);
    }

    /**
     * Autres diplômes de même type dans le même département, avec ou sans parcours.
     *
     * @return list<StructureDiplome>
     */
    private function memeFormation(StructureDiplome $diplome, bool $avecParcours): array
    {
        if ($diplome->getDepartement() === null) {
            return [];
        }

        return array_values(array_filter(
            $this->diplomes->findBy(['departement' => $diplome->getDepartement(), 'typeDiplome' => $diplome->getTypeDiplome()]),
            static fn (StructureDiplome $d) => $d !== $diplome && ($d->getParcours() !== null) === $avecParcours,
        ));
    }

    /** @param list<array<string, mixed>> $semestresOreof semestres issus d'{@see OreofMaquetteParser::parse()} */
    private function appliquer(StructureDiplome $diplome, StructureAnneeUniversitaire $anneeUniversitaire, array $semestresOreof, SynchroRapport $rapport): StructurePn
    {
        // Pour un parcours de BUT, le référentiel de compétences est porté par le diplôme parent.
        $source = $diplome->getReferentiel() ? $diplome : ($diplome->getParent() ?? $diplome);
        $referentiel = $source->getReferentiel();

        $competences = [];
        $acs = [];
        if ($referentiel) {
            foreach ($this->apcCompetenceRepository->findByDiplome($source) as $competence) {
                $competences[$competence->getNomCourt()] = $competence;
                foreach ($competence->getNiveaux() as $niveau) {
                    foreach ($niveau->getApprentissageCritique() as $ac) {
                        $acs[$ac->getCode()] = $ac;
                    }
                }
            }
        } else {
            $rapport->avertir('Le diplôme n’a pas de référentiel de compétences : les UE ne seront pas rattachées à une compétence.');
        }

        // --- PN ---
        $pn = $this->entityManager->getRepository(StructurePn::class)->findOneBy(['diplome' => $diplome, 'anneeUniversitaire' => $anneeUniversitaire]);
        if (!$pn) {
            $pn = new StructurePn($diplome);
            $pn->setAnneeUniversitaire($anneeUniversitaire);
            $pn->setAnneePublication($anneeUniversitaire->getAnnee());
            $pn->setLibelle(trim(($diplome->getSigle() ?: $diplome->getLibelle()) . ' - ' . $anneeUniversitaire->getAnnee()));
            $this->entityManager->persist($pn);
            $rapport->cree('pn');
        } else {
            $rapport->inchange('pn');
        }
        if ($referentiel && $pn->getApcReferentiel() !== $referentiel) {
            $pn->setApcReferentiel($referentiel);
        }

        // --- Index de l'existant (PN déjà peuplé) ---
        $annees = [];
        $semestres = [];
        $ues = [];
        // Indexés par "code|semestre" : un même code (ex. stage) peut désigner deux enseignements de semestres différents.
        /** @var array<string, ScolEnseignement> $enseignements */
        $enseignements = [];
        /** @var array<string, ScolEnseignementUe> $liens "code|ordreSemestre|numeroUe" */
        $liens = [];
        foreach ($pn->getAnnees() as $annee) {
            $annees[$annee->getOrdre()] = $annee;
            foreach ($annee->getSemestres() as $semestre) {
                $semestres[$semestre->getOrdreLmd()] = $semestre;
                foreach ($semestre->getUes() as $ue) {
                    $ues[$semestre->getOrdreLmd() . '|' . $ue->getNumero()] = $ue;
                    foreach ($ue->getEnseignementUes() as $lien) {
                        $ec = $lien->getEnseignement();
                        $enseignements[$ec->getCodeEnseignement() . '|' . $semestre->getOrdreLmd()] = $ec;
                        $liens[$ec->getCodeEnseignement() . '|' . $semestre->getOrdreLmd() . '|' . $ue->getNumero()] = $lien;
                    }
                }
            }
        }

        $codesVus = [];
        $anneesComptees = [];
        foreach ($semestresOreof as $s) {
            // Années de formation : pas décrites par ORéOF, déduites (2 semestres par année).
            $ordreAnnee = (int) ceil($s['ordre'] / 2);
            if (!isset($annees[$ordreAnnee])) {
                $annee = new StructureAnnee();
                $annee->setOrdre($ordreAnnee);
                $annee->setLibelle($diplome->getLibelle() . ' ' . $ordreAnnee);
                $annee->setLibelleLong($diplome->getLibelle() . ' année ' . $ordreAnnee);
                $pn->addAnnee($annee);
                $this->entityManager->persist($annee);
                $annees[$ordreAnnee] = $annee;
                $rapport->cree('annees');
            } elseif (!isset($anneesComptees[$ordreAnnee])) {
                $rapport->inchange('annees');
            }
            $anneesComptees[$ordreAnnee] = true; // deux semestres par année : ne la compter qu'une fois

            if (!isset($semestres[$s['ordre']])) {
                $semestre = new StructureSemestre();
                $semestre->setAnnee($annees[$ordreAnnee]);
                $semestre->setLibelle('Semestre ' . $s['ordre']);
                $semestre->setOrdreAnnee($ordreAnnee);
                $semestre->setOrdreLmd($s['ordre']);
                $this->entityManager->persist($semestre);
                $semestres[$s['ordre']] = $semestre;
                $rapport->cree('semestres');
            } else {
                $rapport->inchange('semestres');
            }
            $semestre = $semestres[$s['ordre']];

            foreach ($s['ues'] as $u) {
                $cleUe = $s['ordre'] . '|' . $u['ordre'];
                $competence = $competences[$u['competence']] ?? null;
                if ($competence === null && $referentiel) {
                    $rapport->avertir(sprintf('%s : aucune compétence « %s » dans le référentiel.', $u['libelleOrdre'], $u['competence']));
                }

                if (!isset($ues[$cleUe])) {
                    $ue = new StructureUe();
                    $ue->setSemestre($semestre);
                    $ue->setNumero($u['ordre']);
                    $this->entityManager->persist($ue);
                    $ues[$cleUe] = $ue;
                    $rapport->cree('ues');
                } elseif ($ues[$cleUe]->getLibelle() !== $u['libelleOrdre'] || (float) $ues[$cleUe]->getNbEcts() !== $u['ects']) {
                    $rapport->maj('ues');
                } else {
                    $rapport->inchange('ues');
                }
                $ue = $ues[$cleUe];
                $ue->setLibelle($u['libelleOrdre']);
                $ue->setNbEcts($u['ects']);
                if ($competence instanceof ApcCompetence) {
                    $ue->setCompetence($competence);
                }

                foreach ($u['ecs'] as $e) {
                    $code = $e['sigle'];
                    $codesVus[$code] = true;

                    $cleEc = $code . '|' . $s['ordre'];
                    $ec = $enseignements[$cleEc] ?? null;
                    if ($ec === null) {
                        $ec = new ScolEnseignement();
                        $ec->setCodeEnseignement($code);
                        $ec->setLibelleCourt(mb_substr($code, 0, 25));
                        $ec->setHeures($this->heures($e['volumes'], null));
                        $this->hydrater($ec, $e);
                        $this->entityManager->persist($ec);
                        $enseignements[$cleEc] = $ec;
                        $rapport->cree('enseignements');
                    } elseif ($this->hydrater($ec, $e, $this->heures($e['volumes'], $ec->getHeures()))) {
                        $rapport->maj('enseignements');
                    } else {
                        $rapport->inchange('enseignements');
                    }

                    foreach ($e['acs'] as $codeAc) {
                        $ac = $acs[$codeAc] ?? null;
                        if ($ac instanceof ApcApprentissageCritique) {
                            $ec->addApprentissageCritique($ac);
                        }
                    }

                    $cleLien = $code . '|' . $cleUe;
                    if (!isset($liens[$cleLien])) {
                        $lien = new ScolEnseignementUe($ec, $ue);
                        // Les deux côtés de la relation doivent être à jour en mémoire : le contrôle d'année
                        // universitaire remonte de l'enseignement vers son PN via ces collections avant le flush.
                        $ec->addEnseignementUe($lien);
                        $ue->addEnseignementUe($lien);
                        $lien->setCoefficient($e['coefficient']);
                        $this->entityManager->persist($lien);
                        $liens[$cleLien] = $lien;
                        $rapport->cree('liens');
                    } elseif ((float) $liens[$cleLien]->getCoefficient() !== $e['coefficient']) {
                        $liens[$cleLien]->setCoefficient($e['coefficient']);
                        $rapport->maj('liens');
                    } else {
                        $rapport->inchange('liens');
                    }
                }
            }
        }

        $absents = [];
        foreach ($enseignements as $ec) {
            $code = (string) $ec->getCodeEnseignement();
            if (!isset($codesVus[$code])) {
                $absents[$code] = true;
            }
        }
        foreach (array_keys($absents) as $code) {
            $rapport->absentOreof((string) $code);
        }

        return $pn;
    }

    /**
     * Met à jour les champs pédagogiques d'un enseignement ; retourne true si quelque chose a changé.
     *
     * @param array<string, mixed> $e
     * @param array<string, mixed>|null $heures
     */
    private function hydrater(ScolEnseignement $ec, array $e, ?array $heures = null): bool
    {
        $type = match ($e['nature']) {
            'Ressource' => TypeEnseignementEnum::TYPE_RESSOURCE,
            'SAE' => TypeEnseignementEnum::TYPE_SAE,
            default => TypeEnseignementEnum::TYPE_MATIERE, // Stage, portfolio… : pas de type dédié
        };

        $avant = [$ec->getLibelle(), $ec->getType(), $ec->getDescription(), $ec->getObjectif(), $ec->getHeures(), $ec->getMccc()];

        $ec->setLibelle($e['libelle']);
        $ec->setType($type);
        $ec->setDescription($e['description']);
        $ec->setObjectif($e['objectifs']);
        if ($heures !== null) {
            $ec->setHeures($heures);
        }
        if ($e['mccc'] !== null) { // pas de MCCC publiées : on conserve l'existant
            $ec->setMccc($e['mccc']);
        }

        return $avant !== [$ec->getLibelle(), $ec->getType(), $ec->getDescription(), $ec->getObjectif(), $ec->getHeures(), $ec->getMccc()];
    }

    /**
     * Heures PN = ORéOF. Heures IUT = valeur locale conservée si elle a été ajustée à la main,
     * sinon alignée sur le nouveau PN.
     *
     * @param array<string, float> $volumes
     * @param array<string, mixed>|null $existant
     *
     * @return array<string, mixed>
     */
    private function heures(array $volumes, ?array $existant): array
    {
        $heures = $existant ?? [];
        foreach (['CM', 'TD', 'TP'] as $type) {
            $pn = $volumes[$type];
            $ancien = $existant[$type] ?? null;
            $iut = ($ancien === null || (float) ($ancien['IUT'] ?? 0) === (float) ($ancien['PN'] ?? 0)) ? $pn : $ancien['IUT'];
            $heures[$type] = ['PN' => $pn, 'IUT' => $iut];
        }

        return $heures;
    }
}
