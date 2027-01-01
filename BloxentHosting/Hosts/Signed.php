<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Illuminate\Http\Client\Response;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** The language of S3: requests signed with version 4 of the signature of Amazon. */
trait Signed
{
    /** @param array<string, string|int> $query */
    protected function s3(string $at, string $key, string $secret, string $region, string $how, string $path, array $query = [], string $body = '', array $more = []): Response
    {
        $host = parse_url($at, PHP_URL_HOST).(($port = parse_url($at, PHP_URL_PORT)) && $port !== (str_starts_with($at, 'https') ? 443 : 80) ? ":$port" : '');
        $now = gmdate('Ymd\THis\Z');
        $day = substr($now, 0, 8);
        $path = '/'.implode('/', array_map(rawurlencode(...), array_map(rawurldecode(...), explode('/', ltrim($path, '/')))));
        ksort($query);
        $ask = implode('&', array_map(fn (string $k, mixed $v): string => rawurlencode($k).'='.rawurlencode((string) $v), array_keys($query), $query));
        $sum = hash('sha256', $body);
        $head = ['host' => $host, 'x-amz-content-sha256' => $sum, 'x-amz-date' => $now] + $more;
        ksort($head);
        $names = implode(';', array_keys($head));
        $text = implode("\n", [$how, $path, $ask, ...array_map(fn (string $k, string $v): string => "$k:$v", array_keys($head), $head), '', $names, $sum]);
        $scope = "$day/$region/s3/aws4_request";
        $sign = 'AWS4'.$secret;
        foreach ([$day, $region, 's3', 'aws4_request'] as $part) {
            $sign = hash_hmac('sha256', $part, $sign, true);
        }
        $sign = hash_hmac('sha256', "AWS4-HMAC-SHA256\n$now\n$scope\n".hash('sha256', $text), $sign);
        unset($head['host']);

        return $this->send(fn ($w) => $w->withHeaders($head + ['Authorization' => "AWS4-HMAC-SHA256 Credential=$key/$scope, SignedHeaders=$names, Signature=$sign"])->withBody($body, $more['content-type'] ?? 'application/octet-stream')->send($how, rtrim($at, '/').$path.($ask !== '' ? "?$ask" : '')));
    }

    /** Deletes what is in a bucket, as much as fits into 40 seconds. True when it is empty. */
    protected function drain(string $at, string $key, string $secret, string $region, string $bucket, bool $versions): bool
    {
        $stop = microtime(true) + 40;
        do {
            $said = $this->s3($at, $key, $secret, $region, 'GET', $bucket, $versions ? ['versions' => '', 'max-keys' => 500] : ['list-type' => 2, 'max-keys' => 500]);
            if ($said->status() === 404) {
                return true;
            }
            $xml = $said->ok() ? @simplexml_load_string((string) preg_replace('/ xmlns="[^"]*"/', '', $said->body()), options: LIBXML_NONET) : false;
            if ($xml === false) {
                throw $this->no($said);
            }
            $all = [];
            foreach ($versions ? [...$xml->xpath('Version'), ...$xml->xpath('DeleteMarker')] : $xml->xpath('Contents') as $one) {
                $all[] = '<Object><Key>'.htmlspecialchars((string) $one->Key, ENT_XML1 | ENT_QUOTES).'</Key>'.($versions && (string) $one->VersionId !== '' ? '<VersionId>'.htmlspecialchars((string) $one->VersionId, ENT_XML1).'</VersionId>' : '').'</Object>';
            }
            if (! $all) {
                return true;
            }
            $body = '<?xml version="1.0" encoding="UTF-8"?><Delete><Quiet>true</Quiet>'.implode('', $all).'</Delete>';
            $said = $this->s3($at, $key, $secret, $region, 'POST', $bucket, ['delete' => ''], $body, ['content-md5' => base64_encode(md5($body, true)), 'content-type' => 'application/xml']);
            if (! $said->ok() || str_contains($said->body(), '<Error>')) {
                throw $this->no($said);
            }
        } while (microtime(true) < $stop);

        return false;
    }

    /** Names of buckets are the same for all customers of a server, so each begins with the name of the account. */
    protected static function bucket(string $login, string $is): string
    {
        $is = strtolower(trim($is));

        return preg_match('/^[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])?$/', $is) ? "$login-$is" : throw new Refused('This name does not work for a bucket.', 'name_wrong');
    }

    /** How large may the next bucket be? @param list<array{of?: ?int}> $has */
    protected static function share(int $all, array $has, string $want): int
    {
        $left = $all - array_sum(array_map(fn (array $one): int => (int) ($one['of'] ?? 0), $has));
        $gb = (float) str_replace(',', '.', $want);
        $size = $gb > 0 ? (int) round($gb * 1073741824) : $left;

        return $size > 0 && $size <= $left ? $size : throw new Refused('There is not that much storage left.', 'full');
    }
}
