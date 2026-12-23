<?php
declare(strict_types=1);

namespace Iam;

final class OAuthException extends \RuntimeException
{
    public function __construct(
        public readonly string $oauthError,
        string $description,
        public readonly int $httpStatus = 400
    ) {
        parent::__construct($description);
    }
}
