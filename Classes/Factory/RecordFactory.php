<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Factory;

use Flowd\Typo3Phixture\Persistence\Persister;
use Flowd\Typo3Phixture\Record\LiveRecord;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Domain\RecordFactory as CoreRecordFactory;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Builds one record and, after create(), is the handle to the stored record.
 *
 * The fields of the record are the properties of the factory marked with #[Field]. The instance is the
 * identity of the record: the same instance referenced from several places is persisted once. Relation
 * setters take factories, never uids or comma lists.
 *
 * A field property holds a value that is not stored yet. create() and update() write the properties that
 * have a value and empty them. So after create() a property that has a value is a change of the stored
 * record, and update() writes exactly the changes.
 */
abstract class RecordFactory
{
    protected const string TABLE = '';

    private self|int|null $page = null;

    private ?int $suggestedUid = null;

    private ?int $uid = null;

    /** @var array<string, mixed>|null */
    private ?array $row = null;

    /**
     * The page the record is stored on: a page factory (persisted or not) or a page uid.
     */
    public function under(self|int $page): static
    {
        $this->assertNotPersisted();
        if ($page instanceof self && $page->table() !== 'pages') {
            throw new \LogicException(
                sprintf('under() takes a page, not a record of table "%s".', $page->table()),
                1795600001,
            );
        }
        $this->page = $page;

        return $this;
    }

    /**
     * Stores the record with exactly this uid (DataHandler::$suggestedInsertUids, admin only).
     */
    public function withUid(int $uid): static
    {
        $this->assertNotPersisted();
        $this->suggestedUid = $uid;

        return $this;
    }

    /**
     * Persists the whole graph reachable from this factory in one DataHandler run. Does nothing for a
     * record that is stored already.
     *
     * @throws \LogicException if the record is stored and has changes: they are written with update()
     */
    public function create(): static
    {
        if ($this->uid === null) {
            (new Persister())->persist($this);
        } elseif ($this->values() !== []) {
            throw new \LogicException(
                sprintf('Record %s:%d is persisted and has changes that are not stored (%s): call update(), not create().', static::TABLE, $this->uid, implode(', ', array_keys($this->values()))),
                1795600015,
            );
        }

        return $this;
    }

    public function isPersisted(): bool
    {
        return $this->uid !== null;
    }

    public function table(): string
    {
        return static::TABLE;
    }

    public function uid(): int
    {
        return $this->uid ?? throw new \LogicException(
            sprintf('Record of table "%s" is not persisted yet, call create() first.', static::TABLE),
            1763560001,
        );
    }

    public function pid(): int
    {
        $pid = $this->get('pid');

        return is_numeric($pid) ? (int)$pid : 0;
    }

    /**
     * The stored row, read from the database on first access. Use it for values DataHandler generates
     * (slug, sorting, language fields): they can differ from what the factory was given.
     *
     * @return array<string, mixed>
     * @throws \LogicException if the record has changes that are not stored
     */
    public function row(): array
    {
        $this->assertNoChanges();

        return $this->row ??= $this->readRow();
    }

    public function get(string $field): mixed
    {
        return $this->row()[$field] ?? null;
    }

    /**
     * The stored record as a record object of TYPO3, as a template gets it: get() has the value of a field
     * resolved, a relation as the related records, a file field as file references, a date as an object.
     * Only fields of the type of the record are there, get() throws for another one.
     *
     * What the factory has not stored yet is stored first: record() calls create() for a new record and
     * update() for a stored one with changes.
     *
     * The object stays current: each of its calls stores the changes the factory got since and reads the
     * record again, in the current context of TYPO3. So it shows an update() that came after it was handed
     * out, and a related record the context hides is missing.
     */
    public function record(): LiveRecord
    {
        $this->store();

        return new LiveRecord(function (): RecordInterface {
            $this->store();
            $row = $this->readRow();

            return GeneralUtility::makeInstance(CoreRecordFactory::class)->createResolvedRecordFromDatabaseRow(static::TABLE, $row);
        });
    }

    private function store(): void
    {
        if ($this->uid === null) {
            $this->create();
        } else {
            $this->update();
        }
    }

    /**
     * Writes the changes of the stored record through DataHandler: the fields that were set since create()
     * or the last update(). Does nothing without a change.
     *
     * A relation is written as a whole: give it all records it shall have, not only the new ones. Factories
     * in it that are not persisted yet are stored first, on the page of this record.
     */
    public function update(): static
    {
        $this->uid();
        $values = $this->values();
        if ($values !== []) {
            (new Persister())->update($this, $values);
            $this->emptyFields();
            $this->row = null;
        }

        return $this;
    }

    /**
     * The fields to write: name in the table => value, for every field property that has a value, parent
     * classes first, each in the order of its declaration. For a stored record these are its changes.
     *
     * @internal for the Persister
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = [];
        foreach ($this->fieldProperties() as $field => $property) {
            if ($property->isInitialized($this)) {
                $values[$field] = $property->getValue($this);
            }
        }

        return $values;
    }

    /**
     * The page the record is stored on. Not named page(): that is a likely name for the setter of a field.
     *
     * @internal for the Persister
     */
    public function storagePage(): self|int|null
    {
        return $this->page;
    }

