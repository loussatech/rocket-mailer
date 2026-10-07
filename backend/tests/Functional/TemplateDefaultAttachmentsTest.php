<?php

namespace App\Tests\Functional;

use App\Entity\Attachment;
use App\Tests\ApiTestTrait;
use Symfony\Bundle\FrameworkBundle\Console\Application as ConsoleApplication;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Files attached to a template: kept with it, copied for whoever uses it.
 */
final class TemplateDefaultAttachmentsTest extends WebTestCase
{
    use ApiTestTrait;

    private function addAttachment(string $templateId, string $authorization, string $name = 'conditions.pdf', string $content = "%PDF-1.4\nconditions"): ?array
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($path, $content);

        $this->client->request('POST', '/api/email_templates/'.$templateId.'/attachments', files: ['file' => new UploadedFile($path, $name, null, null, true)], server: [
            'HTTP_AUTHORIZATION' => $authorization,
            'HTTP_ACCEPT' => 'application/json',
        ]);

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} owner jwt, other user jwt, template id, attachment id */
    private function sharedTemplateWithAttachment(): array
    {
        $aliceJwt = 'Bearer '.$this->jwtFor($this->createUser('alice@example.org'));
        $bobJwt = 'Bearer '.$this->jwtFor($this->createUser('bob@example.org'));

        $template = $this->api('POST', '/api/email_templates', ['name' => 'Relance', 'html' => '<p>Bonjour</p>', 'defaultSubject' => 'Relance', 'shared' => true], $aliceJwt);
        $this->assertStatus(201);
        $attachment = $this->addAttachment($template['id'], $aliceJwt);
        $this->assertStatus(201);

        return [$aliceJwt, $bobJwt, $template['id'], $attachment['id']];
    }

    public function testDefaultAttachmentsAreListedWithTheTemplate(): void
    {
        [$aliceJwt, $bobJwt, $templateId] = $this->sharedTemplateWithAttachment();

        $template = $this->api('GET', '/api/email_templates/'.$templateId, authorization: $bobJwt);
        $this->assertStatus(200);
        self::assertCount(1, $template['attachments']);
        self::assertSame('conditions.pdf', $template['attachments'][0]['filename']);
        self::assertSame('application/pdf', $template['attachments'][0]['mimeType']);

        $list = $this->api('GET', '/api/email_templates', authorization: $aliceJwt);
        self::assertSame('conditions.pdf', $list[0]['attachments'][0]['filename']);
    }

    public function testOnlyTheOwnerCanChangeTheDefaultAttachments(): void
    {
        [$aliceJwt, $bobJwt, $templateId, $attachmentId] = $this->sharedTemplateWithAttachment();

        $this->addAttachment($templateId, $bobJwt, 'intrus.pdf');
        $this->assertStatus(403);

        $this->api('DELETE', '/api/attachments/'.$attachmentId, authorization: $bobJwt);
        $this->assertStatus(403);

        $this->api('DELETE', '/api/attachments/'.$attachmentId, authorization: $aliceJwt);
        $this->assertStatus(204);
        $template = $this->api('GET', '/api/email_templates/'.$templateId, authorization: $aliceJwt);
        self::assertSame([], $template['attachments']);
    }

    public function testCopiesBelongToTheUserAndCanBeSent(): void
    {
        [, $bobJwt, $templateId] = $this->sharedTemplateWithAttachment();

        $copies = $this->api('POST', '/api/email_templates/'.$templateId.'/attachments/copies', authorization: $bobJwt);
        $this->assertStatus(201);
        self::assertCount(1, $copies);
        self::assertSame('conditions.pdf', $copies[0]['filename']);

        $this->api('POST', '/api/emails', [
            'to' => ['client@example.com'],
            'subject' => 'Relance',
            'htmlBody' => '<p>Bonjour</p>',
            'attachments' => ['/api/attachments/'.$copies[0]['id']],
        ], $bobJwt);
        $this->assertStatus(202);

        $message = self::getMailerMessage();
        self::assertSame('conditions.pdf', $message->getAttachments()[0]->getFilename());
        self::assertSame("%PDF-1.4\nconditions", $message->getAttachments()[0]->getBody());

        // the template keeps its own file for the next use
        $again = $this->api('POST', '/api/email_templates/'.$templateId.'/attachments/copies', authorization: $bobJwt);
        $this->assertStatus(201);
        self::assertNotSame($copies[0]['id'], $again[0]['id']);
    }

    public function testPrivateTemplateCannotBeCopiedByOthers(): void
    {
        $aliceJwt = 'Bearer '.$this->jwtFor($this->createUser('alice@example.org'));
        $bobJwt = 'Bearer '.$this->jwtFor($this->createUser('bob@example.org'));
        $template = $this->api('POST', '/api/email_templates', ['name' => 'Privé', 'html' => '<p>p</p>'], $aliceJwt);
        $this->addAttachment($template['id'], $aliceJwt);

        $this->api('POST', '/api/email_templates/'.$template['id'].'/attachments/copies', authorization: $bobJwt);

        $this->assertStatus(403);
    }

    public function testApiSendWithATemplateAddsItsDefaultAttachments(): void
    {
        [, $bobJwt, $templateId] = $this->sharedTemplateWithAttachment();

        $email = $this->api('POST', '/api/emails', ['to' => ['client@example.com'], 'template' => '/api/email_templates/'.$templateId], $bobJwt);
        $this->assertStatus(202);
        self::assertSame('conditions.pdf', $email['attachments'][0]['filename']);

        $message = self::getMailerMessage();
        self::assertSame('conditions.pdf', $message->getAttachments()[0]->getFilename());
    }

    public function testSendWithItsOwnBodyKeepsOnlyTheAttachmentsOfTheUser(): void
    {
        [, $bobJwt, $templateId] = $this->sharedTemplateWithAttachment();

        $email = $this->api('POST', '/api/emails', [
            'to' => ['client@example.com'],
            'subject' => 'Relance',
            'htmlBody' => '<p>Mon texte</p>',
            'template' => '/api/email_templates/'.$templateId,
        ], $bobJwt);
        $this->assertStatus(202);

        self::assertSame([], $email['attachments']);
    }

    public function testPurgeKeepsTheDefaultAttachments(): void
    {
        [, , $templateId] = $this->sharedTemplateWithAttachment();

        $this->em()->getConnection()->executeStatement("UPDATE attachment SET created_at = '2020-01-01 00:00:00'");
        $application = new ConsoleApplication(self::$kernel);
        (new CommandTester($application->find('app:attachments:purge')))->execute([]);

        self::assertCount(1, $this->em()->getRepository(Attachment::class)->findBy(['template' => $templateId]));
    }

    public function testDeletingTheTemplateRemovesItsFiles(): void
    {
        [$aliceJwt, , $templateId, $attachmentId] = $this->sharedTemplateWithAttachment();
        $attachment = $this->em()->getRepository(Attachment::class)->find($attachmentId);
        $path = static::getContainer()->get(\App\Attachment\AttachmentStorage::class)->path($attachment);
        self::assertFileExists($path);

        $this->api('DELETE', '/api/email_templates/'.$templateId, authorization: $aliceJwt);
        $this->assertStatus(204);

        self::assertFileDoesNotExist($path);
    }
}
