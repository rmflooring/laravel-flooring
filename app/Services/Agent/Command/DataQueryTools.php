<?php

namespace App\Services\Agent\Command;

use App\Models\User;
use App\Services\Agent\AgentToolValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Lets the Agent answer open questions from the data ("which jobs used this product?",
 * "how much of it did we sell this year?") by writing its own read-only SQL.
 *
 * Safety, in layers:
 *   1. Only the business tables in TABLES can be named. Every other table in the database
 *      (logins, sessions, card data, tokens, staff messages, audit log...) is refused by name,
 *      and a query can't reach a table without naming it (one SELECT, no dynamic SQL).
 *   2. Secret and HR columns are refused by name, and dropped from results (for SELECT *).
 *   3. One SELECT/WITH statement only; no comments, INTO, locking, sleep/file functions,
 *      other schemas.
 *   4. It runs on its own connection inside START TRANSACTION READ ONLY, with a time limit,
 *      so even something that slipped through can't change anything.
 */
class DataQueryTools
{
    private const CONNECTION = 'agent_readonly';

    private const MAX_ROWS = 200;

    private const MAX_CELL = 300;

    private const TIME_LIMIT_SECONDS = 15;

    /** Table => what it holds, for the agent. Anything not here can't be queried. */
    public const TABLES = [
        // Customers and jobs
        'customers' => 'Customers (parent/billing customers and job site customers). parent_id links a job site to its parent.',
        'customer_contacts' => 'Extra contacts on a customer.',
        'customer_types' => 'Customer types.',
        'opportunities' => 'Jobs. job_no, status, parent_customer_id and job_site_customer_id (customers), project_manager_id, sales_person_1/2 (employees.id).',
        'opportunity_sources' => 'Where a job came from (lead source).',
        'opportunity_notes' => 'Notes on jobs.',
        'opportunity_documents' => 'Files and photos on jobs (metadata only).',
        'opportunity_document_labels' => 'Document labels.',
        'project_managers' => 'Customers\' project managers (people at the restoration company).',
        'incoming_leads' => 'Website/incoming leads.',
        'rfms' => 'Site measures (RFMs) booked on jobs.',
        'calendar_events' => 'Calendar events (measures, installs, pickups...).',
        'flooring_sign_offs' => 'Flooring sign-off forms.',
        'flooring_sign_off_items' => 'Lines on a sign-off.',
        'review_requests' => 'Google review requests sent to customers.',
        'showroom_visits' => 'Showroom visits.',
        'sms_conversations' => 'Text message conversations with customers.',
        'sms_messages' => 'Text messages with customers.',
        // Estimates and sales
        'estimates' => 'Estimates on jobs. status, totals.',
        'estimate_rooms' => 'Rooms on an estimate.',
        'estimate_items' => 'Estimate lines (material, labour, freight).',
        'sales' => 'Sales (contracts). status, totals, opportunity_id, customer_id. Soft deleted (deleted_at).',
        'sale_rooms' => 'Rooms on a sale.',
        'sale_items' => 'Sale lines (material, labour, freight), with quantity, unit, sell and cost.',
        'sale_change_orders' => 'Change orders on sales.',
        'sale_change_order_rooms' => 'Rooms on a change order.',
        'sale_change_order_items' => 'Lines on a change order.',
        'sale_payments' => 'Deposits/payments recorded on sales.',
        // Invoicing and money
        'invoices' => 'Invoices to customers. status, totals, amount_paid, voided_at. Soft deleted.',
        'invoice_rooms' => 'Rooms on an invoice.',
        'invoice_items' => 'Invoice lines.',
        'invoice_payments' => 'Payments received on invoices.',
        'customer_payments' => 'Customer payments.',
        'customer_credits' => 'Customer credits.',
        'customer_credit_applications' => 'Credits applied to invoices.',
        'customer_returns' => 'Customer returns.',
        'customer_return_items' => 'Lines on a customer return.',
        'payment_terms' => 'Payment terms.',
        'tax_rates' => 'Tax rates.',
        'tax_rate_groups' => 'Tax groups.',
        'tax_rate_group_items' => 'Rates in a tax group.',
        'gl_accounts' => 'GL accounts.',
        // Buying
        'vendors' => 'Suppliers/vendors (company_name).',
        'vendor_reps' => 'Vendor sales reps.',
        'vendor_vendor_rep' => 'Which reps belong to which vendor.',
        'purchase_orders' => 'Purchase orders to vendors. status, sale_id, vendor_id. Soft deleted.',
        'purchase_order_items' => 'PO lines: item_name, quantity, cost, sale_item_id, product_style_id.',
        'bills' => 'Vendor bills. Soft deleted.',
        'bill_items' => 'Lines on a vendor bill.',
        'vendor_credit_memos' => 'Vendor credit memos.',
        // Products
        'product_types' => 'Product types (e.g. Vinyl Plank, Carpet).',
        'product_lines' => 'Product lines: name, manufacturer, collection, product_type_id, vendor_id.',
        'product_styles' => 'Styles/colours within a line: name, color, sku, style_number, cost/sell price, status.',
        'unit_measures' => 'Units.',
        'labour_types' => 'Labour types.',
        'labour_items' => 'Labour catalog.',
        'freight_items' => 'Freight catalog.',
        // Warehouse and installs
        'installers' => 'Installers (subcontractors).',
        'work_orders' => 'Work orders for installers on sales. Soft deleted.',
        'work_order_items' => 'Lines on a work order.',
        'work_order_item_materials' => 'Materials on a work order line.',
        'pick_tickets' => 'Warehouse pick tickets.',
        'pick_ticket_items' => 'Lines on a pick ticket.',
        'packing_lists' => 'Packing lists.',
        'packing_list_items' => 'Lines on a packing list.',
        'inventory_receipts' => 'Material received into inventory (from POs).',
        'inventory_allocations' => 'Inventory allocated to sales.',
        'inventory_returns' => 'Returns to vendors.',
        'inventory_return_items' => 'Lines on a vendor return.',
        'inventory_transactions' => 'Inventory movements.',
        'quick_returns' => 'Quick returns.',
        'quick_return_items' => 'Lines on a quick return.',
        // Samples
        'samples' => 'Showroom samples.',
        'sample_sets' => 'Sample sets.',
        'sample_set_items' => 'Samples in a set.',
        'sample_checkouts' => 'Samples checked out to customers.',
        // Staff (names only: no logins or HR details)
        'users' => 'Floor Manager users (staff): name, email.',
        'employees' => 'Employees: names, job title (salespeople are employees).',
        'roles' => 'Staff roles.',
        'model_has_roles' => 'Which user has which role (model_id = users.id).',
    ];

