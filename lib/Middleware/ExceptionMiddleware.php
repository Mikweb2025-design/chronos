<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Middleware;

use OCA\Chronos\Exception\CapsuleNotFoundException;
use OCA\Chronos\Exception\ForbiddenException;
use OCA\Chronos\Exception\SealedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\AppFramework\OCSController;

/**
 * Turns Chronos domain exceptions into proper HTTP status codes instead of 500.
 * Messages are static strings from the services and never contain capsule content.
 */
class ExceptionMiddleware extends Middleware {
	public function afterException($controller, $methodName, \Exception $exception): Response {
		if (!str_starts_with($controller::class, 'OCA\\Chronos\\')) {
			throw $exception;
		}
		$status = match (true) {
			$exception instanceof CapsuleNotFoundException => Http::STATUS_NOT_FOUND,
			$exception instanceof ForbiddenException, $exception instanceof SealedException => Http::STATUS_FORBIDDEN,
			$exception instanceof \InvalidArgumentException => Http::STATUS_BAD_REQUEST,
			default => null,
		};
		if ($status === null) {
			throw $exception;
		}
		if ($controller instanceof OCSController) {
			// OCS empties `data` on error responses; an OCSException keeps the
			// message in ocs.meta.message, where the frontend reads it.
			throw match ($status) {
				Http::STATUS_NOT_FOUND => new OCSNotFoundException($exception->getMessage(), $exception),
				Http::STATUS_FORBIDDEN => new OCSForbiddenException($exception->getMessage(), $exception),
				default => new OCSBadRequestException($exception->getMessage(), $exception),
			};
		}
		return new JSONResponse(['error' => $exception->getMessage()], $status);
	}
}
