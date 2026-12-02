<?php

namespace App\Services;

use RuntimeException;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;
use Webklex\PHPIMAP\Decoder\DecoderInterface;
use Webklex\PHPIMAP\EncodingAliases;
use Webklex\PHPIMAP\Header;
use Webklex\PHPIMAP\IMAP;

class ImapMessageContent
{
    public function __construct(
        private ImapProtocol $connection,
        private int $uid,
        private DecoderInterface $decoder,
        private Header $header,
    ) {}

    public function read(): array
    {
        $bodyParts = ['text/plain' => [], 'text/html' => []];
        $attachments = [];

        foreach ($this->parts(ImapBodyStructure::fetch($this->connection, $this->uid)) as $part) {
            if ($part['body']) {
                $bodyParts[$part['mime']][] = $part;
            } else {
                $attachments[] = [
                    'name' => $part['name'] ?? 'part-'.$part['section'],
                    'mime' => $part['mime'],
                    'size' => $part['size'],
                ];
            }
        }

        foreach ($bodyParts as $mime => $parts) {
            $text = [];
            foreach ($parts as $part) {
                $content = $this->fetchText($part['section'], $part['encoding'], $part['charset']);
                if ($content !== '') {
                    $text[] = $content;
                }
            }
            if ($text !== []) {
                return ['body' => implode("\n", $text), 'html' => $mime === 'text/html', 'attachments' => $attachments];
            }
        }

        return ['body' => '', 'html' => false, 'attachments' => $attachments];
    }

    private function parts(array $structure, string $prefix = ''): iterable
    {
        $children = [];
        foreach ($structure as $field) {
            if (! is_array($field)) {
                break;
            }
            $children[] = $field;
        }

        $multipart = $children !== [];
        if ($multipart) {
            $subtypeIndex = count($children);
            $mime = 'multipart/'.strtolower((string) ($structure[$subtypeIndex] ?? 'mixed'));
            $parameters = $this->parameters($structure[$subtypeIndex + 1] ?? null);
            $dispositionIndex = $subtypeIndex + 2;
        } else {
            $type = strtolower((string) ($structure[0] ?? 'application'));
            $subtype = strtolower((string) ($structure[1] ?? 'octet-stream'));
            $mime = "{$type}/{$subtype}";
            $parameters = $this->parameters($structure[2] ?? null);
            $dispositionIndex = match (true) {
                $type === 'text' => 9,
                $mime === 'message/rfc822', $mime === 'message/global' => 11,
                default => 8,
            };
        }

        [$dispositionType, $filename] = $this->disposition($structure, $dispositionIndex, $prefix);
        $name = $filename ?? $this->parameterName($parameters, 'name');

        if ($multipart && $dispositionType !== 'attachment' && $name === null) {
            foreach ($children as $index => $child) {
                $section = $prefix === '' ? (string) ($index + 1) : $prefix.'.'.($index + 1);
                yield from $this->parts($child, $section);
            }

            return;
        }

        yield [
            'section' => $prefix === '' ? '1' : $prefix,
            'body' => in_array($mime, ['text/plain', 'text/html'], true)
                && $name === null && $dispositionType !== 'attachment'
                && ! ($dispositionType === 'inline' && isset($structure[3])),
            'mime' => $mime,
            'name' => $name,
            'size' => ! $multipart && is_numeric($structure[6] ?? null) ? (int) $structure[6] : null,
            'encoding' => $multipart ? '' : strtolower((string) ($structure[5] ?? '')),
            'charset' => $parameters['charset'] ?? 'UTF-8',
        ];
    }

    private function disposition(array $structure, int $index, string $section): array
    {
        if (array_key_exists($index, $structure)) {
            $disposition = $structure[$index];

            return [
                strtolower((string) ($disposition[0] ?? '')),
                $this->parameterName($this->parameters($disposition[1] ?? null), 'filename'),
            ];
        }

        // BODYSTRUCTURE uzantısı atlanmışsa gövdeye geçmeden önce MIME başlığını kontrol et.
        $header = $section === '' ? $this->header : new Header($this->fetchSection($section.'.MIME'), $this->header->getConfig());
        $type = trim(explode(';', (string) $header->get('content_disposition')->first(), 2)[0]);
        $filename = $header->get('filename')->first();

        return [strtolower($type), is_string($filename) ? $this->parameterName(['filename' => $filename], 'filename') : null];
    }

    private function parameters(mixed $values): array
    {
        $parameters = [];
        if (is_array($values)) {
            for ($index = 0; $index + 1 < count($values); $index += 2) {
                if (is_string($values[$index]) && is_string($values[$index + 1])) {
                    $parameters[strtolower($values[$index])] = $values[$index + 1];
                }
            }
        }

        return $parameters;
    }

    private function parameterName(array $parameters, string $key): ?string
    {
        $value = $parameters[$key.'*'] ?? $parameters[$key] ?? null;
        $charset = null;
        $segments = [];
        for ($index = 0; isset($parameters[$key.'*'.$index]) || isset($parameters[$key.'*'.$index.'*']); $index++) {
            $encoded = $parameters[$key.'*'.$index.'*'] ?? null;
            $segments[] = $encoded === null
                ? $parameters[$key.'*'.$index]
                : $this->decodeParameter($encoded, $charset);
        }
        if ($segments !== []) {
            $value = implode('', $segments);
        } elseif ($value !== null && (isset($parameters[$key.'*']) || $this->hasExtendedEncoding($value))) {
            $value = $this->decodeParameter($value, $charset);
        }

        return $value === null ? null : $this->toUtf8($value, $charset ?? 'UTF-8');
    }

    private function hasExtendedEncoding(string $value): bool
    {
        return preg_match("/^([^']+)'[^']*'/", $value, $match) && EncodingAliases::has($match[1]);
    }

    private function decodeParameter(string $value, ?string &$charset): string
    {
        if ($charset === null && preg_match("/^([^']*)'[^']*'(.*)$/s", $value, $match)) {
            $charset = $match[1];
            $value = $match[2];
        }

        return rawurldecode($value);
    }

    private function fetchText(string $section, string $encoding, string $charset): string
    {
        $content = $this->fetchSection($section);
        $decoded = match ($encoding) {
            'base64' => $this->decoder->decode($content, IMAP::MESSAGE_ENC_BASE64),
            'quoted-printable' => $this->decoder->decode($content, IMAP::MESSAGE_ENC_QUOTED_PRINTABLE),
            default => $content,
        };

        return $this->toUtf8((string) $decoded, $charset);
    }

    private function fetchSection(string $section): string
    {
        $data = $this->connection->fetch(['UID', "BODY.PEEK[{$section}]"], [$this->uid])->validatedData();
        $content = array_change_key_case($data[$this->uid] ?? [], CASE_UPPER)["BODY[{$section}]"] ?? null;
        if (! is_string($content)) {
            throw new RuntimeException('IMAP ileti bölümü bulunamadı.');
        }

        return $content;
    }

    private function toUtf8(string $value, string $charset): string
    {
        $converted = $this->decoder->convertEncoding($value, EncodingAliases::get($charset, 'UTF-8'));

        return mb_scrub(is_string($converted) ? $converted : $value, 'UTF-8');
    }
}
