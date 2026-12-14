<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Tests\Unit;

use OCA\Chronos\Service\SettingsService;
use PHPUnit\Framework\TestCase;

class MediaFoldersTest extends TestCase {
	public function testNormalizesSlashesAndDropsDuplicates(): void {
		self::assertSame(
			['/Fotos', '/Photos/Urlaub'],
			SettingsService::normalizeFolders(['Photos/Urlaub/', '//Fotos', '/Fotos', 42, null]),
		);
	}

	public function testNestedFolderIsCoveredByParent(): void {
		self::assertSame(['/Photos'], SettingsService::normalizeFolders(['/Photos/2024', '/Photos', '/Photos/2024/Mai']));
	}

	public function testSimilarPrefixIsNotNested(): void {
		self::assertSame(['/Photos', '/Photos-Archiv'], SettingsService::normalizeFolders(['/Photos-Archiv', '/Photos']));
	}

	public function testTraversalIsRejected(): void {
		self::assertSame(['/ok'], SettingsService::normalizeFolders(['/../etc', '/a/../b', 'ok', '/./x']));
	}

	public function testRootMeansWholeHome(): void {
		self::assertSame([], SettingsService::normalizeFolders(['/Photos', '/']));
	}
}
