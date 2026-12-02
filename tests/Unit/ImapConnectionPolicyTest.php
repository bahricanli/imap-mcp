<?php

namespace Tests\Unit;

use App\Services\ImapConnectionPolicy;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ImapConnectionPolicyTest extends TestCase
{
    public static function restrictedAddresses(): array
    {
        return array_map(fn ($ip) => [$ip], [
            '127.0.0.1', '10.0.0.15', '172.16.0.15', '192.168.0.15', '100.64.0.15',
            '169.254.169.254', '224.0.0.1', '::1', 'fd00::15', 'fe80::1',
            '::ffff:127.0.0.1', '64:ff9b::7f00:1', 'ff02::1',
        ]);
    }

    #[DataProvider('restrictedAddresses')]
    public function test_private_and_special_purpose_addresses_are_blocked(string $ip): void
    {
        config(['imap-connections.allowed_endpoints' => []]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('erişim engellendi');
        (new ImapConnectionPolicy)->resolve($ip, 993);
    }

    public function test_hostname_with_mixed_public_and_private_results_is_blocked(): void
    {
        config(['imap-connections.allowed_endpoints' => []]);
        $policy = Mockery::mock(ImapConnectionPolicy::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $policy->shouldReceive('lookup')->once()->with('mail.example.com')
            ->andReturn(['8.8.8.8', 'fd00::15']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('erişim engellendi');
        $policy->resolve('mail.example.com', 993);
    }

    public function test_allowlist_matches_the_exact_normalized_host_and_port(): void
    {
        config(['imap-connections.allowed_endpoints' => ['MAIL.Intranet.Example.:993', '[fd00:0::15]:143']]);
        $policy = Mockery::mock(ImapConnectionPolicy::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $policy->shouldReceive('lookup')->twice()->with('mail.intranet.example')->andReturn(['10.0.0.15']);

        $this->assertSame(['peer' => 'mail.intranet.example', 'addresses' => ['10.0.0.15']],
            $policy->resolve('mail.intranet.example', 993));
        $this->assertSame(['peer' => 'fd00::15', 'addresses' => ['fd00::15']], $policy->resolve('[fd00::15]', 143));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('erişim engellendi');
        $policy->resolve('mail.intranet.example', 143);
    }

    public function test_public_dns_results_are_returned_as_numeric_addresses(): void
    {
        $policy = Mockery::mock(ImapConnectionPolicy::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $policy->shouldReceive('lookup')->once()->with('mail.example.com')->andReturn(['8.8.8.8', '2606:4700::1111']);

        $this->assertSame(['peer' => 'mail.example.com', 'addresses' => ['8.8.8.8', '2606:4700::1111']],
            $policy->resolve('Mail.Example.Com.', 993));
    }
}
