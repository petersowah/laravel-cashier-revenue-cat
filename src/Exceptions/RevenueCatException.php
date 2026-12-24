<?php

namespace PeterSowah\LaravelCashierRevenueCat\Exceptions;

use Exception;
use Illuminate\Http\Client\Response;
use Throwable;

class RevenueCatException extends Exception
{
    protected ?int $statusCode = null;

    protected ?string $errorType = null;

    protected ?string $param = null;

    protected bool $retryable = false;

    protected ?string $docUrl = null;

    protected ?int $backoffMs = null;

    protected array $body = [];

    public static function fromResponse(Response $response, ?Throwable $previous = null): self
    {
        $body = $response->json();
        $body = is_array($body) ? $body : [];

        $message = $body['message'] ?? ($response->body() !== '' ? $response->body() : $response->reason());

        $exception = new self($message, $response->status(), $previous ?? $response->toException());
        $exception->statusCode = $response->status();
        $exception->errorType = $body['type'] ?? null;
        $exception->param = $body['param'] ?? null;
        $exception->retryable = (bool) ($body['retryable'] ?? false);
        $exception->docUrl = $body['doc_url'] ?? null;
        $exception->backoffMs = isset($body['backoff_ms']) ? (int) $body['backoff_ms'] : null;
        $exception->body = $body;

        return $exception;
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    public function getErrorType(): ?string
    {
        return $this->errorType;
    }

    public function getParam(): ?string
    {
        return $this->param;
    }

    public function isRetryable(): bool
    {
        return $this->retryable;
    }

    public function getDocUrl(): ?string
    {
        return $this->docUrl;
    }

    public function getBackoffMs(): ?int
    {
        return $this->backoffMs;
    }

    public function getBody(): array
    {
        return $this->body;
    }

    public function isNotFound(): bool
    {
        return $this->statusCode === 404;
    }

    public function isRateLimited(): bool
    {
        return $this->statusCode === 429;
    }
}
