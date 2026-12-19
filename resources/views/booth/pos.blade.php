@extends('layouts.app')
@section('title', 'Kasir POS — '.$booth->name)
@section('page_key', 'pos')

@section('header_actions')
    <button type="button"
            onclick="window.dispatchEvent(new CustomEvent('open-pin-switch'))"
            class="inline-flex h-11 items-center gap-1.5 rounded-xl border border-amber-200 bg-amber-50 px-3 text-xs font-bold text-amber-800 transition hover:bg-amber-100 active:scale-95 md:h-10">
        <span>🔑</span>
        <span class="hidden sm:inline">Ganti Kasir (PIN)</span>
    </button>
@endsection

@section('content')
<div x-data="posTerminal({
    boothId: {{ $booth->id }},
    menus: @js($menus),
    addonIngredients: @js($addonIngredients),
    units: @js($units->map(fn($u) => ['id' => $u->id, 'symbol' => $u->symbol, 'name' => $u->name])->values()),
    heldBills: @js($heldBills),
    recentTransactions: @js($recentTransactions),
    checkoutUrl: '{{ route('booth.pos.checkout', $booth) }}',
    switchPinUrl: '{{ route('booth.pos.switch_pin', $booth) }}',
    csrfToken: '{{ csrf_token() }}'
})"
     @open-pin-switch.window="pinModal = true; pinCode = ''; pinError = ''"
     @keydown.escape.window="cartSheet = false"
     class="space-y-3 pb-24 sm:space-y-4 lg:pb-0">

    {{-- Workspace: Terminal Kasir | Tagihan (Hold → Cetak Bill / Lunasi) | Riwayat (Lunas) --}}
    <div data-section class="grid grid-cols-3 gap-1 rounded-xl border border-slate-200 bg-white p-1 shadow-2xs sm:inline-grid sm:w-auto" role="tablist">
        <button type="button" role="tab" @click="activeTab = 'pos'" :aria-selected="activeTab === 'pos'"
                class="min-h-[44px] whitespace-nowrap rounded-lg px-2 text-xs font-bold transition sm:min-h-[40px] sm:px-5"
                :class="activeTab === 'pos' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-600 hover:bg-slate-50'">
            <span class="sm:hidden">Kasir</span><span class="hidden sm:inline">Terminal Kasir</span>
        </button>
        <button type="button" role="tab" @click="activeTab = 'held'" :aria-selected="activeTab === 'held'"
                class="inline-flex min-h-[44px] items-center justify-center gap-1.5 whitespace-nowrap rounded-lg px-2 text-xs font-bold transition sm:min-h-[40px] sm:px-5"
                :class="activeTab === 'held' ? 'bg-amber-500 text-white shadow-2xs' : 'text-slate-600 hover:bg-slate-50'">
            <span>Tagihan</span>
            <span class="min-w-[1.25rem] rounded-full px-1.5 text-center text-[10px] tabular-nums whitespace-nowrap"
                  :class="activeTab === 'held' ? 'bg-white text-amber-700' : 'bg-amber-100 text-amber-800'" x-text="heldBills.length"></span>
        </button>
        <button type="button" role="tab" @click="activeTab = 'history'" :aria-selected="activeTab === 'history'"
                class="min-h-[44px] whitespace-nowrap rounded-lg px-2 text-xs font-bold transition sm:min-h-[40px] sm:px-5"
                :class="activeTab === 'history' ? 'bg-slate-900 text-white shadow-2xs' : 'text-slate-600 hover:bg-slate-50'">
            Riwayat
        </button>
    </div>

    {{-- TAB 1: POS TERMINAL --}}
    <div x-show="activeTab === 'pos'" data-section class="grid grid-cols-1 items-start gap-4 lg:grid-cols-12 lg:gap-5">
        {{-- Menu Catalog (Left 7 cols) --}}
        <div class="space-y-2.5 lg:col-span-8 lg:space-y-4">
            <div class="sticky top-[3.75rem] z-10 space-y-1.5 rounded-2xl border border-slate-200 bg-white/95 p-2 shadow-2xs backdrop-blur sm:space-y-2.5 sm:p-3 lg:static lg:bg-white lg:p-3.5">
                <div class="flex flex-col sm:flex-row gap-2">
                    <input x-model="menuSearch" placeholder="Cari nama menu atau SKU..."
                           type="search" enterkeyhint="search"
                           class="min-h-[40px] flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3 text-sm focus:border-emerald-500 focus:bg-white focus:outline-none sm:min-h-[42px]">
                </div>
                <div class="-mx-1 flex items-center gap-1.5 overflow-x-auto px-1 pb-0.5 scrollbar-none snap-x-pills">
                    <button type="button" @click="selectedCategoryId = null" data-compact
                            class="min-h-[34px] shrink-0 whitespace-nowrap rounded-lg px-3 text-[11px] font-bold transition sm:min-h-[38px] sm:rounded-xl sm:px-3.5 sm:text-xs"
                            :class="selectedCategoryId === null ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'">
                        Semua Menu
                    </button>
                    @foreach($categories as $cat)
                        <button type="button" @click="selectedCategoryId = {{ $cat->id }}" data-compact
                                class="min-h-[34px] shrink-0 whitespace-nowrap rounded-lg px-3 text-[11px] font-bold transition sm:min-h-[38px] sm:rounded-xl sm:px-3.5 sm:text-xs"
                                :class="selectedCategoryId === {{ $cat->id }} ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'">
                            {{ $cat->name }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 sm:gap-3 lg:grid-cols-2 xl:grid-cols-3">
                <template x-for="menu in filteredMenus()" :key="menu.id">
                    <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-2.5 shadow-2xs transition hover:border-emerald-400 sm:p-3.5">
                        <div>
                            <div class="flex items-center justify-between gap-1">
                                <span class="font-mono text-[10px] font-bold text-slate-400" x-text="menu.sku"></span>
                                <span class="rounded-full px-1.5 py-0.5 text-[10px] font-bold tabular-nums whitespace-nowrap sm:px-2"
                                      :class="(menu.available_portions ?? 99) <= 3 ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'"
                                      x-text="menu.fulfillment_type === 'ready_batch' ? ('Ready ' + menu.ready_portions) : ('Sisa ~' + (menu.available_portions ?? '-'))"></span>
                            </div>
                            <h3 class="mt-1 line-clamp-2 text-xs font-bold leading-snug text-slate-900 sm:mt-1.5 sm:text-sm" x-text="menu.name"></h3>
                            <div class="mt-0.5 truncate text-[10px] text-slate-500 sm:text-[11px]" x-text="menu.category_name"></div>
                        </div>

                        <div class="mt-2.5 space-y-1.5 border-t border-slate-100 pt-2 sm:mt-3 sm:space-y-2 sm:pt-2.5">
                            <div class="text-xs font-black text-emerald-700 tabular-nums whitespace-nowrap sm:text-sm" x-text="formatRp(menu.selling_price)"></div>
                            <div class="grid grid-cols-3 gap-1 sm:gap-1.5">
                                <button type="button" @click="addToCart(menu, [])" data-compact
                                        class="col-span-2 min-h-[38px] rounded-xl bg-emerald-600 text-[11px] font-bold text-white transition hover:bg-emerald-700 active:scale-95 sm:min-h-[42px] sm:text-xs">
                                    + Tambah
                                </button>
                                <button type="button" @click="openModifierModal(menu)" data-compact
                                        title="Add-On (+) / Less-On (-)"
                                        class="min-h-[38px] rounded-xl border border-slate-200 bg-slate-50 text-[11px] font-bold text-slate-700 transition hover:border-amber-300 hover:bg-amber-50 hover:text-amber-800 active:scale-95 sm:min-h-[42px] sm:text-xs">
                                    +/-
                                </button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        {{-- Backdrop bottom sheet (mobile & tablet) — menutup 100% viewport --}}
        <div x-show="cartSheet" x-cloak
             x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
             class="wo-backdrop z-30 bg-slate-900/50 backdrop-blur-xs lg:hidden" @click="cartSheet = false"></div>

        {{-- Keranjang & Pembayaran: bottom sheet (mobile/tablet) · panel samping (lg+). Tanpa area scroll bersarang. --}}
        <div id="pos-cart-panel"
             class="fixed inset-x-0 bottom-0 z-40 mx-auto max-h-[85dvh] w-full max-w-2xl space-y-2 overflow-y-auto overscroll-contain rounded-t-3xl border-t border-slate-200 bg-white px-3 pb-safe pt-2.5 shadow-[0_-12px_40px_rgba(15,23,42,0.18)] transition-[transform,visibility] duration-[250ms] ease-out sm:space-y-3 sm:px-4 sm:pt-3.5 lg:static lg:z-auto lg:mx-0 lg:max-h-none lg:max-w-none lg:translate-y-0 lg:overflow-visible lg:rounded-2xl lg:border lg:p-5 lg:shadow-xs lg:col-span-4"
             :class="cartSheet ? 'translate-y-0 visible' : 'translate-y-full invisible delay-[250ms] lg:visible lg:delay-0'"
             :aria-hidden="!cartSheet ? 'true' : 'false'">
            <div class="mx-auto -mt-0.5 mb-0.5 h-1 w-10 rounded-full bg-slate-200 lg:hidden" aria-hidden="true"></div>
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2">
                <div class="min-w-0">
                    <h2 class="flex items-center gap-1.5 text-sm font-bold text-slate-900 sm:text-base">Keranjang Pesanan
                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold tabular-nums whitespace-nowrap text-emerald-800 sm:text-[11px]" x-show="cart.length > 0" x-text="cartCount()"></span>
                    </h2>
                    <p class="text-[10px] leading-snug text-slate-500 sm:text-[11px]">Stok booth terpotong saat checkout / Hold Bill.</p>
                </div>
                <div class="flex shrink-0 items-center gap-0.5">
                    <button type="button" @click="clearCart()" x-show="cart.length > 0" data-compact class="min-h-[34px] rounded-lg px-2 text-[11px] font-semibold text-rose-600 hover:bg-rose-50 sm:text-xs">Kosongkan</button>
                    <button type="button" @click="cartSheet = false" class="flex h-9 w-9 items-center justify-center rounded-xl text-xl leading-none text-slate-500 hover:bg-slate-100 lg:hidden" aria-label="Tutup keranjang" data-compact>×</button>
                </div>
            </div>

            {{-- Order Meta --}}
            <div class="grid grid-cols-2 gap-1.5 sm:grid-cols-3 sm:gap-2 lg:grid-cols-1 xl:grid-cols-3">
                <select x-model="orderType" aria-label="Tipe pesanan" class="min-h-[38px] min-w-0 rounded-xl border border-slate-200 bg-slate-50 px-2 text-xs font-semibold text-slate-700 sm:min-h-[42px] sm:px-2.5 sm:text-sm">
                    <option value="takeaway">Takeaway</option>
                    <option value="dine_in">Dine-In</option>
                    <option value="online_ojol">Ojol / Online</option>
                </select>
                <input type="text" x-model="customerName" placeholder="Nama Pelanggan" class="min-h-[38px] min-w-0 rounded-xl border border-slate-200 px-2 text-xs sm:min-h-[42px] sm:px-2.5 sm:text-sm">
                <input type="text" x-model="tableOrQueue" placeholder="Meja / Antrian" class="col-span-2 min-h-[38px] min-w-0 rounded-xl border border-slate-200 px-2 text-xs sm:col-span-1 sm:min-h-[42px] sm:px-2.5 sm:text-sm lg:col-span-1">
            </div>

            {{-- Cart Items (ditampilkan penuh, tanpa scroll internal) --}}
            <div class="space-y-1.5 sm:space-y-2">
                <template x-if="cart.length === 0">
                    <div class="rounded-xl border border-dashed border-slate-200 py-5 text-center text-xs text-slate-400 sm:py-7">Ketuk menu untuk mulai transaksi.</div>
                </template>

                <template x-for="(item, idx) in cart" :key="item.uid">
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-2 sm:p-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <div class="text-xs font-bold leading-snug text-slate-900 sm:text-sm" x-text="item.name"></div>
                                <div class="text-[10px] tabular-nums whitespace-nowrap text-slate-500 sm:text-[11px]" x-text="formatRp(item.unit_price) + ' / porsi'"></div>
                            </div>
                            <div class="shrink-0 text-xs font-bold tabular-nums whitespace-nowrap text-slate-900 sm:text-sm" x-text="formatRp(itemLineTotal(item))"></div>
                        </div>

                        <template x-if="item.modifiers.length > 0">
                            <div class="mt-1 space-y-0.5 border-l-2 border-amber-300 pl-2">
                                <template x-for="(mod, mIdx) in item.modifiers" :key="mIdx">
                                    <div class="flex items-start justify-between gap-2 text-[10px] sm:text-[11px]">
                                        <span class="min-w-0 break-words" :class="mod.modifier_type === 'add_on' ? 'font-semibold text-emerald-700' : 'text-amber-700'"
                                              x-text="(mod.modifier_type === 'add_on' ? '+ Add-On: ' : '− Less-On: ') + mod.label"></span>
                                        <span class="shrink-0 tabular-nums whitespace-nowrap text-slate-600" x-text="mod.price_delta > 0 ? ('+' + formatRp(mod.price_delta)) : 'Rp 0'"></span>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <div class="mt-1.5 flex items-center justify-between gap-2">
                            <button type="button" @click="editCartItemModifiers(idx)" class="min-h-[32px] rounded-lg px-1 text-[10px] font-semibold text-amber-700 hover:underline sm:text-[11px]" data-compact>Ubah Add-On / Less-On</button>
                            <div class="flex items-center gap-1">
                                <button type="button" @click="updateQty(idx, -1)" class="h-8 w-8 rounded-lg border border-slate-200 bg-white text-base font-bold text-slate-700 transition hover:bg-slate-100 active:scale-95 sm:h-9 sm:w-9" aria-label="Kurangi" data-compact>−</button>
                                <span class="w-7 text-center text-xs font-bold tabular-nums whitespace-nowrap sm:text-sm" x-text="item.quantity"></span>
                                <button type="button" @click="updateQty(idx, 1)" class="h-8 w-8 rounded-lg border border-slate-200 bg-white text-base font-bold text-slate-700 transition hover:bg-slate-100 active:scale-95 sm:h-9 sm:w-9" aria-label="Tambah" data-compact>+</button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Totals & Payment Controls --}}
            <div class="space-y-2 border-t border-slate-200 pt-2 text-xs sm:space-y-2.5 sm:pt-2.5">
                <div class="flex items-center justify-between text-slate-600">
                    <span>Subtotal</span>
                    <span class="font-bold tabular-nums whitespace-nowrap" x-text="formatRp(cartSubtotal())"></span>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <label for="pos-discount" class="text-slate-600">Diskon (Rp)</label>
                    <input id="pos-discount" type="number" min="0" step="500" x-model.number="discountAmount" inputmode="numeric"
                           class="min-h-[38px] w-28 rounded-xl border border-slate-200 px-2.5 text-right text-xs font-semibold tabular-nums sm:min-h-[42px] sm:w-32 sm:text-sm">
                </div>
                <div class="flex items-center justify-between border-t border-slate-100 pt-1.5 text-sm font-black text-slate-900 sm:text-base">
                    <span>Grand Total</span>
                    <span class="tabular-nums whitespace-nowrap text-emerald-700" x-text="formatRp(cartGrandTotal())"></span>
                </div>

                <div class="grid grid-cols-3 gap-1.5">
                    <template x-for="m in [['cash','Tunai'],['qris','QRIS'],['transfer','Transfer']]" :key="m[0]">
                        <button type="button" @click="setPayment(m[0])" data-compact
                                class="min-h-[38px] rounded-lg border text-xs font-bold transition active:scale-95 sm:min-h-[42px] sm:rounded-xl sm:text-sm"
                                :class="paymentMethod === m[0] ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-600'" x-text="m[1]"></button>
                    </template>
                </div>

                <div x-show="paymentMethod === 'cash'" class="space-y-1.5 sm:space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <label for="pos-paid" class="font-semibold text-slate-600">Uang Diterima (Rp)</label>
                        <input id="pos-paid" type="number" min="0" step="1000" x-model.number="amountPaid" inputmode="numeric"
                               class="min-h-[40px] w-32 rounded-xl border border-slate-200 px-2.5 text-right text-sm font-bold tabular-nums sm:min-h-[44px] sm:w-36 sm:text-base">
                    </div>
                    <div class="grid grid-cols-4 gap-1.5">
                        <button type="button" @click="amountPaid = cartGrandTotal()" data-compact class="min-h-[36px] rounded-lg bg-emerald-50 text-[11px] font-bold text-emerald-800 transition hover:bg-emerald-100 active:scale-95 sm:min-h-[40px] sm:rounded-xl sm:text-xs">Uang Pas</button>
                        <button type="button" @click="amountPaid = 20000" data-compact class="min-h-[36px] rounded-lg bg-slate-100 text-[11px] font-bold transition hover:bg-slate-200 active:scale-95 sm:min-h-[40px] sm:rounded-xl sm:text-xs">20rb</button>
                        <button type="button" @click="amountPaid = 50000" data-compact class="min-h-[36px] rounded-lg bg-slate-100 text-[11px] font-bold transition hover:bg-slate-200 active:scale-95 sm:min-h-[40px] sm:rounded-xl sm:text-xs">50rb</button>
                        <button type="button" @click="amountPaid = 100000" data-compact class="min-h-[36px] rounded-lg bg-slate-100 text-[11px] font-bold transition hover:bg-slate-200 active:scale-95 sm:min-h-[40px] sm:rounded-xl sm:text-xs">100rb</button>
                    </div>
                    <div class="flex justify-between rounded-xl bg-emerald-50 px-3 py-1.5 text-xs font-bold tabular-nums whitespace-nowrap text-emerald-700 sm:py-2 sm:text-sm" x-show="amountPaid >= cartGrandTotal() && cartGrandTotal() > 0">
                        <span>Kembalian</span>
                        <span x-text="formatRp(amountPaid - cartGrandTotal())"></span>
                    </div>
                </div>

                <div class="grid grid-cols-5 gap-1.5 pt-0.5 sm:gap-2">
                    <button type="button" @click="submitOrder('hold_unpaid')" :disabled="submitting || cart.length === 0" data-compact
                            class="col-span-2 min-h-[42px] rounded-xl border-2 border-amber-500 bg-amber-50 text-xs font-bold text-amber-800 transition hover:bg-amber-100 active:scale-95 disabled:opacity-40 sm:min-h-[48px] sm:text-sm">
                        Hold Bill
                    </button>
                    <button type="button" @click="submitOrder('paid')" :disabled="submitting || cart.length === 0" data-compact
                            class="col-span-3 min-h-[42px] rounded-xl bg-emerald-600 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700 active:scale-95 disabled:opacity-40 sm:min-h-[48px] sm:text-sm"
                            :data-loading="submitting ? 'true' : null">
                        <span x-show="!submitting">Bayar & Cetak Struk</span>
                        <span x-show="submitting">Memproses…</span>
                    </button>
                </div>
                <p class="text-center text-[10px] leading-snug text-slate-400">Hold Bill hanya memindahkan pesanan ke <strong>Tagihan</strong>. Cetak bill & pelunasan dilakukan di sana.</p>
            </div>
        </div>
    </div>

    {{-- Bar ringkasan keranjang menempel di bawah (mobile) --}}
    <div x-show="activeTab === 'pos' && !cartSheet" x-cloak
         x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-y-full opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
         x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-full opacity-0"
         class="no-print fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 px-3 pt-2 pb-safe shadow-[0_-8px_24px_rgba(15,23,42,0.08)] backdrop-blur sm:px-5 lg:hidden">
        <div class="flex items-center gap-2.5">
            <div class="min-w-0 leading-tight">
                <div class="text-[10px] font-semibold text-slate-500 sm:text-[11px]"><span class="tabular-nums whitespace-nowrap" x-text="cartCount()"></span> item · Subtotal</div>
                <div class="truncate text-sm font-black tabular-nums whitespace-nowrap text-slate-900 sm:text-base" x-text="formatRp(cartSubtotal())"></div>
            </div>
            <button type="button" @click="cartSheet = true" data-compact
                    class="ml-auto min-h-[44px] flex-1 rounded-xl bg-emerald-600 px-3.5 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700 active:scale-[.98] sm:text-sm">
                Lihat Keranjang & Bayar
            </button>
        </div>
    </div>

    {{-- TAB 2: TAGIHAN — Hold Bill → Cetak Bill / Lunasi / Void. Lunas otomatis pindah ke Riwayat. --}}
    <div x-show="activeTab === 'held'" x-cloak class="space-y-3 sm:space-y-4">
        <div class="rounded-2xl border border-amber-200 bg-amber-50/70 px-3.5 py-3 text-xs leading-relaxed text-amber-900">
            Pesanan <strong>Hold</strong> sudah memotong stok booth. Di sini Anda dapat <strong>Cetak Bill</strong> untuk pelanggan, <strong>Lunasi</strong> pembayaran (otomatis pindah ke <strong>Riwayat</strong>), atau <strong>Void</strong> untuk mengembalikan stok.
        </div>

        <div class="grid grid-cols-1 gap-3 sm:gap-4 md:grid-cols-2 xl:grid-cols-3">
            <template x-for="bill in heldBills" :key="bill.id">
                <div class="flex flex-col justify-between space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate font-mono text-[11px] font-bold text-slate-500" x-text="bill.invoice_number"></span>
                            <span class="shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-bold" :class="Number(bill.bill_printed_count) > 0 ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-800'"
                                  x-text="Number(bill.bill_printed_count) > 0 ? ('Dicetak ' + bill.bill_printed_count + '×') : 'Belum dicetak'"></span>
                        </div>
                        <div class="mt-1.5 break-words text-[15px] font-bold text-slate-900 sm:text-base"
                             x-text="(bill.customer_name || 'Pelanggan') + (bill.table_or_queue_no ? ' · ' + bill.table_or_queue_no : '')"></div>
                        <div class="mt-2 space-y-1 border-t border-slate-100 pt-2 text-xs text-slate-600">
                            <template x-for="it in bill.items" :key="it.id">
                                <div class="flex justify-between gap-2">
                                    <span class="min-w-0 break-words" x-text="it.quantity + 'x ' + it.menu_name_snapshot"></span>
                                    <span class="shrink-0 font-semibold tabular-nums whitespace-nowrap" x-text="formatRp(it.subtotal)"></span>
                                </div>
                            </template>
                        </div>
                        <div class="mt-3 flex justify-between border-t border-slate-100 pt-2 text-sm font-black tabular-nums whitespace-nowrap text-slate-900">
                            <span>Total Tagihan</span>
                            <span class="text-emerald-700" x-text="formatRp(bill.grand_total)"></span>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-1.5 text-xs">
                        <button type="button" @click="printHeldBill(bill)" class="min-h-[44px] rounded-xl border border-slate-200 font-semibold text-slate-700 hover:bg-slate-50">Cetak Bill</button>
                        <button type="button" @click="openSettleModal(bill)" class="min-h-[44px] rounded-xl bg-emerald-600 font-bold text-white hover:bg-emerald-700">Lunasi</button>
                        <button type="button" @click="voidOrder(bill)" class="min-h-[44px] rounded-xl bg-rose-50 font-bold text-rose-700 hover:bg-rose-100">Void</button>
                    </div>
                </div>
            </template>

            <template x-if="heldBills.length === 0">
                <div class="col-span-full rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500 sm:p-10">
                    Tidak ada tagihan tertahan. Gunakan <strong>Hold Bill</strong> di keranjang untuk menahan pesanan.
                </div>
            </template>
        </div>
    </div>

    {{-- TAB 3: RIWAYAT HARI INI (Lunas · Void · Hold) --}}
    <div x-show="activeTab === 'history'" x-cloak class="space-y-2 md:space-y-0">
      <div class="space-y-2 md:hidden">
        <template x-for="trx in recentTransactions" :key="'c-' + trx.id">
            <div class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-2xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="truncate font-mono text-xs font-bold text-slate-800" x-text="trx.invoice_number"></span>
                    <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase" :class="statusClass(trx.payment_status)" x-text="statusLabel(trx.payment_status)"></span>
                </div>
                <div class="mt-1 flex items-end justify-between gap-2">
                    <div class="min-w-0 truncate text-xs text-slate-500"><span x-text="trx.customer_name || 'Walk-In'"></span> · <span class="uppercase" x-text="trx.payment_method || '-'"></span></div>
                    <div class="shrink-0 text-[15px] font-black tabular-nums whitespace-nowrap text-slate-900" x-text="formatRp(trx.grand_total)"></div>
                </div>
                <div class="mt-2.5 grid grid-cols-2 gap-2">
                    <a :href="`/booths/{{ $booth->id }}/pos/transactions/${trx.id}/receipt`" target="_blank" data-no-spa
                       class="flex min-h-[44px] items-center justify-center rounded-xl bg-slate-100 text-xs font-bold text-slate-700 hover:bg-slate-200">Struk</a>
                    <button type="button" x-show="trx.payment_status !== 'voided'" @click="voidOrder(trx)" class="min-h-[44px] rounded-xl bg-rose-50 text-xs font-bold text-rose-700 hover:bg-rose-100">Void</button>
                </div>
            </div>
        </template>
        <div x-show="recentTransactions.length === 0" class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">Belum ada transaksi hari ini.</div>
      </div>

      <div class="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xs md:block">
        <div class="table-sticky-wrap">
            <table class="table-sticky w-full text-xs lg:text-sm">
                <thead class="text-left text-[11px] font-bold uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Invoice</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Metode</th><th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 tabular-nums">
                    <template x-for="trx in recentTransactions" :key="trx.id">
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs font-bold text-slate-800" x-text="trx.invoice_number"></td>
                            <td class="px-4 py-3" x-text="trx.customer_name || 'Walk-In'"></td>
                            <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase" :class="statusClass(trx.payment_status)" x-text="statusLabel(trx.payment_status)"></span></td>
                            <td class="px-4 py-3 text-xs uppercase" x-text="trx.payment_method || '-'"></td>
                            <td class="px-4 py-3 text-right font-bold whitespace-nowrap" x-text="formatRp(trx.grand_total)"></td>
                            <td class="space-x-1.5 whitespace-nowrap px-4 py-3 text-right">
                                <a :href="`/booths/{{ $booth->id }}/pos/transactions/${trx.id}/receipt`" target="_blank" data-no-spa class="inline-block rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-200">Struk</a>
                                <button type="button" x-show="trx.payment_status !== 'voided'" @click="voidOrder(trx)" class="rounded-lg bg-rose-50 px-2.5 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100">Void</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <div x-show="recentTransactions.length === 0" class="p-10 text-center text-sm text-slate-500">Belum ada transaksi hari ini.</div>
      </div>
    </div>

    {{-- MODAL: UNLIMITED ADD-ON (+) & LESS-ON (-) MODIFIERS --}}
    <x-modal show="modModal" panel="w-full max-w-lg rounded-2xl bg-white p-4 shadow-2xl sm:max-w-xl sm:p-6" label="Add-On dan Less-On">
        <div class="space-y-4 sm:space-y-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h3 class="text-base font-bold leading-snug text-slate-900 sm:text-lg" x-text="modTargetMenu?.name"></h3>
                    <p class="mt-0.5 text-xs leading-relaxed text-slate-500">Kustomisasi Add-On (+) berbayar atau Less-On (−) untuk mengurangi bahan resep.</p>
                </div>
                <button type="button" @click="modModal = false" class="-mr-1 -mt-1 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-2xl leading-none text-slate-400 hover:bg-slate-100 hover:text-slate-700" data-compact aria-label="Tutup">&times;</button>
            </div>

            {{-- Less-On --}}
            <section class="space-y-3 rounded-2xl border border-amber-200 bg-amber-50/50 p-3.5 sm:p-4">
                <div class="text-[11px] font-bold uppercase leading-snug tracking-wider text-amber-800">Less-On (−) · Kurangi Bahan</div>
                <template x-if="!modTargetMenu?.removable_ingredients?.length">
                    <div class="text-xs text-slate-500">Menu ini tidak memiliki bahan yang dapat di-Less-On.</div>
                </template>
                <div class="grid grid-cols-1 gap-2">
                    <template x-for="rem in (modTargetMenu?.removable_ingredients || [])" :key="rem.ingredient_id">
                        <label class="flex min-h-[48px] cursor-pointer items-center gap-3 rounded-xl border border-amber-200 bg-white px-3.5 py-2.5 text-[13px] leading-snug">
                            <input type="checkbox" :checked="isLessOnSelected(rem.ingredient_id)" @change="toggleLessOn(rem)" class="h-5 w-5 shrink-0 rounded border-slate-300 text-amber-600">
                            <span class="min-w-0">Tanpa / Kurangi <strong x-text="rem.name"></strong> <span class="whitespace-nowrap tabular-nums text-slate-500" x-text="'(' + rem.input_quantity + ' ' + rem.unit_symbol + ')'"></span></span>
                        </label>
                    </template>
                </div>
            </section>

            {{-- Add-On --}}
            <section class="space-y-3 rounded-2xl border border-emerald-200 bg-emerald-50/40 p-3.5 sm:p-4">
                <div class="flex items-center justify-between gap-2">
                    <div class="text-[11px] font-bold uppercase leading-snug tracking-wider text-emerald-800">Add-On (+) · Tambahan Ekstra</div>
                    <button type="button" @click="addAddonDraft()" class="min-h-[40px] shrink-0 rounded-xl bg-emerald-600 px-3.5 text-xs font-bold text-white hover:bg-emerald-700 active:scale-95">+ Tambah</button>
                </div>

                <div class="space-y-3">
                    <template x-for="(ad, aIdx) in addonDrafts" :key="aIdx">
                        <div class="space-y-2.5 rounded-xl border border-emerald-200 bg-white p-3">
                            <div class="flex items-center gap-2">
                                <select x-model.number="ad.ingredient_id" @change="onAddonIngredientChange(ad)" aria-label="Bahan add-on"
                                        class="min-h-[46px] min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 text-base sm:text-sm">
                                    @foreach($addonIngredients as $ai)
                                        <option value="{{ $ai['id'] }}">{{ $ai['name'] }}</option>
                                    @endforeach
                                </select>
                                <button type="button" @click="addonDrafts.splice(aIdx, 1)" class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-xl font-bold leading-none text-rose-500 hover:bg-rose-50" data-compact aria-label="Hapus add-on">&times;</button>
                            </div>
                            <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                                <label class="block">
                                    <span class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Jumlah</span>
                                    <input type="number" min="0.1" step="0.5" inputmode="decimal" x-model.number="ad.input_quantity" @input="recalcAddonPrice(ad)"
                                           class="min-h-[46px] w-full rounded-xl border border-slate-200 px-3 text-base tabular-nums sm:text-sm">
                                </label>
                                <label class="block">
                                    <span class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Satuan</span>
                                    <select x-model.number="ad.input_unit_id" class="min-h-[46px] w-full rounded-xl border border-slate-200 bg-white px-2.5 text-base sm:text-sm">
                                        <template x-for="u in units" :key="u.id"><option :value="u.id" x-text="u.symbol"></option></template>
                                    </select>
                                </label>
                                <label class="col-span-2 block sm:col-span-1">
                                    <span class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Harga (Rp)</span>
                                    <input type="number" min="0" step="500" inputmode="numeric" x-model.number="ad.price_delta"
                                           class="min-h-[46px] w-full rounded-xl border border-slate-200 px-3 text-right text-base font-semibold tabular-nums sm:text-sm">
                                </label>
                            </div>
                        </div>
                    </template>
                    <template x-if="addonDrafts.length === 0">
                        <div class="rounded-xl border border-dashed border-emerald-200 bg-white/70 px-3 py-4 text-center text-xs leading-relaxed text-slate-500">Belum ada Add-On. Ketuk <strong>+ Tambah</strong> untuk menambah telur, keju, kerupuk, dll.</div>
                    </template>
                </div>
            </section>

            <div class="grid grid-cols-2 gap-2.5">
                <button type="button" @click="modModal = false" class="min-h-[48px] rounded-xl border border-slate-200 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="button" @click="confirmModifierModal()" class="min-h-[48px] rounded-xl bg-emerald-600 text-sm font-bold text-white hover:bg-emerald-700 active:scale-95">Terapkan</button>
            </div>
        </div>
    </x-modal>

    {{-- MODAL: SETTLE HELD BILL --}}
    <x-modal show="settleModal" panel="w-full max-w-sm rounded-2xl bg-white p-4 shadow-2xl sm:p-6 space-y-4">
            <div>
                <h3 class="text-base sm:text-lg font-bold text-slate-900">Pelunasan Tagihan Hold</h3>
                <p class="text-xs text-slate-500" x-text="settleTarget?.invoice_number"></p>
            </div>
            <div class="rounded-xl bg-slate-50 p-3 flex justify-between items-center text-sm font-bold tabular-nums whitespace-nowrap">
                <span>Grand Total</span>
                <span class="text-emerald-700" x-text="formatRp(settleTarget?.grand_total || 0)"></span>
            </div>
            <div class="grid grid-cols-3 gap-1.5 text-xs">
                <button type="button" @click="settleMethod = 'cash'" class="rounded-xl py-2 font-bold border" :class="settleMethod === 'cash' ? 'bg-slate-900 text-white' : 'bg-white'">Tunai</button>
                <button type="button" @click="settleMethod = 'qris'; settleAmountPaid = Number(settleTarget.grand_total)" class="rounded-xl py-2 font-bold border" :class="settleMethod === 'qris' ? 'bg-slate-900 text-white' : 'bg-white'">QRIS</button>
                <button type="button" @click="settleMethod = 'transfer'; settleAmountPaid = Number(settleTarget.grand_total)" class="rounded-xl py-2 font-bold border" :class="settleMethod === 'transfer' ? 'bg-slate-900 text-white' : 'bg-white'">Transfer</button>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Nominal Bayar (Rp)</label>
                <input type="number" x-model.number="settleAmountPaid" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-right font-bold tabular-nums">
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" @click="settleModal = false" class="min-h-[44px] rounded-xl border border-slate-200 px-4 text-xs font-semibold">Batal</button>
                <button type="button" @click="confirmSettle()" :disabled="settling" class="min-h-[44px] rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white disabled:opacity-50">Bayar & Lunasi</button>
            </div>
        </x-modal>

    {{-- MODAL: FAST CASHIER PIN SWITCHER --}}
    <x-modal show="pinModal" panel="w-full max-w-xs rounded-2xl bg-white p-4 shadow-2xl sm:p-6 space-y-4 text-center">
            <h3 class="text-base sm:text-lg font-bold text-slate-900">Ganti Kasir Cepat (PIN)</h3>
            <p class="text-xs text-slate-500">Masukkan 6-digit PIN kasir atau owner yang bertugas di {{ $booth->code }}.</p>
            <input type="password" maxlength="6" x-model="pinCode" @keydown.enter="submitPinSwitch()"
                   placeholder="••••••"
                   class="w-full rounded-xl border border-slate-300 px-4 py-3 text-center text-xl font-mono font-bold tracking-[0.5em] focus:border-emerald-500 focus:outline-none">
            <div x-show="pinError" class="text-xs font-semibold text-rose-600" x-text="pinError"></div>
            <div class="grid grid-cols-2 gap-2">
                <button type="button" @click="pinModal = false" class="rounded-xl border border-slate-200 py-2 text-xs font-semibold">Batal</button>
                <button type="button" @click="submitPinSwitch()" class="rounded-xl bg-amber-500 py-2 text-xs font-bold text-white hover:bg-amber-600">Aktifkan Kasir</button>
            </div>
        </x-modal>
