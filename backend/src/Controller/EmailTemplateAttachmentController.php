<?php

namespace App\Controller;

use App\Attachment\AttachmentUploader;
use App\Attachment\TemplateAttachmentCopier;
use App\Entity\EmailTemplate;
use Doctrine\ORM\EntityManagerInterface;
use Rocket\Core\Security\ActorContext;
use Rocket\Core\Security\Roles;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Default attachments of a template: added by its owner (or an administrator), copied for whoever uses the template.
 * They are listed with the template (`attachments`) and removed with DELETE /api/attachments/{id}.
 */
final class EmailTemplateAttachmentController extends AbstractController
{
    /** Same limit as an email. */
    private const MAX_ATTACHMENTS = 10;

    #[Route('/api/email_templates/{id}/attachments', name: 'api_template_attachment_add', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function add(
        EmailTemplate $template,
        #[MapUploadedFile([new Assert\NotNull()])] UploadedFile $file,
        AttachmentUploader $uploader,
        EntityManagerInterface $em,
        ActorContext $actor,
    ): JsonResponse {
        $user = $actor->requireUser();
        if ($this->isGranted(Roles::EMBED) || (!$this->isGranted(Roles::ADMIN) && $template->getOwner() !== $user)) {
            throw $this->createAccessDeniedException('Only the owner of a template can change its attachments.');
        }
        if ($template->getAttachments()->count() >= self::MAX_ATTACHMENTS) {
            throw new UnprocessableEntityHttpException(\sprintf('%d default attachments at most.', self::MAX_ATTACHMENTS));
        }

        $attachment = $uploader->upload($file, $user);
        $attachment->setTemplate($template);
        $template->getAttachments()->add($attachment);
        $em->flush();

        return $this->json($attachment, Response::HTTP_CREATED, context: ['groups' => ['attachment:read', 'tracking']]);
    }

    /**
     * Copies of the default attachments for the current user, to join to a message written from this template.
     */
    #[Route('/api/email_templates/{id}/attachments/copies', name: 'api_template_attachment_copies', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function copies(EmailTemplate $template, TemplateAttachmentCopier $copier, ActorContext $actor): JsonResponse
    {
        $user = $actor->requireUser();
        if (!$template->isShared() && $template->getOwner() !== $user && !$this->isGranted(Roles::ADMIN)) {
            throw $this->createAccessDeniedException('You cannot use this template.');
        }

        return $this->json($copier->copyFor($template, $user), Response::HTTP_CREATED, context: ['groups' => ['attachment:read', 'tracking']]);
    }
}
