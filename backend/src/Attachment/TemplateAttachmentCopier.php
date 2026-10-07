<?php

namespace App\Attachment;

use App\Entity\Attachment;
use App\Entity\EmailTemplate;
use Doctrine\ORM\EntityManagerInterface;
use Rocket\Core\Entity\User;

/**
 * Turns the default attachments of a template into ordinary attachments of a user.
 *
 * An attachment is sent with one email only and belongs to the user who uploaded it: the files of a template are
 * therefore copied each time the template is used, and the copies follow the usual rules (purged if never sent).
 */
final class TemplateAttachmentCopier
{
    public function __construct(
        private readonly AttachmentStorage $storage,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** @return list<Attachment> the copies, owned by $owner and not sent yet */
    public function copyFor(EmailTemplate $template, User $owner): array
    {
        $copies = [];
        foreach ($template->getAttachments() as $default) {
            if (!is_file($this->storage->path($default))) {
                continue; // a missing file must not prevent the template from being used
            }

            $copy = new Attachment($owner, $default->getFilename(), $default->getMimeType(), $default->getSize());
            $this->storage->copy($default, $copy);
            $this->em->persist($copy);
            $copies[] = $copy;
        }
        $this->em->flush();

        return $copies;
    }
}