</div>
@endsection

@push('scripts')
<script>
    function posTerminal(cfg) {
        return {
            activeTab: 'pos',
            cartSheet: false,
            menus: cfg.menus,
            addonIngredients: cfg.addonIngredients,
            units: cfg.units,
            heldBills: cfg.heldBills,
            recentTransactions: cfg.recentTransactions,
            selectedCategoryId: null,
            menuSearch: '',

            cart: [],
            orderType: 'takeaway',
            customerName: '',
            tableOrQueue: '',
            discountAmount: 0,
            paymentMethod: 'cash',
            amountPaid: 0,
            submitting: false,
            settling: false,

            // Modifier modal
            modModal: false,
            modTargetMenu: null,
            modEditingCartIdx: null,
            lessOnDrafts: [],
            addonDrafts: [],

            // Settle modal
            settleModal: false,
            settleTarget: null,
            settleMethod: 'cash',
            settleAmountPaid: 0,

            // PIN switch
            pinModal: false,
            pinCode: '',
            pinError: '',

            init() {
                // Pertahankan tab aktif setelah refresh data SPA (mis. Lunasi → tetap di Riwayat)
                try {
                    const key = 'wo-pos-tab:' + cfg.boothId;
                    const saved = sessionStorage.getItem(key);
                    if (saved && ['pos', 'held', 'history'].includes(saved)) this.activeTab = saved;
                    sessionStorage.removeItem(key);
                } catch (e) { /* abaikan */ }
            },

            statusLabel(st) { return st === 'paid' ? 'Lunas' : (st === 'hold_unpaid' ? 'Hold' : (st === 'voided' ? 'Void' : st)); },
            statusClass(st) { return st === 'paid' ? 'bg-emerald-100 text-emerald-800' : (st === 'hold_unpaid' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800'); },

            setPayment(method) {
                this.paymentMethod = method;
                if (method !== 'cash') this.amountPaid = this.cartGrandTotal();
            },

            async clearCart() {
                if (this.cart.length === 0) return;
                const ok = await window.WarungOps.confirm({ title: 'Kosongkan keranjang', message: 'Semua item di keranjang akan dihapus. Lanjutkan?', confirmLabel: 'Ya, Kosongkan' });
                if (ok) { this.cart = []; this.showToast('Keranjang dikosongkan.', false); }
            },

            cartCount() {
                return this.cart.reduce((sum, it) => sum + Number(it.quantity || 0), 0);
            },

            // Muat ulang data booth tanpa full-page reload (router SPA); fallback ke reload biasa
            reloadData(delay = 600) {
                try { sessionStorage.setItem('wo-pos-tab:' + cfg.boothId, this.activeTab); } catch (e) { /* abaikan */ }
                setTimeout(() => {
                    if (window.WarungOps?.refresh) { window.WarungOps.refresh(); } else { window.location.reload(); }
                }, delay);
            },

            filteredMenus() {
                const q = this.menuSearch.trim().toLowerCase();
                return this.menus.filter(m => {
                    if (this.selectedCategoryId !== null && Number(m.category_id) !== Number(this.selectedCategoryId)) {
                        return false;
                    }
                    if (!q) return true;
                    return m.name.toLowerCase().includes(q) || m.sku.toLowerCase().includes(q);
                });
            },

            addToCart(menu, modifiers = []) {
                const modKey = JSON.stringify(modifiers);
                const existing = this.cart.find(c => c.menu_id === menu.id && JSON.stringify(c.modifiers) === modKey);
                if (existing) {
                    existing.quantity += 1;
                } else {
                    this.cart.push({
                        uid: Date.now() + '-' + Math.random(),
                        menu_id: menu.id,
                        name: menu.name,
                        unit_price: Number(menu.selling_price),
                        quantity: 1,
                        modifiers: modifiers,
                    });
                }
                if (this.paymentMethod !== 'cash') {
                    this.amountPaid = this.cartGrandTotal();
                }
            },

            updateQty(idx, delta) {
                this.cart[idx].quantity += delta;
                if (this.cart[idx].quantity <= 0) {
                    this.cart.splice(idx, 1);
                }
            },

            itemLineTotal(item) {
                const modSum = item.modifiers.reduce((sum, m) => sum + Number(m.price_delta || 0), 0);
                return (Number(item.unit_price) + modSum) * Number(item.quantity);
            },

            cartSubtotal() {
                return this.cart.reduce((sum, item) => sum + this.itemLineTotal(item), 0);
            },

            cartGrandTotal() {
                return Math.max(0, this.cartSubtotal() - Number(this.discountAmount || 0));
            },

            openModifierModal(menu, cartIdx = null) {
                this.modTargetMenu = menu;
                this.modEditingCartIdx = cartIdx;
                this.lessOnDrafts = [];
                this.addonDrafts = [];

                if (cartIdx !== null) {
                    const existingMods = this.cart[cartIdx].modifiers || [];
                    for (const m of existingMods) {
                        if (m.modifier_type === 'less_on') {
                            this.lessOnDrafts.push({ ...m });
                        } else {
                            this.addonDrafts.push({ ...m });
                        }
                    }
                }
                this.modModal = true;
            },

            editCartItemModifiers(cartIdx) {
                const item = this.cart[cartIdx];
                const menu = this.menus.find(m => m.id === item.menu_id);
                if (menu) {
                    this.openModifierModal(menu, cartIdx);
                }
            },

            isLessOnSelected(ingId) {
                return this.lessOnDrafts.some(d => Number(d.ingredient_id) === Number(ingId));
            },

            toggleLessOn(rem) {
                const idx = this.lessOnDrafts.findIndex(d => Number(d.ingredient_id) === Number(rem.ingredient_id));
                if (idx >= 0) {
                    this.lessOnDrafts.splice(idx, 1);
                } else {
                    this.lessOnDrafts.push({
                        ingredient_id: rem.ingredient_id,
                        modifier_type: 'less_on',
                        input_unit_id: rem.input_unit_id,
                        input_quantity: rem.input_quantity,
                        price_delta: 0,
                        label: `${rem.name} (${rem.input_quantity} ${rem.unit_symbol})`,
                    });
                }
            },

            addAddonDraft() {
                const firstIng = this.addonIngredients[0];
                if (!firstIng) return;
                this.addonDrafts.push({
                    ingredient_id: firstIng.id,
                    modifier_type: 'add_on',
                    input_unit_id: firstIng.base_unit_id,
                    input_quantity: 1,
                    price_delta: Number(firstIng.default_addon_price || 0),
                    label: '',
                });
            },

            onAddonIngredientChange(ad) {
                const ing = this.addonIngredients.find(i => Number(i.id) === Number(ad.ingredient_id));
                if (ing) {
                    ad.input_unit_id = ing.base_unit_id;
                    ad.price_delta = Number(ing.default_addon_price || 0) * Number(ad.input_quantity || 1);
                }
            },

            recalcAddonPrice(ad) {
                const ing = this.addonIngredients.find(i => Number(i.id) === Number(ad.ingredient_id));
                if (ing) {
                    ad.price_delta = Math.round(Number(ing.default_addon_price || 0) * Number(ad.input_quantity || 1));
                }
            },

            confirmModifierModal() {
                const finalAddons = this.addonDrafts.map(ad => {
                    const ing = this.addonIngredients.find(i => Number(i.id) === Number(ad.ingredient_id));
                    const u = this.units.find(x => Number(x.id) === Number(ad.input_unit_id));
                    return {
                        ingredient_id: ad.ingredient_id,
                        modifier_type: 'add_on',
                        input_unit_id: ad.input_unit_id,
                        input_quantity: Number(ad.input_quantity || 1),
                        price_delta: Number(ad.price_delta || 0),
                        label: `${ing?.name || 'Addon'} (${ad.input_quantity} ${u?.symbol || ''})`,
                    };
                });

                const merged = [...this.lessOnDrafts, ...finalAddons];

                if (this.modEditingCartIdx !== null) {
                    this.cart[this.modEditingCartIdx].modifiers = merged;
                } else {
                    this.addToCart(this.modTargetMenu, merged);
                }
                this.modModal = false;
            },

            async submitOrder(status) {
                if (this.cart.length === 0 || this.submitting) return;
                if (status === 'paid' && this.paymentMethod === 'cash' && Number(this.amountPaid || 0) < this.cartGrandTotal()) {
                    window.WarungOps.toast('Uang diterima kurang dari Grand Total.', 'warning');
                    return;
                }
                this.submitting = true;

                const payload = {
                    order_type: this.orderType,
                    payment_status: status,
                    payment_method: status === 'paid' ? this.paymentMethod : null,
                    customer_name: this.customerName || null,
                    table_or_queue_no: this.tableOrQueue || null,
                    discount_amount: Number(this.discountAmount || 0),
                    amount_paid: status === 'paid' ? (this.paymentMethod === 'cash' ? Number(this.amountPaid || 0) : this.cartGrandTotal()) : 0,
                    items: this.cart.map(c => ({
                        menu_id: c.menu_id,
                        quantity: c.quantity,
                        modifiers: c.modifiers.map(m => ({
                            ingredient_id: m.ingredient_id,
                            modifier_type: m.modifier_type,
                            input_unit_id: m.input_unit_id,
                            input_quantity: m.input_quantity,
                            price_delta: m.price_delta,
                        }))
                    }))
                };

                try {
                    const res = await fetch(cfg.checkoutUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken },
                        body: JSON.stringify(payload)
                    });
                    const data = await res.json().catch(() => ({}));

                    if (!res.ok) {
                        this.showToast(data.message || 'Transaksi gagal diproses.', true);
                        return;
                    }

                    this.showToast(data.message, false);
                    this.cart = [];
                    this.customerName = '';
                    this.tableOrQueue = '';
                    this.discountAmount = 0;
                    this.amountPaid = 0;
                    this.cartSheet = false;

                    // Hold Bill HANYA memindahkan pesanan ke Tagihan (tanpa cetak). Cetak & pelunasan dilakukan di tab Tagihan.
                    if (status === 'paid' && data.receipt_url) {
                        window.open(data.receipt_url, '_blank');
                    }
                    this.reloadData(650);
                } catch (e) {
                    this.showToast('Koneksi terputus. Periksa jaringan lalu coba lagi.', true);
                } finally {
                    this.submitting = false;
                }
            },

            async printHeldBill(bill) {
                try {
                    const res = await fetch(`/booths/${cfg.boothId}/pos/transactions/${bill.id}/print`, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken }
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) { this.showToast(data.message || 'Gagal mencetak bill.', true); return; }
                    bill.bill_printed_count = data.bill_printed_count;
                    window.open(data.receipt_url, '_blank');
                    this.showToast(`Bill ${bill.invoice_number} dikirim ke cetak.`, false);
                } catch (e) {
                    this.showToast('Koneksi terputus. Bill belum tercetak.', true);
                }
            },

            openSettleModal(bill) {
                this.settleTarget = bill;
                this.settleMethod = 'cash';
                this.settleAmountPaid = Number(bill.grand_total);
                this.settleModal = true;
            },

            async confirmSettle() {
                if (!this.settleTarget || this.settling) return;
                if (this.settleMethod === 'cash' && Number(this.settleAmountPaid || 0) < Number(this.settleTarget.grand_total)) {
                    window.WarungOps.toast('Nominal bayar kurang dari total tagihan.', 'warning');
                    return;
                }
                this.settling = true;
                try {
                    const res = await fetch(`/booths/${cfg.boothId}/pos/transactions/${this.settleTarget.id}/settle`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken },
                        body: JSON.stringify({ payment_method: this.settleMethod, amount_paid: Number(this.settleAmountPaid || 0) })
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) { this.showToast(data.message || 'Pelunasan gagal.', true); return; }

                    // Lunas → keluar dari Tagihan, otomatis masuk Riwayat.
                    const settledId = this.settleTarget.id;
                    this.heldBills = this.heldBills.filter(b => b.id !== settledId);
                    this.settleModal = false;
                    this.activeTab = 'history';
                    this.showToast(`${data.message} Dipindahkan ke Riwayat.`, false);
                    if (data.receipt_url) window.open(data.receipt_url, '_blank');
                    this.reloadData(500);
                } catch (e) {
                    this.showToast('Koneksi terputus. Pelunasan belum tercatat.', true);
                } finally {
                    this.settling = false;
                }
            },

            async voidOrder(trx) {
                const ok = await window.WarungOps.confirm({
                    title: 'Batalkan transaksi (Void)',
                    message: `${trx.invoice_number} akan dibatalkan dan stok booth dikembalikan. Tindakan ini tidak dapat diurungkan.`,
                    confirmLabel: 'Ya, Void',
                });
                if (!ok) return;
                try {
                    const res = await fetch(`/booths/${cfg.boothId}/pos/transactions/${trx.id}/void`, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken }
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) { this.showToast(data.message || 'Void gagal diproses.', true); return; }
                    this.showToast(data.message, false);
                    this.reloadData(500);
                } catch (e) {
                    this.showToast('Koneksi terputus. Void belum diproses.', true);
                }
            },

            async submitPinSwitch() {
                this.pinError = '';
                if (!/^\d{6}$/.test(this.pinCode)) { this.pinError = 'PIN wajib 6 digit angka.'; return; }
                try {
                    const res = await fetch(cfg.switchPinUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken },
                        body: JSON.stringify({ pin_code: this.pinCode })
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) { this.pinError = data.message || 'PIN tidak valid.'; return; }
                    window.WarungOps.toast(data.message || 'Kasir diganti.', 'success');
                    setTimeout(() => window.location.reload(), 350);
                } catch (e) {
                    this.pinError = 'Koneksi terputus. Coba lagi.';
                }
            },

            showToast(msg, isErr) {
                window.WarungOps.toast(msg, isErr ? 'error' : 'success');
            },

            formatRp(val) {
                return 'Rp ' + Math.round(Number(val || 0)).toLocaleString('id-ID');
            }
        };
    }
</script>
@endpush
