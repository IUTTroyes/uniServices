<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Repository\EtablissementRepository;
use App\State\Processor\EtablissementProcessor;
use App\State\Provider\EtablissementProvider;
use App\ValueObject\Adresse;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Serializer\Attribute\Groups;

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
            denormalizationContext: ['groups' => ['etablissement:write']],
            securityPostDenormalize: "is_granted('CAN_EDIT_ETABLISSEMENT', object)",
            processor: EtablissementProcessor::class
        )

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

    /** Université de rattachement (colonnes universite_*). */
    #[ORM\Embedded(class: Universite::class, columnPrefix: 'universite_')]
    #[Groups(['etablissement:read', 'etablissement:write'])]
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

    #[ORM\Column(nullable: true)]
    #[Groups(['etablissement:read', 'etablissement:write'])]
    #[\ApiPlatform\Metadata\ApiProperty(security: "is_granted('SUPER_ADMIN')")]
    private ?array $settings = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $actif = true;

    #[ORM\Column(options: ['default' => true])]
    private bool $pedagogique = true;

    #[ORM\Column(type: 'json')]
    private array $bundles = [];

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
        $resolver->setNormalizer('integrations', function ($options, array $integrations): array {
            $integrationsResolver = new OptionsResolver();
            $integrationsResolver->setDefaults([
                'edusign' => [
                    'enabled' => false,
                    'scope' => [],
                    'apiKey' => null,
                    'apiUrl' => null,
                ],
                'orebut' => [
                    'enabled' => false,
                    'apiUrl' => null,
                ],
                'edt' => ['apiUrl' => null],
                'maquette' => ['apiUrl' => null],
            ]);
            $integrationsResolver->setAllowedTypes('edusign', 'array');
            $integrationsResolver->setAllowedTypes('orebut', 'array');
            $integrationsResolver->setAllowedTypes('edt', 'array');
            $integrationsResolver->setAllowedTypes('maquette', 'array');
            $resolvedIntegrations = $integrationsResolver->resolve($integrations);

            $edusignResolver = new OptionsResolver();
            $edusignResolver->setDefaults([
                'enabled' => false,
                'scope' => [],
                'apiKey' => null,
                'apiUrl' => null,
            ]);
            $edusignResolver->setAllowedTypes('enabled', 'bool');
            $edusignResolver->setAllowedTypes('scope', 'array');
            $edusignResolver->setAllowedTypes('apiKey', ['null', 'string']);
            $edusignResolver->setAllowedTypes('apiUrl', ['null', 'string']);

            $orebutResolver = new OptionsResolver();
            $orebutResolver->setDefaults([
                'enabled' => false,
                'apiKey' => null,
                'apiUrl' => null,
            ]);
            $orebutResolver->setAllowedTypes('enabled', 'bool');
            $orebutResolver->setAllowedTypes('apiKey', ['null', 'string']);
            $orebutResolver->setAllowedTypes('apiUrl', ['null', 'string']);

            $resolvedIntegrations['edusign'] = $edusignResolver->resolve($resolvedIntegrations['edusign']);
            $resolvedIntegrations['orebut'] = $orebutResolver->resolve($resolvedIntegrations['orebut']);
            $apiUrlResolver = new OptionsResolver();
            $apiUrlResolver->setDefaults(['apiUrl' => null]);
            $apiUrlResolver->setAllowedTypes('apiUrl', ['null', 'string']);
            $resolvedIntegrations['edt'] = $apiUrlResolver->resolve($resolvedIntegrations['edt']);
            $resolvedIntegrations['maquette'] = $apiUrlResolver->resolve($resolvedIntegrations['maquette']);

            return $resolvedIntegrations;
        });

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
            'integrations' => [
                'edusign' => [
                    'enabled' => false,
                    'scope' => [],
                    'apiKey' => null,
                    'apiUrl' => null,
                ],
                'orebut' => [
                    'enabled' => false,
                    'apiUrl' => null,
                ],
                'edt' => ['apiUrl' => null],
                'maquette' => ['apiUrl' => null],
            ],
            'stage' => [
                'gratification_minimale' => 4.35,
            ],
            'emails' => self::HABILLAGE_EMAILS_DEFAUT,
        ];
    }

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
