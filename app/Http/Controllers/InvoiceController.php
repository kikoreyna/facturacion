<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInvoiceRequest;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\ServiceOrder;
use App\Services\InvoicePdfService;
use App\Services\InvoicingService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(): View
    {
        return view('invoices.index', [
            'invoices' => Invoice::with('client:id,name')->latest()->paginate(20),
        ]);
    }

    public function create(Request $request): View
    {
        $clientId = $request->query('client_id');

        return view('invoices.create', [
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'clientId' => $clientId,
            'orders' => $clientId
                ? ServiceOrder::pendingInvoice()->where('client_id', $clientId)->with('items')->oldest('completed_at')->get()
                : collect(),
        ]);
    }

    public function store(StoreInvoiceRequest $request, InvoicingService $invoicing): JsonResponse|RedirectResponse
    {
        $data = $request->validated();
        $applyTax = ! array_key_exists('apply_tax', $data) || filter_var($data['apply_tax'], FILTER_VALIDATE_BOOLEAN);

        try {
            $invoice = $invoicing->createFromOrders(
                Client::findOrFail($data['client_id']),
                $data['order_ids'],
                $applyTax ? (float) ($data['tax_rate'] ?? 16) : 0.0,
                $data['notes'] ?? null,
                $data['due_days'] ?? 30,
            );
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['order_ids' => $e->getMessage()]);
        }

        return $request->wantsJson()
            ? response()->json($invoice->load('serviceOrders'), 201)
            : redirect()->route('invoices.show', $invoice)->with('status', 'Factura generada.');
    }

    public function show(Request $request, Invoice $invoice): JsonResponse|View
    {
        $invoice->load('client.tariffList', 'serviceOrders.items.service');

        return $request->wantsJson() ? response()->json($invoice) : view('invoices.show', compact('invoice'));
    }

    public function edit(Invoice $invoice): View
    {
        $this->ensureEditable($invoice);

        return view('invoices.edit', compact('invoice'));
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'due_at' => ['nullable', 'date'],
            'tax_rate' => ['required', 'numeric', 'between:0,100'],
            'discount_amount' => ['required', 'numeric', 'min:0', 'max:'.$invoice->subtotal],
            'apply_tax' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $invoice = DB::transaction(function () use ($invoice, $data) {
            $lockedInvoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $this->ensureEditable($lockedInvoice);

            $discount = (float) $data['discount_amount'];
            $taxableSubtotal = max(0, (float) $lockedInvoice->subtotal - $discount);
            $applyTax = ! array_key_exists('apply_tax', $data) || filter_var($data['apply_tax'], FILTER_VALIDATE_BOOLEAN);
            $taxRate = $applyTax ? (float) $data['tax_rate'] : 0.0;
            $tax = round($taxableSubtotal * $taxRate / 100, 2);

            $lockedInvoice->update([
                'due_at' => $data['due_at'] ?? null,
                'discount_amount' => $discount,
                'tax_rate' => $taxRate,
                'tax' => $tax,
                'total' => round($taxableSubtotal + $tax, 2),
                'notes' => $data['notes'] ?? null,
            ]);

            return $lockedInvoice;
        });

        return $request->wantsJson()
            ? response()->json($invoice)
            : redirect()->route('invoices.show', $invoice)->with('status', 'Factura actualizada.');
    }

    public function cancel(Request $request, Invoice $invoice): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'cancellation_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $invoice = DB::transaction(function () use ($invoice, $data) {
            $lockedInvoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($lockedInvoice->status === Invoice::PAID) {
                throw ValidationException::withMessages(['status' => 'No se puede cancelar una factura pagada.']);
            }

            if ($lockedInvoice->status === Invoice::CANCELLED) {
                throw ValidationException::withMessages(['status' => 'La factura ya está cancelada.']);
            }

            $orders = $lockedInvoice->serviceOrders()->lockForUpdate()->get();
            $lockedInvoice->update([
                'status' => Invoice::CANCELLED,
                'cancelled_at' => now(),
                'cancellation_reason' => $data['cancellation_reason'] ?? null,
            ]);

            foreach ($orders as $order) {
                $order->update([
                    'invoice_id' => null,
                    'status' => ServiceOrder::COMPLETED,
                ]);
            }

            return $lockedInvoice;
        });

        return $request->wantsJson()
            ? response()->json($invoice)
            : redirect()->route('invoices.show', $invoice)->with('status', 'Factura cancelada; sus órdenes quedaron disponibles para facturarse nuevamente.');
    }

    public function updateStatus(Request $request, Invoice $invoice): JsonResponse|RedirectResponse
    {
        if ($invoice->status === Invoice::CANCELLED) {
            throw ValidationException::withMessages(['status' => 'No se puede cambiar el estado de una factura cancelada.']);
        }

        $isAdmin = $request->user()->isAdmin();
        if ($invoice->status === Invoice::PAID && ! $isAdmin) {
            abort(403);
        }

        $allowedStatuses = [Invoice::SENT, Invoice::PAID];
        if ($invoice->status === Invoice::PAID && $isAdmin) {
            $allowedStatuses[] = Invoice::ISSUED;
        }

        $status = $request->validate([
            'status' => ['required', 'in:'.implode(',', $allowedStatuses)],
        ])['status'];

        if ($invoice->status === Invoice::PAID && $status === Invoice::PAID) {
            throw ValidationException::withMessages(['status' => 'La factura ya está pagada.']);
        }

        if ($invoice->status === Invoice::SENT && $status === Invoice::SENT) {
            throw ValidationException::withMessages(['status' => 'La factura ya fue enviada a cobro.']);
        }

        $invoice->update([
            'status' => $status,
            'sent_at' => $status === Invoice::ISSUED ? null : ($invoice->sent_at ?? now()),
            'paid_at' => $status === Invoice::PAID ? now() : null,
        ]);

        return $request->wantsJson() ? response()->json($invoice) : back()->with('status', 'Estado de la factura actualizado.');
    }

    public function pdf(Request $request, Invoice $invoice, InvoicePdfService $pdf): Response
    {
        $document = $pdf->render($invoice);

        return $request->boolean('download')
            ? $document->download("{$invoice->number}.pdf")
            : $document->stream("{$invoice->number}.pdf");
    }

    private function ensureEditable(Invoice $invoice): void
    {
        if (in_array($invoice->status, [Invoice::PAID, Invoice::CANCELLED], true)) {
            throw ValidationException::withMessages(['status' => 'No se puede editar una factura pagada o cancelada.']);
        }
    }
}
