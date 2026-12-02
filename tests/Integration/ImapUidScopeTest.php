<?php

namespace Tests\Integration;

use App\Mcp\Servers\MailServer;
use App\Mcp\Tools\DeleteEmailsTool;
use App\Mcp\Tools\MoveEmailsTool;
use App\Models\MailAccount;
use App\Models\User;
use App\Services\ImapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\Folder;

class ImapUidScopeTest extends TestCase
{
    use RefreshDatabase;

    public static function operations(): array
    {
        return [
            'move' => [MoveEmailsTool::class, []],
            'move to trash' => [DeleteEmailsTool::class, []],
            'permanent delete' => [DeleteEmailsTool::class, ['permanent' => true]],
        ];
    }

    #[DataProvider('operations')]
    public function test_only_requested_uids_are_affected(string $tool, array $arguments): void
    {
        $port = $this->dovecotPort();

        $profile = getenv('IMAP_TEST_PROFILE') ?: 'move';
        $expectedCapabilities = match ($profile) {
            'move' => ['MOVE', 'UIDPLUS'],
            'uidplus' => ['UIDPLUS'],
            'rev2' => ['IMAP4REV2'],
            'unsupported' => [],
        };

        $user = User::factory()->create();
        $suffix = bin2hex(random_bytes(6));
        $sourcePath = 'Source '.$suffix;
        $targetPath = 'Hedef klasör '.$suffix;
        $permanent = $arguments['permanent'] ?? false;
        $account = $user->mailAccounts()->create([
            'label' => 'dovecot', 'host' => 'localhost', 'port' => $port, 'encryption' => 'ssl',
            'validate_cert' => true,
            'username' => 'imap-scope-'.$suffix, 'password' => 'imap-scope-test',
            'is_default' => true, 'allow_write' => true, 'trash_folder' => $permanent ? $sourcePath : $targetPath,
        ]);
        $imap = app(ImapService::class);
        $client = $imap->connect($account);

        try {
            $capabilities = array_map('strtoupper', $client->getConnection()->getCapabilities()->validatedData());
            $this->assertSame($expectedCapabilities, array_values(array_intersect(['MOVE', 'UIDPLUS', 'IMAP4REV2'], $capabilities)));

            $source = $client->createFolder($sourcePath, expunge: false);
            $target = $client->createFolder($targetPath, expunge: false);
            foreach (['Selected first', 'Already deleted', 'Selected second', 'Untouched'] as $subject) {
                $source->appendMessage(
                    "From: sender@example.test\r\nTo: recipient@example.test\r\nSubject: {$subject}\r\n\r\nTest body\r\n",
                    $subject === 'Already deleted' ? ['\Deleted'] : null,
                );
            }
            [$first, $deleted, $third, $untouched] = $this->searchUids($client, $source, 'ALL');
            $this->assertSame([$deleted], $this->searchUids($client, $source, 'DELETED'));

            if ($tool === MoveEmailsTool::class) {
                $arguments['to'] = $targetPath;
            }
            $response = MailServer::actingAs($user)->tool($tool, $arguments + [
                'folder' => $sourcePath, 'uids' => [$first, $third],
            ]);

            if ($profile === 'unsupported') {
                $response->assertHasErrors()->assertSee('UID EXPUNGE');
                $this->assertSame([$first, $deleted, $third, $untouched], $this->searchUids($client, $source, 'ALL'));
            } else {
                $response->assertOk();
                $this->assertSame([$deleted, $untouched], $this->searchUids($client, $source, 'ALL'));
            }
            $this->assertSame([$deleted], $this->searchUids($client, $source, 'DELETED'));

            $subjects = array_column($imap->search($client, ['folder' => $targetPath]), 'subject');
            $this->assertSame($permanent || $profile === 'unsupported' ? [] : ['Selected second', 'Selected first'], $subjects);
        } finally {
            $client->disconnect();
        }
    }

    public function test_local_server_requires_an_allowlisted_endpoint_and_validates_its_certificate(): void
    {
        $port = $this->dovecotPort();
        $account = new MailAccount([
            'host' => 'localhost', 'port' => $port, 'encryption' => 'ssl', 'validate_cert' => true,
            'username' => 'imap-policy-test', 'password' => 'imap-scope-test',
        ]);
        $imap = app(ImapService::class);
        $allowedEndpoints = config('imap-connections.allowed_endpoints');
        $this->assertContains("localhost:{$port}", $allowedEndpoints);
        config(['imap-connections.allowed_endpoints' => []]);

        try {
            $imap->connect($account)->disconnect();
            $this->fail('The local IMAP server must be blocked by default.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('erişim engellendi', $e->getMessage());
        } finally {
            config(['imap-connections.allowed_endpoints' => $allowedEndpoints]);
        }

        $client = $imap->connect($account);
        try {
            $this->assertContains('INBOX', array_column($imap->folders($client), 'path'));
        } finally {
            $client->disconnect();
        }
    }

    private function dovecotPort(): int
    {
        $port = getenv('IMAP_TEST_PORT');
        if ($port === false) {
            $this->markTestSkipped('Run scripts/test-imap-uids.sh to start a disposable Dovecot instance.');
        }

        return (int) $port;
    }

    /** @return int[] */
    private function searchUids(Client $client, Folder $folder, string $criteria): array
    {
        $client->openFolder($folder->path, force_select: true);

        return array_map('intval', $client->getConnection()->search([$criteria])->validatedData());
    }
}
