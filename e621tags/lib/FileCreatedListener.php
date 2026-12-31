<?php

declare(strict_types=1);

namespace OCA\E621Tags;

use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\File;
use OCP\Files\Events\Node\NodeCreatedEvent;
use Psr\Log\LoggerInterface;

/**
 * @template-implements IEventListener<NodeCreatedEvent>
 */
class FileCreatedListener implements IEventListener
{
    public function __construct(
        private FilenameParser $filenameParser,
        private Queue $queue,
        private LoggerInterface $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof NodeCreatedEvent) {
            return;
        }

        $node = $event->getNode();

        if (!$node instanceof File) {
            return;
        }

        $path = $node->getPath();
        $source = SourcePaths::getSource($path);

        if ($source === null) {
            return;
        }

        $postId = $this->filenameParser->extractPostId(
            $node->getName()
        );

        if ($postId === null) {
            return;
        }

        $this->logger->info(
            'e621Tags: detected post ID ' .
            $postId .
            ' in file "' .
            $node->getName() .
            '" with path "' .
            $path .
            '"'
        );

        if ($source === 'e621') {
            $this->queue->addE621($node->getId());

            return;
        }

        if ($source === 'e6ai') {
            $this->queue->addE6ai($node->getId());
        }
    }
}
