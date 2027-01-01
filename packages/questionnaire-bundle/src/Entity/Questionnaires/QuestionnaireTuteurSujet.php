<?php

namespace QuestionnaireBundle\Entity\Questionnaires;

use App\Entity\Structure\StructureSemestre;
use Doctrine\ORM\Mapping as ORM;

/**
 * Couple tuteur d'entreprise / étudiant importé pour un questionnaire : une invitation (et des réponses) par couple,
 * pour qu'un tuteur réponde au sujet de chacun de ses étudiants.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_quest_tuteur_sujet', columns: ['questionnaire_id', 'tuteur_email', 'etudiant_nom', 'etudiant_prenom'])]
class QuestionnaireTuteurSujet
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?QuestionnaireInvitation $invitation = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Questionnaire $questionnaire,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private StructureSemestre $semestre,
        #[ORM\Column(length: 180)]
        private string $tuteurEmail,
        #[ORM\Column(length: 100)]
        private string $tuteurNom,
        #[ORM\Column(length: 100)]
        private string $tuteurPrenom,
        #[ORM\Column(length: 100)]
        private string $etudiantNom,
        #[ORM\Column(length: 100)]
        private string $etudiantPrenom,
        #[ORM\Column(length: 180, nullable: true)]
        private ?string $entreprise = null,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getQuestionnaire(): Questionnaire { return $this->questionnaire; }
    public function getSemestre(): StructureSemestre { return $this->semestre; }
    public function getTuteurEmail(): string { return $this->tuteurEmail; }
    public function getTuteur(): string { return trim($this->tuteurPrenom.' '.$this->tuteurNom); }
    public function getEtudiant(): string { return trim($this->etudiantPrenom.' '.$this->etudiantNom); }
    public function getEntreprise(): ?string { return $this->entreprise; }
    public function getInvitation(): ?QuestionnaireInvitation { return $this->invitation; }
    public function setInvitation(?QuestionnaireInvitation $invitation): void { $this->invitation = $invitation; }
}
