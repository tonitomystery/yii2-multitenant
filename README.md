# Yii2 Multi-Tenant SaaS Starter

[![tests](https://github.com/tonitomystery/yii2-multitenant/actions/workflows/tests.yml/badge.svg)](https://github.com/tonitomystery/yii2-multitenant/actions/workflows/tests.yml)
![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white)
![Yii2](https://img.shields.io/badge/Yii2-2.0.45+-40B3D8)
![License](https://img.shields.io/badge/license-BSD--3--Clause-blue)

A Yii2 starter for **multi-tenant SaaS apps** (shared database, `tenant_id` column).
Extend `TenantActiveRecord` and every query, insert, update and delete is scoped to the current tenant — **no more `->where(['tenant_id' => ...])`**.

> Extracted from the pattern running in production at [DicomLine](https://www.dicomline.com), a cloud RIS/PACS platform where each clinic is a tenant.

---

## Before / after

```php
// ❌ Before: every query must remember the tenant. Forget it once → data leak.
$projects = Project::find()->where(['tenant_id' => $tenantId])->all();
$project  = Project::findOne(['id' => $id, 'tenant_id' => $tenantId]);
$project  = new Project(['name' => 'X', 'tenant_id' => $tenantId]);

// ✅ After: the model handles it.
$projects = Project::find()->all();
$project  = Project::findOne($id);          // null if it belongs to another tenant
$project  = new Project(['name' => 'X']);   // tenant_id filled on save
```

The model has zero tenant code:

```php
class Project extends TenantActiveRecord
{
    public static function tableName() { return '{{%projects}}'; }
}
```

## What you get

| Piece | What it does |
|---|---|
| `TenantActiveRecord` | Base model. Scoped `find()`, plus scoped `updateAll()` / `updateAllCounters()` / `deleteAll()` so mass operations can't cross tenants either |
| `TenantQuery` | Adds `tenant_id = <current>` to every query. **Fail-closed**: no tenant → no rows (never "all tenants") |
| `TenantBehavior` | Fills `tenant_id` on insert, refuses inserts without a tenant or into another tenant, blocks changing `tenant_id` on update |
| `TenantContext` | Holds the current tenant + the user's role. `run()` for jobs/commands, `withoutTenant()` for explicit cross-tenant access |
| `BaseController` | Resolves `?tenant_id=`, checks membership in `tenant_user`, then sets the context. 404 unknown tenant, 403 not a member |
| `TenantUrlManager` | Keeps `tenant_id` in every `Url::to()` automatically |

## How a request flows

```mermaid
sequenceDiagram
    participant U as User
    participant BC as BaseController
    participant TC as TenantContext
    participant M as Project (TenantActiveRecord)
    participant DB as Database

    U->>BC: GET /project?tenant_id=acme
    BC->>BC: AccessControl (must be logged in)
    BC->>DB: tenant exists? user in tenant_user?
    alt no
        BC-->>U: 404 / 403
    end
    BC->>TC: set(acme, role)
    BC->>M: Project::find()->all()
    M->>DB: SELECT ... WHERE projects.tenant_id = 'acme'
    DB-->>U: only Acme's projects
```

## Usage

### Controllers

```php
class ProjectController extends BaseController
{
    public function actionIndex()
    {
        return $this->render('index', [
            'projects' => Project::find()->all(), // already scoped
        ]);
    }

    public function actionDelete($id)
    {
        $this->requireRole('owner', 'admin');  // role inside the current tenant
        Project::findOne($id)?->delete();
        return $this->redirect(['index']);    // URL keeps tenant_id
    }
}
```

### Queue jobs and console commands

There is no request, so set the tenant explicitly:

```php
TenantContext::run($tenant, function () {
    Project::find()->each(...); // scoped to $tenant
});
```

### Cross-tenant access (admin, reports)

Always explicit, so it shows up in code review:

```php
Project::find()->withoutTenant()->count();          // one query

TenantContext::withoutTenant(fn() => Report::build()); // a block (reads + writes)
```

### Helpers

```php
tenant();   // current Tenant model or null
tenantid(); // current tenant id or null
```

## Data model

```mermaid
erDiagram
    users ||--o{ tenant_user : "belongs to"
    tenants ||--o{ tenant_user : "has members"
    tenants ||--o{ domains : "served at"
    tenants ||--o{ projects : "owns"

    users {
        int id PK
        string username UK
        string email UK
    }
    tenants {
        char36 id PK "UUID v7"
        string name
    }
    tenant_user {
        char36 tenant_id FK
        int user_id FK
        string role "owner, admin, ..."
    }
    domains {
        char36 tenant_id FK
        string domain UK
        bool is_primary
    }
    projects {
        int id PK
        char36 tenant_id FK "indexed"
        string name
    }
```

`projects` is the example tenant table. Add yours the same way: a `tenant_id` column (indexed) and a model extending `TenantActiveRecord`.

## Getting started

### Docker

```bash
git clone https://github.com/tonitomystery/yii2-multitenant.git
cd yii2-multitenant
cp .env.example .env    # set COOKIE_VALIDATION_KEY (openssl rand -hex 32)

docker compose up -d
docker compose exec php composer install
docker compose exec php php yii migrate --interactive=0
```

Open http://localhost:8000, sign up and create your first tenant.

### Local PHP

```bash
composer install
cp .env.example .env    # point DB_DSN to your MySQL, set COOKIE_VALIDATION_KEY
php yii migrate
php yii serve           # http://localhost:8080
```

## Tests

Tenant isolation is covered by tests that run on SQLite in memory (no MySQL needed):

```bash
TEST_DB_DSN=sqlite::memory: vendor/bin/codecept run unit TenantScopeTest
```

They check scoped reads, cross-tenant `findOne()`, fail-closed without a tenant, auto-injected `tenant_id`, blocked inserts into other tenants, immutable `tenant_id`, scoped `updateAll()`/`deleteAll()`, and `TenantContext::run()`.

## Roadmap

- [ ] Resolve tenant by subdomain / custom domain (`domains` table is ready)
- [ ] Database-per-tenant mode
- [ ] RBAC per tenant on top of `tenant_user.role`

## Author

**Antonio Maristany** — Healthcare Software Architect · DICOM & Cloud
[GitHub](https://github.com/tonitomystery) · [DicomLine](https://www.dicomline.com)

## License

BSD-3-Clause
