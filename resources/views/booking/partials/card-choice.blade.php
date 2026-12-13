{{--
    How the guest pays (5.3, shared by checkout and the trip extension page, 8.5): their saved cards (the default
    one picked unless expired) or a new card — Stripe's Payment Element (card data stays in Stripe's frames) or,
    locally, the fake gateway's test card — and "Save this card for next time".
    Needs $savedCards, $preferred, $provider and $cardField.
--}}
                    @if ($savedCards->isNotEmpty())
                        <div class="mt-6 space-y-3" role="radiogroup" aria-label="Pay with" data-saved-cards>
                            @foreach ($savedCards as $saved)
                                <label @class(['flex items-center gap-4 rounded-2xl p-4 ring-1 ring-navy-100 transition has-checked:ring-2 has-checked:ring-navy-950', 'cursor-pointer hover:ring-navy-300' => ! $saved->isExpired(), 'opacity-50' => $saved->isExpired()])>
                                    <input type="radio" name="card" value="{{ $saved->ulid }}" class="h-4 w-4 shrink-0 accent-navy-950" @checked($preferred?->is($saved)) @disabled($saved->isExpired()) data-brand="{{ $saved->brandName() }}" data-last4="{{ $saved->last4 }}" data-exp-month="{{ $saved->exp_month }}" data-exp-year="{{ $saved->exp_year }}">
                                    <x-card-brand :brand="$saved->brandName()" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-bold text-navy-950">{{ $saved->label() }}</span>
                                        <span class="block text-xs text-navy-500">{{ $saved->isExpired() ? 'Expired '.$saved->expires() : 'Expires '.$saved->expires() }}</span>
                                    </span>
                                    @if ($saved->is_default)
                                        <span class="rounded-full bg-brass-100 px-2.5 py-1 text-[11px] font-bold text-brass-800">Default</span>
                                    @endif
                                </label>
                            @endforeach
                            <label class="flex cursor-pointer items-center gap-4 rounded-2xl p-4 ring-1 ring-navy-100 transition hover:ring-navy-300 has-checked:ring-2 has-checked:ring-navy-950">
                                <input type="radio" name="card" value="" class="h-4 w-4 shrink-0 accent-navy-950" @checked($preferred === null)>
                                <span class="grid h-10 w-14 shrink-0 place-items-center rounded-lg bg-navy-50 text-navy-500"><i data-lucide="credit-card" class="h-5 w-5"></i></span>
                                <span class="text-sm font-bold text-navy-950">Use a new card</span>
                            </label>
                            <p class="hidden text-xs font-semibold text-red-600" role="alert" data-card-error></p>
                        </div>
                    @endif

                    <div @class(['hidden' => $preferred !== null]) data-new-card>
                    @if ($provider === 'stripe')
                        {{-- Stripe's Payment Element: the card fields live in Stripe's own frames (PCI SAQ-A). --}}
                        <div id="payment-element" class="mt-6 min-h-24"></div>
                    @else
                        {{-- Fake gateway (local development and tests only): no real money. The inputs have no name, so the
                             number is never posted; only the brand and the last 4 digits are. --}}
                        <div class="mt-6 grid gap-5 sm:grid-cols-6" data-test-card>
                            <div class="sm:col-span-6">
                                <label for="card-number" class="text-sm font-bold text-navy-800">Card number<span class="text-red-600" aria-hidden="true"> *</span></label>
                                <div class="relative mt-2">
                                    <input id="card-number" inputmode="numeric" autocomplete="cc-number" placeholder="1234 5678 9012 3456" maxlength="19" required data-card="number" class="{{ $cardField }} pr-20 tracking-wider">
                                    <span id="card-brand" class="absolute right-3 top-1/2 -translate-y-1/2 rounded-md bg-navy-50 px-2 py-1 text-[10px] font-extrabold uppercase tracking-wider text-navy-400">Card</span>
                                </div>
                            </div>
                            <div class="sm:col-span-2">
                                <label for="card-exp" class="text-sm font-bold text-navy-800">Expiry<span class="text-red-600" aria-hidden="true"> *</span></label>
                                <div class="relative mt-2"><input id="card-exp" inputmode="numeric" autocomplete="cc-exp" placeholder="MM / YY" maxlength="7" required data-card="exp" class="{{ $cardField }}"></div>
                            </div>
                            <div class="sm:col-span-2">
                                <label for="card-cvc" class="text-sm font-bold text-navy-800">CVC<span class="text-red-600" aria-hidden="true"> *</span></label>
                                <div class="relative mt-2"><input id="card-cvc" inputmode="numeric" autocomplete="cc-csc" placeholder="123" maxlength="4" required data-card="cvc" class="{{ $cardField }}"></div>
                            </div>
                            <div class="sm:col-span-2">
                                <label for="card-zip" class="text-sm font-bold text-navy-800">ZIP<span class="text-red-600" aria-hidden="true"> *</span></label>
                                <div class="relative mt-2"><input id="card-zip" inputmode="numeric" autocomplete="postal-code" placeholder="60601" maxlength="10" required data-card="zip" class="{{ $cardField }}"></div>
                            </div>
                        </div>
                        <p class="mt-4 rounded-xl bg-navy-50 px-4 py-3 text-xs text-navy-500"><strong class="text-navy-800">Test mode:</strong> no real payment is taken. Use <button type="button" id="fill-demo" class="font-bold text-brass-700 underline">4242 4242 4242 4242</button> (or 4000 0000 0000 0002 to see a decline), any future expiry and any CVC.</p>
                    @endif
                        <x-form.checkbox name="save_card" class="mt-5">Save this card for next time <span class="block text-xs font-normal text-navy-500">Kept securely by Stripe — we only see its brand and last 4 digits.</span></x-form.checkbox>
                    </div>
