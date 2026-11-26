<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\InvoicingService;
use App\Services\ServiceOrderService;
use Database\Seeders\TariffSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderEditAndInvoiceStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->seed(TariffSeeder::class);
    }

    private function makeOrder(): ServiceOrder
    {
        return app(ServiceOrderService::class)->create([
            'client_id' => Client::firstOrFail()->id,
            'title' => 'Soporte',
            'items' => [['service_id' => Service::where('code', 'SOP-HR')->first()->id, 'quantity' => 2]],
        ]);
    }

    public function test_order_can_be_edited_with_items(): void
    {
        $order = $this->makeOrder();
        $item = $order->items()->first();

        $this->get(route('service-orders.edit', $order))->assertOk();

        $this->put(route('service-orders.update', $order), [
            'title' => 'Soporte editado',
            'description' => 'Nueva descripción',
            'items' => [$item->id => ['quantity' => 4]],
        ])->assertRedirect(route('service-orders.show', $order));

        $this->assertSame('Soporte editado', $order->fresh()->title);
        $this->assertEquals('4.00', $item->fresh()->quantity);
        $this->assertEquals(round(4 * (float) $item->unit_price, 2), (float) $item->fresh()->subtotal);

        $this->put(route('service-orders.update', $order), [
            'title' => 'Soporte editado',
            'items' => [$item->id => ['quantity' => 4, 'remove' => 1]],
        ]);
        $this->assertSame(0, $order->items()->count());
    }

    public function test_items_can_be_updated_and_deleted_from_order_detail(): void
    {
        $order = $this->makeOrder();
        $item = $order->items()->first();

        $this->get(route('service-orders.show', $order))->assertOk()->assertSee('Eliminar');

        $this->put(route('service-orders.items.update', [$order, $item->id]), ['quantity' => 5])->assertSessionHasNoErrors();
        $this->assertEquals('5.00', $item->fresh()->quantity);
        $this->assertEquals(round(5 * (float) $item->unit_price, 2), (float) $item->fresh()->subtotal);

        $this->put(route('service-orders.items.update', [$order, $item->id]), ['quantity' => 0])->assertSessionHasErrors('quantity');

        $this->delete(route('service-orders.items.destroy', [$order, $item->id]))->assertSessionHasNoErrors();
        $this->assertSame(0, $order->items()->count());
    }

    public function test_items_of_invoiced_order_are_locked(): void
    {
        $order = $this->makeOrder();
        $item = $order->items()->first();
        app(ServiceOrderService::class)->changeStatus($order, ServiceOrder::COMPLETED);
        app(InvoicingService::class)->createFromOrders(Client::firstOrFail(), [$order->id]);

        $this->delete(route('service-orders.items.destroy', [$order, $item->id]))->assertSessionHasErrors('items');
        $this->assertSame(1, $order->items()->count());
    }

    public function test_invoiced_order_cannot_be_edited(): void
    {
        $order = $this->makeOrder();
        app(ServiceOrderService::class)->changeStatus($order, ServiceOrder::COMPLETED);
        app(InvoicingService::class)->createFromOrders(Client::firstOrFail(), [$order->id]);

        $this->put(route('service-orders.update', $order), ['title' => 'X'])->assertSessionHasErrors('items');
        $this->assertSame('Soporte', $order->fresh()->title);
    }

    public function test_invoice_can_be_marked_sent_then_paid(): void
    {
        $order = $this->makeOrder();
        app(ServiceOrderService::class)->changeStatus($order, ServiceOrder::COMPLETED);
        $invoice = app(InvoicingService::class)->createFromOrders(Client::firstOrFail(), [$order->id]);

        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Marcar enviada a cobro');

        $this->patch(route('invoices.status', $invoice), ['status' => 'sent'])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(Invoice::SENT, $invoice->status);
        $this->assertNotNull($invoice->sent_at);

        $this->patch(route('invoices.status', $invoice), ['status' => 'paid'])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(Invoice::PAID, $invoice->status);
        $this->assertNotNull($invoice->paid_at);

        $this->patch(route('invoices.status', $invoice), ['status' => 'sent'])->assertForbidden();
        $this->patch(route('invoices.cancel', $invoice))->assertSessionHasErrors('status');
        $this->get(route('invoices.index'))->assertOk()->assertSee('Pagada');
    }

    public function test_only_admin_can_revert_a_paid_invoice_status(): void
    {
        $order = $this->makeOrder();
        app(ServiceOrderService::class)->changeStatus($order, ServiceOrder::COMPLETED);
        $invoice = app(InvoicingService::class)->createFromOrders(Client::firstOrFail(), [$order->id]);
        $invoice->update([
            'status' => Invoice::PAID,
            'sent_at' => now(),
            'paid_at' => now(),
        ]);

        $this->get(route('invoices.show', $invoice))->assertOk()->assertDontSee('Corregir estado');
        $this->patch(route('invoices.status', $invoice), ['status' => Invoice::SENT])->assertForbidden();
        $this->assertSame(Invoice::PAID, $invoice->fresh()->status);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Corregir estado');
        $this->patch(route('invoices.status', $invoice), ['status' => Invoice::SENT])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(Invoice::SENT, $invoice->status);
        $this->assertNull($invoice->paid_at);
        $this->assertNotNull($invoice->sent_at);

        $invoice->update(['status' => Invoice::PAID, 'paid_at' => now()]);
        $this->patch(route('invoices.status', $invoice), ['status' => Invoice::ISSUED])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(Invoice::ISSUED, $invoice->status);
        $this->assertNull($invoice->paid_at);
        $this->assertNull($invoice->sent_at);
    }

    public function test_invoice_can_be_created_without_tax(): void
    {
        $order = $this->makeOrder();
        app(ServiceOrderService::class)->changeStatus($order, ServiceOrder::COMPLETED);

        $this->post(route('invoices.store'), [
            'client_id' => Client::firstOrFail()->id,
            'order_ids' => [$order->id],
            'apply_tax' => '0',
            'tax_rate' => 16,
            'due_days' => 30,
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::firstOrFail();
        $this->assertSame('0.00', $invoice->tax_rate);
        $this->assertSame('0.00', $invoice->tax);
        $this->assertSame($invoice->subtotal, $invoice->total);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Sin IVA');
        $this->get(route('invoices.index'))->assertOk()->assertSee('Sin IVA');
    }

    public function test_issued_invoice_can_be_edited_with_discount_and_recalculated_totals(): void
    {
        $order = $this->makeOrder();
        app(ServiceOrderService::class)->changeStatus($order, ServiceOrder::COMPLETED);
        $invoice = app(InvoicingService::class)->createFromOrders(Client::firstOrFail(), [$order->id]);

        $this->get(route('invoices.edit', $invoice))->assertOk()->assertSee('Descuento');

        $this->put(route('invoices.update', $invoice), [
            'due_at' => '2026-12-31',
            'apply_tax' => '1',
            'tax_rate' => 16,
            'discount_amount' => 100,
            'notes' => 'Descuento acordado',
        ])->assertRedirect(route('invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame('100.00', $invoice->discount_amount);
        $this->assertSame('120.00', $invoice->tax);
        $this->assertSame('870.00', $invoice->total);
        $this->assertSame('Descuento acordado', $invoice->notes);

        $this->put(route('invoices.update', $invoice), [
            'apply_tax' => '0',
            'tax_rate' => 16,
            'discount_amount' => 100,
        ])->assertRedirect(route('invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame('0.00', $invoice->tax_rate);
        $this->assertSame('0.00', $invoice->tax);
        $this->assertSame('750.00', $invoice->total);

        $this->put(route('invoices.update', $invoice), [
            'apply_tax' => '1',
            'tax_rate' => 16,
            'discount_amount' => 10000,
        ])->assertSessionHasErrors('discount_amount');
    }

    public function test_invoice_can_be_cancelled_and_its_orders_released_for_reinvoicing(): void
    {
        $order = $this->makeOrder();
        app(ServiceOrderService::class)->changeStatus($order, ServiceOrder::COMPLETED);
        $invoice = app(InvoicingService::class)->createFromOrders(Client::firstOrFail(), [$order->id]);

        $this->patch(route('invoices.cancel', $invoice), [
            'cancellation_reason' => 'Descuento aplicado posteriormente',
        ])->assertRedirect(route('invoices.show', $invoice));

        $invoice->refresh();
        $order->refresh();
        $this->assertSame(Invoice::CANCELLED, $invoice->status);
        $this->assertNotNull($invoice->cancelled_at);
        $this->assertSame('Descuento aplicado posteriormente', $invoice->cancellation_reason);
        $this->assertNull($order->invoice_id);
        $this->assertSame(ServiceOrder::COMPLETED, $order->status);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Factura cancelada');
        $this->patch(route('invoices.status', $invoice), ['status' => Invoice::PAID])->assertSessionHasErrors('status');

        $replacement = app(InvoicingService::class)->createFromOrders(Client::firstOrFail(), [$order->id]);
        $this->assertNotSame($invoice->id, $replacement->id);
    }

    public function test_paid_and_cancelled_invoices_cannot_be_edited_or_cancelled_again(): void
    {
        $order = $this->makeOrder();
        app(ServiceOrderService::class)->changeStatus($order, ServiceOrder::COMPLETED);
        $invoice = app(InvoicingService::class)->createFromOrders(Client::firstOrFail(), [$order->id]);
        $invoice->update(['status' => Invoice::PAID]);

        $this->get(route('invoices.edit', $invoice))->assertSessionHasErrors('status');
        $this->put(route('invoices.update', $invoice), [
            'tax_rate' => 16,
            'discount_amount' => 0,
        ])->assertSessionHasErrors('status');

        $secondOrder = $this->makeOrder();
        app(ServiceOrderService::class)->changeStatus($secondOrder, ServiceOrder::COMPLETED);
        $cancelledInvoice = app(InvoicingService::class)->createFromOrders(Client::firstOrFail(), [$secondOrder->id]);
        $this->patch(route('invoices.cancel', $cancelledInvoice))->assertSessionHasNoErrors();
        $this->get(route('invoices.edit', $cancelledInvoice))->assertSessionHasErrors('status');
        $this->put(route('invoices.update', $cancelledInvoice), [
            'tax_rate' => 16,
            'discount_amount' => 0,
        ])->assertSessionHasErrors('status');
        $this->patch(route('invoices.cancel', $cancelledInvoice))->assertSessionHasErrors('status');
    }
}
