<?php

namespace QuestionnaireBundle\Services\Confirmation;

use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Users\Personnel;
use App\Service\Enseignement\AffectationsEnseignement;
use Doctrine\ORM\EntityManagerInterface;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireConfirmation;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSection;
use QuestionnaireBundle\Enum\QuestTypeSectionEnum;
use QuestionnaireBundle\Services\Notification\QuestionnaireNotifier;
use QuestionnaireBundle\Services\QuestionnaireReglages;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Confirmation des enseignements évalués par les sections répétées : demande, relance, validation, puis application à
 * la publication. Sans demande, la publication reprend la sélection des sections telle quelle.
 */
class ConfirmationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ConfirmationResponsables $responsables,
        private readonly QuestionnaireNotifier $notifier,
        private readonly QuestionnaireReglages $reglages,
        private readonly AffectationsEnseignement $affectations,
    ) {
    }

    /** @return list<QuestionnaireConfirmation> */
    public function pour(Questionnaire $q): array
    {
        return $this->em->getRepository(QuestionnaireConfirmation::class)->findBy(['questionnaire' => $q], ['id' => 'ASC']);
    }

    /**
     * Enseignements choisis dans les sections répétées, par semestre.
     *
     * @return array<int, list<int>> identifiant de semestre → identifiants d'enseignements triés
     */
    public function propositions(Questionnaire $q): array
    {
        $propositions = [];
        foreach ($this->sectionsRepetees($q) as $section) {
            foreach ($section->getOpt()['elements'] ?? [] as $element) {
                if (!is_numeric($element['enseignementId'] ?? null)) {
                    continue;
                }
                foreach ($element['semesters'] ?? [] as $semestre) {
                    $propositions[(int) $semestre][(int) $element['enseignementId']] = true;
                }
            }
        }

        return array_map(static function (array $ids): array {
            $ids = array_keys($ids);
            sort($ids);

            return $ids;
        }, $propositions);
    }

    /** Crée ou actualise une demande par semestre et prévient les responsables (copie : direction et assistants). */
    public function demander(Questionnaire $q, \DateTimeImmutable $echeance, ?Personnel $par): void
    {
        if ($q->isEstModele() || !$q->estBrouillon()) {
            throw new ConflictHttpException('La confirmation se demande avant la publication du questionnaire.');
        }
        if ($echeance < new \DateTimeImmutable('today')) {
            throw new UnprocessableEntityHttpException('L\'échéance est passée.');
        }
        $propositions = $this->propositions($q);
        if ($propositions === []) {
            throw new UnprocessableEntityHttpException('Aucune section répétée ne porte d\'enseignement rattaché à un semestre.');
        }

        $existantes = [];
        foreach ($this->pour($q) as $confirmation) {
            $existantes[$confirmation->getSemestre()->getId()] = $confirmation;
        }

        $aNotifier = [];
        foreach ($propositions as $semestreId => $proposition) {
            $semestre = $this->em->find(StructureSemestre::class, $semestreId);
            if ($semestre === null || $semestre->getDepartement()?->getId() !== $q->getDepartement()?->getId()) {
                throw new UnprocessableEntityHttpException('Un semestre choisi ne relève pas du département du questionnaire.');
            }
            if ($this->responsables->responsables($semestre) === []) {
                throw new UnprocessableEntityHttpException(sprintf('Aucun responsable à solliciter pour « %s » : désignez un chef de département ou un responsable de parcours.', $semestre->getLibelle()));
            }
            $confirmation = $existantes[$semestreId] ?? null;
            if ($confirmation === null) {
                $confirmation = new QuestionnaireConfirmation($q, $semestre, $echeance, $proposition);
                $this->em->persist($confirmation);
            } else {
                $confirmation->redemander($echeance, $proposition);
            }
            unset($existantes[$semestreId]);
            if (!$confirmation->estConfirmee()) {
                $aNotifier[] = $confirmation;
            }
        }
        // Semestres retirés des sections : plus rien à confirmer.
        foreach ($existantes as $obsolete) {
            $this->em->remove($obsolete);
        }
        $this->em->flush();

        foreach ($aNotifier as $confirmation) {
            $this->solliciter($confirmation, false, $par);
        }
    }

    /** @return int nombre de demandes relancées */
    public function relancer(Questionnaire $q, ?Personnel $par): int
    {
        $relancees = 0;
        foreach ($this->pour($q) as $confirmation) {
            if (!$confirmation->estConfirmee()) {
                $this->relancerUne($confirmation, $par);
                ++$relancees;
            }
        }

        return $relancees;
    }

    public function relancerUne(QuestionnaireConfirmation $confirmation, ?Personnel $par = null): void
    {
        $confirmation->relancer();
        $this->em->flush();
        $this->solliciter($confirmation, true, $par);
    }

    /**
     * Enseignements proposés à la confirmation : ceux du semestre, du type évalué, et ceux de la proposition.
     *
     * @return list<array{id: int, code: ?string, libelle: ?string, type: string, intervenants: list<string>, propose: bool, ecarteDerniereFois: bool, retenu: bool}>
     */
    public function candidats(QuestionnaireConfirmation $confirmation): array
    {
        $q = $confirmation->getQuestionnaire();
        $types = array_map(static fn (QuestionnaireSection $s) => (string) ($s->getOpt()['sourceType'] ?: 'matiere'), $this->sectionsRepetees($q));
        $enseignements = $this->em->getRepository(ScolEnseignement::class)->createQueryBuilder('e')
            ->join('e.enseignementUes', 'lien')->join('lien.ue', 'ue')
            ->where('ue.semestre = :semestre')->setParameter('semestre', $confirmation->getSemestre())
            ->orderBy('e.codeEnseignement', 'ASC')
            ->getQuery()->getResult();

        $ecartes = $this->ecartesDerniereFois($confirmation);
        $candidats = [];
        foreach ($enseignements as $enseignement) {
            $id = (int) $enseignement->getId();
            $type = $enseignement->getType()->value;
            $propose = \in_array($id, $confirmation->getProposition(), true);
            if (!$propose && !\in_array('previsionnel', $types, true) && !\in_array($type, $types, true)) {
                continue;
            }
            $ecarte = \in_array($id, $ecartes, true);
            $candidats[$id] = [
                'id' => $id,
                'code' => $enseignement->getCodeEnseignement(),
                'libelle' => $enseignement->getLibelle(),
                'type' => $type,
                'intervenants' => array_values(array_unique(array_map(
                    static fn (Personnel $p) => $p->getDisplay(),
                    $this->affectations->personnels($enseignement, $q->getAnneeUniversitaire()),
                ))),
                'propose' => $propose,
                'ecarteDerniereFois' => $ecarte,
                'retenu' => $confirmation->estConfirmee() ? \in_array($id, $confirmation->getSelection(), true) : $propose && !$ecarte,
            ];
        }

        return array_values($candidats);
    }

    /** @param array<mixed> $selection identifiants d'enseignements retenus */
    public function confirmer(QuestionnaireConfirmation $confirmation, array $selection, ?string $commentaire, Personnel $par): void
    {
        $q = $confirmation->getQuestionnaire();
        if (!$q->estBrouillon()) {
            throw new ConflictHttpException('La campagne est déjà publiée : la sélection ne peut plus changer.');
        }
        $selection = array_values(array_unique(array_map('intval', $selection)));
        sort($selection);
        if (array_diff($selection, array_column($this->candidats($confirmation), 'id')) !== []) {
            throw new UnprocessableEntityHttpException('Un enseignement retenu n\'appartient pas à ce semestre.');
        }
        $confirmation->confirmer($selection, $commentaire !== null && trim($commentaire) !== '' ? trim($commentaire) : null, $par);
        $this->em->flush();

        // Référent qualité du département ; à défaut, l'auteur du questionnaire.
        $referent = $this->reglages->pour($q->getDepartement())['responsable_qualite'];
        $destinataire = ($referent !== null ? $this->em->find(Personnel::class, $referent) : null) ?? $q->getAuthor();
        if ($destinataire !== null) {
            $this->notifier->confirmationValidee($confirmation, $destinataire, $par);
        }
    }

    /**
     * Vérifie les confirmations avant publication et renvoie la transformation des éléments des sections répétées
     * (null s'il n'y a rien à appliquer).
     *
     * @return (callable(QuestionnaireSection, list<array<string, mixed>>): list<array<string, mixed>>)|null
     */
    public function appliquer(Questionnaire $q, bool $forcer, ?Personnel $par): ?callable
    {
        $confirmations = $this->pour($q);
        if ($confirmations === []) {
            return null;
        }

        [$retenus, $ajouts, $enAttente, $propositions] = $this->examiner($q, $confirmations);

        if (($enAttente !== [] || $propositions !== []) && !$forcer) {
            $semestres = array_map(static fn (QuestionnaireConfirmation $c) => (string) $c->getSemestre()->getLibelle(), $enAttente);
            foreach (array_keys($propositions) as $id) {
                $semestres[] = (string) $this->em->find(StructureSemestre::class, $id)?->getLibelle();
            }
            throw new ConflictHttpException(sprintf('Matières à évaluer non confirmées : %s.', implode(', ', $semestres)));
        }
        foreach ($enAttente as $confirmation) {
            $confirmation->forcer($par);
        }

        return $this->transformation($retenus, $ajouts);
    }

    /**
     * Éléments que chaque section répétée générerait à la publication, confirmations appliquées (sans rien modifier).
     * Vide si aucune confirmation n'a été demandée.
     *
     * @return list<array{uuid: string, elements: list<array<string, mixed>>}>
     */
    public function apercu(Questionnaire $q): array
    {
        $confirmations = $this->pour($q);
        if ($confirmations === []) {
            return [];
        }
        [$retenus, $ajouts] = $this->examiner($q, $confirmations);
        $transformer = $this->transformation($retenus, $ajouts);

        // Même ordre que la publication : un enseignement ajouté va dans la première section de son type.
        $sections = $this->sectionsRepetees($q);
        usort($sections, static fn (QuestionnaireSection $a, QuestionnaireSection $b) => $a->getSortOrder() <=> $b->getSortOrder());

        return array_map(static fn (QuestionnaireSection $s) => [
            'uuid' => $s->getUuidString(),
            'elements' => $transformer($s, array_values($s->getOpt()['elements'] ?? [])),
        ], $sections);
    }

    /**
     * @param list<QuestionnaireConfirmation> $confirmations
     *
     * @return array{array<int, list<int>>, array<int, list<int>>, list<QuestionnaireConfirmation>, array<int, list<int>>}
     *         retenus par semestre, semestres par enseignement ajouté, demandes en attente, propositions sans demande
     */
    private function examiner(Questionnaire $q, array $confirmations): array
    {
        $propositions = $this->propositions($q);
        $retenus = [];
        $ajouts = [];
        $enAttente = [];
        foreach ($confirmations as $confirmation) {
            $semestre = (int) $confirmation->getSemestre()->getId();
            $proposition = $propositions[$semestre] ?? [];
            unset($propositions[$semestre]);
            // Un enseignement ajouté à la section depuis la demande n'a été vu par personne.
            if (!$confirmation->estConfirmee() || array_diff($proposition, $confirmation->getProposition()) !== []) {
                $enAttente[] = $confirmation;
                continue;
            }
            $retenus[$semestre] = $confirmation->getSelection();
            foreach (array_diff($confirmation->getSelection(), $confirmation->getProposition()) as $id) {
                $ajouts[$id][] = $semestre;
            }
        }

        return [$retenus, $ajouts, $enAttente, $propositions];
    }

    /**
     * @param array<int, list<int>> $retenus
     * @param array<int, list<int>> $ajouts
     *
     * @return callable(QuestionnaireSection, list<array<string, mixed>>): list<array<string, mixed>>
     */
    private function transformation(array $retenus, array $ajouts): callable
    {
        return function (QuestionnaireSection $section, array $elements) use ($retenus, &$ajouts): array {
            $elements = array_values(array_filter($elements, static function (mixed $element) use ($retenus): bool {
                if (!is_numeric($element['enseignementId'] ?? null) || ($element['semesters'] ?? []) === []) {
                    return true;
                }
                foreach ($element['semesters'] as $semestre) {
                    if (!isset($retenus[(int) $semestre]) || \in_array((int) $element['enseignementId'], $retenus[(int) $semestre], true)) {
                        return true;
                    }
                }

                return false;
            }));

            // Enseignements ajoutés par le responsable : dans la première section répétée qui évalue leur type.
            $type = (string) ($section->getOpt()['sourceType'] ?: 'matiere');
            foreach ($ajouts as $id => $semestres) {
                $enseignement = $this->em->find(ScolEnseignement::class, $id);
                if ($enseignement === null || ($type !== 'previsionnel' && $enseignement->getType()->value !== $type)) {
                    continue;
                }
                $elements[] = ['id' => 'enseignement-'.$id, 'name' => $enseignement->getLibelle(), 'enseignementId' => $id, 'semesters' => $semestres];
                unset($ajouts[$id]);
            }

            return $elements;
        };
    }

    /** @return list<int> enseignements proposés mais non retenus à la précédente confirmation de ce semestre */
    private function ecartesDerniereFois(QuestionnaireConfirmation $confirmation): array
    {
        $precedente = $this->em->getRepository(QuestionnaireConfirmation::class)->createQueryBuilder('c')
            ->where('c.semestre = :semestre')->setParameter('semestre', $confirmation->getSemestre())
            ->andWhere('c.questionnaire != :questionnaire')->setParameter('questionnaire', $confirmation->getQuestionnaire())
            ->andWhere('c.confirmeeLe IS NOT NULL')
            ->orderBy('c.confirmeeLe', 'DESC')->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();

        return $precedente === null ? [] : array_values(array_diff($precedente->getProposition(), $precedente->getSelection()));
    }

    private function solliciter(QuestionnaireConfirmation $confirmation, bool $relance, ?Personnel $par): void
    {
        $semestre = $confirmation->getSemestre();
        foreach ($this->responsables->responsables($semestre) as $responsable) {
            $this->notifier->confirmationDemandee($confirmation, $responsable, false, $relance, $par);
        }
        foreach ($this->responsables->copies($semestre) as $personne) {
            $this->notifier->confirmationDemandee($confirmation, $personne, true, $relance, $par);
        }
    }

    /** @return list<QuestionnaireSection> */
    private function sectionsRepetees(Questionnaire $q): array
    {
        return array_values(array_filter(
            $q->getSections()->toArray(),
            static fn (QuestionnaireSection $s) => $s->getTypeSection() === QuestTypeSectionEnum::configurable,
        ));
    }
}
