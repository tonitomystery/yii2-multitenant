<?php

namespace app\controllers;

use app\components\TenantContext;
use app\models\Tenant;
use app\models\TenantUser;
use app\models\User;
use Yii;
use yii\filters\AccessControl;
use yii\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * Base for tenant-aware controllers.
 *
 * Resolves `?tenant_id=`, checks that the logged-in user is a member and only
 * then puts the tenant in TenantContext. From there on every TenantActiveRecord
 * is scoped automatically.
 */
class BaseController extends Controller
{
    /** Query parameter that carries the tenant id. */
    public string $tenantParam = 'tenant_id';

    /** If true, requests without a tenant are sent to the tenant selector. */
    public bool $requireTenant = true;

    public ?Tenant $tenant = null;
    public ?string $tenant_id = null;

    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    ['allow' => true, 'roles' => ['@']],
                ],
            ],
        ];
    }

    public function beforeAction($action)
    {
        TenantContext::clear();

        // Runs AccessControl first: guests are sent to login before we touch tenants.
        if (!parent::beforeAction($action)) {
            return false;
        }

        $tenantId = Yii::$app->request->get($this->tenantParam);

        if (empty($tenantId) || !is_string($tenantId)) {
            if ($this->requireTenant) {
                $this->redirect(['/site/select-tenant']);
                return false;
            }
            return true;
        }

        // Resolve tenant and membership in one query. A missing tenant or a
        // membership both result in 404, so tenant ids are not disclosed.
        $membership = TenantUser::find()
            ->innerJoinWith('tenant')
            ->where([
                'tenant_user.tenant_id' => (string) $tenantId,
                'tenant_user.user_id' => Yii::$app->user->id,
            ])->one();
        if ($membership === null || $membership->tenant === null) {
            throw new NotFoundHttpException('Tenant not found.');
        }

        $tenant = $membership->tenant;
        TenantContext::set($tenant, $membership->role);
        $this->tenant = $tenant;
        $this->tenant_id = $tenant->id;

        return true;
    }

    public function getUser(): User
    {
        return Yii::$app->user->identity;
    }

    /**
     * Throws 403 unless the user's role in the current tenant is one of $roles.
     */
    protected function requireRole(string ...$roles): void
    {
        if (!in_array(TenantContext::role(), $roles, true)) {
            throw new ForbiddenHttpException('You do not have permission to perform this action.');
        }
    }
}
