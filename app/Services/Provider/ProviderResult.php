<?php
declare(strict_types=1);

namespace App\Services\Provider;

final class ProviderResult
{
    public function __construct(
        public bool $success,
        public string $status,
        public ?string $providerReference = null,
        public string $message = '',
        public ?string $rawStatus = null,
        public array $data = [],
        public ?int $httpStatus = null,
    ) {}

    public static function failure(string $message, string $status = 'failed', ?int $http = null, ?string $providerReference = null): self
    {
        return new self(false, $status, $providerReference, $message, null, [], $http);
    }

    public static function unknown(string $message, ?int $http = null, ?string $providerReference = null): self
    {
        return new self(false, 'unknown', $providerReference, $message, null, [], $http);
    }

    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'status' => $this->status,
            'provider_reference' => $this->providerReference,
            'message' => $this->message,
            'raw_status' => $this->rawStatus,
            'data' => $this->data,
            'http_status' => $this->httpStatus,
        ];
    }
}
