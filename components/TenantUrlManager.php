<?php

namespace app\components;

use yii\web\UrlManager;

/**
 * Keeps the current tenant in every generated URL as `?tenant_id=`.
 *
 * ```php
 * Url::to(['project/view', 'id' => 5]); // /project/view?id=5&tenant_id=<uuid>
 * ```
 */
class TenantUrlManager extends UrlManager
{
    /** Query parameter that carries the tenant id. */
    public string $name = 'tenant_id';

    /** Routes that never carry a tenant. */
    public array $blackList = [
        'site/index',
        'site/login',
        'site/logout',
        'site/signup',
        'site/select-tenant',
        'tenant/index',
        'tenant/create',
    ];

    public function createUrl($params)
    {
        $params = (array) $params;
        $route = ltrim((string) ($params[0] ?? ''), '/');
        $tenantId = TenantContext::id();

        if ($tenantId !== null && !isset($params[$this->name]) && !in_array($route, $this->blackList, true)) {
            $params[$this->name] = $tenantId;
        }

        return parent::createUrl($params);
    }
}
