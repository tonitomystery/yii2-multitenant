<?php

namespace app\queries;

use app\components\TenantContext;
use Yii;
use yii\db\ActiveQuery;

/**
 * ActiveQuery that always filters by the current tenant.
 *
 * Fail-closed: if there is no tenant in the context, the query returns nothing
 * instead of leaking rows from every tenant.
 *
 * ```php
 * Project::find()->all();                  // only the current tenant's projects
 * Project::find()->withoutTenant()->all(); // explicit opt-out
 * ```
 */
class TenantQuery extends ActiveQuery
{
    private bool $withoutTenant = false;

    public function withoutTenant(): static
    {
        $this->withoutTenant = true;
        return $this;
    }

    /**
     * {@inheritdoc}
     *
     * parent::prepare() returns a NEW Query object, so the tenant condition is
     * added to that copy only. The same TenantQuery can be built many times
     * (e.g. count + rows in ActiveDataProvider) without duplicating conditions.
     */
    public function prepare($builder)
    {
        [, $alias] = $this->getTableNameAndAlias();
        $query = parent::prepare($builder);

        if ($this->withoutTenant || TenantContext::isBypassed()) {
            return $query;
        }

        /** @var class-string<\app\models\TenantActiveRecord> $modelClass */
        $modelClass = $this->modelClass;
        $tenantId = TenantContext::id();

        if ($tenantId === null) {
            Yii::warning("TenantQuery fail-closed for {$modelClass}: no tenant in context.", 'security.multitenant');
            return $query->andWhere('0=1');
        }

        return $query->andWhere(["{$alias}.{$modelClass::tenantAttribute()}" => $tenantId]);
    }
}
