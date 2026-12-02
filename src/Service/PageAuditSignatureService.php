<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIsolationModes,
    PageAuditSignature
};
use Symfony\Component\DependencyInjection\Attribute\Autowire;

readonly class PageAuditSignatureService
{
    private const string SEPARATOR = '.';

    private const int LIFETIME_SECONDS = 900;

    public function __construct(
        #[Autowire('%kernel.secret%')]
        private string $secret
    ) {}

    public function createRequestId(): string
    {
        $bytes = random_bytes(12);

        return bin2hex($bytes);
    }

    /**
     */
    public function sign(
        string $requestId,
        ?string $databaseReference = null,
        ?string $username = null,
        PageAuditIsolationModes $isolation = new PageAuditIsolationModes
    ): string {
        $expiresAt = time() + self::LIFETIME_SECONDS;
        $encodedDatabase = $databaseReference === null ? '' : $this->encode($databaseReference);
        $encodedUsername = $username === null ? '' : $this->encode($username);
        $isolationJson = $isolation->isEmpty() ? '' : (string) json_encode($isolation->values);
        $encodedIsolation = $isolationJson === '' ? '' : $this->encode($isolationJson);
        $payload = implode(self::SEPARATOR, [$requestId, (string) $expiresAt, $encodedDatabase, $encodedUsername, $encodedIsolation]);
        $signature = hash_hmac('sha256', $payload, $this->secret);

        return $payload . self::SEPARATOR . $signature;
    }

    public function verify(string $headerValue): ?PageAuditSignature
    {
        $parts = explode(self::SEPARATOR, $headerValue);
        if (count($parts) !== 6) {
            return null;
        }

        [$requestId, $expiresAt, $encodedDatabase, $encodedUsername, $encodedIsolation, $signature] = $parts;
        $isRequestIdValid = preg_match('~^[a-f0-9]{24}$~', $requestId) === 1;
        $isExpired = !ctype_digit($expiresAt) || (int) $expiresAt < time();

        if (!$isRequestIdValid || $isExpired) {
            return null;
        }

        $payload = implode(self::SEPARATOR, [$requestId, $expiresAt, $encodedDatabase, $encodedUsername, $encodedIsolation]);
        $expected = hash_hmac('sha256', $payload, $this->secret);
        $isValid = hash_equals($expected, $signature);
        if (!$isValid) {
            return null;
        }

        return new PageAuditSignature(
            requestId: $requestId,
            databaseReference: $encodedDatabase === '' ? null : $this->decode($encodedDatabase),
            username: $encodedUsername === '' ? null : $this->decode($encodedUsername),
            isolation: $this->decodeIsolation($encodedIsolation)
        );
    }

    private function decodeIsolation(string $value): PageAuditIsolationModes
    {
        $isolation = new PageAuditIsolationModes;
        $json = $value === '' ? null : $this->decode($value);
        $data = $json === null ? null : json_decode($json, true);
        if (!is_array($data)) {
            return $isolation;
        }

        foreach ($data as $key => $mode) {
            if (is_string($mode)) {
                $isolation = $isolation->with((string) $key, $mode);
            }
        }

        return $isolation;
    }

    private function encode(string $value): string
    {
        $encoded = base64_encode($value);
        $urlSafe = strtr($encoded, '+/', '-_');

        return mb_rtrim($urlSafe, '=');
    }

    private function decode(string $value): ?string
    {
        $standard = strtr($value, '-_', '+/');
        $decoded = base64_decode($standard, true);

        return $decoded === false || $decoded === '' ? null : $decoded;
    }
}
