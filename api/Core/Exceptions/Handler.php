<?php

declare(strict_types=1);

namespace Stayio\Core\Exceptions;

use Stayio\Core\DB;
use Stayio\Core\Response;
use Throwable;

/**
 * Turns any throwable into a JSON response.
 */
final class Handler
{
    public static function render(Throwable $e): Response
    {
        // A half-applied transaction must never outlive the request.
        DB::rollBack();

        self::log($e);

        if ($e instanceof ValidationException) {
            return Response::error($e->getMessage(), 422, ['errors' => $e->getErrors()]);
        }

        if ($e instanceof TooManyRequestsException) {
            // Before the generic HttpException branch: this is one, and would
            // otherwise be answered without its header.
            return Response::error($e->getMessage(), $e->getStatus(), $e->getExtra())
                ->withHeader('Retry-After', (string) $e->getRetryAfter());
        }

        if ($e instanceof HttpException) {
            return Response::error($e->getMessage(), $e->getStatus(), $e->getExtra());
        }

        // Internal failures leak schema and paths — only surface them in debug.
        if (config('app.debug')) {
            return Response::error($e->getMessage(), 500, [
                'exception' => $e::class,
                'file'      => $e->getFile() . ':' . $e->getLine(),
                'trace'     => explode("\n", $e->getTraceAsString()),
            ]);
        }

        return Response::error('Internal server error', 500);
    }

    private static function log(Throwable $e): void
    {
        error_log(sprintf(
            '[stayio] %s: %s in %s:%d',
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));
    }
}