    /** Columns never shown, in any table: logins, tokens, encrypted data. */
    private const SECRET_COLUMN = '/password|remember_token|(^|_)token$|secret|encrypted|recovery_codes|^sin_|endpoint_hash|public_key|date_of_birth|emergency_contact/i';

    /** Extra columns refused when the query names the table. */
    private const TABLE_HIDDEN_COLUMNS = [
        'employees' => ['address_line1', 'address_line2', 'city', 'province', 'postal_code', 'notes', 'sin_last4', 'sin_on_file', 'date_of_birth'],
        'users' => ['push_preferences'],
    ];

    private const BLOCKED_WORDS = [
        'into', 'outfile', 'dumpfile', 'load_file', 'sleep', 'benchmark', 'get_lock', 'release_lock',
        'release_all_locks', 'is_free_lock', 'is_used_lock', 'master_pos_wait', 'master_gtid_wait',
        'update', 'lock', 'procedure', 'handler', 'information_schema', 'performance_schema', 'mysql', 'sys',
    ];

    /** @var array<string, array<int, string>>|null table => columns, for every table in the database */
    private ?array $schema = null;

    public function describe(User $user, array $in): array
    {
        $tables = collect((array) ($in['tables'] ?? []))->map(fn ($t) => strtolower(trim((string) $t)))->filter()->unique()->values();

        if ($tables->isEmpty()) {
            $rows = collect(DB::select('select table_name t, table_rows r from information_schema.tables where table_schema = database()'))
                ->mapWithKeys(fn ($r) => [strtolower($r->t) => (int) $r->r]);

            return [
                'result' => [
                    'tables' => collect(self::TABLES)
                        ->filter(fn ($about, $t) => $rows->has($t))
                        ->map(fn ($about, $t) => ['table' => $t, 'about' => $about, 'approx_rows' => $rows[$t]])
                        ->values()->all(),
                    'next' => 'Call describe_data with the tables you need to see their columns.',
                ],
                'cards' => [],
                'summary' => 'describe_data(list tables)',
            ];
        }

        $unknown = $tables->reject(fn ($t) => isset(self::TABLES[$t]) && isset($this->schema()[$t]));
        if ($unknown->isNotEmpty()) {
            throw new AgentToolValidationException('Not available: ' . $unknown->implode(', ') . '. Call describe_data with no tables for the list.');
        }

        $fks = collect(DB::select(
            'select table_name t, column_name c, referenced_table_name rt, referenced_column_name rc
               from information_schema.key_column_usage
              where table_schema = database() and referenced_table_name is not null'
        ))->groupBy(fn ($r) => strtolower($r->t));

        $out = [];
        foreach ($tables->take(8) as $table) {
            $hidden = self::TABLE_HIDDEN_COLUMNS[$table] ?? [];
            $links = collect($fks[$table] ?? [])->mapWithKeys(fn ($r) => [$r->c => "{$r->rt}.{$r->rc}"]);
            $columns = [];
            foreach (DB::select("show columns from `{$table}`") as $col) {
                if ($this->isSecretColumn($col->Field) || in_array($col->Field, $hidden, true)) {
                    continue;
                }
                $columns[] = array_filter([
                    'name' => $col->Field,
                    'type' => $col->Type,
                    'links_to' => $links[$col->Field] ?? null,
                    'values' => $this->sampleValues($table, $col->Field, $col->Type),
                ], fn ($v) => $v !== null);
            }
            $out[] = ['table' => $table, 'about' => self::TABLES[$table], 'columns' => $columns];
        }

        return [
            'result' => ['tables' => $out],
            'cards' => [],
            'summary' => 'describe_data(' . $tables->implode(', ') . ')',
        ];
    }

