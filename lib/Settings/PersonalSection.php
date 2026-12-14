<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Settings;

use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Settings\IIconSection;

class PersonalSection implements IIconSection {
	public function __construct(
		private IL10N $l10n,
		private IURLGenerator $urlGenerator,
	) {
	}

	public function getID(): string {
		return 'chronos';
	}

	public function getName(): string {
		return $this->l10n->t('Chronos');
	}

	public function getPriority(): int {
		return 60;
	}

	public function getIcon(): string {
		return $this->urlGenerator->imagePath('chronos', 'app.svg');
	}
}
