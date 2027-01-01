<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Repository\EtablissementRepository;
use App\State\Processor\EtablissementProcessor;
use App\State\Processor\EtablissementSuppressionProcessor;
use App\State\Provider\EtablissementProvider;
use App\ValueObject\Adresse;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EtablissementRepository::class)]
#[ApiResource(
    operations: [
        new Get(normalizationContext: ['groups' => ['etablissement:read']], security: "is_granted('ETABLISSEMENT_VIEW', object)"),
        new GetCollection(
            normalizationContext: ['groups' => ['etablissement:read']],
            provider: EtablissementProvider::class,
            processor: EtablissementProcessor::class
        ),
        new Patch(
            inputFormats: [
                'json' => ['application/merge-patch+json']
            ],
            normalizationContext: ['groups' => ['etablissement:read']],
            denormalizationContext: ['groups' => ['etablissement:write']],
            securityPostDenormalize: "is_granted('CAN_EDIT_ETABLISSEMENT', object)",
            processor: EtablissementProcessor::class
        ),
        new Post(
            uriTemplate: '/etablissements/{id}/logo',
            inputFormats: [
                'multipart' => ['multipart/form-data']
            ],
            security: "is_granted('CAN_EDIT_ETABLISSEMENT', object)",
            deserialize: false,
            processor: EtablissementProcessor::class
        ),
        new Post(
            normalizationContext: ['groups' => ['etablissement:read']],
            denormalizationContext: ['groups' => ['etablissement:write']],
            securityPostDenormalize: "is_granted('CAN_EDIT_ETABLISSEMENT', object)",
            processor: EtablissementProcessor::class
        ),
        // Suppression définitive : ?confirmation=<libellé exact>. Inventaire préalable : GET /api/organisation/etablissements/{id}/suppression.
        new Delete(
            security: "is_granted('ETABLISSEMENT_SUPPRIMER', object)",
            processor: EtablissementSuppressionProcessor::class
        ),
    ],
)]
class Etablissement
{
    public function __construct()
    {
        $this->universite = new Universite();
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['etablissement:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    #[Assert\NotBlank(message: 'Le libellé est obligatoire.', normalizer: 'trim')]
    #[Assert\Length(max: 255, maxMessage: 'Le libellé ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $libelle = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    private ?string $logo_name = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    private ?array $adresse = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    private ?string $site_web = null;

    #[ORM\Column(nullable: true)]
    private ?bool $isMain = null;

    /** Directeur(trice) de l'établissement (prénom et nom). */
    #[ORM\Column(length: 150, nullable: true)]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    private ?string $directeurNom = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    #[Assert\Email(message: 'L’e-mail de la direction n’est pas valide.')]
    #[Assert\Length(max: 180)]
    private ?string $directeurEmail = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    #[Assert\Length(max: 20, maxMessage: 'Le téléphone de la direction ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $directeurTelephone = null;

    /** Université de rattachement (colonnes universite_*). */
    #[ORM\Embedded(class: Universite::class, columnPrefix: 'universite_')]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    #[Assert\Valid]
    private Universite $universite;

    /** Signataire des conventions de stage (souvent le directeur, par délégation du président de l'université). */
    #[ORM\Column(length: 150, nullable: true)]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    private ?string $signataireNom = null;

    /** Qualité du signataire (ex. « Directeur de l'IUT, par délégation du Président »). */
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    private ?string $signataireQualite = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $telephone = null;

    /** Écriture par la clé « settings » des opérations Post/Patch (settingsSaisis) ; lecture masquée via getSettingsPublics(). */
    #[ORM\Column(nullable: true)]
    private ?array $settings = null;

    /** Réglages reçus par Post/Patch, préparés (secrets) et validés par EtablissementProcessor ; jamais stockés tels quels. */
    #[Groups(['etablissement:write'])]
    #[SerializedName('settings')]
    // Super administrateur, ou administrateur de l'établissement hors URL et clés (EtablissementProcessor).
    #[ApiProperty(securityPostDenormalize: "is_granted('ETABLISSEMENT_CONFIGURER', object)")]
    private ?array $settingsSaisis = null;

    #[ORM\Column(options: ['default' => true])]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    #[ApiProperty(securityPostDenormalize: "is_granted('SUPER_ADMIN')")]
    private bool $actif = true;

    #[ORM\Column(options: ['default' => true])]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    #[ApiProperty(securityPostDenormalize: "is_granted('SUPER_ADMIN')")]
    private bool $pedagogique = true;

    /** Activation des modules propre à l'établissement ; contrôlée par EtablissementProcessor. */
    #[ORM\Column(type: 'json')]
    #[Groups(['etablissement:write'])]
    // Super administrateur, ou administrateur de l'établissement pour un module actif sur l'installation (EtablissementProcessor).
    #[ApiProperty(securityPostDenormalize: "is_granted('ETABLISSEMENT_CONFIGURER', object)")]
    private array $bundles = [];

    public function getSettingsSaisis(): ?array { return $this->settingsSaisis; }
    public function setSettingsSaisis(?array $settings): static { $this->settingsSaisis = $settings; return $this; }

    public function isActif(): bool { return $this->actif; }
    public function setActif(bool $actif): static { $this->actif = $actif; return $this; }
    public function isPedagogique(): bool { return $this->pedagogique; }
    public function setPedagogique(bool $pedagogique): static { $this->pedagogique = $pedagogique; return $this; }
    public function getBundles(): array { return $this->bundles; }
    public function setBundles(array $bundles): static { $this->bundles = $bundles; return $this; }
    public function getSettingsOverrides(): array { return $this->settings ?? []; }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getLogoName(): ?string
    {
        return $this->logo_name;
    }

    public function setLogoName(?string $logo_name): static
    {
        $this->logo_name = $logo_name;

        return $this;
    }

    public function getAdresse(): ?Adresse
    {
        return Adresse::fromArray($this->adresse);
    }

    public function setAdresse(Adresse|array|null $adresse): static
    {
        if ($adresse instanceof Adresse) {
            $this->adresse = $adresse->toArray();
        } elseif (is_array($adresse)) {
            $this->adresse = Adresse::fromArray($adresse)?->toArray();
        } else {
            $this->adresse = null;
        }

        return $this;
    }

    public function getSiteWeb(): ?string
    {
        return $this->site_web;
    }

    public function setSiteWeb(?string $site_web): static
    {
        $this->site_web = $site_web;

        return $this;
    }

    public function getIsMain(): ?bool
    {
        return $this->isMain;
    }

    public function setIsMain(?bool $isMain): void
    {
        $this->isMain = $isMain;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = $telephone;

        return $this;
    }

    public function getDirecteurNom(): ?string
    {
        return $this->directeurNom;
    }

    public function setDirecteurNom(?string $directeurNom): static
    {
        $this->directeurNom = $directeurNom !== null && trim($directeurNom) !== '' ? trim($directeurNom) : null;

        return $this;
    }

    public function getDirecteurEmail(): ?string
    {
        return $this->directeurEmail;
    }

    public function setDirecteurEmail(?string $directeurEmail): static
    {
        $this->directeurEmail = $directeurEmail !== null && trim($directeurEmail) !== '' ? trim($directeurEmail) : null;

        return $this;
    }

    /** Contact d'assistance saisi pour cet établissement (hors héritage de l'installation). */
    #[Groups(['etablissement:read'])]
    #[SerializedName('contactSupport')]
    #[Assert\Email]
    public function getContactSupport(): ?string
    {
        return $this->settings['contact_support'] ?? null;
    }

    /** Une valeur vide retire la saisie locale, sans matérialiser les autres paramètres hérités. */
    #[Groups(['etablissement:write'])]
    #[SerializedName('contactSupport')]
    public function setContactSupport(?string $contact): static
    {
        $settings = $this->settings ?? [];
        unset($settings['contact_support']);
        if (trim((string) $contact) !== '') {
            $settings['contact_support'] = trim($contact);
        }
        $this->settings = $settings;

        return $this;
    }

    /** Textes des pages légales saisis pour cet établissement (hors héritage de l'installation). */
    #[Groups(['etablissement:read'])]
    #[SerializedName('pagesLegales')]
    #[Assert\Collection(
        fields: [
            'mentions_legales' => new Assert\Length(max: 20000),
            'donnees_personnelles' => new Assert\Length(max: 20000),
            'accessibilite' => new Assert\Length(max: 20000),
            'accessibilite_statut' => new Assert\Choice(choices: self::STATUTS_ACCESSIBILITE),
        ],
        allowMissingFields: true,
    )]
    public function getPagesLegales(): array
    {
        return $this->settings['pages_legales'] ?? [];
    }

