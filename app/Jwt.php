<?php
declare(strict_types=1);

namespace Iam;

final class Jwt
{
    public static function encode(array $payload, ?string $kid = null): string
    {
        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT',
            'kid' => $kid ?? OidcKeys::kid(),
        ];
        $segments = [
            OidcKeys::base64url((string) json_encode($header, JSON_UNESCAPED_SLASHES)),
            OidcKeys::base64url((string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
        ];
        $signingInput = implode('.', $segments);
        $signature = OidcKeys::sign($signingInput);
        $segments[] = OidcKeys::base64url($signature);
        return implode('.', $segments);
    }

    public static function atHash(string $accessToken): string
    {
        return OidcKeys::base64url(substr(hash('sha256', $accessToken, true), 0, 16));
    }
}
