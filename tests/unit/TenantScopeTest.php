<?php

namespace tests\unit;

use app\components\TenantContext;
use app\models\Project;
use app\models\Tenant;
use Yii;

/**
 * Tenant isolation tests for TenantActiveRecord / TenantQuery / TenantBehavior.
 *
 * Run against SQLite in memory, no MySQL needed:
 *   TEST_DB_DSN=sqlite::memory: vendor/bin/codecept run unit TenantScopeTest
 */
class TenantScopeTest extends \Codeception\Test\Unit
{
    private Tenant $acme;
    private Tenant $globex;

    protected function _before()
    {
        $db = Yii::$app->db;
        $db->createCommand()->createTable('tenants', [
            'id' => 'char(36) PRIMARY KEY',
            'name' => 'string NOT NULL',
            'data' => 'text',
            'created_at' => 'integer',
            'updated_at' => 'integer',
        ])->execute();
        $db->createCommand()->createTable('projects', [
            'id' => 'pk',
            'tenant_id' => 'char(36) NOT NULL',
            'name' => 'string NOT NULL',
            'created_at' => 'integer',
            'updated_at' => 'integer',
        ])->execute();

        TenantContext::clear();
        $this->acme = $this->createTenant('Acme');
        $this->globex = $this->createTenant('Globex');

        $this->inTenant($this->acme, fn() => $this->createProject('Acme A') && $this->createProject('Acme B'));
        $this->inTenant($this->globex, fn() => $this->createProject('Globex A'));
    }

    protected function _after()
    {
        TenantContext::clear();
        Yii::$app->db->createCommand()->dropTable('projects')->execute();
        Yii::$app->db->createCommand()->dropTable('tenants')->execute();
    }

    public function testFindIsScopedToCurrentTenant()
    {
        TenantContext::set($this->acme);

        $names = Project::find()->select('name')->orderBy('name')->column();
        $this->assertSame(['Acme A', 'Acme B'], $names);
        $this->assertSame(2, (int) Project::find()->count());
    }

    public function testCannotLoadAnotherTenantsRecordById()
    {
        $globexProject = TenantContext::withoutTenant(fn() => Project::findOne(['name' => 'Globex A']));

        TenantContext::set($this->acme);
        $this->assertNull(Project::findOne($globexProject->id));
    }

    public function testFailsClosedWithoutTenant()
    {
        $this->assertSame([], Project::find()->all());
        $this->assertSame(0, (int) Project::find()->count());
    }

    public function testQueryCanBeBuiltTwiceWithoutDuplicatingCondition()
    {
        TenantContext::set($this->acme);
        $query = Project::find();

        $query->count();
        $sql = $query->createCommand()->getRawSql();

        $this->assertSame(1, substr_count($sql, 'tenant_id'));
        $this->assertCount(2, $query->all());
    }

    public function testTenantIdIsInjectedOnInsert()
    {
        TenantContext::set($this->globex);

        $project = new Project(['name' => 'New']);
        $this->assertTrue($project->save());
        $this->assertSame($this->globex->id, $project->tenant_id);
    }

    public function testInsertWithoutTenantThrows()
    {
        $this->expectException(\RuntimeException::class);
        (new Project(['name' => 'Orphan']))->save();
    }

    public function testInsertIntoAnotherTenantThrows()
    {
        TenantContext::set($this->acme);

        $this->expectException(\RuntimeException::class);
        (new Project(['name' => 'Sneaky', 'tenant_id' => $this->globex->id]))->save();
    }

    public function testTenantIdCannotBeChangedOnUpdate()
    {
        TenantContext::set($this->acme);

        $project = Project::findOne(['name' => 'Acme A']);
        $project->tenant_id = $this->globex->id;
        $project->save();

        $project->refresh();
        $this->assertSame($this->acme->id, $project->tenant_id);
    }

    public function testTenantIdCannotBeSetFromLegacyEmptyValue()
    {
        TenantContext::withoutTenant(function () {
            $project = new Project([
                'name' => 'Legacy',
                'tenant_id' => '',
            ]);
            $project->save(false);
            $this->assertSame('', $project->tenant_id);
        });

        $project = TenantContext::withoutTenant(fn() => Project::findOne(['name' => 'Legacy']));
        TenantContext::set($this->acme);
        $project->tenant_id = $this->globex->id;
        $project->save();

        $project->refresh();
        $this->assertSame('', $project->tenant_id);
    }

    public function testMassOperationsAreScoped()
    {
        TenantContext::set($this->acme);

        Project::updateAll(['name' => 'renamed']);
        Project::deleteAll(['name' => 'renamed']);

        $remaining = TenantContext::withoutTenant(fn() => Project::find()->select('name')->column());
        $this->assertSame(['Globex A'], $remaining);
    }

    public function testRunRestoresPreviousTenant()
    {
        TenantContext::set($this->acme);

        $count = TenantContext::run($this->globex, fn() => (int) Project::find()->count());

        $this->assertSame(1, $count);
        $this->assertSame($this->acme->id, TenantContext::id());
    }

    private function createTenant(string $name): Tenant
    {
        $tenant = new Tenant(['name' => $name]);
        $tenant->save(false);
        return $tenant;
    }

    private function createProject(string $name): bool
    {
        return (new Project(['name' => $name]))->save();
    }

    private function inTenant(Tenant $tenant, callable $fn): void
    {
        TenantContext::run($tenant, $fn);
    }
}
