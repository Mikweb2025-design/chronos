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
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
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
		$payload = ['error' => $exception->getMessage()];
		return $controller instanceof OCSController
			? new DataResponse($payload, $status)
			: new JSONResponse($payload, $status);
	}
}