    /** Seules les valeurs renseignées sont conservées ; les autres paramètres hérités ne sont pas matérialisés. */
    #[Groups(['etablissement:write'])]
    #[SerializedName('pagesLegales')]
    public function setPagesLegales(array $pages): static
    {
        $settings = $this->settings ?? [];
        unset($settings['pages_legales']);
        $pages = array_filter($pages, static fn ($texte) => is_string($texte) ? trim($texte) !== '' : $texte !== null);
        if ($pages !== []) {
            $settings['pages_legales'] = $pages;
        }
        $this->settings = $settings;

        return $this;
    }

    public function getDirecteurTelephone(): ?string
    {
        return $this->directeurTelephone;
    }

    public function setDirecteurTelephone(?string $directeurTelephone): static
    {
        $this->directeurTelephone = $directeurTelephone !== null && trim($directeurTelephone) !== '' ? trim($directeurTelephone) : null;

        return $this;
    }

    public function getUniversite(): Universite
    {
        return $this->universite;
    }

    public function setUniversite(Universite $universite): static
    {
        $this->universite = $universite;

        return $this;
    }

    public function getSignataireNom(): ?string
    {
        return $this->signataireNom;
    }

    public function setSignataireNom(?string $signataireNom): static
    {
        $this->signataireNom = $signataireNom !== null && trim($signataireNom) !== '' ? trim($signataireNom) : null;

        return $this;
    }

    public function getSignataireQualite(): ?string
    {
        return $this->signataireQualite;
    }

