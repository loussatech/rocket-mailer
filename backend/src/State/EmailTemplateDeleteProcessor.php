<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Attachment\AttachmentStorage;
use App\Entity\EmailTemplate;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Deletes a template and the files of its default attachments (their rows go with it, ON DELETE CASCADE).
 */
final class EmailTemplateDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.remove_processor')]
        private readonly ProcessorInterface $remove,
        private readonly AttachmentStorage $storage,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        \assert($data instanceof EmailTemplate);
        $attachments = $data->getAttachments()->toArray();

        $this->remove->process($data, $operation, $uriVariables, $context);
        foreach ($attachments as $attachment) {
            $this->storage->delete($attachment);
        }

        return null;
    }
}
