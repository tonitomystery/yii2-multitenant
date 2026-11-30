<?php

namespace app\components;

use app\models\Tenant;

/**
 * Holds the tenant of the current request (or job/command).
 *
 * Every TenantActiveRecord reads from here to scope queries and writes.
 *
 * ```php
 * TenantContext::set($tenant, 'owner');      // done by BaseController
 * TenantContext::id();                       // current tenant id or null
 *
 * TenantContext::run($tenant, fn() => ...);  // queue jobs / console commands
 * TenantContext::withoutTenant(fn() => ...); // explicit cross-tenant access
 * ```
 */
final class TenantContext
{
    private static ?Tenant $tenant = null;
    private static ?string $role = null;
    private static int $bypassDepth = 0;

    public static function set(Tenant $tenant, ?string $role = null): void
    {
        self::$tenant = $tenant;
        self::$role = $role;
    }

    public static function get(): ?Tenant
    {
        return self::$tenant;
    }

    public static function id(): ?string
    {
        return self::$tenant?->id;
    }

    /** Role of the current user inside the current tenant (from tenant_user.role). */
    public static function role(): ?string
    {
        return self::$role;
    }

    public static function clear(): void
    {
        self::$tenant = null;
        self::$role = null;
        self::$bypassDepth = 0;
    }

    public static function isBypassed(): bool
    {
        return self::$bypassDepth > 0;
    }

    /**
     * Runs $callback inside $tenant and restores the previous tenant afterwards.
     * Use it in queue jobs and console commands, where there is no request.
     */
    public static function run(Tenant $tenant, callable $callback): mixed
    {
        [$prevTenant, $prevRole] = [self::$tenant, self::$role];
        self::$tenant = $tenant;
        self::$role = null;

        try {
            return $callback();
        } finally {
            [self::$tenant, self::$role] = [$prevTenant, $prevRole];
        }
    }

    /**
     * Runs $callback with tenant scoping disabled for reads AND writes.
     * Keep these blocks small: everything inside sees every tenant.
     */
    public static function withoutTenant(callable $callback): mixed
    {
        self::$bypassDepth++;

        try {
            return $callback();
        } finally {
            self::$bypassDepth--;
        }
    }
}
