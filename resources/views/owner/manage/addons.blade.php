@extends('layouts.app', [
    'title' => 'Add-ons',
    'page' => 'owner-addons',
    'headerSolid' => true,
    'robots' => 'noindex',
    'mainClass' => 'min-h-screen pb-24 pt-28',
])

{{-- Manage a boat → Add-ons (6.5, Boatsetter-style): the owner's own extras, offered at this boat's checkout and paid to the owner. --}}
@use('App\Support\Money')
@php
    $form = $editing;
    $value = fn (string $key, $default) => old($key, $default);
@endphp

@section('content')
    <x-owner.shell active="boats" heading="Manage your boat">
        @include('owner.manage.frame')

        <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <section class="space-y-4">
                @forelse ($addons as $addon)
                    <article class="flex flex-col gap-4 rounded-3xl bg-white p-5 shadow-xs ring-1 ring-navy-100 sm:flex-row sm:items-center">
                        <span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-brass-100 text-brass-700"><i data-lucide="{{ $addon->icon ?: 'gift' }}" class="h-5 w-5"></i></span>
                        <div class="min-w-0 flex-1">
                            <p class="font-bold text-navy-950">{{ $addon->name }} @unless ($addon->is_active)<span class="ml-1 rounded-full bg-navy-100 px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-navy-600">Hidden</span>@endunless</p>
                            <p class="mt-0.5 text-sm text-navy-600">{{ Money::format($addon->price_cents, 'never') }} {{ $addon->unit->label() }}{{ $addon->unit->value !== 'flat' ? ' · up to '.$addon->max_quantity : '' }} · {{ config('listing.addon_types')[$addon->type][0] ?? 'Other' }}</p>
                            @if ($addon->description)
                                <p class="mt-1 text-xs text-navy-500">{{ $addon->description }}</p>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('owner.boats.addons', ['boat' => $boat, 'edit' => $addon->slug]) }}" class="rounded-full border border-navy-200 px-4 py-2 text-xs font-bold text-navy-900 hover:border-navy-950">Edit</a>
                            <form method="POST" action="{{ route('owner.boats.addons.destroy', [$boat, $addon->slug]) }}" data-confirm="Remove &quot;{{ $addon->name }}&quot; from your boat's checkout?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-full px-4 py-2 text-xs font-bold text-navy-400 hover:bg-red-50 hover:text-red-600">Remove</button>
                            </form>
                        </div>
                    </article>
                @empty
                    <div class="rounded-3xl border-2 border-dashed border-navy-200 bg-white px-6 py-12 text-center">
                        <span class="mx-auto grid h-12 w-12 place-items-center rounded-full bg-navy-50 text-navy-400"><i data-lucide="gift" class="h-6 w-6"></i></span>
                        <h2 class="mt-4 font-display text-2xl text-navy-950">No add-ons yet</h2>
                        <p class="mx-auto mt-2 max-w-md text-sm text-navy-500">Offer extras like water toys, food or decorations. Guests can add them at checkout, and you earn the full price.</p>
                    </div>
                @endforelse
            </section>

            <form method="POST" action="{{ $form ? route('owner.boats.addons.update', [$boat, $form->slug]) : route('owner.boats.addons.store', $boat) }}" class="space-y-4 rounded-3xl bg-white p-5 shadow-xs ring-1 ring-navy-100 sm:p-6">
                @csrf
                @if ($form)
                    @method('PUT')
                @endif
                <h2 class="text-lg font-extrabold text-navy-950">{{ $form ? 'Edit add-on' : 'Add an add-on' }}</h2>
                <x-form.select name="type" label="Type" :options="collect($types)->mapWithKeys(fn ($t, $k) => [$k => $t[0]])->all()" :value="$value('type', $form?->type ?? 'water_toys')" required />
                <x-form.input name="name" label="Name" :value="$value('name', $form?->name)" required maxlength="80" placeholder="e.g. Jet ski" />
                <x-form.textarea name="description" label="Description (optional)" rows="3" maxlength="255" :value="$value('description', $form?->description)" />
                <div class="grid grid-cols-2 gap-3">
                    <x-form.input name="price" label="Price (USD)" :value="$value('price', $form ? Money::input($form->price_cents) : '')" required inputmode="decimal" maxlength="9" />
                    <x-form.select name="unit" label="Charged" :options="$units" :value="$value('unit', $form?->unit->value ?? 'flat')" required />
                </div>
                <x-form.input name="max_quantity" label="Most guests or hours charged" type="number" :value="$value('max_quantity', $form?->max_quantity ?? 1)" required min="1" max="99" hint="For prices per guest or per hour." />
                <x-form.checkbox name="is_active" hidden-zero :checked="(bool) $value('is_active', $form?->is_active ?? true)">Offer it at checkout</x-form.checkbox>
                <div class="flex items-center justify-end gap-2">
                    @if ($form)
                        <a href="{{ route('owner.boats.addons', $boat) }}" class="rounded-full px-4 py-2.5 text-sm font-bold text-navy-500 hover:text-navy-950">Cancel</a>
                    @endif
                    <x-button type="submit" icon="check">{{ $form ? 'Save' : 'Add' }}</x-button>
                </div>
            </form>
        </div>
    </x-owner.shell>
@endsection
