<?php

declare(strict_types=1);

namespace Stayio\Core\Exceptions;

final class ValidationException extends HttpException
{
    /**
     * @param array<string, string> $errors Field name => message.
     */
    public function __construct(private readonly array $errors)
    {
        parent::__construct('The submitted data is invalid', 422);
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
