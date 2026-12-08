<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Fixtures\Factory;

use Flowd\Typo3Phixture\Factory\Field;
use Flowd\Typo3Phixture\Factory\RecordFactory;

final class ContentFactory extends RecordFactory
{
    protected const string TABLE = 'tt_content';

    #[Field]
    protected string $CType = 'text';

    #[Field]
    protected int $colPos = 0;

    #[Field]
    protected string $header = 'Content';

    #[Field('bodytext')]
    protected string $text;

    public function header(string $header): static
    {
        $this->assertNotPersisted();
        $this->header = $header;

        return $this;
    }

    public function bodytext(string $bodytext): static
    {
        $this->assertNotPersisted();
        $this->text = $bodytext;

        return $this;
    }
}
