<?php

namespace Tests\Feature\Web;

use App\Models\Pos\Product;
use App\Models\Pos\Sale;
use App\Models\Pos\Staff;
use App\Services\Pos\Finance\FinanceSettings;
use App\Services\Pos\Finance\Ledger;
use App\Services\Pos\Finance\Range;
use App\Services\Pos\PasswordHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Financials: ledger, adjustments, cancellations (no deletes, idempotent), periods, performance, recap, tender QR. */
class FinancialsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(int $role, string $name): Staff
    {
        $s = new Staff(['username' => $name, 'display_name' => ucfirst($name), 'role_id' => $role, 'active' => true]);
        $s->password_hash = PasswordHasher::hash('secret123');
        $s->save();

        return $s;
    }

    private function product(): Product
    {
        $p = new Product(['name' => 'Nycah Signature', 'brand' => 'Nycah', 'category' => 'Unisex T-Shirts', 'size' => 'M', 'color' => 'Black',
            'price' => '500.00', 'cost' => '0', 'quantity' => 20, 'barcode' => 'NYC'.random_int(100000, 999999)]);
        $p->id = Product::newId();
        $p->save();

        return $p;
    }

    private function sell(Product $p, int $qty, string $tender, string $channel, string $ref): Sale
    {
        $r = $this->postJson('/admin/pos/sale', ['client_ref' => $ref, 'payment_method' => $tender, 'channel' => $channel,
            'lines' => [['product_id' => $p->id, 'quantity' => $qty]]])->assertCreated();

        return Sale::findOrFail((int) $r->json('data.number'));
    }

    private function setTax(string $rate): void
    {
        DB::table('settings')->updateOrInsert(['name' => 'TaxRatePercent'], ['value' => $rate]);
    }

    public function test_adjustments_are_idempotent_and_cancelling_adds_a_reversal(): void
    {
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $body = ['client_ref' => 'form-1', 'entry_date' => now()->toDateString(), 'amount' => '1500.50', 'category' => 'Shipping & delivery', 'tender' => 'GCash', 'description' => 'Courier'];

        $this->post('/admin/financials/adjustments/expense', $body)->assertRedirect();
        $this->post('/admin/financials/adjustments/expense', $body)->assertRedirect();   // double submit
        $this->assertSame(1, DB::table('pos_fin_adjustments')->count());
        $adj = DB::table('pos_fin_adjustments')->first();
        $this->assertSame('ADJ-00001', $adj->code);
        $this->assertSame(-150050, (int) $adj->amount_cents);

        $this->post("/admin/financials/adjustments/{$adj->id}/cancel", ['client_ref' => 'c-1', 'reason' => 'entered twice'])->assertRedirect();
        $this->post("/admin/financials/adjustments/{$adj->id}/cancel", ['client_ref' => 'c-2', 'reason' => 'again'])->assertRedirect();
        $this->assertSame(2, DB::table('pos_fin_adjustments')->count());   // original kept + one reversal
        $this->assertNotNull(DB::table('pos_fin_adjustments')->find($adj->id)->cancelled_at);
        $this->assertSame(150050, (int) DB::table('pos_fin_adjustments')->where('reverses_id', $adj->id)->value('amount_cents'));
        $this->assertSame(0, (int) DB::table('pos_fin_adjustments')->sum('amount_cents'));

        $this->get('/admin/financials/ledger')->assertOk()->assertSee('ADJ-00001')->assertSee('ADJ-00002')->assertSee('Adjustment cancelled');
    }

    public function test_cancelling_an_order_keeps_the_sale_and_adds_a_cancellation_entry(): void
    {
        $this->setTax('0');
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $p = $this->product();
        $sale = $this->sell($p, 2, 'Cash', 'In store', 'web-a');
        $this->assertSame(18, $p->fresh()->quantity);

        $this->post("/admin/sales/{$sale->code}/cancel", ['client_ref' => 'x-1', 'reason' => 'customer changed mind'])->assertRedirect();
        $this->post("/admin/sales/{$sale->code}/cancel", ['client_ref' => 'x-2', 'reason' => 'again'])->assertRedirect();

        $this->assertTrue(Sale::find($sale->number)->refunded);                     // sale kept, marked
        $this->assertSame(1, DB::table('pos_sale_cancellations')->count());
        $this->assertSame(20, $p->fresh()->quantity);                               // stock back once

        $range = new Range(now()->startOfDay(), now());
        $entries = app(Ledger::class)->entries($range);
        $this->assertSame(['sale', 'cancellation'], $entries->pluck('kind')->all());
        $this->assertSame(0, (int) $entries->sum('amount'));
        $this->get('/admin/financials/ledger')->assertOk()->assertSee('Order cancelled')->assertSee('customer changed mind');
        $this->get("/admin/reports/sales/receipts/{$sale->code}")->assertOk()->assertSee('Cancelled');
    }

    public function test_summary_groups_by_tender_and_channel_and_balance_carries_over(): void
    {
        $this->setTax('0');
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $p = $this->product();
        $this->sell($p, 1, 'Cash', 'In store', 's1');        // 500
        $this->sell($p, 2, 'GCash', 'Shopee', 's2');         // 1000
        $this->post('/admin/financials/adjustments/expense', ['client_ref' => 'e1', 'entry_date' => now()->toDateString(), 'amount' => '200', 'category' => 'Rent', 'tender' => 'Cash']);
        $this->post('/admin/financials/adjustments/income', ['client_ref' => 'i1', 'entry_date' => now()->toDateString(), 'amount' => '300', 'category' => 'Consignment payout', 'channel' => 'Shopee']);

        $s = app(Ledger::class)->summary(app(FinanceSettings::class)->periodFor(now()));
        $this->assertSame(150000, $s['net_sales']);
        $this->assertSame(30000, $s['other_income']);
        $this->assertSame(20000, $s['expenses']);
        $this->assertSame(160000, $s['net']);
        $this->assertSame(130000, $s['channels']->firstWhere('key', 'Shopee')->net);
        $this->assertSame(30000, $s['tenders']->firstWhere('key', 'Cash')->net);

        $this->get('/admin/financials')->assertOk()->assertSee('By payment tender')->assertSee('By sales channel')->assertSee('Shopee');
        $this->get('/admin/financials?tender=GCash')->assertOk();
        $this->get('/admin/financials?period=custom&from='.now()->addDay()->toDateString().'&to='.now()->addDays(3)->toDateString())->assertOk();
        // Everything today becomes the opening balance of a range starting tomorrow.
        $this->assertSame(160000, app(Ledger::class)->openingBalance(now()->addDay()->startOfDay()));
    }

    public function test_accounting_period_start_day_is_configurable(): void
    {
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $fs = app(FinanceSettings::class);
        $this->assertSame(1, $fs->periodStartDay());
        $this->assertSame('2026-12-01', $fs->periodFor(Carbon::parse('2026-12-07'))->from->toDateString());

        $this->put('/admin/settings/finance', ['period_start_day' => 16])->assertRedirect();
        $p = $fs->periodFor(Carbon::parse('2026-12-07'));
        $this->assertSame('2026-11-16', $p->from->toDateString());
        $this->assertSame('2026-12-15', $p->to->toDateString());
        $this->assertSame('2026-12-16', $fs->periodFor(Carbon::parse('2026-12-20'))->from->toDateString());
        $this->put('/admin/settings/finance', ['period_start_day' => 31])->assertSessionHasErrors('period_start_day');
    }

    public function test_performance_and_recap_pages(): void
    {
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $this->post('/admin/financials/adjustments/expense', ['client_ref' => 'e1', 'entry_date' => now()->toDateString(), 'amount' => '200', 'category' => 'Rent']);
        $this->get('/admin/financials/performance')->assertOk()->assertSee('compared with')->assertSee('Insights');
        $this->get('/admin/financials/performance?period=last3')->assertOk();
        $this->get('/admin/financials/performance?period=ytd')->assertOk();
        $this->get('/admin/reports/financials')->assertOk()->assertSee('Financial recap')->assertSee('Recap by period')->assertSee('Net sales by channel, per period');
        $this->get('/admin/reports/financials?periods=12')->assertOk();
        $this->get('/admin/financials/ledger/export')->assertOk();
    }

    public function test_tender_qr_code_is_stored_and_shown_at_the_pos(): void
    {
        Storage::fake('public');
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $this->post('/admin/settings/tenders', ['tender' => 'GCash', 'account_name' => 'Nycah Clothing', 'account_number' => '0917 000 0000',
            'qr' => UploadedFile::fake()->image('gcash.png', 300, 300)])->assertRedirect();

        $d = app(FinanceSettings::class)->tenderDetails()['GCash'];
        $this->assertNotNull($d['qr']);
        Storage::disk('public')->assertExists('tender-qr/'.$d['qr']);
        $this->get('/media/tenders/'.$d['qr'])->assertOk();
        $this->get('/admin/pos')->assertOk()->assertSee('data-tender-info="GCash"', false)->assertSee('0917 000 0000');

        $this->post('/admin/settings/tenders', ['tender' => 'GCash', 'remove_qr' => '1'])->assertRedirect();
        $this->assertNull(app(FinanceSettings::class)->tenderDetails()['GCash']['qr']);
    }

    public function test_editing_and_deleting_adjustments_keeps_snapshots(): void
    {
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $this->post('/admin/financials/adjustments/expense', ['client_ref' => 'a1', 'entry_date' => now()->toDateString(), 'amount' => '185', 'category' => 'Equipment', 'description' => 'T-Guide 6 pcs']);
        $id = (int) DB::table('pos_fin_adjustments')->value('id');

        $this->get("/admin/financials/adjustments/{$id}/edit")->assertOk()->assertSee('Edit ADJ-00001')->assertSee('185.00');
        $edit = ['entry_date' => now()->toDateString(), 'amount' => '210.50', 'category' => 'Equipment', 'description' => 'T-Guide 7 pcs', 'reason' => 'miscounted'];
        $this->put("/admin/financials/adjustments/{$id}", $edit)->assertRedirect();
        $this->put("/admin/financials/adjustments/{$id}", $edit)->assertRedirect();        // same values again: no new snapshot
        $this->assertSame(-21050, (int) DB::table('pos_fin_adjustments')->find($id)->amount_cents);
        $edits = DB::table('pos_fin_audit')->where('adjustment_id', $id)->where('action', 'edited')->get();
        $this->assertCount(1, $edits);
        $this->assertSame(-18500, json_decode($edits[0]->before, true)['amount_cents']);
        $this->assertSame('miscounted', $edits[0]->reason);
        $this->get('/admin/financials/ledger')->assertOk()->assertSee('Edited');

        // Cancelled entries cannot be edited; deleting either row removes the pair, with snapshots of both.
        $this->post("/admin/financials/adjustments/{$id}/cancel", ['client_ref' => 'c1'])->assertRedirect();
        $this->put("/admin/financials/adjustments/{$id}", $edit + ['amount' => '1'])->assertSessionHasErrors('amount');
        $reversal = (int) DB::table('pos_fin_adjustments')->where('reverses_id', $id)->value('id');
        $this->delete("/admin/financials/adjustments/{$reversal}", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->delete("/admin/financials/adjustments/{$reversal}", ['reason' => 'test entries'])->assertRedirect();
        $this->delete("/admin/financials/adjustments/{$reversal}", ['reason' => 'again'])->assertRedirect();   // already gone
        $this->assertSame(0, DB::table('pos_fin_adjustments')->count());
        $this->assertSame(2, DB::table('pos_fin_audit')->where('action', 'deleted')->count());
        $this->assertSame(['created', 'edited', 'cancelled', 'created', 'deleted', 'deleted'], DB::table('pos_fin_audit')->orderBy('id')->pluck('action')->all());

        $this->get('/admin/financials/history')->assertOk()->assertSee('ADJ-00001')->assertSee('miscounted')->assertSee('test entries');
        $this->get('/admin/financials/history?q=ADJ-00001&action=edited')->assertOk()->assertSee('T-Guide 7 pcs');
    }

    public function test_a_cancelled_order_can_be_deleted_with_a_snapshot(): void
    {
        $this->setTax('0');
        $this->actingAs($this->staff(1, 'owner'), 'staff');
        $p = $this->product();
        $sale = $this->sell($p, 2, 'Cash', 'In store', 'del-1');
        $open = $this->sell($p, 1, 'Cash', 'In store', 'del-2');

        $this->delete("/admin/sales/{$open->code}", ['reason' => 'x'])->assertSessionHasErrors('reason');   // not cancelled: refused
        $this->assertNotNull(Sale::find($open->number));

        $this->post("/admin/sales/{$sale->code}/cancel", ['client_ref' => 'cx', 'reason' => 'test'])->assertRedirect();
        $this->delete("/admin/sales/{$sale->code}", ['reason' => 'test sale'])->assertRedirect();
        $this->delete("/admin/sales/{$sale->code}", ['reason' => 'again'])->assertRedirect();                  // already gone

        $this->assertNull(Sale::find($sale->number));
        $this->assertSame(0, DB::table('sale_lines')->where('sale_number', $sale->number)->count());
        $this->assertSame(0, DB::table('pos_sale_cancellations')->where('sale_number', $sale->number)->count());
        $this->assertSame(19, $p->fresh()->quantity);                                // only the open sale's piece is out
        $audit = DB::table('pos_fin_audit')->where('subject', 'sale')->get();
        $this->assertCount(1, $audit);
        $snap = json_decode($audit[0]->before, true);
        $this->assertSame(2, (int) $snap['lines'][0]['quantity']);
        $this->assertSame('test', $snap['cancellation']['reason']);
        $this->assertSame(50000, app(Ledger::class)->openingBalance(now()->addDay()->startOfDay()));   // only the open sale counts

        $this->get('/admin/financials/history?subject=sale')->assertOk()->assertSee($sale->code)->assertSee('test sale')->assertSee('Cancelled order');
        $this->actingAs($this->staff(4, 'clerk'), 'staff');
        $this->delete("/admin/sales/{$open->code}", ['reason' => 'x'])->assertForbidden();
    }

    public function test_permissions(): void
    {
        $this->actingAs($this->staff(3, 'cashier'), 'staff');
        $this->get('/admin/financials')->assertForbidden();
        $this->post('/admin/financials/adjustments/expense', ['client_ref' => 'z', 'entry_date' => now()->toDateString(), 'amount' => '1', 'category' => 'Rent'])->assertForbidden();
        $this->actingAs($this->staff(4, 'clerk'), 'staff');
        $this->get('/admin/reports/financials')->assertForbidden();
    }
}
