<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Factory;

use Flowd\Typo3Phixture\Persistence\Persister;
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
 */
abstract class RecordFactory
{
    protected const string TABLE = '';

    /** @var array<class-string, array<string, \ReflectionProperty>> field name => property, by factory class */
    private static array $fieldProperties = [];

    private self|int|null $page = null;

    private ?int $suggestedUid = null;

    private ?int $uid = null;

    /** @var array<string, mixed>|null */
    private ?array $row = null;

    final protected function __construct() {}

    public static function new(): static
    {
        return new static();
    }

    /**
     * Sets a field by its name in the table. A relation takes a factory or a list of factories.
     *
     * Only for code that gets the name as data; a factory gives its fields setters that assign the property.
     *
     * @throws \LogicException if no property of the factory is marked as this field
     */
    public function set(string $field, mixed $value): static
    {
        $this->assertNotPersisted();
        $property = $this->fieldProperties()[$field] ?? throw new \LogicException(
            sprintf('%s has no property for the field "%s" of table "%s": mark one with #[Field].', static::class, $field, static::TABLE),
            1795600010,
        );
        $property->setValue($this, $value);

        return $this;
    }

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
     * Persists the whole graph reachable from this factory in one DataHandler run.
     */
    public function create(): static
    {
        if ($this->uid === null) {
            (new Persister())->persist($this);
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
     */
    public function row(): array
    {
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
     * Built from the database on every call, in the current context of TYPO3: an object that was handed
     * out does not change, and a related record the context hides is missing.
     */
    public function record(): RecordInterface
    {
        $row = $this->readRow();

        return GeneralUtility::makeInstance(CoreRecordFactory::class)->createResolvedRecordFromDatabaseRow(static::TABLE, $row);
    }

    /**
     * Changes the stored record through DataHandler.
     *
     * @param array<string, mixed> $values
     */
    public function update(array $values): static
    {
        (new Persister())->update($this, $values);
        $this->row = null;

        return $this;
    }

    /**
     * The fields to write: name in the table => value, for every field property that has a value, parent
     * classes first, each in the order of its declaration.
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
     * The setters of a factory call it first: a stored record is changed with update().
     */
    protected function assertNotPersisted(): void
    {
        if ($this->uid !== null) {
            throw new \LogicException(
                sprintf('Record %s:%d is already persisted, use update() to change it.', static::TABLE, $this->uid),
                1763560003,
            );
        }
    }

    /**
     * @return array<string, \ReflectionProperty> name in the table => property
     */
    private function fieldProperties(): array
    {
        return self::$fieldProperties[static::class] ??= $this->discoverFieldProperties();
    }

    /**
     * @return array<string, \ReflectionProperty>
     */
    private function discoverFieldProperties(): array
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
                if ($property->isStatic() || !$property->hasType()) {
                    throw new \LogicException(
                        sprintf('%s::$%s is marked #[Field], but a field is a typed property of the instance.', $class->name, $property->name),
                        1795600012,
                    );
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
