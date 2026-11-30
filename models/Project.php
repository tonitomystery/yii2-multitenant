<?php

namespace app\models;

use yii\behaviors\TimestampBehavior;

/**
 * Example tenant-scoped model. Note: no tenant code here at all.
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $name
 * @property int $created_at
 * @property int $updated_at
 */
class Project extends TenantActiveRecord
{
    public static function tableName()
    {
        return '{{%projects}}';
    }

    public function behaviors()
    {
        return array_merge(parent::behaviors(), [TimestampBehavior::class]);
    }

    public function rules()
    {
        return [
            [['name'], 'required'],
            [['name'], 'string', 'max' => 255],
        ];
    }
}
