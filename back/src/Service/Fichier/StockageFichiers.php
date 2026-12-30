<?php

namespace App\Service\Fichier;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Uid\Uuid;

/**
 * Dépôt de fichiers des utilisateurs (pièces jointes, documents) :
 *  - liste fermée de formats : ni programme, ni page web, ni script, ni archive ;
 *  - extension ET contenu vérifiés, sans se fier au type annoncé par le navigateur ;
 *  - stockage hors du dossier web (paramètre app.fichiers_dir), sous un nom tiré au hasard ;
 *  - restitution toujours en téléchargement, après le contrôle d'accès de l'appelant.
 */
class StockageFichiers
{
    public const TAILLE_MAX = 10 * 1024 * 1024;

    public const CONSEIL = 'Pour un autre format ou un fichier plus lourd, utilisez un outil de transfert de fichiers (FileSender de RENATER, par exemple) et copiez le lien.';

    private const OFFICE = ['application/zip', 'application/octet-stream'];

    /** extension => types de contenu admis, le premier étant celui qui est enregistré */
    private const FORMATS = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', ...self::OFFICE],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', ...self::OFFICE],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', ...self::OFFICE],
        'odt' => ['application/vnd.oasis.opendocument.text', ...self::OFFICE],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', ...self::OFFICE],
        'odp' => ['application/vnd.oasis.opendocument.presentation', ...self::OFFICE],
        'txt' => ['text/plain'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
    ];

    private readonly Filesystem $filesystem;

    public function __construct(
        #[Autowire('%app.fichiers_dir%')]
        private readonly string $racine,
    ) {
        $this->filesystem = new Filesystem();
    }

    /** @throws FichierRefuseException sans rien écrire : à appeler sur tout un lot avant le premier enregistrement. */
    public function verifier(UploadedFile $fichier): void
    {
        $nom = self::nettoyerNom($fichier->getClientOriginalName());
        if (!$fichier->isValid()) {
            throw new FichierRefuseException(sprintf('Le téléversement de « %s » a échoué (fichier trop lourd ?). %s', $nom, self::CONSEIL));
        }
        if ((int) $fichier->getSize() > self::TAILLE_MAX) {
            throw new FichierRefuseException(sprintf('« %s » dépasse %d Mo. %s', $nom, intdiv(self::TAILLE_MAX, 1024 * 1024), self::CONSEIL));
        }
        $extension = self::extension($nom);
        if (!isset(self::FORMATS[$extension]) || !\in_array((string) $fichier->getMimeType(), self::FORMATS[$extension], true)
            || (\in_array($extension, ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'], true) && !self::estUnDocumentBureautique($fichier->getPathname()))) {
            throw new FichierRefuseException(sprintf('« %s » n\'est pas un format accepté (PDF, images, documents bureautiques, texte et CSV). %s', $nom, self::CONSEIL));
        }
    }

    /** @return array{chemin: string, nom: string, mimeType: string, taille: int} */
    public function enregistrer(UploadedFile $fichier, string $dossier): array
    {
        $this->verifier($fichier);
        $nom = self::nettoyerNom($fichier->getClientOriginalName());
        $extension = self::extension($nom);
        $taille = (int) $fichier->getSize();

        $chemin = sprintf('%s/%s/%s.%s', $dossier, date('Y'), Uuid::v7()->toRfc4122(), $extension);
        $absolu = $this->cheminAbsolu($chemin);
        $this->filesystem->mkdir(\dirname($absolu), 0o750);
        $fichier->move(\dirname($absolu), basename($absolu));
        $this->filesystem->chmod($absolu, 0o640);

        return ['chemin' => $chemin, 'nom' => $nom, 'mimeType' => self::FORMATS[$extension][0], 'taille' => $taille];
    }

    public function cheminAbsolu(string $chemin): string
    {
        $chemin = ltrim($chemin, '/');
        if ($chemin === '' || str_contains($chemin, '..') || str_contains($chemin, "\0")) {
            throw new \InvalidArgumentException('Chemin de fichier invalide.');
        }

        return rtrim($this->racine, '/').'/'.$chemin;
    }

    public function supprimer(?string $chemin): void
    {
        if ($chemin !== null && $chemin !== '') {
            $this->filesystem->remove($this->cheminAbsolu($chemin));
        }
    }

    /** Téléchargement : jamais d'affichage par le navigateur depuis l'adresse de l'application. */
    public static function reponse(string $cheminAbsolu, string $nom): BinaryFileResponse
    {
        $nom = self::nettoyerNom($nom);
        $reponse = new BinaryFileResponse($cheminAbsolu);
        $secours = (new AsciiSlugger('fr'))->slug(pathinfo($nom, \PATHINFO_FILENAME))->toString() ?: 'fichier';
        $extension = preg_replace('/[^a-z0-9]/', '', self::extension($nom));
        $reponse->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, str_replace('%', '_', $nom), $secours.($extension !== '' ? '.'.$extension : ''));
        $reponse->headers->set('Content-Type', self::FORMATS[self::extension($nom)][0] ?? 'application/octet-stream');
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');
        $reponse->headers->set('Content-Security-Policy', "sandbox; default-src 'none'");
        $reponse->headers->set('Cache-Control', 'private, no-cache');

        return $reponse;
    }

    public static function nettoyerNom(string $nom): string
    {
        $nom = basename(str_replace('\\', '/', $nom));
        $nom = trim(preg_replace('/[\x00-\x1F\x7F]+/u', '', $nom) ?? '');

        return mb_substr($nom, -200) ?: 'fichier';
    }

    private static function extension(string $nom): string
    {
        return strtolower(pathinfo($nom, \PATHINFO_EXTENSION));
    }

    /** Un document bureautique est une archive d'un type précis : une archive ordinaire renommée est refusée. */
    private static function estUnDocumentBureautique(string $chemin): bool
    {
        $zip = new \ZipArchive();
        if ($zip->open($chemin) !== true) {
            return false;
        }
        $ok = $zip->locateName('[Content_Types].xml') !== false || $zip->locateName('mimetype') !== false;
        $ok = $ok && $zip->locateName('word/vbaProject.bin') === false && $zip->locateName('xl/vbaProject.bin') === false
            && $zip->locateName('ppt/vbaProject.bin') === false;
        $zip->close();

        return $ok;
    }
}
