<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\QboSyncLog;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Services\InvoiceService;
use App\Services\QboSyncService;
use App\Services\QuickBooksService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Deposits applied to an invoice must reach QBO (live 2026-12-23: four invoices
 * were paid in FM but still owing in QBO because their deposits never pushed).
 */
class QboDepositPaymentPushTest extends TestCase
{
    use RefreshDatabase;

    private FakeQuickBooksService $qbo;
    private Customer $customer;
    private Sale $sale;
    private Invoice $invoice;
    private array $itemIds = ['material' => '1', 'freight' => '2', 'labour' => '3'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->qbo = new FakeQuickBooksService();
        $this->app->instance(QuickBooksService::class, $this->qbo);

        $this->customer = Customer::create(['name' => 'Test Customer', 'qbo_id' => 'C1']);
        $this->sale     = Sale::create(['status' => 'approved', 'customer_id' => $this->customer->id]);
        $this->invoice  = Invoice::create([
            'sale_id'             => $this->sale->id,
            'invoice_number'      => 'T-1',
            'bill_to_customer_id' => $this->customer->id,
            'status'              => 'draft',
            'grand_total'         => 1000,
        ]);
    }

    private function paymentPosts(): array
    {
        return array_values(array_filter($this->qbo->posts, fn ($p) => $p[0] === 'payment'));
    }

    private function pushInvoice(): array
    {
        return app(QboSyncService::class)->pushInvoice($this->invoice->fresh(), $this->itemIds);
    }

    public function test_deposit_is_pushed_when_the_invoice_is_pushed(): void
    {
        $deposit = SalePayment::create(['sale_id' => $this->sale->id, 'amount' => 250, 'payment_date' => '2026-12-01', 'payment_method' => 'cheque']);
        app(InvoiceService::class)->applyDepositsToInvoice($this->invoice, $this->sale);
        $this->assertCount(0, $this->paymentPosts(), 'nothing to push before the invoice is in QBO');

        $result = $this->pushInvoice();

        $this->assertTrue($result['success']);
        $posts = $this->paymentPosts();
        $this->assertCount(1, $posts);
        $this->assertSame($this->invoice->fresh()->qbo_id, $posts[0][1]['Line'][0]['LinkedTxn'][0]['TxnId']);
        $this->assertNotNull(InvoicePayment::where('sale_payment_id', $deposit->id)->value('qbo_id'));
        $this->assertSame(0, InvoicePayment::missingFromQbo()->count());
    }

    public function test_deposit_from_a_customer_payment_goes_through_push_customer_payment(): void
    {
        $cp = CustomerPayment::create(['customer_id' => $this->customer->id, 'amount' => 300, 'payment_date' => '2026-12-01', 'payment_method' => 'cheque']);
        SalePayment::create(['sale_id' => $this->sale->id, 'customer_payment_id' => $cp->id, 'amount' => 300, 'payment_date' => '2026-12-01', 'payment_method' => 'cheque']);
        app(InvoiceService::class)->applyDepositsToInvoice($this->invoice, $this->sale);

        $this->pushInvoice();

        $posts = $this->paymentPosts();
        $this->assertCount(1, $posts, 'one QBO Payment for the customer payment, none for its invoice piece');
        $this->assertStringContainsString($cp->fresh()->payment_number, $posts[0][1]['PrivateNote']);
        $this->assertNotNull($cp->fresh()->qbo_id);
        $this->assertNull(InvoicePayment::where('invoice_id', $this->invoice->id)->value('qbo_id'));
    }

    public function test_payment_already_in_qbo_is_not_pushed_again(): void
    {
        InvoicePayment::create(['invoice_id' => $this->invoice->id, 'amount' => 100, 'payment_date' => '2026-12-01', 'payment_method' => 'cash', 'qbo_id' => 'OLD1']);

        $this->pushInvoice();
        $this->pushInvoice();

        $this->assertCount(0, $this->paymentPosts());
    }

    public function test_payment_failure_does_not_fail_the_invoice_push(): void
    {
        $this->qbo->failPayments = true;
        $payment = InvoicePayment::create(['invoice_id' => $this->invoice->id, 'amount' => 100, 'payment_date' => '2026-12-01', 'payment_method' => 'cash']);

        $result = $this->pushInvoice();

        $this->assertTrue($result['success']);
        $this->assertNotNull($this->invoice->fresh()->qbo_id);
        $this->assertStringContainsString('could not be pushed', $result['message']);
        $this->assertTrue(QboSyncLog::where('entity_type', 'payment')->where('entity_id', $payment->id)->where('status', 'error')->exists());
        $this->assertSame(1, InvoicePayment::missingFromQbo()->count());
        $this->assertStringContainsString('QBO says no', $payment->fresh()->lastQboError());
    }

    public function test_deposits_applied_to_an_invoice_already_in_qbo_push_right_away(): void
    {
        $this->invoice->update(['qbo_id' => 'INV-EXISTING']);
        SalePayment::create(['sale_id' => $this->sale->id, 'amount' => 80, 'payment_date' => '2026-12-02', 'payment_method' => 'cash']);

        app(InvoiceService::class)->applyDepositsToInvoice($this->invoice->fresh(), $this->sale);

        $this->assertCount(1, $this->paymentPosts());
        $this->assertNotNull(InvoicePayment::where('invoice_id', $this->invoice->id)->value('qbo_id'));
    }
}

class FakeQuickBooksService extends QuickBooksService
{
    public array $posts = [];
    public bool $failPayments = false;
    private int $n = 0;

    public function isConnected(): bool
    {
        return true;
    }

    public function get(string $endpoint, array $query = []): array
    {
        return ['Payment' => ['SyncToken' => '1']];
    }

    public function query(string $sql): array
    {
        return [];
    }

    public function post(string $endpoint, array $payload): array
    {
        $this->posts[] = [$endpoint, $payload];
        $this->n++;

        if ($endpoint === 'payment' && $this->failPayments) {
            throw new \RuntimeException('QBO says no');
        }

        return [ucfirst($endpoint) => ['Id' => strtoupper($endpoint) . $this->n, 'SyncToken' => '0']];
    }
}
