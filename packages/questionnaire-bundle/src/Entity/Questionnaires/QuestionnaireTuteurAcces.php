<?php

namespace QuestionnaireBundle\Entity\Questionnaires;

use Doctrine\ORM\Mapping as ORM;

/** Lien unique d'un tuteur vers la page qui liste ses étudiants, tous questionnaires confondus. */
#[ORM\Entity]
class QuestionnaireTuteurAcces
{
    private const VALIDITE = '+90 days';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64, unique: true)]
    private string $jeton;

    #[ORM\Column]
    private \DateTimeImmutable $expireLe;

    public function __construct(
        #[ORM\Column(length: 180, unique: true)]
        private string $email,
    ) {
        $this->jeton = bin2hex(random_bytes(32));
        $this->expireLe = new \DateTimeImmutable(self::VALIDITE);
    }

    public function getEmail(): string { return $this->email; }
    public function getJeton(): string { return $this->jeton; }
    public function estExpire(): bool { return $this->expireLe < new \DateTimeImmutable(); }

    /** À chaque envoi : le lien reste le même tant qu'il est valide, un lien expiré est remplacé. */
    public function prolonger(): void
    {
        if ($this->estExpire()) {
            $this->jeton = bin2hex(random_bytes(32));
        }
        $this->expireLe = new \DateTimeImmutable(self::VALIDITE);
    }
}
