@extends('layouts.app')
@section('title', 'Editar '.$invoice->number)

@section('content')
    <h1 class="mb-6 text-2xl font-bold">Editar factura {{ $invoice->number }}</h1>

    @if ($errors->any())
        <div class="mb-4 rounded-md bg-rose-50 p-3 text-sm text-rose-700">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('invoices.update', $invoice) }}" class="max-w-2xl space-y-4 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @method('PUT')

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="due_at" class="mb-1 block text-sm font-medium">Fecha de vencimiento</label>
                <input id="due_at" name="due_at" type="date" value="{{ old('due_at', $invoice->due_at?->format('Y-m-d')) }}" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 flex items-center gap-2 text-sm font-medium">
                    <input type="hidden" name="apply_tax" value="0">
                    <input type="checkbox" name="apply_tax" value="1" @checked(old('apply_tax', (float) $invoice->tax_rate > 0))>
                    Aplicar IVA
                </label>
                <label for="tax_rate" class="mb-1 block text-sm text-slate-500">Tasa de IVA (%)</label>
                <input id="tax_rate" name="tax_rate" type="number" min="0" max="100" step="0.01" value="{{ old('tax_rate', (float) $invoice->tax_rate > 0 ? $invoice->tax_rate : 16) }}" required class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        <div>
            <label for="discount_amount" class="mb-1 block text-sm font-medium">Descuento ({{ $invoice->currency }})</label>
            <input id="discount_amount" name="discount_amount" type="number" min="0" max="{{ $invoice->subtotal }}" step="0.01" value="{{ old('discount_amount', $invoice->discount_amount) }}" required class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
            <p class="mt-1 text-xs text-slate-500">Se descuenta del subtotal antes de calcular el IVA. Subtotal: {{ \App\Support\Currency::format($invoice->subtotal, $invoice->currency) }}</p>
        </div>

        <div>
            <label for="notes" class="mb-1 block text-sm font-medium">Notas</label>
            <textarea id="notes" name="notes" rows="3" maxlength="2000" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">{{ old('notes', $invoice->notes) }}</textarea>
        </div>

        <div class="flex gap-2">
            <button class="rounded-md bg-sky-600 px-4 py-2 text-sm font-medium text-white hover:bg-sky-700">Guardar cambios</button>
            <a href="{{ route('invoices.show', $invoice) }}" class="rounded-md border border-slate-300 px-4 py-2 text-sm">Volver</a>
        </div>
    </form>
@endsection
