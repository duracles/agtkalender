<?php
declare(strict_types=1);

namespace OCA\AgtKalender\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1000Date20261124000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();
        if (!$schema->hasTable('agt_departments')) {
            $t = $schema->createTable('agt_departments');
            $t->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]);
            $t->addColumn('name', Types::STRING, ['length' => 150, 'notnull' => true]);
            $t->addColumn('group_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $t->setPrimaryKey(['id']);
            $t->addUniqueIndex(['group_id'], 'agt_dep_group');
        }
        if (!$schema->hasTable('agt_weeks')) {
            $t = $schema->createTable('agt_weeks');
            $t->addColumn('week_key', Types::STRING, ['length' => 8, 'notnull' => true]);
            $t->addColumn('capacity', Types::INTEGER, ['notnull' => true]);
            $t->addColumn('reserved', Types::INTEGER, ['notnull' => true, 'default' => 0]);
            $t->addColumn('blocked', Types::BOOLEAN, ['notnull' => true, 'default' => false]);
            $t->setPrimaryKey(['week_key']);
        }
        if (!$schema->hasTable('agt_bookings')) {
            $t = $schema->createTable('agt_bookings');
            $t->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]);
            $t->addColumn('department_id', Types::INTEGER, ['notnull' => true]);
            $t->addColumn('department_name', Types::STRING, ['length' => 150, 'notnull' => true]);
            $t->addColumn('user_id', Types::STRING, ['length' => 64, 'notnull' => true]);
            $t->addColumn('user_email', Types::STRING, ['length' => 254, 'notnull' => true]);
            $t->addColumn('quantity', Types::INTEGER, ['notnull' => true]);
            $t->addColumn('pickup_at', Types::BIGINT, ['notnull' => true]);
            $t->addColumn('return_at', Types::BIGINT, ['notnull' => true]);
            $t->addColumn('contact', Types::STRING, ['length' => 150, 'notnull' => true]);
            $t->addColumn('phone', Types::STRING, ['length' => 60, 'notnull' => true]);
            $t->addColumn('booking_type', Types::STRING, ['length' => 20, 'notnull' => true]);
            $t->addColumn('remarks', Types::TEXT, ['notnull' => false]);
            $t->addColumn('week_keys', Types::TEXT, ['notnull' => true]);
            $t->addColumn('status', Types::STRING, ['length' => 20, 'notnull' => true, 'default' => 'active']);
            $t->addColumn('mail_status', Types::STRING, ['length' => 20, 'notnull' => true, 'default' => 'pending']);
            $t->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
            $t->addColumn('cancelled_at', Types::BIGINT, ['notnull' => false]);
            $t->setPrimaryKey(['id']);
            $t->addIndex(['pickup_at'], 'agt_booking_pickup');
            $t->addIndex(['user_id', 'status'], 'agt_booking_user');
        }
        return $schema;
    }
}
