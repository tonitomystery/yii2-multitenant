<?php

use yii\db\Migration;

/**
 * Example tenant-scoped table used by app\models\Project.
 */
class m251129_000000_create_projects_table extends Migration
{
    public function safeUp()
    {
        $tableOptions = $this->db->driverName === 'mysql'
            ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB'
            : null;

        $this->createTable('{{%projects}}', [
            'id' => $this->primaryKey(),
            'tenant_id' => $this->char(36)->notNull(),
            'name' => $this->string()->notNull(),
            'created_at' => $this->integer()->notNull(),
            'updated_at' => $this->integer()->notNull(),
        ], $tableOptions);

        // Every tenant-scoped query filters by tenant_id: always index it.
        $this->createIndex('idx-projects-tenant_id', '{{%projects}}', 'tenant_id');
        $this->addForeignKey('fk-projects-tenant_id', '{{%projects}}', 'tenant_id', '{{%tenants}}', 'id', 'CASCADE');
    }

    public function safeDown()
    {
        $this->dropTable('{{%projects}}');
    }
}