    public function query(User $user, array $in): array
    {
        $sql = trim((string) ($in['sql'] ?? ''));
        $sql = rtrim($sql, "; \t\n\r");
        if ($sql === '') {
            throw new AgentToolValidationException('sql is required.');
        }

        $this->check($sql);

        $started = microtime(true);
        $db = $this->connection();
        try {
            $db->statement('START TRANSACTION READ ONLY');
            $rows = $db->select('SET STATEMENT max_statement_time=' . self::TIME_LIMIT_SECONDS . ' FOR ' . $sql);
        } catch (\Illuminate\Database\QueryException $e) {
            $message = $e->getPrevious()?->getMessage() ?? $e->getMessage();
            $message = preg_replace('/^SQLSTATE\[\w+\]: [^:]+: \d+ /', '', $message);
            throw new AgentToolValidationException('The query failed: ' . mb_substr($message, 0, 300));
        } finally {
            try {
                $db->statement('ROLLBACK');
            } catch (\Throwable) {
            }
        }
        $ms = (int) round((microtime(true) - $started) * 1000);

        $total = count($rows);
        $rows = array_slice($rows, 0, self::MAX_ROWS);
        $columns = $rows ? array_keys((array) $rows[0]) : [];
        $columns = array_values(array_filter($columns, fn ($c) => ! $this->isSecretColumn($c)));

        $data = array_map(function ($row) use ($columns) {
            $row = (array) $row;

            return array_map(function ($c) use ($row) {
                $v = $row[$c] ?? null;

                return is_string($v) && mb_strlen($v) > self::MAX_CELL ? mb_substr($v, 0, self::MAX_CELL) . '…' : $v;
            }, $columns);
        }, $rows);

        Log::info('[Agent] data query', ['user_id' => $user->id, 'rows' => $total, 'ms' => $ms, 'sql' => mb_substr($sql, 0, 2000)]);

        return [
            'result' => array_filter([
                'columns' => $columns,
                'rows' => $data,
                'row_count' => $total,
                'truncated' => $total > self::MAX_ROWS ? "Only the first " . self::MAX_ROWS . " of {$total} rows are shown. Aggregate (COUNT/SUM/GROUP BY) or add a LIMIT." : null,
            ], fn ($v) => $v !== null),
            'cards' => [],
            'summary' => 'run_query: ' . ($in['purpose'] ?? '') . " ({$total} rows, {$ms} ms) — " . mb_substr(preg_replace('/\s+/', ' ', $sql), 0, 500),
        ];
    }

