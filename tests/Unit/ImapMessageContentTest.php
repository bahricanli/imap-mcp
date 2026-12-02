<?php

namespace Tests\Unit;

use App\Services\ImapMessageContent;
use Mockery;
use Tests\TestCase;
use Webklex\PHPIMAP\Config;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;
use Webklex\PHPIMAP\Connection\Protocols\Response;
use Webklex\PHPIMAP\Decoder\MessageDecoder;
use Webklex\PHPIMAP\Header;

class ImapMessageContentTest extends TestCase
{
    public function test_without_disposition_metadata_it_checks_the_mime_header_before_fetching_text(): void
    {
        $connection = Mockery::mock(ImapProtocol::class);
        $structure = '(("TEXT" "PLAIN" ("CHARSET" "UTF-8") NIL NIL "7BIT" 6 1 NIL NIL)'
            .'("TEXT" "PLAIN" NIL NIL NIL "7BIT" 5 1) "MIXED" NIL NIL)';
        $connection->shouldReceive('requestAndResponse')->once()->with('UID FETCH', ['42', '(UID BODYSTRUCTURE)'], true)
            ->andReturn(Response::make(1, responses: ["* 1 FETCH (UID 42 BODYSTRUCTURE {$structure})\r\n"]));
        $connection->shouldReceive('fetch')->once()->with(['UID', 'BODY.PEEK[2.MIME]'], [42])
            ->andReturn(Response::empty()->setResult([
                42 => ['BODY[2.MIME]' => "Content-Type: text/plain\r\nContent-Disposition: attachment\r\n\r\n"],
            ]));
        $connection->shouldReceive('fetch')->once()->with(['UID', 'BODY.PEEK[1]'], [42])
            ->andReturn(Response::empty()->setResult([42 => ['BODY[1]' => 'Hello!']]));

        $header = new Header("Content-Type: multipart/mixed; boundary=test\r\n\r\n", Config::make());
        $this->assertSame([
            'body' => 'Hello!',
            'html' => false,
            'attachments' => [['name' => 'part-2', 'mime' => 'text/plain', 'size' => 5]],
        ], (new ImapMessageContent($connection, 42, new MessageDecoder, $header))->read());
    }
}
