<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Record;

use TYPO3\CMS\Core\Domain\RawRecord;
use TYPO3\CMS\Core\Domain\Record\ComputedProperties;
use TYPO3\CMS\Core\Domain\RecordInterface;

/**
 * The stored record of a factory as a record object of TYPO3 that stays current: every call stores the
 * changes the factory got since and reads the record again, so the object shows a change of the record or
 * an update() of a related one that came after it was handed out.
 *
 * What a call returns is as it was at that moment: a collection of related records does not change later.
 */
final readonly class LiveRecord implements RecordInterface
{
    /**
     * @param \Closure(): RecordInterface $read reads the stored record
     */
    public function __construct(private \Closure $read) {}

    /**
     * The record of TYPO3 as it is stored now, for code that needs more than RecordInterface has. It does
     * not change afterwards.
     */
    public function snapshot(): RecordInterface
    {
        return ($this->read)();
    }

    #[\Override]
    public function getUid(): int
    {
        return $this->snapshot()->getUid();
    }

    #[\Override]
    public function getPid(): int
    {
        return $this->snapshot()->getPid();
    }

    #[\Override]
    public function getFullType(): string
    {
        return $this->snapshot()->getFullType();
    }

    #[\Override]
    public function getRecordType(): ?string
    {
        return $this->snapshot()->getRecordType();
    }

    #[\Override]
    public function getMainType(): string
    {
        return $this->snapshot()->getMainType();
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function toArray(): array
    {
        return $this->snapshot()->toArray();
    }

    #[\Override]
    public function getRawRecord(): ?RawRecord
    {
        return $this->snapshot()->getRawRecord();
    }

    #[\Override]
    public function getComputedProperties(): ComputedProperties
    {
        return $this->snapshot()->getComputedProperties();
    }

    #[\Override]
    public function get(string $id): mixed
    {
        return $this->snapshot()->get($id);
    }

    #[\Override]
    public function has(string $id): bool
    {
        return $this->snapshot()->has($id);
    }
}