    /** Refuse anything other than one plain SELECT over the allowed tables and columns. */
    public function check(string $sql): void
    {
        if (strlen($sql) > 8000) {
            throw new AgentToolValidationException('That query is too long.');
        }

        // Look at the SQL with string literals blanked out, so a search for 'update' isn't refused
        $code = preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'|\"(?:[^\"\\\\]|\\\\.|\"\")*\"/s", "''", $sql);
        if ($code === null || preg_match("/['\"]/", str_replace("''", '', $code))) {
            throw new AgentToolValidationException('Unbalanced quotes in the query.');
        }

        if (! preg_match('/^\s*\(?\s*(select|with)\b/i', $code)) {
            throw new AgentToolValidationException('Only a SELECT (or WITH ... SELECT) query is allowed.');
        }
        if (str_contains($code, ';')) {
            throw new AgentToolValidationException('One statement only (no semicolons).');
        }
        if (preg_match('/--|#|\/\*/', $code)) {
            throw new AgentToolValidationException('No comments in the query.');
        }
        if (str_contains($code, '@')) {
            throw new AgentToolValidationException('Variables (@) aren\'t allowed.');
        }

        preg_match_all('/`([^`]+)`|([A-Za-z_][A-Za-z0-9_$]*)/', $code, $m, PREG_SET_ORDER);
        $words = collect($m)->map(fn ($x) => strtolower($x[1] !== '' ? $x[1] : $x[2]))->unique();

        $schema = $this->schema();
        $schemas = collect(DB::select('show databases'))->map(fn ($r) => strtolower(array_values((array) $r)[0]));

        foreach ($words as $w) {
            if (in_array($w, self::BLOCKED_WORDS, true)) {
                throw new AgentToolValidationException("\"{$w}\" isn't allowed in a query. Only plain reads.");
            }
            if ($schemas->contains($w)) {
                throw new AgentToolValidationException('Query this database only, without a database name.');
            }
            if (isset($schema[$w]) && ! isset(self::TABLES[$w])) {
                throw new AgentToolValidationException("The table {$w} isn't available (if it's only an alias, rename it).");
            }
            if ($this->isSecretColumn($w) && $this->columnExists($w)) {
                throw new AgentToolValidationException("The column {$w} isn't available.");
            }
        }
        foreach (self::TABLE_HIDDEN_COLUMNS as $table => $hidden) {
            if ($words->contains($table)) {
                if ($bad = $words->intersect($hidden)->first()) {
                    throw new AgentToolValidationException("{$table}.{$bad} isn't available.");
                }
                if (preg_match('/(^|[\s,])(\w+\.)?\*\s*(,|from\b)/i', $code)) {
                    throw new AgentToolValidationException("Name the columns you need from {$table} instead of *.");
                }
            }
        }
    }

    private function isSecretColumn(string $column): bool
    {
        return (bool) preg_match(self::SECRET_COLUMN, $column);
    }

    private function columnExists(string $column): bool
    {
        foreach ($this->schema() as $cols) {
            if (in_array($column, $cols, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, array<int, string>> */
    private function schema(): array
    {
        return $this->schema ??= collect(DB::select(
            'select table_name t, column_name c from information_schema.columns where table_schema = database()'
        ))->groupBy(fn ($r) => strtolower($r->t))
            ->map(fn ($cols) => $cols->map(fn ($r) => strtolower($r->c))->all())
            ->all();
    }

    /** The values a short code column takes (status, item_type, unit...), so the agent filters on real ones. */
    private function sampleValues(string $table, string $column, string $type): ?array
    {
        if (! preg_match('/^(varchar|char|enum)/i', $type)
            || ! preg_match('/(^|_)(status|type|kind|unit|channel|category|method|source|destination|state)$/i', $column)) {
            return null;
        }

        $values = DB::table($table)->whereNotNull($column)->distinct()->limit(21)->pluck($column);

        return $values->count() <= 20 ? $values->all() : null;
    }

    /** A separate connection, so READ ONLY transactions never mix with the app's own. */
    private function connection(): \Illuminate\Database\Connection
    {
        if (! config('database.connections.' . self::CONNECTION)) {
            config(['database.connections.' . self::CONNECTION => config('database.connections.' . config('database.default'))]);
        }

        return DB::connection(self::CONNECTION);
    }
}