    public function setSignataireQualite(?string $signataireQualite): static
    {
        $this->signataireQualite = $signataireQualite !== null && trim($signataireQualite) !== '' ? trim($signataireQualite) : null;

        return $this;
    }

    public function getSettings(): array
    {
        return $this->resolveSettings($this->settings ?? []);
    }

    /** Adresse où gérer un mot de passe universitaire (CAS). Affichée publiquement : http(s) uniquement. */
    public function getUrlMotDePasseCas(): ?string
    {
        $url = trim((string) ($this->getSettings()['integrations']['cas']['urlMotDePasse'] ?? ''));

        return preg_match('~^https?://[^\s]+$~i', $url) === 1 ? $url : null;
    }

    /** Paramètres exposés par l'API : les secrets sont remplacés par IntegrationCatalog::MASQUE. */
    #[Groups(['etablissement:read'])]
    #[\Symfony\Component\Serializer\Attribute\SerializedName('settings')]
    #[\ApiPlatform\Metadata\ApiProperty(security: "is_granted('ETABLISSEMENT_CONFIGURER', object)")]
    public function getSettingsPublics(): array
    {
        return \App\Organisation\IntegrationCatalog::masquer($this->getSettings());
    }

    public function setSettings(?array $settings): static
    {
        $this->resolveSettings($settings ?? []); // Valider sans matérialiser les valeurs héritées.
        $this->settings = $settings;

        return $this;
    }

    private function resolveSettings(array $settings): array
    {
        $defaults = $this->defaultSettings();

        $resolver = new OptionsResolver();
        $resolver->setDefaults($defaults);
        $resolver->setAllowedTypes('integrations', 'array');
        $resolver->setNormalizer('integrations', static fn ($options, array $integrations): array => \App\Organisation\IntegrationCatalog::resoudre($integrations));

        // Sans valeur par défaut : une clé absente laisse s'appliquer la configuration de l'installation.
        $resolver->setDefined('contact_support');
        $resolver->setAllowedTypes('contact_support', ['null', 'string']);

        $resolver->setDefined('pages_legales');
        $resolver->setAllowedTypes('pages_legales', 'array');

        $resolver->setAllowedTypes('emails', 'array');
        $resolver->setNormalizer('emails', function ($options, array $emails): array {
            $emailsResolver = new OptionsResolver();
            $emailsResolver->setDefaults(self::HABILLAGE_EMAILS_DEFAUT);
            $emailsResolver->setAllowedTypes('couleur', 'string');
            $emailsResolver->setAllowedTypes('expediteur_nom', ['null', 'string']);
            $emailsResolver->setAllowedTypes('reply_to', ['null', 'string']);
            $emailsResolver->setAllowedTypes('signature', 'string');
            $emailsResolver->setAllowedTypes('mentions_legales', 'string');
            $emailsResolver->setAllowedTypes('contact_rgpd', ['null', 'string']);

            return $emailsResolver->resolve($emails);
        });

        $resolver->setAllowedTypes('stage', 'array');
        $resolver->setNormalizer('stage', function ($options, array $stage): array {
            $stageResolver = new OptionsResolver();
            $stageResolver->setDefaults([
                'gratification_minimale' => 4.35,
            ]);
            $stageResolver->setAllowedTypes('gratification_minimale', ['float', 'int']);
            return $stageResolver->resolve($stage);
        });

        return $resolver->resolve($settings);
    }

    private function defaultSettings(): array
    {
        return [
            'integrations' => \App\Organisation\IntegrationCatalog::valeursParDefaut(),
            'stage' => [
                'gratification_minimale' => 4.35,
            ],
            'emails' => self::HABILLAGE_EMAILS_DEFAUT,
        ];
    }

    public const STATUTS_ACCESSIBILITE = ['non', 'partiellement', 'totalement'];

    /**
     * Habillage des e-mails de l'établissement (écran « Habillage des e-mails ») : couleur, expéditeur, signature et
     * mentions imposées dans le pied de page de tous les e-mails (non modifiables par l'éditeur des modèles).
     */
    public const HABILLAGE_EMAILS_DEFAUT = [
        'couleur' => '#1a3a5c',
        'expediteur_nom' => null,
        'reply_to' => null,
        'signature' => '',
        'mentions_legales' => '',
        'contact_rgpd' => null,
    ];

    /** @return array{couleur: string, expediteur_nom: ?string, reply_to: ?string, signature: string, mentions_legales: string, contact_rgpd: ?string} */
    public function getHabillageEmails(): array
    {
        return $this->getSettings()['emails'];
    }

    /** @param array<string, mixed> $habillage */
    public function setHabillageEmails(array $habillage): static
    {
        $settings = $this->getSettings();
        $settings['emails'] = array_merge($settings['emails'], array_intersect_key($habillage, self::HABILLAGE_EMAILS_DEFAUT));

        return $this->setSettings($settings);
    }

    #[Groups(['etablissement:read'])]
    public function getGratificationMinimale(): float
    {
        return (float) ($this->getSettings()['stage']['gratification_minimale'] ?? 4.35);
    }
}
