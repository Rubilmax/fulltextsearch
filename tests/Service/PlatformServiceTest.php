<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FullTextSearch\Tests\Service;

use OCA\FullTextSearch\Service\PlatformService;
use OCP\App\IAppManager;
use OCP\AppFramework\Services\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;

class PlatformServiceTest extends TestCase {
	public function testPlatformVersionComesFromBackendApp(): void {
		$appId = 'fulltextsearch_meilisearch';
		$platformClass = 'OCA\\FullTextSearch_Meilisearch\\Platform\\MeilisearchPlatform';
		$appManager = $this->createMock(IAppManager::class);
		$appManager->expects(self::once())->method('getAppInfo')->with($appId)->willReturn([
			'version' => '35.0.1',
			'fulltextsearch' => ['platform' => $platformClass],
		]);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getAppValueString')->with('installed_version')->willReturn('35.0.0');
		$service = new PlatformService($appManager, $appConfig, $this->createMock(LoggerInterface::class));

		(new ReflectionMethod(PlatformService::class, 'loadPlatformsFromApp'))->invoke($service, $appId);
		$platforms = (new ReflectionProperty(PlatformService::class, 'platforms'))->getValue($service);

		self::assertCount(1, $platforms);
		self::assertSame($appId, $platforms[0]->getAppId());
		self::assertSame($platformClass, $platforms[0]->getClass());
		self::assertSame('35.0.1', $platforms[0]->getVersion());
	}
}
