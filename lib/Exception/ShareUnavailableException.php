<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Exception;

/**
 * A film link that cannot be used. Raised for every reason alike (unknown,
 * revoked, expired, used up, film gone) so the public side cannot tell them apart.
 */
class ShareUnavailableException extends \RuntimeException {
}
