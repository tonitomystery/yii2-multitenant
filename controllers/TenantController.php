<?php

namespace app\controllers;

use app\models\Tenant;
use app\models\TenantUser;
use yii\data\ActiveDataProvider;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;
use yii\web\ForbiddenHttpException;
use Yii;

/**
 * TenantController implements the CRUD actions for Tenant model.
 */
class TenantController extends Controller
{
    /**
     * @inheritDoc
     */
    public function behaviors()
    {
        return array_merge(
            parent::behaviors(),
            [
                'access' => [
                    'class' => AccessControl::class,
                    'rules' => [
                        [
                            'allow' => true,
                            'roles' => ['@'],
                        ],
                    ],
                ],
                'verbs' => [
                    'class' => VerbFilter::class,
                    'actions' => [
                        'delete' => ['POST'],
                    ],
                ],
            ]
        );
    }

    /**
     * Lists all Tenant models.
     *
     * @return string
     */
    public function actionIndex()
    {

        // Only the tenants the current user belongs to.
        $identity = Yii::$app->user->identity;
        $dataProvider = new ActiveDataProvider([
            'query' => $identity !== null
                ? $identity->getTenants()
                : Tenant::find()->where('0=1'),
            /*
            'pagination' => [
                'pageSize' => 50
            ],
            'sort' => [
                'defaultOrder' => [
                    'id' => SORT_DESC,
                ]
            ],
            */
        ]);

        return $this->render('index', [
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * Displays a single Tenant model.
     * @param string $id ID
     * @return string
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionView($id)
    {
        return $this->render('view', [
            'model' => $this->findModel($id),
        ]);
    }

    /**
     * Creates a new Tenant model.
     * If creation is successful, the browser will be redirected to the 'view' page.
     * @return string|\yii\web\Response
     */
    public function actionCreate()
    {
        $model = new Tenant();
        $user = Yii::$app->user->identity;
        if ($user === null) {
            throw new ForbiddenHttpException('You must be signed in to create a tenant.');
        }

        if ($this->request->isPost) {
            $transaction = \Yii::$app->db->beginTransaction();
            try {
                if ($model->load($this->request->post()) && $model->save()) {
                    $tenantUser = new TenantUser();
                    $tenantUser->tenant_id = $model->id;
                    $tenantUser->user_id = $user->id;
                    $tenantUser->role = 'owner';
                    if (!$tenantUser->save()) {
                        throw new \Exception('Failed to save TenantUser');
                    }
                    $transaction->commit();

                    return $this->redirect(['dashboard/index', 'tenant_id' => $model->id]);
                }
                $transaction->rollBack();
            } catch (\Exception $e) {
                $transaction->rollBack();
                throw $e;
            }
        }
        $model->loadDefaultValues();
        return $this->render('create', [
            'model' => $model,
        ]);
    }

    /**
     * Updates an existing Tenant model.
     * If update is successful, the browser will be redirected to the 'view' page.
     * @param string $id ID
     * @return string|\yii\web\Response
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionUpdate($id)
    {
        $model = $this->findModel($id, ['owner']);

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            return $this->redirect(['view', 'id' => $model->id]);
        }

        return $this->render('update', [
            'model' => $model,
        ]);
    }

    /**
     * Deletes an existing Tenant model.
     * If deletion is successful, the browser will be redirected to the 'index' page.
     * @param string $id ID
     * @return \yii\web\Response
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionDelete($id)
    {
        $this->findModel($id, ['owner'])->delete();

        return $this->redirect(['index']);
    }

    /**
     * Finds a Tenant the current user belongs to.
     * Returns 404 (not 403) for tenants of other users, so ids can't be probed.
     *
     * @param string $id
     * @param string[]|null $roles if set, the user's role in the tenant must be one of these
     * @throws NotFoundHttpException
     */
    protected function findModel($id, ?array $roles = null): Tenant
    {
        $membership = TenantUser::findOne([
            'tenant_id' => (string) $id,
            'user_id' => Yii::$app->user->id,
        ]);

        if ($membership === null || ($roles !== null && !in_array($membership->role, $roles, true))) {
            throw new NotFoundHttpException('The requested page does not exist.');
        }

        return $membership->tenant;
    }
}