    /**
     * @internal for the Persister
     */
    public function suggestedUid(): ?int
    {
        return $this->suggestedUid;
    }

    /**
     * Records that are not referenced by a field but belong to this record, such as the content of a page.
     *
     * @internal for the Persister
     * @return list<self>
     */
    public function attachedRecords(): array
    {
        return [];
    }

    /**
     * Called once before the graph is written, for work DataHandler cannot do, such as adding a file to
     * a storage.
     *
     * @internal for the Persister
     */
    public function beforePersist(): void {}

    /**
     * @internal for the Persister
     */
    public function inheritPage(self|int $page): void
    {
        $this->page ??= $page;
    }

    /**
     * @internal for the Persister
     */
    public function markPersisted(int $uid): void
    {
        $this->uid = $uid;
        $this->row = null;
        $this->emptyFields();
    }

    /**
     * @return array<string, mixed>
     */
    private function readRow(): array
    {
        return BackendUtility::getRecord(static::TABLE, $this->uid()) ?? throw new \RuntimeException(
            sprintf('Record %s:%d not found.', static::TABLE, $this->uid()),
            1763560002,
        );
    }

    /**
     * Takes the value from every field property, so that only what is set from now on is a change.
     *
     * A typed property that was unset has no value, like one that was never assigned: reading it is an
     * error, assigning it works as before.
     */
    private function emptyFields(): void
    {
        foreach ($this->fieldProperties() as $property) {
            // unset() needs the scope of the declaring class to reach a private property
            \Closure::bind(function (string $name): void {
                unset($this->$name); // @phpstan-ignore property.dynamicName (the name comes from reflection)
            }, $this, $property->class)($property->name);
        }
    }

    private function assertNoChanges(): void
    {
        if ($this->uid !== null && $this->values() !== []) {
            throw new \LogicException(
                sprintf('Record %s:%d has changes that are not stored (%s): call update() before reading it.', static::TABLE, $this->uid, implode(', ', array_keys($this->values()))),
                1795600016,
            );
        }
    }

    private function assertNotPersisted(): void
    {
        if ($this->uid !== null) {
            throw new \LogicException(
                sprintf('Record %s:%d is already persisted: its page and its uid cannot be changed.', static::TABLE, $this->uid),
                1763560003,
            );
        }
    }

    /**
     * The properties of the factory marked with #[Field], parent classes first, each in the order of its
     * declaration.
     *
     * @return array<string, \ReflectionProperty> name in the table => property
     * @throws \LogicException if a field is declared in a way that cannot work
     */
    private function fieldProperties(): array
    {
        $classes = array_reverse(self::withParents(new \ReflectionClass(static::class)));

        $properties = [];
        foreach ($classes as $class) {
            foreach ($class->getProperties() as $property) {
                if ($property->getDeclaringClass()->name !== $class->name) {
                    continue;
                }
                $field = ($property->getAttributes(Field::class)[0] ?? null)?->newInstance();
                if ($field === null) {
                    continue;
                }
                // a readonly or hooked property cannot be emptied once the record is stored;
                // hooks and hasHooks() exist from PHP 8.4 on
                $hooked = \PHP_VERSION_ID >= 80400 && $property->hasHooks();
                if ($property->isStatic() || !$property->hasType() || $property->isReadOnly() || $hooked) {
                    throw new \LogicException(
                        sprintf('%s::$%s is marked #[Field], but a field is a typed property of the instance that is not readonly and has no hooks.', $class->name, $property->name),
                        1795600012,
                    );
                }
                foreach (self::classNamesIn($property->getType()) as $type) {
                    if (enum_exists($type) && !is_subclass_of($type, \BackedEnum::class)) {
                        throw new \LogicException(
                            sprintf('%s::$%s is marked #[Field], but its enum %s is not backed: it has no value to write.', $class->name, $property->name, $type),
                            1795600017,
                        );
                    }
                }
                $name = $field->name ?? $property->name;
                if (isset($properties[$name])) {
                    throw new \LogicException(
                        sprintf('%s::$%s and %s::$%s are both the field "%s".', $properties[$name]->class, $properties[$name]->name, $class->name, $property->name, $name),
                        1795600013,
                    );
                }
                $properties[$name] = $property;
            }
        }

        return $properties;
    }

    /**
     * @return list<string> the classes, interfaces and enums a type names
     */
    private static function classNamesIn(?\ReflectionType $type): array
    {
        if ($type instanceof \ReflectionNamedType) {
            return $type->isBuiltin() ? [] : [$type->getName()];
        }
        if ($type instanceof \ReflectionUnionType || $type instanceof \ReflectionIntersectionType) {
            return array_merge(...array_map(self::classNamesIn(...), $type->getTypes()));
        }

        return [];
    }

    /**
     * @param \ReflectionClass<covariant object> $class
     * @return list<\ReflectionClass<covariant object>> the class, then its parent, up to the root
     */
    private static function withParents(\ReflectionClass $class): array
    {
        $classes = [];
        do {
            $classes[] = $class;
        } while ($class = $class->getParentClass());

        return $classes;
    }
}
