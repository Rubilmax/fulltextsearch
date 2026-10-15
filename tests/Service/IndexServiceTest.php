<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FullTextSearch\Tests\Service;

use Error;
use OCA\FullTextSearch\Exceptions\MissingDocumentException;
use OCA\FullTextSearch\Exceptions\PlatformTemporaryException;
use OCA\FullTextSearch\Model\Index;
use OCA\FullTextSearch\Service\IndexesService;
use OCA\FullTextSearch\Service\IndexService;
use OCA\FullTextSearch\Service\PlatformService;
use OCA\FullTextSearch\Service\ProviderService;
use OCP\FullTextSearch\IFullTextSearchPlatform;
use OCP\FullTextSearch\IFullTextSearchProvider;
use OCP\FullTextSearch\Model\IIndex;
use OCP\FullTextSearch\Model\IIndexDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;
use TypeError;

class IndexServiceTest extends TestCase {
	private IndexService $service;
	private IndexesService&MockObject $indexesService;
	private IFullTextSearchPlatform&MockObject $platform;
	private IFullTextSearchProvider&MockObject $provider;
	private Index $index;

	protected function setUp(): void {
		$this->indexesService = $this->createMock(IndexesService::class);
		$this->platform = $this->createMock(IFullTextSearchPlatform::class);
		$this->provider = $this->createMock(IFullTextSearchProvider::class);
		$this->index = new Index('test.provider', '42');
		$this->index->setStatus(IIndex::INDEX_CONTENT);
		$this->service = new IndexService(
			$this->indexesService,
			$this->createMock(ProviderService::class),
			$this->createMock(PlatformService::class),
		);
	}

	public static function providerFailures(): array {
		return [
			'runtime error' => [new RuntimeException('Temporary provider failure')],
			'type error' => [new TypeError('Invalid provider metadata')],
			'platform unavailable' => [new PlatformTemporaryException('Platform unavailable')],
		];
	}

	#[DataProvider('providerFailures')]
	public function testProviderFailureKeepsDocumentQueued(Throwable $error): void {
		$this->provider->expects(self::once())->method('updateDocument')->with($this->index)->willThrowException($error);
		$this->platform->expects(self::never())->method('deleteIndexes');
		$this->platform->expects(self::never())->method('indexDocument');
		$this->indexesService->expects(self::never())->method('deleteIndex');
		$this->indexesService->expects(self::never())->method('update');
		$this->indexesService->expects(self::never())->method('create');
		$failure = null;

		try {
			$this->service->updateDocument($this->platform, $this->provider, $this->index);
		} catch (Throwable $caught) {
			$failure = $caught;
		}

		if ($error instanceof Error) {
			self::assertInstanceOf(RuntimeException::class, $failure);
			self::assertSame($error, $failure->getPrevious());
		} else {
			self::assertSame($error, $failure);
		}
		self::assertSame(IIndex::INDEX_CONTENT, $this->index->getStatus());
	}

	public function testMissingDocumentIsDeleted(): void {
		$this->provider->expects(self::once())->method('updateDocument')->with($this->index)
			->willThrowException(new MissingDocumentException());
		$this->platform->expects(self::once())->method('deleteIndexes')->with([$this->index]);
		$this->platform->expects(self::never())->method('indexDocument');
		$this->indexesService->expects(self::once())->method('deleteIndex')->with($this->index);

		$this->service->updateDocument($this->platform, $this->provider, $this->index);
	}

	public function testExplicitRemovalSkipsProviderAndDeletesDocument(): void {
		$this->index->setStatus(IIndex::INDEX_REMOVE);
		$this->provider->expects(self::never())->method('updateDocument');
		$this->platform->expects(self::once())->method('deleteIndexes')->with([$this->index]);
		$this->platform->expects(self::never())->method('indexDocument');
		$this->indexesService->expects(self::once())->method('deleteIndex')->with($this->index);

		$this->service->updateDocument($this->platform, $this->provider, $this->index);
	}

	public function testSuccessfulUpdateAttachesIndexAndPersistsResult(): void {
		$document = $this->createMock(IIndexDocument::class);
		$document->method('hasIndex')->willReturn(false);
		$document->expects(self::once())->method('setIndex')->with($this->index)->willReturnSelf();
		$document->method('getIndex')->willReturn($this->index);
		$this->provider->expects(self::once())->method('updateDocument')->with($this->index)->willReturn($document);
		$this->platform->expects(self::never())->method('deleteIndexes');
		$this->platform->expects(self::once())->method('indexDocument')->with($document)->willReturn($this->index);
		$this->indexesService->expects(self::never())->method('deleteIndex');
		$this->indexesService->expects(self::once())->method('getIndex')->with('test.provider', '42', '')->willReturn($this->index);
		$this->indexesService->expects(self::once())->method('update')->with($this->index);

		$this->service->updateDocument($this->platform, $this->provider, $this->index);
	}
}
