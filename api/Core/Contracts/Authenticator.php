<?php

declare(strict_types=1);

namespace Stayio\Core\Contracts;

use Stayio\Core\Request;

/**
 * Identifies the caller behind a request and enforces a permission.
 *
 * Exists so Core\Router can require authentication without depending on how it
 * is performed — JWT today, and the KDS terminals may well want a device
 * credential later.
 */
interface Authenticator
{
    /**
     * @param string|null $permission Required permission, or null to require
     *        only that the caller is authenticated.
     * @return Request The request with the resolved user attached.
     * @throws \Stayio\Core\Exceptions\HttpException 401 unauthenticated, 403
     *         authenticated but not permitted.
     */
    public function authenticate(Request $request, ?string $permission = null): Request;
}
