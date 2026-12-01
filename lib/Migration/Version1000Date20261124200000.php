<?php
declare(strict_types=1);

namespace OCA\AgtKalender\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1000Date20261124200000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();
        $table = $schema->getTable('agt_bookings');
        if (!$table->hasColumn('cancel_reason')) {
            $table->addColumn('cancel_reason', Types::TEXT, ['notnull' => false]);
        }
        if (!$table->hasColumn('cancelled_by')) {
            $table->addColumn('cancelled_by', Types::STRING, ['length' => 64, 'notnull' => false]);
        }
        if (!$table->hasColumn('cancel_mail_status')) {
            $table->addColumn('cancel_mail_status', Types::STRING, ['length' => 20, 'notnull' => false]);
        }
        return $schema;
    }
}
