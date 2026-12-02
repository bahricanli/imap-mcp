<?php

namespace App\Services;

use RuntimeException;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;

class ImapBodyStructure
{
    public static function fetch(ImapProtocol $connection, int $uid): array
    {
        // Webklex'in ayrıştırıcısı bitişik MIME listelerini ve tırnaklı parametreleri ayıramayabilir.
        $response = $connection->requestAndResponse('UID FETCH', [(string) $uid, '(UID BODYSTRUCTURE)'], true)->validate();
        $wire = implode('', $response->getResponse());
        $offset = 0;

        while (preg_match('/(?:^|\n)\* \d+ FETCH (?=\()/i', $wire, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $offset = $match[0][1] + strlen($match[0][0]);
            $fields = self::readValue($wire, $offset);
            $structure = null;
            $responseUid = null;
            for ($index = 0; $index + 1 < count($fields); $index += 2) {
                match (strtoupper((string) $fields[$index])) {
                    'UID' => $responseUid = (int) $fields[$index + 1],
                    'BODYSTRUCTURE' => $structure = $fields[$index + 1],
                    default => null,
                };
            }

            if ($responseUid === $uid && is_array($structure)) {
                return $structure;
            }
        }

        throw new RuntimeException('IMAP ileti yapısı bulunamadı.');
    }

    private static function readValue(string $wire, int &$offset, int $depth = 0): array|string|null
    {
        if ($depth > 128 || ! preg_match(
            <<<'REGEX'
            ~\G[ \t\r\n]*(?:(?<list>\()|(?<quoted>"(?:[^"\\]|\\.)*")|\{(?<size>\d+)\+?\}\r?\n|(?<atom>[^()"\s]+))~
            REGEX,
            $wire,
            $match,
            PREG_UNMATCHED_AS_NULL,
            $offset,
        )) {
            throw new RuntimeException('IMAP ileti yapısı okunamadı.');
        }
        $offset += strlen($match[0]);

        if ($match['list'] !== null) {
            $items = [];
            while (! preg_match('/\G[ \t]*\)/', $wire, $end, 0, $offset)) {
                $items[] = self::readValue($wire, $offset, $depth + 1);
            }
            $offset += strlen($end[0]);

            return $items;
        }

        if ($match['quoted'] !== null) {
            return preg_replace('/\\\\(.)/s', '$1', substr($match['quoted'], 1, -1));
        }

        if ($match['size'] !== null) {
            $size = (int) $match['size'];
            if ($size > strlen($wire) - $offset) {
                throw new RuntimeException('IMAP ileti yapısı eksik.');
            }
            $literal = substr($wire, $offset, $size);
            $offset += $size;

            return $literal;
        }

        return strcasecmp($match['atom'], 'NIL') === 0 ? null : $match['atom'];
    }
}
