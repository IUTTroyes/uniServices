<?php

namespace HelpdeskBundle\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use HelpdeskBundle\Entity\HelpdeskCategorie;
use HelpdeskBundle\Entity\HelpdeskTicket;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\Users\Personnel;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\String\Slugger\SluggerInterface;

class TicketProcessor implements ProcessorInterface
{
    private const FICHIERS_MAX = 5;
    private const TAILLE_MAX = 2 * 1024 * 1024;
    /** Type MIME détecté sur le contenu → extension enregistrée (ni script, ni HTML, ni SVG). */
    private const TYPES_AUTORISES = [
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'text/plain' => 'txt',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly SluggerInterface $slugger,
        #[Autowire('%helpdesk.tickets_dir%')]
        private readonly string $uploadsDirectory,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        $request = $context['request'] ?? null;

        if ($request === null) {
            return $data;
        }

        // 👇 Désérialisation manuelle depuis la requête multipart
        $ticket = new HelpdeskTicket();

        $subject      = $request->request->get('subject');
        $description  = $request->request->get('description');
        $categoriePath = $request->request->get('helpdeskCategorie'); // ex: /api/helpdesk_categories/5

        $ticket->setSubject($subject);
        $ticket->setDescription($description);

        // Résolution de la catégorie
        if ($categoriePath) {
            $categorieId = basename($categoriePath);
            $categorie = $this->em->getRepository(HelpdeskCategorie::class)->find($categorieId);
            if ($categorie) {
                $ticket->setHelpdeskCategorie($categorie);
            }
        }

        // L’auteur provient du compte authentifié, jamais du formulaire multipart.
        $author = $this->security->getUser();
        if (!$author instanceof Personnel) {
            throw new AccessDeniedException();
        }
        $ticket->setAuteur($author);
        if ($ticket->getHelpdeskCategorie() === null || !$this->security->isGranted('CAN_CREATE_TICKET', $ticket)) {
            throw new AccessDeniedException('Catégorie inaccessible dans cet établissement.');
        }

        // Pièces jointes : type déterminé par le contenu réel (MIME), nom et extension générés ici, stockage hors webroot.
        $savedFiles = [];
        $uploadedFiles = $request->files->all('files');

        // Gestion du cas où files[] est envoyé sous un autre nom de champ
        if (empty($uploadedFiles)) {
            $allFiles = $request->files->all();
            if (!empty($allFiles)) {
                $firstGroup = array_values($allFiles)[0];
                $uploadedFiles = is_array($firstGroup) ? $firstGroup : [$firstGroup];
            }
        }
        $uploadedFiles = array_values(array_filter($uploadedFiles, static fn ($f) => $f instanceof UploadedFile));
        if (count($uploadedFiles) > self::FICHIERS_MAX) {
            throw new UnprocessableEntityHttpException(sprintf('%d pièces jointes au plus par ticket.', self::FICHIERS_MAX));
        }

        // Tout est contrôlé avant le premier enregistrement sur disque.
        $extensions = [];
        foreach ($uploadedFiles as $uploadedFile) {
            $nomClient = $uploadedFile->getClientOriginalName();
            if (!$uploadedFile->isValid()) {
                throw new UnprocessableEntityHttpException(sprintf('Le fichier "%s" n\'a pas pu être reçu (taille ou envoi).', $nomClient));
            }
            if ($uploadedFile->getSize() > self::TAILLE_MAX) {
                throw new UnprocessableEntityHttpException(sprintf('Le fichier "%s" dépasse la taille maximale autorisée (2 Mo).', $nomClient));
            }
            $extension = $this->extensionAutorisee($uploadedFile);
            if ($extension === null) {
                throw new UnprocessableEntityHttpException(sprintf('Le fichier "%s" n\'est pas dans un format autorisé (PDF, Word, JPEG, PNG ou texte).', $nomClient));
            }
            $extensions[] = $extension;
        }

        if ($uploadedFiles !== []) {
            if (!is_dir($this->uploadsDirectory) && !@mkdir($this->uploadsDirectory, 0775, true) && !is_dir($this->uploadsDirectory)) {
                throw new \RuntimeException('Impossible de créer le dossier d\'upload.');
            }

            foreach ($uploadedFiles as $i => $uploadedFile) {
                $originalFilename = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename     = (string) $this->slugger->slug($originalFilename)->lower()->truncate(80) ?: 'fichier';
                $newFilename      = sprintf('%s-%s.%s', $safeFilename, bin2hex(random_bytes(8)), $extensions[$i]);

                $uploadedFile->move($this->uploadsDirectory, $newFilename);
                $savedFiles[] = $newFilename;
            }
        }

        $ticket->setFilesNames($savedFiles ?: null);

        $this->em->persist($ticket);
        $this->em->flush();

        return $ticket;
    }

    /**
     * Extension déduite du contenu. libmagic ne reconnaît pas toujours les documents Office : un conteneur ZIP n'est
     * admis que s'il contient un document Word, un conteneur OLE que s'il est annoncé en .doc.
     */
    private function extensionAutorisee(UploadedFile $fichier): ?string
    {
        $mime = (string) $fichier->getMimeType();
        if (isset(self::TYPES_AUTORISES[$mime])) {
            return self::TYPES_AUTORISES[$mime];
        }
        $annonce = strtolower($fichier->getClientOriginalExtension());
        if ($mime === 'application/zip' && $annonce === 'docx' && class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($fichier->getPathname(), \ZipArchive::RDONLY) === true) {
                $word = $zip->locateName('word/document.xml') !== false && $zip->locateName('[Content_Types].xml') !== false;
                $zip->close();

                return $word ? 'docx' : null;
            }
        }
        if (in_array($mime, ['application/CDFV2', 'application/x-ole-storage'], true) && $annonce === 'doc') {
            return 'doc';
        }

        return null;
    }
}
