<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Unit\Record;

use Flowd\Typo3Phixture\Record\LiveRecord;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Domain\RecordInterface;

final class LiveRecordTest extends TestCase
{
    #[Test]
    public function everyCallReadsTheRecordAgain(): void
    {
        $titles = ['Before', 'After'];
        $record = new LiveRecord(function () use (&$titles): RecordInterface {
            $title = array_shift($titles);
            $stored = self::createStub(RecordInterface::class);
            $stored->method('get')->willReturn($title);

            return $stored;
        });

        self::assertSame('Before', $record->get('title'));
        self::assertSame('After', $record->get('title'));
    }

    #[Test]
    public function snapshotIsTheRecordAsItIsStoredNow(): void
    {
        $stored = self::createStub(RecordInterface::class);
        $record = new LiveRecord(static fn(): RecordInterface => $stored);

        self::assertSame($stored, $record->snapshot());
    }

    #[Test]
    public function passesWhatTheStoredRecordAnswers(): void
    {
        $stored = self::createStub(RecordInterface::class);
        $stored->method('getUid')->willReturn(7);
        $stored->method('getPid')->willReturn(3);
        $stored->method('getFullType')->willReturn('tt_content.text');
        $stored->method('getRecordType')->willReturn('text');
        $stored->method('getMainType')->willReturn('tt_content');
        $stored->method('toArray')->willReturn(['uid' => 7]);
        $stored->method('has')->willReturn(true);
        $record = new LiveRecord(static fn(): RecordInterface => $stored);

        self::assertSame(7, $record->getUid());
        self::assertSame(3, $record->getPid());
        self::assertSame('tt_content.text', $record->getFullType());
        self::assertSame('text', $record->getRecordType());
        self::assertSame('tt_content', $record->getMainType());
        self::assertSame(['uid' => 7], $record->toArray());
        self::assertTrue($record->has('header'));
    }
}
