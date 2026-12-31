<?php

declare(strict_types=1);

namespace OCA\E621Tags;

class E621TagJob extends PostTagJob
{
    protected function getSource(): string
    {
        return 'e621';
    }
}
