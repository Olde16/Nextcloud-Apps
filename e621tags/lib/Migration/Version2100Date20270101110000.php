<?php

declare(strict_types=1);

namespace OCA\E621Tags\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version2100Date20270101110000 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if (!$schema->hasTable('e621tags_issues')) {
            $table = $schema->createTable('e621tags_issues');
            $table->addColumn('file_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
            $table->addColumn('source', Types::STRING, ['notnull' => true, 'length' => 16]);
            $table->addColumn('reason', Types::STRING, ['notnull' => true, 'length' => 24]);
            $table->addColumn('post_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
            $table->addColumn('path', Types::TEXT, ['notnull' => true]);
            $table->addColumn('reported_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
            $table->setPrimaryKey(['file_id'], 'e621tags_issues_pkey');
            $table->addIndex(['source', 'post_id', 'reason'], 'e621tags_issues_post');
        }

        return $schema;
    }
}
