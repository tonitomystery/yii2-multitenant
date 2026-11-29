<?php

namespace app\behaviors;

use app\components\TenantContext;
use Yii;
use yii\base\Behavior;
use yii\base\ModelEvent;
use yii\db\ActiveRecord;
use yii\db\BaseActiveRecord;

/**
 * Fills the tenant column on insert and stops it from being changed on update.
 */
class TenantBehavior extends Behavior
{
    public string $attribute = 'tenant_id';

    public function events(): array
    {
        return [
            BaseActiveRecord::EVENT_BEFORE_VALIDATE => 'injectTenant',
            BaseActiveRecord::EVENT_BEFORE_INSERT => 'beforeInsert',
            BaseActiveRecord::EVENT_BEFORE_UPDATE => 'preventTenantMutation',
        ];
    }

    public function injectTenant(): void
    {
        /** @var ActiveRecord $owner */
        $owner = $this->owner;

        if ($owner->getIsNewRecord() && empty($owner->{$this->attribute}) && TenantContext::id() !== null) {
            $owner->{$this->attribute} = TenantContext::id();
        }
    }

    /**
     * Fail-closed on insert: a tenant row is never written without a tenant,
     * and never into a tenant other than the current one.
     */
    public function beforeInsert(ModelEvent $event): void
    {
        $this->injectTenant();

        if (TenantContext::isBypassed()) {
            return;
        }

        /** @var ActiveRecord $owner */
        $owner = $this->owner;
        $value = $owner->{$this->attribute};

        if (empty($value)) {
            throw new \RuntimeException(get_class($owner) . ': cannot insert without a tenant in context.');
        }
        if ($value !== TenantContext::id()) {
            throw new \RuntimeException(get_class($owner) . ': cannot insert into another tenant.');
        }
    }

    public function preventTenantMutation(): void
    {
        /** @var ActiveRecord $owner */
        $owner = $this->owner;

        if (TenantContext::isBypassed() || !$owner->isAttributeChanged($this->attribute, false)) {
            return;
        }

        $old = $owner->getOldAttribute($this->attribute);
        if (!empty($old)) {
            Yii::warning(get_class($owner) . ": blocked change of {$this->attribute}.", 'security.multitenant');
            $owner->{$this->attribute} = $old;
        }
    }
}
