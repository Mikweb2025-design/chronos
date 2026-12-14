<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Exception;

/**
 * The current user is not allowed to perform this capsule action.
 */
class ForbiddenException extends \RuntimeException {
}
