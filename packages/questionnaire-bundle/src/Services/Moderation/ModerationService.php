<?php

namespace QuestionnaireBundle\Services\Moderation;

use App\Entity\Users\Personnel;
use Doctrine\ORM\EntityManagerInterface;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireAnswer;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSignalement;
use QuestionnaireBundle\Enum\QuestInvitationStatusEnum;
use QuestionnaireBundle\Enum\QuestTypeQuestionEnum;

/**
 * Modération des commentaires libres d'un questionnaire clôturé : analyse par lots, signalements, décisions.
 * Tous les textes envoyés sont analysés, questionnaire anonyme et sections sous le seuil compris, sans jamais les
 * associer à leur auteur.
 */
class ModerationService
{
    private const TAILLE_LOT = 20;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AnalyseurCommentaires $analyseur,
    ) {
    }

    public function estConfiguree(): bool
    {
        return $this->analyseur->estConfigure();
    }

    /** @return list<QuestionnaireAnswer> */
    public function commentaires(Questionnaire $q): array
    {
        /** @var list<QuestionnaireAnswer> $reponses */
        $reponses = $this->em->getRepository(QuestionnaireAnswer::class)->createQueryBuilder('a')
            ->join('a.section', 's')
            ->join('a.invitation', 'i')
            ->join('a.question', 'qu')
            ->where('s.questionnaire = :q')->setParameter('q', $q)
            ->andWhere('i.status = :soumise')->setParameter('soumise', QuestInvitationStatusEnum::SUBMITTED)
            ->orderBy('s.sortOrder')->addOrderBy('qu.sortOrder')->addOrderBy('a.id')
            ->getQuery()->getResult();

        $commentaires = array_values(array_filter($reponses, static fn (QuestionnaireAnswer $r) =>
            \in_array($r->getQuestion()->getTypeQuestion(), [QuestTypeQuestionEnum::TextShort, QuestTypeQuestionEnum::TextLong], true)
            && \is_string($r->getValue()) && trim($r->getValue()) !== ''));

        // Comme dans les résultats : l'ordre d'arrivée ne doit pas désigner l'auteur.
        if ($q->estAnonyme()) {
            usort($commentaires, static fn (QuestionnaireAnswer $a, QuestionnaireAnswer $b) =>
                [$a->getSection()->getSortOrder(), $a->getQuestion()->getSortOrder(), mb_strtolower($a->getValue())]
                <=> [$b->getSection()->getSortOrder(), $b->getQuestion()->getSortOrder(), mb_strtolower($b->getValue())]);
        }

        return $commentaires;
    }

    /**
     * Sections dont les résultats sont affichés (seuil d'anonymat atteint) : ailleurs, seuls les textes signalés sont
     * montrés au modérateur.
     *
     * @param list<QuestionnaireAnswer> $commentaires
     * @return array<int, true>
     */
    public function sectionsAuSeuil(Questionnaire $q, array $commentaires): array
    {
        $repondants = [];
        foreach ($commentaires as $r) {
            $repondants[$r->getSection()->getId()][$r->getInvitation()->getId()] = true;
        }

        return array_map(static fn () => true, array_filter($repondants, static fn (array $i) => \count($i) >= $q->seuilResultats()));
    }

    /** @return array<int, QuestionnaireSignalement> identifiant de réponse → signalement */
    public function signalements(Questionnaire $q): array
    {
        $liste = $this->em->getRepository(QuestionnaireSignalement::class)->createQueryBuilder('g')
            ->join('g.answer', 'a')->join('a.section', 's')
            ->where('s.questionnaire = :q')->setParameter('q', $q)
            ->getQuery()->getResult();
        $parReponse = [];
        foreach ($liste as $signalement) {
            $parReponse[$signalement->getAnswer()->getId()] = $signalement;
        }

        return $parReponse;
    }

    /**
     * statut : sans_commentaire, non_analyse, a_traiter ou traite.
     *
     * @return array{statut: string, total: int, restants: int, aTraiter: int}
     */
    public function resume(Questionnaire $q): array
    {
        $commentaires = $this->commentaires($q);
        $restants = \count(array_filter($commentaires, static fn (QuestionnaireAnswer $r) => $r->getAnalyseLe() === null));
        $aTraiter = \count(array_filter($this->signalements($q), static fn (QuestionnaireSignalement $s) => $s->getStatut() === QuestionnaireSignalement::A_TRAITER));

        return [
            'statut' => match (true) {
                $commentaires === [] => 'sans_commentaire',
                $restants > 0 => 'non_analyse',
                $aTraiter > 0 => 'a_traiter',
                default => 'traite',
            },
            'total' => \count($commentaires),
            'restants' => $restants,
            'aTraiter' => $aTraiter,
        ];
    }

    /** La publication attend que tout soit analysé et traité, quand l'analyse est configurée sur l'installation. */
    public function bloquePublication(Questionnaire $q): bool
    {
        return $this->estConfiguree() && !\in_array($this->resume($q)['statut'], ['sans_commentaire', 'traite'], true);
    }

    /** Analyse le prochain lot de commentaires non analysés. */
    public function analyserLot(Questionnaire $q): void
    {
        $lot = [];
        foreach ($this->commentaires($q) as $r) {
            if ($r->getAnalyseLe() === null) {
                $lot[$r->getId()] = $r;
                if (\count($lot) === self::TAILLE_LOT) {
                    break;
                }
            }
        }
        if ($lot === []) {
            return;
        }
        // Numéros d'ordre : les identifiants internes ne sortent pas.
        $reponses = array_combine(range(1, \count($lot)), array_values($lot));
        $signales = $this->analyseur->analyser(array_map(static fn (QuestionnaireAnswer $r) => (string) $r->getValue(), $reponses));
        $existants = $this->signalements($q);
        foreach ($reponses as $numero => $reponse) {
            $reponse->marquerAnalysee();
            if (isset($signales[$numero]) && !isset($existants[$reponse->getId()])) {
                $s = $signales[$numero];
                $this->em->persist(new QuestionnaireSignalement($reponse, $s['categorie'], $s['motif'], $s['extraits']));
            }
        }
        $this->em->flush();
    }

    /**
     * Décision sur un commentaire, signalé ou non : conserve, masque (avec le texte retenu), retire, a_traiter (annule).
     */
    public function decider(QuestionnaireAnswer $reponse, string $decision, ?string $texte, ?Personnel $par): void
    {
        $signalement = $this->em->getRepository(QuestionnaireSignalement::class)->findOneBy(['answer' => $reponse])
            ?? new QuestionnaireSignalement($reponse, 'manuel');
        $signalement->decider($decision, $par);
        $reponse->masquer(match ($decision) {
            QuestionnaireSignalement::MASQUE => $texte,
            QuestionnaireSignalement::RETIRE => '',
            default => null,
        });
        $this->em->persist($signalement);
        $this->em->flush();
    }

    /** Proposition de masquage : les passages signalés remplacés par des astérisques. */
    public static function proposition(string $texte, array $extraits): string
    {
        return str_replace($extraits, '***', $texte);
    }
}
