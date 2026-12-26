<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

#[Signature('inventory:reconcile-balances {--tenant= : Limit the check to a tenant ID} {--limit=100 : Maximum mismatches to display (1-1000)}')]
#[Description('Compare stored inventory balances with their immutable movement ledger')]
class ReconcileInventoryBalances extends Command
{
    public function handle(): int
    {
        $tenantId = $this->option('tenant');
        if ($tenantId !== null && (! ctype_digit((string) $tenantId) || (int) $tenantId < 1)) {
            $this->error('The tenant option must be a positive integer ID.');

            return self::INVALID;
        }

        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 1000) {
            $this->error('The limit must be between 1 and 1000.');

            return self::INVALID;
        }

        $ledger = DB::table('inventory_movements')
            ->select('tenant_id', 'warehouse_id', 'product_id')
            ->selectRaw("SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END) AS ledger_quantity")
            ->groupBy('tenant_id', 'warehouse_id', 'product_id');
        $keys = DB::table('inventory_movements')->select('tenant_id', 'warehouse_id', 'product_id')
            ->union(DB::table('inventory_balances')->select('tenant_id', 'warehouse_id', 'product_id'));

        $differences = DB::query()
            ->fromSub($keys, 'stock_keys')
            ->leftJoinSub($ledger, 'ledger', function (JoinClause $join): void {
                $join->on('ledger.tenant_id', '=', 'stock_keys.tenant_id')
                    ->on('ledger.warehouse_id', '=', 'stock_keys.warehouse_id')
                    ->on('ledger.product_id', '=', 'stock_keys.product_id');
            })
            ->leftJoin('inventory_balances as balance', function (JoinClause $join): void {
                $join->on('balance.tenant_id', '=', 'stock_keys.tenant_id')
                    ->on('balance.warehouse_id', '=', 'stock_keys.warehouse_id')
                    ->on('balance.product_id', '=', 'stock_keys.product_id');
            })
            ->when($tenantId !== null, fn (Builder $query): Builder => $query->where('stock_keys.tenant_id', (int) $tenantId))
            ->whereRaw('COALESCE(balance.quantity_on_hand, 0) <> COALESCE(ledger.ledger_quantity, 0)');

        $count = (clone $differences)->count();
        if ($count === 0) {
            $this->info('Inventory balances match the movement ledger.');

            return self::SUCCESS;
        }

        $rows = (clone $differences)
            ->select('stock_keys.tenant_id', 'stock_keys.warehouse_id', 'stock_keys.product_id')
            ->selectRaw('COALESCE(balance.quantity_on_hand, 0) AS balance_quantity')
            ->selectRaw('COALESCE(ledger.ledger_quantity, 0) AS ledger_quantity')
            ->orderBy('stock_keys.tenant_id')->orderBy('stock_keys.warehouse_id')->orderBy('stock_keys.product_id')
            ->limit($limit)->get();

        $this->table(
            ['Tenant ID', 'Warehouse ID', 'Product ID', 'Balance', 'Ledger'],
            $rows->map(fn (object $row): array => [
                $row->tenant_id,
                $row->warehouse_id,
                $row->product_id,
                $row->balance_quantity,
                $row->ledger_quantity,
            ])->all(),
        );
        $message = "Inventory balance reconciliation found {$count} mismatch(es).";
        $this->error($message);
        Log::critical($message, ['tenant_id' => $tenantId === null ? null : (int) $tenantId]);

        return self::FAILURE;
    }
}
