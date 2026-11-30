<?php

namespace app\models;

use app\behaviors\TenantBehavior;
use app\components\TenantContext;
use app\queries\TenantQuery;
use yii\db\ActiveRecord;

/**
 * Base class for every table that belongs to a tenant.
 *
 * Extend it and forget about `->where(['tenant_id' => ...])`:
 *  - find()                      → scoped to the current tenant (fail-closed)
 *  - save()                      → tenant_id filled automatically, cannot be changed
 *  - updateAll() / deleteAll()   → also scoped, so mass operations can't cross tenants
 *
 * ```php
 * class Project extends TenantActiveRecord
 * {
 *     public static function tableName() { return '{{%projects}}'; }
 * }
 * ```
 *
 * @property Tenant $tenant
 */
abstract class TenantActiveRecord extends ActiveRecord
{
    /** Name of the tenant column. Override in a model if it differs. */
    public static function tenantAttribute(): string
    {
        return 'tenant_id';
    }

    public function behaviors()
    {
        return array_merge(parent::behaviors(), [
            'tenant' => [
                'class' => TenantBehavior::class,
                'attribute' => static::tenantAttribute(),
            ],
        ]);
    }

    /**
     * @return TenantQuery
     */
    public static function find()
    {
        return new TenantQuery(static::class);
    }

    public function getTenant()
    {
        return $this->hasOne(Tenant::class, ['id' => static::tenantAttribute()]);
    }

    /** Hide the tenant column from API/JSON output. */
    public function fields()
    {
        $fields = parent::fields();
        unset($fields[static::tenantAttribute()]);
        return $fields;
    }

    // ---- Static mass operations bypass find(), so scope them too. ----
    // save() and delete() use these internally, which also protects
    // single-record writes on records loaded with withoutTenant().

    public static function updateAll($attributes, $condition = '', $params = [])
    {
        return parent::updateAll($attributes, static::scopeCondition($condition), $params);
    }

    public static function updateAllCounters($counters, $condition = '', $params = [])
    {
        return parent::updateAllCounters($counters, static::scopeCondition($condition), $params);
    }

    public static function deleteAll($condition = null, $params = [])
    {
        return parent::deleteAll(static::scopeCondition($condition), $params);
    }

    protected static function scopeCondition($condition)
    {
        if (TenantContext::isBypassed()) {
            return $condition;
        }

        $tenantId = TenantContext::id();
        $tenantCondition = $tenantId === null ? '0=1' : [static::tenantAttribute() => $tenantId];

        if ($condition === null || $condition === '' || $condition === []) {
            return $tenantCondition;
        }

        return ['and', $tenantCondition, $condition];
    }
}
