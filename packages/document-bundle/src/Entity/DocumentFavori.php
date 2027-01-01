<?php

namespace DocumentBundle\Entity;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Doctrine\ORM\Mapping as ORM;
use DocumentBundle\Repository\DocumentFavoriRepository;

/** Document mis en favori par un compte : chacun a les siens. */
#[ORM\Entity(repositoryClass: DocumentFavoriRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_document_favori_personnel', columns: ['document_id', 'personnel_id'])]
#[ORM\UniqueConstraint(name: 'uniq_document_favori_etudiant', columns: ['document_id', 'etudiant_id'])]
class DocumentFavori
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Document $document;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Personnel $personnel = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Etudiant $etudiant = null;

    public static function pour(Document $document, Personnel|Etudiant $compte): self
    {
        $favori = new self();
        $favori->document = $document;
        $favori->personnel = $compte instanceof Personnel ? $compte : null;
        $favori->etudiant = $compte instanceof Etudiant ? $compte : null;

        return $favori;
    }

    public function getDocument(): Document
    {
        return $this->document;
    }
}
