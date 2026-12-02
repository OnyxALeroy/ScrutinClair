<?php

namespace App\Entity;

use App\Repository\VulgarisationDossierRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: VulgarisationDossierRepository::class)]
class VulgarisationDossier
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50, unique: true)]
    private ?string $dossierRef = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $contenu = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $modele = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $documentUid = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private ?\DateTimeImmutable $createdAt = null;

    /**
     * Libellés des thèmes attribués à ce dossier par le classifieur.
     *
     * Le cache est partagé par tous les textes du dossier : 88 dossiers à
     * classer au lieu de 8 900 textes.
     *
     * @var list<string>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $themes = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDossierRef(): ?string
    {
        return $this->dossierRef;
    }

    public function setDossierRef(string $dossierRef): static
    {
        $this->dossierRef = $dossierRef;

        return $this;
    }

    public function getContenu(): ?string
    {
        return $this->contenu;
    }

    public function setContenu(string $contenu): static
    {
        $this->contenu = $contenu;

        return $this;
    }

    public function getModele(): ?string
    {
        return $this->modele;
    }

    public function getDocumentUid(): ?string
    {
        return $this->documentUid;
    }

    public function setDocumentUid(?string $documentUid): static
    {
        $this->documentUid = $documentUid;

        return $this;
    }

    public function setModele(?string $modele): static
    {
        $this->modele = $modele;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    /**
     * @return list<string>|null
     */
    public function getThemes(): ?array
    {
        return $this->themes;
    }

    /**
     * @param list<string>|null $themes
     */
    public function setThemes(?array $themes): static
    {
        $this->themes = $themes;

        return $this;
    }
}
