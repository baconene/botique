<?php

namespace Tests\Feature\Web;

use App\Models\Pos\Product;
use App\Models\Pos\Sale;
use App\Models\Pos\Staff;
use App\Services\Pos\PasswordHasher;
use App\Services\Pos\Reports\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Back-office Sales and Inventory reports: breakdowns, filters, periods, refunds, costing, exports, permissions. */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(int $role = 1, string $name = 'owner'): Staff
    {
        $s = new Staff(['username' => $name.random_int(100, 999), 'display_name' => ucfirst($name), 'role_id' => $role, 'active' => true]);
        $s->password_hash = PasswordHasher::hash('secret123');
        $s->save();

        return $s;
    }

    private function product(array $o = []): Product
    {
        $p = new Product(array_merge(['barcode' => 'BTQ'.random_int(100000, 999999), 'name' => 'Linen Dress', 'category' => 'Dresses',
            'size' => 'M', 'color' => 'Sage', 'price' => '100.00', 'cost' => '40.00', 'quantity' => 5, 'reorder_level' => 2], $o));
        $p->id = Product::newId();
        $p->save();

        return $p;
    }

    private int $next = 1000;

    /** A receipt with net 100.00 (+ tax unless given) and one line. */
    private function receipt(array $o = []): Sale
    {
        $net = $o['net'] ?? '100.00';
        $tax = $o['tax'] ?? '7.00';
        $sale = Sale::create([
            'number' => ++$this->next, 'sale_date' => $o['date'] ?? '2026-11-10 12:00:00', 'subtotal' => $net, 'discount_percent' => 0,
            'discount_amount' => 0, 'tax_rate' => 7, 'tax' => $tax, 'total' => number_format((float) $net + (float) $tax, 2, '.', ''),
            'payment_method' => $o['pay'] ?? 'Cash', 'amount_tendered' => 0, 'change_due' => 0, 'refunded' => $o['refunded'] ?? false,
            'refund_date' => $o['refund_date'] ?? null, 'note' => '', 'terminal' => $o['terminal'] ?? '', 'cashier' => $o['cashier'] ?? '',
            'channel' => $o['channel'] ?? '',
        ]);
        DB::table('sale_lines')->insert(['sale_number' => $sale->number, 'line_no' => 1, 'product_id' => '', 'barcode' => '', 'name' => $o['item'] ?? 'Dress',
            'size' => '', 'color' => '', 'unit_price' => $net, 'quantity' => 1, 'unit_cost' => $o['cost'] ?? null]);

        return $sale;
    }

    private function csv(string $url): array
    {
        $rows = array_map('str_getcsv', array_filter(explode("\n", $this->get($url)->assertOk()->streamedContent())));
        array_shift($rows);

        return $rows;
    }

    public function test_channel_recorded_at_and_payment_split_the_same_sales_without_tripling(): void
    {
        $this->actingAs($this->staff(), 'staff');
        $this->receipt(['channel' => 'Shopee', 'terminal' => 'Front Counter', 'cashier' => 'Maria', 'pay' => 'GCash']);
        $this->receipt(['terminal' => 'Front Counter', 'pay' => 'Cash', 'date' => '2026-11-11 09:00:00']);           // register: blank channel
        $this->receipt(['channel' => 'Online', 'cashier' => 'Bea', 'pay' => 'Old Wallet', 'date' => '2026-11-12 09:00:00']);  // blank terminal, historical tender

        $page = $this->get('/admin/reports/sales?from=2026-11-10&to=2026-11-16')->assertOk()
            ->assertSee('Sales channel')->assertSee('Recorded at')->assertSee('Recorded by')->assertSee('Payment method')
            ->assertSee('Not recorded')->assertSee('Old Wallet');
        $report = $page->viewData('report');
        $this->assertSame(30000, $report->current()['net']);
        foreach ($report->breakdowns() as $dim => $rows) {
            $this->assertSame(30000, (int) $rows->sum('net'), "$dim adds up to net sales once");
        }
        $b = $report->breakdowns();
        $this->assertEqualsCanonicalizing(['In store', 'Online', 'Shopee'], $b['channel']->pluck('label')->all());
        $this->assertSame(10000, $b['channel']->firstWhere('key', 'Shopee')['net']);
        $this->assertSame(2, $b['terminal']->firstWhere('key', 'Front Counter')['receipts']);
        $this->assertSame(10000, $b['payment']->firstWhere('key', 'GCash')['net']);
        $this->assertEqualsWithDelta(100 / 3, $b['channel']->firstWhere('key', 'Shopee')['share'], 0.001);
    }

    public function test_blank_channel_counts_as_in_store_and_filters_reconcile_with_rows_and_csv(): void
    {
        $this->actingAs($this->staff(), 'staff');
        $legacy = $this->receipt(['date' => '2026-11-10 10:00:00']);
        $instore = $this->receipt(['channel' => 'In store', 'date' => '2026-11-10 11:00:00']);
        $shopee = $this->receipt(['channel' => 'Shopee', 'pay' => 'GCash', 'net' => '250.00', 'tax' => '17.50']);
        $this->receipt(['channel' => 'Shopee', 'refunded' => true, 'refund_date' => '2026-11-20 10:00:00']);

        $range = 'from=2026-11-10&to=2026-11-16';
        $all = $this->get("/admin/reports/sales?$range")->viewData('report');
        $this->assertSame(['net' => 20000, 'receipts' => 2], array_intersect_key($all->breakdowns()['channel']->firstWhere('key', 'In store'), ['net' => 1, 'receipts' => 1]));

        $page = $this->get("/admin/reports/sales?$range&channel=In+store")->assertOk()
            ->assertSee($legacy->code)->assertSee($instore->code)->assertDontSee($shopee->code)
            ->assertSee('Channel:')->assertSee('Clear filters');
        $this->assertSame(20000, $page->viewData('report')->ledgerTotals()['net']);

        $f = $this->get("/admin/reports/sales?$range&channel=Shopee&payment=GCash")->viewData('report');
        $this->assertSame($all->breakdowns()['payment']->firstWhere('key', 'GCash')['net'], $f->ledgerTotals()['net']);
        $this->assertSame($all->current(), $f->current(), 'the summary is not narrowed by ledger filters');

        $rows = $this->csv("/admin/reports/sales/export?$range&channel=Shopee");
        $this->assertCount(2, $rows);                                                  // the paid one + the refunded one
        $paidNet = array_sum(array_map(fn ($r) => $r[2] === 'Paid' ? (float) $r[10] : 0, $rows));
        $this->assertEqualsWithDelta(250.00, $paidNet, 0.001);
        $this->assertSame(25000, $this->get("/admin/reports/sales?$range&channel=Shopee")->viewData('report')->ledgerTotals()['net']);
        $this->assertCount(4, $this->csv("/admin/reports/sales/export?$range"));
    }

    public function test_date_boundaries_and_previous_equivalent_period(): void
    {
        $this->actingAs($this->staff(), 'staff');
        $first = $this->receipt(['date' => '2026-11-10 00:00:00']);
        $last = $this->receipt(['date' => '2026-11-16 23:59:59']);
        $after = $this->receipt(['date' => '2026-11-17 00:00:00']);
        $this->receipt(['date' => '2026-11-09 23:59:59', 'net' => '50.00', 'tax' => '3.50']);   // previous period

        $page = $this->get('/admin/reports/sales?from=2026-11-10&to=2026-11-16')->assertOk()
            ->assertSee($first->code)->assertSee($last->code)->assertDontSee($after->code);
        $r = $page->viewData('report');
        $this->assertSame(2, $r->current()['receipts']);
        $this->assertSame('2026-11-03', $r->prevStart->toDateString());
        $this->assertSame(5000, $r->previous()['net']);
        $this->assertSame(10000, $r->current()['aov']);
        $page->assertSee('Up 300% vs previous');
    }

    public function test_refunds_by_sale_date_and_by_refund_date_are_separate_and_not_double_counted(): void
    {
        $this->actingAs($this->staff(), 'staff');
        $this->receipt();                                                                                         // paid
        $this->receipt(['refunded' => true, 'refund_date' => '2026-12-02 10:00:00']);                              // sold in, refunded later
        $this->receipt(['date' => '2026-10-01 10:00:00', 'refunded' => true, 'refund_date' => '2026-11-12 10:00:00']); // sold earlier, refunded in

        $r = $this->get('/admin/reports/sales?from=2026-11-10&to=2026-11-16')->assertOk()
            ->assertSee('by sale date')->assertSee('by refund date')->viewData('report');
        $this->assertSame(10000, $r->current()['net']);
        $this->assertSame([10700, 1], [$r->current()['refunded'], $r->current()['refunded_receipts']]);
        $this->assertSame(['amount' => 10700, 'receipts' => 1, 'from_earlier' => 1], $r->refundsIssued());
    }

    public function test_gross_profit_uses_sale_time_cost_and_marks_missing_costs_incomplete(): void
    {
        $this->actingAs($this->staff(), 'staff');
        DB::table('settings')->insert(['name' => 'TaxRatePercent', 'value' => '0']);
        $costed = $this->product(['price' => '80.00', 'cost' => '30.00']);
        $nocost = $this->product(['name' => 'Belt', 'price' => '20.00', 'cost' => '0']);
        $this->postJson('/admin/pos/sale', ['client_ref' => 'gp-1', 'payment_method' => 'Card',
            'lines' => [['product_id' => $costed->id, 'quantity' => 2], ['product_id' => $nocost->id, 'quantity' => 1]]])
            ->assertCreated()->assertJsonMissingPath('data.lines.0.unit_cost');
        $this->assertEqualsWithDelta(30.0, (float) DB::table('sale_lines')->where('product_id', $costed->id)->value('unit_cost'), 0.001);
        $this->assertNull(DB::table('sale_lines')->where('product_id', $nocost->id)->value('unit_cost'));

        $today = today()->toDateString();
        $before = $this->get("/admin/reports/sales?from=$today&to=$today")->assertOk()->assertSee('Incomplete')->viewData('report')->grossProfit();
        $this->assertSame(['costed_revenue' => 16000, 'cogs' => 6000, 'gross_profit' => 10000, 'status' => 'incomplete'],
            array_intersect_key($before, array_flip(['costed_revenue', 'cogs', 'gross_profit', 'status'])));

        $costed->update(['cost' => '70.00']);   // later cost change
        $after = $this->get("/admin/reports/sales?from=$today&to=$today")->viewData('report')->grossProfit();
        $this->assertSame($before, $after, 'historical margin is not rewritten by a cost change');

        // A sale recorded before cost capture (NULL cost) is shown as missing, not costed at today's price.
        $this->receipt(['date' => '2026-11-10 10:00:00']);
        $this->get('/admin/reports/sales?from=2026-11-10&to=2026-11-10')->assertSee('No costs recorded')->assertSee("Today's costs are not used", false);
    }

    public function test_inventory_costing_excludes_missing_costs_and_flags_stock_problems(): void
    {
        $this->actingAs($this->staff(), 'staff');
        $this->product(['name' => 'Costed', 'quantity' => 3]);                                // ext 120, retail 300
        $this->product(['name' => 'No cost', 'cost' => '0', 'quantity' => 4]);                // excluded
        $this->product(['name' => 'Below zero', 'quantity' => -2]);                           // flagged, excluded
        $this->product(['name' => 'Pricey cost', 'category' => 'Tops', 'cost' => '150.00', 'quantity' => 1]);

        $page = $this->get('/admin/reports/inventory')->assertOk()
            ->assertSee('Needs a look')->assertSee('without a cost')->assertSee('negative stock')->assertSee('Not recorded')->assertSee('Not profit');
        $s = $page->viewData('summary');
        $this->assertSame(['units' => 8, 'cost_value' => 27000, 'retail_value' => 80000, 'missing_cost_skus' => 1, 'missing_cost_units' => 4,
            'negative_skus' => 1, 'negative_units' => 2, 'check_skus' => 1], array_intersect_key($s, array_flip(['units', 'cost_value', 'retail_value',
                'missing_cost_skus', 'missing_cost_units', 'negative_skus', 'negative_units', 'check_skus'])));
        $this->assertSame($s['cost_value'], (int) $page->viewData('breakdown')->sum('cost_value'));

        $rows = $this->csv('/admin/reports/inventory/export');
        $this->assertEqualsWithDelta(270.00, array_sum(array_map(fn ($r) => (float) $r[9], $rows)), 0.001);
        $noCost = collect($rows)->firstWhere(1, 'No cost');
        $this->assertSame('', $noCost[8]);
        $this->assertStringContainsString('Cost not recorded', $noCost[12]);

        $this->get('/admin/reports/inventory?cost=missing')->assertSee('No cost')->assertDontSee('Below zero');
        $this->get('/admin/reports/inventory?stock=negative')->assertSee('Below zero')->assertDontSee('Pricey cost');
        $this->get('/admin/reports/inventory?cost=bogus')->assertSessionHasErrors('cost');
    }

    public function test_report_pages_and_exports_follow_permissions(): void
    {
        $this->actingAs($this->staff(3, 'cashier'), 'staff');
        foreach (['/admin/reports/sales', '/admin/reports/sales/export', '/admin/reports/inventory', '/admin/reports/inventory/export'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->actingAs($this->staff(4, 'clerk'), 'staff');
        $this->get('/admin/reports/inventory/export')->assertOk();
        $this->get('/admin/reports/sales/export')->assertForbidden();
        $this->actingAs($this->staff(2, 'manager'), 'staff');
        $this->get('/admin/reports/sales/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_empty_and_all_refunded_periods(): void
    {
        $this->actingAs($this->staff(), 'staff');
        $this->get('/admin/reports/sales?from=2025-01-01&to=2025-01-31')->assertOk()->assertSee('No completed sales in this period')
            ->assertDontSee('What changed')->assertSee('No receipts in this period');
        $this->receipt(['date' => '2025-03-03 10:00:00', 'refunded' => true, 'refund_date' => '2025-03-04 10:00:00']);
        $r = $this->get('/admin/reports/sales?from=2025-03-01&to=2025-03-07')->assertOk()
            ->assertSee('No completed sales in this period')->assertSee('was refunded')->viewData('report');
        $this->assertSame([0, null, 10700], [$r->current()['net'], $r->current()['aov'], $r->current()['refunded']]);
    }

    public function test_low_volume_and_zero_comparison_are_stated(): void
    {
        $this->actingAs($this->staff(), 'staff');
        $this->receipt(['date' => '2025-05-05 10:00:00', 'channel' => 'Shopee']);
        $this->get('/admin/reports/sales?from=2025-05-01&to=2025-05-07')->assertOk()
            ->assertSee('Low volume')->assertSee('No sales in the previous period')
            ->assertSee('nothing to compare net sales with yet')->assertSee('Shopee accounted for 100% of net sales (1 receipt)');
        $this->assertSame(SalesReport::NOT_RECORDED_LABEL, SalesReport::label(SalesReport::NOT_RECORDED));
    }

    public function test_api_summary_contract_is_unchanged(): void
    {
        $owner = $this->staff();
        $token = $owner->createToken('test')->plainTextToken;
        $keys = array_keys($this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson('/api/v1/reports/summary')->assertOk()->json('data'));
        $this->assertSame(['from', 'to', 'sales_count', 'items_sold', 'net_sales', 'discounts', 'tax', 'by_payment_method', 'by_channel',
            'refunded_total', 'top_items', 'low_stock_items'], $keys);
    }
}
