<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FullTextSearch\Tests\Service;

use OCA\FullTextSearch\Model\SearchRequest;
use OCA\FullTextSearch\Service\PlatformService;
use OCA\FullTextSearch\Service\ProviderService;
use OCA\FullTextSearch\Service\SearchService;
use OCP\FullTextSearch\IFullTextSearchPlatform;
use OCP\FullTextSearch\IFullTextSearchProvider;
use OCP\FullTextSearch\Model\IDocumentAccess;
use OCP\FullTextSearch\Model\ISearchRequest;
use OCP\FullTextSearch\Model\ISearchResult;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

class SearchServiceTest extends TestCase {
	public function testProviderRequestsAreIsolated(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');
		$service = new SearchService(
			$this->createMock(IUserManager::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(ProviderService::class),
			$this->createMock(PlatformService::class),
			$logger,
		);
		$request = new SearchRequest();
		$request->setSearch('report')->addMetaTag('shared')->addPart('body');
		$files = $this->createMock(IFullTextSearchProvider::class);
		$files->expects(self::once())->method('improveSearchRequest')->willReturnCallback(function (ISearchRequest $providerRequest): void {
			$providerRequest->addMetaTag('files_local')->addWildcardField('title')->addPart('comments');
		});
		$mail = $this->createMock(IFullTextSearchProvider::class);
		$mail->expects(self::once())->method('improveSearchRequest')->willReturnCallback(function (ISearchRequest $providerRequest): void {
			self::assertSame(['shared'], $providerRequest->getMetaTags());
			self::assertSame([], $providerRequest->getWildcardFields());
			self::assertSame(['body'], $providerRequest->getParts());
			$providerRequest->addMetaTag('mail');
		});
		$files->expects(self::once())->method('improveSearchResult');
		$mail->expects(self::once())->method('improveSearchResult');
		$access = $this->createMock(IDocumentAccess::class);
		$seenRequests = [];
		$platform = $this->createMock(IFullTextSearchPlatform::class);
		$platform->expects(self::exactly(2))->method('searchRequest')->with(
			self::callback(function (ISearchResult $result) use (&$seenRequests): bool {
				$seenRequests[] = $result->getRequest();
				return true;
			}),
			$access,
		);

		$results = (new ReflectionMethod(SearchService::class, 'searchFromProviders'))->invoke(
			$service, $platform, [$files, $mail], $access, $request,
		);

		self::assertCount(2, $results);
		self::assertSame($seenRequests[0], $results[0]->getRequest());
		self::assertSame($seenRequests[1], $results[1]->getRequest());
		self::assertNotSame($request, $seenRequests[0]);
		self::assertNotSame($request, $seenRequests[1]);
		self::assertNotSame($seenRequests[0], $seenRequests[1]);
		self::assertSame(['shared', 'files_local'], $seenRequests[0]->getMetaTags());
		self::assertSame(['title'], $seenRequests[0]->getWildcardFields());
		self::assertSame(['body', 'comments'], $seenRequests[0]->getParts());
		self::assertSame(['shared', 'mail'], $seenRequests[1]->getMetaTags());
		self::assertSame(['shared'], $request->getMetaTags());
		self::assertSame([], $request->getWildcardFields());
		self::assertSame(['body'], $request->getParts());
	}
}
