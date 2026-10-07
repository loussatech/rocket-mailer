<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use App\Repository\AttachmentRepository;
use App\State\AttachmentDeleteProcessor;
use Doctrine\ORM\Mapping as ORM;
use Rocket\Core\Entity\TrackedTrait;
use Rocket\Core\Entity\User;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

/**
 * A file uploaded by a user, then attached to one email when it is sent.
 * Uploaded with POST /api/attachments (multipart), see AttachmentController.
 */
#[ORM\Entity(repositoryClass: AttachmentRepository::class)]
#[ORM\Index(fields: ['createdAt'])]
#[ApiResource(
    operations: [
        new Get(security: "is_granted('ROLE_ADMIN') or object.getOwner() == user"),
        new Delete(
            security: "object.getEmail() === null and (object.getOwner() == user or (object.getTemplate() !== null and (is_granted('ROLE_ADMIN') or object.getTemplate().getOwner() == user)))",
            securityMessage: 'Only your own attachments that have not been sent, or the default attachments of your templates, can be removed.',
            processor: AttachmentDeleteProcessor::class,
        ),
    ],
    normalizationContext: ['groups' => ['attachment:read', 'tracking']],
)]
class Attachment
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[Groups(['attachment:read', 'email:read', 'template:list'])]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    #[Groups(['attachment:read', 'email:read', 'template:list'])]
    private string $filename;

    #[ORM\Column(length: 127)]
    #[Groups(['attachment:read', 'email:read', 'template:list'])]
    private string $mimeType;

    #[ORM\Column]
    #[Groups(['attachment:read', 'email:read', 'template:list'])]
    private int $size;

    /** Name of the file in the attachments storage directory (never exposed). */
    #[ORM\Column(length: 64, unique: true)]
    private string $storageName;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    #[ORM\ManyToOne(inversedBy: 'attachments')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Email $email = null;

    /** Set for a default attachment of a template: it is copied for the user each time the template is used, never sent as is. */
    #[ORM\ManyToOne(inversedBy: 'attachments')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?EmailTemplate $template = null;

    use TrackedTrait;

    public function __construct(User $owner, string $filename, string $mimeType, int $size)
    {
        $this->id = Uuid::v7();
        $this->storageName = $this->id->toRfc4122();
        $this->owner = $owner;
        $this->filename = $filename;
        $this->mimeType = $mimeType;
        $this->size = $size;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getFilename(): string
    {
        return $this->filename;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getStorageName(): string
    {
        return $this->storageName;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getEmail(): ?Email
    {
        return $this->email;
    }

    public function getTemplate(): ?EmailTemplate
    {
        return $this->template;
    }

    public function setTemplate(?EmailTemplate $template): static
    {
        $this->template = $template;

        return $this;
    }

    public function attachTo(Email $email): void
    {
        if (null !== $this->template) {
            throw new \LogicException('A default attachment of a template cannot be sent as is.');
        }

        if (null !== $this->email) {
            throw new \LogicException('This attachment has already been sent.');
        }

        $this->email = $email;
    }
}
