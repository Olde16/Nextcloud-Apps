<?php

declare(strict_types=1);

namespace OCA\E621Tags;

class TagFromFloofgens extends PostTagJob
{
    protected function getSource(): string
    {
        return 'e6ai';
    }
}
