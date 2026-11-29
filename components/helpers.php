<?php

// use Yii; 

use app\components\TenantContext;
use app\models\Tenant;
use app\models\User;
use yii\helpers\Url;
use yii\helpers\Html;
use yii\helpers\HtmlPurifier;
use yii\helpers\ArrayHelper;

function url($url = '', $scheme = false)
{
    return Url::to($url, $scheme);
}

function he($text)
{
    return Html::encode($text);
}

function ph($text)
{
    return HtmlPurifier::process($text);
}

function t($message, $params = [], $category = 'app', $language = null)
{
    return Yii::t($category, $message, $params, $language);
}

function param($name, $default = null)
{
    return ArrayHelper::getValue(Yii::$app->params, $name, $default);
}
function loadConfig($name)
{
    $basePath = dirname(__DIR__);

    $cacheFile = $basePath . "/config/cache/{$name}.php";

    if (file_exists($cacheFile)) {
        return require $cacheFile;
    }

    return require $basePath . "/config/{$name}.php";
}

function user(): ?User
{
    $identity = Yii::$app->user->identity ?? null;
    return $identity instanceof User ? $identity : null;
}

/** Current tenant, or null outside a tenant context. */
function tenant(): ?Tenant
{
    return TenantContext::get();
}

/** Current tenant id, or null outside a tenant context. */
function tenantid(): ?string
{
    return TenantContext::id();
}

/**
 * Minimal .env loader (KEY=value per line). Real environment variables win,
 * so Docker/CI can override anything in the file.
 */
function loadEnv(string $file): void
{
    if (!is_file($file)) {
        return;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        $value = trim($value, "\"'");
        if (getenv($key) === false) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
        }
    }
}
