<?php

declare(strict_types=1);

namespace OCA\E621Tags;

/** Compatibility for jobs queued before version 2.0.1. */
class ApiDataUpdateJob extends RefreshStoredPosts
{
}
