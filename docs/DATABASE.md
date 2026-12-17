# Database design

Original migrations (15) are retained; migration order remains unchanged. New migrations:
1. Extend existing tables with soft deletes, service category code, snapshot name, discount/notes, scoped logs and indexes. Add branch-specific services, service records, invoice/items/payments, reviews, customer notifications.
2. Ensure Sanctum personal access tokens table exists (guarded if already published).
3. Protect app tables from Supabase Data API anonymous/authenticated direct access.
4. Add spareparts, branch inventories, stock transactions and used-part snapshots.

```mermaid
erDiagram
    USERS ||--o{ VEHICLES : owns
    BRANCHES ||--o{ USERS : manages
    BRANCHES ||--o{ MECHANICS : employs
    BRANCHES ||--o{ BOOKING_SLOTS : offers
    BRANCHES ||--o{ BRANCH_SERVICES : configures
    SERVICES ||--o{ BRANCH_SERVICES : offered
    SERVICE_CATEGORIES ||--o{ SERVICES : groups
    VEHICLES ||--o{ BOOKINGS : receives
    BRANCHES ||--o{ BOOKINGS : hosts
    BOOKING_SLOTS ||--o{ BOOKINGS : reserves
    MECHANICS o|--o{ BOOKINGS : assigned
    BOOKINGS ||--o{ BOOKING_SERVICES : contains
    SERVICES ||--o{ BOOKING_SERVICES : priced_snapshot
    BOOKINGS ||--o{ BOOKING_HISTORIES : changes
    BOOKINGS ||--o| SERVICE_RECORDS : results
    BOOKINGS ||--o| INVOICES : generates
    INVOICES ||--o{ INVOICE_ITEMS : details
    INVOICES ||--o{ PAYMENTS : settles
    BOOKINGS ||--o| REVIEWS : feedback
    USERS ||--o{ CUSTOMER_NOTIFICATIONS : receives
    BRANCHES ||--o{ INVENTORIES : stocks
    SPAREPARTS ||--o{ INVENTORIES : stored
    INVENTORIES ||--o{ INVENTORY_TRANSACTIONS : tracks
    SERVICE_RECORDS ||--o{ SERVICE_RECORD_PARTS : uses
```

Use `managed_branch_id` only for branch-admin accounts. The role is stored by Spatie, not in a column. Every booking links to exactly one branch; children resolve branch through booking. The actor's authenticated role and branch are evaluated on each request. Existing FK definitions are preserved; destructive deletion is avoided in the API, with master records archived and transaction rows retained. For PostgreSQL production, test constraints and lock behavior in staging; do not manually renumber migration files or reset the database.
