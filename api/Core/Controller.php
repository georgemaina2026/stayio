<?php

declare(strict_types=1);

namespace Stayio\Core;

use Stayio\Core\Exceptions\ValidationException;

/**
 * Base controller: response shortcuts and a small validator.
 */
abstract class Controller
{
    protected function ok(string $message, array $extra = []): Response
    {
        return Response::success($message, $extra);
    }

    protected function collection(array $rows, ?int $total = null): Response
    {
        return Response::data($rows, $total);
    }

    protected function item(?array $row): Response
    {
        return Response::item($row);
    }

    /**
     * Validate request input against a minimal rule set.
     *
     * Supported rules: required, int, numeric, string, in:A,B,C
     *
     * @param array<string, string> $rules Field => pipe-separated rules.
     * @return array<string, mixed> Only the validated fields.
     */
    protected function validate(Request $request, array $rules): array
    {
        $data   = $request->all();
        $errors = [];
        $clean  = [];

        foreach ($rules as $field => $ruleString) {
            $value = $data[$field] ?? null;
            $rest  = explode('|', $ruleString);

            if (in_array('required', $rest, true) && ($value === null || $value === '')) {
                $errors[$field] = 'This field is required';
                continue;
            }

            if ($value === null || $value === '') {
                continue;
            }

            foreach ($rest as $rule) {
                if ($rule === 'int') {
                    if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                        $errors[$field] = 'Must be a whole number';
                        continue 2;
                    }
                    $value = (int) $value;
                } elseif ($rule === 'numeric') {
                    if (!is_numeric($value)) {
                        $errors[$field] = 'Must be a number';
                        continue 2;
                    }
                    $value = (float) $value;
                } elseif ($rule === 'string') {
                    $value = (string) $value;
                } elseif (str_starts_with($rule, 'in:')) {
                    $allowed = explode(',', substr($rule, 3));

                    if (!in_array((string) $value, $allowed, true)) {
                        $errors[$field] = 'Must be one of: ' . implode(', ', $allowed);
                        continue 2;
                    }
                }
            }

            $clean[$field] = $value;
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $clean;
    }

    /**
     * Route parameter as a positive integer, or a 404.
     */
    protected function id(Request $request, string $key = 'id'): int
    {
        $value = filter_var($request->route($key), FILTER_VALIDATE_INT);

        if ($value === false || $value < 1) {
            throw new ValidationException([$key => 'Must be a positive integer']);
        }

        return $value;
    }

    /**
     * Who is performing the action. Audit rows record a name, not a user id.
     *
     * TODO: replace with the session user once Http/Middleware/Authenticate is
     * wired — the KDS terminals currently identify themselves by header.
     */
    protected function actor(Request $request): string
    {
        return (string) $request->header('x-stayio-user', 'System');
    }
}
