<?php

declare(strict_types=1);

namespace OCA\E621Tags;

class TagFromE621 extends PostTagJob
{
    protected function getSource(): string
    {
        return 'e621';
    }
}
