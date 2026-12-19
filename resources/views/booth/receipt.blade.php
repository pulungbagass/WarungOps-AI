<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Struk {{ $transaction->invoice_number }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-slate-100 py-6 text-slate-900 font-mono text-xs">
    <div class="no-print max-w-xs mx-auto mb-4 flex items-center justify-between gap-2">
        <button onclick="window.print()" class="flex-1 rounded-xl bg-emerald-600 py-2 text-xs font-sans font-bold text-white hover:bg-emerald-700">
            🖨️ Cetak Struk Thermal
        </button>
        <button onclick="window.close()" class="rounded-xl bg-white border border-slate-300 px-3 py-2 text-xs font-sans font-semibold text-slate-700">
            Tutup
        </button>
    </div>

    <div class="thermal-sheet mx-auto w-[80mm] bg-white p-4 shadow-md border border-slate-200 space-y-2.5">
        <div class="text-center border-b border-dashed border-slate-400 pb-2">
            <div class="text-sm font-bold uppercase">{{ $booth->name }}</div>
            <div class="text-[10px]">{{ $booth->code }} · {{ $booth->address }}</div>
            @if($transaction->payment_status === 'hold_unpaid')
                <div class="mt-1.5 inline-block border border-black px-2 py-0.5 text-[10px] font-bold uppercase">
                    TAGIHAN SEMENTARA (BELUM LUNAS) · CETAK #{{ $transaction->bill_printed_count }}
                </div>
            @elseif($transaction->payment_status === 'voided')
                <div class="mt-1.5 inline-block border border-black px-2 py-0.5 text-[10px] font-bold uppercase">
                    TRANSAKSI DIBATALKAN (VOID)
                </div>
            @endif
        </div>

        <div class="text-[11px] space-y-0.5 border-b border-dashed border-slate-400 pb-2">
            <div class="flex justify-between"><span>No:</span><span>{{ $transaction->invoice_number }}</span></div>
            <div class="flex justify-between"><span>Tgl:</span><span>{{ $transaction->created_at->format('d/m/Y H:i') }}</span></div>
            <div class="flex justify-between"><span>Kasir:</span><span>{{ $transaction->cashier?->name }}</span></div>
            @if($transaction->customer_name || $transaction->table_or_queue_no)
                <div class="flex justify-between">
                    <span>Pelanggan:</span>
                    <span>{{ $transaction->customer_name ?? '-' }} {{ $transaction->table_or_queue_no ? '('.$transaction->table_or_queue_no.')' : '' }}</span>
                </div>
            @endif
        </div>

        <div class="space-y-2 border-b border-dashed border-slate-400 pb-2">
            @foreach($transaction->items as $item)
                <div>
                    <div class="flex justify-between font-bold">
                        <span>{{ $item->quantity }}x {{ $item->menu_name_snapshot }}</span>
                        <span class="tabular-nums whitespace-nowrap">{{ number_format($item->subtotal, 0, ',', '.') }}</span>
                    </div>
                    @foreach($item->modifiers as $mod)
                        <div class="flex justify-between pl-3 text-[10px]">
                            <span>
                                {{ $mod->modifier_type === 'add_on' ? '+ Add-On:' : '- Less-On:' }}
                                {{ $mod->ingredient?->name }}
                                ({{ rtrim(rtrim(number_format($mod->input_quantity, 2, ',', '.'), '0'), ',') }} {{ $mod->inputUnit?->symbol }})
                            </span>
                            @if($mod->price_delta > 0)
                                <span class="tabular-nums whitespace-nowrap">+{{ number_format($mod->price_delta, 0, ',', '.') }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>

        <div class="space-y-1 text-[11px] tabular-nums whitespace-nowrap">
            <div class="flex justify-between"><span>Subtotal</span><span>Rp {{ number_format($transaction->subtotal, 0, ',', '.') }}</span></div>
            @if($transaction->discount_amount > 0)
                <div class="flex justify-between"><span>Diskon</span><span>-Rp {{ number_format($transaction->discount_amount, 0, ',', '.') }}</span></div>
            @endif
            <div class="flex justify-between text-xs font-bold border-t border-dashed border-slate-400 pt-1">
                <span>TOTAL</span>
                <span>Rp {{ number_format($transaction->grand_total, 0, ',', '.') }}</span>
            </div>
            @if($transaction->payment_status === 'paid')
                <div class="flex justify-between"><span>Bayar ({{ strtoupper($transaction->payment_method) }})</span><span>Rp {{ number_format($transaction->amount_paid, 0, ',', '.') }}</span></div>
                <div class="flex justify-between"><span>Kembali</span><span>Rp {{ number_format($transaction->change_amount, 0, ',', '.') }}</span></div>
            @endif
        </div>

        <div class="text-center pt-2 border-t border-dashed border-slate-400 text-[10px]">
            Terima kasih atas kunjungan Anda!<br>
            Powered by WarungOps AI
        </div>
    </div>
</body>
</html>
