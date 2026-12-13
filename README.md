# Inventory Management System

![Tests](https://github.com/Hemprataprana/inventory-management-system/actions/workflows/tests.yml/badge.svg)

A multi-store inventory platform. A central warehouse buys stock and allocates it to stores. Stores confirm receipt, sell, write off damaged items, and request restocks. Every unit is traceable through an append-only ledger.

**Stack:** Laravel, MySQL, JWT authentication, jQuery + AJAX, Bootstrap, Chart.js, PHPUnit, GitHub Actions.

![Admin dashboard](docs/screenshots/admin-dashboard.png)

## Features

**Admin**
- Approves new store users, manages stores, categories and products (image upload, search, filters)
- Receives and adjusts warehouse stock, allocates stock to stores
- Reviews restock requests: full or partial approval creates the allocation in one step
- Dashboards with charts and low-stock alerts, reports with CSV and PDF export
- Searchable audit log of every change and sign-in

**Store user** (after admin approval)
- Confirms or rejects incoming allocations
- Records sales and usage, reports damaged or expired items
- Raises restock requests, sees its own stock and history

**Platform**
- JWT API with refresh, role and approval middleware, rate limiting
- Changing a password signs out every other device
- Automatic session refresh with an expiry warning

## Screenshots

| Warehouse stock | New allocation |
|---|---|
| ![Warehouse](docs/screenshots/warehouse.png) | ![New allocation](docs/screenshots/allocation-create.png) |

| Reviewing a stock request | Reports |
|---|---|
| ![Request review](docs/screenshots/requests-review.png) | ![Reports](docs/screenshots/reports.png) |

| Audit log | Store dashboard |
|---|---|
| ![Audit log](docs/screenshots/audit-log.png) | ![Store dashboard](docs/screenshots/store-dashboard.png) |

| Store stock actions | Test suite |
|---|---|
| ![My stock](docs/screenshots/store-stock-actions.png) | ![Tests passing](docs/screenshots/tests-passing.png) |

## How it works

```mermaid
flowchart LR
    Browser["Browser<br/>Blade + jQuery + AJAX"] -->|"JSON + Bearer token"| API["Laravel REST API"]
    API --> MW["Middleware<br/>auth, approved, role, audit"]
    MW --> Ctrl["Controllers<br/>validation"]
    Ctrl --> Svc["Services<br/>StockService, AllocationService,<br/>StockRequestService, ReportService"]
    Svc -->|"transactions + row locks"| DB[("MySQL")]
    MW -->|"append-only"| Audit[("audit_logs")]
```

### Stock allocation

```mermaid
sequenceDiagram
    participant A as Admin
    participant S as Service layer
    participant W as Warehouse stock
    participant T as Store user
    participant ST as Store stock
    A->>S: Allocate 30 units to a store
    S->>W: lock row, deduct 30, write ledger row
    Note over S: all lines succeed together or nothing changes
    S-->>A: Allocation pending
    T->>S: Confirm receipt
    S->>ST: lock row, add 30, write ledger row
    S-->>T: Allocation received
    Note over A,T: Cancel (admin) or reject (store) returns the stock to the warehouse
```

## Data model

```mermaid
erDiagram
    USERS }o--o| STORES : "works at"
    CATEGORIES ||--o{ PRODUCTS : groups
    PRODUCTS ||--o| WAREHOUSE_STOCK : "central quantity"
    PRODUCTS ||--o{ STORE_STOCK : "per store quantity"
    STORES ||--o{ STORE_STOCK : holds
    STORES ||--o{ ALLOCATIONS : receives
    ALLOCATIONS ||--|{ ALLOCATION_ITEMS : contains
    STORES ||--o{ STOCK_REQUESTS : raises
    STOCK_REQUESTS ||--|{ STOCK_REQUEST_ITEMS : contains
    STOCK_REQUESTS }o--o| ALLOCATIONS : "fulfilled by"
    PRODUCTS ||--o{ STOCK_MOVEMENTS : "ledger"
    STORES ||--o{ DAMAGE_REPORTS : reports
    USERS ||--o{ AUDIT_LOGS : performs

    USERS {
        bigint id PK
        string email
        string role "admin or store"
        string status "pending, approved, rejected, blocked"
        bigint store_id FK
        timestamp password_changed_at
    }
    STOCK_MOVEMENTS {
        bigint id PK
        bigint product_id FK
        bigint store_id FK "null means warehouse"
        string type "purchase, allocate, receive, sale, damage, adjust, return"
        string direction "in or out"
        int quantity
        int balance_after
    }
    ALLOCATIONS {
        bigint id PK
        string reference_no
        bigint store_id FK
        string status "pending, received, cancelled, rejected"
    }
```

## Design decisions worth reading

- **Stock never goes negative.** Every change goes through one `StockService`: a database transaction, a row lock (`lockForUpdate`), a check, then the update and a ledger row. An unsigned column is a second guard in MySQL.
- **Allocations are all-or-nothing.** A request for ten products either moves all ten or none, and locks are taken in a fixed order to avoid deadlocks.
- **The ledger is append-only and reconciles.** For every product: `warehouse + stores + sold/written off = purchased net of adjustments`. A test proves it after a mixed sequence of operations.
- **Closing an allocation is idempotent.** The allocation row is locked and its status re-checked inside the transaction, so two people can't receive or cancel the same one.
- **JWT with revocation.** Tokens carry a password version. Changing a password invalidates every older token without a lookup per request. Blocked users and deactivated stores lose access at once, because status is checked on every request.
- **Audit by middleware.** One middleware records every successful change (route, ids, user, IP) and never stores request bodies.
- **Safe exports.** CSV cells that start with `=`, `+`, `-` or `@` are neutralised to prevent spreadsheet formula injection.

## Run it locally

Requirements: PHP 8.2 or newer, Composer, MySQL.

```bash
composer install
cp .env.example .env          # on Windows Command Prompt: copy .env.example .env
php artisan key:generate
php artisan jwt:secret
```

Create an empty MySQL database (for example `inventory_system`), put its name and credentials in `.env` (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), then:

```bash
php artisan migrate
php artisan storage:link
php artisan admin:create      # asks for the admin's name, email and password
php artisan serve
```

Open http://127.0.0.1:8000 and sign in as the admin. New store users register at `/register`, then wait for the admin to approve them and assign a store.

## Tests

Create a second, empty database named `inventory_system_test`, then run:

```bash
php artisan test
```

The tests run only against that database (configured in `phpunit.xml`) and refuse to run on any database whose name does not end in `_test`. The suite has 61 tests covering stock rules, allocation, restock requests, store operations, authorization, the audit log, and the ledger invariant. It also runs on every push through GitHub Actions.

A Postman collection that walks through the whole business flow is in `docs/postman/`.

## API overview

| Area | Examples |
|---|---|
| Auth | `POST /api/auth/login`, `register`, `refresh`, `logout`, `GET /api/auth/me` |
| Profile | `PUT /api/profile`, `POST /api/profile/password`, `GET /api/profile/activity` |
| Admin | `/api/admin/users`, `stores`, `categories`, `products`, `warehouse/*`, `allocations`, `stock-requests`, `reports/*`, `audit-logs` |
| Store | `/api/store/allocations`, `stock`, `stock-out`, `damage-reports`, `stock-requests`, `movements`, `reports/*` |

## Author

Built by Hem Pratap Rana.