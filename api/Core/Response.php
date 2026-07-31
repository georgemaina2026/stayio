<?php

declare(strict_types=1);

namespace Stayio\Core;

/**
 * A JSON response. Built, then sent once by the front controller.
 */
final class Response
{
    private array $headers = ['Content-Type' => 'application/json; charset=utf-8'];

    private function __construct(
        private readonly mixed $payload,
        private readonly int $status,
    ) {
    }

    /**
     * Envelope the Ext stores expect: { success, data, total }.
     */
    public static function data(array $rows, ?int $total = null, int $status = 200): self
    {
        return new self([
            'success' => true,
            'data'    => $rows,
            'total'   => $total ?? count($rows),
        ], $status);
    }

    /**
     * Single record — `data` stays an object, not a one-element array.
     */
    public static function item(?array $row, int $status = 200): self
    {
        return new self([
            'success' => true,
            'data'    => $row,
        ], $status);
    }

    public static function success(string $message, array $extra = [], int $status = 200): self
    {
        return new self(['success' => true, 'message' => $message] + $extra, $status);
    }

    public static function error(string $message, int $status = 400, array $extra = []): self
    {
        return new self(['success' => false, 'error' => $message] + $extra, $status);
    }

    public static function noContent(): self
    {
        return new self(null, 204);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function send(): void
    {
        if (headers_sent()) {
            return;
        }

        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        if ($this->status !== 204) {
            echo json_encode($this->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
    }
}
