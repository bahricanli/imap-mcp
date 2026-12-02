<?php

namespace Tests\Integration;

use App\Mcp\Servers\MailServer;
use App\Mcp\Tools\GetEmailTool;
use App\Models\User;
use App\Services\ImapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImapMessageContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_email_fetches_only_the_text_part_and_attachment_metadata(): void
    {
        $attachment = rtrim(chunk_split(base64_encode(str_repeat('ATTACHMENT-PAYLOAD', 65536))), "\r\n");
        $forwarded = "From: nested@example.test\r\nSubject: Forwarded mail\r\nContent-Type: text/plain\r\n\r\nForwarded body";
        $mime = implode("\r\n", [
            'Content-Type: multipart/mixed; boundary="outer"',
            '',
            '--outer',
            'Content-Type: multipart/alternative; boundary="alternative"',
            '',
            '--alternative',
            'Content-Type: text/plain; charset=ISO-8859-9',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            'Merhaba =FE',
            '--alternative',
            'Content-Type: text/html; charset=UTF-8',
            '',
            '<p>Alternative body</p>',
            '--alternative--',
            '--outer',
            'Content-Type: application/octet-stream',
            'Content-Disposition: attachment; filename="large (test).bin"',
            'Content-Transfer-Encoding: base64',
            '',
            $attachment,
            '--outer',
            'Content-Type: text/plain',
            "Content-Disposition: attachment; filename*=UTF-8''Notlar%20%C5%9F.txt",
            '',
            'Text attachment',
            '--outer',
            'Content-Type: message/rfc822',
            'Content-Disposition: attachment; filename="forwarded.eml"',
            '',
            $forwarded,
            '--outer--',
            '',
        ]);

        [$user, $uid, $logDir] = $this->appendMessage($mime);
        $before = glob($logDir.'/*.in');
        $response = MailServer::actingAs($user)->tool(GetEmailTool::class, ['uid' => $uid]);
        $response->assertOk()->assertStructuredContentPaths([
            'uid' => $uid,
            'subject' => 'IMAP content test',
            'cc' => ['<copy@example.test>'],
            'seen' => false,
            'body' => 'Merhaba ş',
            'attachments' => [
                ['name' => 'large (test).bin', 'mime' => 'application/octet-stream', 'size' => strlen($attachment)],
                ['name' => 'Notlar ş.txt', 'mime' => 'text/plain', 'size' => strlen('Text attachment')],
                ['name' => 'forwarded.eml', 'mime' => 'message/rfc822', 'size' => strlen($forwarded)],
            ],
        ]);

        $logs = array_values(array_diff(glob($logDir.'/*.in'), $before));
        $this->assertCount(1, $logs);
        $commands = file_get_contents($logs[0]);
        $this->assertStringContainsString('BODYSTRUCTURE', $commands);
        preg_match_all('/BODY(?:\.PEEK)?\[([^\]]*)\]/i', $commands, $sections);
        $this->assertSame(['1.1'], $sections[1]);
        $this->assertStringNotContainsString('RFC822.TEXT', $commands);
        $this->assertLessThan(16_384, filesize(substr($logs[0], 0, -3).'.out'));

        $client = app(ImapService::class)->connect($user->mailAccounts()->sole());
        try {
            $client->openFolder('INBOX');
            $this->assertSame([], $client->getConnection()->search(['SEEN'])->validatedData());
        } finally {
            $client->disconnect();
        }
    }

    public function test_get_email_reads_a_single_html_body(): void
    {
        [$user, $uid] = $this->appendMessage(
            "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            .base64_encode('<p>Birinci satır<br>İkinci satır</p>')."\r\n",
        );

        MailServer::actingAs($user)->tool(GetEmailTool::class, ['uid' => $uid])
            ->assertOk()
            ->assertStructuredContentPaths(['body' => "Birinci satır\nİkinci satır", 'attachments' => [], 'seen' => false]);
    }

    private function appendMessage(string $mime): array
    {
        $port = getenv('IMAP_TEST_PORT');
        $logDir = getenv('IMAP_TEST_RAWLOG_DIR');
        if ($port === false || $logDir === false) {
            $this->markTestSkipped('Run scripts/test-imap-uids.sh to start Dovecot with protocol logging.');
        }

        $user = User::factory()->create();
        $account = $user->mailAccounts()->create([
            'label' => 'dovecot', 'host' => 'localhost', 'port' => (int) $port, 'encryption' => 'ssl',
            'validate_cert' => true, 'username' => 'imap-content-'.bin2hex(random_bytes(6)),
            'password' => 'imap-scope-test', 'is_default' => true,
        ]);
        $imap = app(ImapService::class);
        $client = $imap->connect($account);
        try {
            $inbox = $imap->folder($client, 'INBOX');
            $inbox->appendMessage(
                "From: sender@example.test\r\nTo: reader@example.test\r\nCc: copy@example.test\r\n"
                ."Subject: IMAP content test\r\nMIME-Version: 1.0\r\n".$mime,
            );
            $client->openFolder($inbox->path, force_select: true);
            [$uid] = $client->getConnection()->search(['ALL'])->validatedData();
        } finally {
            $client->disconnect();
        }

        return [$user, (int) $uid, $logDir];
    }
}
